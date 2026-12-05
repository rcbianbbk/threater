<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$verifiedReset = $_SESSION['password_reset_verified'] ?? null;
if (!is_array($verifiedReset)
    || (int)($verifiedReset['user_id'] ?? 0) < 1
    || (int)($verifiedReset['expires_at'] ?? 0) <= time()) {
    unset($_SESSION['password_reset_verified']);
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
    if (!is_string($submittedToken) || !hash_equals($csrfToken, $submittedToken)) {
        http_response_code(403);
        $error = 'Your session expired. Reload this page and try again.';
    } else {
        $passwordInput = $_POST['password'] ?? '';
        $confirmationInput = $_POST['password_confirmation'] ?? '';
        $password = is_string($passwordInput) ? $passwordInput : '';
        $confirmation = is_string($confirmationInput) ? $confirmationInput : '';

        if (strlen($password) < 8 || strlen($password) > 72) {
            $error = 'Choose a password between 8 and 72 bytes long.';
        } elseif (!hash_equals($password, $confirmation)) {
            $error = 'The passwords do not match.';
        } else {
            $connection = null;
            $updated = false;
            try {
                require_once __DIR__ . '/includes/password_reset_db.php';
                $connection = passwordResetDatabaseConnection();
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                if (!is_string($passwordHash)) {
                    throw new RuntimeException('Password hashing failed.');
                }

                $statement = $connection->prepare('UPDATE users SET password = ? WHERE id = ?');
                $statement->bind_param('si', $passwordHash, $verifiedReset['user_id']);
                $statement->execute();
                $updated = $statement->affected_rows === 1;
                $statement->close();
            } catch (Throwable $exception) {
                error_log('Password reset update failed: ' . $exception->getMessage());
                $error = 'We could not update your password right now. Please try again.';
            } finally {
                if ($connection instanceof mysqli) {
                    $connection->close();
                }
            }

            if ($updated) {
                $resetUserId = (int)$verifiedReset['user_id'];
                unset(
                    $_SESSION['password_reset_challenge'],
                    $_SESSION['password_reset_verified'],
                    $_SESSION['password_reset_request_times'],
                    $_SESSION['password_reset_csrf']
                );
                if ((int)($_SESSION['user_id'] ?? 0) === $resetUserId) {
                    unset($_SESSION['user_id'], $_SESSION['user_name']);
                }
                session_regenerate_id(true);
                header('Location: login.php?reset=success');
                exit();
            }

            if ($error === '' && !$updated) {
                unset($_SESSION['password_reset_verified']);
                $error = 'This reset request is no longer valid. Request a new code to continue.';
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
            <p class="password-reset-step-label">Account recovery · Step 3 of 3</p>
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
