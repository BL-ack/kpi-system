<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

// PUT — update subtask (is_done, sort_order, label, dates, milestone, depends_on)
if ($method === 'PUT') {
    if (!$id) json_out(['error' => 'Subtask ID required'], 400);

    $stmt = $pdo->prepare('SELECT s.*, t.owner FROM subtasks s JOIN tasks t ON t.id = s.task_id WHERE s.id = ?');
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) json_out(['error' => 'Not found'], 404);

    if ($_SESSION['role'] !== 'admin' && $_SESSION['owner_code'] !== $sub['owner']) {
        json_out(['error' => 'Not allowed'], 403);
    }

    $allowed = ['is_done', 'sort_order', 'label', 'start_date', 'due_date', 'milestone', 'depends_on'];
    $updates = [];
    $params  = [];

    foreach ($allowed as $f) {
        if (!array_key_exists($f, $input)) continue;

        if ($f === 'is_done') {
            $updates[] = 'is_done = ?';
            $params[]  = (int)$input['is_done'];
        } elseif ($f === 'milestone') {
            $updates[] = 'milestone = ?';
            $params[]  = (int)(bool)$input['milestone'];
        } elseif ($f === 'depends_on') {
            $updates[] = 'depends_on = ?';
            $val = $input['depends_on'];
            $params[] = is_array($val) && count($val) ? json_encode(array_map('intval', $val)) : null;
        } elseif ($f === 'start_date' || $f === 'due_date') {
            $updates[] = "$f = ?";
            $params[]  = $input[$f] ?: null; // empty string → null
        } else {
            $updates[] = "$f = ?";
            $params[]  = $input[$f];
        }
    }

    // Legacy toggle: if only is_done not in input but also not in allowed list hit
    if (empty($updates) && !array_key_exists('is_done', $input)) {
        $newVal = $sub['is_done'] ? 0 : 1;
        $pdo->prepare('UPDATE subtasks SET is_done = ? WHERE id = ?')->execute([$newVal, $id]);
        json_out(['success' => true, 'is_done' => $newVal]);
    }

    if ($updates) {
        $params[] = $id;
        $pdo->prepare('UPDATE subtasks SET ' . implode(', ', $updates) . ' WHERE id = ?')
            ->execute($params);
    }

    $is_done = array_key_exists('is_done', $input) ? (int)$input['is_done'] : (int)$sub['is_done'];
    json_out(['success' => true, 'is_done' => $is_done]);
}

// POST — add new subtask
if ($method === 'POST') {
    $taskId    = (int)($input['task_id'] ?? 0);
    $label     = trim($input['label'] ?? '');
    if (!$taskId || !$label) json_out(['error' => 'task_id and label required'], 400);

    $max = $pdo->prepare('SELECT MAX(sort_order) FROM subtasks WHERE task_id = ?');
    $max->execute([$taskId]);
    $order = (int)$max->fetchColumn() + 1;

    $startDate  = $input['start_date'] ?? null ?: null;
    $dueDate    = $input['due_date']   ?? null ?: null;
    $milestone  = isset($input['milestone'])  ? (int)(bool)$input['milestone']  : 0;
    $depRaw = $input['depends_on'] ?? null;
    if (is_array($depRaw) && count($depRaw)) {
        $dependsOn = json_encode(array_map('intval', $depRaw));
    } elseif (is_string($depRaw) && strlen($depRaw) > 2) {
        $dependsOn = $depRaw; // already JSON string from JS
    } else {
        $dependsOn = null;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO subtasks (task_id, label, sort_order, start_date, due_date, milestone, depends_on)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$taskId, $label, $order, $startDate, $dueDate, $milestone, $dependsOn]);

    json_out(['success' => true, 'id' => $pdo->lastInsertId()], 201);
}

// DELETE — remove subtask
if ($method === 'DELETE') {
    if (!$id) json_out(['error' => 'ID required'], 400);
    $pdo->prepare('DELETE FROM subtasks WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);
}