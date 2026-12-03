<?php
// POST {"name": "...", "username": "...", "password": "..."} -> creates a DRIVER account,
// logs the user in, and returns the user (same shape as login.php).
require_once __DIR__ . '/_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') method_not_allowed(['POST']);

$b        = json_body();
$name     = trim((string)($b['name'] ?? ''));
$username = trim((string)($b['username'] ?? ''));
$password = (string)($b['password'] ?? '');

if ($name === '' || strlen($name) > 100) fail(422, 'name is required (max 100 characters)');
if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) {
    fail(422, 'username must be 3-30 letters, numbers, dots, dashes or underscores');
}
if (strlen($password) < 8 || strlen($password) > 72) fail(422, 'password must be 8 to 72 characters');

$pdo = db();
try {
    // role is ALWAYS 'driver' here; the admin role can only be given by an admin in users.php
    $st = $pdo->prepare("INSERT INTO users (name, username, password_hash, role) VALUES (?, ?, ?, 'driver')");
    $st->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) === 1062) fail(409, 'That username is already taken');
    throw $e;
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int)$pdo->lastInsertId();
json_out(current_user(), 201);