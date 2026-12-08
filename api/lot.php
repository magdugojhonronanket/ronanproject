<?php
// GET = any logged-in user
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') method_not_allowed(['GET']);

require_login();
refresh_statuses();

// Free     = available, no active reservation right now
// Reserved = 'reserved' reservation active now
// Parked   = 'checked_in' reservation active now
// Closed   = slot status is 'maintenance'
$st = $pdo->query("
    SELECT
      SUM(s.status = 'maintenance') AS closed,
      SUM(s.status = 'available' AND EXISTS (
          SELECT 1 FROM reservations r
          WHERE r.slot_id = s.id AND r.status = 'checked_in'
            AND NOW() >= r.start_time AND NOW() < r.end_time)) AS parked,
      SUM(s.status = 'available' AND NOT EXISTS (
          SELECT 1 FROM reservations r
          WHERE r.slot_id = s.id AND r.status = 'checked_in'
            AND NOW() >= r.start_time AND NOW() < r.end_time)
        AND EXISTS (
          SELECT 1 FROM reservations r
          WHERE r.slot_id = s.id AND r.status = 'reserved'
            AND NOW() >= r.start_time AND NOW() < r.end_time)) AS reserved,
      SUM(s.status = 'available'
        AND NOT EXISTS (
          SELECT 1 FROM reservations r
          WHERE r.slot_id = s.id AND r.status IN ('reserved','checked_in')
            AND NOW() >= r.start_time AND NOW() < r.end_time)) AS free
    FROM slots s
");
$row = $st->fetch();

json_out([
    'free'     => (int)$row['free'],
    'reserved' => (int)$row['reserved'],
    'parked'   => (int)$row['parked'],
    'closed'   => (int)$row['closed'],
]);