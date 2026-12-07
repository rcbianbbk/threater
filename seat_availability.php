<?php
require_once __DIR__ . '/includes/session.php';
include 'db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

$movieId = filter_var($_GET['movie_id'] ?? null, FILTER_VALIDATE_INT);
$showDate = is_string($_GET['date'] ?? null) ? trim($_GET['date']) : '';
$showTime = is_string($_GET['show_time'] ?? null) ? trim($_GET['show_time']) : '';
if ($movieId === false || $movieId < 1 || !theaterIsValidReleaseDate($showDate) || $showTime === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Choose a valid screening.']);
    exit();
}

$movieStmt = $conn->prepare('SELECT show_times FROM movies WHERE id = ? LIMIT 1');
if (!$movieStmt) {
    throw new RuntimeException('Unable to verify the screening.');
}
$movieStmt->bind_param('i', $movieId);
$movieStmt->execute();
$movie = $movieStmt->get_result()->fetch_assoc();
$movieStmt->close();
if (!$movie) {
    http_response_code(404);
    echo json_encode(['error' => 'Movie not found.']);
    exit();
}
$validTimes = array_filter(array_map('trim', explode(',', (string)($movie['show_times'] ?? ''))));
$validTime = false;
foreach ($validTimes as $time) {
    if (strcasecmp($time, $showTime) === 0) {
        $validTime = true;
        $showTime = $time;
        break;
    }
}
if (!$validTime) {
    http_response_code(400);
    echo json_encode(['error' => 'Choose a valid showtime.']);
    exit();
}

$bookingsStmt = $conn->prepare("SELECT seat_number FROM bookings
    WHERE movie_id = ? AND COALESCE(show_date, DATE(booking_date)) = ? AND show_time = ?
      AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')");
$bookingsStmt->bind_param('iss', $movieId, $showDate, $showTime);
$bookingsStmt->execute();
$result = $bookingsStmt->get_result();
$bookedSeats = [];
while ($row = $result->fetch_assoc()) {
    foreach (explode(',', (string)$row['seat_number']) as $seat) {
        $seat = trim($seat);
        if ($seat !== '') {
            $bookedSeats[$seat] = true;
        }
    }
}
$bookingsStmt->close();
echo json_encode(['booked' => array_keys($bookedSeats)], JSON_UNESCAPED_SLASHES);
