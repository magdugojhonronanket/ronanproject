<?php
// api/lot.php - GET = any logged-in user. Returns every slot with its live state.
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') method_not_allowed(['GET']);
$user = require_login();
refresh_statuses();

$pdo = db();
$uid = (int)($user['id'] ?? $_SESSION['user_id'] ?? 0);

$slots = $pdo->query('SELECT id, slot_code, area, status FROM slots ORDER BY area, slot_code')->fetchAll();

// Reservations active right now (reserved or checked_in)
$cur = [];
$rows = $pdo->query("
    SELECT r.id AS reservation_id, r.slot_id, r.user_id, r.status, r.start_time, r.end_time,
           v.plate_number, v.vehicle_type, u.name AS driver_name
    FROM reservations r
    JOIN vehicles v ON v.id = r.vehicle_id
    JOIN users u ON u.id = r.user_id
    WHERE r.status IN ('reserved','checked_in')
      AND NOW() >= r.start_time AND NOW() < r.end_time
    ORDER BY r.start_time
")->fetchAll();
foreach ($rows as $r) {
    // checked_in wins over reserved
    if (!isset($cur[$r['slot_id']]) || $r['status'] === 'checked_in') $cur[$r['slot_id']] = $r;
}

// Next upcoming booking per slot
$next = [];
$rows = $pdo->query("
    SELECT slot_id, MIN(start_time) AS start_time FROM reservations
    WHERE status = 'reserved' AND start_time > NOW()
    GROUP BY slot_id
")->fetchAll();
foreach ($rows as $r) $next[$r['slot_id']] = ['start_time' => $r['start_time']];

$out = [];
foreach ($slots as $s) {
    $item = [
        'id'        => (int)$s['id'],
        'slot_code' => $s['slot_code'],
        'area'      => $s['area'],
        'state'     => 'free',
        'current'   => null,
        'next'      => $next[$s['id']] ?? null,
    ];
    $c = $cur[$s['id']] ?? null;
    if ($s['status'] === 'maintenance') {
        $item['state'] = 'maintenance';
    } elseif ($c) {
        $item['state'] = $c['status'] === 'checked_in' ? 'occupied' : 'reserved';
        $item['current'] = [
            'reservation_id' => (int)$c['reservation_id'],
            'vehicle_type'   => $c['vehicle_type'],
            'plate_number'   => $c['plate_number'],
            'driver_name'    => $c['driver_name'],
            'start_time'     => $c['start_time'],
            'end_time'       => $c['end_time'],
            'mine'           => (int)$c['user_id'] === $uid,
        ];
    }
    $out[] = $item;
}

json_out(['data' => $out]);