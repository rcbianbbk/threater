<?php
$page_title = 'Verify Ticket';
require_once __DIR__ . '/../../includes/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!theaterIsAdminSession()) {
    theaterRedirect('admin_login.php');
}
require_once __DIR__ . '/../../db.php';

$csrf_token = $_SESSION['admin_csrf_token'] ?? '';
if (!is_string($csrf_token) || strlen($csrf_token) !== 64) {
    $csrf_token = bin2hex(random_bytes(32));
    $_SESSION['admin_csrf_token'] = $csrf_token;
}
$ticket_code = trim(is_string($_POST['ticket_code'] ?? $_GET['ticket'] ?? null)
    ? (string)($_POST['ticket_code'] ?? $_GET['ticket'] ?? '')
    : '');
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_token = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted_token) || !hash_equals($csrf_token, $submitted_token)) {
        http_response_code(403);
        exit('Your session expired or this request could not be verified.');
    }

    if ($ticket_code === '' || strlen($ticket_code) > 50) {
        $message = 'Enter a valid ticket code.';
        $message_type = 'error';
    } else {
        $transaction_started = false;
        try {
            $conn->begin_transaction();
            $transaction_started = true;
            $booking_stmt = $conn->prepare('SELECT * FROM bookings WHERE ticket_code = ? LIMIT 1 FOR UPDATE');
            $booking_stmt->bind_param('s', $ticket_code);
            $booking_stmt->execute();
            $booking = $booking_stmt->get_result()->fetch_assoc();
            $booking_stmt->close();

            if (!$booking && preg_match('/^CW-(\d{6,})$/', $ticket_code, $matches)) {
                $legacy_id = (int)$matches[1];
                $booking_stmt = $conn->prepare("SELECT * FROM bookings WHERE id = ?
                    AND (ticket_code IS NULL OR ticket_code = '' OR ticket_code = ?) LIMIT 1 FOR UPDATE");
                $booking_stmt->bind_param('is', $legacy_id, $ticket_code);
                $booking_stmt->execute();
                $booking = $booking_stmt->get_result()->fetch_assoc();
                $booking_stmt->close();
            }

            if (!$booking) {
                $message = 'Ticket not found or it has already been archived.';
                $message_type = 'error';
            } else {
                $payment_status = strtolower(trim((string)($booking['payment_status'] ?? '')));
                $booking_status = strtolower(trim((string)($booking['status'] ?? '')));
                $show_date = trim((string)($booking['show_date'] ?? ''));
                if (!theaterIsValidReleaseDate($show_date)) {
                    $show_date = substr((string)($booking['booking_date'] ?? ''), 0, 10);
                }
                $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
                $show_passed = !theaterIsValidReleaseDate($show_date)
                    || $show_date < $today
                    || ($show_date === $today && theaterShowtimeHasPassed($booking['show_time'] ?? '') === true);

                if (in_array($booking_status, ['cancelled', 'canceled', 'expired', 'completed'], true)
                    || in_array($payment_status, ['cancelled', 'canceled', 'refund', 'refunded', 'failed', 'expired'], true)) {
                    $message = $booking_status === 'completed'
                        ? 'This ticket has already been used.'
                        : 'This ticket is cancelled or expired and cannot be accepted.';
                    $message_type = 'error';
                } elseif (!in_array($payment_status, ['success', 'verified'], true)) {
                    $message = 'Payment is not verified. Do not admit this booking.';
                    $message_type = 'error';
                } elseif ($show_passed) {
                    $message = 'This screening has already passed.';
                    $message_type = 'error';
                } elseif ($booking_status !== 'active') {
                    $message = 'This booking is not active and cannot be accepted.';
                    $message_type = 'error';
                } else {
                    $update = $conn->prepare("UPDATE bookings SET status = 'Completed'
                        WHERE id = ? AND status = 'Active' AND payment_status IN ('Success', 'Verified')");
                    $update->bind_param('i', $booking['id']);
                    $update->execute();
                    if ($update->affected_rows !== 1) {
                        throw new RuntimeException('Ticket status changed during verification.');
                    }
                    $message = 'Ticket verified. The booking has been marked as used.';
                    $message_type = 'success';
                }
            }
            $conn->commit();
            $transaction_started = false;
        } catch (Throwable $exception) {
            if ($transaction_started) {
                $conn->rollback();
            }
            error_log('Admin ticket verification failed: ' . $exception->getMessage());
            $message = 'Ticket verification failed. Please try again.';
            $message_type = 'error';
        }
    }
}

include __DIR__ . '/../../includes/header.php';
?>
<main class="container" style="max-width:760px;min-height:60vh;padding-top:50px;padding-bottom:60px;">
    <section class="glass-card" style="padding:28px;">
        <p class="home-eyebrow"><span></span> ADMIN TICKET CHECK</p>
        <h1 style="margin:0 0 8px;">Verify entry ticket</h1>
        <p style="color:var(--text-muted);margin:0 0 22px;">Only active bookings with verified payment can be accepted. A successful scan marks the ticket as used.</p>
        <?php if ($message !== ''): ?>
            <div role="status" style="margin-bottom:18px;padding:13px 15px;border-radius:10px;background:<?= $message_type === 'success' ? 'rgba(16,185,129,.12)' : 'rgba(239,68,68,.12)' ?>;color:<?= $message_type === 'success' ? '#6ee7b7' : '#fca5a5' ?>;">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <label for="ticket_code" style="display:block;margin-bottom:8px;font-weight:700;">Ticket code</label>
            <input id="ticket_code" name="ticket_code" type="text" maxlength="50" value="<?= htmlspecialchars($ticket_code, ENT_QUOTES, 'UTF-8') ?>" required autocomplete="off" style="width:100%;padding:12px;border:1px solid var(--border-color);border-radius:8px;background:#0b1220;color:#fff;">
            <button type="submit" class="btn btn-primary" style="margin-top:14px;"><i class="fa-solid fa-qrcode"></i> Verify ticket</button>
            <a href="dashboard.php?tab=ticketsTab" class="btn btn-outline" style="margin-top:14px;">Back to tickets</a>
        </form>
    </section>
</main>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
