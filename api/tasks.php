<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

// ── GET — fetch tasks (with subtasks + comment count) ──────────────────────
if ($method === 'GET') {

    if ($id) {
        // Single task with full subtasks + comments
        $stmt = $pdo->prepare('SELECT * FROM tasks WHERE id = ?');
        $stmt->execute([$id]);
        $task = $stmt->fetch();
        if (!$task) json_out(['error' => 'Not found'], 404);

        $stmt = $pdo->prepare('SELECT * FROM subtasks WHERE task_id = ? ORDER BY sort_order');
        $stmt->execute([$id]);
        $task['subtasks'] = $stmt->fetchAll();

        $stmt = $pdo->prepare(
            'SELECT c.*, u.name AS author FROM comments c
             JOIN users u ON u.id = c.user_id
             WHERE c.task_id = ? ORDER BY c.created_at ASC'
        );
        $stmt->execute([$id]);
        $task['comments'] = $stmt->fetchAll();

        json_out($task);
    }

    // Task list with subtask completion counts
    $where  = ['t.trashed = 0'];   // ← exclude trashed tasks from all normal views
    $params = [];

    if (!empty($_GET['owner'])) {
        $where[] = 't.owner = ?';
        $params[] = $_GET['owner'];
    }
    if (!empty($_GET['status'])) {
        $where[] = 't.status = ?';
        $params[] = $_GET['status'];
    }
    if (!empty($_GET['priority'])) {
        $where[] = 't.priority = ?';
        $params[] = $_GET['priority'];
    }

    $joinUsers = '';
    if (!empty($_GET['department'])) {
        $joinUsers = ' JOIN users u ON u.owner_code = t.owner';
        $where[]   = 'u.department = ?';
        $params[]  = $_GET['department'];
    }

    $sql = 'SELECT t.*,
                   (SELECT COUNT(*) FROM subtasks s WHERE s.task_id = t.id) AS sub_total,
                   (SELECT COUNT(*) FROM subtasks s WHERE s.task_id = t.id AND s.is_done = 1) AS sub_done,
                   (SELECT COUNT(*) FROM comments c WHERE c.task_id = t.id) AS comment_count
            FROM tasks t'
            . $joinUsers
            . ' WHERE ' . implode(' AND ', $where)
            . ' ORDER BY t.owner ASC, t.task_number ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();

    // KPI summary
    $kpi = ['total'=>0,'todo'=>0,'inprog'=>0,'done'=>0];
    foreach ($tasks as $t) {
        $kpi['total']++;
        $kpi[$t['status']]++;
    }

    json_out(['tasks' => $tasks, 'kpi' => $kpi]);
}

// ── POST — create new task ─────────────────────────────────────────────────
if ($method === 'POST') {
    // Members can only create tasks for themselves
    if ($_SESSION['role'] !== 'admin') {
        $input['owner'] = $_SESSION['owner_code']; // force their own owner code
    }

    $required = ['owner','name','scope','category','priority'];
    foreach ($required as $f) {
        if (empty($input[$f])) json_out(['error' => "Field '$f' is required"], 400);
    }

    // Next task_number
    $max = $pdo->query('SELECT MAX(task_number) FROM tasks')->fetchColumn();

    $stmt = $pdo->prepare(
        'INSERT INTO tasks (task_number,owner,name,scope,category,priority,status,due_date,trashed)
         VALUES (?,?,?,?,?,?,?,?,0)'
    );
    $stmt->execute([
        ($max + 1),
        strtoupper($input['owner']),
        $input['name'],
        $input['scope'],
        $input['category'],
        $input['priority'],
        $input['status'] ?? 'todo',
        $input['due_date'] ?? null,
    ]);
    $newId = $pdo->lastInsertId();

    // Insert subtasks if provided
    if (!empty($input['subtasks']) && is_array($input['subtasks'])) {
        $sub = $pdo->prepare('INSERT INTO subtasks (task_id,label,sort_order) VALUES (?,?,?)');
        foreach ($input['subtasks'] as $i => $label) {
            if (trim($label)) $sub->execute([$newId, trim($label), $i + 1]);
        }
    }

    // Log
    $log = $pdo->prepare('INSERT INTO activity_log (task_id,user_id,action,detail) VALUES (?,?,?,?)');
    $log->execute([$newId, $_SESSION['user_id'], 'task_created', $input['name']]);

    json_out(['success' => true, 'id' => $newId], 201);
}

// ── PUT — update task ──────────────────────────────────────────────────────
if ($method === 'PUT') {
    if (!$id) json_out(['error' => 'ID required'], 400);

    // Fetch existing task
    $stmt = $pdo->prepare('SELECT * FROM tasks WHERE id = ?');
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) json_out(['error' => 'Not found'], 404);

    // Members can only update status of their own tasks
    if ($_SESSION['role'] !== 'admin') {
        if ($_SESSION['owner_code'] !== $existing['owner']) {
            json_out(['error' => 'You can only update your own tasks'], 403);
        }
        // Members can only change status
        $allowedFields = ['status'];
    } else {
        $allowedFields = ['name','scope','category','priority','status','due_date','owner','trashed','trashed_at'];
    }

    $updates = [];
    $params  = [];
    foreach ($allowedFields as $f) {
        if (array_key_exists($f, $input)) {
            $updates[] = "$f = ?";
            $params[]  = $input[$f];
        }
    }

    if ($updates) {
        $params[] = $id;
        $pdo->prepare('UPDATE tasks SET ' . implode(', ', $updates) . ' WHERE id = ?')
            ->execute($params);
    }

    // Log status change
    if (isset($input['status']) && $input['status'] !== $existing['status']) {
        $log = $pdo->prepare('INSERT INTO activity_log (task_id,user_id,action,detail) VALUES (?,?,?,?)');
        $log->execute([$id, $_SESSION['user_id'], 'status_changed',
            $existing['status'] . ' → ' . $input['status']]);
    }

    json_out(['success' => true]);
}

// ── DELETE — delete task (admin only) ─────────────────────────────────────
if ($method === 'DELETE') {
    require_admin();
    if (!$id) json_out(['error' => 'ID required'], 400);

    $pdo->prepare('DELETE FROM tasks WHERE id = ?')->execute([$id]);
    json_out(['success' => true]);
}