<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!theaterIsAdminSession()) {
    theaterRedirect('admin_login.php');
}

$_SESSION['admin_flash'] = [
    'type' => 'error',
    'message' => 'The legacy movie setup script is disabled to protect existing movies and bookings. Use the dashboard to manage movies.',
];
theaterRedirect('dashboard.php?tab=moviesTab');
