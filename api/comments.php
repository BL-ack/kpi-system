<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

// POST — add comment
if ($method === 'POST') {
    $taskId = (int)($input['task_id'] ?? 0);
    $body   = trim($input['body'] ?? '');
    if (!$taskId || !$body) json_out(['error' => 'task_id and body required'], 400);

    $stmt = $pdo->prepare('INSERT INTO comments (task_id,user_id,body) VALUES (?,?,?)');
    $stmt->execute([$taskId, $_SESSION['user_id'], $body]);
    $newId = $pdo->lastInsertId();

    // Log
    $log = $pdo->prepare('INSERT INTO activity_log (task_id,user_id,action,detail) VALUES (?,?,?,?)');
    $log->execute([$taskId, $_SESSION['user_id'], 'comment_added', substr($body, 0, 100)]);

    json_out(['success' => true, 'id' => $newId,
              'author' => $_SESSION['name'],
              'created_at' => date('Y-m-d H:i:s')], 201);
}

// DELETE — delete own comment (or admin deletes any)
if ($method === 'DELETE') {
    if (!$id) json_out(['error' => 'ID required'], 400);

    $stmt = $pdo->prepare('SELECT * FROM comments WHERE id = ?');
    $stmt->execute([$id]);
    $comment = $stmt->fetch();
    if (!$comment) json_out(['error' => 'Not found'], 404);

    if ($_SESSION['role'] !== 'admin' && $comment['user_id'] !== $_SESSION['user_id']) {
        json_out(['error' => 'Not allowed'], 403);
    }

    $pdo->prepare('DELETE FROM comments WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);
}
