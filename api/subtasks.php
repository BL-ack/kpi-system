<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

// PUT — toggle subtask is_done
if ($method === 'PUT') {
    if (!$id) json_out(['error' => 'Subtask ID required'], 400);

    $stmt = $pdo->prepare('SELECT s.*, t.owner FROM subtasks s JOIN tasks t ON t.id = s.task_id WHERE s.id = ?');
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) json_out(['error' => 'Not found'], 404);

    // Check permission
    if ($_SESSION['role'] !== 'admin' && $_SESSION['owner_code'] !== $sub['owner']) {
        json_out(['error' => 'Not allowed'], 403);
    }

    $newVal = isset($input['is_done']) ? (int)$input['is_done'] : ($sub['is_done'] ? 0 : 1);
    $pdo->prepare('UPDATE subtasks SET is_done = ? WHERE id = ?')->execute([$newVal, $id]);

    json_out(['success' => true, 'is_done' => $newVal]);
}

// POST — add new subtask
if ($method === 'POST') {
    $taskId = (int)($input['task_id'] ?? 0);
    $label  = trim($input['label'] ?? '');
    if (!$taskId || !$label) json_out(['error' => 'task_id and label required'], 400);

    $max = $pdo->prepare('SELECT MAX(sort_order) FROM subtasks WHERE task_id = ?');
    $max->execute([$taskId]);
    $order = (int)$max->fetchColumn() + 1;

    $stmt = $pdo->prepare('INSERT INTO subtasks (task_id,label,sort_order) VALUES (?,?,?)');
    $stmt->execute([$taskId, $label, $order]);

    json_out(['success' => true, 'id' => $pdo->lastInsertId()], 201);
}

// DELETE — remove subtask (admin only)
if ($method === 'DELETE') {
    if (!$id) json_out(['error' => 'ID required'], 400);
    $pdo->prepare('DELETE FROM subtasks WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);
}
