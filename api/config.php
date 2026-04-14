<?php
// ============================================================
//  config.php — Database connection
//  EDIT THESE VALUES to match your GoDaddy MySQL credentials
//  Find them in GoDaddy cPanel > MySQL Databases
// ============================================================

define('DB_HOST', 'localhost');         // Usually localhost on GoDaddy
define('DB_NAME', 'kpi_system'); // e.g. mysite_tasks
define('DB_USER', 'root');   // e.g. mysite_admin
define('DB_PASS', '');   // Your MySQL password

define('APP_SECRET', 'change_this_to_a_random_string_32chars'); // Used for session security

// Session config
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
session_start();

// DB Connection (PDO)
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    die(json_encode(['error' => 'Database connection failed.']));
}

// Helper: return JSON and exit
function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// Helper: require login
function require_auth() {
    if (empty($_SESSION['user_id'])) {
        json_out(['error' => 'Not authenticated'], 401);
    }
}

// Helper: require admin
function require_admin() {
    require_auth();
    if ($_SESSION['role'] !== 'admin') {
        json_out(['error' => 'Admin only'], 403);
    }
}

// CORS headers (adjust origin if needed)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
