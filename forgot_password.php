<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['password_reset_csrf']) || !is_string($_SESSION['password_reset_csrf'])) {
    $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['password_reset_csrf'];
$error = '';
$notice = '';
$genericNotice = 'If an account exists for this address, a reset code should arrive shortly. Check your inbox and spam folder; if no code arrives, try again later or contact support.';

if (($_GET['expired'] ?? '') === '1') {
    $error = 'Your reset session expired. Request a new code to continue.';
}

if (isset($_SESSION['password_reset_challenge'])
    && (!is_array($_SESSION['password_reset_challenge'])
        || (int)($_SESSION['password_reset_challenge']['expires_at'] ?? 0) <= time())) {
    unset($_SESSION['password_reset_challenge']);
    $error = 'Your reset code expired. Request a new code to continue.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        $error = 'Your session expired. Reload this page and try again.';
    } elseif (($_POST['action'] ?? '') === 'request_code') {
        $emailInput = $_POST['email'] ?? '';
        $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
        if (!is_string($emailInput) || strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } else {
            $now = time();
            $requestTimes = $_SESSION['password_reset_request_times'] ?? [];
            $requestTimes = is_array($requestTimes)
                ? array_values(array_filter($requestTimes, function ($timestamp) use ($now) {
                    return is_int($timestamp) && $timestamp > $now - 900;
                }))
                : [];

            if (count($requestTimes) >= 5) {
                $error = 'Too many reset requests. Please wait a few minutes before trying again.';
            } else {
                $_SESSION['password_reset_request_times'] = array_merge($requestTimes, [$now]);
                unset($_SESSION['password_reset_challenge'], $_SESSION['password_reset_verified']);

                try {
                    $otp = (string)random_int(100000, 999999);
                    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
                } catch (Throwable $exception) {
                    error_log('Password reset code generation failed: ' . $exception->getMessage());
                    $otpHash = false;
                }

                if (!is_string($otpHash)) {
                    $error = 'We could not start a reset request right now. Please try again later.';
                } else {
                    $userId = null;
                    $connection = null;

                    try {
                        require_once __DIR__ . '/includes/password_reset_db.php';
                        $connection = passwordResetDatabaseConnection();
                    } catch (Throwable $exception) {
                        error_log('Password reset database connection failed: ' . $exception->getMessage());
                    }

                    try {
                        if ($connection instanceof mysqli) {
                            $lookup = $connection->prepare('SELECT id, email FROM users WHERE email = ? LIMIT 1');
                            $lookup->bind_param('s', $email);
                            $lookup->execute();
                            $user = $lookup->get_result()->fetch_assoc();
                            $lookup->close();

                            if ($user) {
                                $userId = (int)$user['id'];
                                $devLogOtp = strtolower(trim((string)(getenv('APP_ENV') ?: ''))) === 'local'
                                    && getenv('PASSWORD_RESET_DEV_LOG_OTP') === '1';

                                if ($devLogOtp) {
                                    error_log('Local password reset OTP (email fingerprint '
                                        . substr(hash('sha256', $email), 0, 16) . '): ' . $otp);
                                } else {
                                    require_once __DIR__ . '/includes/smtp_mailer.php';
                                    passwordResetSendSmtp((string)$user['email'], $otp);
                                }
                            }
                        }
                    } catch (Throwable $exception) {
                        error_log('Password reset email delivery failed: ' . $exception->getMessage());
                    } finally {
                        if ($connection instanceof mysqli) {
                            $connection->close();
                        }
                    }

                    $_SESSION['password_reset_challenge'] = [
                        'user_id' => $userId,
                        'email' => $email,
                        'otp_hash' => $otpHash,
                        'expires_at' => $now + 900,
                        'attempts' => 0,
                    ];
                    $notice = $genericNotice;
                }
            }
        }
    } elseif (($_POST['action'] ?? '') === 'verify_code') {
        $challenge = $_SESSION['password_reset_challenge'] ?? null;
        $otpInput = $_POST['otp'] ?? '';
        $otp = is_string($otpInput) ? trim($otpInput) : '';

        if (!is_array($challenge) || (int)($challenge['expires_at'] ?? 0) <= time()) {
            unset($_SESSION['password_reset_challenge']);
            $error = 'That code has expired. Request a new code to continue.';
        } else {
            $attempts = (int)($challenge['attempts'] ?? 0);
            if ($attempts >= 5) {
                unset($_SESSION['password_reset_challenge']);
                $error = 'That code could not be verified. Request a new one and try again.';
            } else {
                $challenge['attempts'] = $attempts + 1;
                $verified = preg_match('/^\d{6}$/', $otp) === 1
                    && password_verify($otp, (string)($challenge['otp_hash'] ?? ''))
                    && !empty($challenge['user_id']);

                if ($verified) {
                    $_SESSION['password_reset_verified'] = [
                        'user_id' => (int)$challenge['user_id'],
                        'email' => (string)$challenge['email'],
                        'expires_at' => time() + 600,
                    ];
                    unset($_SESSION['password_reset_challenge']);
                    session_regenerate_id(true);
                    header('Location: reset_password.php');
                    exit();
                }

                if ($challenge['attempts'] >= 5) {
                    unset($_SESSION['password_reset_challenge']);
                    $error = 'That code could not be verified. Request a new one and try again.';
                } else {
                    $_SESSION['password_reset_challenge'] = $challenge;
                    $remaining = 5 - $challenge['attempts'];
                    $error = 'That code is not valid. You have ' . $remaining . ' attempt' . ($remaining === 1 ? '' : 's') . ' remaining.';
                }
            }
        }
    } else {
        $error = 'Choose a valid password reset action.';
    }
}

$challenge = $_SESSION['password_reset_challenge'] ?? null;
$step = is_array($challenge) ? 2 : 1;
$emailValue = is_array($challenge) ? (string)($challenge['email'] ?? '') : '';
$escape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Forgot Password | Cinema World</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="assets/css/password-reset.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="password-reset-page">
    <main class="password-reset-shell">
        <section class="password-reset-card" aria-labelledby="passwordResetTitle">
            <a class="password-reset-brand" href="index.php">
                <span class="password-reset-brand-icon"><i class="fa-solid fa-film" aria-hidden="true"></i></span>
                <span>CINEMA WORLD</span>
            </a>
            <p class="password-reset-step-label">Account recovery · Step <?= $step ?> of 3</p>
            <h1 class="password-reset-title" id="passwordResetTitle"><?= $step === 1 ? 'Forgot your password?' : 'Verify your reset code' ?></h1>
            <p class="password-reset-description">
                <?= $step === 1
                    ? 'Enter the email address linked to your account. We’ll send a one-time code if an account is registered.'
                    : 'Enter the 6-digit code sent to your email address. It expires in 15 minutes.' ?>
            </p>
            <div class="password-reset-progress" aria-label="Reset progress">
                <span class="active"></span><span class="<?= $step >= 2 ? 'active' : '' ?>"></span><span></span>
            </div>

            <?php if ($error !== ''): ?>
                <div class="password-reset-alert" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= $escape($error) ?></span></div>
            <?php endif; ?>
            <?php if ($notice !== ''): ?>
                <div class="password-reset-alert success" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span><?= $escape($notice) ?></span></div>
            <?php endif; ?>

            <?php if ($step === 1): ?>
                <form method="POST" action="forgot_password.php" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="request_code">
                    <div class="password-reset-field">
                        <label for="resetEmail">Email address</label>
                        <input id="resetEmail" type="email" name="email" maxlength="100" autocomplete="email" required placeholder="you@example.com">
                    </div>
                    <button class="password-reset-submit" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Send reset code</button>
                </form>
            <?php else: ?>
                <form method="POST" action="forgot_password.php" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="verify_code">
                    <div class="password-reset-field">
                        <label for="resetOtp">6-digit verification code</label>
                        <input id="resetOtp" type="text" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required placeholder="000000" aria-describedby="otpHelp">
                        <small id="otpHelp" class="password-strength-label">The code expires 15 minutes after it was requested.</small>
                    </div>
                    <button class="password-reset-submit" type="submit"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Verify code</button>
                </form>
                <form method="POST" action="forgot_password.php" style="margin-top:14px;text-align:center;">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="request_code">
                    <input type="hidden" name="email" value="<?= $escape($emailValue) ?>">
                    <button type="submit" class="password-reset-link" style="border:0;background:transparent;cursor:pointer;">Send a new code</button>
                </form>
            <?php endif; ?>

            <p class="password-reset-back"><a href="login.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to sign in</a></p>
        </section>
    </main>
</body>
</html>
