<?php
require_once __DIR__ . '/includes/session.php';
$redirect = theaterSafeLocalRedirect($_GET['redirect'] ?? 'index.php');
theaterRedirect('signup.php?redirect=' . rawurlencode($redirect));
