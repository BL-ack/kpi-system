<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query(
        'SELECT t.*,
            (SELECT COUNT(*) FROM subtasks s WHERE s.task_id = t.id) AS sub_total,
            (SELECT COUNT(*) FROM subtasks s WHERE s.task_id = t.id AND s.is_done = 1) AS sub_done,
            (SELECT COUNT(*) FROM comments c WHERE c.task_id = t.id) AS comment_count
         FROM tasks t
         WHERE t.trashed = 1
         ORDER BY t.trashed_at DESC'
    );
    json_out(['tasks' => $stmt->fetchAll()]);
}

$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? '';
$id     = intval($input['id'] ?? 0);

if ($action === 'trash') {
    $pdo->prepare('UPDATE tasks SET trashed = 1, trashed_at = NOW() WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);

} elseif ($action === 'restore') {
    $pdo->prepare('UPDATE tasks SET trashed = 0, trashed_at = NULL WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);

} elseif ($action === 'delete') {
    require_admin();
    $pdo->prepare('DELETE FROM tasks WHERE id = ? AND trashed = 1')->execute([$id]);
    json_out(['success' => true]);

} elseif ($action === 'empty') {
    require_admin();
    $pdo->prepare('DELETE FROM tasks WHERE trashed = 1')->execute();
    json_out(['success' => true]);

} else {
    json_out(['error' => 'Invalid action'], 400);
}