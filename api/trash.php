<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $docs = $firestore->collection('tasks')
        ->where('trashed', '=', true)
        ->orderBy('trashed_at', 'DESC')
        ->documents();

    $tasks = [];
    foreach ($docs as $doc) {
        if (!$doc->exists()) continue;
        $tasks[] = fs_to_array($doc);
    }

    json_out(['tasks' => $tasks]);
}

$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? '';
$id     = (int)($input['id'] ?? 0);

if ($action === 'trash') {
    $firestore->collection('tasks')->document((string)$id)->update([
        ['path' => 'trashed',    'value' => true],
        ['path' => 'trashed_at', 'value' => fs_server_time()],
        ['path' => 'updated_at', 'value' => fs_server_time()],
    ]);
    json_out(['success' => true]);

} elseif ($action === 'restore') {
    $firestore->collection('tasks')->document((string)$id)->update([
        ['path' => 'trashed',    'value' => false],
        ['path' => 'trashed_at', 'value' => null],
        ['path' => 'updated_at', 'value' => fs_server_time()],
    ]);
    json_out(['success' => true]);

} elseif ($action === 'delete') {
    require_admin();
    $taskRef = $firestore->collection('tasks')->document((string)$id);

    // Verify it is actually trashed before permanent delete
    $snap = $taskRef->snapshot();
    if ($snap->exists() && $snap->data()['trashed']) {
        $subDocs = $taskRef->collection('subtasks')->documents();
        foreach ($subDocs as $doc) { if ($doc->exists()) $doc->reference()->delete(); }
        $commentDocs = $firestore->collection('comments')
            ->where('task_id', '=', (string)$id)->documents();
        foreach ($commentDocs as $doc) { if ($doc->exists()) $doc->reference()->delete(); }
        $taskRef->delete();
    }
    json_out(['success' => true]);

} elseif ($action === 'empty') {
    require_admin();
    $docs = $firestore->collection('tasks')->where('trashed', '=', true)->documents();
    foreach ($docs as $doc) {
        if (!$doc->exists()) continue;
        $ref = $doc->reference();
        $subDocs = $ref->collection('subtasks')->documents();
        foreach ($subDocs as $sub) { if ($sub->exists()) $sub->reference()->delete(); }
        $commentDocs = $firestore->collection('comments')
            ->where('task_id', '=', $doc->id())->documents();
        foreach ($commentDocs as $c) { if ($c->exists()) $c->reference()->delete(); }
        $ref->delete();
    }
    json_out(['success' => true]);

} else {
    json_out(['error' => 'Invalid action'], 400);
}
