<?php
function theaterConfigureSession() {
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $params = session_get_cookie_params();
    $is_https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params([
        'lifetime' => $params['lifetime'],
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
}

function theaterIsAdminSession() {
    return ($_SESSION['admin_logged'] ?? false) === true && !empty($_SESSION['admin']);
}
