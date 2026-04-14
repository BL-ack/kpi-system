<?php
// api/ai_parse.php
header('Content-Type: application/json');

// Enable error reporting for debugging (turn off in production)
error_reporting(E_ALL);
ini_set('display_errors', 0); 

$input = json_decode(file_get_contents('php://input'), true);
$userText = $input['text'] ?? '';

if (!$userText) {
    echo json_encode(['error' => 'No text provided']);
    exit;
}

// Your provided Key
$apiKey = "AIzaSyDaBLU6DlnXCUL_DcYApEbiMU9Wu9e80yo";
$url = "https://generativelanguage.googleapis.com/v1/models/gemini-2.5-flash-lite:generateContent?key=" . $apiKey;

$prompt = "Convert this task description into a structured JSON object. 
Context: Owners are 'A' (Backend/AI) or 'B' (Ops/Reporting). 
Priorities are 'high', 'med', or 'low'.
Text: \"$userText\"

Return ONLY a raw JSON object. Do not include markdown formatting.
Format:
{
  \"name\": \"Short title\",
  \"owner\": \"A or B\",
  \"priority\": \"high/med/low\",
  \"category\": \"Single word category\",
  \"scope\": \"Detailed description\",
  \"subtasks\": [\"task 1\", \"task 2\", \"task 3\"]
}";

$data = ["contents" => [["parts" => [["text" => $prompt]]]]];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

// FIX 1: Bypass SSL issues common in local development (XAMPP/WAMP)
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$response = curl_exec($ch);
$err = curl_error($ch);
curl_close($ch);

if ($err) {
    echo json_encode(['error' => 'cURL Error: ' . $err]);
    exit;
}

$result = json_decode($response, true);

// FIX 2: Check if API returned an error (like invalid key or safety block)
if (!isset($result['candidates'][0]['content']['parts'][0]['text'])) {
    echo json_encode(['error' => 'AI Response empty', 'debug' => $result]);
    exit;
}

$rawJson = $result['candidates'][0]['content']['parts'][0]['text'];

// FIX 3: More aggressive JSON cleaning
$cleanJson = trim($rawJson);
$cleanJson = str_replace(['```json', '```'], '', $cleanJson);
$cleanJson = trim($cleanJson);

// Validate that it's actually JSON before sending to frontend
if (json_decode($cleanJson)) {
    echo $cleanJson;
} else {
    echo json_encode(['error' => 'AI returned invalid JSON formatting', 'raw' => $rawJson]);
}
?>