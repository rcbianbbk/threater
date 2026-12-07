<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();

$redirect = theaterSafeLocalRedirect($_GET['redirect'] ?? 'index.php');
$error_code = is_string($_GET['error'] ?? null) ? $_GET['error'] : '';
if (!isset($_SESSION['login_csrf']) || !is_string($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['login_csrf'];
$error_messages = [
    'account_suspended' => 'This account has been suspended. Contact the theater administrator for assistance.',
    'account_unavailable' => 'This account is no longer available. Please contact the theater administrator.',
    'invalid_password' => 'Incorrect password. Please try again.',
    'user_not_found' => 'No customer account matches that username or email address.',
    'empty_fields' => 'Enter your username or email address and password to continue.',
];
$error = $error_messages[$error_code] ?? '';
$success = (($_GET['reset'] ?? '') === 'success')
    ? 'Your password has been updated. Sign in with your new password.'
    : '';
if (is_string($_SESSION['success_msg'] ?? null)) {
    $success = $_SESSION['success_msg'];
    unset($_SESSION['success_msg']);
}
if (isset($_SESSION['user_id'])) {
    theaterRedirect($redirect);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
    <script>
        (function () {
            var preference = 'system';
            try {
                var stored = localStorage.getItem('theater-theme');
                if (['system', 'light', 'dark'].indexOf(stored) !== -1) preference = stored;
            } catch (error) {
                preference = 'system';
            }
            var dark = preference === 'dark'
                || (preference === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.themePreference = preference;
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        })();
    </script>
    <script defer src="assets/js/theme-switcher.js"></script>
    <title>Client Login - Theater App</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: #0c0c0c; color: #fff; display: flex; align-items: center; justify-content: center; min-height: 100vh; }
        .login-card { background: #141414; border: 1px solid rgba(212,175,55,0.3); border-radius: 16px; width: 100%; max-width: 420px; padding: 40px; box-shadow: 0 20px 40px rgba(0,0,0,0.8); position: relative; }
        .icon-box { width: 65px; height: 65px; background: rgba(212,175,55,0.15); color: #d4af37; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 26px; margin: 0 auto 20px auto; }
        h2 { text-align: center; font-size: 24px; font-weight: 700; letter-spacing: 1px; margin-bottom: 25px; color: #fff; }
        .form-group { margin-bottom: 20px; }
        label { display: block; font-size: 13px; color: #aaa; margin-bottom: 8px; font-weight: 500; }
        input { width: 100%; padding: 14px 16px; background: #1f1f1f; border: 1px solid rgba(255,255,255,0.1); color: #fff; border-radius: 10px; outline: none; font-size: 14px; transition: 0.3s; }
        input:focus { border-color: #d4af37; box-shadow: 0 0 8px rgba(212,175,55,0.2); }
        .btn-submit { width: 100%; background: linear-gradient(135deg, #d4af37, #aa8c2c); color: #000; border: none; padding: 14px; border-radius: 10px; font-weight: 700; font-size: 15px; cursor: pointer; transition: 0.3s; margin-top: 10px; box-shadow: 0 4px 15px rgba(212,175,55,0.3); }
        .btn-submit:hover { opacity: 0.9; transform: translateY(-1px); }
        .error-msg { background: rgba(229,9,20,0.15); border: 1px solid rgba(229,9,20,0.3); color: #ff5252; padding: 10px; border-radius: 8px; font-size: 13px; text-align: center; margin-bottom: 20px; }
        .success-msg { background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.3); color: #6ee7b7; padding: 10px; border-radius: 8px; font-size: 13px; text-align: center; margin-bottom: 20px; }
        .back-link { text-align: center; margin-top: 20px; font-size: 13px; color: #888; }
        .back-link a { color: #d4af37; text-decoration: none; font-weight: 600; }
        .back-link a:hover { text-decoration: underline; }
        .password-row { display:flex; align-items:center; gap:10px; margin-top:8px; justify-content:space-between; }
        .remember-label { display:flex !important; align-items:center; gap:8px; margin:0 !important; color:#aaa; font-size:12px; }
        .remember-label input { width:16px; height:16px; accent-color:#d4af37; }
        .login-password-wrap { position:relative; }
        .login-password-wrap input { padding-right:46px; }
        .login-password-toggle { position:absolute; right:10px; top:50%; width:34px; height:34px; transform:translateY(-50%); border:0; background:transparent; color:#aaa; cursor:pointer; }
    </style>
</head>
<body>

    <div class="login-card">
        <label class="sr-only" for="loginThemeSelect">Color theme</label>
        <select id="loginThemeSelect" class="theme-selector" data-theme-select aria-label="Color theme" style="position:absolute; top:12px; right:12px;">
            <option value="system">System</option>
            <option value="light">Light</option>
            <option value="dark">Dark</option>
        </select>
        <div class="icon-box">
            <i class="fa-solid fa-user"></i>
        </div>
        <h2>CLIENT LOGIN</h2>

        <?php if (!empty($error)): ?>
            <div class="error-msg"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($success !== ''): ?>
            <div class="success-msg" role="status"><i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form action="login_process.php" method="POST">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group">
                <label for="customerIdentity">Username or Email Address</label>
                <input id="customerIdentity" type="text" name="identity" required autocomplete="username" placeholder="Username or email">
            </div>

            <div class="form-group">
                <label for="customerPassword">Password</label>
                <div class="login-password-wrap">
                    <input id="customerPassword" type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
                    <button type="button" class="login-password-toggle" data-password-toggle="customerPassword" aria-label="Show password"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
                </div>
                <div class="password-row">
                    <label class="remember-label"><input type="checkbox" name="remember" value="1"> Remember me</label>
                    <a href="forgot_password.php" style="color:#d4af37; text-decoration:none; font-weight:600;">Forgot password?</a>
                </div>
            </div>

            <button type="submit" class="btn-submit">Login to Account</button>
        </form>

        <div class="back-link">
            Don't have an account? <a href="signup.php?redirect=<?= rawurlencode($redirect) ?>">Sign Up</a> | <a href="index.php">Return to home</a>
        </div>
    </div>

    <script defer src="assets/js/password-toggle.js"></script>
</body>
</html>