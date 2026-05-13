<?php
require_once 'config.php';
header('Content-Type: application/json');

require_auth();

// GET — return all users that have an owner_code (i.e. task owners)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $docs = $firestore->collection('users')->documents();

    $owners = [];
    foreach ($docs as $doc) {
        if (!$doc->exists()) continue;
        $u = fs_to_array($doc);
        if (empty($u['owner_code'])) continue;
        $owners[] = [
            'id'         => $u['id'],
            'name'       => $u['name'],
            'owner_code' => $u['owner_code'],
            'department' => $u['department'] ?? null,
        ];
    }

    usort($owners, fn($a, $b) => strcmp($a['owner_code'], $b['owner_code']));
    json_out(['owners' => $owners]);
}
