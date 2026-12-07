<?php
// Use Nepal Standard Time for theater dates and notifications.
date_default_timezone_set('Asia/Kathmandu');

require_once __DIR__ . '/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include_once __DIR__ . '/../db.php';
theaterRequireActiveUser($conn);

$admin_login_error = "";
$user_login_error = "";
$user_signup_error = "";

// Handle AJAX Request to Mark Notifications as Read & Set Count to 0
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_notifications_read') {
    header('Content-Type: application/json');
    if (isset($_SESSION['user_id'])) {
        $uid = intval($_SESSION['user_id']);
        $stmt = $conn->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        if ($stmt) {
            $stmt->bind_param("i", $uid);
            $stmt->execute();
            echo json_encode(['status' => 'success']);
            exit();
        }
    }
    echo json_encode(['status' => 'error']);
    exit();
}

// 1. Handle Admin Quick Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['popup_admin_login'])) {
    $username = trim($_POST['admin_username'] ?? '');
    $password = (string)($_POST['admin_password'] ?? '');

    $admin = theaterAuthenticateAdmin($conn, $username, $password);
    if ($admin) {
        session_regenerate_id(true);
        $_SESSION['admin'] = $admin['username'];
        $_SESSION['admin_logged'] = true;
        $_SESSION['admin_user'] = $admin['username'];
        if ($admin['user_id'] > 0) {
            $_SESSION['admin_user_id'] = $admin['user_id'];
        } else {
            unset($_SESSION['admin_user_id']);
        }
        header("Location: dashboard.php");
        exit();
    } else {
        $admin_login_error = "Invalid admin credentials.";
    }
}

// 2. Handle Client Quick Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['popup_user_login'])) {
    $email = trim($_POST['user_email'] ?? '');
    $password = (string)($_POST['user_password'] ?? '');

    $stmt = $conn->prepare("SELECT * FROM users WHERE email = ?");
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $user = $res->fetch_assoc();
            if (theaterVerifyAndUpgradePassword($conn, 'users', (int)$user['id'], $password, (string)$user['password'])) {
                if (strtolower(trim((string)$user['account_status'])) !== 'active') {
                    $user_login_error = "This account has been suspended. Contact the theater administrator for assistance.";
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user_name'] = $user['name'];
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit();
                }
            } else {
                $user_login_error = "Invalid password!";
            }
        } else {
            $user_login_error = "Email not found!";
        }
    }
}

// 3. Handle Client Quick Signup with Location
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['popup_user_signup'])) {
    $name = trim($_POST['signup_name'] ?? '');
    $email = trim($_POST['signup_email'] ?? '');
    $location = trim($_POST['signup_location'] ?? '');
    $password = (string)($_POST['signup_password'] ?? '');
    $confirm_password = (string)($_POST['signup_password_confirm'] ?? '');

    if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 100 || $location === '' || strlen($location) > 255
        || strlen($password) < 8 || strlen($password) > 72) {
        $user_signup_error = 'Enter valid details and a password between 8 and 72 characters.';
    } elseif (!hash_equals($password, $confirm_password)) {
        $user_signup_error = 'The passwords do not match.';
    }

    if ($user_signup_error === '') {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        $check->store_result();
        if ($check->num_rows > 0) {
            $user_signup_error = "Email already registered!";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $username = theaterGenerateUsername($conn, $email);
            $stmt = $conn->prepare("INSERT INTO users (name, username, email, location, password) VALUES (?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("sssss", $name, $username, $email, $location, $hashed_password);
                if ($stmt->execute()) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $stmt->insert_id;
                    $_SESSION['user_name'] = $name;
                    header("Location: " . $_SERVER['PHP_SELF']);
                    exit();
                } else {
                    $user_signup_error = "Registration failed. Try again.";
                }
            }
        }
    }
}

$current_user = null;
$user_avatar_initial = "";

if (isset($_SESSION['user_id'])) {
    $uid = intval($_SESSION['user_id']);
    $user_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $uid);
    $user_stmt->execute();
    $current_user = $user_stmt->get_result()->fetch_assoc();
    if ($current_user) {
        $user_avatar_initial = strtoupper(substr(trim($current_user['name']), 0, 1));
    }
}

// Fetch Dynamic Announcement Bar message
$announcement_message = "";
$ann_stmt = $conn->prepare("SELECT message FROM notifications WHERE user_id IS NULL ORDER BY id DESC LIMIT 1");
$ann_stmt->execute();
$ann_row = $ann_stmt->get_result()->fetch_assoc();
if ($ann_row) {
    $announcement_message = trim((string)($ann_row['message'] ?? ''));
}
if ($announcement_message === '') {
    $announcement_message = "🎬 New movies have arrived! Book your favorite seats today and enjoy a special offer.";
}

// Fetch User Notifications & Unread Count for Bell Dropdown
$user_notifications = [];
$unread_count = 0;
if ($current_user) {
    $uid = intval($current_user['id']);
    $notif_stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 10");
    $notif_stmt->bind_param("i", $uid);
    $notif_stmt->execute();
    $notif_q = $notif_stmt->get_result();
    while ($n = $notif_q->fetch_assoc()) {
        $user_notifications[] = $n;
        if (isset($n['is_read']) && intval($n['is_read']) === 0) {
            $unread_count++;
        }
    }
}

$current_script = basename($_SERVER['PHP_SELF']);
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
    <title><?= isset($page_title) ? htmlspecialchars($page_title) . ' - Luxury Cinema' : 'VIP Cinema Experience' ?></title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700;800&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <!-- Global CSS -->
    <link rel="stylesheet" href="assets/css/main.css">
    <?php if(isset($extra_css)) echo $extra_css; ?>
</head>
<body style="background-color: #050505; color: #e5e5e5; font-family: 'Plus Jakarta Sans', sans-serif; margin: 0;">

    <!-- Dynamic Notification / Announcement Bar -->
    <div id="notification-bar" style="background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; padding: 10px 20px; text-align: center; font-size: 13px; font-weight: 700; position: relative; width: 100%; z-index: 1001; box-shadow: 0 2px 10px rgba(212,175,55,0.3);">
        <div style="display: flex; justify-content: center; align-items: center; position: relative; max-width: 1200px; margin: 0 auto; gap: 8px;">
            <i class="fa-solid fa-bullhorn" style="font-size: 14px;"></i>
            <span><?= htmlspecialchars($announcement_message) ?></span>
            <button type="button" onclick="closeNotification()" style="background: none; border: none; color: #000; font-size: 18px; cursor: pointer; position: absolute; right: 10px; top: 50%; transform: translateY(-50%); padding: 0 5px;" title="Close">&times;</button>
        </div>
    </div>

    <!-- Luxury VIP navigation with visible overflow for dropdown menus. -->
    <header style="background: rgba(7, 7, 7, 0.95); border-bottom: 1px solid rgba(212, 175, 55, 0.2); position: sticky; top: 0; z-index: 1000; backdrop-filter: blur(12px); box-shadow: 0 10px 30px rgba(0,0,0,0.8); overflow: visible !important;">
        <nav class="navbar" aria-label="Primary navigation" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 35px; max-width: 1400px; margin: 0 auto; overflow: visible !important;">
            
            <div style="display: flex; align-items: center; gap: 12px;">
                <a href="index.php" class="brand-logo" style="text-decoration: none; font-size: 22px; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 10px; font-family: 'Cinzel', serif; letter-spacing: 1px;">
                    <i class="fa-solid fa-crown" style="color: #d4af37; font-size: 20px;"></i>
                    <span>CINE</span><span style="color: #d4af37;">PREMIERE</span>
                </a>
                
                <button type="button" onclick="openModal('adminLoginModal')" title="Admin Portal" style="background: transparent; border: none; color: rgba(212, 175, 55, 0.4); font-size: 13px; cursor: pointer; transition: 0.3s; padding: 4px;" onmouseover="this.style.color='#d4af37'" onmouseout="this.style.color='rgba(212, 175, 55, 0.4)'">
                    <i class="fa-solid fa-shield-halved"></i>
                </button>
            </div>

            <ul class="nav-menu" style="display: flex; gap: 12px; list-style: none; align-items: center; margin: 0; padding: 0;">
                <li>
                    <a href="index.php" style="color: <?= ($current_script == 'index.php') ? '#d4af37' : '#b3b3b3' ?>; background: <?= ($current_script == 'index.php') ? 'rgba(212,175,55,0.1)' : 'transparent' ?>; border: <?= ($current_script == 'index.php') ? '1px solid rgba(212,175,55,0.4)' : '1px solid transparent' ?>; padding: 8px 18px; border-radius: 30px; text-decoration: none; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 7px; transition: 0.3s;">
                        <i class="fa-solid fa-house" style="color: #d4af37;"></i> Home
                    </a>
                </li>
                <li>
                    <a href="index.php#movies" style="color: #b3b3b3; padding: 8px 18px; border-radius: 30px; text-decoration: none; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 7px; transition: 0.3s;">
                        <i class="fa-solid fa-clapperboard"></i> Movies
                    </a>
                </li>
                <?php if ($current_user): ?>
                    <li>
                        <a href="my_bookings.php" style="color: <?= ($current_script == 'my_bookings.php' || $current_script == 'ticket.php') ? '#d4af37' : '#b3b3b3' ?>; background: <?= ($current_script == 'my_bookings.php' || $current_script == 'ticket.php') ? 'rgba(212,175,55,0.1)' : 'transparent' ?>; border: <?= ($current_script == 'my_bookings.php' || $current_script == 'ticket.php') ? '1px solid rgba(212,175,55,0.4)' : '1px solid transparent' ?>; padding: 8px 18px; border-radius: 30px; text-decoration: none; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 7px; transition: 0.3s;">
                            <i class="fa-solid fa-ticket"></i> View Bookings
                        </a>
                    </li>
                <?php endif; ?>
                <li class="theme-menu-item">
                    <label class="sr-only" for="storefrontThemeSelect">Color theme</label>
                    <select id="storefrontThemeSelect" class="theme-selector" data-theme-select aria-label="Color theme">
                        <option value="system">System</option>
                        <option value="light">Light</option>
                        <option value="dark">Dark</option>
                    </select>
                </li>
            </ul>

            <div class="user-nav-actions" style="display: flex; align-items: center; gap: 14px; overflow: visible !important;">
                <?php if ($current_user): ?>
                    <!-- Notification Bell Icon with Dropdown -->
                    <div style="position: relative; overflow: visible !important;">
                        <button type="button" onclick="toggleNotifDropdown()" style="width: 40px; height: 40px; border-radius: 50%; background: #1a1a1a; border: 1px solid rgba(212,175,55,0.3); color: #d4af37; display: flex; align-items: center; justify-content: center; cursor: pointer; position: relative;">
                            <i class="fa-solid fa-bell"></i>
                            <span id="notifBadge" style="position: absolute; top: -4px; right: -4px; background: #ff5252; color: #fff; font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 50%; border: 2px solid #000; display: <?= ($unread_count > 0) ? 'inline-block' : 'none' ?>;"><?= $unread_count ?></span>
                        </button>

                        <!-- Notification dropdown -->
                        <div id="notifDropdown" style="display: none; position: absolute; right: 0; top: 50px; width: 320px; background: #121212; border: 1px solid rgba(212,175,55,0.3); border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.9); z-index: 999999; overflow: hidden;">
                            <div style="padding: 12px 16px; border-bottom: 1px solid rgba(255,255,255,0.1); display: flex; justify-content: space-between; align-items: center;">
                                <span style="font-weight: 700; font-size: 14px; color: #fff; font-family: 'Cinzel', serif;">Notifications</span>
                                <span id="unreadTextCount" style="font-size: 11px; color: #d4af37;"><?= $unread_count ?> unread</span>
                            </div>
                            <div style="max-height: 300px; overflow-y: auto;">
                                <?php if (empty($user_notifications)): ?>
                                    <div style="padding: 20px; text-align: center; color: #777; font-size: 13px;">No notifications yet.</div>
                                <?php else: ?>
                                    <?php foreach ($user_notifications as $n): ?>
                                        <div class="notif-item-row" style="padding: 12px 16px; border-bottom: 1px solid rgba(255,255,255,0.05); background: <?= (isset($n['is_read']) && $n['is_read'] == 0) ? 'rgba(212,175,55,0.05)' : 'transparent' ?>;">
                                            <p style="margin: 0 0 4px 0; font-size: 13px; color: #e5e5e5;"><?= htmlspecialchars($n['message']) ?></p>
                                            <span style="font-size: 10px; color: #888;">
                                                <i class="fa-regular fa-clock"></i> 
                                                <?= date('Y-m-d h:i A', strtotime($n['created_at'])) ?> (NPT)
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div style="display: flex; align-items: center; gap: 12px; position: relative;">
                        <a href="profile.php" title="<?= htmlspecialchars($current_user['name']) ?>" style="width: 40px; height: 40px; border-radius: 50%; background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; display: flex; align-items: center; justify-content: center; font-weight: 700; text-decoration: none; overflow: hidden; border: 2px solid rgba(212,175,55,0.5); box-shadow: 0 0 10px rgba(212,175,55,0.3);">
                            <?php if(!empty($current_user['profile_image']) && file_exists(__DIR__ . "/../uploads/" . $current_user['profile_image'])): ?>
                                <img src="uploads/<?= htmlspecialchars($current_user['profile_image']) ?>" alt="Avatar" style="width: 100%; height: 100%; object-fit: cover;">
                            <?php else: ?>
                                <?= $user_avatar_initial ?>
                            <?php endif; ?>
                        </a>
                        <a href="logout.php" style="color: #ff5252; border: 1px solid rgba(255,82,82,0.3); background: rgba(255,82,82,0.05); padding: 7px 12px; border-radius: 8px; text-decoration: none; font-size: 13px; transition: 0.3s;" title="Logout">
                            <i class="fa-solid fa-right-from-bracket"></i>
                        </a>
                    </div>
                <?php elseif (isset($_SESSION['admin'])): ?>
                    <a href="dashboard.php" style="background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; padding: 8px 16px; border-radius: 8px; text-decoration: none; font-size: 13px; font-weight: 700;">
                        <i class="fa-solid fa-gauge-high"></i> Dashboard
                    </a>
                    <a href="logout.php" style="background: #1a1a1a; color: #ff5252; border: 1px solid rgba(255,82,82,0.3); padding: 8px 12px; border-radius: 8px; text-decoration: none;">
                        <i class="fa-solid fa-power-off"></i>
                    </a>
                <?php else: ?>
                    <a href="user_login.php" style="color: #fff; background: transparent; border: 1px solid rgba(255,255,255,0.15); padding: 8px 18px; border-radius: 30px; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 6px; transition: 0.3s;">
                        <i class="fa-solid fa-user" style="color: #d4af37;"></i> Login
                    </a>
                    <a href="signup.php" style="background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; border: none; padding: 8px 20px; border-radius: 30px; font-size: 13px; font-weight: 700; box-shadow: 0 4px 15px rgba(212,175,55,0.35); transition: 0.3s;">
                    Sign Up
                    </a>
                <?php endif; ?>
            </div>
        </nav>
    </header>

    <!-- Modals -->
    <div id="adminLoginModal" style="display: <?= !empty($admin_login_error) ? 'flex' : 'none' ?>; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.85); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(8px);">
        <div style="width: 100%; max-width: 400px; background: #121212; border: 1px solid rgba(212,175,55,0.4); border-radius: 14px; padding: 30px; position: relative;">
            <button type="button" onclick="closeModal('adminLoginModal')" style="position: absolute; top: 15px; right: 15px; background: transparent; border: none; color: #aaa; font-size: 18px; cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            <div style="text-align: center; margin-bottom: 24px;">
                <i class="fa-solid fa-shield-halved" style="font-size: 36px; color: #d4af37; margin-bottom: 10px;"></i>
                <h3 style="font-family: 'Cinzel', serif; color: #fff; margin: 0; font-size: 20px;">Admin Portal</h3>
            </div>
            <?php if(!empty($admin_login_error)): ?>
                <div style="background: rgba(255,82,82,0.1); border: 1px solid rgba(255,82,82,0.3); color: #ff5252; padding: 10px; border-radius: 6px; font-size: 13px; margin-bottom: 15px; text-align: center;"><?= htmlspecialchars($admin_login_error) ?></div>
            <?php endif; ?>
            <form method="POST" action="">
                <input type="hidden" name="popup_admin_login" value="1">
                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 12px; color: #bbb; margin-bottom: 6px;">Username</label>
                    <input type="text" name="admin_username" required style="width: 100%; padding: 10px 14px; background: #1a1a1a; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; box-sizing: border-box;">
                </div>
                <div style="margin-bottom: 24px;">
                    <label style="display: block; font-size: 12px; color: #bbb; margin-bottom: 6px;">Password</label>
                    <input type="password" name="admin_password" required style="width: 100%; padding: 10px 14px; background: #1a1a1a; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; box-sizing: border-box;">
                </div>
                <button type="submit" style="width: 100%; background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; border: none; padding: 12px; border-radius: 8px; font-weight: 700; cursor: pointer;">Authenticate</button>
            </form>
        </div>
    </div>

    <div id="userLoginModal" style="display: <?= !empty($user_login_error) ? 'flex' : 'none' ?>; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.85); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(8px);">
        <div style="width: 100%; max-width: 400px; background: #121212; border: 1px solid rgba(212,175,55,0.4); border-radius: 14px; padding: 30px; position: relative;">
            <button type="button" onclick="closeModal('userLoginModal')" style="position: absolute; top: 15px; right: 15px; background: transparent; border: none; color: #aaa; font-size: 18px; cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            <div style="text-align: center; margin-bottom: 24px;">
                <i class="fa-solid fa-user-circle" style="font-size: 36px; color: #d4af37; margin-bottom: 10px;"></i>
                <h3 style="font-family: 'Cinzel', serif; color: #fff; margin: 0; font-size: 20px;">Client Login</h3>
            </div>
            <?php if(!empty($user_login_error)): ?>
                <div style="background: rgba(255,82,82,0.1); border: 1px solid rgba(255,82,82,0.3); color: #ff5252; padding: 10px; border-radius: 6px; font-size: 13px; margin-bottom: 15px; text-align: center;"><?= htmlspecialchars($user_login_error) ?></div>
            <?php endif; ?>
            <form method="POST" action="">
                <input type="hidden" name="popup_user_login" value="1">
                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 12px; color: #bbb; margin-bottom: 6px;">Email Address</label>
                    <input type="email" name="user_email" required style="width: 100%; padding: 10px 14px; background: #1a1a1a; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; box-sizing: border-box;">
                </div>
                <div style="margin-bottom: 24px;">
                    <label style="display: block; font-size: 12px; color: #bbb; margin-bottom: 6px;">Password</label>
                    <input type="password" name="user_password" required style="width: 100%; padding: 10px 14px; background: #1a1a1a; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; box-sizing: border-box;">
                    <div style="margin-top:8px; text-align:right; font-size:12px;">
                        <a href="forgot_password.php" style="color:#d4af37; font-weight:600;">Forgot password?</a>
                    </div>
                </div>
                <button type="submit" style="width: 100%; background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; border: none; padding: 12px; border-radius: 8px; font-weight: 700; cursor: pointer;">Login</button>
            </form>
            <p style="margin:16px 0 0; color:#aaa; text-align:center; font-size:13px;">Don't have an account? <a href="signup.php" style="color:#f3d16a; font-weight:700;">Sign Up</a></p>
        </div>
    </div>

    <div id="userSignupModal" style="display: <?= !empty($user_signup_error) ? 'flex' : 'none' ?>; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.85); z-index: 99999; align-items: center; justify-content: center; backdrop-filter: blur(8px);">
        <div style="width: 100%; max-width: 400px; background: #121212; border: 1px solid rgba(212,175,55,0.4); border-radius: 14px; padding: 30px; position: relative;">
            <button type="button" onclick="closeModal('userSignupModal')" style="position: absolute; top: 15px; right: 15px; background: transparent; border: none; color: #aaa; font-size: 18px; cursor: pointer;"><i class="fa-solid fa-xmark"></i></button>
            <div style="text-align: center; margin-bottom: 24px;">
                <i class="fa-solid fa-user-plus" style="font-size: 36px; color: #d4af37; margin-bottom: 10px;"></i>
                <h3 style="font-family: 'Cinzel', serif; color: #fff; margin: 0; font-size: 20px;">VIP Registration</h3>
            </div>
            <?php if(!empty($user_signup_error)): ?>
                <div style="background: rgba(255,82,82,0.1); border: 1px solid rgba(255,82,82,0.3); color: #ff5252; padding: 10px; border-radius: 6px; font-size: 13px; margin-bottom: 15px; text-align: center;"><?= htmlspecialchars($user_signup_error) ?></div>
            <?php endif; ?>
            <form method="POST" action="">
                <input type="hidden" name="popup_user_signup" value="1">
                <div style="margin-bottom: 12px;">
                    <label style="display: block; font-size: 12px; color: #bbb; margin-bottom: 4px;">Full Name</label>
                    <input type="text" name="signup_name" required style="width: 100%; padding: 10px 14px; background: #1a1a1a; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; box-sizing: border-box;">
                </div>
                <div style="margin-bottom: 12px;">
                    <label style="display: block; font-size: 12px; color: #bbb; margin-bottom: 4px;">Email Address</label>
                    <input type="email" name="signup_email" required style="width: 100%; padding: 10px 14px; background: #1a1a1a; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; box-sizing: border-box;">
                </div>
                <div style="margin-bottom: 12px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                        <label style="font-size: 12px; color: #bbb;">Location / City</label>
                        <button type="button" onclick="detectLocation()" style="background: none; border: none; color: #d4af37; font-size: 11px; cursor: pointer; text-decoration: underline;"><i class="fa-solid fa-location-crosshairs"></i> Detect My Location</button>
                    </div>
                    <input type="text" id="signup_location" name="signup_location" required placeholder="Detecting or enter location" style="width: 100%; padding: 10px 14px; background: #1a1a1a; border: 1px solid rgba(255,255,255,0.15); color: #fff; border-radius: 8px; box-sizing: border-box;">
                </div>
                <div style="margin-bottom: 12px;">
                    <label style="display: block; font-size: 12px; color: #bbb; margin-bottom: 4px;">Password</label>
                    <div class="password-toggle-field">
                        <input type="password" id="headerSignupPassword" name="signup_password" minlength="8" maxlength="72" required autocomplete="new-password">
                        <button type="button" class="password-toggle-button" onclick="toggleHeaderPassword('headerSignupPassword', this)" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
                    </div>
                </div>
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 12px; color: #bbb; margin-bottom: 4px;">Confirm Password</label>
                    <div class="password-toggle-field">
                        <input type="password" id="headerSignupConfirm" name="signup_password_confirm" minlength="8" maxlength="72" required autocomplete="new-password">
                        <button type="button" class="password-toggle-button" onclick="toggleHeaderPassword('headerSignupConfirm', this)" aria-label="Show confirm password"><i class="fa-regular fa-eye"></i></button>
                    </div>
                </div>
                <button type="submit" style="width: 100%; background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; border: none; padding: 12px; border-radius: 8px; font-weight: 700; cursor: pointer;">Sign Up</button>
            </form>
            <p style="margin:16px 0 0; color:#aaa; text-align:center; font-size:13px;">Already have an account? <a href="user_login.php" style="color:#f3d16a; font-weight:700;">Login</a></p>
        </div>
    </div>

    <script>
    function openModal(modalId) {
        document.getElementById(modalId).style.display = 'flex';
    }

    function closeModal(modalId) {
        document.getElementById(modalId).style.display = 'none';
    }

    function toggleHeaderPassword(inputId, button) {
        const input = document.getElementById(inputId);
        const icon = button.querySelector('i');
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        icon.classList.toggle('fa-eye', !visible);
        icon.classList.toggle('fa-eye-slash', visible);
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    }

    function closeNotification() {
        const notifBar = document.getElementById('notification-bar');
        if (notifBar) {
            notifBar.style.display = 'none';
        }
    }

    function toggleNotifDropdown() {
        const dropdown = document.getElementById('notifDropdown');
        if (dropdown) {
            const isVisible = dropdown.style.display === 'block';
            dropdown.style.display = isVisible ? 'none' : 'block';

            if (!isVisible) {
                const badge = document.getElementById('notifBadge');
                const unreadText = document.getElementById('unreadTextCount');
                
                if (badge && badge.style.display !== 'none' && parseInt(badge.innerText) > 0) {
                    fetch('', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: 'action=mark_notifications_read'
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            badge.style.display = 'none';
                            badge.innerText = '0';
                            if (unreadText) unreadText.innerText = '0 unread';
                            
                            document.querySelectorAll('.notif-item-row').forEach(row => {
                                row.style.background = 'transparent';
                            });
                        }
                    })
                    .catch(err => console.error('Error marking notifications as read:', err));
                }
            }
        }
    }

    window.addEventListener('click', function(e) {
        const dropdown = document.getElementById('notifDropdown');
        if (dropdown && dropdown.style.display === 'block') {
            if (!e.target.closest('button[onclick="toggleNotifDropdown()"]') && !e.target.closest('#notifDropdown')) {
                dropdown.style.display = 'none';
            }
        }
    });

    window.addEventListener('DOMContentLoaded', (event) => {
        const locationInput = document.getElementById('signup_location');
        if (locationInput && navigator.geolocation) {
            locationInput.value = "Requesting location permission...";
            navigator.geolocation.getCurrentPosition(
                async function(position) {
                    const lat = position.coords.latitude;
                    const lon = position.coords.longitude;
                    try {
                        const response = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}`);
                        const data = await response.json();
                        const address = data.address;
                        const city = address.city || address.town || address.village || address.state || "Unknown City";
                        locationInput.value = city;
                    } catch (error) {
                        locationInput.value = `Lat: ${lat.toFixed(2)}, Lon: ${lon.toFixed(2)}`;
                    }
                },
                function(error) {
                    locationInput.value = "";
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        }
    });

    function detectLocation() {
        const locationInput = document.getElementById('signup_location');
        if (navigator.geolocation) {
            locationInput.value = "Detecting location...";
            navigator.geolocation.getCurrentPosition(
                async function(position) {
                    const lat = position.coords.latitude;
                    const lon = position.coords.longitude;
                    try {
                        const response = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}`);
                        const data = await response.json();
                        const address = data.address;
                        const city = address.city || address.town || address.village || address.state || "Unknown City";
                        locationInput.value = city;
                    } catch (error) {
                        locationInput.value = `Lat: ${lat.toFixed(2)}, Lon: ${lon.toFixed(2)}`;
                    }
                },
                function(error) {
                    alert("Location access denied or unavailable.");
                    locationInput.value = "";
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
            );
        }
    }
    </script>
</body>
</html>