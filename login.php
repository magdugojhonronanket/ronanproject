<?php
// POST   = log in      GET = who am I?      DELETE = log out
require_once __DIR__ . '/_auth.php';

switch ($_SERVER['REQUEST_METHOD']) {
    case 'POST':
        $b = json_body();
        $username = trim((string)($b['username'] ?? ''));
        $pass  = (string)($b['password'] ?? '');
        if ($username === '' || $pass === '') fail(422, 'username and password are required');

        $st = db()->prepare('SELECT id, name, username, role, password_hash FROM users WHERE username = ?');
        $st->execute([$username]);
        $u = $st->fetch();
        if (!$u || !password_verify($pass, $u['password_hash'])) {
            fail(401, 'Invalid username or password');   // same message for both cases on purpose
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$u['id'];
        unset($u['password_hash']);
        json_out($u);

    case 'GET':
        json_out(require_login());

    case 'DELETE':
        $_SESSION = [];
        session_destroy();
        json_out(['message' => 'Logged out']);

    default:
        method_not_allowed(['GET', 'POST', 'DELETE']);
}
