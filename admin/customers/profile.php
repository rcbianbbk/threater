<?php
require_once __DIR__ . '/../../db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!theaterIsAdminSession()) {
    theaterRedirect('admin_login.php');
}

$customer_id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($customer_id === false || $customer_id < 1) {
    http_response_code(400);
    exit('A valid customer ID is required.');
}

$customer_stmt = $conn->prepare("SELECT id, name, username, email, phone, location, profile_image, role, is_verified, account_status, created_at FROM users WHERE id = ?");
$customer_stmt->bind_param('i', $customer_id);
$customer_stmt->execute();
$customer = $customer_stmt->get_result()->fetch_assoc();
$customer_stmt->close();

if (!$customer) {
    http_response_code(404);
    exit('Customer account not found.');
}

$booking_stmt = $conn->prepare("
    SELECT b.id, b.ticket_code, b.seat_number, b.show_time, b.show_date, b.total_amount, b.status, b.payment_status, b.booking_date, m.title AS movie_title
    FROM bookings b
    INNER JOIN movies m ON m.id = b.movie_id
    WHERE b.user_id = ?
    ORDER BY b.booking_date DESC, b.id DESC
");
$booking_stmt->bind_param('i', $customer_id);
$booking_stmt->execute();
$booking_history = $booking_stmt->get_result();
$audit_stmt = $conn->prepare("
    SELECT actor, action, details, created_at
    FROM admin_audit_log
    WHERE target_user_id = ?
    ORDER BY created_at DESC, id DESC
    LIMIT 20
");
$audit_stmt->bind_param('i', $customer_id);
$audit_stmt->execute();
$audit_history = $audit_stmt->get_result();

$avatar_file = basename((string)($customer['profile_image'] ?? ''));
$avatar_path = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $avatar_file;
$has_avatar = $avatar_file !== '' && is_file($avatar_path);
$role = strtolower(trim((string)$customer['role'])) === 'admin' ? 'Admin' : 'Customer';
$status = strtolower(trim((string)$customer['account_status'])) === 'suspended' ? 'Suspended' : 'Active';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Customer Profile | Admin Console</title>
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        body { min-height:100vh; padding:32px 18px; background:#080d18; color:#e2e8f0; font-family:Arial,sans-serif; }
        .profile-page { max-width:1100px; margin:0 auto; }
        .profile-card { padding:26px; margin-bottom:20px; border:1px solid rgba(148,163,184,.18); border-radius:18px; background:#111827; }
        .profile-header { display:flex; align-items:center; gap:20px; }
        .profile-picture { width:92px; height:92px; border-radius:50%; object-fit:cover; background:#312e81; display:grid; place-items:center; color:#c7d2fe; font-size:32px; font-weight:700; }
        .profile-title { margin:0 0 6px; font-size:26px; color:#fff; }
        .profile-subtitle { margin:0; color:#94a3b8; }
        .profile-actions { margin-left:auto; }
        .profile-actions a { color:#c7d2fe; text-decoration:none; padding:10px 14px; border:1px solid rgba(129,140,248,.3); border-radius:10px; }
        .profile-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:16px; }
        .profile-field small { display:block; margin-bottom:6px; color:#94a3b8; text-transform:uppercase; font-size:11px; letter-spacing:.08em; }
        .profile-field strong { overflow-wrap:anywhere; color:#f8fafc; }
        .status-pill { display:inline-block; padding:5px 10px; border-radius:999px; background:rgba(16,185,129,.15); color:#6ee7b7; }
        .status-pill.suspended { background:rgba(239,68,68,.15); color:#fca5a5; }
        .profile-table-wrap { overflow-x:auto; }
        .profile-table { width:100%; min-width:720px; border-collapse:collapse; }
        .profile-table th,.profile-table td { padding:12px; text-align:left; border-bottom:1px solid rgba(148,163,184,.14); }
        .profile-table th { color:#94a3b8; font-size:11px; text-transform:uppercase; }
        h2 { margin:0 0 18px; color:#f8fafc; font-size:18px; }
        @media(max-width:600px) { body { padding:18px 12px; } .profile-card { padding:18px; } .profile-header { align-items:flex-start; flex-wrap:wrap; } .profile-actions { width:100%; margin:0; } }
    </style>
</head>
<body>
<main class="profile-page">
    <section class="profile-card profile-header">
        <?php if ($has_avatar): ?>
            <img class="profile-picture" src="<?= htmlspecialchars('uploads/' . rawurlencode($avatar_file), ENT_QUOTES, 'UTF-8') ?>" alt="Profile picture">
        <?php else: ?>
            <div class="profile-picture" aria-hidden="true"><?= htmlspecialchars(strtoupper(substr((string)$customer['name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <div>
            <p class="profile-subtitle">Customer profile · #<?= (int)$customer['id'] ?></p>
            <h1 class="profile-title"><?= htmlspecialchars($customer['name'], ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="profile-subtitle">@<?= htmlspecialchars((string)$customer['username'], ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <div class="profile-actions"><a href="dashboard.php?tab=usersTab">Back to Customer Management</a></div>
    </section>

    <section class="profile-card">
        <h2>Account Details</h2>
        <div class="profile-grid">
            <div class="profile-field"><small>Email address</small><strong><?= htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div class="profile-field"><small>Phone number</small><strong><?= htmlspecialchars((string)($customer['phone'] ?: 'Not provided'), ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div class="profile-field"><small>Location</small><strong><?= htmlspecialchars((string)($customer['location'] ?: 'Not provided'), ENT_QUOTES, 'UTF-8') ?></strong></div>
            <div class="profile-field"><small>Role</small><strong><?= $role ?></strong></div>
            <div class="profile-field"><small>Status</small><strong><span class="status-pill <?= $status === 'Suspended' ? 'suspended' : '' ?>"><?= $status ?></span></strong></div>
            <div class="profile-field"><small>Verified</small><strong><?= !empty($customer['is_verified']) ? 'Yes' : 'No' ?></strong></div>
            <div class="profile-field"><small>Registered</small><strong><?= htmlspecialchars(date('M d, Y H:i', strtotime($customer['created_at'])), ENT_QUOTES, 'UTF-8') ?></strong></div>
        </div>
    </section>

    <section class="profile-card">
        <h2>Booking &amp; Ticket History</h2>
        <div class="profile-table-wrap">
            <table class="profile-table">
                <thead><tr><th>Ticket</th><th>Movie</th><th>Seats</th><th>Screening date</th><th>Showtime</th><th>Amount</th><th>Status</th><th>Booked</th></tr></thead>
                <tbody>
                <?php if ($booking_history->num_rows > 0): ?>
                    <?php while ($booking = $booking_history->fetch_assoc()):
                        $cancelled = theaterBookingIsCancelled($booking);
                        $ticket_code = $booking['ticket_code'] ?: ('CW-' . str_pad((string)$booking['id'], 6, '0', STR_PAD_LEFT));
                    ?>
                        <tr>
                            <td><a href="ticket.php?id=<?= (int)$booking['id'] ?>" style="color:#a5b4fc;"><?= htmlspecialchars($ticket_code, ENT_QUOTES, 'UTF-8') ?></a></td>
                            <td><?= htmlspecialchars($booking['movie_title'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($booking['seat_number'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m-d', (string)($booking['show_date'] ?: substr((string)$booking['booking_date'], 0, 10)), new DateTimeZone('Asia/Kathmandu'))->format('M d, Y'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(theaterFormatShowtime($booking['show_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>Rs. <?= number_format((float)$booking['total_amount'], 2) ?></td>
                            <td><?= $cancelled ? 'Cancelled / Refunded' : htmlspecialchars($booking['status'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(date('M d, Y', strtotime($booking['booking_date'])), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="8">No bookings or tickets recorded for this account.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="profile-card">
        <h2>Admin Activity History</h2>
        <div class="profile-table-wrap">
            <table class="profile-table">
                <thead><tr><th>Action</th><th>Admin</th><th>Details</th><th>Date</th></tr></thead>
                <tbody>
                <?php if ($audit_history->num_rows > 0): ?>
                    <?php while ($audit = $audit_history->fetch_assoc()): ?>
                        <tr>
                            <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $audit['action'])), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($audit['actor'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)$audit['details'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($audit['created_at'])), ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="4">No admin actions recorded.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>
