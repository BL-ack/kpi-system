<?php
require_once 'config.php';
header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];

// GET /api/auth.php — return current session
if ($method === 'GET') {
    if (!empty($_SESSION['user_id'])) {
        json_out([
            'logged_in'  => true,
            'user_id'    => $_SESSION['user_id'],
            'name'       => $_SESSION['name'],
            'role'       => $_SESSION['role'],
            'owner_code' => $_SESSION['owner_code'] ?? null,
        ]);
    } else {
        json_out(['logged_in' => false]);
    }
}

// POST /api/auth.php — login or logout
if ($method === 'POST') {
    $action = $input['action'] ?? '';

    if ($action === 'login') {
        $email    = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';

        if (!$email || !$password) {
            json_out(['error' => 'Email and password required'], 400);
        }

        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            json_out(['error' => 'Invalid email or password'], 401);
        }

        session_regenerate_id(true);
        $_SESSION['user_id']    = $user['id'];
        $_SESSION['name']       = $user['name'];
        $_SESSION['role']       = $user['role'];
        $_SESSION['owner_code'] = $user['owner_code'];

        json_out([
            'success'    => true,
            'name'       => $user['name'],
            'role'       => $user['role'],
            'owner_code' => $user['owner_code'],
        ]);
    }

    if ($action === 'logout') {
        session_destroy();
        json_out(['success' => true]);
    }

    json_out(['error' => 'Unknown action'], 400);
}
