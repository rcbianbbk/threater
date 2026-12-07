<?php
$page_title = "Create Customer Account";
include 'db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$error = "";
$redirect = theaterSafeLocalRedirect($_POST['redirect'] ?? $_GET['redirect'] ?? 'index.php');

if (isset($_POST['signup'])) {
    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim($_POST['phone'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $confirm_password = (string)($_POST['confirm_password'] ?? '');

    if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 100 || strlen($phone) > 20) {
        $error = 'Enter a valid name, email address, and phone number.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $error = 'Password must be between 8 and 72 characters long.';
    } elseif (!hash_equals($password, $confirm_password)) {
        $error = 'The passwords do not match.';
    }

    if ($error === '') {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "This email address is already registered. Please sign in.";
        } else {
            $hashed_pass = password_hash($password, PASSWORD_DEFAULT);
            $username = theaterGenerateUsername($conn, $email);
            $stmt = $conn->prepare("INSERT INTO users (name, username, email, phone, password, is_verified) VALUES (?, ?, ?, ?, ?, 1)");
            $stmt->bind_param("sssss", $name, $username, $email, $phone, $hashed_pass);

            if ($stmt->execute()) {
                $_SESSION['success_msg'] = "Account successfully registered! Please sign in.";
                header("Location: user_login.php?redirect=" . rawurlencode($redirect));
                exit();
            } else {
                $error = "Registration failed! Please try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
    <title>Create Account - Cinema World</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        body {
            background-color: #0b0f17;
            color: #f8fafc;
            font-family: 'Plus Jakarta Sans', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 20px;
        }

        .glass-card {
            position: relative;
            background: rgba(17, 24, 39, 0.85);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 20px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7);
            width: 100%;
            max-width: 460px;
            padding: 35px 30px;
        }

        .brand-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            text-decoration: none;
            font-family: 'Outfit', sans-serif;
            font-size: 22px;
            font-weight: 800;
            color: #fff;
            letter-spacing: 0.5px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-label {
            display: block;
            margin-bottom: 6px;
            font-size: 13px;
            font-weight: 600;
            color: #cbd5e1;
        }

        .form-control {
            width: 100%;
            padding: 11px 14px;
            border-radius: 10px;
            border: 1px solid #374151;
            background: #1f2937;
            color: #fff;
            font-size: 14px;
            outline: none;
            transition: all 0.2s;
        }

        .form-control:focus {
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
        }

        /* Support box styling matched to the existing design. */
        .support-box {
            margin-top: 22px;
            background: rgba(255, 255, 255, 0.02);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: 14px;
            padding: 16px;
            text-align: center;
        }

        .support-box p {
            font-size: 13px;
            color: #94a3b8;
            margin-bottom: 12px;
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .support-links {
            display: flex;
            justify-content: center;
            gap: 10px;
        }

        .support-btn {
            font-size: 13px;
            padding: 8px 16px;
            border-radius: 50px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-weight: 600;
            transition: all 0.2s ease;
            border: 1px solid transparent;
        }

        .support-btn.gmail {
            background: rgba(31, 41, 55, 0.8);
            color: #eab308;
            border-color: #374151;
        }
        .support-btn.gmail:hover {
            background: #374151;
        }

        .support-btn.whatsapp {
            background: rgba(31, 41, 55, 0.8);
            color: #22c55e;
            border-color: #374151;
        }
        .support-btn.whatsapp:hover {
            background: #374151;
        }

        .btn-submit {
            width: 100%;
            padding: 12px;
            border-radius: 10px;
            background: linear-gradient(135deg, #6366f1, #4f46e5);
            color: #fff;
            border: none;
            font-weight: 700;
            font-size: 15px;
            cursor: pointer;
            transition: opacity 0.2s;
            margin-top: 5px;
        }

        .btn-submit:hover {
            opacity: 0.9;
        }
    </style>
</head>
<body>

    <div class="glass-card">
            <label class="sr-only" for="registerThemeSelect">Color theme</label>
            <select id="registerThemeSelect" class="theme-selector" data-theme-select aria-label="Color theme" style="display:block; margin:0 0 18px auto;">
                <option value="system">System</option>
                <option value="light">Light</option>
                <option value="dark">Dark</option>
            </select>
        
        <div style="text-align: center; margin-bottom: 24px;">
            <a href="index.php" class="brand-logo" style="margin-bottom: 10px;">
                <i class="fa-solid fa-film" style="color: #6366f1;"></i>
                <span>CINEMA</span> WORLD
            </a>
            <h2 style="font-size: 22px; font-weight: 700; margin-bottom: 4px;">Create Account</h2>
            <p style="color: #94a3b8; font-size: 13px;">Join Cinema World for instant tickets & exclusive seats</p>
        </div>

        <?php if(!empty($error)): ?>
            <div style="margin-bottom: 15px; padding: 10px 14px; background: rgba(239, 68, 68, 0.1); color: #f87171; border-radius: 8px; font-size: 13px; border: 1px solid rgba(239, 68, 68, 0.2);">
                <i class="fa-solid fa-triangle-exclamation"></i> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-group">
                <label class="form-label"><i class="fa-regular fa-user"></i> Full Name</label>
                <input type="text" name="name" class="form-control" placeholder="e.g. Alex Johnson" required autofocus>
            </div>

            <div class="form-group">
                <label class="form-label"><i class="fa-regular fa-envelope"></i> Email Address</label>
                <input type="email" name="email" class="form-control" placeholder="alex@example.com" required>
            </div>

            <div class="form-group">
                <label class="form-label"><i class="fa-solid fa-phone"></i> Phone Number (Optional)</label>
                <input type="text" name="phone" class="form-control" placeholder="+977 98XXXXXXXX">
            </div>

            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label"><i class="fa-solid fa-lock"></i> Password</label>
                <div class="password-toggle-field">
                    <input type="password" id="registerPassword" name="password" class="form-control" placeholder="At least 8 characters" minlength="8" maxlength="72" autocomplete="new-password" required>
                    <button type="button" class="password-toggle-button" onclick="toggleRegisterPassword('registerPassword', this)" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                </div>
            </div>

            <div class="form-group" style="margin-bottom: 20px;">
                <label class="form-label"><i class="fa-solid fa-lock"></i> Confirm Password</label>
                <div class="password-toggle-field">
                    <input type="password" id="registerConfirmPassword" name="confirm_password" class="form-control" placeholder="Re-enter your password" minlength="8" maxlength="72" autocomplete="new-password" required>
                    <button type="button" class="password-toggle-button" onclick="toggleRegisterPassword('registerConfirmPassword', this)" aria-label="Show confirm password"><i class="fa-regular fa-eye"></i></button>
                </div>
            </div>

            <button type="submit" name="signup" class="btn-submit">
                <i class="fa-solid fa-user-plus"></i> Create Customer Account
            </button>
        </form>

        <!-- Customer support section -->
        <div class="support-box">
            <p><i class="fa-solid fa-headset"></i> Need help with registration?</p>
            <div class="support-links">
                <!-- Gmail Direct Link -->
                <a href="https://mail.google.com/mail/?view=cm&fs=1&to=rcbian.bbk@gmail.com&su=Registration%20Support" target="_blank" class="support-btn gmail">
                    <i class="fa-solid fa-envelope" style="color: #eab308;"></i> Email Support
                </a>
                <!-- WhatsApp Direct Link -->
                <a href="https://wa.me/9779716811009?text=Hello,%20I%20need%20help%20with%20registration." target="_blank" class="support-btn whatsapp">
                    <i class="fa-brands fa-whatsapp" style="color: #22c55e;"></i> WhatsApp
                </a>
            </div>
        </div>

        <div style="text-align: center; margin-top: 20px; padding-top: 15px; border-top: 1px solid rgba(255,255,255,0.06); font-size: 13px; color: #94a3b8;">
            Already have an account? <a href="user_login.php?redirect=<?= rawurlencode($redirect) ?>" style="color: #6366f1; font-weight: 700; text-decoration: none;">Login</a>
        </div>

        <div style="text-align: center; margin-top: 10px;">
            <a href="index.php" style="color: #64748b; font-size: 12px; text-decoration: none;">
                <i class="fa-solid fa-arrow-left"></i> Back to Movies
            </a>
        </div>
    </div>

    <script>
    function toggleRegisterPassword(inputId, button) {
        const input = document.getElementById(inputId);
        const icon = button.querySelector('i');
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        icon.classList.toggle('fa-eye', !visible);
        icon.classList.toggle('fa-eye-slash', visible);
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    }
    </script>
</body>
</html>