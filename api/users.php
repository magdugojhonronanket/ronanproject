<?php
// Admin: full CRUD on users.   Everyone: read and edit their OWN name and password.
require_once __DIR__ . '/_auth.php';

$user    = require_login();
$pdo     = db();
$isAdmin = $user['role'] === 'admin';
$id      = (int)($_GET['id'] ?? 0);
$roles   = ['driver', 'admin'];

function find_user(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT id, name, username, role, created_at FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}




function check_name($v): string {
    $name = trim((string)$v);
    if ($name === '' || strlen($name) > 100) fail(422, 'name is required (max 100 characters)');
    return $name;
}

function check_username($v): string {
    $username = trim((string)$v);
    if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) {
        fail(422, 'username must be 3-30 letters, numbers, dots, dashes or underscores');
    }
    return $username;
}

function check_password($v): string {
    $password = (string)$v;
    if (strlen($password) < 8 || strlen($password) > 72) fail(422, 'password must be 8 to 72 characters');
    return $password;
}

switch ($_SERVER['REQUEST_METHOD']) {

    // ---------------------------------------------------------------- READ
    case 'GET':
        if ($id) {
            if (!$isAdmin && $id !== (int)$user['id']) fail(403, 'You can only view your own account');
            $u = find_user($pdo, $id);
            if (!$u) fail(404, 'User not found');
            json_out($u);
        }
        if (!$isAdmin) fail(403, 'Only the admin can list users');

        $where = []; $params = [];
        if (!empty($_GET['role'])) {
            if (!in_array($_GET['role'], $roles, true)) fail(422, 'Invalid role filter');
            $where[] = 'role = ?'; $params[] = $_GET['role'];
        }
        if (!empty($_GET['q'])) {
            $where[] = '(name LIKE ? OR username LIKE ?)';
            $params[] = '%' . $_GET['q'] . '%'; $params[] = '%' . $_GET['q'] . '%';
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        [$page, $per, $offset] = page_params();

        $st = $pdo->prepare("SELECT COUNT(*) FROM users $w");
        $st->execute($params);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare("SELECT id, name, username, role, created_at FROM users $w
                             ORDER BY name LIMIT $per OFFSET $offset");
        $st->execute($params);
        paged_out($st->fetchAll(), $total, $page, $per);

    // -------------------------------------------------------------- CREATE
    case 'POST':
        require_role(['admin']);
        $b        = json_body();
        $name     = check_name($b['name'] ?? '');
        $username = check_username($b['username'] ?? '');
        $password = check_password($b['password'] ?? '');
        $role     = $b['role'] ?? 'driver';
        if (!in_array($role, $roles, true)) fail(422, "role must be 'driver' or 'admin'");
        try {
            $st = $pdo->prepare('INSERT INTO users (name, username, password_hash, role) VALUES (?, ?, ?, ?)');
            $st->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) fail(409, 'That username is already taken');
            throw $e;
        }
        json_out(find_user($pdo, (int)$pdo->lastInsertId()), 201);

    // -------------------------------------------------------------- UPDATE
    // Admin: name, username, role, password of anyone.
    // Everyone else: only their OWN name and password (password needs current_password).
    case 'PUT':
        if (!$id) fail(400, 'id is required');
        if (!$isAdmin && $id !== (int)$user['id']) fail(403, 'You can only change your own account');
        $target = find_user($pdo, $id);
        if (!$target) fail(404, 'User not found');

        $b = json_body();
        if (!$isAdmin && (array_key_exists('username', $b) || array_key_exists('role', $b))) {
            fail(403, 'You can only change your name and password');
        }

        $sets = []; $params = [];
        if (array_key_exists('name', $b)) {
            $sets[] = 'name = ?'; $params[] = check_name($b['name']);
        }
        if ($isAdmin && array_key_exists('username', $b)) {
            $sets[] = 'username = ?'; $params[] = check_username($b['username']);
        }
        if ($isAdmin && array_key_exists('role', $b)) {
            if (!in_array($b['role'], $roles, true)) fail(422, "role must be 'driver' or 'admin'");
            if ($id === (int)$user['id'] && $b['role'] !== 'admin') fail(409, 'You cannot remove your own admin role');
            $sets[] = 'role = ?'; $params[] = $b['role'];
        }
        if (array_key_exists('password', $b)) {
            $new = check_password($b['password']);
            if ($id === (int)$user['id']) {
                // Changing your OWN password: prove you know the current one.
                $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
                $st->execute([$id]);
                $hash = (string)$st->fetchColumn();
                if (!password_verify((string)($b['current_password'] ?? ''), $hash)) {
                    fail(403, 'current_password is wrong');
                }
            }
            $sets[] = 'password_hash = ?'; $params[] = password_hash($new, PASSWORD_DEFAULT);
        }
        if (!$sets) fail(422, 'Nothing to update');

        $params[] = $id;
        try {
            $st = $pdo->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?');
            $st->execute($params);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) fail(409, 'That username is already taken');
            throw $e;
        }
        json_out(find_user($pdo, $id));

    // -------------------------------------------------------------- DELETE
    // Deleting a user also deletes their vehicles and reservations (ON DELETE CASCADE).
    case 'DELETE':
        require_role(['admin']);
        if (!$id) fail(400, 'id is required');
        if ($id === (int)$user['id']) fail(409, 'You cannot delete your own account');
        if (!find_user($pdo, $id)) fail(404, 'User not found');
        $st = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $st->execute([$id]);
        json_out(['message' => 'User deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}
