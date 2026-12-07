<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
session_unset();
session_destroy();
header("Location: index.php");
exit();
?>