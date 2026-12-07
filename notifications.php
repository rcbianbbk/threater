<?php
$page_title = 'My Notifications';
include 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
theaterRequireActiveUser($conn);
if (empty($_SESSION['user_id'])) {
    theaterRedirect('login.php?redirect=' . rawurlencode('notifications.php'));
}
$userId = (int)$_SESSION['user_id'];
$csrfToken = theaterSessionCsrfToken('notifications_csrf');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!theaterVerifySessionCsrfToken('notifications_csrf', $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your session expired. Reload the page and try again.';
    } elseif ($notifications_table_available) {
        $readStmt = $conn->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
        $readStmt->bind_param('i', $userId);
        $readStmt->execute();
        $readStmt->close();
    }
}
$notifications = [];
if ($notifications_table_available) {
    $noticeStmt = $conn->prepare('SELECT id, message, type, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100');
    $noticeStmt->bind_param('i', $userId);
    $noticeStmt->execute();
    $notifications = $noticeStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $noticeStmt->close();
}
include 'includes/header.php';
?>
<main class="container customer-notifications-page">
    <header class="wishlist-heading">
        <div><p class="home-eyebrow"><span></span> YOUR ACCOUNT</p><h1>Notifications</h1><p>Booking confirmations and payment status updates for your account.</p></div>
        <?php if ($notifications): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"><button class="btn btn-outline" type="submit"><i class="fa-solid fa-check-double"></i> Mark all read</button></form><?php endif; ?>
    </header>
    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if (!$notifications_table_available): ?>
        <section class="wishlist-empty"><h2>Notifications are temporarily unavailable</h2><p>Your bookings remain available under My Bookings.</p><a class="btn btn-outline" href="my_bookings.php">View my bookings</a></section>
    <?php elseif (!$notifications): ?>
        <section class="wishlist-empty"><i class="fa-regular fa-bell"></i><h2>You’re all caught up</h2><p>Booking and payment updates for this account will appear here.</p></section>
    <?php else: ?>
        <div class="customer-notification-list">
        <?php foreach ($notifications as $notification): ?>
            <article class="customer-notification <?= !(int)$notification['is_read'] ? 'is-unread' : '' ?>">
                <span class="customer-notification-icon"><i class="fa-solid <?= strpos((string)$notification['type'], 'payment') !== false ? 'fa-credit-card' : 'fa-ticket' ?>"></i></span>
                <div><p><?= nl2br(htmlspecialchars((string)$notification['message'], ENT_QUOTES, 'UTF-8')) ?></p><time datetime="<?= htmlspecialchars(date('c', strtotime((string)$notification['created_at'])), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(date('M j, Y · g:i A', strtotime((string)$notification['created_at'])), ENT_QUOTES, 'UTF-8') ?> NPT</time></div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php include 'includes/footer.php'; ?>
