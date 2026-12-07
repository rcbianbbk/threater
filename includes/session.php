<?php
function theaterDetermineBaseUrl() {
    $configured = getenv('BASE_URL');
    if (is_string($configured) && $configured !== '') {
        $configured = trim($configured);
        if (preg_match('~^/(?:[A-Za-z0-9._~-]+/)*[A-Za-z0-9._~-]*$~', $configured)
            && strpos($configured, '..') === false) {
            return rtrim($configured, '/');
        }
        error_log('Ignoring invalid BASE_URL configuration.');
    }

    $appRoot = realpath(dirname(__DIR__));
    $documentRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($appRoot !== false && $documentRoot !== false) {
        $appPath = rtrim(str_replace('\\', '/', $appRoot), '/');
        $documentPath = rtrim(str_replace('\\', '/', $documentRoot), '/');
        if (stripos($appPath, $documentPath . '/') === 0) {
            $relative = substr($appPath, strlen($documentPath) + 1);
            $segments = array_filter(explode('/', $relative), 'strlen');
            return $segments ? '/' . implode('/', array_map('rawurlencode', $segments)) : '';
        }
    }

    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $nestedIndex = strpos($scriptName, '/index.php/');
    if ($nestedIndex !== false) {
        $scriptName = substr($scriptName, 0, $nestedIndex + 1);
    }
    $base = str_replace('\\', '/', dirname($scriptName));
    return $base === '.' || $base === '/' ? '' : rtrim($base, '/');
}

if (!defined('BASE_URL')) {
    define('BASE_URL', theaterDetermineBaseUrl());
}

function theaterUrl($path = '') {
    if (!is_string($path)) {
        throw new InvalidArgumentException('Internal URL path must be a string.');
    }

    $path = trim($path);
    if ($path === '') {
        return BASE_URL . '/';
    }
    if (preg_match('~^(?:[a-z][a-z0-9+.-]*:|//)~i', $path) || strpos($path, '\\') !== false) {
        throw new InvalidArgumentException('External URLs are not accepted as internal routes.');
    }

    return BASE_URL . '/' . ltrim($path, '/');
}

function theaterPageBaseUrl() {
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
    $page = basename($scriptName);
    $query = is_string($_SERVER['QUERY_STRING'] ?? null) ? trim($_SERVER['QUERY_STRING']) : '';
    return theaterUrl($page . ($query !== '' ? '?' . $query : ''));
}

function theaterRedirect($path, $status = 302) {
    header('Location: ' . theaterUrl($path), true, (int)$status);
    exit();
}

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

    $path = ltrim((string)($parts['path'] ?? ''), '/');
    $basePrefix = trim(BASE_URL, '/');
    if ($basePrefix !== '' && ($path === $basePrefix || strpos($path, $basePrefix . '/') === 0)) {
        $path = ltrim(substr($path, strlen($basePrefix)), '/');
    }
    if (strpos($path, 'index.php/') === 0) {
        $path = substr($path, strlen('index.php/'));
    }

    $redirect = $path;
    if (isset($parts['query'])) {
        $redirect .= '?' . $parts['query'];
    }
    if (isset($parts['fragment'])) {
        $redirect .= '#' . $parts['fragment'];
    }

    return $redirect !== '' ? $redirect : $fallback;
}
