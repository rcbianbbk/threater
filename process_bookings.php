<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'db.php';
theaterRequireActiveUser($conn);

$movieId = filter_var($_POST['movie_id'] ?? $_GET['movie_id'] ?? null, FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['booking_error'] = 'This legacy booking endpoint is disabled. Choose a showtime and seats on the booking page.';
    theaterRedirect($movieId !== false && $movieId > 0
        ? 'book.php?movie_id=' . $movieId . '&legacy=1'
        : 'index.php');
}

theaterRedirect($movieId !== false && $movieId > 0
    ? 'movie.php?id=' . $movieId
    : 'index.php');
