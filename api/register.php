<?php
header("Access-Control-Allow-Origin: http://localhost:5173");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Content-Type: application/json");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

require __DIR__ . "/_db.php"; // dapat naay $pdo (PDO connection sa magdugo_parkslot)

$data = json_decode(file_get_contents("php://input"), true) ?? [];
$name = trim($data['name'] ?? '');
$username = trim($data['username'] ?? '');
$password = $data['password'] ?? '';

if ($name === '' || strlen($name) > 100) {
    http_response_code(422);
    echo json_encode(["error" => "Name is required (max 100 characters)."]);
    exit;
}
if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) {
    http_response_code(422);
    echo json_encode(["error" => "Username must be 3-30 characters (letters, numbers, . _ -)."]);
    exit;
}
if (strlen($password) < 6) {
    http_response_code(422);
    echo json_encode(["error" => "Password must be at least 6 characters."]);
    exit;
}

$check = $pdo->prepare("SELECT id FROM users WHERE username = ?");
$check->execute([$username]);
if ($check->fetch()) {
    http_response_code(409);
    echo json_encode(["error" => "Username already taken."]);
    exit;
}

// role kanunay 'driver'; dili mosalig sa role gikan sa frontend
$hash = password_hash($password, PASSWORD_DEFAULT);
$ins = $pdo->prepare(
    "INSERT INTO users (name, username, password_hash, role) VALUES (?, ?, ?, 'driver')"
);
$ins->execute([$name, $username, $hash]);

http_response_code(201);
echo json_encode(["message" => "Registered successfully"]);