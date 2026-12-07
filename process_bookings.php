<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
include 'db.php';
theaterRequireActiveUser($conn);

// User must be logged in
if (!isset($_SESSION['user_id'])) {
    $login_redirect = 'book.php?movie_id=' . (int)($_POST['movie_id'] ?? 0);
    header("Location: user_login.php?redirect=" . urlencode($login_redirect));
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
        header("Location: index.php");
        exit();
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
        header("Location: book.php?movie_id=" . $movie_id);
        exit();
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
        header("Location: book.php?movie_id=" . $movie_id);
        exit();
    }
    if (!$is_valid_showtime) {
        $_SESSION['booking_error'] = "Please choose a valid showtime for this movie.";
        header("Location: book.php?movie_id=" . $movie_id . "&date=" . urlencode($show_date));
        exit();
    }

    $unit_price = floatval($movie['price']);

    $seat_array = array_values(array_unique(array_filter(array_map('trim', explode(',', $selected_seats_raw)))));

    if (empty($seat_array)) {
        $_SESSION['booking_error'] = "Please select at least one seat!";
        header("Location: book.php?movie_id=" . $movie_id . "&date=" . urlencode($show_date));
        exit();
    }

    if (empty($txn_id)) {
        $_SESSION['booking_error'] = "Please enter your Transaction ID / Reference Code!";
        header("Location: book.php?movie_id=" . $movie_id . "&show_time=" . urlencode($selected_showtime) . "&date=" . urlencode($show_date));
        exit();
    }

    // Re-verify if any seats were booked concurrently
    $fresh_booked_seats = [];
    $stmt_check = $conn->prepare("
        SELECT seat_number
        FROM bookings
        WHERE movie_id = ?
          AND COALESCE(show_date, DATE(booking_date)) = ?
          AND show_time = ?
          AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
          AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
    ");
    $stmt_check->bind_param("iss", $movie_id, $show_date, $selected_showtime);
    $stmt_check->execute();
    $check_res = $stmt_check->get_result();
    if ($check_res) {
        while ($row = $check_res->fetch_assoc()) {
            foreach (explode(',', $row['seat_number']) as $s) {
                $c = trim($s);
                if (!empty($c)) $fresh_booked_seats[] = $c;
            }
        }
    }

    $conflict = false;
    foreach ($seat_array as $st) {
        if (in_array($st, $fresh_booked_seats)) {
            $conflict = true;
            break;
        }
    }

    if ($conflict) {
        $_SESSION['booking_error'] = "One or more selected seats have just been booked by someone else. Please choose different seats.";
        header("Location: book.php?movie_id=" . $movie_id . "&show_time=" . urlencode($selected_showtime) . "&date=" . urlencode($show_date));
        exit();
    }

    // Calculate total amount
    $total_seats = count($seat_array);
    $total_amount = $total_seats * $unit_price;
    $joined_seats = implode(', ', $seat_array);
    $ticket_code = 'CW-' . strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));

    // Insert booking into database securely
    $stmt = $conn->prepare("INSERT INTO bookings (user_id, movie_id, seat_number, show_time, show_date, total_amount, payment_method, payment_status, transaction_id, ticket_code) VALUES (?, ?, ?, ?, ?, ?, ?, 'Success', ?, ?)");
    $stmt->bind_param("iisssdsss", $_SESSION['user_id'], $movie_id, $joined_seats, $selected_showtime, $show_date, $total_amount, $payment_method, $txn_id, $ticket_code);

    if ($stmt->execute()) {
        $booking_id = $conn->insert_id;
        header("Location: ticket.php?id=" . $booking_id);
        exit();
    } else {
        $_SESSION['booking_error'] = "Database error: " . $conn->error;
        header("Location: book.php?movie_id=" . $movie_id);
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}
?>