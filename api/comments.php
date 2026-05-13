<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$id     = $_GET['id'] ?? null; // Firestore auto-ID string

// POST — add comment
if ($method === 'POST') {
    $taskId = (int)($input['task_id'] ?? 0);
    $body   = trim($input['body'] ?? '');
    if (!$taskId || !$body) json_out(['error' => 'task_id and body required'], 400);

    $now    = fs_server_time();
    $newRef = $firestore->collection('comments')->newDocument();
    $newRef->set([
        'task_id'    => (string)$taskId,
        'user_id'    => (string)$_SESSION['user_id'],
        'body'       => $body,
        'created_at' => $now,
    ]);

    // Increment comment_count on task
    $firestore->collection('tasks')->document((string)$taskId)->update([
        ['path' => 'comment_count', 'value' => new FirestoreIncrement(1)],
    ]);

    // Activity log
    $firestore->collection('activity_log')->newDocument()->set([
        'task_id'    => (string)$taskId,
        'user_id'    => (string)$_SESSION['user_id'],
        'action'     => 'comment_added',
        'detail'     => substr($body, 0, 100),
        'created_at' => $now,
    ]);

    json_out([
        'success'    => true,
        'id'         => $newRef->id(),
        'author'     => $_SESSION['name'],
        'created_at' => date('Y-m-d H:i:s'),
    ], 201);
}

// DELETE — delete own comment (or admin deletes any)
if ($method === 'DELETE') {
    if (!$id) json_out(['error' => 'ID required'], 400);

    $snap = $firestore->collection('comments')->document($id)->snapshot();
    if (!$snap->exists()) json_out(['error' => 'Not found'], 404);

    $comment = $snap->data();

    if ($_SESSION['role'] !== 'admin' && (string)$comment['user_id'] !== (string)$_SESSION['user_id']) {
        json_out(['error' => 'Not allowed'], 403);
    }

    $firestore->collection('comments')->document($id)->delete();

    // Decrement comment_count on task
    if (!empty($comment['task_id'])) {
        $firestore->collection('tasks')->document($comment['task_id'])->update([
            ['path' => 'comment_count', 'value' => new FirestoreIncrement(-1)],
        ]);
    }

    json_out(['success' => true]);
}
