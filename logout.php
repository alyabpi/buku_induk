<?php
require_once __DIR__ . '/config/database.php';
if (current_user()) {
    log_aktivitas('LOGOUT', 'Autentikasi', 'Pengguna keluar dari sistem');
}
$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;