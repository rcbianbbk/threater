<?php
$page_title = 'Manage Showtimes';
date_default_timezone_set('Asia/Kathmandu');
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
$message = '';
$message_type = '';

function theaterAdminShowHasBookings($conn, $movieId, $showDate, $showTime) {
    foreach (['bookings', 'booking_archive'] as $table) {
        $stmt = $conn->prepare("SELECT show_time FROM {$table}
            WHERE movie_id = ? AND COALESCE(show_date, DATE(booking_date)) = ?");
        $stmt->bind_param('is', $movieId, $showDate);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($booking = $result->fetch_assoc()) {
            if (strcasecmp(theaterFormatShowtime($booking['show_time'] ?? ''), theaterFormatShowtime($showTime)) === 0) {
                $stmt->close();
                return true;
            }
        }
        $stmt->close();
    }
    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_token = $_POST['csrf_token'] ?? '';
    if (!is_string($submitted_token) || !hash_equals($csrf_token, $submitted_token)) {
        http_response_code(403);
        exit('Your session expired or this request could not be verified.');
    }

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $movieId = filter_var($_POST['movie_id'] ?? null, FILTER_VALIDATE_INT);
    $showDate = is_string($_POST['show_date'] ?? null) ? trim($_POST['show_date']) : '';
    $showTimeInput = is_string($_POST['show_time'] ?? null) ? trim($_POST['show_time']) : '';
    $priceInput = is_string($_POST['ticket_price'] ?? null) ? trim($_POST['ticket_price']) : '';
    $screenName = is_string($_POST['screen_name'] ?? null) ? trim($_POST['screen_name']) : '';
    $seatLayoutInput = is_string($_POST['seat_layout'] ?? null) ? trim($_POST['seat_layout']) : '';
    $status = is_string($_POST['status'] ?? null) ? trim($_POST['status']) : '';
    $advanceBookingEnabled = isset($_POST['advance_booking_enabled']) ? 1 : 0;
    $bookingOpenDate = is_string($_POST['booking_open_date'] ?? null) && trim($_POST['booking_open_date']) !== ''
        ? trim($_POST['booking_open_date'])
        : null;
    $bookingCloseDate = is_string($_POST['booking_close_date'] ?? null) && trim($_POST['booking_close_date']) !== ''
        ? trim($_POST['booking_close_date'])
        : null;
    $showId = filter_var($_POST['show_id'] ?? null, FILTER_VALIDATE_INT);
    $allowedStatuses = ['Active', 'Completed', 'Cancelled'];
    $time = DateTimeImmutable::createFromFormat('!H:i', $showTimeInput, new DateTimeZone('Asia/Kathmandu'));
    $timeErrors = DateTimeImmutable::getLastErrors();
    $validTime = $time !== false
        && ($timeErrors === false || ($timeErrors['warning_count'] === 0 && $timeErrors['error_count'] === 0));
    $price = is_numeric($priceInput) ? (float)$priceInput : 0;
    $seatLayout = null;
    try {
        $seatLayout = theaterParseSeatLayout($seatLayoutInput);
    } catch (InvalidArgumentException $exception) {
        $message = $exception->getMessage();
        $message_type = 'error';
    }
    $validInput = $movieId !== false
        && $movieId > 0
        && theaterIsValidReleaseDate($showDate)
        && $validTime
        && is_finite($price)
        && $price > 0
        && $price <= 100000
        && $screenName !== ''
        && strlen($screenName) <= 100
        && strlen($seatLayoutInput) <= 1000
        && $seatLayout !== null
        && in_array($status, $allowedStatuses, true)
        && ($bookingOpenDate === null || theaterIsValidReleaseDate($bookingOpenDate))
        && ($bookingCloseDate === null || theaterIsValidReleaseDate($bookingCloseDate))
        && ($bookingOpenDate === null || $bookingOpenDate <= $showDate)
        && ($bookingCloseDate === null || $bookingCloseDate <= $showDate)
        && ($bookingOpenDate === null || $bookingCloseDate === null || $bookingOpenDate <= $bookingCloseDate);

    if (!$validInput || !in_array($action, ['add', 'update'], true)
        || ($action === 'update' && ($showId === false || $showId < 1))) {
        if ($message === '') {
            $message = 'Enter valid show details and booking dates. Booking dates must be valid, ordered, and no later than the screening.';
        }
        $message_type = 'error';
    } else {
        $showTime = $time->format('H:i:s');
        $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
        $timePassed = $showDate < $today
            || ($showDate === $today && theaterShowtimeHasPassed(theaterFormatShowtime(substr($showTime, 0, 5))) === true);
        if (($status === 'Active' && $timePassed) || ($status === 'Completed' && !$timePassed)) {
            $message = 'Active shows must be in the future; completed shows must have passed.';
            $message_type = 'error';
        } else {
            $transaction_started = false;
            try {
                $movieStmt = $conn->prepare('SELECT id FROM movies WHERE id = ? LIMIT 1');
                $movieStmt->bind_param('i', $movieId);
                $movieStmt->execute();
                $movieExists = $movieStmt->get_result()->num_rows === 1;
                $movieStmt->close();
                if (!$movieExists) {
                    throw new InvalidArgumentException('Choose an existing movie.');
                }

                if ($action === 'add') {
                    $storedSeatLayout = theaterFormatSeatLayout($seatLayout);
                    $stmt = $conn->prepare('INSERT INTO shows (movie_id, screen_name, show_date, show_time, ticket_price, status, seat_layout, advance_booking_enabled, booking_open_date, booking_close_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $stmt->bind_param('isssdsiiss', $movieId, $screenName, $showDate, $showTime, $price, $status, $storedSeatLayout, $advanceBookingEnabled, $bookingOpenDate, $bookingCloseDate);
                    $stmt->execute();
                    $stmt->close();
                    $message = 'Showtime added.';
                    $message_type = 'success';
                } else {
                    $conn->begin_transaction();
                    $transaction_started = true;
                    $existingStmt = $conn->prepare('SELECT movie_id, screen_name, show_date, show_time, ticket_price, seat_layout FROM shows WHERE show_id = ? FOR UPDATE');
                    $existingStmt->bind_param('i', $showId);
                    $existingStmt->execute();
                    $existing = $existingStmt->get_result()->fetch_assoc();
                    $existingStmt->close();
                    if (!$existing) {
                        throw new InvalidArgumentException('That showtime no longer exists.');
                    }

                    $hasBookings = theaterAdminShowHasBookings(
                        $conn,
                        (int)$existing['movie_id'],
                        (string)$existing['show_date'],
                        (string)$existing['show_time']
                    );
                    $storedSeatLayout = theaterFormatSeatLayout($seatLayout);
                    $existingSeatLayout = theaterFormatSeatLayout($existing['seat_layout'] ?? null);
                    $scheduleChanged = (int)$existing['movie_id'] !== $movieId
                        || (string)$existing['screen_name'] !== $screenName
                        || (string)$existing['show_date'] !== $showDate
                        || (string)$existing['show_time'] !== $showTime
                        || (float)$existing['ticket_price'] !== $price
                        || $existingSeatLayout !== $storedSeatLayout;
                    if ($hasBookings && $scheduleChanged) {
                        throw new DomainException('A show with booking history cannot have its hall, seat layout, date, time, or price changed.');
                    }
                    if ($hasBookings && $status === 'Cancelled') {
                        throw new DomainException('Cancel the associated bookings before cancelling this show.');
                    }

                    $updateStmt = $conn->prepare('UPDATE shows SET movie_id = ?, screen_name = ?, show_date = ?, show_time = ?, ticket_price = ?, status = ?, seat_layout = ?, advance_booking_enabled = ?, booking_open_date = ?, booking_close_date = ? WHERE show_id = ?');
                    $updateStmt->bind_param('isssdsiissi', $movieId, $screenName, $showDate, $showTime, $price, $status, $storedSeatLayout, $advanceBookingEnabled, $bookingOpenDate, $bookingCloseDate, $showId);
                    $updateStmt->execute();
                    $updateStmt->close();
                    $conn->commit();
                    $transaction_started = false;
                    $message = 'Showtime updated.';
                    $message_type = 'success';
                }
            } catch (DomainException | InvalidArgumentException $exception) {
                if ($transaction_started) {
                    $conn->rollback();
                }
                $message = $exception->getMessage();
                $message_type = 'error';
            } catch (Throwable $exception) {
                if ($transaction_started) {
                    $conn->rollback();
                }
                error_log('Admin show management failed: ' . $exception->getMessage());
                $message = 'Unable to save that showtime. Check for a duplicate movie/date/time.';
                $message_type = 'error';
            }
        }
    }
}

$moviesResult = $conn->query('SELECT id, title, release_date FROM movies ORDER BY title, release_date, id');
$movies = $moviesResult->fetch_all(MYSQLI_ASSOC);
$showsResult = $conn->query("SELECT s.show_id, s.movie_id, s.screen_name, s.seat_layout, s.show_date, TIME_FORMAT(s.show_time, '%H:%i') AS input_time,
        TIME_FORMAT(s.show_time, '%h:%i %p') AS display_time, s.ticket_price, s.status,
        s.advance_booking_enabled, s.booking_open_date, s.booking_close_date, m.title
    FROM shows s JOIN movies m ON m.id = s.movie_id
    ORDER BY s.show_date DESC, s.show_time DESC
    LIMIT 500");
$shows = $showsResult->fetch_all(MYSQLI_ASSOC);
include __DIR__ . '/../../includes/header.php';
?>
<main class="container" style="max-width:1200px;padding-top:36px;padding-bottom:60px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px;">
        <div><p class="home-eyebrow"><span></span> ADMIN SCHEDULES</p><h1 style="margin:0;">Manage showtimes</h1><p style="color:var(--text-muted);">Published show records determine bookable dates, times and ticket prices.</p></div>
        <a href="dashboard.php?tab=moviesTab" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Movies</a>
    </div>
    <?php if ($message !== ''): ?>
        <div role="status" style="margin-bottom:18px;padding:13px 15px;border-radius:10px;background:<?= $message_type === 'success' ? 'rgba(16,185,129,.12)' : 'rgba(239,68,68,.12)' ?>;color:<?= $message_type === 'success' ? '#6ee7b7' : '#fca5a5' ?>;">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>
    <section class="glass-card" style="padding:22px;margin-bottom:22px;">
        <h2 style="margin-top:0;">Add a show</h2>
        <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;align-items:end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="add">
            <label>Movie<select name="movie_id" required class="form-control">
                <option value="">Select movie</option>
                <?php foreach ($movies as $movie): ?><option value="<?= (int)$movie['id'] ?>"><?= htmlspecialchars($movie['title'] . ' (#' . (int)$movie['id'] . ($movie['release_date'] ? ' · ' . $movie['release_date'] : '') . ')', ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
            </select></label>
            <label>Date<input type="date" name="show_date" min="<?= htmlspecialchars((new DateTimeImmutable('today', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required class="form-control"></label>
            <label>Time<input type="time" name="show_time" required class="form-control"></label>
            <label>Hall / screen<input type="text" name="screen_name" maxlength="100" placeholder="Enter the actual hall" required class="form-control"></label>
            <label style="grid-column:1/-1;">Seat layout<input type="text" name="seat_layout" maxlength="1000" placeholder="Example: A:12:standard,D:10:vip" required class="form-control"><small>Enter the actual rows, seat counts and standard/vip types. Maximum 96 seats.</small></label>
            <label>Ticket price (NPR)<input type="number" name="ticket_price" min="1" max="100000" step="0.01" required class="form-control"></label>
            <label>Ticket sales<select name="status" class="form-control"><option>Active</option><option>Cancelled</option></select><small>Active allows sales; completed is assigned after the show.</small></label>
            <label>Advance booking<input type="checkbox" name="advance_booking_enabled" value="1" checked><small>Allows booking future dates within the rolling 7-day window.</small></label>
            <label>Sales open date<input type="date" name="booking_open_date" class="form-control"><small>Optional; blank means no configured opening-date restriction.</small></label>
            <label>Sales close date<input type="date" name="booking_close_date" class="form-control"><small>Optional; blank means sales close with the show.</small></label>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add show</button>
        </form>
    </section>
    <section class="glass-card" style="padding:22px;">
        <h2 style="margin-top:0;">Scheduled shows</h2>
        <div class="table-responsive">
            <table class="custom-table">
                <thead><tr><th>Movie</th><th>Date</th><th>Time</th><th>Hall / screen</th><th>Seat layout</th><th>Ticket price</th><th>Ticket sales</th><th>Advance</th><th>Sales open</th><th>Sales close</th><th>Save</th></tr></thead>
                <tbody>
                <?php foreach ($shows as $show): ?>
                    <?php $showFormId = 'showForm' . (int)$show['show_id']; ?>
                    <tr>
                        <td>
                            <form id="<?= $showFormId ?>" method="post">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="update">
                            <input type="hidden" name="show_id" value="<?= (int)$show['show_id'] ?>">
                            </form>
                            <select form="<?= $showFormId ?>" name="movie_id" required class="form-control"><?php foreach ($movies as $movie): ?><option value="<?= (int)$movie['id'] ?>" <?= (int)$show['movie_id'] === (int)$movie['id'] ? 'selected' : '' ?>><?= htmlspecialchars($movie['title'] . ' (#' . (int)$movie['id'] . ($movie['release_date'] ? ' · ' . $movie['release_date'] : '') . ')', ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select>
                        </td>
                        <td><input form="<?= $showFormId ?>" type="date" name="show_date" value="<?= htmlspecialchars($show['show_date'], ENT_QUOTES, 'UTF-8') ?>" required class="form-control"></td>
                        <td><input form="<?= $showFormId ?>" type="time" name="show_time" value="<?= htmlspecialchars($show['input_time'], ENT_QUOTES, 'UTF-8') ?>" required class="form-control"><small><?= htmlspecialchars($show['display_time'], ENT_QUOTES, 'UTF-8') ?></small></td>
                        <td><input form="<?= $showFormId ?>" type="text" name="screen_name" maxlength="100" value="<?= htmlspecialchars($show['screen_name'] ?? 'Screen 1', ENT_QUOTES, 'UTF-8') ?>" required class="form-control"></td>
                        <td><input form="<?= $showFormId ?>" type="text" name="seat_layout" maxlength="1000" value="<?= htmlspecialchars(theaterFormatSeatLayout($show['seat_layout']), ENT_QUOTES, 'UTF-8') ?>" required class="form-control"></td>
                        <td><input form="<?= $showFormId ?>" type="number" name="ticket_price" min="1" max="100000" step="0.01" value="<?= htmlspecialchars((string)$show['ticket_price'], ENT_QUOTES, 'UTF-8') ?>" required class="form-control"></td>
                        <td><select form="<?= $showFormId ?>" name="status" class="form-control"><?php foreach (['Active', 'Completed', 'Cancelled'] as $status): ?><option value="<?= $status ?>" <?= $show['status'] === $status ? 'selected' : '' ?>><?= $status ?></option><?php endforeach; ?></select></td>
                        <td><input form="<?= $showFormId ?>" type="checkbox" name="advance_booking_enabled" value="1" <?= (int)$show['advance_booking_enabled'] === 1 ? 'checked' : '' ?> aria-label="Enable advance booking"></td>
                        <td><input form="<?= $showFormId ?>" type="date" name="booking_open_date" value="<?= htmlspecialchars((string)($show['booking_open_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="form-control"></td>
                        <td><input form="<?= $showFormId ?>" type="date" name="booking_close_date" value="<?= htmlspecialchars((string)($show['booking_close_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="form-control"></td>
                        <td><button form="<?= $showFormId ?>" type="submit" class="btn btn-outline btn-sm">Save</button></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$shows): ?><tr><td colspan="11">No scheduled shows yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<?php include __DIR__ . '/../../includes/footer.php'; ?>
