<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$name = trim(strip_tags((string)($data['name'] ?? '')));
$company = trim(strip_tags((string)($data['company'] ?? '')));
$email = trim(filter_var((string)($data['email'] ?? ''), FILTER_SANITIZE_EMAIL));
$phone = trim(strip_tags((string)($data['phone'] ?? '')));
$service = trim(strip_tags((string)($data['service'] ?? '')));
$message = trim(strip_tags((string)($data['message'] ?? '')));

if ($name === '' || $email === '' || $message === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing required fields']);
    exit;
}

$dataDir = dirname(__DIR__, 2) . '/admin/data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0755, true);
}
$leadsFile = $dataDir . '/leads.json';
$leads = [];
if (file_exists($leadsFile)) {
    $decoded = json_decode(file_get_contents($leadsFile), true);
    if (is_array($decoded)) $leads = $decoded;
}

$lead = [
    'id' => 'L' . time() . '_' . substr(bin2hex(random_bytes(3)), 0, 6),
    'name' => mb_substr($name, 0, 120),
    'company' => mb_substr($company, 0, 120),
    'email' => mb_substr($email, 0, 160),
    'phone' => mb_substr($phone, 0, 40),
    'service' => mb_substr($service, 0, 100),
    'message' => mb_substr($message, 0, 2000),
    'status' => 'new',
    'created_at' => date('Y-m-d H:i:s'),
    'ip' => $_SERVER['REMOTE_ADDR'] ?? ''
];

array_unshift($leads, $lead);
if (count($leads) > 500) {
    $leads = array_slice($leads, 0, 500);
}

file_put_contents($leadsFile, json_encode($leads, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);

echo json_encode(['ok' => true, 'id' => $lead['id']]);
