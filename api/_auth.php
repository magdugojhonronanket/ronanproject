<?php
// HELPER: session login, roles, CORS and the small functions every endpoint uses. Not an endpoint.
// Works on top of the template's db.php (db(), json_out(), json_in(), load_config()).
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
require_once __DIR__ . '/db.php';

// ---- CORS: only needed when React runs on another origin (Vite on :5173) ----
$__cfg     = load_config();
$__allowed = $__cfg['allowed_origins'] ?? [];
$__origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($__origin !== '' && in_array($__origin, $__allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $__origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

// ---- Session (the login lives in a cookie) ----
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
    'lifetime' => 0,        // mawala inig sirado sa browser
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',

        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

// ---- Small helpers used by every endpoint ----
function json_body(): array {
    return json_in();
}

function fail(int $code, string $message) {
    json_out(['error' => $message], $code);
}

function method_not_allowed(array $allowed) {
    header('Allow: ' . implode(', ', $allowed));
    fail(405, 'Method not allowed. Use: ' . implode(', ', $allowed));
}

// ?page=2&per_page=10  ->  [page, per, offset]  (always integers, safe for LIMIT)
function page_params(): array {
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per  = (int)($_GET['per_page'] ?? ($_GET['per'] ?? 10));
    if ($per < 1)   $per = 10;
    if ($per > 100) $per = 100;
    return [$page, $per, ($page - 1) * $per];
}

function paged_out(array $rows, int $total, int $page, int $per): void {
    json_out([
        'data'        => $rows,
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $per,
        'total_pages' => (int)ceil($total / max(1, $per)),
    ]);
}

// ---- Login and roles ----
// Reads the user from the database on every request, so a deleted user or a changed role takes effect at once.
function current_user(): ?array {
    static $user = false;
    if ($user !== false) return $user;
    $user = null;
    $id = (int)($_SESSION['user_id'] ?? 0);
    if ($id > 0) {
        $st = db()->prepare('SELECT id, name, username, role FROM users WHERE id = ?');
        $st->execute([$id]);
        $user = $st->fetch() ?: null;
    }
    return $user;
}

function require_login(): array {
    $u = current_user();
    if (!$u) fail(401, 'Please log in first');
    return $u;
}

function require_role(array $roles): array {
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) fail(403, 'You are not allowed to do this');
    return $u;
}
