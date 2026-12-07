<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

$csrf_token = $_SESSION['admin_csrf_token'] ?? '';
$submitted_token = (string)($_POST['csrf_token'] ?? '');
if (!is_string($csrf_token) || strlen($csrf_token) !== 64 || !hash_equals($csrf_token, $submitted_token)) {
    http_response_code(403);
    exit('Your session expired or this request could not be verified.');
}

unset(
    $_SESSION['admin'],
    $_SESSION['admin_logged'],
    $_SESSION['admin_user'],
    $_SESSION['admin_user_id'],
    $_SESSION['admin_email'],
    $_SESSION['admin_csrf_token'],
    $_SESSION['admin_flash']
);
session_regenerate_id(true);

if (empty($_SESSION['user_id'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
    }
    session_destroy();
}

header('Location: admin_login.php');
exit();
