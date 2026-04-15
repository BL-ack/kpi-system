<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];

// GET — return all members who have an owner_code (i.e. are task owners)
if ($method === 'GET') {
    $stmt = $pdo->query(
        "SELECT id, name, owner_code, bio
         FROM users
         WHERE owner_code IS NOT NULL
         ORDER BY owner_code ASC"
    );
    $owners = $stmt->fetchAll();
    json_out(['owners' => $owners]);
}

// PUT — admin can update a user's bio
if ($method === 'PUT') {
    require_admin();
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $id    = isset($_GET['id']) ? (int)$_GET['id'] : null;
    if (!$id) json_out(['error' => 'ID required'], 400);

    $bio = trim($input['bio'] ?? '');
    $pdo->prepare('UPDATE users SET bio = ? WHERE id = ?')->execute([$bio, $id]);
    json_out(['success' => true]);
}