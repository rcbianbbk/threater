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

$signup_redirect = theaterSafeLocalRedirect($_SERVER['REQUEST_URI'] ?? 'index.php');

// Handle AJAX Request to Mark Notifications as Read & Set Count to 0
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_notifications_read') {
    header('Content-Type: application/json');
    if (!theaterVerifySessionCsrfToken('notifications_csrf', $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        echo json_encode(['status' => 'error']);
        exit();
    }
    if ($notifications_table_available && isset($_SESSION['user_id'])) {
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

// Legacy popup submissions route to the dedicated authentication pages.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['popup_admin_login'])) {
    theaterRedirect('admin_login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['popup_user_login'])) {
    theaterRedirect('login.php?redirect=' . rawurlencode($signup_redirect));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['popup_user_signup'])) {
    theaterRedirect('signup.php?redirect=' . rawurlencode($signup_redirect));
}

$current_user = null;
$user_avatar_initial = "";
$notification_csrf = '';

if (isset($_SESSION['user_id'])) {
    $uid = intval($_SESSION['user_id']);
    $user_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $user_stmt->bind_param("i", $uid);
    $user_stmt->execute();
    $current_user = $user_stmt->get_result()->fetch_assoc();
    if ($current_user) {
        $user_avatar_initial = strtoupper(substr(trim($current_user['name']), 0, 1));
        $notification_csrf = theaterSessionCsrfToken('notifications_csrf');
    }
}

// Fetch Dynamic Announcement Bar message
$announcement_message = "";
if ($notifications_table_available) {
    $ann_stmt = $conn->prepare("SELECT message FROM notifications WHERE user_id IS NULL ORDER BY id DESC LIMIT 1");
    $ann_stmt->execute();
    $ann_row = $ann_stmt->get_result()->fetch_assoc();
    if ($ann_row) {
        $announcement_message = trim((string)($ann_row['message'] ?? ''));
    }
}
if ($announcement_message === '') {
    $announcement_message = "🎬 New movies have arrived! Book your favorite seats today and enjoy a special offer.";
}

// Fetch User Notifications & Unread Count for Bell Dropdown
$user_notifications = [];
$unread_count = 0;
if ($notifications_table_available && $current_user) {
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
$is_embedded_booking = $current_script === 'book.php' && ($_GET['embed'] ?? '') === '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="icon" href="favicon.svg" type="image/svg+xml">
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
    <link rel="stylesheet" href="assets/css/main.css?v=<?= (int)filemtime(__DIR__ . '/../assets/css/main.css') ?>">
    <?php if(isset($extra_css)) echo $extra_css; ?>
    <?php if ($is_embedded_booking): ?>
        <style>
            body.booking-embed-page #notification-bar,
            body.booking-embed-page > header,
            body.booking-embed-page > .main-footer,
            body.booking-embed-page > #cinemaChatWidget {
                display: none !important;
            }

            body.booking-embed-page main#booking {
                max-width: 1440px;
                margin: 14px auto 28px !important;
                padding: 0 14px;
            }

            body.booking-embed-page .booking-layout {
                gap: 18px;
            }
        </style>
    <?php endif; ?>
</head>
<body class="<?= $is_embedded_booking ? 'booking-embed-page' : '' ?>" style="background-color: #08090d; color: #e5e5e5; font-family: 'Plus Jakarta Sans', sans-serif; margin: 0;">

    <!-- Dynamic Notification / Announcement Bar -->
    <div id="notification-bar" style="background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; padding: 10px 20px; text-align: center; font-size: 13px; font-weight: 700; position: relative; width: 100%; z-index: 1001; box-shadow: 0 2px 10px rgba(212,175,55,0.3);">
        <div style="display: flex; justify-content: center; align-items: center; position: relative; max-width: 1200px; margin: 0 auto; gap: 8px;">
            <i class="fa-solid fa-bullhorn" style="font-size: 14px;"></i>
            <span><?= htmlspecialchars($announcement_message) ?></span>
            <button type="button" onclick="closeNotification()" style="background: none; border: none; color: #000; font-size: 18px; cursor: pointer; position: absolute; right: 10px; top: 50%; transform: translateY(-50%); padding: 0 5px;" title="Close">&times;</button>
        </div>
    </div>

    <!-- Luxury VIP navigation with visible overflow for dropdown menus. -->
    <header style="background: rgba(8, 11, 18, 0.95); border-bottom: 1px solid rgba(245, 196, 81, 0.2); position: sticky; top: 0; z-index: 1000; backdrop-filter: blur(12px); box-shadow: 0 10px 30px rgba(0,0,0,0.35); overflow: visible !important;">
        <nav class="navbar" aria-label="Primary navigation" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 35px; max-width: 1400px; margin: 0 auto; overflow: visible !important;">
            
            <div style="display: flex; align-items: center; gap: 12px;">
                <a href="index.php" class="brand-logo" style="text-decoration: none; font-size: 22px; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 10px; font-family: 'Cinzel', serif; letter-spacing: 1px;">
                    <i class="fa-solid fa-crown" style="color: #d4af37; font-size: 20px;"></i>
                    <span>CINE</span><span style="color: #d4af37;">PREMIERE</span>
                </a>
                
                <a href="admin_login.php" title="Admin Portal" style="background: transparent; border: none; color: rgba(212, 175, 55, 0.4); font-size: 13px; cursor: pointer; transition: 0.3s; padding: 4px;" onmouseover="this.style.color='#d4af37'" onmouseout="this.style.color='rgba(212, 175, 55, 0.4)'">
                    <i class="fa-solid fa-shield-halved"></i>
                </a>
            </div>

            <button type="button" class="mobile-menu-toggle" aria-label="Open navigation menu" aria-expanded="false" aria-controls="primaryNavMenu">
                <i class="fa-solid fa-bars" aria-hidden="true"></i>
            </button>

            <ul class="nav-menu" id="primaryNavMenu" style="display: flex; gap: 12px; list-style: none; align-items: center; margin: 0; padding: 0;">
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
                <li>
                    <a href="index.php#now-showing" class="nav-link" style="color: #b3b3b3;"><i class="fa-solid fa-film"></i> Now Showing</a>
                </li>
                <li>
                    <a href="index.php#coming-soon" class="nav-link" style="color: #b3b3b3;"><i class="fa-regular fa-calendar"></i> Coming Soon</a>
                </li>
                <?php if ($current_user): ?>
                    <li>
                        <a href="my_bookings.php" style="color: <?= ($current_script == 'my_bookings.php' || $current_script == 'ticket.php') ? '#d4af37' : '#b3b3b3' ?>; background: <?= ($current_script == 'my_bookings.php' || $current_script == 'ticket.php') ? 'rgba(212,175,55,0.1)' : 'transparent' ?>; border: <?= ($current_script == 'my_bookings.php' || $current_script == 'ticket.php') ? '1px solid rgba(212,175,55,0.4)' : '1px solid transparent' ?>; padding: 8px 18px; border-radius: 30px; text-decoration: none; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 7px; transition: 0.3s;">
                            <i class="fa-solid fa-ticket"></i> View Bookings
                        </a>
                    </li>
                    <li><a href="wishlist.php" class="nav-link" style="color:<?= $current_script === 'wishlist.php' ? '#d4af37' : '#b3b3b3' ?>;"><i class="fa-regular fa-heart"></i> Wishlist</a></li>
                    <li><a href="notifications.php" class="nav-link" style="color:<?= $current_script === 'notifications.php' ? '#d4af37' : '#b3b3b3' ?>;"><i class="fa-regular fa-bell"></i> Notifications</a></li>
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
                    <a href="login.php" style="color: #fff; background: transparent; border: 1px solid rgba(255,255,255,0.15); padding: 8px 18px; border-radius: 30px; font-size: 13px; font-weight: 600; display: flex; align-items: center; gap: 6px; transition: 0.3s;">
                        <i class="fa-solid fa-user" style="color: #d4af37;"></i> Login
                    </a>
                    <a href="signup.php" style="background: linear-gradient(135deg, #d4af37, #aa771c); color: #000; border: none; padding: 8px 20px; border-radius: 30px; font-size: 13px; font-weight: 700; box-shadow: 0 4px 15px rgba(212,175,55,0.35); transition: 0.3s;">
                    Sign Up
                    </a>
                <?php endif; ?>
            </div>
        </nav>
    </header>

    <script>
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
                        body: new URLSearchParams({
                            action: 'mark_notifications_read',
                            csrf_token: <?= json_encode($notification_csrf, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>
                        })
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

    const mobileMenuToggle = document.querySelector('.mobile-menu-toggle');
    const primaryNavMenu = document.getElementById('primaryNavMenu');
    if (mobileMenuToggle && primaryNavMenu) {
        const closeMobileMenu = () => {
            primaryNavMenu.classList.remove('is-open');
            mobileMenuToggle.setAttribute('aria-expanded', 'false');
            mobileMenuToggle.setAttribute('aria-label', 'Open navigation menu');
            mobileMenuToggle.innerHTML = '<i class="fa-solid fa-bars" aria-hidden="true"></i>';
        };
        mobileMenuToggle.addEventListener('click', () => {
            const isOpen = primaryNavMenu.classList.toggle('is-open');
            mobileMenuToggle.setAttribute('aria-expanded', String(isOpen));
            mobileMenuToggle.setAttribute('aria-label', isOpen ? 'Close navigation menu' : 'Open navigation menu');
            mobileMenuToggle.innerHTML = isOpen
                ? '<i class="fa-solid fa-xmark" aria-hidden="true"></i>'
                : '<i class="fa-solid fa-bars" aria-hidden="true"></i>';
        });
        primaryNavMenu.addEventListener('click', (event) => {
            if (event.target.closest('a')) closeMobileMenu();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') closeMobileMenu();
        });
    }

    </script>