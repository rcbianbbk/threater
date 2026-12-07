<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/customer_helpers.php';
theaterConfigureSession();
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

date_default_timezone_set('Asia/Kathmandu');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

if (!isset($_SESSION['password_reset_csrf']) || !is_string($_SESSION['password_reset_csrf'])) {
    $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['password_reset_csrf'];
$error = '';
$notice = '';
$genericNotice = 'If an account exists for this address, a reset link will arrive shortly. Check your inbox and spam folder.';

if (($_GET['expired'] ?? '') === '1') {
    $error = 'That reset link has expired or was already used. Request a new link to continue.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $emailInput = $_POST['email'] ?? '';
    $birthDateInput = $_POST['date_of_birth'] ?? '';
    $email = is_string($emailInput) ? strtolower(trim($emailInput)) : '';
    $birthDate = is_string($birthDateInput) ? trim($birthDateInput) : '';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        $error = 'Your session expired. Reload this page and try again.';
    } elseif (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif (!theaterValidOptionalBirthDate($birthDate)) {
        $error = 'Enter a valid date of birth.';
    } else {
        $connection = null;
        $transactionStarted = false;
        try {
            require_once __DIR__ . '/includes/password_reset_db.php';
            $connection = passwordResetDatabaseConnection();
            $emailHash = hash('sha256', $email);
            $ipAddress = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
                $ipAddress = 'unknown';
            }
            $rateSecret = (string)(getenv('PASSWORD_RESET_RATE_SECRET')
                ?: getenv('DB_PASS')
                ?: ('reset-rate:' . (getenv('DB_NAME') ?: 'theater_app')));
            $ipHash = hash_hmac('sha256', $ipAddress, $rateSecret);

            $emailRate = $connection->prepare('SELECT COUNT(*) AS request_count FROM password_reset_requests
                WHERE email_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
            $emailRate->bind_param('s', $emailHash);
            $emailRate->execute();
            $emailRequestCount = (int)$emailRate->get_result()->fetch_assoc()['request_count'];
            $emailRate->close();

            $ipRate = $connection->prepare('SELECT COUNT(*) AS request_count FROM password_reset_requests
                WHERE ip_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
            $ipRate->bind_param('s', $ipHash);
            $ipRate->execute();
            $ipRequestCount = (int)$ipRate->get_result()->fetch_assoc()['request_count'];
            $ipRate->close();

            if ($emailRequestCount < 3 && $ipRequestCount < 15) {
                $connection->begin_transaction();
                $transactionStarted = true;
                $recordRequest = $connection->prepare('INSERT INTO password_reset_requests (email_hash, ip_hash) VALUES (?, ?)');
                $recordRequest->bind_param('ss', $emailHash, $ipHash);
                $recordRequest->execute();
                $recordRequest->close();
                $connection->query('DELETE FROM password_reset_requests WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');

                $lookup = $connection->prepare('SELECT id, email, date_of_birth FROM users WHERE email = ? LIMIT 1');
                $lookup->bind_param('s', $email);
                $lookup->execute();
                $user = $lookup->get_result()->fetch_assoc();
                $lookup->close();
                if ($user && !empty($user['date_of_birth'])
                    && ($birthDate === '' || !hash_equals((string)$user['date_of_birth'], $birthDate))) {
                    $user = null;
                }

                $resetUrl = null;
                if ($user) {
                    $plainToken = bin2hex(random_bytes(32));
                    $tokenHash = hash('sha256', $plainToken);
                    $invalidate = $connection->prepare('UPDATE password_reset_tokens SET used_at = NOW()
                        WHERE user_id = ? AND used_at IS NULL');
                    $userId = (int)$user['id'];
                    $invalidate->bind_param('i', $userId);
                    $invalidate->execute();
                    $invalidate->close();

                    $insertToken = $connection->prepare('INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))');
                    $insertToken->bind_param('is', $userId, $tokenHash);
                    $insertToken->execute();
                    $insertToken->close();
                    $resetUrl = passwordResetApplicationBaseUrl()
                        . '/reset_password.php?token=' . rawurlencode($plainToken);
                }

                $connection->commit();
                $transactionStarted = false;

                if ($user && is_string($resetUrl)) {
                    try {
                        require_once __DIR__ . '/includes/smtp_mailer.php';
                        passwordResetSendSmtp((string)$user['email'], $resetUrl);
                    } catch (Throwable $mailError) {
                        error_log('Password reset email delivery failed: ' . $mailError->getMessage());
                        $invalidate = $connection->prepare('UPDATE password_reset_tokens SET used_at = NOW()
                            WHERE token_hash = ? AND used_at IS NULL');
                        $invalidate->bind_param('s', $tokenHash);
                        $invalidate->execute();
                        $invalidate->close();
                    }
                }
            }

            $notice = $genericNotice;
        } catch (Throwable $exception) {
            if ($transactionStarted && $connection instanceof mysqli) {
                $connection->rollback();
            }
            error_log('Password reset request failed: ' . $exception->getMessage());
            $error = 'Password reset is temporarily unavailable. Please try again later.';
        } finally {
            if ($connection instanceof mysqli) {
                $connection->close();
            }
        }
    }
}

$escape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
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
            <p class="password-reset-step-label">Account recovery</p>
            <h1 class="password-reset-title" id="passwordResetTitle">Forgot your password?</h1>
            <p class="password-reset-description">Enter the email address and, if your account has one on file, your date of birth. We’ll send a one-time reset link when the details match.</p>
            <div class="password-reset-progress" aria-label="Reset progress">
                <span class="active"></span><span></span><span></span>
            </div>

            <?php if ($error !== ''): ?>
                <div class="password-reset-alert" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= $escape($error) ?></span></div>
            <?php endif; ?>
            <?php if ($notice !== ''): ?>
                <div class="password-reset-alert success" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span><?= $escape($notice) ?></span></div>
            <?php endif; ?>

            <form method="POST" action="forgot_password.php" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <div class="password-reset-field">
                    <label for="resetEmail">Email address</label>
                    <input id="resetEmail" type="email" name="email" maxlength="100" autocomplete="email" required placeholder="you@example.com">
                </div>
                <div class="password-reset-field">
                    <label for="resetBirthDate">Date of birth <span>(if provided on your account)</span></label>
                    <input id="resetBirthDate" type="date" name="date_of_birth" max="<?= date('Y-m-d') ?>" autocomplete="bday">
                </div>
                <button class="password-reset-submit" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Send reset link</button>
            </form>

            <p class="password-reset-back"><a href="login.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to sign in</a></p>
        </section>
    </main>
</body>
</html>
