<?php
$page_title = "Digital E-Ticket Pass";
include 'db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
theaterRequireActiveUser($conn);
theaterExpirePendingBookings($conn);

$booking_id = intval($_GET['id'] ?? 0);

if ($booking_id <= 0) {
    theaterRedirect('my_bookings.php');
}

// Fetch booking details
$stmt = $conn->prepare("
    SELECT b.*, u.name as user_name, u.email as user_email, u.phone as user_phone,
           m.title as movie_title, m.poster_image, m.duration, m.genre, m.price as single_price
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN movies m ON b.movie_id = m.id
    WHERE b.id = ?
");
$stmt->bind_param("i", $booking_id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    $archiveStmt = $conn->prepare("
        SELECT b.*, u.name as user_name, u.email as user_email, u.phone as user_phone,
               m.title as movie_title, m.poster_image, m.duration, m.genre, m.price as single_price
        FROM booking_archive b
        LEFT JOIN users u ON b.user_id = u.id
        LEFT JOIN movies m ON b.movie_id = m.id
        WHERE b.id = ?
        LIMIT 1
    ");
    $archiveStmt->bind_param('i', $booking_id);
    $archiveStmt->execute();
    $booking = $archiveStmt->get_result()->fetch_assoc();
    $archiveStmt->close();
    if ($booking) {
        $booking['user_name'] = $booking['user_name'] ?: 'Former customer';
        $booking['movie_title'] = $booking['movie_title'] ?: 'Archived movie';
    }
}

if (!$booking) {
    echo "Ticket not found or invalid booking ID.";
    exit();
}

// Ensure security: user can only view their own ticket (unless admin)
if (empty($_SESSION['user_id']) && !theaterIsAdminSession()) {
    theaterRedirect('login.php?redirect=' . rawurlencode($_SERVER['REQUEST_URI'] ?? theaterUrl('ticket.php')));
}
if (!theaterIsAdminSession() && (int)$_SESSION['user_id'] !== (int)$booking['user_id']) {
    http_response_code(403);
    exit('You do not have permission to view this ticket.');
}

$ticket_cancelled = theaterBookingIsCancelled($booking);
$ticket_payment_status = strtolower(trim((string)($booking['payment_status'] ?? 'success')));
$ticket_payment_label = in_array($ticket_payment_status, ['refund', 'refunded'], true)
    ? 'Refunded'
    : ucfirst($ticket_payment_status);
$ticket_booking_status = strtolower(trim((string)($booking['status'] ?? 'active')));
$ticket_code = $booking['ticket_code'] ?: ('CW-' . str_pad($booking['id'], 6, '0', STR_PAD_LEFT));
$ticketShowDate = trim((string)($booking['show_date'] ?? ''));
if ($ticketShowDate === '' || !theaterIsValidReleaseDate($ticketShowDate)) {
    $ticketShowDate = substr((string)($booking['booking_date'] ?? ''), 0, 10);
}
$ticketShowDateObject = DateTimeImmutable::createFromFormat('!Y-m-d', $ticketShowDate, new DateTimeZone('Asia/Kathmandu'));
$ticketShowDateLabel = $ticketShowDateObject ? $ticketShowDateObject->format('M d, Y') : 'Not recorded';
$ticketHallName = 'Not recorded';
if (theaterIsValidReleaseDate($ticketShowDate) && !empty($booking['movie_id'])) {
    $hallStmt = $conn->prepare("SELECT screen_name, TIME_FORMAT(show_time, '%h:%i %p') AS display_time
        FROM shows WHERE movie_id = ? AND show_date = ?");
    $ticketMovieId = (int)$booking['movie_id'];
    $hallStmt->bind_param('is', $ticketMovieId, $ticketShowDate);
    $hallStmt->execute();
    $hallResult = $hallStmt->get_result();
    while ($show = $hallResult->fetch_assoc()) {
        if (strcasecmp(
            theaterFormatShowtime($show['display_time']),
            theaterFormatShowtime($booking['show_time'] ?? '')
        ) === 0) {
            $ticketHallName = trim((string)$show['screen_name']) ?: 'Not recorded';
            break;
        }
    }
    $hallStmt->close();
}
$ticketShowtimePassed = $ticketShowDate < (new DateTimeImmutable('today', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d')
    || ($ticketShowDate === (new DateTimeImmutable('today', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d')
        && theaterShowtimeHasPassed($booking['show_time'] ?? '') === true);
$ticket_is_verified = !$ticket_cancelled
    && !$ticketShowtimePassed
    && $ticket_booking_status === 'active'
    && in_array($ticket_payment_status, ['success', 'verified'], true);
$ticket_status_label = $ticket_cancelled
    ? 'Cancelled'
    : ($ticketShowtimePassed || $ticket_booking_status === 'expired'
        ? 'Expired'
        : ($ticket_booking_status === 'completed'
            ? 'Completed'
            : ($ticket_is_verified ? 'Verified' : $ticket_payment_label)));
$qr_data = theaterUrl('admin_verify_ticket.php?ticket=' . rawurlencode($ticket_code));
$ticketMovie = theaterEnrichMovieAssets($conn, [
    'id' => (int)$booking['movie_id'],
    'title' => (string)$booking['movie_title'],
    'poster_image' => (string)($booking['poster_image'] ?? ''),
]);
$poster = theaterMoviePosterUrl($ticketMovie);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
    <title>E-Ticket: <?= htmlspecialchars($ticket_code) ?> - Cinema World</title>
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;700;800;900&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Libre+Barcode+128&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="stylesheet" href="assets/css/main.css">
    <style>
        body {
            background-color: #060910;
            padding: 30px 15px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }

        .ticket-wrapper {
            max-width: 650px;
            width: 100%;
            margin: 0 auto;
        }

        .ticket-pass {
            background: #0f1523;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 24px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.7);
            position: relative;
            overflow: hidden;
        }

        .ticket-hero {
            background: linear-gradient(180deg, rgba(15, 23, 42, 0.2) 0%, rgba(15, 23, 42, 0.95) 100%), url('<?= htmlspecialchars($poster) ?>') center/cover no-repeat;
            padding: 30px;
            position: relative;
        }

        .ticket-hero-content {
            position: relative;
            z-index: 2;
            display: flex;
            gap: 20px;
            align-items: center;
        }

        .ticket-poster-thumb {
            width: 90px;
            height: 130px;
            object-fit: cover;
            border-radius: 12px;
            border: 2px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.5);
        }

        .ticket-details-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            padding: 24px 30px;
            background: #0f1523;
        }

        .detail-cell small {
            display: block;
            color: var(--text-dim);
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin-bottom: 4px;
            font-weight: 600;
        }

        .detail-cell strong {
            color: #fff;
            font-size: 15px;
        }

        .ticket-stub {
            background: #0a0e1a;
            border-top: 2px dashed rgba(255, 255, 255, 0.12);
            padding: 24px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
        }

        /* Notches */
        .stub-notch-left, .stub-notch-right {
            position: absolute;
            top: -14px;
            width: 28px;
            height: 28px;
            background: #060910;
            border-radius: 50%;
            z-index: 10;
        }
        .stub-notch-left { left: -14px; }
        .stub-notch-right { right: -14px; }

        .barcode-font {
            font-family: 'Libre Barcode 128', cursive, monospace;
            font-size: 44px;
            color: rgba(255, 255, 255, 0.85);
            letter-spacing: 2px;
            line-height: 1;
        }

        /* Print Mode styles */
        @media print {
            body {
                background: white !important;
                color: black !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .ticket-pass {
                border: 2px solid #000 !important;
                box-shadow: none !important;
                background: white !important;
                color: black !important;
            }
            .ticket-hero {
                background: #f1f5f9 !important;
                color: black !important;
            }
            .ticket-hero h2, .ticket-details-grid strong, .detail-cell strong {
                color: black !important;
            }
            .detail-cell small {
                color: #64748b !important;
            }
            .ticket-stub {
                background: #f8fafc !important;
                border-top: 2px dashed #000 !important;
            }
            .stub-notch-left, .stub-notch-right {
                background: white !important;
            }
            .barcode-font {
                color: black !important;
            }
        }
    </style>
</head>
<body>

    <div class="ticket-wrapper">
        <!-- Top Action Controls -->
        <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <a href="my_bookings.php" class="btn btn-outline btn-sm">
                <i class="fa-solid fa-arrow-left"></i> My Bookings
            </a>
            <div style="display: flex; gap: 10px;">
                <button onclick="window.print()" class="btn btn-accent btn-sm">
                    <i class="fa-solid fa-print"></i> Print Ticket
                </button>
                <a href="index.php" class="btn btn-outline btn-sm">
                    <i class="fa-solid fa-house"></i> Home
                </a>
            </div>
        </div>

        <!-- Digital Boarding Pass Ticket -->
        <div class="ticket-pass">
            
            <!-- Hero Header -->
            <div class="ticket-hero">
                <div class="ticket-hero-content">
                    <img src="<?= htmlspecialchars($poster) ?>" alt="Poster" class="ticket-poster-thumb">
                    <div>
                        <span class="badge-status" style="font-size: 11px; margin-bottom: 6px; display: inline-block;">
                            <i class="fa-solid fa-film"></i> <?= htmlspecialchars($ticketHallName, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                        <h2 style="font-size: 24px; color: #fff; margin-bottom: 6px; line-height: 1.2;">
                            <?= htmlspecialchars($booking['movie_title']) ?>
                        </h2>
                        <p style="color: var(--text-muted); font-size: 13px;">
                            <?= htmlspecialchars($booking['genre']) ?> • <?= $booking['duration'] ?> Mins
                        </p>
                    </div>
                </div>
            </div>

            <!-- Ticket Information Details Grid -->
            <div class="ticket-details-grid">
                <div class="detail-cell">
                    <small>Screening Date</small>
                    <strong><?= htmlspecialchars($ticketShowDateLabel, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="detail-cell">
                    <small>Showtime</small>
                    <strong style="color: var(--accent);"><?= htmlspecialchars(theaterFormatShowtime($booking['show_time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="detail-cell">
                    <small>Hall / screen</small>
                    <strong><?= htmlspecialchars($ticketHallName, ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div class="detail-cell">
                    <small>Selected Seats</small>
                    <strong style="color: #34d399; font-size: 18px;"><?= htmlspecialchars($booking['seat_number']) ?></strong>
                </div>
                <div class="detail-cell">
                    <small>Total Amount</small>
                    <strong>Rs. <?= number_format($booking['total_amount'] ?? ($booking['single_price'] ?: 350), 2) ?></strong>
                </div>
                <div class="detail-cell">
                    <small>Guest Name</small>
                    <strong><?= htmlspecialchars($booking['user_name']) ?></strong>
                </div>
                <div class="detail-cell">
                    <small>Booking / Payment</small>
                    <strong class="booking-status-badge <?= $ticket_cancelled || $ticket_status_label === 'Expired' ? 'cancelled' : ($ticket_is_verified ? 'active' : 'payment') ?>">
                        <i class="fa-solid <?= $ticket_cancelled || $ticket_status_label === 'Expired' ? 'fa-circle-xmark' : ($ticket_is_verified ? 'fa-circle-check' : 'fa-clock') ?>" style="font-size:12px;"></i>
                        <?= htmlspecialchars($ticket_status_label, ENT_QUOTES, 'UTF-8') ?>
                    </strong>
                </div>
                <div class="detail-cell">
                    <small>Booking Date</small>
                    <strong style="font-size: 13px;"><?= date('M d, Y', strtotime($booking['booking_date'])) ?></strong>
                </div>
            </div>

            <!-- Ticket Stub with Barcode & QR Code -->
            <div class="ticket-stub">
                <div class="stub-notch-left"></div>
                <div class="stub-notch-right"></div>

                <div>
                    <span style="display: block; font-size: 11px; color: var(--text-dim); text-transform: uppercase; font-weight: 700; letter-spacing: 1px; margin-bottom: 2px;">
                        Boarding Ticket Code
                    </span>
                    <strong style="font-size: 18px; color: #818cf8; letter-spacing: 1.5px; font-family: 'Outfit', sans-serif;">
                        <?= htmlspecialchars($ticket_code) ?>
                    </strong>
                    <div class="barcode-font"><?= htmlspecialchars($ticket_code) ?></div>
                    <small style="color: var(--text-dim); font-size: 10px; display: block; margin-top: -4px;">Txn Ref: <?= htmlspecialchars($booking['transaction_id'] ?? 'Pending manual review') ?></small>
                </div>

                <div style="text-align: center;">
                    <?php if ($ticket_is_verified): ?>
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=110x110&data=<?= urlencode($qr_data) ?>" alt="Verified ticket QR" style="width: 85px; height: 85px; background: #fff; padding: 4px; border-radius: 8px; border: 2px solid var(--accent); display: block;">
                        <small style="color: var(--text-dim); font-size: 10px; display: block; margin-top: 4px;">Admin verification QR</small>
                    <?php else: ?>
                        <span style="display:grid;place-items:center;width:85px;height:85px;border-radius:8px;background:rgba(148,163,184,.08);color:#94a3b8;"><i class="fa-solid fa-clock" style="font-size:24px;"></i></span>
                        <small style="color: var(--text-dim); font-size: 10px; display: block; margin-top: 4px;">Not valid for entry</small>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <p class="no-print" style="text-align: center; color: var(--text-dim); font-size: 12px; margin-top: 20px;">
            <?php if ($ticket_is_verified): ?>
                <i class="fa-solid fa-circle-info"></i> Present this verified ticket QR for one-time admin check at the cinema entrance.
            <?php else: ?>
                <i class="fa-solid fa-circle-info"></i> This reservation is not an entry ticket. Payment must be verified before a QR pass is issued.
            <?php endif; ?>
        </p>
    </div>

</body>
</html>