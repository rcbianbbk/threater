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

$movieStmt = $conn->prepare('SELECT id FROM movies WHERE id = ? LIMIT 1');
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
$timezone = new DateTimeZone('Asia/Kathmandu');
$today = (new DateTimeImmutable('now', $timezone))->format('Y-m-d');
$schedule = theaterGetMovieScreeningSchedule($conn, $movieId, $today);
$validTime = false;
foreach (($schedule[$showDate] ?? []) as $time => $showConfig) {
    if (strcasecmp($time, $showTime) === 0) {
        $validTime = true;
        $showTime = (string)$time;
        break;
    }
}
if (!$validTime) {
    http_response_code(400);
    echo json_encode(['error' => 'Choose a valid showtime.']);
    exit();
}

echo json_encode(
    theaterGetSeatStatesForShow($conn, $movieId, $showDate, $showTime),
    JSON_UNESCAPED_SLASHES
);
