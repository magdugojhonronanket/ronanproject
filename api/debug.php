<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
require __DIR__ . '/db.php';
try {
    echo 'OK, users = ' . db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
} catch (Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}