<?php
require_once 'config.php';
header('Content-Type: application/json');
require_auth();

// ── Determine if member (restrict to own data) ────────────────────────────
$isMember   = $_SESSION['role'] !== 'admin';
$ownerCode  = $_SESSION['owner_code'] ?? null;

$ownerWhere      = $isMember ? "AND t.owner = " . $pdo->quote($ownerCode) : "";
$ownerWhereClean = $isMember ? "WHERE t.owner = " . $pdo->quote($ownerCode) : "";

// ── 1. Task Volume Over Time ──────────────────────────────────────────────
$stmt = $pdo->query("
    SELECT
        DATE_FORMAT(DATE_SUB(created_at, INTERVAL (DAYOFWEEK(created_at)+5)%7 DAY), '%Y-%m-%d') AS week_start,
        COUNT(*) AS created
    FROM tasks t
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 WEEK)
    $ownerWhere
    GROUP BY week_start
    ORDER BY week_start ASC
");
$volumeRaw = $stmt->fetchAll();

$stmt2 = $pdo->query("
    SELECT
        DATE_FORMAT(DATE_SUB(updated_at, INTERVAL (DAYOFWEEK(updated_at)+5)%7 DAY), '%Y-%m-%d') AS week_start,
        COUNT(*) AS completed
    FROM tasks t
    WHERE status = 'done'
      AND updated_at >= DATE_SUB(NOW(), INTERVAL 12 WEEK)
    $ownerWhere
    GROUP BY week_start
    ORDER BY week_start ASC
");
$completionsRaw = $stmt2->fetchAll();

// Fill missing weeks and merge (unchanged)
$weeks = [];
for ($i = 11; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("monday -{$i} weeks"));
    $weeks[$d] = ['week_start' => $d, 'created' => 0, 'completed' => 0,
                  'label' => date('d M', strtotime($d))];
}
foreach ($volumeRaw      as $r) { if (isset($weeks[$r['week_start']])) $weeks[$r['week_start']]['created']   = (int)$r['created'];   }
foreach ($completionsRaw as $r) { if (isset($weeks[$r['week_start']])) $weeks[$r['week_start']]['completed'] = (int)$r['completed']; }
$volumeData = array_values($weeks);

// ── 3. Status Breakdown by Owner ──────────────────────────────────────────
$stmt = $pdo->query("
    SELECT
        t.owner,
        u.name AS owner_name,
        t.status,
        COUNT(*) AS cnt
    FROM tasks t
    LEFT JOIN users u ON u.owner_code = t.owner AND u.role = 'member'
    " . ($isMember ? "WHERE t.owner = " . $pdo->quote($ownerCode) : "") . "
    GROUP BY t.owner, u.name, t.status
    ORDER BY t.owner, t.status
");
$rows = $stmt->fetchAll();
$ownerMap = [];
foreach ($rows as $r) {
    $oc = $r['owner'];
    if (!isset($ownerMap[$oc])) {
        $ownerMap[$oc] = ['owner' => $oc, 'name' => $r['owner_name'] ?: $oc,
                          'todo' => 0, 'inprog' => 0, 'done' => 0, 'total' => 0];
    }
    $ownerMap[$oc][$r['status']] = (int)$r['cnt'];
    $ownerMap[$oc]['total'] += (int)$r['cnt'];
}
$ownerData = array_values($ownerMap);

// ── 5. Activity Heatmap ───────────────────────────────────────────────────
$stmt = $pdo->query("
    SELECT DATE(created_at) AS day, COUNT(*) AS activity
    FROM tasks t
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 8 WEEK)
    $ownerWhere
    GROUP BY DATE(created_at)
    UNION ALL
    SELECT DATE(updated_at) AS day, COUNT(*) AS activity
    FROM tasks t
    WHERE updated_at >= DATE_SUB(NOW(), INTERVAL 8 WEEK)
      AND updated_at != created_at
    $ownerWhere
    GROUP BY DATE(updated_at)
");
$heatRaw = $stmt->fetchAll();

// Aggregate + build grid (unchanged)
$heatMap = [];
foreach ($heatRaw as $r) {
    $heatMap[$r['day']] = ($heatMap[$r['day']] ?? 0) + (int)$r['activity'];
}

$heatGrid = [];
$maxActivity = 0;
for ($w = 7; $w >= 0; $w--) {
    $weekData = [];
    for ($d = 0; $d <= 6; $d++) {
        $date = date('Y-m-d', strtotime("monday -{$w} weeks +{$d} days"));
        $act  = $heatMap[$date] ?? 0;
        if ($act > $maxActivity) $maxActivity = $act;
        $weekData[] = ['date' => $date, 'day' => date('D', strtotime($date)), 'activity' => $act];
    }
    $heatGrid[] = ['week_label' => date('d M', strtotime("monday -{$w} weeks")), 'days' => $weekData];
}

json_out([
    'volume'  => $volumeData,
    'owners'  => $ownerData,
    'heatmap' => ['grid' => $heatGrid, 'max' => $maxActivity],
]);