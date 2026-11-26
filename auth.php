<?php
// HELPER: sessions, current user, role checks. Not an endpoint.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
require_once __DIR__ . '/_db.php';

session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

// Always re-read the user from the database so a changed role takes effect immediately.
function current_user(): ?array {
    static $user = false;
    if ($user !== false) return $user;
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) return $user = null;
    $st = db()->prepare('SELECT id, name, username, role FROM users WHERE id = ?');
    $st->execute([$id]);
    return $user = ($st->fetch() ?: null);
}

function require_login(): array {
    $u = current_user();
    if (!$u) fail(401, 'Please log in first');
    return $u;
}

function require_role(array $roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) fail(403, 'Your role is not allowed to do this');
    return $u;
}
