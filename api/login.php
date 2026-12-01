<?php
// POST {"username": "...", "password": "..."}  ->  logs in and returns the user (no password).
require_once __DIR__ . '/_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') method_not_allowed(['POST']);

$b        = json_body();
$username = trim((string)($b['username'] ?? ''));
$password = (string)($b['password'] ?? '');
if ($username === '' || $password === '') fail(422, 'username and password are required');

$st = db()->prepare('SELECT id, name, username, password_hash, role FROM users WHERE username = ?');
$st->execute([$username]);
$u = $st->fetch();

// Same message for "no such user" and "wrong password" so nobody can guess usernames.
if (!$u || !password_verify($password, $u['password_hash'])) fail(401, 'Wrong username or password');

session_regenerate_id(true);
$_SESSION['user_id'] = (int)$u['id'];
unset($u['password_hash']);
json_out($u);
