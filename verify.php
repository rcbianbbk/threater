<?php
$page_title = "Verify OTP";
include 'db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$phone = $_SESSION['temp_phone'] ?? '';
if (!is_string($phone) || trim($phone) === '') {
    theaterRedirect('signup.php');
}
$csrf_token = theaterSessionCsrfToken('verify_csrf');
$msg = "";
$err = "";

if (isset($_POST['verify'])) {
    $submitted_token = $_POST['csrf_token'] ?? '';
    $otp_input = $_POST['otp'] ?? '';
    $otp = is_string($otp_input) ? trim($otp_input) : '';

    if (!theaterVerifySessionCsrfToken('verify_csrf', $submitted_token)) {
        http_response_code(403);
        $err = 'Your session expired. Reload this page and try again.';
    } elseif (!preg_match('/^\d{4,6}$/', $otp)) {
        $err = 'Enter the verification code sent to your phone.';
    } else {
        $stmt = $conn->prepare("SELECT id FROM users WHERE phone = ? AND otp = ? LIMIT 1");
        $stmt->bind_param("ss", $phone, $otp);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user) {
            $user_id = (int)$user['id'];
            $update = $conn->prepare("UPDATE users SET is_verified = 1, otp = NULL WHERE id = ?");
            $update->bind_param("i", $user_id);
            $update->execute();
            $update->close();
            unset($_SESSION['temp_phone'], $_SESSION['demo_otp'], $_SESSION['verify_csrf']);
            $_SESSION['success_msg'] = "Phone verified successfully! Please sign in.";
            theaterRedirect('login.php');
        } else {
            $err = "Invalid verification code. Please try again.";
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
    <title>Verify Phone Code - Cinema World</title>
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/main.css">
</head>
<body style="display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px;">

    <div class="glass-card" style="width: 100%; max-width: 420px; padding: 40px 35px; text-align: center;">
        <div style="width: 60px; height: 60px; border-radius: 16px; background: rgba(6,182,212,0.15); color: #22d3ee; display: flex; align-items: center; justify-content: center; font-size: 26px; margin: 0 auto 16px;">
            <i class="fa-solid fa-mobile-screen"></i>
        </div>
        
        <h2 style="font-size: 22px; margin-bottom: 6px;">Enter Security Code</h2>
        <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 20px;">
            Enter the one-time verification code sent to your phone number.
        </p>

        <?php if($err != ""): ?>
            <div class="alert alert-danger" role="alert"><i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group">
                <input type="text" name="otp" class="form-control" maxlength="6" placeholder="• • • •" required autofocus style="text-align: center; font-size: 24px; letter-spacing: 8px; font-family: monospace;">
            </div>

            <button type="submit" name="verify" class="btn btn-accent btn-lg" style="width: 100%; margin-top: 10px;">
                <i class="fa-solid fa-check"></i> Verify & Continue
            </button>
        </form>

        <div style="margin-top: 20px;">
            <a href="login.php" style="color: var(--text-dim); font-size: 13px;">
                <i class="fa-solid fa-arrow-left"></i> Back to Login
            </a>
        </div>
    </div>

</body>
</html>