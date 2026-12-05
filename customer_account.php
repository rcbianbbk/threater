<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin'])) {
    header('Location: admin_login.php');
    exit();
}

header('Location: dashboard.php?tab=usersTab', true, 303);
exit();
