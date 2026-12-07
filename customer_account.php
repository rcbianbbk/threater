<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!theaterIsAdminSession()) {
    header('Location: admin_login.php');
    exit();
}

header('Location: dashboard.php?tab=usersTab', true, 303);
exit();
