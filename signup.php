<?php
$page_title = "Create Customer Account";
date_default_timezone_set('Asia/Kathmandu');
include 'db.php';
require_once __DIR__ . '/includes/customer_signup_handler.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = "";
$redirect = theaterSafeLocalRedirect($_POST['redirect'] ?? $_GET['redirect'] ?? 'index.php');
if (!isset($_SESSION['signup_csrf']) || !is_string($_SESSION['signup_csrf'])) {
    $_SESSION['signup_csrf'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['signup_csrf'];

if (isset($_POST['signup'])) {
    $submitted_csrf = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted_csrf) || !hash_equals($csrf_token, $submitted_csrf)) {
        $error = 'Your session expired. Please refresh the page and try again.';
    } else {
    try {
        $registration = theaterCreateCustomerAccount($conn, $_POST, $_FILES);
        $error = $registration['error'];
    } catch (mysqli_sql_exception $exception) {
        error_log('Customer registration failed: ' . $exception->getMessage());
        $error = 'Registration could not be completed. Please try again.';
    }

    if ($error === '') {
        $_SESSION['success_msg'] = 'Account successfully registered! Please sign in.';
        theaterRedirect('login.php?redirect=' . rawurlencode($redirect));
    }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Create Account - Cinema World</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/main.css">
</head>
<body style="display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px;">

    <div class="glass-card customer-signup-card" style="width: 100%; max-width: 800px; padding: 40px 35px;">
        
        <div style="text-align: center; margin-bottom: 28px;">
            <a href="index.php" class="brand-logo" style="justify-content: center; margin-bottom: 12px;">
                <i class="fa-solid fa-film" style="color: #6366f1;"></i>
                <span>CINEMA</span> WORLD
            </a>
            <h2 style="font-size: 24px; margin-bottom: 6px;">Create Account</h2>
            <p style="color: var(--text-muted); font-size: 14px;">Join Cinema World for instant tickets & exclusive seats</p>
        </div>

        <?php if(!empty($error)): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <?php include __DIR__ . '/includes/customer_signup_fields.php'; ?>

            <button type="submit" name="signup" class="btn btn-primary btn-lg" style="width: 100%; margin-top: 10px;">
                <i class="fa-solid fa-user-plus"></i> Create Customer Account
            </button>
        </form>

        <div style="text-align: center; margin-top: 25px; padding-top: 20px; border-top: 1px solid var(--border-color); font-size: 14px; color: var(--text-muted);">
            Already have an account? <a href="login.php?redirect=<?= rawurlencode($redirect) ?>" style="color: var(--accent); font-weight: 700;">Login</a>
        </div>

        <div style="text-align: center; margin-top: 15px;">
            <a href="index.php" style="color: var(--text-dim); font-size: 13px;">
                <i class="fa-solid fa-arrow-left"></i> Back to Movies
            </a>
        </div>
    </div>

    <script defer src="assets/js/password-toggle.js"></script>
</body>
</html>