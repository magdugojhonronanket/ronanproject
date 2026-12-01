<?php
// GET -> the logged-in user (React calls this on page load to know who is logged in).
require_once __DIR__ . '/_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') method_not_allowed(['GET']);

json_out(require_login());
