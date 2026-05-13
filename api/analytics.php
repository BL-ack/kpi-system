<?php
require_once 'config.php';
header('Content-Type: application/json');
require_auth();

$isMember  = $_SESSION['role'] !== 'admin';
$ownerCode = $_SESSION['owner_code'] ?? null;

// Fetch all tasks (non-trashed). Filter by owner if member.
$q = $firestore->collection('tasks')->where('trashed', '=', false);
if ($isMember && $ownerCode) $q = $q->where('owner', '=', $ownerCode);

$allTasks = [];
foreach ($q->documents() as $doc) {
    if ($doc->exists()) $allTasks[] = fs_to_array($doc);
}

// ── Helper: get the Monday of the week for a date string ─────────────────────
function week_monday(string $dateStr): string {
    $ts = strtotime($dateStr);
    // ISO week: Monday = 1
    $dow = (int)date('N', $ts); // 1=Mon ... 7=Sun
    return date('Y-m-d', $ts - ($dow - 1) * 86400);
}

// ── 1. Task Volume Over Time (last 12 weeks) ──────────────────────────────────
$weeks = [];
for ($i = 11; $i >= 0; $i--) {
    $monday = date('Y-m-d', strtotime("monday -{$i} weeks"));
    $weeks[$monday] = [
        'week_start' => $monday,
        'created'    => 0,
        'completed'  => 0,
        'label'      => date('d M', strtotime($monday)),
    ];
}

$cutoff = strtotime('-12 weeks monday');

foreach ($allTasks as $t) {
    $createdStr  = $t['created_at'] ?? null;
    $updatedStr  = $t['updated_at'] ?? null;

    if ($createdStr) {
        $ts = strtotime($createdStr);
        if ($ts >= $cutoff) {
            $m = week_monday(date('Y-m-d', $ts));
            if (isset($weeks[$m])) $weeks[$m]['created']++;
        }
    }

    if ($t['status'] === 'done' && $updatedStr) {
        $ts = strtotime($updatedStr);
        if ($ts >= $cutoff) {
            $m = week_monday(date('Y-m-d', $ts));
            if (isset($weeks[$m])) $weeks[$m]['completed']++;
        }
    }
}
$volumeData = array_values($weeks);

// ── 2. Status Breakdown by Owner ──────────────────────────────────────────────
$ownerMap = [];
foreach ($allTasks as $t) {
    $oc = $t['owner'] ?? '?';
    if (!isset($ownerMap[$oc])) {
        $ownerMap[$oc] = ['owner' => $oc, 'name' => $oc,
                          'todo' => 0, 'inprog' => 0, 'done' => 0, 'total' => 0];
    }
    $status = $t['status'] ?? 'todo';
    $ownerMap[$oc][$status]++;
    $ownerMap[$oc]['total']++;
}

// Enrich owner names from users collection
$userDocs = $firestore->collection('users')
    ->where('owner_code', '!=', null)->documents();
foreach ($userDocs as $doc) {
    if (!$doc->exists()) continue;
    $u  = $doc->data();
    $oc = $u['owner_code'] ?? null;
    if ($oc && isset($ownerMap[$oc])) $ownerMap[$oc]['name'] = $u['name'];
}
$ownerData = array_values($ownerMap);

// ── 3. Activity Heatmap (last 8 weeks) ───────────────────────────────────────
$heatMap = [];
$heatCutoff = strtotime('-8 weeks monday');

foreach ($allTasks as $t) {
    foreach (['created_at', 'updated_at'] as $field) {
        $val = $t[$field] ?? null;
        if (!$val) continue;
        $ts  = strtotime($val);
        if ($ts < $heatCutoff) continue;
        $day = date('Y-m-d', $ts);
        // For updated_at, only count if different from created_at
        if ($field === 'updated_at' && $t['created_at'] === $t['updated_at']) continue;
        $heatMap[$day] = ($heatMap[$day] ?? 0) + 1;
    }
}

$heatGrid    = [];
$maxActivity = 0;
for ($w = 7; $w >= 0; $w--) {
    $weekDays = [];
    for ($d = 0; $d <= 6; $d++) {
        $date = date('Y-m-d', strtotime("monday -{$w} weeks +{$d} days"));
        $act  = $heatMap[$date] ?? 0;
        if ($act > $maxActivity) $maxActivity = $act;
        $weekDays[] = ['date' => $date, 'day' => date('D', strtotime($date)), 'activity' => $act];
    }
    $heatGrid[] = [
        'week_label' => date('d M', strtotime("monday -{$w} weeks")),
        'days'       => $weekDays,
    ];
}

json_out([
    'volume'  => $volumeData,
    'owners'  => $ownerData,
    'heatmap' => ['grid' => $heatGrid, 'max' => $maxActivity],
]);
