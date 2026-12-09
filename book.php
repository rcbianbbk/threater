
<?php
$page_title = "Book Tickets & Select Seats";
include 'db.php';
date_default_timezone_set('Asia/Kathmandu');
$booking_embed_mode = ($_GET['embed'] ?? '') === '1';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
theaterRequireActiveUser($conn);
$booking_csrf = theaterSessionCsrfToken('booking_csrf');

// User must be logged in to book seats
if (!isset($_SESSION['user_id'])) {
    theaterRedirect('login.php?redirect=' . rawurlencode($_SERVER['REQUEST_URI']));
}

$user_id = intval($_SESSION['user_id']);
$movie_id = intval($_GET['movie_id'] ?? 0);
$movie_stmt = $conn->prepare("SELECT m.*,
    (SELECT AVG(r.rating) FROM movie_ratings r WHERE r.movie_id = m.id AND r.is_approved = 1 AND r.review_status = 'approved') AS display_rating,
    (SELECT COUNT(*) FROM movie_ratings r WHERE r.movie_id = m.id AND r.is_approved = 1 AND r.review_status = 'approved') AS rating_count
    FROM movies m WHERE m.id = ?");
$movie_stmt->bind_param("i", $movie_id);
$movie_stmt->execute();
$movie = $movie_stmt->get_result()->fetch_assoc();

if (!$movie) {
    theaterRedirect('index.php');
}
$movie = theaterEnrichMovieAssets($conn, $movie);
$movie_trailer_video_id = theaterYouTubeVideoId((string)($movie['trailer_url'] ?? ''));

$theater_timezone = new DateTimeZone('Asia/Kathmandu');
$theater_now = new DateTimeImmutable('now', $theater_timezone);
$today = $theater_now->format('Y-m-d');
$booking_window = theaterGetRollingBookingWindow($theater_now);
$is_upcoming = theaterMovieIsUpcoming($movie, $today);
$is_archived = theaterMovieIsArchived($movie, $today);
$release_date = trim((string)($movie['release_date'] ?? ''));
$advance_open_date = '';
if ($release_date !== '' && theaterIsValidReleaseDate($release_date)) {
    $advance_open_date = (new DateTimeImmutable($release_date, $theater_timezone))->modify('-7 days')->format('Y-m-d');
}
$minimum_show_date = $today;
$screening_schedule = theaterGetMovieScreeningSchedule(
    $conn,
    $movie_id,
    $minimum_show_date
);
$next_advance_show = $screening_schedule ? null : theaterGetNextAdvanceScreeningDate($conn, $movie_id);
if ($screening_schedule) {
    $is_archived = false;
}
$screeningDates = [];
foreach (array_keys($screening_schedule) as $scheduledDate) {
    $screeningDates[] = DateTimeImmutable::createFromFormat('!Y-m-d', $scheduledDate, $theater_timezone);
}
if (!$screening_schedule) {
    include 'includes/header.php';
    ?>
    <main class="container" style="min-height:55vh;display:grid;place-items:center;padding-top:40px;padding-bottom:40px;">
        <section class="glass-card" style="width:min(100%,620px);padding:30px;text-align:center;">
            <i class="fa-regular fa-clock" style="font-size:38px;color:#fbbf24;margin-bottom:15px;"></i>
            <h1 style="font-size:24px;margin-bottom:10px;"><?= $is_upcoming && $advance_open_date !== '' && $today < $advance_open_date ? 'Coming Soon – Booking Opens Soon' : ($next_advance_show ? 'Booking opens when the show enters the 7-day window' : ($is_upcoming ? 'Advance booking is not available yet' : 'No confirmed showtimes yet')) ?></h1>
            <p style="color:var(--text-muted);line-height:1.6;margin-bottom:20px;">
                <?php if ($is_upcoming && $advance_open_date !== '' && $today < $advance_open_date): ?>
                    Release date: <?= htmlspecialchars(date('M j, Y', strtotime($release_date)), ENT_QUOTES, 'UTF-8') ?>. Pre-booking opens on <?= htmlspecialchars(date('M j, Y', strtotime($advance_open_date)), ENT_QUOTES, 'UTF-8') ?>, exactly 7 days before release.
                <?php elseif ($next_advance_show): ?>
                    A real show is scheduled for <?= htmlspecialchars((string)$next_advance_show['show_date'], ENT_QUOTES, 'UTF-8') ?>. Booking is limited to today through <?= htmlspecialchars($booking_window['end'], ENT_QUOTES, 'UTF-8') ?> in Nepal time<?= !empty($next_advance_show['booking_open_date']) && $next_advance_show['booking_open_date'] > $today ? '; configured sales open on ' . htmlspecialchars((string)$next_advance_show['booking_open_date'], ENT_QUOTES, 'UTF-8') : '' ?>.
                <?php else: ?>
                    There are no active, published show records for <?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?>. A cinema administrator must configure the real date, hall, seat layout and ticket price before booking opens.
                <?php endif; ?>
            </p>
            <a href="movie.php?id=<?= (int)$movie_id ?>" class="btn btn-outline">Movie details</a>
        </section>
    </main>
    <?php
    include 'includes/footer.php';
    exit();
}
$default_show_date = $screeningDates
    ? $screeningDates[0]->format('Y-m-d')
    : $minimum_show_date;
$show_date_input = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['show_date'] ?? '')
    : ($_GET['date'] ?? '');
$show_date_input = is_string($show_date_input) ? trim($show_date_input) : '';
$valid_requested_show_date = $show_date_input !== ''
    && theaterIsValidReleaseDate($show_date_input)
    && isset($screening_schedule[$show_date_input]);
$invalid_requested_show_date = $show_date_input !== '' && !$valid_requested_show_date;
$selected_show_date = $valid_requested_show_date ? $show_date_input : $default_show_date;
$all_showtimes = array_keys($screening_schedule[$selected_show_date] ?? []);
$showtime_prices = $screening_schedule[$selected_show_date] ?? [];
$available_times = $all_showtimes;
$valid_today_showtime_found = false;
$all_today_showtimes_passed = true;
if ($selected_show_date === $today && !$is_archived) {
    $available_times = [];
    foreach ($all_showtimes as $showtime) {
        $showtime_passed = theaterShowtimeHasPassed($showtime, $theater_now);
        if ($showtime_passed !== null) {
            $valid_today_showtime_found = true;
            if (!$showtime_passed) {
                $all_today_showtimes_passed = false;
                $available_times[] = $showtime;
            }
        } else {
            $all_today_showtimes_passed = false;
            $available_times[] = $showtime;
        }
    }
}
$screeningSeatCounts = theaterGetScreeningSeatCounts($conn, $movie_id, $selected_show_date);
$today_screenings_expired = $selected_show_date === $today
    && !$is_archived
    && $valid_today_showtime_found
    && $all_today_showtimes_passed;

if ($is_archived || $today_screenings_expired) {
    http_response_code($is_archived ? 410 : 409);
    include 'includes/header.php';
    ?>
    <main class="container" style="min-height:55vh; display:grid; place-items:center; padding-top:40px; padding-bottom:40px;">
        <section class="glass-card" style="width:min(100%,620px); padding:30px; text-align:center; border:1px solid rgba(239,68,68,.3);">
            <i class="fa-solid fa-calendar-xmark" style="font-size:38px; color:#ef4444; margin-bottom:15px;"></i>
            <h1 style="font-size:24px; margin-bottom:10px;">This screening is no longer available</h1>
            <p style="color:var(--text-muted); line-height:1.6; margin-bottom:20px;">
                <?= $today_screenings_expired ? 'All showtimes for today have passed. Please check back for the next screening.' : 'This movie is no longer available for booking.' ?>
            </p>
            <a href="index.php#movies" class="btn btn-accent">Browse available movies</a>
        </section>
    </main>
    <?php
    include 'includes/footer.php';
    exit();
}

$release_date_label = '';
if ($is_upcoming && !empty($movie['release_date'])) {
    $release_timestamp = strtotime($movie['release_date']);
    if ($release_timestamp !== false) {
        $release_date_label = date('M j, Y', $release_timestamp);
    }
}
$page_title = $is_upcoming ? 'Pre-Order Tickets' : 'Book Tickets & Select Seats';
$booking_poster = trim((string)($movie['poster_url'] ?? ''));
if ($booking_poster === '') {
    $booking_poster = trim((string)($movie['poster_image'] ?? ''));
}
if ($booking_poster === '') {
    $booking_poster = 'assets/images/movie-poster-placeholder.svg';
}

// Check user's previous total booked seats from database (lifetime history)
$prev_booked_seats_count = 0;
$history_stmt = $conn->prepare("SELECT seat_number FROM bookings
    WHERE user_id = ?
      AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled', 'expired')
      AND LOWER(TRIM(COALESCE(payment_status, ''))) IN ('success', 'verified')");
if ($history_stmt) {
    $history_stmt->bind_param("i", $user_id);
    $history_stmt->execute();
    $history_res = $history_stmt->get_result();
    while ($row = $history_res->fetch_assoc()) {
        $seats_arr = explode(',', $row['seat_number']);
        foreach ($seats_arr as $s) {
            if (trim($s) !== '') {
                $prev_booked_seats_count++;
            }
        }
    }
}

$submitted_showtime = is_string($_POST['show_time'] ?? null) ? trim($_POST['show_time']) : '';
$submitted_show_config = $showtime_prices[$submitted_showtime] ?? null;
$invalid_submitted_showtime = isset($_POST['confirm_booking'])
    && ($submitted_showtime === ''
        || !in_array($submitted_showtime, $available_times, true)
        || !$submitted_show_config
        || ($screeningSeatCounts[strtolower(theaterFormatShowtime($submitted_showtime))] ?? 0) >= theaterSeatLayoutCapacity($submitted_show_config['seat_layout']));
$invalid_submitted_show_date = isset($_POST['confirm_booking'])
    && ($show_date_input === '' || !$valid_requested_show_date);
$selected_showtime_input = $_POST['show_time'] ?? $_GET['show_time'] ?? '';
$selected_showtime = is_string($selected_showtime_input) ? $selected_showtime_input : '';
if ($selected_showtime === '') {
    $selected_showtime = $available_times[0] ?? '';
}

if (!in_array($selected_showtime, $available_times, true)) {
    $selected_showtime = $available_times[0] ?? '';
}
$selected_show_config = $showtime_prices[$selected_showtime] ?? null;
$selected_seat_layout = $selected_show_config['seat_layout'] ?? [];
$seat_capacity = $selected_show_config
    ? theaterSeatLayoutCapacity($selected_seat_layout)
    : 0;
$vip_seat_rows = array_values(array_map(
    static function ($row) {
        return $row['row'];
    },
    array_filter($selected_seat_layout, static function ($row) {
        return !empty($row['is_vip']);
    })
));

// Booked Seats for this movie & showtime (Hall occupancy check)
$seat_states = theaterGetSeatStatesForShow($conn, $movie_id, $selected_show_date, $selected_showtime);
$booked_seats = $seat_states['booked'];
$reserved_seats = $seat_states['reserved'];

$msg = "";
$err = $invalid_requested_show_date
    ? 'Choose a valid screening date that is available for this movie.'
    : ($invalid_submitted_show_date
        ? 'Choose a valid screening date before booking.'
        : ($invalid_submitted_showtime ? "That showtime has passed or sold out. Please select a remaining screening." : ""));
if (($_GET['legacy'] ?? '') === '1') {
    $err = 'This legacy booking endpoint is disabled. Choose a showtime and seats here to continue.';
}
$invalid_booking_csrf = isset($_POST['confirm_booking'])
    && !theaterVerifySessionCsrfToken('booking_csrf', $_POST['csrf_token'] ?? null);
if ($invalid_booking_csrf) {
    http_response_code(403);
    $err = 'Your booking session expired. Reload the page and try again.';
}
$confirmed_booking_id = null;
$selected_showtime_price = (float)($selected_show_config['price'] ?? 0);

// VIP Extra Charge per seat
$vip_extra_fee = 150.00;

// Handle Booking Form Submission
if (isset($_POST['confirm_booking']) && !$invalid_submitted_showtime && !$invalid_submitted_show_date && !$invalid_booking_csrf) {
    $selected_seats_raw = is_string($_POST['selected_seats'] ?? null) ? trim($_POST['selected_seats']) : '';
    $selected_showtime = $submitted_showtime;
    $payment_method_input = $_POST['payment_method'] ?? 'eSewa';
    $payment_method = is_string($payment_method_input) ? trim($payment_method_input) : '';
    
    $seat_array = theaterParseSeatSelection($selected_seats_raw, $selected_seat_layout);
    if ($seat_array === null) {
        $seat_array = [];
    }
    $total_seats_count = count($seat_array);

    // Calculate base seat prices
    $base_price = (float)($showtime_prices[$selected_showtime]['price'] ?? 0);
    if (!in_array($payment_method, ['eSewa', 'Khalti / Bank'], true)) {
        $err = 'Choose one of the available payment methods.';
    }
    $seat_prices = [];
    foreach ($seat_array as $st) {
        $price = $base_price;
        if (in_array(substr($st, 0, 1), $vip_seat_rows, true)) {
            $price += $vip_extra_fee;
        }
        $seat_prices[] = $price;
    }

    $is_100_milestone = ($prev_booked_seats_count >= 100);
    $is_discount_eligible = ($prev_booked_seats_count >= 5 && $prev_booked_seats_count < 10);
    
    $subtotal = array_sum($seat_prices);
    $total_amount = $subtotal;

    // Apply free-seat and discount offers separately; do not combine them.
    if ($is_100_milestone) {
        foreach ($seat_prices as $k => $val) {
            $seat_prices[$k] = 0; 
        }
        $total_amount = 0;
    } elseif ($prev_booked_seats_count >= 10 && !empty($seat_prices)) {
        rsort($seat_prices);
        $seat_prices[0] = 0; // At 10 or more seats, make one seat free and charge full price for the rest.
        $total_amount = array_sum($seat_prices);
    } elseif ($is_discount_eligible && !empty($seat_prices)) {
        $total_amount = $subtotal - ($subtotal * 0.30); // Apply a 30% discount only for 5–9 seats.
    }

    $payment_screenshot_path = null;
    $transaction_reference = $total_amount <= 0
        ? 'Free / Loyalty Reward'
        : null;
    if ($total_amount > 0) {
        $upload = $_FILES['payment_screenshot'] ?? null;
        if (!is_array($upload) || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = "Please upload your payment screenshot/receipt!";
        } elseif (!isset($upload['tmp_name'], $upload['size'])
            || (int)$upload['size'] < 1
            || (int)$upload['size'] > 5 * 1024 * 1024
            || !is_uploaded_file((string)$upload['tmp_name'])
            || !class_exists('finfo')) {
            $err = 'Choose a valid payment image up to 5 MB.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$upload['tmp_name']);
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $imageInfo = @getimagesize((string)$upload['tmp_name']);
            if (!is_string($mime) || !isset($extensions[$mime])
                || !$imageInfo || !isset($imageInfo[0], $imageInfo[1])
                || $imageInfo[0] < 1 || $imageInfo[1] < 1
                || $imageInfo[0] > 12000 || $imageInfo[1] > 12000
                || $imageInfo[0] * $imageInfo[1] > 40000000) {
                $err = 'Upload a valid JPG, PNG, or WEBP payment receipt.';
            } else {
                $upload_dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'payments';
                if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
                    $err = 'The payment receipt could not be saved. Please try again.';
                } else {
                    $filename = 'pay_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
                    $destination = $upload_dir . DIRECTORY_SEPARATOR . $filename;
                    if (!move_uploaded_file((string)$upload['tmp_name'], $destination)) {
                        $err = 'The payment receipt could not be saved. Please try again.';
                    } else {
                        $payment_screenshot_path = 'uploads/payments/' . $filename;
                    }
                }
            }
        }
    }

    if ($total_seats_count === 0) {
        $err = "Please select valid, distinct seats before proceeding!";
    } elseif ($base_price <= 0) {
        $err = "That showtime is no longer available. Choose another screening.";
    } elseif ($err === "") {
        $bookingTransactionStarted = false;
        try {
            $conn->begin_transaction();
            $bookingTransactionStarted = true;
            $showLock = $conn->prepare("SELECT ticket_price, screen_name, seat_layout
                FROM shows
                WHERE movie_id = ? AND show_date = ?
                  AND DATE_FORMAT(show_time, '%h:%i %p') = ?
                  AND LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'scheduled')
                FOR UPDATE");
            $showLock->bind_param('iss', $movie_id, $selected_show_date, $selected_showtime);
            $showLock->execute();
            $lockedShow = $showLock->get_result()->fetch_assoc();
            $showLock->close();
            if (!$lockedShow
                || (float)$lockedShow['ticket_price'] !== $base_price
                || (string)$lockedShow['screen_name'] !== (string)$selected_show_config['screen_name']
                || theaterFormatSeatLayout($lockedShow['seat_layout']) !== theaterFormatSeatLayout($selected_seat_layout)) {
                throw new DomainException('That showtime changed or is no longer available. Reload the page and choose an active show.');
            }
            $transactionNow = new DateTimeImmutable('now', $theater_timezone);
            $transactionToday = $transactionNow->format('Y-m-d');
            if ($selected_show_date < $transactionToday
                || ($selected_show_date === $transactionToday
                    && theaterShowtimeHasPassed($selected_showtime, $transactionNow) === true)) {
                throw new DomainException('That showtime has already started or passed. Choose a future screening.');
            }
            $availability = theaterLockScreeningSeats($conn, $movie_id, $selected_show_date, $selected_showtime, $seat_array);
            if (!$availability['exists']) {
                throw new DomainException('That showtime is no longer open for sale. Please select another screening.');
            }
            if ($availability['conflicts']) {
                throw new DomainException('One or more selected seats have just been booked. Please choose other seats.');
            }
            $joined_seats = implode(', ', $seat_array);
            $ticket_code = 'CW-' . strtoupper(bin2hex(random_bytes(8)));
            $pay_status = ($total_amount <= 0) ? 'Verified' : 'Pending';
            $booking_status = ($total_amount <= 0) ? 'Active' : 'Pending';

            $stmt = $conn->prepare("INSERT INTO bookings
                (user_id, movie_id, seat_number, show_time, show_date, total_amount, payment_method, status, payment_status, transaction_id, ticket_code, payment_screenshot)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iisssdssssss", $user_id, $movie_id, $joined_seats, $selected_showtime, $selected_show_date, $total_amount, $payment_method, $booking_status, $pay_status, $transaction_reference, $ticket_code, $payment_screenshot_path);
            $stmt->execute();
            $confirmed_booking_id = $conn->insert_id;
            theaterReserveBookingSeats($conn, $availability['show_id'], $confirmed_booking_id, $seat_array);
            $notification = 'Booking #' . $confirmed_booking_id . ' for ' . (string)$selected_show_date . ' at ' . theaterFormatShowtime($selected_showtime) . ' was received. Payment status: ' . $pay_status . '.';
            theaterCreateUserNotification($conn, $user_id, $notification, 'booking_confirmation');
            $conn->commit();
            $bookingTransactionStarted = false;

            if ($total_amount <= 0) {
                $msg = $is_upcoming
                    ? "🎉 <strong>Your pre-order is confirmed!</strong><br> Your pre-order is completely free."
                    : "🎉 <strong>Congratulations, and thank you!</strong><br> Your booking is completely free.";
                if ($is_100_milestone) {
                    $msg .= "<br><span style='color: #fbbf24; font-weight: bold;'><i class='fa-solid fa-gift'></i> Special reward: You have earned a 10-day free membership and an Rs. 500 food voucher for reaching 100 booked seats!</span>";
                }
            } else {
                $msg = $is_upcoming
                    ? "Pre-order received. Payment is pending verification; seats are held for 15 minutes. Reference: <strong>$ticket_code</strong>"
                    : "Booking received. Payment is pending verification; seats are held for 15 minutes. Reference: <strong>$ticket_code</strong>";
            }

            foreach ($seat_array as $st) {
                $booked_seats[] = $st;
            }
        } catch (DomainException $exception) {
            if ($bookingTransactionStarted) {
                $conn->rollback();
            }
            if ($payment_screenshot_path !== null) {
                @unlink(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $payment_screenshot_path));
                $payment_screenshot_path = null;
            }
            $err = $exception->getMessage();
        } catch (Throwable $exception) {
            if ($bookingTransactionStarted) {
                $conn->rollback();
            }
            if ($payment_screenshot_path !== null) {
                @unlink(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $payment_screenshot_path));
                $payment_screenshot_path = null;
            }
            error_log('Seat booking transaction failed: ' . $exception->getMessage());
            $err = 'Booking failed due to a database error. Please try again.';
        }
    }
}

if (($confirmed_booking_id ?? null) === null && !empty($payment_screenshot_path)) {
    @unlink(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $payment_screenshot_path));
    $payment_screenshot_path = null;
}

include 'includes/header.php';
?>

<style>
body {
    background-color: #05070c;
    background-image: 
        radial-gradient(circle at 15% 20%, rgba(99, 102, 241, 0.12) 0%, transparent 40%),
        radial-gradient(circle at 85% 80%, rgba(56, 189, 248, 0.1) 0%, transparent 40%),
        radial-gradient(circle at 50% 50%, rgba(16, 185, 129, 0.05) 0%, transparent 60%);
    background-attachment: fixed;
    position: relative;
    overflow-x: hidden;
}

body::before {
    content: '';
    position: fixed;
    top: 0; left: 0; width: 100%; height: 100%;
    background: linear-gradient(120deg, rgba(56, 189, 248, 0.03) 0%, rgba(99, 102, 241, 0.05) 50%, rgba(16, 185, 129, 0.03) 100%);
    pointer-events: none;
    z-index: -1;
    animation: ambientGlow 12s ease-in-out infinite alternate;
}

@keyframes ambientGlow {
    0% { transform: scale(1) translateY(0); filter: hue-rotate(0deg); }
    100% { transform: scale(1.05) translateY(-10px); filter: hue-rotate(15deg); }
}

.hall-container {
    background: rgba(13, 18, 30, 0.75);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: var(--radius-lg);
    padding: 30px 20px;
    text-align: center;
    position: relative;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4);
}

.cinema-screen-curve {
    width: 85%;
    max-width: 650px;
    height: 14px;
    margin: 0 auto 10px;
    background: linear-gradient(180deg, #38bdf8 0%, rgba(56, 189, 248, 0.02) 100%);
    border-radius: 50%;
    box-shadow: 0 12px 30px rgba(56, 189, 248, 0.6);
    animation: screenPulse 4s ease-in-out infinite alternate;
}

@keyframes screenPulse {
    0% { box-shadow: 0 8px 20px rgba(56, 189, 248, 0.4); }
    100% { box-shadow: 0 15px 35px rgba(56, 189, 248, 0.8); }
}

.screen-label {
    font-size: 11px;
    letter-spacing: 5px;
    color: var(--text-dim);
    text-transform: uppercase;
    margin-bottom: 30px;
}

.seating-matrix {
    display: flex;
    flex-direction: column;
    gap: 10px;
    align-items: center;
    min-width: 600px;
    margin: 0 auto;
}

.seat-row {
    display: flex;
    align-items: center;
    gap: 8px;
}

.row-letter {
    width: 24px;
    font-size: 12px;
    font-weight: 700;
    color: var(--text-dim);
}

.seat-item {
    width: 34px;
    height: 34px;
    background: rgba(20, 27, 45, 0.9);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 8px 8px 4px 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 700;
    color: #cbd5e1;
    cursor: pointer;
    transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
    user-select: none;
    position: relative;
}

.seat-item:hover:not(.seat-booked):not(.seat-reserved) {
    background: #38bdf8;
    color: #0b0f19;
    border-color: #38bdf8;
    transform: scale(1.12);
    box-shadow: 0 6px 16px rgba(56, 189, 248, 0.5);
}

.seat-item.seat-selected {
    background: #10b981 !important;
    border-color: #10b981 !important;
    color: #fff !important;
    transform: scale(1.1);
    box-shadow: 0 0 18px rgba(16, 185, 129, 0.6);
}

.seat-item.seat-booked {
    background: #27141f;
    border-color: rgba(244, 63, 94, 0.3);
    color: #64748b;
    cursor: not-allowed;
    opacity: 0.45;
}

.seat-item.seat-reserved {
    background: rgba(245, 158, 11, 0.16);
    border-color: rgba(245, 158, 11, 0.8);
    color: #fbbf24;
    cursor: not-allowed;
    opacity: 0.85;
}

.seat-item.seat-vip {
    border-color: rgba(245, 158, 11, 0.8);
    background: rgba(26, 23, 16, 0.9);
}

.seat-legend {
    display: flex;
    justify-content: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-top: 25px;
    padding-top: 15px;
    border-top: 1px solid rgba(255, 255, 255, 0.06);
    font-size: 13px;
    color: var(--text-muted);
}

.legend-pill {
    display: flex;
    align-items: center;
    gap: 8px;
}

.legend-box {
    width: 16px;
    height: 16px;
    border-radius: 4px;
}

.time-chip {
    padding: 8px 16px;
    border-radius: 8px;
    background: rgba(20, 27, 45, 0.8);
    border: 1px solid var(--border-color);
    color: var(--text-muted);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.25s;
    text-decoration: none;
    display: inline-block;
}
.time-chip.active, .time-chip:hover {
    background: rgba(99, 102, 241, 0.25);
    border-color: var(--primary);
    color: #fff;
    box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
}

.pay-tab-btn {
    flex: 1;
    padding: 8px 10px;
    background: rgba(20, 27, 45, 0.9);
    border: 1px solid var(--border-color);
    color: var(--text-muted);
    font-size: 12px;
    font-weight: 600;
    border-radius: 6px;
    cursor: pointer;
    transition: 0.2s;
}
.pay-tab-btn.active {
    background: var(--accent);
    color: #090d16;
    border-color: var(--accent);
    font-weight: 700;
}

.glass-card {
    background: rgba(13, 18, 30, 0.75);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: var(--radius-lg);
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.3);
}
</style>

<main id="booking" class="container" style="margin-top: 15px; margin-bottom: 60px;">

    <?php if($confirmed_booking_id): ?>
        <div class="glass-card" style="max-width: 600px; margin: 20px auto; padding: 35px; text-align: center; border-color: rgba(16, 185, 129, 0.4); box-shadow: 0 0 35px rgba(16, 185, 129, 0.25);">
            <div style="width: 70px; height: 70px; border-radius: 50%; background: rgba(16, 185, 129, 0.2); color: #34d399; display: flex; align-items: center; justify-content: center; font-size: 32px; margin: 0 auto 20px;">
                <i class="fa-solid fa-circle-check"></i>
            </div>
            <h2 style="color: #fff; margin-bottom: 8px;"><?= ($total_amount <= 0) ? ($is_upcoming ? 'Pre-Order Confirmed!' : 'Booking Confirmed!') : 'Payment Submitted' ?></h2>
            <div style="color: var(--text-muted); font-size: 15px; margin-bottom: 25px; line-height: 1.6;">
                <?= $msg ?>
            </div>

            <div style="background: rgba(9, 13, 22, 0.8); border-radius: var(--radius-md); padding: 20px; text-align: left; margin-bottom: 25px; border: 1px solid var(--border-color);">
                <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                    <span style="color: var(--text-dim);">Movie:</span>
                    <strong style="color: #fff;"><?= htmlspecialchars($movie['title']) ?></strong>
                </div>
                <?php if ($is_upcoming): ?>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                        <span style="color: var(--text-dim);">Release Date:</span>
                        <strong style="color: #fbbf24;"><?= htmlspecialchars($release_date_label ?: 'Coming Soon') ?></strong>
                    </div>
                <?php endif; ?>
                <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                    <span style="color: var(--text-dim);">Screening Date:</span>
                    <strong style="color: #fff;"><?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m-d', $selected_show_date, $theater_timezone)->format('M d, Y'), ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                    <span style="color: var(--text-dim);">Showtime:</span>
                    <strong style="color: var(--accent);"><?= htmlspecialchars(theaterFormatShowtime($selected_showtime), ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                    <span style="color: var(--text-dim);">Selected Seats:</span>
                    <strong style="color: #34d399;"><?= htmlspecialchars($joined_seats) ?></strong>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span style="color: var(--text-dim);">Total Amount:</span>
                    <strong style="color: #fff; font-size: 16px;">Rs. <?= number_format($total_amount, 2) ?></strong>
                </div>
            </div>

            <div style="display: flex; gap: 14px; justify-content: center;">
                <?php if ($total_amount <= 0): ?>
                    <a href="ticket.php?id=<?= $confirmed_booking_id ?>" <?= $booking_embed_mode ? 'target="_top"' : '' ?> class="btn btn-accent btn-lg">
                <i class="fa-solid fa-receipt"></i> View E-Ticket
                    </a>
                <?php else: ?>
                    <a href="ticket.php?id=<?= $confirmed_booking_id ?>" <?= $booking_embed_mode ? 'target="_top"' : '' ?> class="btn btn-accent btn-lg">
                <i class="fa-solid fa-clock"></i> View Payment Status
                    </a>
                <?php endif; ?>
                <a href="my_bookings.php" <?= $booking_embed_mode ? 'target="_top"' : '' ?> class="btn btn-outline btn-lg">
                    <i class="fa-solid fa-list-check"></i> My Bookings
                </a>
            </div>
        </div>
    <?php else: ?>

        <div style="margin-bottom: 20px;">
            <a href="index.php" <?= $booking_embed_mode ? 'target="_top"' : '' ?> style="color: var(--text-muted); font-size: 14px; display: inline-flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-arrow-left"></i> Back to Movies
            </a>
        </div>

        <?php if($err != ""): ?>
            <div class="alert alert-danger" style="margin-bottom: 20px;">
                <i class="fa-solid fa-triangle-exclamation"></i> <?= $err ?>
            </div>
        <?php endif; ?>

        <!-- Dynamic User Status & Loyalty Offer Banner -->
        <div style="background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.35); border-radius: var(--radius-md); padding: 12px 18px; margin-bottom: 20px; display: flex; align-items: center; gap: 12px; color: #fbbf24; font-size: 13px; backdrop-filter: blur(10px);">
            <i class="fa-solid fa-crown" style="font-size: 18px;"></i>
            <div>
                <strong>Account Status:</strong> You have booked <strong><?= $prev_booked_seats_count ?></strong> seats previously. 
                <?php if($prev_booked_seats_count >= 100): ?>
                    <span style="color: #34d399; font-weight: 700;">(🎉 100+ Milestone: Free Bookings + Membership Active!)</span>
                <?php elseif($prev_booked_seats_count >= 10): ?>
                    <span style="color: #34d399; font-weight: 700;">(10+ Seat Milestone: 1 Seat Free, remaining at full price!)</span>
                <?php elseif($prev_booked_seats_count >= 5): ?>
                    <span style="color: #34d399; font-weight: 700;">(Member Loyalty 30% Discount Active.)</span>
                <?php else: ?>
                    <span>(Book more seats to unlock special discounts and 100-seat milestone rewards!)</span>
                <?php endif; ?>
            </div>
        </div>

        <section class="booking-screening-picker glass-card" aria-labelledby="bookingScreeningTitle">
            <div>
                <h2 id="bookingScreeningTitle"><i class="fa-regular fa-calendar"></i> Select screening date</h2>
                <p>Choose a date to view the movie's configured daily showtimes.</p>
            </div>
            <div class="screening-date-options" role="group" aria-label="Upcoming screening dates">
                <?php foreach ($screeningDates as $screeningDate):
                    $screeningDateValue = $screeningDate->format('Y-m-d');
                ?>
                    <a class="screening-date-option <?= $screeningDateValue === $selected_show_date ? 'active' : '' ?>" href="book.php?movie_id=<?= (int)$movie_id ?>&amp;date=<?= rawurlencode($screeningDateValue) ?>&amp;show_time=<?= rawurlencode($selected_showtime) ?><?= $booking_embed_mode ? '&amp;embed=1' : '' ?>#booking" <?= $screeningDateValue === $selected_show_date ? 'aria-current="date"' : '' ?>>
                        <small><?= htmlspecialchars($screeningDate->format('D'), ENT_QUOTES, 'UTF-8') ?></small>
                        <strong><?= htmlspecialchars($screeningDate->format('M d'), ENT_QUOTES, 'UTF-8') ?></strong>
                    </a>
                <?php endforeach; ?>
            </div>
            <form class="booking-date-form" method="GET" action="book.php">
                <input type="hidden" name="movie_id" value="<?= (int)$movie_id ?>">
                <input type="hidden" name="show_time" value="<?= htmlspecialchars($selected_showtime, ENT_QUOTES, 'UTF-8') ?>">
                <?php if ($booking_embed_mode): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                <label for="bookingShowDate">Choose another date</label>
                <input id="bookingShowDate" type="date" name="date" min="<?= htmlspecialchars($minimum_show_date, ENT_QUOTES, 'UTF-8') ?>" max="<?= htmlspecialchars($booking_window['end'], ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars($selected_show_date, ENT_QUOTES, 'UTF-8') ?>" required>
                <button class="btn btn-outline btn-sm" type="submit">Show times</button>
            </form>
        </section>

        <div class="booking-layout">
            
            <!-- Left Column -->
            <div>
                <div class="glass-card booking-movie-card" style="padding: 22px; margin-bottom: 25px; display: flex; gap: 20px; align-items: center;">
                    <img src="<?= htmlspecialchars($booking_poster, ENT_QUOTES, 'UTF-8') ?>" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'" alt="<?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?>" style="width: 75px; height: 110px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                    <div class="booking-movie-copy">
                        <span class="badge-status" style="font-size: 11px; padding: 2px 8px; margin-bottom: 6px; display: inline-block;"><?= htmlspecialchars((string)($selected_show_config['screen_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        <h2 style="font-size: 22px; margin-bottom: 4px;"><?= htmlspecialchars($movie['title']) ?></h2>
                        <p style="color: var(--text-muted); font-size: 13px; margin-bottom: 6px;">
                            <?= htmlspecialchars($movie['genre']) ?> • <?= $movie['duration'] ?> Mins
                        </p>
                        <div class="rating-summary">
                            <?php if ($movie['display_rating'] !== null): ?>
                                <span class="movie-rating-stars"><?= theaterRatingStarsHtml(max(0, min(5, (float)$movie['display_rating']))) ?></span>
                                <strong><?= number_format(max(0, min(5, (float)$movie['display_rating'])), 1) ?>/5</strong>
                            <?php else: ?>
                                <strong>Not rated yet</strong>
                            <?php endif; ?>
                            <span><?= (int)$movie['rating_count'] ?> ratings</span>
                            <a class="movie-review-link" href="rate_movie.php?movie_id=<?= (int)$movie_id ?>">Rate</a>
                        </div>
                        <?php if ($movie_trailer_video_id !== ''): ?>
                            <button type="button" class="movie-trailer-button" data-movie-trailer-id="<?= htmlspecialchars($movie_trailer_video_id, ENT_QUOTES, 'UTF-8') ?>" data-movie-trailer-title="<?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Watch trailer for <?= htmlspecialchars($movie['title'], ENT_QUOTES, 'UTF-8') ?>" style="margin-top:8px;">
                                <i class="fa-solid fa-play" style="color:#e50914;"></i> Watch Trailer
                            </button>
                        <?php else: ?>
                            <span class="movie-trailer-coming" style="margin-top:8px;">Trailer Coming Soon</span>
                        <?php endif; ?>
                        <?php if ($is_upcoming): ?>
                            <p class="booking-preorder-note"><i class="fa-solid fa-calendar-check"></i> PRE-ORDER<?= $release_date_label ? ' · Releases ' . htmlspecialchars($release_date_label) : ' · Coming Soon' ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="glass-card" style="padding: 20px; margin-bottom: 25px;">
                    <h4 style="font-size: 15px; margin-bottom: 12px; color: #fff;">
                        <i class="fa-regular fa-clock" style="color: var(--accent); margin-right: 6px;"></i> 1. Select Showtime
                    </h4>
                    <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                        <?php foreach($available_times as $time):
                            $timeSeatCount = (int)($screeningSeatCounts[strtolower(theaterFormatShowtime($time))] ?? 0);
                            $timeCapacity = theaterSeatLayoutCapacity($showtime_prices[$time]['seat_layout']);
                            $timeSoldOut = $timeSeatCount >= $timeCapacity;
                        ?>
                            <?php if ($timeSoldOut): ?>
                                <span class="time-chip sold-out" aria-disabled="true" title="All seats for this screening are booked">
                                    <i class="fa-solid fa-ban" style="font-size: 11px; margin-right: 4px;"></i> <?= htmlspecialchars(theaterFormatShowtime($time), ENT_QUOTES, 'UTF-8') ?> · Sold out
                                </span>
                            <?php else: ?>
                                <a href="book.php?movie_id=<?= $movie_id ?>&amp;show_time=<?= rawurlencode($time) ?>&amp;date=<?= rawurlencode($selected_show_date) ?><?= $booking_embed_mode ? '&amp;embed=1' : '' ?>#booking" class="time-chip <?= ($selected_showtime == $time) ? 'active' : '' ?>">
                                    <i class="fa-regular fa-clock" style="font-size: 11px; margin-right: 4px;"></i> <?= htmlspecialchars(theaterFormatShowtime($time), ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if (!$available_times): ?>
                            <p class="movie-details-empty">No showtimes are currently listed for this date. Please check back later.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="hall-container" id="hallContainer" data-movie-id="<?= (int)$movie_id ?>" data-show-date="<?= htmlspecialchars($selected_show_date, ENT_QUOTES, 'UTF-8') ?>" data-show-time="<?= htmlspecialchars($selected_showtime, ENT_QUOTES, 'UTF-8') ?>">
                    <h4 style="font-size: 15px; margin-bottom: 18px; color: #fff; text-align: left;">
                        <i class="fa-solid fa-couch" style="color: var(--accent); margin-right: 6px;"></i> 2. Choose Your Seats (<?= $seat_capacity ?> total)
                    </h4>

                    <div class="cinema-screen-curve"></div>
                    <p class="screen-label">Screen Projection</p>

                    <div class="seating-matrix">
                        <?php
                        foreach ($selected_seat_layout as $rc):
                        ?>
                            <div class="seat-row">
                                <span class="row-letter"><?= $rc['row'] ?></span>
                                <div style="display: flex; gap: 5px;">
                                    <?php for($s = 1; $s <= $rc['seats']; $s++): 
                                        $seat_code = $rc['row'] . $s;
                                        $is_booked = in_array($seat_code, $booked_seats, true);
                                        $is_reserved = !$is_booked && in_array($seat_code, $reserved_seats, true);
                                        $is_unavailable = $is_booked || $is_reserved;
                                        $seat_class = 'seat-item';
                                        if ($is_booked) $seat_class .= ' seat-booked';
                                        if ($is_reserved) $seat_class .= ' seat-reserved';
                                        if ($rc['is_vip']) $seat_class .= ' seat-vip';
                                    ?>
                                        <div class="<?= $seat_class ?>" data-seat="<?= htmlspecialchars($seat_code, ENT_QUOTES, 'UTF-8') ?>" role="button" tabindex="<?= $is_unavailable ? '-1' : '0' ?>" aria-pressed="false" aria-disabled="<?= $is_unavailable ? 'true' : 'false' ?>" aria-label="<?= htmlspecialchars($seat_code . ($is_booked ? ', booked' : ($is_reserved ? ', temporarily reserved' : ', available')), ENT_QUOTES, 'UTF-8') ?>" <?= $is_unavailable ? 'title="' . ($is_booked ? 'Booked' : 'Temporarily reserved') . '"' : 'onclick="toggleSeat(this)"' ?>>
                                            <?= $seat_code ?>
                                        </div>
                                    <?php endfor; ?>
                                </div>
                                <span class="row-letter"><?= $rc['row'] ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="seat-legend">
                        <div class="legend-pill">
                            <div class="legend-box" style="background:rgba(20,27,45,0.9); border:1px solid rgba(255,255,255,0.15);"></div>
                            <span>Available · Standard (Rs. <?= number_format($selected_showtime_price, 0) ?>)</span>
                        </div>
                        <div class="legend-pill">
                            <div class="legend-box" style="background:#10b981;"></div>
                            <span>Selected</span>
                        </div>
                        <div class="legend-pill">
                            <div class="legend-box" style="background:#27141f; border:1px solid rgba(244,63,94,0.3);"></div>
                            <span>Booked</span>
                        </div>
                        <div class="legend-pill">
                            <div class="legend-box" style="background:rgba(245,158,11,.16); border:1px solid rgba(245,158,11,.8);"></div>
                            <span>Temporarily Reserved (15 min)</span>
                        </div>
                        <div class="legend-pill">
                            <div class="legend-box" style="background:rgba(26,23,16,0.9); border:1px solid rgba(245,158,11,0.8);"></div>
                            <span>VIP (Row <?= htmlspecialchars(implode(', ', $vip_seat_rows), ENT_QUOTES, 'UTF-8') ?>) (+Rs. <?= number_format($vip_extra_fee, 0) ?>)</span>
                        </div>
                    </div>
                    <p id="seatAvailabilityStatus" role="status" aria-live="polite" style="min-height:20px;margin-top:12px;color:var(--text-muted);font-size:12px;"></p>
                </div>
            </div>

            <!-- Right Column: Summary & Payment Section -->
            <div>
                <div class="glass-card" style="padding: 24px; position: sticky; top: 90px;">
                    <h3 style="font-size: 18px; margin-bottom: 16px; border-bottom: 1px solid var(--border-color); padding-bottom: 12px;">
                        <i class="fa-solid fa-receipt" style="color: var(--accent); margin-right: 6px;"></i> Booking Summary
                    </h3>

                    <div style="margin-bottom: 18px; font-size: 14px;">
                        <div style="display:flex; justify-content:space-between; margin-bottom:8px;">
                            <span style="color:var(--text-muted);">Std Price:</span>
                            <span style="color:#fff;">Rs. <?= number_format($selected_showtime_price, 2) ?></span>
                        </div>
                        <div style="display:flex; justify-content:space-between; margin-bottom:8px;">
                            <span style="color:var(--text-muted);">VIP (Row <?= htmlspecialchars(implode(', ', $vip_seat_rows), ENT_QUOTES, 'UTF-8') ?>) Extra:</span>
                            <span style="color:#fbbf24;">+ Rs. <?= number_format($vip_extra_fee, 2) ?></span>
                        </div>
                        <div style="display:flex; justify-content:space-between; margin-bottom:8px;">
                            <span style="color:var(--text-muted);">Selected Seats:</span>
                            <span id="summarySeatsDisplay" style="color:var(--accent); font-weight:700;">None Selected</span>
                        </div>
                        <div style="display:flex; justify-content:space-between; margin-bottom:8px;">
                            <span style="color:var(--text-muted);">Screening Date:</span>
                            <span style="color:#fff;"><?= htmlspecialchars(DateTimeImmutable::createFromFormat('!Y-m-d', $selected_show_date, $theater_timezone)->format('M d, Y'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div style="display:flex; justify-content:space-between; margin-bottom:8px;">
                            <span style="color:var(--text-muted);">Showtime:</span>
                            <span style="color:#fff;"><?= htmlspecialchars(theaterFormatShowtime($selected_showtime), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div id="discountNoticeContainer" style="display:none; background: rgba(16, 185, 129, 0.12); border: 1px dashed rgba(16, 185, 129, 0.4); padding: 8px; border-radius: 6px; margin-top: 8px; font-size: 12px; color: #34d399; text-align: center;">
                            <i class="fa-solid fa-tags"></i> <span id="discountText"></span>
                        </div>
                        <div style="display:flex; justify-content:space-between; padding-top:10px; border-top:1px dashed rgba(255,255,255,0.1); margin-top:10px; font-size:16px;">
                            <span style="font-weight:700;">Total Payable:</span>
                            <span id="summaryTotalDisplay" style="font-weight:800; font-family:'Outfit'; color:#34d399; font-size:20px;">Rs. 0.00</span>
                        </div>
                    </div>

                    <form method="POST" id="bookingForm" enctype="multipart/form-data" onsubmit="return validateBooking(event);">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($booking_csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="confirm_booking" value="1">
                        <input type="hidden" name="selected_seats" id="selected_seats_input">
                        <input type="hidden" name="show_time" value="<?= htmlspecialchars($selected_showtime) ?>">
                        <input type="hidden" name="show_date" value="<?= htmlspecialchars($selected_show_date, ENT_QUOTES, 'UTF-8') ?>">
                        <?php if ($booking_embed_mode): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
                        <input type="hidden" name="payment_method" id="payment_method_input" value="eSewa">

                        <!-- Payment Box -->
                        <div id="paymentBoxContainer" class="booking-payment-box" style="border-radius: var(--radius-md); padding: 16px; border: 1px solid var(--border-color); margin-bottom: 18px; text-align: center;">
                            <p style="font-size: 13px; font-weight: 700; color: #38bdf8; margin-bottom: 10px;">
                                <i class="fa-solid fa-qrcode"></i> <?= $is_upcoming ? 'Pre-Order Payment & Scan QR' : 'Choose Payment & Scan QR' ?>
                            </p>
                            
                            <div style="display: flex; gap: 8px; margin-bottom: 12px;">
                                <button type="button" class="pay-tab-btn active" id="btnEsewaTab" onclick="switchPaymentGateway('eSewa')">
                                    <i class="fa-solid fa-wallet"></i> eSewa
                                </button>
                                <button type="button" class="pay-tab-btn" id="btnBankTab" onclick="switchPaymentGateway('Khalti / Bank')">
                                    <i class="fa-solid fa-building-columns"></i> Khalti / Bank
                                </button>
                            </div>

                            <img id="qrCodeImg" src="uploads/payments/esewa_qr.png" alt="Payment QR" style="width: 120px; height: 120px; border-radius: 8px; background: #fff; padding: 4px; border: 2px solid var(--accent); margin: 0 auto 10px; display: block; object-fit: contain;">

                            <span id="qrInstruction" style="font-size: 11px; color: var(--text-dim); display: block; margin-bottom: 12px;">
                                Scan via eSewa App & Upload Screenshot
                            </span>

                            <div class="form-group" style="margin-bottom: 0; text-align: left;">
                                <label class="form-label" style="font-size: 12px;">Upload Payment Screenshot <span style="color: #fb7185;">*</span></label>
                                <input type="file" name="payment_screenshot" id="payment_screenshot_input" class="form-control" accept="image/*" style="font-size: 12px; padding: 8px; background: rgba(20, 27, 45, 0.9);">
                            </div>
                        </div>

                        <button type="submit" id="btnSubmitBooking" class="btn btn-accent" style="width: 100%; padding: 14px; font-size: 15px;" disabled>
                            <i class="fa-solid fa-lock"></i> Select Seats to Proceed
                        </button>
                    </form>
                </div>
            </div>

        </div>

    <?php endif; ?>

</main>

<div id="bookingTrailerModal" class="booking-trailer-modal" role="dialog" aria-modal="true" aria-labelledby="bookingTrailerTitle" aria-hidden="true">
    <div class="booking-trailer-dialog">
        <div class="booking-trailer-heading">
            <h2 id="bookingTrailerTitle"></h2>
            <button type="button" id="closeBookingTrailer" aria-label="Close trailer"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="booking-trailer-frame">
            <iframe id="bookingTrailerFrame" src="" title="Movie trailer" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('[data-movie-trailer-id]').forEach((button) => {
    button.addEventListener('click', () => {
        const videoId = button.dataset.movieTrailerId;
        if (!/^[A-Za-z0-9_-]{11}$/.test(videoId || '')) return;
        const modal = document.getElementById('bookingTrailerModal');
        document.getElementById('bookingTrailerTitle').textContent = button.dataset.movieTrailerTitle + ' Trailer';
        document.getElementById('bookingTrailerFrame').src = 'https://www.youtube.com/embed/' + videoId + '?autoplay=1&rel=0';
        modal.style.display = 'flex';
        modal.setAttribute('aria-hidden', 'false');
    });
});
function closeBookingTrailer() {
    const modal = document.getElementById('bookingTrailerModal');
    document.getElementById('bookingTrailerFrame').src = '';
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
}
document.getElementById('closeBookingTrailer').addEventListener('click', closeBookingTrailer);
document.getElementById('bookingTrailerModal').addEventListener('click', (event) => {
    if (event.target.id === 'bookingTrailerModal') closeBookingTrailer();
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeBookingTrailer();
});

const basePrice = <?= json_encode($selected_showtime_price, JSON_PRESERVE_ZERO_FRACTION) ?>;
const vipExtraFee = <?= floatval($vip_extra_fee) ?>;
const vipSeatRows = <?= json_encode($vip_seat_rows, JSON_UNESCAPED_SLASHES) ?>;
const prevBookedCount = <?= intval($prev_booked_seats_count) ?>;
const isPreOrder = <?= $is_upcoming ? 'true' : 'false' ?>;
let selectedSeats = [];

document.querySelectorAll('.seat-item').forEach((seat) => {
    seat.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            toggleSeat(seat);
        }
    });
});

async function refreshSeatAvailability() {
    const hall = document.getElementById('hallContainer');
    if (!hall || document.visibilityState !== 'visible') return;
    const status = document.getElementById('seatAvailabilityStatus');
    status.textContent = 'Refreshing live seat availability…';
    const params = new URLSearchParams({
        movie_id: hall.dataset.movieId,
        date: hall.dataset.showDate,
        show_time: hall.dataset.showTime
    });
    try {
        const response = await fetch('seat_availability.php?' + params.toString(), {
            headers: { 'Accept': 'application/json' },
            cache: 'no-store',
            credentials: 'same-origin'
        });
        const data = await response.json();
        if (!response.ok || !Array.isArray(data.booked) || !Array.isArray(data.reserved)) {
            throw new Error(data.error || 'Seat availability could not be refreshed.');
        }
        const booked = new Set(data.booked);
        const reserved = new Set(data.reserved);
        let selectionChanged = false;
        document.querySelectorAll('.seat-item').forEach((seat) => {
            const code = seat.dataset.seat;
            const isBooked = booked.has(code);
            const isReserved = !isBooked && reserved.has(code);
            const isUnavailable = isBooked || isReserved;
            seat.classList.toggle('seat-booked', isBooked);
            seat.classList.toggle('seat-reserved', isReserved);
            seat.setAttribute('aria-label', code + (isBooked ? ', booked' : (isReserved ? ', temporarily reserved' : ', available')));
            if (isUnavailable) {
                seat.classList.remove('seat-selected');
                seat.setAttribute('aria-pressed', 'false');
                seat.setAttribute('aria-disabled', 'true');
                seat.setAttribute('tabindex', '-1');
                seat.removeAttribute('onclick');
                seat.title = isBooked ? 'Booked' : 'Temporarily reserved';
                if (selectedSeats.includes(code)) {
                    selectedSeats = selectedSeats.filter((selected) => selected !== code);
                    selectionChanged = true;
                }
            } else {
                seat.setAttribute('aria-disabled', 'false');
                seat.setAttribute('tabindex', '0');
                seat.removeAttribute('title');
                if (!seat.hasAttribute('onclick')) seat.setAttribute('onclick', 'toggleSeat(this)');
            }
        });
        if (selectionChanged) updateSummary();
        status.textContent = 'Seat availability is up to date.';
        return true;
    } catch (error) {
        status.textContent = 'Seat availability could not be refreshed. Please retry before booking.';
        return false;
    }
}
refreshSeatAvailability();
window.setInterval(refreshSeatAvailability, 15000);
document.addEventListener('visibilitychange', refreshSeatAvailability);

function switchPaymentGateway(gateway) {
    const qrImg = document.getElementById('qrCodeImg');
    const instruction = document.getElementById('qrInstruction');
    const methodInput = document.getElementById('payment_method_input');
    const btnEsewa = document.getElementById('btnEsewaTab');
    const btnBank = document.getElementById('btnBankTab');

    methodInput.value = gateway;

    if (gateway === 'eSewa') {
        qrImg.src = 'uploads/payments/esewa_qr.png';
        instruction.innerText = 'Scan via eSewa App & Upload Screenshot';
        btnEsewa.classList.add('active');
        btnBank.classList.remove('active');
    } else {
        qrImg.src = 'uploads/payments/bank_qr.png';
        instruction.innerText = 'Scan via Khalti/Bank App & Upload Screenshot';
        btnBank.classList.add('active');
        btnEsewa.classList.remove('active');
    }
}

function toggleSeat(elem) {
    if (elem.classList.contains('seat-booked') || elem.classList.contains('seat-reserved')) return;
    const seatCode = elem.getAttribute('data-seat');
    
    if (selectedSeats.includes(seatCode)) {
        selectedSeats = selectedSeats.filter(s => s !== seatCode);
        elem.classList.remove('seat-selected');
        elem.setAttribute('aria-pressed', 'false');
    } else {
        selectedSeats.push(seatCode);
        elem.classList.add('seat-selected');
        elem.setAttribute('aria-pressed', 'true');
    }

    updateSummary();
}

function updateSummary() {
    const seatsInput = document.getElementById('selected_seats_input');
    const seatsDisplay = document.getElementById('summarySeatsDisplay');
    const totalDisplay = document.getElementById('summaryTotalDisplay');
    const btnSubmit = document.getElementById('btnSubmitBooking');
    const discountNoticeContainer = document.getElementById('discountNoticeContainer');
    const discountText = document.getElementById('discountText');
    const paymentBoxContainer = document.getElementById('paymentBoxContainer');
    const screenshotInput = document.getElementById('payment_screenshot_input');

    if (selectedSeats.length === 0) {
        seatsInput.value = '';
        seatsDisplay.innerText = 'None Selected';
        totalDisplay.innerText = 'Rs. 0.00';
        discountNoticeContainer.style.display = 'none';
        paymentBoxContainer.style.display = 'block';
        screenshotInput.required = true;
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = isPreOrder
            ? '<i class="fa-solid fa-lock"></i> Select Seats to Pre-Order'
            : '<i class="fa-solid fa-lock"></i> Select Seats to Proceed';
        btnSubmit.classList.remove('btn-accent');
        btnSubmit.classList.add('btn-outline');
    } else {
        const sorted = [...selectedSeats].sort();
        const joined = sorted.join(', ');
        const totalCount = selectedSeats.length;
        
        let seatPrices = [];
        selectedSeats.forEach(seat => {
            let price = basePrice;
            if (vipSeatRows.includes(seat.charAt(0))) {
                price += vipExtraFee;
            }
            seatPrices.push(price);
        });

        let subtotal = seatPrices.reduce((a, b) => a + b, 0);
        let finalTotal = subtotal;
        let noticeMsg = "";

        // Apply free-seat and discount offers separately; do not combine them.
        if (prevBookedCount >= 100) {
            seatPrices.fill(0);
            finalTotal = 0;
            noticeMsg = "🎉 100+ Milestone: FREE Booking + Membership & Voucher Active!";
            discountNoticeContainer.style.display = 'block';
            discountText.innerText = noticeMsg;
        } else if (prevBookedCount >= 10 && seatPrices.length > 0) {
            seatPrices.sort((a, b) => b - a);
            seatPrices[0] = 0; // Make one seat free and charge full price for the rest.
            finalTotal = seatPrices.reduce((a, b) => a + b, 0);
            
            noticeMsg = "VIP Loyalty: 1 Seat FREE! Remaining seats at full price.";
            discountNoticeContainer.style.display = 'block';
            discountText.innerText = noticeMsg;
        } else if (prevBookedCount >= 5 && prevBookedCount < 10) {
            finalTotal = subtotal - (subtotal * 0.30); // Apply only the 30% discount; do not grant a free seat.
            noticeMsg = "Member Loyalty: 30% Discount applied!";
            discountNoticeContainer.style.display = 'block';
            discountText.innerText = noticeMsg;
        } else {
            discountNoticeContainer.style.display = 'none';
        }

        const totalStr = finalTotal.toFixed(2);

        seatsInput.value = joined;
        seatsDisplay.innerText = `${joined} (${totalCount})`;
        totalDisplay.innerText = `Rs. ${totalStr}`;
        btnSubmit.disabled = false;

        if (finalTotal <= 0) {
            paymentBoxContainer.style.display = 'none';
            screenshotInput.required = false;
            btnSubmit.innerHTML = isPreOrder
                ? `<i class="fa-solid fa-circle-check"></i> Continue to Pre-Order · Free`
                : `<i class="fa-solid fa-circle-check"></i> Continue to Booking · Free`;
        } else {
            paymentBoxContainer.style.display = 'block';
            screenshotInput.required = true;
            btnSubmit.innerHTML = isPreOrder
                ? `<i class="fa-solid fa-circle-check"></i> Continue to Pre-Order · Rs. ${totalStr}`
                : `<i class="fa-solid fa-circle-check"></i> Continue to Booking · Rs. ${totalStr}`;
        }

        btnSubmit.classList.remove('btn-outline');
        btnSubmit.classList.add('btn-accent');
    }
}

function validateBooking(event) {
    event.preventDefault();
    if (selectedSeats.length === 0) {
        alert("Please select at least one seat from the hall map!");
        return false;
    }
    const button = document.getElementById('btnSubmitBooking');
    const form = document.getElementById('bookingForm');
    button.disabled = true;
    refreshSeatAvailability().then((isAvailable) => {
        if (!isAvailable) {
            button.disabled = selectedSeats.length === 0;
            return;
        }
        if (selectedSeats.length === 0) {
            alert('Your selected seat is no longer available. Please choose another seat.');
            return;
        }
        form.submit();
    });
    return false;
}
</script>

<?php include 'includes/footer.php'; ?>