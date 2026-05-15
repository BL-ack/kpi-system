<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
// Subtask IDs may be Firestore auto-IDs (strings), not plain integers
$id     = $_GET['id'] ?? null;

// ── PUT — update subtask ──────────────────────────────────────────────────────

if ($method === 'PUT') {
    if (!$id) json_out(['error' => 'Subtask ID required'], 400);

    // task_id is required because subtask docs live at tasks/{taskId}/subtasks/{id}
    // and the REST wrapper cannot resolve a subtask by doc-id alone.
    $taskId = $input['task_id'] ?? null;
    if (!$taskId) json_out(['error' => 'task_id required for subtask update'], 400);

    $subRef  = $firestore->collection('tasks')->document((string)$taskId)
                         ->collection('subtasks')->document($id);
    $subSnap = $subRef->snapshot();
    if (!$subSnap->exists()) json_out(['error' => 'Not found'], 404);

    $sub = $subSnap->data();

    // Check ownership
    $taskSnap = $firestore->collection('tasks')->document((string)$taskId)->snapshot();
    $taskData = $taskSnap->exists() ? $taskSnap->data() : [];
    $taskAssignees = $taskData['assignees'] ?? [$taskData['owner'] ?? ''];
    if ($_SESSION['role'] !== 'admin' && !in_array($_SESSION['owner_code'] ?? '', $taskAssignees)) {
        json_out(['error' => 'Not allowed'], 403);
    }

    $allowed = ['is_done', 'sort_order', 'label', 'start_date', 'due_date', 'milestone', 'depends_on', 'private_owners'];
    $updates = [['path' => 'updated_at', 'value' => fs_server_time()]];
    // Use explicitly supplied assignee (e.g. admin ticking on behalf of an owner),
    // validated against the task's assignee list. Fall back to session owner_code.
    $suppliedCode = !empty($input['assignee']) ? strtoupper(trim($input['assignee'])) : null;
    if ($suppliedCode && !in_array($suppliedCode, $taskAssignees)) {
        json_out(['error' => 'Assignee not on this task'], 400);
    }
    $ownerCode = $suppliedCode ?? strtoupper($_SESSION['owner_code'] ?? '');

    foreach ($allowed as $f) {
        if (!array_key_exists($f, $input)) continue;
        if ($f === 'is_done') {
            $isDone = (bool)$input['is_done'];
            $updates[] = ['path' => 'is_done',     'value' => $isDone];
            $updates[] = ['path' => 'completedBy', 'value' => $isDone ? $ownerCode : null];
            $updates[] = ['path' => 'completedAt', 'value' => $isDone ? fs_server_time() : null];
        } elseif ($f === 'milestone') {
            $updates[] = ['path' => 'milestone', 'value' => (bool)$input['milestone']];
        } elseif ($f === 'depends_on') {
            $val = $input['depends_on'];
            if (is_string($val)) $val = json_decode($val, true) ?? [];
            $updates[] = ['path' => 'depends_on', 'value' => is_array($val) ? array_values(array_map('strval', $val)) : []];
        } elseif ($f === 'start_date' || $f === 'due_date') {
            $updates[] = ['path' => $f, 'value' => $input[$f] ? fs_date($input[$f]) : null];
        } elseif ($f === 'private_owners') {
            $v = null;
            if (is_array($input[$f]) && !empty($input[$f])) {
                $v = array_values(array_filter(array_map(fn($c) => strtoupper(trim((string)$c)), $input[$f])));
                if (empty($v)) $v = null;
            }
            $updates[] = ['path' => 'private_owners', 'value' => $v];
        } else {
            $updates[] = ['path' => $f, 'value' => $input[$f]];
        }
    }

    // Legacy toggle (no field in input): toggle shared completion state
    if (count($updates) === 1 && !array_key_exists('is_done', $input)) {
        $newVal = !(bool)($sub['is_done'] ?? false);
        $subRef->update([
            ['path' => 'is_done',     'value' => $newVal],
            ['path' => 'completedBy', 'value' => $newVal ? $ownerCode : null],
            ['path' => 'completedAt', 'value' => $newVal ? fs_server_time() : null],
            ['path' => 'updated_at',  'value' => fs_server_time()],
        ]);
        _recalc_sub_counts($taskId);
        json_out([
            'success'   => true,
            'is_done'   => $newVal,
            'user_done' => $newVal,
            'all_done'  => $newVal,
        ]);
    }

    $subRef->update($updates);

    // Recalculate sub_done on parent task
    if (array_key_exists('is_done', $input)) _recalc_sub_counts($taskId);

    $isDoneVal = isset($isDone) ? $isDone : (bool)($sub['is_done'] ?? false);
    json_out([
        'success'   => true,
        'is_done'   => $isDoneVal,
        'user_done' => $isDoneVal,
        'all_done'  => $isDoneVal,
    ]);
}

// ── POST — add subtask ────────────────────────────────────────────────────────

if ($method === 'POST') {
    $taskId = (int)($input['task_id'] ?? 0);
    $label  = trim($input['label'] ?? '');
    if (!$taskId || !$label) json_out(['error' => 'task_id and label required'], 400);

    // Get current max sort_order
    $subDocs = $firestore->collection('tasks')->document((string)$taskId)
        ->collection('subtasks')->orderBy('sort_order', 'DESC')->limit(1)->documents();
    $order = 1;
    foreach ($subDocs as $doc) {
        if ($doc->exists()) $order = (int)($doc->data()['sort_order'] ?? 0) + 1;
    }

    $startDate = $input['start_date'] ?? null ?: null;
    $dueDate   = $input['due_date']   ?? null ?: null;
    $depRaw    = $input['depends_on'] ?? [];
    if (is_string($depRaw)) $depRaw = json_decode($depRaw, true) ?? [];

    $newRef = $firestore->collection('tasks')->document((string)$taskId)
        ->collection('subtasks')->newDocument();

    $privateOwners = null;
    if (!empty($input['private_owners']) && is_array($input['private_owners'])) {
        $privateOwners = array_values(array_filter(array_map(fn($c) => strtoupper(trim((string)$c)), $input['private_owners'])));
        if (empty($privateOwners)) $privateOwners = null;
    }

    $newRef->set([
        'task_id'        => (string)$taskId,
        'label'          => $label,
        'is_done'        => false,
        'completedBy'    => null,
        'completedAt'    => null,
        'private_owners' => $privateOwners,
        'sort_order'    => $order,
        'start_date'    => $startDate ? fs_date($startDate) : null,
        'due_date'      => $dueDate   ? fs_date($dueDate)   : null,
        'milestone'     => (bool)($input['milestone'] ?? false),
        'depends_on'    => is_array($depRaw) ? array_values(array_map('strval', $depRaw)) : [],
        'updated_at'    => fs_server_time(),
    ]);

    // Atomic increment avoids runQuery timing issue (newly written doc may not be
    // indexed yet, causing _recalc_sub_counts to return 0).
    $firestore->collection('tasks')->document((string)$taskId)->update([
        ['path' => 'sub_total', 'value' => new FirestoreIncrement(1)],
    ]);

    json_out(['success' => true, 'id' => $newRef->id()], 201);
}

// ── DELETE — remove subtask ───────────────────────────────────────────────────

if ($method === 'DELETE') {
    if (!$id) json_out(['error' => 'ID required'], 400);
    $taskId = $_GET['task_id'] ?? null;
    if (!$taskId) json_out(['error' => 'task_id required'], 400);

    $firestore->collection('tasks')->document((string)$taskId)
        ->collection('subtasks')->document($id)->delete();

    _recalc_sub_counts($taskId);
    json_out(['success' => true]);
}

// Recalculate sub_total, sub_done and user_progress on the parent task document
function _recalc_sub_counts($taskId): void {
    global $firestore;
    $taskRef  = $firestore->collection('tasks')->document((string)$taskId);
    $taskSnap = $taskRef->snapshot();
    $assignees = $taskSnap->exists()
        ? ($taskSnap->data()['assignees'] ?? [$taskSnap->data()['owner'] ?? ''])
        : [];

    $docs  = $taskRef->collection('subtasks')->documents();
    $total = 0; $globalDone = 0;
    $userDone = array_fill_keys($assignees, 0);

    foreach ($docs as $doc) {
        if (!$doc->exists()) continue;
        $data  = $doc->data();
        $isDone = (bool)($data['is_done'] ?? false);

        $total++;
        if ($isDone) $globalDone++;

        // Resolve per-user assignees: private_owners array (new) or private_owner string (legacy)
        $privateOwners = !empty($data['private_owners']) && is_array($data['private_owners'])
            ? $data['private_owners']
            : (!empty($data['private_owner']) ? [$data['private_owner']] : []);

        if (!empty($privateOwners)) {
            // Private subtask: credit only the assigned owners
            foreach ($privateOwners as $po) {
                if (isset($userDone[$po]) && $isDone) $userDone[$po]++;
            }
        } else {
            // Shared subtask: all task assignees get credit
            if ($isDone) {
                foreach ($assignees as $oc) $userDone[$oc]++;
            }
        }
    }

    $userProgress = [];
    foreach ($assignees as $oc) {
        $userProgress[$oc] = ['done' => $userDone[$oc], 'total' => $total];
    }

    $taskRef->update([
        ['path' => 'sub_total',      'value' => $total],
        ['path' => 'sub_done',       'value' => $globalDone],
        ['path' => 'user_progress',  'value' => $userProgress],
    ]);
}
