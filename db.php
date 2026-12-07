<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();

// Local XAMPP defaults can be overridden with DB_HOST, DB_PORT, DB_NAME,
// DB_USER, and DB_PASS in production.
$host = getenv('DB_HOST') ?: '127.0.0.1';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') ?: '';
$db   = getenv('DB_NAME') ?: 'theater_app';
$port = filter_var(getenv('DB_PORT') ?: '3306', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);

if ($port === false) {
    throw new RuntimeException('DB_PORT must be a valid TCP port.');
}

try {
    $conn = new mysqli($host, $user, $pass, $db, $port);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    die("<div style='font-family:sans-serif; background:#0b0f19; color:#f87171; padding:30px; text-align:center; min-height:100vh;'>
        <h2>Database Connection Error</h2>
        <p>Check that MySQL is running and DB_HOST, DB_NAME, DB_USER, and DB_PASS are configured correctly.</p>
    </div>");
}

// Helper function to check if column exists
function columnExists($conn, $table, $column) {
    if (!preg_match('/^[A-Za-z0-9_]+$/', (string)$table)) {
        throw new InvalidArgumentException('Invalid table name.');
    }

    $stmt = $conn->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
    if (!$stmt) {
        throw new RuntimeException('Unable to inspect database schema.');
    }
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $exists;
}

function theaterGenerateUsername($conn, $email) {
    $local_part = strtolower((string)strstr(trim((string)$email), '@', true));
    $base = preg_replace('/[^a-z0-9]+/', '', $local_part);
    $base = $base !== '' ? substr($base, 0, 40) : 'member';
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $username = $base . '_' . bin2hex(random_bytes(4));
        $stmt->bind_param('s', $username);
        $stmt->execute();
        if ($stmt->get_result()->num_rows === 0) {
            $stmt->close();
            return $username;
        }
    }

    $stmt->close();
    throw new RuntimeException('Unable to allocate a unique username.');
}

function theaterLogAdminAction($conn, $actor, $action, $target_user_id, $target_name, $target_email, $details = '') {
    $stmt = $conn->prepare("INSERT INTO admin_audit_log (actor, action, target_user_id, target_name, target_email, details) VALUES (?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare the admin audit record.');
    }
    $stmt->bind_param('ssisss', $actor, $action, $target_user_id, $target_name, $target_email, $details);
    $stmt->execute();
    $stmt->close();
}

function theaterShowtimeHasPassed($showtime, $now = null) {
    $timezone = new DateTimeZone('Asia/Kathmandu');
    $now = $now instanceof DateTimeImmutable ? $now : new DateTimeImmutable('now', $timezone);
    $showtime = strtoupper(trim((string)$showtime));
    $parsed_time = null;

    foreach (['!g:i A', '!H:i'] as $format) {
        $candidate = DateTimeImmutable::createFromFormat($format, $showtime, $timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if ($candidate !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            $parsed_time = $candidate;
            break;
        }
    }

    if (!$parsed_time) {
        return null;
    }

    $screening_time = $now->setTime((int)$parsed_time->format('H'), (int)$parsed_time->format('i'), 0);
    return $screening_time < $now;
}

function theaterFormatShowtime($showtime) {
    $timezone = new DateTimeZone('Asia/Kathmandu');
    $showtime = trim((string)$showtime);

    foreach (['!g:i A', '!H:i'] as $format) {
        $parsed = DateTimeImmutable::createFromFormat($format, strtoupper($showtime), $timezone);
        $errors = DateTimeImmutable::getLastErrors();
        if ($parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $parsed->format('g:i A');
        }
    }

    return $showtime;
}

function theaterDailyScreeningDates($startDate, $days = 7) {
    $timezone = new DateTimeZone('Asia/Kathmandu');
    $startDate = (string)$startDate;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate, $timezone);
    $errors = DateTimeImmutable::getLastErrors();
    if ($date === false
        || $date->format('Y-m-d') !== $startDate
        || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        throw new InvalidArgumentException('A valid screening start date is required.');
    }

    $dates = [];
    for ($offset = 0; $offset < max(1, (int)$days); $offset++) {
        $dates[] = $date->modify('+' . $offset . ' days');
    }
    return $dates;
}

function theaterGetScreeningSeatCounts($conn, $movieId, $showDate) {
    $stmt = $conn->prepare("SELECT show_time, seat_number FROM bookings
        WHERE movie_id = ? AND COALESCE(show_date, DATE(booking_date)) = ?
          AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
          AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')");
    if (!$stmt) {
        throw new RuntimeException('Unable to check screening seat availability.');
    }
    $movieId = (int)$movieId;
    $showDate = (string)$showDate;
    $stmt->bind_param('is', $movieId, $showDate);
    $stmt->execute();
    $result = $stmt->get_result();
    $seatsByTime = [];
    while ($booking = $result->fetch_assoc()) {
        $timeKey = strtolower(trim((string)$booking['show_time']));
        foreach (explode(',', (string)$booking['seat_number']) as $seat) {
            $seat = trim($seat);
            if ($timeKey !== '' && $seat !== '') {
                $seatsByTime[$timeKey][$seat] = true;
            }
        }
    }
    $stmt->close();

    $counts = [];
    foreach ($seatsByTime as $time => $seats) {
        $counts[$time] = count($seats);
    }
    return $counts;
}

function theaterMovieIsUpcoming($movie, $today) {
    $release_date = trim((string)($movie['release_date'] ?? ''));
    if ($release_date !== '') {
        return $release_date > $today;
    }

    $status = strtolower(trim((string)($movie['status'] ?? '')));
    return in_array($status, ['coming_soon', 'coming soon', 'coming-soon', 'upcoming', 'pre_order', 'pre-order'], true);
}

function theaterMovieIsArchived($movie, $today) {
    $release_date = trim((string)($movie['release_date'] ?? ''));
    $status = strtolower(trim((string)($movie['status'] ?? '')));
    return in_array($status, ['past', 'previous', 'previous_movie', 'archived', 'expired'], true)
        || ($release_date !== '' && $release_date < $today);
}

function theaterMoviePosterUrl($movie) {
    foreach (['poster_url', 'poster_image'] as $column) {
        $poster = trim((string)($movie[$column] ?? ''));
        if ($poster === '') {
            continue;
        }

        $parts = parse_url($poster);
        if ($parts && in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($parts['host'])) {
            if (strtolower((string)$parts['host']) === 'images.unsplash.com') {
                continue;
            }
            return $poster;
        }

        $relative_path = str_replace('\\', '/', ltrim($poster, '/'));
        $segments = explode('/', $relative_path);
        if (in_array($segments[0] ?? '', ['uploads', 'assets'], true)
            && !in_array('..', $segments, true)
            && is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative_path))) {
            return $relative_path;
        }
    }

    return 'assets/images/movie-poster-placeholder.svg';
}

function theaterMoviePosterUpload($file, $movieId = null) {
    if (!is_array($file) || !isset($file['error']) || (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ((int)$file['error'] !== UPLOAD_ERR_OK
        || !isset($file['tmp_name'], $file['size'])
        || !is_uploaded_file((string)$file['tmp_name'])
        || (int)$file['size'] < 1
        || (int)$file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Choose a valid poster image up to 5 MB.');
    }

    if (!class_exists('finfo')) {
        throw new RuntimeException('Server image validation is unavailable. Contact the administrator.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!is_string($mime) || !isset($extensions[$mime])) {
        throw new RuntimeException('Poster must be a JPG, JPEG, PNG, or WEBP image.');
    }

    $imageInfo = @getimagesize((string)$file['tmp_name']);
    if (!$imageInfo || !isset($imageInfo[0], $imageInfo[1])
        || $imageInfo[0] < 1 || $imageInfo[1] < 1
        || $imageInfo[0] > 12000 || $imageInfo[1] > 12000
        || $imageInfo[0] * $imageInfo[1] > 40000000) {
        throw new RuntimeException('The selected poster image is invalid or too large to process.');
    }

    $directory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'posters';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The poster upload directory could not be created.');
    }
    $prefix = $movieId !== null ? 'movie_' . max(0, (int)$movieId) . '_' : 'movie_';
    $filename = $prefix . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    $destination = $directory . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file((string)$file['tmp_name'], $destination)) {
        throw new RuntimeException('The poster image could not be saved.');
    }

    return 'uploads/posters/' . $filename;
}

function theaterEnrichMovieAssets($conn, $movie) {
    if (!is_array($movie) || empty($movie['id']) || empty($movie['title'])) {
        return $movie;
    }

    $currentPoster = theaterMoviePosterUrl($movie);
    $needsPoster = $currentPoster === 'assets/images/movie-poster-placeholder.svg';
    $needsTrailer = theaterYouTubeVideoId((string)($movie['trailer_url'] ?? '')) === '';
    if (!$needsPoster && !$needsTrailer) {
        return $movie;
    }

    $stmt = $conn->prepare("SELECT poster_url, poster_image, trailer_url FROM movies
        WHERE LOWER(TRIM(title)) = LOWER(TRIM(?)) AND id <> ? ORDER BY id DESC");
    if (!$stmt) {
        throw new RuntimeException('Unable to find existing movie assets.');
    }
    $movieId = (int)$movie['id'];
    $title = (string)$movie['title'];
    $stmt->bind_param('si', $title, $movieId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($candidate = $result->fetch_assoc()) {
        if ($needsPoster) {
            $candidatePoster = theaterMoviePosterUrl($candidate);
            if ($candidatePoster !== 'assets/images/movie-poster-placeholder.svg') {
                $movie['poster_url'] = $candidatePoster;
                $movie['poster_image'] = $candidatePoster;
                $needsPoster = false;
            }
        }
        if ($needsTrailer && theaterYouTubeVideoId((string)($candidate['trailer_url'] ?? '')) !== '') {
            $movie['trailer_url'] = $candidate['trailer_url'];
            $needsTrailer = false;
        }
        if (!$needsPoster && !$needsTrailer) {
            break;
        }
    }
    $stmt->close();
    return $movie;
}

function theaterYouTubeVideoId($url) {
    $parts = parse_url(trim((string)$url));
    if (!$parts || !isset($parts['host']) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) {
        return '';
    }

    $host = strtolower($parts['host']);
    if (!in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com', 'youtu.be'], true)) {
        return '';
    }

    $video_id = '';
    if ($host === 'youtu.be') {
        $video_id = trim((string)($parts['path'] ?? ''), '/');
    } elseif (($parts['path'] ?? '') === '/watch') {
        parse_str($parts['query'] ?? '', $query);
        $video_id = (string)($query['v'] ?? '');
    } elseif (preg_match('~^/(?:embed|shorts|live)/([^/]+)~', (string)($parts['path'] ?? ''), $matches)) {
        $video_id = $matches[1];
    }

    return preg_match('/^[A-Za-z0-9_-]{11}$/', $video_id) ? $video_id : '';
}

function theaterDuplicateMovieTitle($conn, $title, $excludeId = 0) {
    $excludeId = max(0, (int)$excludeId);
    $normalize = static function ($value) {
        $normalized = trim((string)$value);
        $normalized = preg_replace('/\s+/', ' ', $normalized);
        return function_exists('mb_strtolower')
            ? mb_strtolower($normalized, 'UTF-8')
            : strtolower($normalized);
    };
    $normalizedTitle = $normalize($title);
    $result = $conn->query('SELECT id, title FROM movies ORDER BY id ASC');
    if (!$result) {
        throw new RuntimeException('Unable to check for duplicate movie titles.');
    }
    while ($movie = $result->fetch_assoc()) {
        if ((int)$movie['id'] !== $excludeId && $normalize($movie['title']) === $normalizedTitle) {
            return $movie;
        }
    }
    return null;
}

function theaterSessionCsrfToken($key) {
    if (session_status() !== PHP_SESSION_ACTIVE || !preg_match('/^[a-zA-Z0-9_]+$/', (string)$key)) {
        throw new RuntimeException('Unable to create a session security token.');
    }

    if (!isset($_SESSION[$key]) || !is_string($_SESSION[$key]) || strlen($_SESSION[$key]) !== 64) {
        $_SESSION[$key] = bin2hex(random_bytes(32));
    }
    return $_SESSION[$key];
}

function theaterVerifySessionCsrfToken($key, $submitted) {
    $expected = $_SESSION[$key] ?? null;
    return is_string($key) && is_string($expected) && strlen($expected) === 64
        && is_string($submitted) && hash_equals($expected, $submitted);
}

function theaterCreateUserNotification($conn, $userId, $message, $type) {
    global $notifications_table_available;
    if (empty($notifications_table_available)) {
        return false;
    }
    $userId = (int)$userId;
    if ($userId < 1 || trim((string)$message) === '') {
        throw new InvalidArgumentException('A user and notification message are required.');
    }
    $stmt = $conn->prepare('INSERT INTO notifications (user_id, message, type, is_read, created_at) VALUES (?, ?, ?, 0, NOW())');
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare a customer notification.');
    }
    $stmt->bind_param('iss', $userId, $message, $type);
    $stmt->execute();
    $stmt->close();
    return true;
}

function theaterLockScreeningSeats($conn, $movieId, $showDate, $showTime, $requestedSeats) {
    $movieId = (int)$movieId;
    $movieLock = $conn->prepare('SELECT id FROM movies WHERE id = ? FOR UPDATE');
    if (!$movieLock) {
        throw new RuntimeException('Unable to lock the selected movie screening.');
    }
    $movieLock->bind_param('i', $movieId);
    $movieLock->execute();
    $movieExists = $movieLock->get_result()->num_rows === 1;
    $movieLock->close();
    if (!$movieExists) {
        return ['exists' => false, 'conflicts' => []];
    }

    $bookings = $conn->prepare("SELECT seat_number FROM bookings
        WHERE movie_id = ? AND COALESCE(show_date, DATE(booking_date)) = ? AND show_time = ?
          AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
          AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
        FOR UPDATE");
    if (!$bookings) {
        throw new RuntimeException('Unable to check current screening availability.');
    }
    $bookings->bind_param('iss', $movieId, $showDate, $showTime);
    $bookings->execute();
    $result = $bookings->get_result();
    $bookedSeats = [];
    while ($row = $result->fetch_assoc()) {
        foreach (explode(',', (string)$row['seat_number']) as $seat) {
            $seat = trim($seat);
            if ($seat !== '') {
                $bookedSeats[$seat] = true;
            }
        }
    }
    $bookings->close();

    $conflicts = [];
    foreach ($requestedSeats as $seat) {
        $seat = trim((string)$seat);
        if ($seat !== '' && isset($bookedSeats[$seat])) {
            $conflicts[] = $seat;
        }
    }
    return ['exists' => true, 'conflicts' => $conflicts];
}

function theaterRatingStarsHtml($rating) {
    $rating = max(0, min(5, (float)$rating));
    $full_stars = (int)floor($rating);
    $fraction = $rating - $full_stars;
    $html = '';

    for ($index = 0; $index < 5; $index++) {
        if ($index < $full_stars) {
            $icon = 'fa-solid fa-star';
        } elseif ($index === $full_stars && $fraction >= 0.25 && $fraction < 0.75) {
            $icon = 'fa-solid fa-star-half-stroke';
        } elseif ($index === $full_stars && $fraction >= 0.75) {
            $icon = 'fa-solid fa-star';
        } else {
            $icon = 'fa-regular fa-star';
        }
        $html .= '<i class="' . $icon . '" aria-hidden="true"></i>';
    }

    return $html;
}

function theaterVerifyAndUpgradePassword($conn, $table, $id, $password, $stored_password) {
    if (!in_array($table, ['users', 'admins'], true)) {
        throw new InvalidArgumentException('Invalid password table.');
    }

    $password_is_valid = password_verify((string)$password, (string)$stored_password);
    $legacy_password_is_valid = !$password_is_valid
        && hash_equals((string)$stored_password, (string)$password);
    if (!$password_is_valid && !$legacy_password_is_valid) {
        return false;
    }

    if ($legacy_password_is_valid || password_needs_rehash((string)$stored_password, PASSWORD_DEFAULT)) {
        $password_hash = password_hash((string)$password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE {$table} SET password = ? WHERE id = ?");
        $stmt->bind_param('si', $password_hash, $id);
        $stmt->execute();
        $stmt->close();
    }

    return true;
}

function theaterIsValidReleaseDate($date) {
    if ($date === null || $date === '') {
        return true;
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$date, new DateTimeZone('Asia/Kathmandu'));
    $errors = DateTimeImmutable::getLastErrors();
    return $parsed !== false
        && $parsed->format('Y-m-d') === $date
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
}

function theaterRequireActiveUser($conn) {
    if (empty($_SESSION['user_id'])) {
        return;
    }

    $user_id = (int)$_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT account_status FROM users WHERE id = ?");
    if (!$stmt) {
        throw new RuntimeException('Unable to verify customer account status.');
    }
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || strtolower(trim((string)$user['account_status'])) !== 'active') {
        unset($_SESSION['user_id'], $_SESSION['user_name']);
        $error = $user ? 'account_suspended' : 'account_unavailable';
        theaterRedirect('login.php?error=' . rawurlencode($error));
    }
}

function theaterAuthenticateAdmin($conn, $identity, $password) {
    if (trim((string)$identity) === '' || (string)$password === '') {
        return null;
    }

    $stmt = $conn->prepare("SELECT id, username, password, user_id FROM admins WHERE username = ?");
    $stmt->bind_param("s", $identity);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();

    if ($admin && theaterVerifyAndUpgradePassword($conn, 'admins', (int)$admin['id'], $password, (string)$admin['password'])) {
        $linked_user_id = (int)($admin['user_id'] ?? 0);
        if ($linked_user_id > 0) {
            $linked_user_stmt = $conn->prepare("SELECT account_status, role FROM users WHERE id = ?");
            $linked_user_stmt->bind_param('i', $linked_user_id);
            $linked_user_stmt->execute();
            $linked_user = $linked_user_stmt->get_result()->fetch_assoc();
            if (!$linked_user
                || strtolower(trim((string)$linked_user['account_status'])) !== 'active'
                || strtolower(trim((string)$linked_user['role'])) !== 'admin') {
                return null;
            }
        }

        return [
            'username' => (string)$admin['username'],
            'user_id' => $linked_user_id,
        ];
    }

    $stmt = $conn->prepare("SELECT id, name, email, password FROM users WHERE email = ? AND LOWER(TRIM(role)) = 'admin' AND LOWER(TRIM(account_status)) = 'active'");
    $stmt->bind_param("s", $identity);
    $stmt->execute();
    $admin_user = $stmt->get_result()->fetch_assoc();

    if ($admin_user && theaterVerifyAndUpgradePassword($conn, 'users', (int)$admin_user['id'], $password, (string)$admin_user['password'])) {
        return [
            'username' => (string)$admin_user['email'],
            'user_id' => (int)$admin_user['id'],
        ];
    }

    return null;
}

function theaterBookingIsCancelled($booking) {
    $booking_status = strtolower(trim((string)($booking['status'] ?? '')));
    $payment_status = strtolower(trim((string)($booking['payment_status'] ?? '')));
    return in_array($booking_status, ['cancelled', 'canceled'], true)
        || in_array($payment_status, ['cancelled', 'canceled', 'refund', 'refunded'], true);
}

// Auto Schema & Migration Setup
$conn->query("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    phone VARCHAR(20) DEFAULT NULL,
    password VARCHAR(255) NOT NULL,
    profile_image VARCHAR(255) DEFAULT NULL,
    username VARCHAR(50) DEFAULT NULL,
    full_address VARCHAR(255) DEFAULT NULL,
    municipality VARCHAR(120) DEFAULT NULL,
    district VARCHAR(120) DEFAULT NULL,
    province VARCHAR(120) DEFAULT NULL,
    country VARCHAR(100) NOT NULL DEFAULT 'Nepal',
    gender VARCHAR(30) DEFAULT NULL,
    date_of_birth DATE DEFAULT NULL,
    role VARCHAR(30) NOT NULL DEFAULT 'member',
    is_verified TINYINT(1) DEFAULT 1,
    account_status VARCHAR(20) NOT NULL DEFAULT 'active',
    is_suspended TINYINT(1) NOT NULL DEFAULT 0,
    otp VARCHAR(10) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if (!columnExists($conn, 'users', 'account_status')) {
    $conn->query("ALTER TABLE users ADD COLUMN account_status VARCHAR(20) NOT NULL DEFAULT 'active'");
}
if (!columnExists($conn, 'users', 'is_suspended')) {
    $conn->query("ALTER TABLE users ADD COLUMN is_suspended TINYINT(1) NOT NULL DEFAULT 0");
    $conn->query("UPDATE users SET is_suspended = (LOWER(TRIM(COALESCE(account_status, 'active'))) = 'suspended')");
}
if (!columnExists($conn, 'users', 'role')) {
    $conn->query("ALTER TABLE users ADD COLUMN role VARCHAR(30) NOT NULL DEFAULT 'member'");
}
if (!columnExists($conn, 'users', 'is_verified')) {
    $conn->query("ALTER TABLE users ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 1");
}
if (!columnExists($conn, 'users', 'profile_image')) {
    $conn->query("ALTER TABLE users ADD COLUMN profile_image VARCHAR(255) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'username')) {
    $conn->query("ALTER TABLE users ADD COLUMN username VARCHAR(50) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'phone')) {
    $conn->query("ALTER TABLE users ADD COLUMN phone VARCHAR(20) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'location')) {
    $conn->query("ALTER TABLE users ADD COLUMN location VARCHAR(255) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'full_address')) {
    $conn->query("ALTER TABLE users ADD COLUMN full_address VARCHAR(255) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'municipality')) {
    $conn->query("ALTER TABLE users ADD COLUMN municipality VARCHAR(120) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'district')) {
    $conn->query("ALTER TABLE users ADD COLUMN district VARCHAR(120) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'province')) {
    $conn->query("ALTER TABLE users ADD COLUMN province VARCHAR(120) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'country')) {
    $conn->query("ALTER TABLE users ADD COLUMN country VARCHAR(100) NOT NULL DEFAULT 'Nepal'");
}
if (!columnExists($conn, 'users', 'gender')) {
    $conn->query("ALTER TABLE users ADD COLUMN gender VARCHAR(30) DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'date_of_birth')) {
    $conn->query("ALTER TABLE users ADD COLUMN date_of_birth DATE DEFAULT NULL");
}
if (!columnExists($conn, 'users', 'created_at')) {
    $conn->query("ALTER TABLE users ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
}
$username_index = $conn->query("SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uq_users_username' LIMIT 1");
if ($username_index && $username_index->num_rows === 0) {
    $conn->query("UPDATE users SET username = CONCAT('member', id) WHERE username IS NULL OR TRIM(username) = ''");
    $username_rows = $conn->query("SELECT id, username FROM users ORDER BY id ASC");
    $seen_usernames = [];
    $username_update = $conn->prepare("UPDATE users SET username = ? WHERE id = ?");
    if ($username_rows && $username_update) {
        while ($username_row = $username_rows->fetch_assoc()) {
            $normalized_username = strtolower(trim((string)$username_row['username']));
            if (isset($seen_usernames[$normalized_username])) {
                $replacement_username = 'member' . (int)$username_row['id'] . '_' . bin2hex(random_bytes(3));
                while (isset($seen_usernames[strtolower($replacement_username)])) {
                    $replacement_username .= 'x';
                }
                $username_update->bind_param('si', $replacement_username, $username_row['id']);
                $username_update->execute();
                $normalized_username = strtolower($replacement_username);
            }
            $seen_usernames[$normalized_username] = true;
        }
    }
    if ($username_update) {
        $username_update->close();
    }
    $conn->query("ALTER TABLE users ADD UNIQUE INDEX uq_users_username (username)");
}
$conn->query("UPDATE users SET account_status = 'active' WHERE account_status IS NULL OR TRIM(account_status) = ''");
$conn->query("UPDATE users SET account_status = LOWER(TRIM(account_status)) WHERE LOWER(TRIM(account_status)) IN ('active', 'suspended')");
$conn->query("UPDATE users SET account_status = 'active' WHERE LOWER(TRIM(account_status)) NOT IN ('active', 'suspended')");
$conn->query("UPDATE users SET role = LOWER(TRIM(role)) WHERE LOWER(TRIM(role)) IN ('member', 'admin')");
$conn->query("UPDATE users SET role = 'member' WHERE role IS NULL OR TRIM(role) = '' OR LOWER(TRIM(role)) NOT IN ('member', 'admin')");
if (columnExists($conn, 'users', 'is_admin')) {
    $conn->query("UPDATE users SET role = 'admin' WHERE is_admin = 1");
}
$admin_users_table = $conn->query("SHOW TABLES LIKE 'admins'");
if ($admin_users_table && $admin_users_table->num_rows > 0 && columnExists($conn, 'admins', 'user_id')) {
    $conn->query("UPDATE users u JOIN admins a ON a.user_id = u.id SET u.role = 'admin' WHERE a.user_id IS NOT NULL");
}

$conn->query("CREATE TABLE IF NOT EXISTS reports (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    subject VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('Pending', 'Reviewed', 'Resolved') NOT NULL DEFAULT 'Pending',
    admin_note TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reports_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    user_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->query("CREATE TABLE IF NOT EXISTS admin_audit_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    actor VARCHAR(100) NOT NULL,
    action VARCHAR(40) NOT NULL,
    target_user_id INT DEFAULT NULL,
    target_name VARCHAR(100) DEFAULT NULL,
    target_email VARCHAR(100) DEFAULT NULL,
    details TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_admin_audit_action_created (action, created_at),
    INDEX idx_admin_audit_target (target_user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if (!columnExists($conn, 'admins', 'user_id')) {
    $conn->query("ALTER TABLE admins ADD COLUMN user_id INT DEFAULT NULL");
}
$default_admin_stmt = $conn->prepare("SELECT id FROM admins WHERE username = 'admin' LIMIT 1");
$default_admin_stmt->execute();
$default_admin_exists = $default_admin_stmt->get_result()->num_rows > 0;
$default_admin_stmt->close();
if (!$default_admin_exists) {
    $default_admin_password = password_hash('admin123', PASSWORD_DEFAULT);
    $default_admin_insert = $conn->prepare("INSERT INTO admins (username, password) VALUES ('admin', ?)");
    $default_admin_insert->bind_param('s', $default_admin_password);
    try {
        $default_admin_insert->execute();
    } catch (mysqli_sql_exception $exception) {
        if ((int)$exception->getCode() !== 1062) {
            throw $exception;
        }
    }
    $default_admin_insert->close();
}

$notifications_table_available = true;
try {
    $conn->query("CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT DEFAULT NULL,
        message TEXT NOT NULL,
        type VARCHAR(50) NOT NULL DEFAULT 'announcement',
        is_read TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_notifications_user_created (user_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (mysqli_sql_exception $exception) {
    if ((int)$exception->getCode() !== 1813) {
        throw $exception;
    }

    error_log('Notifications table has an orphaned InnoDB tablespace: ' . $exception->getMessage());
    $notifications_table_available = false;
}
if ($notifications_table_available) {
    if (!columnExists($conn, 'notifications', 'user_id')) {
        $conn->query("ALTER TABLE notifications ADD COLUMN user_id INT DEFAULT NULL");
    }
    if (!columnExists($conn, 'notifications', 'message')) {
        $conn->query("ALTER TABLE notifications ADD COLUMN message TEXT DEFAULT NULL");
    }
    if (!columnExists($conn, 'notifications', 'type')) {
        $conn->query("ALTER TABLE notifications ADD COLUMN type VARCHAR(50) NOT NULL DEFAULT 'announcement'");
    }
    if (!columnExists($conn, 'notifications', 'is_read')) {
        $conn->query("ALTER TABLE notifications ADD COLUMN is_read TINYINT(1) NOT NULL DEFAULT 0");
    }
    if (!columnExists($conn, 'notifications', 'created_at')) {
        $conn->query("ALTER TABLE notifications ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }
}

$conn->query("CREATE TABLE IF NOT EXISTS screenshots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    image_path VARCHAR(500) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Movies table
$conn->query("CREATE TABLE IF NOT EXISTS movies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    genre VARCHAR(100) NOT NULL,
    language VARCHAR(50) DEFAULT NULL,
    duration INT NOT NULL DEFAULT 120,
    release_date DATE DEFAULT NULL,
    description TEXT DEFAULT NULL,
    rating DECIMAL(3,1) DEFAULT 4.5,
    price DECIMAL(10,2) NOT NULL DEFAULT 350.00,
    show_times VARCHAR(255) DEFAULT '10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM',
    poster_url VARCHAR(500) DEFAULT NULL,
    poster_image VARCHAR(500) DEFAULT NULL,
    trailer_url VARCHAR(500) DEFAULT NULL,
    status VARCHAR(50) DEFAULT 'now_showing',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Add columns to movies if missing
if (!columnExists($conn, 'movies', 'language')) {
    $conn->query("ALTER TABLE movies ADD COLUMN language VARCHAR(50) DEFAULT NULL");
}
if (!columnExists($conn, 'movies', 'age_rating')) {
    $conn->query("ALTER TABLE movies ADD COLUMN age_rating VARCHAR(10) DEFAULT NULL");
}
if (!columnExists($conn, 'movies', 'release_date')) {
    $conn->query("ALTER TABLE movies ADD COLUMN release_date DATE DEFAULT NULL");
}
if (!columnExists($conn, 'movies', 'poster_image')) {
    $conn->query("ALTER TABLE movies ADD COLUMN poster_image VARCHAR(500) DEFAULT NULL");
}
if (!columnExists($conn, 'movies', 'poster_url')) {
    $conn->query("ALTER TABLE movies ADD COLUMN poster_url VARCHAR(500) DEFAULT NULL");
}
if (!columnExists($conn, 'movies', 'description')) {
    $conn->query("ALTER TABLE movies ADD COLUMN description TEXT DEFAULT NULL");
}
if (!columnExists($conn, 'movies', 'rating')) {
    $conn->query("ALTER TABLE movies ADD COLUMN rating DECIMAL(3,1) DEFAULT 4.5");
}
if (!columnExists($conn, 'movies', 'trailer_url')) {
    $conn->query("ALTER TABLE movies ADD COLUMN trailer_url VARCHAR(500) DEFAULT NULL");
}
if (!columnExists($conn, 'movies', 'show_times')) {
    $conn->query("ALTER TABLE movies ADD COLUMN show_times VARCHAR(255) DEFAULT '10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM'");
}
if (!columnExists($conn, 'movies', 'status')) {
    $conn->query("ALTER TABLE movies ADD COLUMN status VARCHAR(50) DEFAULT 'now_showing'");
}
if (!columnExists($conn, 'movies', 'duration')) {
    $conn->query("ALTER TABLE movies ADD COLUMN duration INT NOT NULL DEFAULT 120");
}
if (!columnExists($conn, 'movies', 'price')) {
    $conn->query("ALTER TABLE movies ADD COLUMN price DECIMAL(10,2) NOT NULL DEFAULT 350.00");
}
if (!columnExists($conn, 'movies', 'genre')) {
    $conn->query("ALTER TABLE movies ADD COLUMN genre VARCHAR(100) NOT NULL DEFAULT 'Drama'");
}
if (!columnExists($conn, 'movies', 'title')) {
    $conn->query("ALTER TABLE movies ADD COLUMN title VARCHAR(200) NOT NULL DEFAULT 'Untitled Movie'");
}

$status_column_result = $conn->query("SHOW COLUMNS FROM movies LIKE 'status'");
$status_column = $status_column_result ? $status_column_result->fetch_assoc() : null;
if ($status_column && strtolower($status_column['Type']) !== 'varchar(50)') {
    $conn->query("ALTER TABLE movies MODIFY COLUMN status VARCHAR(50) DEFAULT 'now_showing'");
}
$rating_column_result = $conn->query("SHOW COLUMNS FROM movies LIKE 'rating'");
$rating_column = $rating_column_result ? $rating_column_result->fetch_assoc() : null;
if ($rating_column && strtolower($rating_column['Type']) === 'decimal(2,1)') {
    $conn->query("ALTER TABLE movies MODIFY COLUMN rating DECIMAL(3,1) DEFAULT 4.5");
}

// Convert the legacy 0-10 catalog rating scale once, preserving existing movie scores.
$conn->query("CREATE TABLE IF NOT EXISTS schema_migrations (
    migration VARCHAR(100) PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$conn->begin_transaction();
try {
    $conn->query("INSERT IGNORE INTO schema_migrations (migration) VALUES ('movie-rating-scale-five')");
    if ($conn->affected_rows === 1) {
        $conn->query("UPDATE movies SET rating = LEAST(5, GREATEST(0, ROUND(rating / 2, 1))) WHERE rating IS NOT NULL");
    }
    $conn->commit();
} catch (Throwable $exception) {
    $conn->rollback();
    throw $exception;
}

if (columnExists($conn, 'movies', 'poster_image') && columnExists($conn, 'movies', 'poster_url')) {
    $conn->query("UPDATE movies SET poster_url = poster_image WHERE (poster_url IS NULL OR TRIM(poster_url) = '') AND poster_image IS NOT NULL AND TRIM(poster_image) != ''");
    $conn->query("UPDATE movies SET poster_image = poster_url WHERE (poster_image IS NULL OR TRIM(poster_image) = '') AND poster_url IS NOT NULL AND TRIM(poster_url) != ''");
}

$conn->query("CREATE TABLE IF NOT EXISTS movie_ratings (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    movie_id INT NOT NULL,
    user_id INT NOT NULL,
    rating DECIMAL(2,1) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_movie_ratings_movie_user (movie_id, user_id),
    INDEX idx_movie_ratings_movie (movie_id),
    CONSTRAINT fk_movie_ratings_movie FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE,
    CONSTRAINT fk_movie_ratings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if (!columnExists($conn, 'movie_ratings', 'review')) {
    $conn->query("ALTER TABLE movie_ratings ADD COLUMN review TEXT DEFAULT NULL");
}
if (!columnExists($conn, 'movie_ratings', 'is_approved')) {
    $conn->query("ALTER TABLE movie_ratings ADD COLUMN is_approved TINYINT(1) NOT NULL DEFAULT 1");
}
if (!columnExists($conn, 'movie_ratings', 'review_status')) {
    $conn->query("ALTER TABLE movie_ratings ADD COLUMN review_status VARCHAR(16) NOT NULL DEFAULT 'approved'");
}

$conn->query("CREATE TABLE IF NOT EXISTS user_movie_wishlist (
    user_id INT NOT NULL,
    movie_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, movie_id),
    INDEX idx_wishlist_movie (movie_id),
    CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_wishlist_movie FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("CREATE TABLE IF NOT EXISTS user_recently_viewed (
    user_id INT NOT NULL,
    movie_id INT NOT NULL,
    viewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, movie_id),
    INDEX idx_recently_viewed_user (user_id, viewed_at),
    CONSTRAINT fk_recently_viewed_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_recently_viewed_movie FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$conn->query("UPDATE movies SET trailer_url = NULL
    WHERE LEFT(trailer_url, LENGTH('https://www.youtube.com/results?search_query='))
        = 'https://www.youtube.com/results?search_query='");

// Bookings table
$conn->query("CREATE TABLE IF NOT EXISTS bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    movie_id INT NOT NULL,
    seat_number VARCHAR(100) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'Active',
    show_time VARCHAR(50) DEFAULT '05:30 PM',
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 350.00,
    payment_method VARCHAR(50) DEFAULT 'QR Code',
    payment_status VARCHAR(50) DEFAULT 'Success',
    transaction_id VARCHAR(100) DEFAULT NULL,
    ticket_code VARCHAR(50) DEFAULT NULL,
    booking_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if (!columnExists($conn, 'bookings', 'status')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN status VARCHAR(30) NOT NULL DEFAULT 'Active'");
}
if (!columnExists($conn, 'bookings', 'payment_status')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN payment_status VARCHAR(50) DEFAULT 'Success'");
}
$conn->query("
    UPDATE bookings
    SET status = 'Cancelled', payment_status = 'Refunded'
    WHERE LOWER(TRIM(COALESCE(status, ''))) IN ('cancelled', 'canceled')
       OR LOWER(TRIM(COALESCE(payment_status, ''))) IN ('cancelled', 'canceled')
");
$conn->query("
    UPDATE bookings
    SET status = 'Cancelled', payment_status = 'Refunded'
    WHERE LOWER(TRIM(COALESCE(payment_status, ''))) IN ('refund', 'refunded')
");
$conn->query("
    UPDATE bookings
    SET status = 'Active'
    WHERE status IS NULL OR TRIM(status) = ''
");

// Keep existing booking tables compatible with booking and admin-console queries.
if (!columnExists($conn, 'bookings', 'show_time')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN show_time VARCHAR(50) DEFAULT '05:30 PM'");
}
if (!columnExists($conn, 'bookings', 'total_amount')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN total_amount DECIMAL(10,2) NOT NULL DEFAULT 350.00");
}
if (!columnExists($conn, 'bookings', 'payment_method')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN payment_method VARCHAR(50) DEFAULT 'QR Code'");
}
if (!columnExists($conn, 'bookings', 'payment_status')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN payment_status VARCHAR(50) DEFAULT 'Success'");
}
if (!columnExists($conn, 'bookings', 'transaction_id')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN transaction_id VARCHAR(100) DEFAULT NULL");
}
if (!columnExists($conn, 'bookings', 'ticket_code')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN ticket_code VARCHAR(50) DEFAULT NULL");
}
if (!columnExists($conn, 'bookings', 'payment_screenshot')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN payment_screenshot VARCHAR(500) DEFAULT NULL");
}
if (!columnExists($conn, 'bookings', 'show_date')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN show_date DATE DEFAULT NULL");
}
$conn->query("UPDATE bookings SET show_date = DATE(booking_date) WHERE show_date IS NULL");

// Ensure default rich sample movies exist if database is fresh
$check_movies = $conn->query("SELECT COUNT(*) as cnt FROM movies");
if ($check_movies && $check_movies->fetch_assoc()['cnt'] == 0) {
    $conn->query("INSERT INTO movies (title, genre, duration, price, poster_image, description, rating, trailer_url, show_times, status) VALUES 
    ('Oppenheimer', 'Biography / Drama / History', 180, 400.00, 'https://images.unsplash.com/photo-1536440136628-849c177e76a1?w=800&auto=format&fit=crop&q=80', 'The story of American scientist J. Robert Oppenheimer and his role in the development of the atomic bomb.', 4.5, 'https://www.youtube.com/watch?v=uYPbbksJxIg', '11:00 AM, 02:45 PM, 06:30 PM, 10:00 PM', 'now_showing'),
    ('Dune: Part Two', 'Action / Adventure / Sci-Fi', 166, 450.00, 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?w=800&auto=format&fit=crop&q=80', 'Paul Atreides unites with Chani and the Fremen while seeking revenge against the conspirators who destroyed his family.', 4.4, 'https://www.youtube.com/watch?v=Way9Dexny3w', '10:00 AM, 01:30 PM, 05:00 PM, 08:30 PM', 'now_showing'),
    ('Spider-Man: Across the Spider-Verse', 'Animation / Action / Adventure', 140, 380.00, 'https://images.unsplash.com/photo-1635805737707-575885ab0820?w=800&auto=format&fit=crop&q=80', 'Miles Morales catapults across the Multiverse, where he encounters a team of Spider-People charged with protecting its very existence.', 4.4, 'https://www.youtube.com/watch?v=cqGjhVJWtEg', '11:30 AM, 03:00 PM, 06:15 PM, 09:15 PM', 'now_showing'),
    ('Interstellar Remastered', 'Adventure / Drama / Sci-Fi', 169, 420.00, 'https://images.unsplash.com/photo-1451187580459-43490279c0fa?w=800&auto=format&fit=crop&q=80', 'When Earth becomes uninhabitable in the future, a farmer and ex-NASA pilot is tasked to pilot a spacecraft to find a new planet.', 4.4, 'https://www.youtube.com/watch?v=zSWdZVtXT7E', '12:00 PM, 04:00 PM, 07:45 PM', 'now_showing')
    ");
}

?>