<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
include 'db.php';
theaterRequireActiveUser($conn);

// User must be logged in
if (!isset($_SESSION['user_id'])) {
    $login_redirect = 'book.php?movie_id=' . (int)($_POST['movie_id'] ?? 0);
    theaterRedirect('login.php?redirect=' . rawurlencode($login_redirect));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!theaterVerifySessionCsrfToken('booking_csrf', $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Your booking session expired. Reload the page and try again.');
    }
    $movie_id = intval($_POST['movie_id'] ?? 0);
    $selected_seats_raw = trim($_POST['selected_seats'] ?? '');
    $selected_showtime = trim($_POST['show_time'] ?? '');
    $payment_method = trim($_POST['payment_method'] ?? 'eSewa / Khalti QR');
    $txn_id = trim($_POST['transaction_id'] ?? '');

    $movie_stmt = $conn->prepare("SELECT price, status, release_date, show_times FROM movies WHERE id = ?");
    $movie_stmt->bind_param("i", $movie_id);
    $movie_stmt->execute();
    $movie = $movie_stmt->get_result()->fetch_assoc();
    if (!$movie) {
        $_SESSION['booking_error'] = "Invalid movie selected.";
        theaterRedirect('index.php');
    }

    $theater_timezone = new DateTimeZone('Asia/Kathmandu');
    $theater_now = new DateTimeImmutable('now', $theater_timezone);
    $today = $theater_now->format('Y-m-d');
    $is_upcoming = theaterMovieIsUpcoming($movie, $today);
    $is_archived = theaterMovieIsArchived($movie, $today);
    $release_date = trim((string)($movie['release_date'] ?? ''));
    $default_show_date = $is_upcoming
        && $release_date !== ''
        && theaterIsValidReleaseDate($release_date)
        && $release_date >= $today
            ? $release_date
            : $today;
    $requested_show_date = $_POST['show_date'] ?? '';
    $requested_show_date = is_string($requested_show_date) ? trim($requested_show_date) : '';
    $minimum_show_date = $is_upcoming && $release_date !== '' && $release_date >= $today
        ? $release_date
        : $today;
    if ($requested_show_date === '') {
        $show_date = $default_show_date;
    } elseif (!theaterIsValidReleaseDate($requested_show_date) || $requested_show_date < $minimum_show_date) {
        $_SESSION['booking_error'] = "Please choose a valid screening date.";
        theaterRedirect('book.php?movie_id=' . $movie_id);
    } else {
        $show_date = $requested_show_date;
    }
    $showtimes = array_values(array_filter(array_map(
        'trim',
        explode(',', $movie['show_times'] ?: '10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM')
    )));
    $is_valid_showtime = false;
    foreach ($showtimes as $showtime) {
        if (strcasecmp($showtime, $selected_showtime) === 0) {
            $is_valid_showtime = true;
            break;
        }
    }

    if ($is_archived || ($show_date === $today && theaterShowtimeHasPassed($selected_showtime, $theater_now) === true)) {
        $_SESSION['booking_error'] = "This screening has expired. Please choose another available movie or showtime.";
        theaterRedirect('book.php?movie_id=' . $movie_id);
    }
    if (!$is_valid_showtime) {
        $_SESSION['booking_error'] = "Please choose a valid showtime for this movie.";
        theaterRedirect('book.php?movie_id=' . $movie_id . '&date=' . urlencode($show_date));
    }

    $unit_price = floatval($movie['price']);

    $seat_array = array_values(array_unique(array_filter(array_map('trim', explode(',', $selected_seats_raw)))));

    if (empty($seat_array)) {
        $_SESSION['booking_error'] = "Please select at least one seat!";
        theaterRedirect('book.php?movie_id=' . $movie_id . '&date=' . urlencode($show_date));
    }

    if (empty($txn_id)) {
        $_SESSION['booking_error'] = "Please enter your Transaction ID / Reference Code!";
        theaterRedirect('book.php?movie_id=' . $movie_id . '&show_time=' . urlencode($selected_showtime) . '&date=' . urlencode($show_date));
    }

    // Calculate total amount
    $total_seats = count($seat_array);
    $total_amount = $total_seats * $unit_price;
    $joined_seats = implode(', ', $seat_array);
    $ticket_code = 'CW-' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));

    $bookingTransactionStarted = false;
    try {
        $conn->begin_transaction();
        $bookingTransactionStarted = true;
        $availability = theaterLockScreeningSeats($conn, $movie_id, $show_date, $selected_showtime, $seat_array);
        if (!$availability['exists']) {
            $conn->rollback();
            $bookingTransactionStarted = false;
            $_SESSION['booking_error'] = 'The selected movie is no longer available.';
            theaterRedirect('index.php');
        }
        if ($availability['conflicts']) {
            $conn->rollback();
            $bookingTransactionStarted = false;
            $_SESSION['booking_error'] = "One or more selected seats have just been booked by someone else. Please choose different seats.";
            theaterRedirect('book.php?movie_id=' . $movie_id . '&show_time=' . urlencode($selected_showtime) . '&date=' . urlencode($show_date));
        }

        $stmt = $conn->prepare("INSERT INTO bookings (user_id, movie_id, seat_number, show_time, show_date, total_amount, payment_method, payment_status, transaction_id, ticket_code) VALUES (?, ?, ?, ?, ?, ?, ?, 'Success', ?, ?)");
        $stmt->bind_param("iisssdsss", $_SESSION['user_id'], $movie_id, $joined_seats, $selected_showtime, $show_date, $total_amount, $payment_method, $txn_id, $ticket_code);
        $stmt->execute();
        $booking_id = $conn->insert_id;
        $notification = 'Booking #' . $booking_id . ' confirmed for ' . (string)$show_date . ' at ' . $selected_showtime . '. Payment status: Success.';
        theaterCreateUserNotification($conn, (int)$_SESSION['user_id'], $notification, 'booking_confirmation');
        $conn->commit();
        $bookingTransactionStarted = false;
        theaterRedirect('ticket.php?id=' . $booking_id);
    } catch (Throwable $exception) {
        if ($bookingTransactionStarted) {
            $conn->rollback();
        }
        error_log('Booking transaction failed: ' . $exception->getMessage());
        $_SESSION['booking_error'] = 'The booking could not be completed. Please refresh seat availability and try again.';
        theaterRedirect('book.php?movie_id=' . $movie_id);
    }
} else {
    theaterRedirect('index.php');
}
?>