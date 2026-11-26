<?php
// Drivers: own reservations only.   Admin: all reservations + override (cancel, check in, complete, reschedule).
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

$user    = require_login();
$pdo     = db();
$isAdmin = $user['role'] === 'admin';
$id      = (int)($_GET['id'] ?? 0);
$statuses = ['reserved', 'checked_in', 'completed', 'cancelled', 'expired'];

refresh_statuses();   // RULE: expire no-shows before every request

switch ($_SERVER['REQUEST_METHOD']) {

    // ---------------------------------------------------------------- READ
    case 'GET':
        if ($id) {
            $r = find_reservation($id);
            if (!$r) fail(404, 'Reservation not found');
            if (!$isAdmin && (int)$r['user_id'] !== (int)$user['id']) fail(403, 'You can only view your own reservations');
            json_out($r);
        }
        $where = []; $params = [];
        if (!$isAdmin) { $where[] = 'r.user_id = ?'; $params[] = $user['id']; }
        if (!empty($_GET['status'])) {
            if (!in_array($_GET['status'], $statuses, true)) fail(422, 'Invalid status filter');
            $where[] = 'r.status = ?'; $params[] = $_GET['status'];
        }
        if (!empty($_GET['slot_id'])) { $where[] = 'r.slot_id = ?'; $params[] = (int)$_GET['slot_id']; }
        if (!empty($_GET['area']))    { $where[] = 's.area = ?';    $params[] = $_GET['area']; }
        if (!empty($_GET['date'])) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])) fail(422, 'date must be YYYY-MM-DD');
            $where[] = 'DATE(r.start_time) = ?'; $params[] = $_GET['date'];
        }
        if (!empty($_GET['q'])) {
            $where[] = '(v.plate_number LIKE ? OR s.slot_code LIKE ? OR u.name LIKE ?)';
            array_push($params, '%' . $_GET['q'] . '%', '%' . $_GET['q'] . '%', '%' . $_GET['q'] . '%');
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        [$page, $per, $offset] = page_params();

        $st = $pdo->prepare("SELECT COUNT(*) FROM reservations r
            JOIN users u ON u.id = r.user_id JOIN vehicles v ON v.id = r.vehicle_id
            JOIN slots s ON s.id = r.slot_id $w");
        $st->execute($params);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare(reservation_select() . " $w ORDER BY r.start_time DESC LIMIT $per OFFSET $offset");
        $st->execute($params);
        paged_out($st->fetchAll(), $total, $page, $per);

    // -------------------------------------------------------------- CREATE
    case 'POST':
        if ($user['role'] !== 'driver') fail(403, 'Only drivers can create reservations');
        $b = json_body();
        $vehicleId = (int)($b['vehicle_id'] ?? 0);
        $slotId    = (int)($b['slot_id'] ?? 0);
        $start     = parse_dt($b['start_time'] ?? null);
        $end       = parse_dt($b['end_time'] ?? null);
        if (!$vehicleId || !$slotId || !$start || !$end) {
            fail(422, 'vehicle_id, slot_id, start_time and end_time are required (format YYYY-MM-DD HH:MM)');
        }
        $st = $pdo->prepare('SELECT id FROM vehicles WHERE id = ? AND user_id = ?');
        $st->execute([$vehicleId, $user['id']]);
        if (!$st->fetch()) fail(403, 'You can only reserve with your own vehicle');

        $pdo->beginTransaction();
        $slot = check_booking($pdo, $vehicleId, $slotId, $start, $end);
        $st = $pdo->prepare("INSERT INTO reservations (user_id, vehicle_id, slot_id, start_time, end_time, status, total_fee)
                             VALUES (?, ?, ?, ?, ?, 'reserved', ?)");
        $st->execute([$user['id'], $vehicleId, $slotId, $start, $end,
                      compute_fee((float)$slot['hourly_rate'], $start, $end)]);
        $newId = (int)$pdo->lastInsertId();
        $pdo->commit();
        json_out(find_reservation($newId), 201);

    // -------------------------------------------------------------- UPDATE
    // Body A: {"status": "cancelled" | "checked_in" | "completed"}
    // Body B: any of vehicle_id, slot_id, start_time, end_time  (reschedule)
    case 'PUT':
        if (!$id) fail(400, 'id is required');
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM reservations WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $res = $st->fetch();
        if (!$res) abort_tx($pdo, 404, 'Reservation not found');
        if (!$isAdmin && (int)$res['user_id'] !== (int)$user['id']) abort_tx($pdo, 403, 'You can only change your own reservations');

        $b = json_body();
        $newStatus = $b['status'] ?? null;
        $isReschedule = array_intersect(['vehicle_id', 'slot_id', 'start_time', 'end_time'], array_keys($b)) !== [];
        if ($newStatus === null && !$isReschedule) abort_tx($pdo, 422, 'Send a status or the fields to reschedule');
        if ($newStatus !== null && $isReschedule) abort_tx($pdo, 422, 'Change the status or reschedule, not both in one request');

        if ($newStatus !== null) {
            if (!in_array($newStatus, $statuses, true)) abort_tx($pdo, 422, 'Invalid status');
            $cur = $res['status'];
            if ($newStatus === 'cancelled') {
                if ($cur !== 'reserved') abort_tx($pdo, 409, 'Only reserved reservations can be cancelled');
                if (!$isAdmin && strtotime($res['start_time']) <= time()) {
                    abort_tx($pdo, 409, 'Drivers can only cancel before the start time');
                }
            } elseif ($newStatus === 'checked_in') {
                if (!$isAdmin) abort_tx($pdo, 403, 'Only the admin can check a driver in');
                if ($cur !== 'reserved') abort_tx($pdo, 409, 'Only reserved reservations can be checked in (it may have expired)');
            } elseif ($newStatus === 'completed') {
                if (!$isAdmin) abort_tx($pdo, 403, 'Only the admin can complete a reservation');
                if ($cur !== 'checked_in') abort_tx($pdo, 409, 'Only checked-in reservations can be completed');
            } else {
                abort_tx($pdo, 409, "Status '$newStatus' is set by the system and cannot be set manually");
            }
            $st = $pdo->prepare('UPDATE reservations SET status = ? WHERE id = ?');
            $st->execute([$newStatus, $id]);
        } else {
            if ($res['status'] !== 'reserved') abort_tx($pdo, 409, 'Only reserved reservations can be changed');
            if (!$isAdmin && strtotime($res['start_time']) <= time()) abort_tx($pdo, 409, 'Too late to change: the reservation has started');

            $vehicleId = (int)($b['vehicle_id'] ?? $res['vehicle_id']);
            $slotId    = (int)($b['slot_id'] ?? $res['slot_id']);
            $start     = array_key_exists('start_time', $b) ? parse_dt($b['start_time']) : $res['start_time'];
            $end       = array_key_exists('end_time', $b)   ? parse_dt($b['end_time'])   : $res['end_time'];
            if (!$start || !$end) abort_tx($pdo, 422, 'start_time and end_time must be valid (YYYY-MM-DD HH:MM)');

            $st = $pdo->prepare('SELECT id FROM vehicles WHERE id = ? AND user_id = ?');
            $st->execute([$vehicleId, $res['user_id']]);
            if (!$st->fetch()) abort_tx($pdo, 403, 'The vehicle must belong to the reservation owner');

            $slot = check_booking($pdo, $vehicleId, $slotId, $start, $end, $id, $isAdmin);
            $st = $pdo->prepare('UPDATE reservations SET vehicle_id = ?, slot_id = ?, start_time = ?, end_time = ?, total_fee = ? WHERE id = ?');
            $st->execute([$vehicleId, $slotId, $start, $end, compute_fee((float)$slot['hourly_rate'], $start, $end), $id]);
        }
        $pdo->commit();
        json_out(find_reservation($id));

    // -------------------------------------------------------------- DELETE
    case 'DELETE':
        if (!$id) fail(400, 'id is required');
        $r = find_reservation($id);
        if (!$r) fail(404, 'Reservation not found');
        if (!$isAdmin && (int)$r['user_id'] !== (int)$user['id']) fail(403, 'You can only delete your own reservations');
        if (in_array($r['status'], ['reserved', 'checked_in'], true)) {
            fail(409, 'Cancel or complete this reservation before deleting it');
        }
        $st = $pdo->prepare('DELETE FROM reservations WHERE id = ?');
        $st->execute([$id]);
        json_out(['message' => 'Reservation deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}
