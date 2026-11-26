<?php
// Drivers: full CRUD on their OWN vehicles.   Admin: read-only on all vehicles.
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

$user  = require_login();
$pdo   = db();
$id    = (int)($_GET['id'] ?? 0);
$types = ['car', 'motorcycle', 'van'];

function vehicle_input(array $b, array $types): array {
    $plate = strtoupper(trim((string)($b['plate_number'] ?? '')));
    $type  = $b['vehicle_type'] ?? 'car';
    $model = trim((string)($b['model'] ?? ''));
    if (!preg_match('/^[A-Z0-9 -]{3,15}$/', $plate)) fail(422, 'plate_number must be 3-15 letters, numbers, spaces or dashes');
    if (!in_array($type, $types, true)) fail(422, 'vehicle_type must be car, motorcycle or van');
    if ($model === '' || strlen($model) > 60) fail(422, 'model is required (max 60 characters)');
    return [$plate, $type, $model];
}

function find_vehicle(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT v.id, v.user_id, u.name AS driver_name, v.plate_number, v.vehicle_type, v.model
                         FROM vehicles v JOIN users u ON u.id = v.user_id WHERE v.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Loads a vehicle and makes sure this user may change it.
function owned_vehicle_or_fail(PDO $pdo, array $user, int $id): array {
    if (!$id) fail(400, 'id is required');
    if ($user['role'] !== 'driver') fail(403, 'Admins have read-only access to vehicles');
    $v = find_vehicle($pdo, $id);
    if (!$v) fail(404, 'Vehicle not found');
    if ((int)$v['user_id'] !== (int)$user['id']) fail(403, 'You can only manage your own vehicles');
    return $v;
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id) {
            $v = find_vehicle($pdo, $id);
            if (!$v) fail(404, 'Vehicle not found');
            if ($user['role'] !== 'admin' && (int)$v['user_id'] !== (int)$user['id']) {
                fail(403, 'You can only view your own vehicles');
            }
            json_out($v);
        }
        $where = []; $params = [];
        if ($user['role'] === 'driver') { $where[] = 'v.user_id = ?'; $params[] = $user['id']; }
        if (!empty($_GET['vehicle_type'])) {
            if (!in_array($_GET['vehicle_type'], $types, true)) fail(422, 'Invalid vehicle_type filter');
            $where[] = 'v.vehicle_type = ?'; $params[] = $_GET['vehicle_type'];
        }
        if (!empty($_GET['q'])) {
            $where[] = '(v.plate_number LIKE ? OR v.model LIKE ? OR u.name LIKE ?)';
            array_push($params, '%' . $_GET['q'] . '%', '%' . $_GET['q'] . '%', '%' . $_GET['q'] . '%');
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        [$page, $per, $offset] = page_params();

        $st = $pdo->prepare("SELECT COUNT(*) FROM vehicles v JOIN users u ON u.id = v.user_id $w");
        $st->execute($params);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare("SELECT v.id, v.user_id, u.name AS driver_name, v.plate_number, v.vehicle_type, v.model
                             FROM vehicles v JOIN users u ON u.id = v.user_id
                             $w ORDER BY v.plate_number LIMIT $per OFFSET $offset");
        $st->execute($params);
        paged_out($st->fetchAll(), $total, $page, $per);

    case 'POST':
        if ($user['role'] !== 'driver') fail(403, 'Only drivers can register vehicles');
        [$plate, $type, $model] = vehicle_input(json_body(), $types);
        try {
            $st = $pdo->prepare('INSERT INTO vehicles (user_id, plate_number, vehicle_type, model) VALUES (?, ?, ?, ?)');
            $st->execute([$user['id'], $plate, $type, $model]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) fail(409, 'That plate number is already registered');
            throw $e;
        }
        json_out(find_vehicle($pdo, (int)$pdo->lastInsertId()), 201);

    case 'PUT':
        $existing = owned_vehicle_or_fail($pdo, $user, $id);
        [$plate, $type, $model] = vehicle_input(json_body() + $existing, $types);
        try {
            $st = $pdo->prepare('UPDATE vehicles SET plate_number = ?, vehicle_type = ?, model = ? WHERE id = ?');
            $st->execute([$plate, $type, $model, $id]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) fail(409, 'That plate number is already registered');
            throw $e;
        }
        json_out(find_vehicle($pdo, $id));

    case 'DELETE':
        owned_vehicle_or_fail($pdo, $user, $id);
        refresh_statuses();
        $st = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE vehicle_id = ? AND status IN ('reserved','checked_in')");
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) fail(409, 'This vehicle has active reservations. Cancel them first.');
        $st = $pdo->prepare('DELETE FROM vehicles WHERE id = ?');
        $st->execute([$id]);
        json_out(['message' => 'Vehicle deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}
