<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

// ── GET ───────────────────────────────────────────────────────────────────────

if ($method === 'GET') {

    if ($id) {
        // Single task with subtasks + comments
        $snap = $firestore->collection('tasks')->document((string)$id)->snapshot();
        $task = fs_to_array($snap);
        if (!$task) json_out(['error' => 'Not found'], 404);

        // Subtasks (subcollection)
        $subDocs = $firestore->collection('tasks')->document((string)$id)
            ->collection('subtasks')->orderBy('sort_order')->documents();
        $viewerCode = strtoupper($_SESSION['owner_code'] ?? '');
        $task['subtasks'] = [];
        foreach ($subDocs as $doc) {
            if ($doc->exists()) {
                $s = fs_to_array($doc);
                $s['id'] = $doc->id();
                // Legacy migration on read: old docs store per-user completion maps with
                // is_done=false until ALL owners tick. Treat any single true entry as done
                // so pre-migration data remains visible under the new shared model.
                if (!($s['is_done'] ?? false) && !empty($s['completion']) && is_array($s['completion'])) {
                    if (in_array(true, $s['completion'], true)) {
                        $s['is_done'] = true;
                    }
                }
                // Filter out private subtasks that don't belong to this viewer (non-admin)
                $subPrivateOwners = !empty($s['private_owners']) && is_array($s['private_owners'])
                    ? $s['private_owners']
                    : (!empty($s['private_owner']) ? [$s['private_owner']] : []);
                if (!empty($subPrivateOwners) && $_SESSION['role'] !== 'admin'
                    && !in_array($viewerCode, $subPrivateOwners)) {
                    continue;
                }
                $task['subtasks'][] = $s;
            }
        }

        // Comments from root collection (ordered by created_at)
        $commentDocs = $firestore->collection('comments')
            ->where('task_id', '=', (string)$id)
            ->orderBy('created_at')
            ->documents();
        $task['comments'] = [];
        foreach ($commentDocs as $doc) {
            if (!$doc->exists()) continue;
            $c = fs_to_array($doc);
            $c['id'] = $doc->id();
            // Fetch author name from users collection
            $userSnap = $firestore->collection('users')->document((string)$c['user_id'])->snapshot();
            $c['author'] = $userSnap->exists() ? $userSnap->data()['name'] : 'Unknown';
            $task['comments'][] = $c;
        }

        json_out($task);
    }

    // Task list — fetch all non-trashed, filter in PHP to avoid composite index complexity
    $docs = $firestore->collection('tasks')->where('trashed', '=', false)->documents();

    $tasks = [];
    foreach ($docs as $doc) {
        if (!$doc->exists()) continue;
        $t = fs_to_array($doc);

        $taskAssignees = $t['assignees'] ?? [$t['owner']];
        if (!empty($_GET['owner'])    && !in_array($_GET['owner'], $taskAssignees)) continue;
        if (!empty($_GET['status'])   && $t['status']   !== $_GET['status'])   continue;
        if (!empty($_GET['priority']) && $t['priority'] !== $_GET['priority']) continue;

        if (!empty($_GET['department'])) {
            // Filter by the owner's department: fetch users with that department first
            static $deptOwners = null;
            if ($deptOwners === null) {
                $deptOwners = [];
                $uDocs = $firestore->collection('users')->documents();
                foreach ($uDocs as $u) {
                    if ($u->exists()
                        && !empty($u->data()['owner_code'])
                        && ($u->data()['department'] ?? null) === $_GET['department']
                    ) {
                        $deptOwners[] = $u->data()['owner_code'];
                    }
                }
            }
            if (!array_intersect($deptOwners, $taskAssignees)) continue;
        }

        $tasks[] = $t;
    }

    // Sort: owner ASC, then mysql_id ASC
    usort($tasks, fn($a, $b) => strcmp($a['owner'] ?? '', $b['owner'] ?? '')
        ?: ($a['id'] <=> $b['id']));

    $kpi = ['total' => 0, 'todo' => 0, 'inprog' => 0, 'done' => 0];
    foreach ($tasks as $t) { $kpi['total']++; $kpi[$t['status']]++; }

    json_out(['tasks' => $tasks, 'kpi' => $kpi]);
}

// ── POST — create task ────────────────────────────────────────────────────────

if ($method === 'POST') {
    // Build assignees list: accept array or fall back to single owner field
    $assignees = [];
    if (!empty($input['assignees']) && is_array($input['assignees'])) {
        $assignees = array_values(array_map('strtoupper', $input['assignees']));
    } elseif (!empty($input['owner'])) {
        $assignees = [strtoupper($input['owner'])];
    }

    // Non-admin must include themselves
    if ($_SESSION['role'] !== 'admin') {
        $me = strtoupper($_SESSION['owner_code'] ?? '');
        if ($me && !in_array($me, $assignees)) $assignees[] = $me;
        if (empty($assignees)) $assignees = [$me];
    }

    foreach (['name', 'scope', 'category', 'priority'] as $f) {
        if (empty($input[$f])) json_out(['error' => "Field '$f' is required"], 400);
    }
    $primaryOwner  = $assignees[0] ?? null;
    $userProgress  = array_fill_keys($assignees, ['done' => 0, 'total' => 0]);

    $newId = fs_next_id('tasks');
    $now   = fs_server_time();

    $taskRef = $firestore->collection('tasks')->document((string)$newId);
    $taskRef->set([
        'mysql_id'      => $newId,
        'task_number'   => $newId,
        'owner'         => $primaryOwner,
        'assignees'     => $assignees,
        'name'          => $input['name'],
        'scope'         => $input['scope'],
        'category'      => $input['category'],
        'priority'      => $input['priority'],
        'status'        => $input['status'] ?? 'todo',
        'requested_by'  => $input['requested_by'] ?? null,
        'start_date'    => fs_date($input['start_date'] ?? null),
        'due_date'      => fs_date($input['due_date'] ?? null),
        'completed_at'  => null,
        'trashed'       => false,
        'trashed_at'    => null,
        'sub_total'     => 0,
        'sub_done'      => 0,
        'user_progress' => $userProgress,
        'comment_count' => 0,
        'created_at'    => $now,
        'updated_at'    => $now,
    ]);

    // Subtasks
    if (!empty($input['subtasks']) && is_array($input['subtasks'])) {
        $subCol = $taskRef->collection('subtasks');
        foreach ($input['subtasks'] as $i => $label) {
            if (trim($label)) {
                $subCol->newDocument()->set([
                    'task_id'    => (string)$newId,
                    'label'      => trim($label),
                    'is_done'    => false,
                    'sort_order' => $i + 1,
                    'start_date' => null,
                    'due_date'   => null,
                    'milestone'  => false,
                    'depends_on' => [],
                    'updated_at' => $now,
                ]);
            }
        }
        $taskRef->update([['path' => 'sub_total', 'value' => count(array_filter($input['subtasks'], 'trim'))]]);
    }

    // Activity log
    $firestore->collection('activity_log')->newDocument()->set([
        'task_id'    => (string)$newId,
        'user_id'    => (string)$_SESSION['user_id'],
        'action'     => 'task_created',
        'detail'     => $input['name'],
        'created_at' => $now,
    ]);

    json_out(['success' => true, 'id' => $newId], 201);
}

// ── PUT — update task ─────────────────────────────────────────────────────────

if ($method === 'PUT') {
    if (!$id) json_out(['error' => 'ID required'], 400);

    $snap = $firestore->collection('tasks')->document((string)$id)->snapshot();
    if (!$snap->exists()) json_out(['error' => 'Not found'], 404);
    $existing = $snap->data();

    $existingAssignees = $existing['assignees'] ?? [$existing['owner']];
    if ($_SESSION['role'] !== 'admin') {
        if (!in_array($_SESSION['owner_code'] ?? '', $existingAssignees)) {
            json_out(['error' => 'You can only update your own tasks'], 403);
        }
        $allowedFields = ['status'];
    } else {
        $allowedFields = ['name', 'scope', 'category', 'priority', 'status',
                          'requested_by', 'start_date', 'due_date', 'owner', 'assignees', 'trashed', 'trashed_at'];
    }

    $updates = [['path' => 'updated_at', 'value' => fs_server_time()]];

    foreach ($allowedFields as $f) {
        if (!array_key_exists($f, $input)) continue;
        $v = $input[$f];
        if ($f === 'start_date' || $f === 'due_date' || $f === 'trashed_at') {
            $v = $v ? fs_date($v) : null;
        } elseif ($f === 'trashed') {
            $v = (bool)$v;
        } elseif ($f === 'assignees') {
            $v = array_values(array_map('strtoupper', (array)$v));
            // Re-derive primary owner from first assignee
            if (!empty($v)) $updates[] = ['path' => 'owner', 'value' => $v[0]];
        }
        $updates[] = ['path' => $f, 'value' => $v];
    }

    // Track completed_at server-side when status transitions to/from done
    $prevStatus = $existing['status'] ?? null;
    if (isset($input['status']) && $input['status'] !== $prevStatus) {
        if ($input['status'] === 'done') {
            $updates[] = ['path' => 'completed_at', 'value' => fs_server_time()];
        } elseif ($prevStatus === 'done') {
            $updates[] = ['path' => 'completed_at', 'value' => null];
        }
    }

    $firestore->collection('tasks')->document((string)$id)->update($updates);

    // Log status changes
    if (isset($input['status']) && $input['status'] !== $prevStatus) {
        $firestore->collection('activity_log')->newDocument()->set([
            'task_id'    => (string)$id,
            'user_id'    => (string)$_SESSION['user_id'],
            'action'     => 'status_changed',
            'detail'     => $prevStatus . ' → ' . $input['status'],
            'created_at' => fs_server_time(),
        ]);
    }

    json_out(['success' => true]);
}

// ── DELETE — delete task (admin only) ─────────────────────────────────────────

if ($method === 'DELETE') {
    if (!$id) json_out(['error' => 'ID required'], 400);
    require_admin();

    $taskRef = $firestore->collection('tasks')->document((string)$id);

    // Delete subtask subcollection first
    $subDocs = $taskRef->collection('subtasks')->documents();
    foreach ($subDocs as $doc) { if ($doc->exists()) $doc->reference()->delete(); }

    // Delete comments from root collection
    $commentDocs = $firestore->collection('comments')
        ->where('task_id', '=', (string)$id)->documents();
    foreach ($commentDocs as $doc) { if ($doc->exists()) $doc->reference()->delete(); }

    $taskRef->delete();
    json_out(['success' => true]);
}
