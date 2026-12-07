<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

require_once __DIR__ . '/includes/password_reset_db.php';
$rawToken = $_GET['token'] ?? '';
if (is_string($rawToken) && preg_match('/^[a-f0-9]{64}$/', $rawToken) === 1) {
    $connection = null;
    try {
        $connection = passwordResetDatabaseConnection();
        $tokenHash = hash('sha256', $rawToken);
        $lookup = $connection->prepare('SELECT id FROM password_reset_tokens
            WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1');
        $lookup->bind_param('s', $tokenHash);
        $lookup->execute();
        $validToken = $lookup->get_result()->num_rows === 1;
        $lookup->close();
        if ($validToken) {
            $_SESSION['password_reset_token_hash'] = $tokenHash;
            session_regenerate_id(true);
            header('Location: reset_password.php');
            exit();
        }
    } catch (Throwable $exception) {
        error_log('Password reset link validation failed: ' . $exception->getMessage());
    } finally {
        if ($connection instanceof mysqli) {
            $connection->close();
        }
    }

    unset($_SESSION['password_reset_token_hash']);
    header('Location: forgot_password.php?expired=1');
    exit();
}

$sessionTokenHash = $_SESSION['password_reset_token_hash'] ?? '';
if (!is_string($sessionTokenHash) || preg_match('/^[a-f0-9]{64}$/', $sessionTokenHash) !== 1) {
    unset($_SESSION['password_reset_token_hash']);
    header('Location: forgot_password.php?expired=1');
    exit();
}

if (!isset($_SESSION['password_reset_csrf']) || !is_string($_SESSION['password_reset_csrf'])) {
    $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['password_reset_csrf'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $confirmationInput = $_POST['password_confirmation'] ?? '';
    $password = is_string($passwordInput) ? $passwordInput : '';
    $confirmation = is_string($confirmationInput) ? $confirmationInput : '';

    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        $error = 'Your session expired. Reload this page and try again.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $error = 'Choose a password between 8 and 72 characters long.';
    } elseif (!hash_equals($password, $confirmation)) {
        $error = 'The passwords do not match.';
    } else {
        $connection = null;
        $transactionStarted = false;
        try {
            $connection = passwordResetDatabaseConnection();
            $connection->begin_transaction();
            $transactionStarted = true;

            $tokenLookup = $connection->prepare('SELECT user_id FROM password_reset_tokens
                WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1 FOR UPDATE');
            $tokenLookup->bind_param('s', $sessionTokenHash);
            $tokenLookup->execute();
            $tokenRow = $tokenLookup->get_result()->fetch_assoc();
            $tokenLookup->close();

            if (!$tokenRow) {
                $connection->rollback();
                $transactionStarted = false;
                unset($_SESSION['password_reset_token_hash']);
                header('Location: forgot_password.php?expired=1');
                exit();
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            if (!is_string($passwordHash)) {
                throw new RuntimeException('Password hashing failed.');
            }

            $userId = (int)$tokenRow['user_id'];
            $updatePassword = $connection->prepare('UPDATE users SET password = ? WHERE id = ?');
            $updatePassword->bind_param('si', $passwordHash, $userId);
            $updatePassword->execute();
            if ($updatePassword->affected_rows !== 1) {
                throw new RuntimeException('The account password was not updated.');
            }
            $updatePassword->close();

            $consumeTokens = $connection->prepare('UPDATE password_reset_tokens SET used_at = NOW()
                WHERE user_id = ? AND used_at IS NULL');
            $consumeTokens->bind_param('i', $userId);
            $consumeTokens->execute();
            $consumeTokens->close();

            $connection->commit();
            $transactionStarted = false;
            unset(
                $_SESSION['password_reset_token_hash'],
                $_SESSION['password_reset_csrf']
            );
            session_regenerate_id(true);
            header('Location: login.php?reset=success');
            exit();
        } catch (Throwable $exception) {
            if ($transactionStarted && $connection instanceof mysqli) {
                $connection->rollback();
            }
            error_log('Password reset update failed: ' . $exception->getMessage());
            $error = 'We could not update your password right now. Please try again.';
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
    <meta name="robots" content="noindex,nofollow">
    <title>Reset Password | Cinema World</title>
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
            <h1 class="password-reset-title" id="passwordResetTitle">Create a new password</h1>
            <p class="password-reset-description">Choose a strong password you haven’t used before.</p>
            <div class="password-reset-progress" aria-label="Reset progress">
                <span class="complete"></span><span class="complete"></span><span class="active"></span>
            </div>

            <?php if ($error !== ''): ?>
                <div class="password-reset-alert" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= $escape($error) ?></span></div>
            <?php endif; ?>

            <form method="POST" action="reset_password.php" id="passwordResetForm" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <div class="password-reset-field">
                    <label for="newPassword">New password</label>
                    <div class="password-reset-control-wrap">
                        <input id="newPassword" type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required>
                        <button class="password-reset-toggle" type="button" data-password-toggle="newPassword" aria-label="Show password"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                    </div>
                    <div class="password-strength" id="passwordStrength" data-strength="0" aria-live="polite">
                        <div class="password-strength-bars" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                        <small class="password-strength-label" id="passwordStrengthLabel">Use at least 8 characters.</small>
                    </div>
                </div>
                <div class="password-reset-field">
                    <label for="confirmPassword">Confirm new password</label>
                    <div class="password-reset-control-wrap">
                        <input id="confirmPassword" type="password" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required>
                        <button class="password-reset-toggle" type="button" data-password-toggle="confirmPassword" aria-label="Show password"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                    </div>
                    <div class="password-match-message" id="passwordMatchMessage" aria-live="polite"></div>
                </div>
                <button class="password-reset-submit" type="submit"><i class="fa-solid fa-lock" aria-hidden="true"></i> Save new password</button>
            </form>

            <p class="password-reset-back"><a href="login.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Back to sign in</a></p>
        </section>
    </main>
    <script defer src="assets/js/password-reset.js"></script>
</body>
</html>
