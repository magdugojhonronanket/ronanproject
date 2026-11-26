<?php
// GET = any logged-in user      POST / PUT / DELETE = admin only
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

$pdo = db();
$id  = (int)($_GET['id'] ?? 0);

function slot_input(array $b): array {
    $code   = strtoupper(trim((string)($b['slot_code'] ?? '')));
    $area   = trim((string)($b['area'] ?? ''));
    $rate   = $b['hourly_rate'] ?? null;
    $status = $b['status'] ?? 'available';
    if ($code === '' || strlen($code) > 10) fail(422, 'slot_code is required (max 10 characters)');
    if ($area === '' || strlen($area) > 50) fail(422, 'area is required (max 50 characters)');
    if (!is_numeric($rate) || $rate < 0 || $rate > 9999) fail(422, 'hourly_rate must be a number from 0 to 9999');
    if (!in_array($status, ['available', 'maintenance'], true)) fail(422, "status must be 'available' or 'maintenance'");
    return [$code, $area, round((float)$rate, 2), $status];
}

function find_slot(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare('SELECT id, slot_code, area, hourly_rate, status FROM slots WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_login();
        refresh_statuses();
        if ($id) {
            $slot = find_slot($pdo, $id);
            if (!$slot) fail(404, 'Slot not found');
            json_out($slot);
        }
        $where = []; $params = [];
        if (!empty($_GET['area']))   { $where[] = 's.area = ?';   $params[] = $_GET['area']; }
        if (!empty($_GET['status'])) {
            if (!in_array($_GET['status'], ['available', 'maintenance'], true)) fail(422, 'Invalid status filter');
            $where[] = 's.status = ?'; $params[] = $_GET['status'];
        }
        if (!empty($_GET['q'])) {
            $where[] = '(s.slot_code LIKE ? OR s.area LIKE ?)';
            $params[] = '%' . $_GET['q'] . '%'; $params[] = '%' . $_GET['q'] . '%';
        }
        // ?start=...&end=... -> only slots that are free for that time window
        if (!empty($_GET['start']) || !empty($_GET['end'])) {
            $s = parse_dt($_GET['start'] ?? null); $e = parse_dt($_GET['end'] ?? null);
            if (!$s || !$e || strtotime($e) <= strtotime($s)) fail(422, 'start and end must be valid and end must be after start');
            $where[] = "s.status = 'available' AND NOT EXISTS (
                SELECT 1 FROM reservations r WHERE r.slot_id = s.id
                  AND r.status IN ('reserved','checked_in') AND ? < r.end_time AND ? > r.start_time)";
            $params[] = $s; $params[] = $e;
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        [$page, $per, $offset] = page_params();

        $st = $pdo->prepare("SELECT COUNT(*) FROM slots s $w");
        $st->execute($params);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare("SELECT s.id, s.slot_code, s.area, s.hourly_rate, s.status
                             FROM slots s $w ORDER BY s.slot_code LIMIT $per OFFSET $offset");
        $st->execute($params);
        paged_out($st->fetchAll(), $total, $page, $per);

    case 'POST':
        require_role(['admin']);
        [$code, $area, $rate, $status] = slot_input(json_body());
        try {
            $st = $pdo->prepare('INSERT INTO slots (slot_code, area, hourly_rate, status) VALUES (?, ?, ?, ?)');
            $st->execute([$code, $area, $rate, $status]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) fail(409, 'A slot with that slot_code already exists');
            throw $e;
        }
        json_out(find_slot($pdo, (int)$pdo->lastInsertId()), 201);

    case 'PUT':
        require_role(['admin']);
        if (!$id) fail(400, 'id is required');
        $existing = find_slot($pdo, $id);
        if (!$existing) fail(404, 'Slot not found');
        [$code, $area, $rate, $status] = slot_input(json_body() + $existing);
        try {
            $st = $pdo->prepare('UPDATE slots SET slot_code = ?, area = ?, hourly_rate = ?, status = ? WHERE id = ?');
            $st->execute([$code, $area, $rate, $status, $id]);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) fail(409, 'A slot with that slot_code already exists');
            throw $e;
        }
        json_out(find_slot($pdo, $id));

    case 'DELETE':
        require_role(['admin']);
        if (!$id) fail(400, 'id is required');
        if (!find_slot($pdo, $id)) fail(404, 'Slot not found');
        refresh_statuses();
        $st = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE slot_id = ? AND status IN ('reserved','checked_in')");
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) fail(409, 'This slot still has active reservations. Cancel them first.');
        $st = $pdo->prepare('DELETE FROM slots WHERE id = ?');
        $st->execute([$id]);
        json_out(['message' => 'Slot deleted']);

    default:
        method_not_allowed(['GET', 'POST', 'PUT', 'DELETE']);
}
