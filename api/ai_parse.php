<?php
// api/ai_parse.php
header('Content-Type: application/json');

error_reporting(E_ALL);
ini_set('display_errors', 0);

$input = json_decode(file_get_contents('php://input'), true);
$userText = $input['text'] ?? '';

if (!$userText) {
    echo json_encode(['error' => 'No text provided']);
    exit;
}

$today        = date('Y-m-d');
$today_day    = date('l');        // e.g. "Thursday"
$today_month  = date('F Y');     // e.g. "May 2026"

// Pre-compute relative date references so the model never has to calculate them
$todayDow  = (int)date('N');  // 1=Mon … 7=Sun
$dayNames  = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
$dateRefs  = "Pre-computed date references — use these exact values, do not recalculate:\n";
$dateRefs .= "  \"today\"      → $today\n";
$dateRefs .= "  \"tomorrow\"   → " . date('Y-m-d', strtotime('+1 day')) . "\n";
$dateRefs .= "  \"next week\"  → " . date('Y-m-d', strtotime('next Monday')) . " (Monday)\n";
foreach ($dayNames as $idx => $name) {
    $targetDow = $idx + 1;
    $thisDiff  = ($targetDow - $todayDow + 7) % 7;  // 0 = today, >0 = days until next occurrence
    $nextDiff  = $thisDiff === 0 ? 7 : $thisDiff;   // "next X" is always ≥1 day ahead
    $nextDate  = date('Y-m-d', strtotime("+$nextDiff days"));
    $thisDate  = $thisDiff === 0 ? $today : date('Y-m-d', strtotime("+$thisDiff days"));
    $dateRefs .= "  \"next $name\"  → $nextDate\n";
    $dateRefs .= "  \"this $name\"  → $thisDate\n";
}

$apiKey = "AIzaSyDaBLU6DlnXCUL_DcYApEbiMU9Wu9e80yo";
$url = "https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash-lite:generateContent?key=" . $apiKey;

$prompt = <<<PROMPT
You are a project planning assistant. Convert the task description below into a fully structured JSON plan.

Today's date: $today ($today_day, $today_month)
Owner context: 'A' = Backend/AI dev, 'B' = Ops/Reporting

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
INSTRUCTIONS
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━

1. TASK FIELDS
   - name: Short, action-oriented title (max 60 chars)
   - requested_by: Name of the person who requested this task, if mentioned. Otherwise null.
   - owner: "A" or "B" based on context
   - priority: "high", "med", or "low"
   - category: e.g. "API / Integration", "Reporting", "DevOps"
   - scope: 1–2 sentence description of what this task covers
   - start_date:
       • If the user mentions a start date or relative expression → resolve to YYYY-MM-DD:
           "today"       → $today
           "tomorrow"    → $today + 1 day
           "this Friday" → the Friday of the current week (if today is Friday, use today)
           "next week"   → the Monday of next calendar week
           "next [day]"  → that weekday in the next 7 days
           "in N days"   → $today + N days
           "in N weeks"  → $today + N×7 days
           "on the Nth"  → Nth of current month (next month if that date has already passed)
       • If no start date is mentioned → null
   - due_date:
       • If the user mentions a specific date → use that as the hard deadline (YYYY-MM-DD)
       • If NO date is mentioned → set this to the last subtask's due_date (never null)

2. SUBTASKS — Generate 4 to 8 logical, sequential subtasks
   Each subtask must have:
   - id: Unix timestamp in milliseconds as integer (e.g. 1746441600000), increment by 1 for each subtask to ensure uniqueness
   - label: Clear, actionable step (start with a verb)
   - start_date: Estimated start date (YYYY-MM-DD). Use the task's start_date as the anchor if specified; otherwise use today ($today). Account for depends_on chains.
   - due_date: Estimated completion date (YYYY-MM-DD), typically 1–5 days after start_date depending on complexity
   - milestone: true if this subtask is a key deliverable or checkpoint, false otherwise
   - depends_on: array of subtask id(s) this step depends on, or [] if it's independent

3. DATE LOGIC — Two situations:

   ANCHOR DATE: If the task has a start_date, ALL subtasks must start on or after it.
   If the task has no start_date, use today ($today) as the anchor.
   Call this ANCHOR.

   SITUATION A — User provides a due date:
   - Use that date as the hard deadline for the overall task's due_date
   - All subtasks must start on or after ANCHOR and finish on or before the task due date
   - Spread subtasks proportionally across the window [ANCHOR … due_date]
   - The final subtask's due_date must equal the task due_date

   SITUATION B — User does NOT provide a due date:
   - Decide a realistic overall timeline based on task complexity:
       • Simple task (1–3 subtasks, clear steps) → ~1 week from ANCHOR
       • Medium task (4–6 subtasks, some dev work) → ~2 weeks from ANCHOR
       • Complex task (7+ subtasks, integrations, reviews) → ~3–4 weeks from ANCHOR
   - Set the task's due_date to match the last subtask's due_date
   - Spread subtasks across the window [ANCHOR … due_date]

   FOR BOTH SITUATIONS:
   - First subtask starts on ANCHOR (never before it, even if ANCHOR is in the future)
   - Each dependent subtask starts 1 day after its dependency's due_date
   - Realistic durations: quick checks/reviews = 1 day, dev/build = 2–3 days, testing = 1–2 days
   - Mark milestone: true for the first deliverable, any major handoff, and the final completion step

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
DATE REFERENCE TABLE
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
$dateRefs
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
TASK DESCRIPTION
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
"$userText"

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
OUTPUT FORMAT — Return ONLY valid JSON, no markdown, no explanation:
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
{
  "name": "Short task title",
  "owner": "A",
  "priority": "high",
  "category": "Category Name",
  "scope": "What this task covers in 1-2 sentences.",
  "requested_by": "Name or null",
  "start_date": "YYYY-MM-DD or null",
  "due_date": "YYYY-MM-DD or null",
  "subtasks": [
    {
      "id": 1746441600000,
      "label": "Verb-first action step",
      "start_date": "YYYY-MM-DD",
      "due_date": "YYYY-MM-DD",
      "milestone": false,
      "depends_on": []
    },
    {
      "id": 1746441601000,
      "label": "Next step after st-1",
      "start_date": "YYYY-MM-DD",
      "due_date": "YYYY-MM-DD",
      "milestone": true,
      "depends_on": [1746441600000]
    }
  ]
}
PROMPT;

$data = ["contents" => [["parts" => [["text" => $prompt]]]]];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$response = curl_exec($ch);
$err = curl_error($ch);
curl_close($ch);

if ($err) {
    echo json_encode(['error' => 'cURL Error: ' . $err]);
    exit;
}

$result = json_decode($response, true);

if (!isset($result['candidates'][0]['content']['parts'][0]['text'])) {
    echo json_encode(['error' => 'AI Response empty', 'debug' => $result]);
    exit;
}

$rawJson = $result['candidates'][0]['content']['parts'][0]['text'];

// Aggressive JSON cleaning
$cleanJson = trim($rawJson);
$cleanJson = preg_replace('/^```json\s*/i', '', $cleanJson);
$cleanJson = preg_replace('/^```\s*/i', '', $cleanJson);
$cleanJson = preg_replace('/\s*```$/i', '', $cleanJson);
$cleanJson = trim($cleanJson);

$parsed = json_decode($cleanJson, true);

if ($parsed) {
    // Normalise task-level start_date
    $parsed['start_date'] = $parsed['start_date'] ?? null;

    // Normalise subtasks: ensure every subtask has all expected keys
    if (isset($parsed['subtasks']) && is_array($parsed['subtasks'])) {
        foreach ($parsed['subtasks'] as &$sub) {
            $sub['id']         = isset($sub['id']) ? (int)$sub['id'] : (int)(microtime(true) * 1000);
            $sub['start_date'] = $sub['start_date'] ?? null;
            $sub['due_date']   = $sub['due_date']   ?? null;
            $sub['milestone']  = isset($sub['milestone']) ? (bool)$sub['milestone'] : false;
            $sub['depends_on'] = isset($sub['depends_on']) ? array_map('intval', (array)$sub['depends_on']) : [];
        }
        unset($sub);
    }
    echo json_encode($parsed);
} else {
    echo json_encode(['error' => 'AI returned invalid JSON', 'raw' => $rawJson]);
}
?>