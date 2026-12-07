<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!theaterIsAdminSession()) {
    theaterRedirect('admin_login.php');
}

theaterRedirect('dashboard.php?tab=usersTab', 303);
