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

function theaterSafeLocalRedirect($redirect, $fallback = 'index.php') {
    if (!is_string($redirect)) {
        return $fallback;
    }

    $redirect = trim($redirect);
    $parts = parse_url($redirect);

    if ($redirect === '' || $parts === false || !empty($parts['scheme']) || !empty($parts['host'])
        || strpos($redirect, '\\') !== false || strpos($redirect, '//') === 0
        || preg_match('/[\x00-\x1F\x7F]/', $redirect)
        || preg_match('~(?:^|/)\.\.(?:/|$)~', (string)($parts['path'] ?? ''))) {
        return $fallback;
    }

    return $redirect;
}
