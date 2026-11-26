<?php
// GET = any logged-in user      PUT = admin only (max duration + no-show grace)
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_rules.php';

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        require_login();
        json_out(get_settings());

    case 'PUT':
        require_role(['admin']);
        $b = json_body() + get_settings();
        $max   = $b['max_duration_minutes'];
        $grace = $b['grace_minutes'];
        if (!is_numeric($max) || (int)$max < 15 || (int)$max > 1440) {
            fail(422, 'max_duration_minutes must be between 15 and 1440');
        }
        if (!is_numeric($grace) || (int)$grace < 0 || (int)$grace > 120) {
            fail(422, 'grace_minutes must be between 0 and 120');
        }
        $st = db()->prepare('UPDATE settings SET max_duration_minutes = ?, grace_minutes = ? WHERE id = ?');
        $st->execute([(int)$max, (int)$grace, 1]);
        json_out(get_settings());

    default:
        method_not_allowed(['GET', 'PUT']);
}
