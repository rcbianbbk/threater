<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include 'db.php';
theaterRequireActiveUser($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}
if (empty($_SESSION['user_id'])) {
    theaterRedirect('login.php?redirect=' . rawurlencode(theaterSafeLocalRedirect($_POST['return_to'] ?? 'wishlist.php')));
}
if (!theaterVerifySessionCsrfToken('wishlist_csrf', $_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Your session expired. Reload the page and try again.');
}

$movieId = filter_var($_POST['movie_id'] ?? null, FILTER_VALIDATE_INT);
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$returnTo = theaterSafeLocalRedirect($_POST['return_to'] ?? 'wishlist.php', 'wishlist.php');
if ($movieId === false || $movieId < 1 || !in_array($action, ['add', 'remove', 'toggle'], true)) {
    http_response_code(400);
    exit('Choose a valid movie and wishlist action.');
}

$userId = (int)$_SESSION['user_id'];
$movieCheck = $conn->prepare('SELECT id FROM movies WHERE id = ? LIMIT 1');
if (!$movieCheck) {
    throw new RuntimeException('Unable to verify the selected movie.');
}
$movieCheck->bind_param('i', $movieId);
$movieCheck->execute();
$movieExists = $movieCheck->get_result()->num_rows === 1;
$movieCheck->close();
if (!$movieExists) {
    http_response_code(404);
    exit('The selected movie could not be found.');
}

$isSaved = false;
if ($action === 'remove') {
    $stmt = $conn->prepare('DELETE FROM user_movie_wishlist WHERE user_id = ? AND movie_id = ?');
    $stmt->bind_param('ii', $userId, $movieId);
    $stmt->execute();
    $stmt->close();
} else {
    $exists = $conn->prepare('SELECT 1 FROM user_movie_wishlist WHERE user_id = ? AND movie_id = ? LIMIT 1');
    $exists->bind_param('ii', $userId, $movieId);
    $exists->execute();
    $isSaved = $exists->get_result()->num_rows === 1;
    $exists->close();
    if ($action === 'toggle' && $isSaved) {
        $stmt = $conn->prepare('DELETE FROM user_movie_wishlist WHERE user_id = ? AND movie_id = ?');
        $stmt->bind_param('ii', $userId, $movieId);
        $stmt->execute();
        $stmt->close();
        $isSaved = false;
    } else {
        $stmt = $conn->prepare('INSERT IGNORE INTO user_movie_wishlist (user_id, movie_id) VALUES (?, ?)');
        $stmt->bind_param('ii', $userId, $movieId);
        $stmt->execute();
        $stmt->close();
        $isSaved = true;
    }
}

if (strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')) === 'application/json'
    || strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['saved' => $isSaved, 'movie_id' => $movieId], JSON_UNESCAPED_SLASHES);
    exit();
}
theaterRedirect($returnTo . (strpos($returnTo, '?') === false ? '?' : '&') . 'wishlist=' . ($isSaved ? 'saved' : 'removed'));
