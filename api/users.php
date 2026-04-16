<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

$method = $_SERVER['REQUEST_METHOD'];

// GET — return all members who have an owner_code (i.e. are task owners)
if ($method === 'GET') {
    $stmt = $pdo->query(
        "SELECT id, name, owner_code, department
         FROM users
         WHERE owner_code IS NOT NULL
         ORDER BY owner_code ASC"
    );
    $owners = $stmt->fetchAll();
    json_out(['owners' => $owners]);
}
