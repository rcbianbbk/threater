<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
session_unset();
session_destroy();
theaterRedirect('index.php');
?>