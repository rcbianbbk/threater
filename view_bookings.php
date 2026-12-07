<?php
$page_title = "Customer Bookings Report";
include 'db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!theaterIsAdminSession()) {
    theaterRedirect('admin_login.php');
}

// Fetch all bookings with user and movie details
$bookings_stmt = $conn->prepare("
    SELECT b.*, u.name AS user_name, u.email AS user_email, m.title AS movie_title, m.price AS movie_price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN movies m ON b.movie_id = m.id
    ORDER BY b.id DESC
");
$bookings_stmt->execute();
$result = $bookings_stmt->get_result();

include 'includes/header.php';
?>

<main class="container" style="margin-top: 25px; margin-bottom: 70px;">
    
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px;">
        <div>
            <h1 style="font-size: 28px; margin-bottom: 4px;">Customer Booking Records</h1>
            <p style="color: var(--text-muted); font-size: 14px;">Detailed transaction log of all reservations and payments.</p>
        </div>
        <div style="display: flex; gap: 10px;">
            <a href="dashboard.php" class="btn btn-outline">
                <i class="fa-solid fa-gauge-high"></i> Admin Dashboard
            </a>
            <button onclick="window.print()" class="btn btn-accent">
                <i class="fa-solid fa-print"></i> Print Report
            </button>
        </div>
    </div>

    <div class="glass-card" style="padding: 24px;">
        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Booking ID</th>
                        <th>Ticket Code</th>
                        <th>Customer</th>
                        <th>Movie Title</th>
                        <th>Seats</th>
                        <th>Screening</th>
                        <th>Showtime</th>
                        <th>Total Paid</th>
                        <th>Txn Reference</th>
                        <th>Status</th>
                        <th>Booked</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): 
                            $ticket_code = $row['ticket_code'] ?: ('CW-' . str_pad($row['id'], 6, '0', STR_PAD_LEFT));
                            $booking_cancelled = theaterBookingIsCancelled($row);
                            $booking_payment_status = ucfirst(strtolower(trim((string)($row['payment_status'] ?? 'success'))));
                        ?>
                            <tr>
                                <td>#<?= $row['id'] ?></td>
                                <td>
                                    <a href="ticket.php?id=<?= $row['id'] ?>" target="_blank" style="color: #818cf8; font-weight: 700; font-family: 'Outfit';">
                                        <?= htmlspecialchars($ticket_code) ?>
                                    </a>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($row['user_name']) ?></strong>
                                    <small style="display: block; color: var(--text-dim);"><?= htmlspecialchars($row['user_email']) ?></small>
                                </td>
                                <td><?= htmlspecialchars($row['movie_title']) ?></td>
                                <td><strong style="color: var(--accent);"><?= htmlspecialchars($row['seat_number']) ?></strong></td>
                                <td><?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m-d', (string)($row['show_date'] ?: substr((string)$row['booking_date'], 0, 10)), new DateTimeZone('Asia/Kathmandu'))->format('M d, Y'), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(theaterFormatShowtime($row['show_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><strong>Rs. <?= number_format($row['total_amount'] ?? $row['movie_price'], 2) ?></strong></td>
                                <td>
                                    <span style="font-family: monospace; background: #090d16; padding: 4px 8px; border-radius: 4px; border: 1px solid var(--border-color); color: #38bdf8; font-size: 12px;">
                                        <?= htmlspecialchars($row['transaction_id'] ?? 'N/A') ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="booking-status-badge <?= $booking_cancelled ? 'cancelled' : (in_array($booking_payment_status, ['Success', 'Verified'], true) ? 'active' : 'payment') ?>">
                                        <?= htmlspecialchars($booking_cancelled ? 'Cancelled · Refunded' : $booking_payment_status, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                                <td style="font-size: 12px; color: var(--text-dim);"><?= date('M d, Y', strtotime($row['booking_date'])) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="11" style="text-align: center; padding: 40px; color: var(--text-muted);">
                                No customer booking records found.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</main>

<?php include 'includes/footer.php'; ?>