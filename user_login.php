<?php
require_once __DIR__ . '/includes/session.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/login_process.php';
    exit();
}

$redirect = theaterSafeLocalRedirect($_GET['redirect'] ?? 'index.php');
$query = ['redirect' => $redirect];
$error = is_string($_GET['error'] ?? null) ? $_GET['error'] : '';
if (in_array($error, ['account_suspended', 'account_unavailable', 'invalid_password', 'user_not_found', 'empty_fields'], true)) {
    $query['error'] = $error;
}
if (($_GET['reset'] ?? '') === 'success') {
    $query['reset'] = 'success';
}

header('Location: login.php?' . http_build_query($query));
exit();
