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

    // Find the subtask via collectionGroup so we don't need to know the task_id
    $hits = $firestore->collectionGroup('subtasks')
        ->where('__name__', '=', $firestore->document('tasks/_/subtasks/' . $id)) // fallback below
        ->limit(1)->documents();

    // collectionGroup by doc ID requires knowing the full path; use task_id from input if provided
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

    $allowed = ['is_done', 'sort_order', 'label', 'start_date', 'due_date', 'milestone', 'depends_on'];
    $updates = [['path' => 'updated_at', 'value' => fs_server_time()]];
    $ownerCode = strtoupper($_SESSION['owner_code'] ?? '');

    foreach ($allowed as $f) {
        if (!array_key_exists($f, $input)) continue;
        if ($f === 'is_done') {
            $isDone = (bool)$input['is_done'];
            // Write into the per-user completion map
            $updates[] = ['path' => "completion.$ownerCode", 'value' => $isDone];
            // Global is_done = true only when all subtask-specific assignees have completed
            $currentCompletion = array_merge($sub['completion'] ?? [], [$ownerCode => $isDone]);
            $subAssignees = !empty($sub['completion']) ? array_keys($sub['completion']) : $taskAssignees;
            $allDone = !empty($subAssignees) && count(array_filter(
                array_map(fn($c) => $currentCompletion[$c] ?? false, $subAssignees)
            )) === count($subAssignees);
            $updates[] = ['path' => 'is_done', 'value' => $allDone];
        } elseif ($f === 'milestone') {
            $updates[] = ['path' => 'milestone', 'value' => (bool)$input['milestone']];
        } elseif ($f === 'depends_on') {
            $val = $input['depends_on'];
            if (is_string($val)) $val = json_decode($val, true) ?? [];
            $updates[] = ['path' => 'depends_on', 'value' => is_array($val) ? array_map('intval', $val) : []];
        } elseif ($f === 'start_date' || $f === 'due_date') {
            $updates[] = ['path' => $f, 'value' => $input[$f] ? fs_date($input[$f]) : null];
        } else {
            $updates[] = ['path' => $f, 'value' => $input[$f]];
        }
    }

    // Legacy toggle (no field in input): toggle current user's completion
    if (count($updates) === 1 && !array_key_exists('is_done', $input)) {
        $ownerCode = strtoupper($_SESSION['owner_code'] ?? '');
        $curVal    = (bool)(($sub['completion'] ?? [])[$ownerCode] ?? ($sub['is_done'] ?? false));
        $newVal    = !$curVal;
        $currentCompletion = array_merge($sub['completion'] ?? [], [$ownerCode => $newVal]);
        $subAssignees = !empty($sub['completion']) ? array_keys($sub['completion']) : $taskAssignees;
        $allDone = !empty($subAssignees) && count(array_filter(
            array_map(fn($c) => $currentCompletion[$c] ?? false, $subAssignees)
        )) === count($subAssignees);
        $subRef->update([
            ['path' => "completion.$ownerCode", 'value' => $newVal],
            ['path' => 'is_done', 'value' => $allDone],
            ['path' => 'updated_at', 'value' => fs_server_time()],
        ]);
        _recalc_sub_counts($taskId);
        json_out(['success' => true, 'is_done' => $newVal]);
    }

    $subRef->update($updates);

    // Recalculate sub_done on parent task
    if (array_key_exists('is_done', $input)) _recalc_sub_counts($taskId);

    $ownerCode = strtoupper($_SESSION['owner_code'] ?? '');
    $is_done = array_key_exists('is_done', $input)
        ? (bool)$input['is_done']
        : (bool)(($sub['completion'] ?? [])[$ownerCode] ?? ($sub['is_done'] ?? false));
    json_out(['success' => true, 'is_done' => $is_done]);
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

    // Build per-user completion map initialized to false for each assignee
    $privateOwner = isset($input['private_owner']) ? strtoupper(trim($input['private_owner'])) : null;
    $taskSnapPost = $firestore->collection('tasks')->document((string)$taskId)->snapshot();
    $taskAssigneesPost = $taskSnapPost->exists()
        ? ($taskSnapPost->data()['assignees'] ?? [$taskSnapPost->data()['owner'] ?? ''])
        : [];
    // Use per-subtask assignees if provided, otherwise fall back to all task assignees
    $assignedTo = null;
    if (!empty($input['assigned_to']) && is_array($input['assigned_to'])) {
        $assignedTo = array_values(array_filter(array_map('strtoupper', $input['assigned_to'])));
    }
    if ($assignedTo) {
        $completionMap = array_fill_keys($assignedTo, false);
    } elseif ($privateOwner) {
        $completionMap = [$privateOwner => false];
    } else {
        $completionMap = array_fill_keys($taskAssigneesPost, false);
    }

    $newRef->set([
        'task_id'       => (string)$taskId,
        'label'         => $label,
        'is_done'       => false,
        'completion'    => $completionMap,
        'private_owner' => $privateOwner ?: null,
        'sort_order'    => $order,
        'start_date'    => $startDate ? fs_date($startDate) : null,
        'due_date'      => $dueDate   ? fs_date($dueDate)   : null,
        'milestone'     => (bool)($input['milestone'] ?? false),
        'depends_on'    => is_array($depRaw) ? array_map('intval', $depRaw) : [],
        'updated_at'    => fs_server_time(),
    ]);

    _recalc_sub_counts($taskId);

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
        $data = $doc->data();
        $privateOwner = $data['private_owner'] ?? null;
        if ($privateOwner) {
            // Private subtask: counts only toward that user's totals
            if (isset($userDone[$privateOwner])) {
                if ($data['completion'][$privateOwner] ?? false) $userDone[$privateOwner]++;
            }
            continue;
        }
        $total++;
        if ($data['is_done'] ?? false) $globalDone++;
        $completion = $data['completion'] ?? [];
        foreach ($assignees as $oc) {
            if ($completion[$oc] ?? false) $userDone[$oc]++;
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
