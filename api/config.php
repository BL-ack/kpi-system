<?php
require_once __DIR__ . '/firestore_rest.php';

define('APP_SECRET', 'w6H1TKSqYgJQGVNKTZlfqdwRHlp9F2Gn');

$credPath  = getenv('FIREBASE_CREDENTIALS') ?: __DIR__ . '/../serviceAccountKey.json';
$firestore = new FirestoreRest($credPath);

// ── Firestore-backed session handler ─────────────────────────────────────────
// Stores sessions in the `sessions` collection so they survive Cloud Run
// restarts and are shared across all instances.

class FirestoreSessionHandler implements SessionHandlerInterface {
    public function __construct(private FirestoreRest $db) {}

    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }

    public function read(string $id): string|false {
        $snap = $this->db->collection('sessions')->document($id)->snapshot();
        return $snap->exists() ? ($snap->data()['d'] ?? '') : '';
    }

    public function write(string $id, string $data): bool {
        $lifetime = (int)(ini_get('session.gc_maxlifetime') ?: 28800);
        $this->db->collection('sessions')->document($id)->set([
            'd'  => $data,
            'ts' => new DateTimeImmutable('+' . $lifetime . ' seconds'),
        ]);
        return true;
    }

    public function destroy(string $id): bool {
        $this->db->collection('sessions')->document($id)->delete();
        return true;
    }

    // GC is handled by Firestore TTL policy on the `ts` field (set in console)
    // rather than PHP's gc — no-op here.
    public function gc(int $max_lifetime): int|false { return 0; }
}

session_set_save_handler(new FirestoreSessionHandler($firestore), true);
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.gc_maxlifetime', 28800);  // 8 hours
session_start();

// ── Auth helpers ──────────────────────────────────────────────────────────────

function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function require_auth() {
    if (empty($_SESSION['user_id'])) json_out(['error' => 'Not authenticated'], 401);
}

function require_admin() {
    require_auth();
    if ($_SESSION['role'] !== 'admin') json_out(['error' => 'Admin only'], 403);
}

// ── Firestore helpers ─────────────────────────────────────────────────────────

// Recursively convert Firestore Timestamps to strings, preserve everything else
function fs_normalize($value, string $field = '') {
    if ($value === null) return null;
    if ($value instanceof DateTimeInterface) {
        $dateOnlyFields = ['due_date', 'start_date'];
        $fmt = in_array($field, $dateOnlyFields) ? 'Y-m-d' : 'Y-m-d H:i:s';
        return $value->format($fmt);
    }
    if (is_array($value)) {
        $out = [];
        foreach ($value as $k => $v) $out[$k] = fs_normalize($v, $k);
        return $out;
    }
    return $value;
}

// Convert a Firestore snapshot to a plain array the frontend can use.
// Returns null if the document does not exist.
function fs_to_array($snap): ?array {
    if (!$snap->exists()) return null;
    $data = $snap->data();
    $norm = [];
    foreach ($data as $k => $v) $norm[$k] = fs_normalize($v, $k);
    // Expose mysql_id as `id` for frontend compatibility
    $norm['id'] = isset($norm['mysql_id']) ? (int)$norm['mysql_id'] : (int)$snap->id();
    return $norm;
}

// Get the next sequential integer ID for a root collection (max mysql_id + 1).
// Safe for low-traffic internal tools; use a transaction counter for high concurrency.
function fs_next_id(string $collection): int {
    global $firestore;
    $docs = $firestore->collection($collection)
        ->orderBy('mysql_id', 'DESC')->limit(1)->documents();
    foreach ($docs as $doc) {
        if ($doc->exists()) return (int)($doc->data()['mysql_id'] ?? 0) + 1;
    }
    return 1;
}

function fs_server_time(): DateTimeImmutable {
    return new DateTimeImmutable();
}

function fs_date(?string $dateStr): ?DateTimeImmutable {
    if (!$dateStr) return null;
    return new DateTimeImmutable($dateStr);
}

// CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
