<?php
$page_title = "My Bookings & Tickets";
include 'db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
theaterRequireActiveUser($conn);

// Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    theaterRedirect('login.php?redirect=' . rawurlencode($_SERVER['REQUEST_URI'] ?? theaterUrl('my_bookings.php')));
}

$user_id = intval($_SESSION['user_id']);
theaterExpirePendingBookings($conn);

$bookings_stmt = $conn->prepare("
    SELECT b.*, m.title as movie_title, m.poster_image, m.duration, m.genre 
    FROM bookings b
    JOIN movies m ON b.movie_id = m.id
    WHERE b.user_id = ?
      AND LOWER(TRIM(COALESCE(b.status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(b.payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
    ORDER BY b.id DESC
");
$bookings_stmt->bind_param("i", $user_id);
$bookings_stmt->execute();
$bookings_res = $bookings_stmt->get_result();

$cancelled_stmt = $conn->prepare("
    SELECT b.*, m.title AS movie_title, m.poster_image, m.duration, m.genre
    FROM bookings b
    JOIN movies m ON b.movie_id = m.id
    WHERE b.user_id = ?
      AND (
        LOWER(TRIM(COALESCE(b.status, ''))) IN ('cancelled', 'canceled')
        OR LOWER(TRIM(COALESCE(b.payment_status, ''))) IN ('cancelled', 'canceled', 'refund', 'refunded')
      )
    ORDER BY b.id DESC
");
$cancelled_stmt->bind_param("i", $user_id);
$cancelled_stmt->execute();
$cancelled_bookings_res = $cancelled_stmt->get_result();

include 'includes/header.php';
?>

<main class="container" style="margin-top: 25px; margin-bottom: 70px;">
    
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px;">
        <div>
            <h1 style="font-size: 28px; margin-bottom: 4px;">My Cinema Tickets</h1>
            <p style="color: var(--text-muted); font-size: 14px;">View your active reservations, digital passes, and order history.</p>
        </div>
        <a href="index.php#movies" class="btn btn-primary">
            <i class="fa-solid fa-plus"></i> Book Another Movie
        </a>
    </div>

    <?php if($bookings_res && $bookings_res->num_rows > 0): ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 24px;">
            <?php while($b = $bookings_res->fetch_assoc()): 
                $ticket_code = $b['ticket_code'] ?: ('CW-' . str_pad($b['id'], 6, '0', STR_PAD_LEFT));
                $poster = theaterMoviePosterUrl([
                    'id' => (int)$b['movie_id'],
                    'poster_image' => (string)($b['poster_image'] ?? ''),
                    'title' => (string)$b['movie_title'],
                ]);
                $payment_status = ucfirst(strtolower(trim((string)($b['payment_status'] ?? 'success'))));
                $booking_state = ucfirst(strtolower(trim((string)($b['status'] ?? 'active'))));
                $ticket_is_verified = strtolower($booking_state) === 'active'
                    && in_array(strtolower($payment_status), ['success', 'verified'], true);
            ?>
                <div class="glass-card" style="border-radius: var(--radius-lg); overflow: hidden; display: flex; flex-direction: column;">
                    
                    <!-- Card Top Header -->
                    <div style="background: linear-gradient(135deg, #1e1b4b, #0f172a); padding: 18px 20px; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 11px; font-weight: 700; color: #818cf8; letter-spacing: 1px;">
                            <i class="fa-solid fa-ticket"></i> <?= htmlspecialchars($ticket_code) ?>
                        </span>
                        <span class="booking-status-badge <?= $ticket_is_verified ? 'active' : 'payment' ?>">
                            <i class="fa-solid <?= $ticket_is_verified ? 'fa-circle-check' : 'fa-clock' ?>" style="font-size:10px;"></i> <?= htmlspecialchars($booking_state === 'Expired' ? 'Expired' : $payment_status, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>

                    <!-- Card Body -->
                    <div style="padding: 20px; display: flex; gap: 16px; flex-grow: 1;">
                        <img src="<?= htmlspecialchars($poster, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($b['movie_title'], ENT_QUOTES, 'UTF-8') ?>" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'" style="width: 80px; height: 115px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                        
                        <div style="flex-grow: 1;">
                            <h3 style="font-size: 17px; margin-bottom: 6px; color: #fff;"><?= htmlspecialchars($b['movie_title']) ?></h3>
                            <p style="color: var(--text-muted); font-size: 12px; margin-bottom: 8px;">
                                <?= htmlspecialchars(explode('/', $b['genre'])[0]) ?> • <?= $b['duration'] ?>m
                            </p>
                            
                            <div style="background: #090d16; padding: 10px 12px; border-radius: 6px; font-size: 13px; margin-bottom: 10px;">
                                <div style="display:flex; justify-content:space-between; margin-bottom: 4px;">
                                    <span style="color: var(--text-dim);">Screening date:</span>
                                    <strong style="color: #fff;"><?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m-d', (string)($b['show_date'] ?: substr((string)$b['booking_date'], 0, 10)), new DateTimeZone('Asia/Kathmandu'))->format('M d, Y'), ENT_QUOTES, 'UTF-8') ?></strong>
                                </div>
                                <div style="display:flex; justify-content:space-between; margin-bottom: 4px;">
                                    <span style="color: var(--text-dim);">Seats:</span>
                                    <strong style="color: var(--accent);"><?= htmlspecialchars($b['seat_number']) ?></strong>
                                </div>
                                <div style="display:flex; justify-content:space-between;">
                                    <span style="color: var(--text-dim);">Showtime:</span>
                                    <strong style="color: #fff;"><?= htmlspecialchars(theaterFormatShowtime($b['show_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Card Bottom Footer with Action -->
                    <div style="padding: 14px 20px; background: rgba(15,23,42,0.6); border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <small style="color: var(--text-dim); display: block; font-size: 11px;"><?= $ticket_is_verified ? 'Total Amount' : 'Amount / Payment Status' ?></small>
                            <strong style="color: #34d399; font-size: 15px;">Rs. <?= number_format($b['total_amount'] ?? 350, 2) ?></strong>
                        </div>
                        <a href="ticket.php?id=<?= (int)$b['id'] ?>" class="btn btn-accent btn-sm">
                            <i class="fa-solid <?= $ticket_is_verified ? 'fa-receipt' : 'fa-clock' ?>"></i> <?= $ticket_is_verified ? 'View E-Ticket' : 'View Status' ?>
                        </a>
                    </div>

                </div>
            <?php endwhile; ?>
        </div>
    <?php else: ?>
        <div class="glass-card" style="text-align: center; padding: 70px 20px; max-width: 550px; margin: 40px auto;">
            <div style="width: 80px; height: 80px; border-radius: 50%; background: rgba(99,102,241,0.15); display: flex; align-items: center; justify-content: center; font-size: 34px; color: #818cf8; margin: 0 auto 20px;">
                <i class="fa-solid fa-ticket-simple"></i>
            </div>
            <h2 style="margin-bottom: 8px;">No Bookings Found</h2>
            <p style="color: var(--text-muted); font-size: 14px; margin-bottom: 25px;">
                You haven't booked any movie tickets yet. Explore our latest blockbuster lineup!
            </p>
            <a href="index.php" class="btn btn-accent btn-lg">
                <i class="fa-solid fa-clapperboard"></i> Browse Now Showing
            </a>
        </div>
    <?php endif; ?>

    <?php
    $archived_stmt = $conn->prepare("
        SELECT b.*, COALESCE(m.title, 'Archived movie') AS movie_title
        FROM booking_archive b
        LEFT JOIN movies m ON b.movie_id = m.id
        WHERE b.user_id = ?
        ORDER BY b.id DESC
    ");
    $archived_stmt->bind_param('i', $user_id);
    $archived_stmt->execute();
    $archived_bookings = $archived_stmt->get_result();
    ?>
    <?php if ($archived_bookings && $archived_bookings->num_rows > 0): ?>
        <details class="cancelled-history" style="margin-top:24px;">
            <summary><i class="fa-solid fa-box-archive"></i> Archived booking history (<?= (int)$archived_bookings->num_rows ?>)</summary>
            <div class="table-responsive" style="margin-top:14px;">
                <table class="custom-table cancelled-history-table">
                    <thead><tr><th>Ticket</th><th>Movie</th><th>Seats</th><th>Screening</th><th>Status</th><th>Amount</th><th></th></tr></thead>
                    <tbody>
                    <?php while ($archived = $archived_bookings->fetch_assoc()):
                        $archivedCode = $archived['ticket_code'] ?: ('CW-' . str_pad((string)$archived['id'], 6, '0', STR_PAD_LEFT));
                        $archivedStatus = ucfirst(strtolower(trim((string)($archived['status'] ?? $archived['payment_status'] ?? 'archived'))));
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($archivedCode, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($archived['movie_title'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($archived['seat_number'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)($archived['show_date'] ?: substr((string)$archived['booking_date'], 0, 10)), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(theaterFormatShowtime($archived['show_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($archivedStatus, ENT_QUOTES, 'UTF-8') ?> / <?= htmlspecialchars(ucfirst(strtolower((string)($archived['payment_status'] ?? 'unknown'))), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>Rs. <?= number_format((float)($archived['total_amount'] ?? 0), 2) ?></td>
                            <td><a href="ticket.php?id=<?= (int)$archived['id'] ?>" class="btn btn-outline btn-sm">Details</a></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endif; ?>

    <?php if ($cancelled_bookings_res && $cancelled_bookings_res->num_rows > 0): ?>
        <details class="cancelled-history">
            <summary><i class="fa-solid fa-clock-rotate-left"></i> Cancelled &amp; Refunded History (<?= (int)$cancelled_bookings_res->num_rows ?>)</summary>
            <div class="table-responsive" style="margin-top:14px;">
                <table class="custom-table cancelled-history-table">
                    <thead>
                        <tr><th>Ticket</th><th>Movie</th><th>Seats</th><th>Screening</th><th>Payment</th><th>Amount</th></tr>
                    </thead>
                    <tbody>
                        <?php while ($cancelled = $cancelled_bookings_res->fetch_assoc()):
                            $cancelled_ticket_code = $cancelled['ticket_code'] ?: ('CW-' . str_pad($cancelled['id'], 6, '0', STR_PAD_LEFT));
                            $refund_status = in_array(strtolower(trim((string)($cancelled['payment_status'] ?? ''))), ['refund', 'refunded', 'cancelled', 'canceled'], true)
                                ? 'Refunded'
                                : 'Refund pending';
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($cancelled_ticket_code, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($cancelled['movie_title'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($cancelled['seat_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m-d', (string)($cancelled['show_date'] ?: substr((string)$cancelled['booking_date'], 0, 10)), new DateTimeZone('Asia/Kathmandu'))->format('M d, Y'), ENT_QUOTES, 'UTF-8') ?><br><small><?= htmlspecialchars(theaterFormatShowtime($cancelled['show_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></td>
                                <td><span class="booking-status-badge cancelled"><?= htmlspecialchars($refund_status, ENT_QUOTES, 'UTF-8') ?></span></td>
                                <td>Rs. <?= number_format((float)($cancelled['total_amount'] ?? 0), 2) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endif; ?>

</main>

<?php include 'includes/footer.php'; ?>