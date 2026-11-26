<?php
// HELPER: ParkSlot business rules (the key feature). Not an endpoint.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }
require_once __DIR__ . '/_db.php';

function get_settings(): array {
    $st = db()->prepare('SELECT max_duration_minutes, grace_minutes FROM settings WHERE id = ?');
    $st->execute([1]);
    return $st->fetch() ?: ['max_duration_minutes' => 240, 'grace_minutes' => 15];
}

// RULE: no-shows expire automatically. Run before every read or booking.
//  - 'reserved' and not checked in after start + grace  -> 'expired'
//  - 'checked_in' and end time has passed               -> 'completed'
function refresh_statuses(): void {
    $pdo = db();
    $st = $pdo->prepare("UPDATE reservations SET status = 'expired'
                         WHERE status = 'reserved' AND start_time + INTERVAL ? MINUTE < NOW()");
    $st->execute([(int)get_settings()['grace_minutes']]);
    $st = $pdo->prepare("UPDATE reservations SET status = 'completed'
                         WHERE status = 'checked_in' AND end_time < NOW() AND 1 = ?");
    $st->execute([1]);
}

// Accepts "YYYY-MM-DD HH:MM[:SS]" or the ISO "T" form. Returns "Y-m-d H:i:s" or null.
function parse_dt($v): ?string {
    if (!is_string($v)) return null;
    $v = trim(str_replace('T', ' ', $v));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $v)) return null;
    try { $d = new DateTime($v); } catch (Exception $e) { return null; }
    return $d->format('Y-m-d H:i:s');
}

function compute_fee(float $rate, string $start, string $end): float {
    $minutes = (strtotime($end) - strtotime($start)) / 60;
    return round($rate * $minutes / 60, 2);
}

// Rollback (if a transaction is open) then send the error.
function abort_tx(PDO $pdo, int $code, string $msg) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fail($code, $msg);
}

// RULE: overlap. Two bookings clash when new_start < old_end AND new_end > old_start.
// Only reserved / checked_in bookings count (cancelled, expired, completed are ignored).
function slot_conflict(PDO $pdo, int $slotId, string $start, string $end, int $ignoreId = 0): bool {
    $st = $pdo->prepare("SELECT id FROM reservations
        WHERE slot_id = ? AND id <> ? AND status IN ('reserved','checked_in')
          AND ? < end_time AND ? > start_time LIMIT 1");
    $st->execute([$slotId, $ignoreId, $start, $end]);
    return (bool)$st->fetch();
}

// RULE: one vehicle cannot be in two places at the same time.
function vehicle_conflict(PDO $pdo, int $vehicleId, string $start, string $end, int $ignoreId = 0): bool {
    $st = $pdo->prepare("SELECT id FROM reservations
        WHERE vehicle_id = ? AND id <> ? AND status IN ('reserved','checked_in')
          AND ? < end_time AND ? > start_time LIMIT 1");
    $st->execute([$vehicleId, $ignoreId, $start, $end]);
    return (bool)$st->fetch();
}

// Runs every booking rule. Call INSIDE an open transaction. Returns the locked slot row.
// $override = admin: skips the "not in the past" and "max duration" rules.
function check_booking(PDO $pdo, int $vehicleId, int $slotId, string $start, string $end,
                       int $ignoreId = 0, bool $override = false): array {
    if (strtotime($end) <= strtotime($start)) {
        abort_tx($pdo, 422, 'end_time must be after start_time');
    }
    if (!$override) {
        $max = (int)get_settings()['max_duration_minutes'];
        $minutes = (strtotime($end) - strtotime($start)) / 60;
        if ($minutes > $max) abort_tx($pdo, 422, "A reservation cannot be longer than $max minutes");
        if (strtotime($start) < time() - 60) abort_tx($pdo, 422, 'start_time cannot be in the past');
    }

    // Lock the slot row so two simultaneous requests cannot both pass the overlap check.
    $st = $pdo->prepare('SELECT id, slot_code, hourly_rate, status FROM slots WHERE id = ? FOR UPDATE');
    $st->execute([$slotId]);
    $slot = $st->fetch();
    if (!$slot) abort_tx($pdo, 404, 'Slot not found');
    if ($slot['status'] !== 'available') abort_tx($pdo, 409, 'This slot is under maintenance');

    if (slot_conflict($pdo, $slotId, $start, $end, $ignoreId)) {
        abort_tx($pdo, 409, 'This slot is already reserved for that time');
    }
    if (vehicle_conflict($pdo, $vehicleId, $start, $end, $ignoreId)) {
        abort_tx($pdo, 409, 'This vehicle already has a reservation at that time');
    }
    return $slot;
}

function reservation_select(): string {
    return "SELECT r.id, r.user_id, u.name AS driver_name, r.vehicle_id, v.plate_number,
                   r.slot_id, s.slot_code, s.area, r.start_time, r.end_time,
                   r.status, r.total_fee, r.created_at
            FROM reservations r
            JOIN users u    ON u.id = r.user_id
            JOIN vehicles v ON v.id = r.vehicle_id
            JOIN slots s    ON s.id = r.slot_id";
}

function find_reservation(int $id): ?array {
    $st = db()->prepare(reservation_select() . ' WHERE r.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
