<?php
require_once __DIR__ . '/app.php';
require_once THEATER_APP_ROOT . '/includes/session.php';
theaterConfigureSession();

// Local XAMPP defaults can be overridden with DB_HOST, DB_PORT, DB_NAME,
// DB_USER, and DB_PASS in production. Keep production credentials outside Git.
$localConfig = [];
$localConfigPath = __DIR__ . '/database.local.php';
if (is_file($localConfigPath)) {
    $loadedConfig = require $localConfigPath;
    if (!is_array($loadedConfig)) {
        throw new RuntimeException('config/database.local.php must return an array.');
    }
    $localConfig = $loadedConfig;
}

$requestHost = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
$parsedRequestHost = parse_url('http://' . $requestHost, PHP_URL_HOST);
$isLocalRequest = in_array(strtolower((string)$parsedRequestHost), ['localhost', '127.0.0.1', '::1'], true);
$setting = static function ($environmentKey, $configKey, $localDefault = null) use ($localConfig, $isLocalRequest) {
    $environmentValue = getenv($environmentKey);
    if ($environmentValue !== false && trim((string)$environmentValue) !== '') {
        return trim((string)$environmentValue);
    }
    if (array_key_exists($configKey, $localConfig)) {
        return $localConfig[$configKey];
    }
    return $isLocalRequest ? $localDefault : null;
};

$host = $setting('DB_HOST', 'host', '127.0.0.1');
$user = $setting('DB_USER', 'username', 'root');
$pass = $setting('DB_PASS', 'password', '');
$db = $setting('DB_NAME', 'database', 'theater_app');
$port = filter_var($setting('DB_PORT', 'port', '3306') ?? '3306', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 65535],
]);

if ($port === false) {
    throw new RuntimeException('DB_PORT must be a valid TCP port.');
}

if (!$isLocalRequest && (trim((string)$host) === '' || trim((string)$user) === ''
    || trim((string)$pass) === '' || trim((string)$db) === '')) {
    error_log('Database configuration is incomplete. Set DB_HOST, DB_NAME, DB_USER, and DB_PASS.');
    if (defined('THEATER_DATABASE_ERRORS_AS_EXCEPTIONS')) {
        throw new RuntimeException('Database configuration is incomplete.');
    }
    http_response_code(500);
    die("<div style='font-family:sans-serif; background:#0b0f19; color:#f87171; padding:30px; text-align:center; min-height:100vh;'>
        <h2>Database Configuration Required</h2>
        <p>Set DB_HOST, DB_NAME, DB_USER, and DB_PASS using the hosting environment or config/database.local.php.</p>
    </div>");
}

if (!class_exists('mysqli')) {
    error_log('Database connection failed: the MySQLi PHP extension is unavailable.');
    if (defined('THEATER_DATABASE_ERRORS_AS_EXCEPTIONS')) {
        throw new RuntimeException('The MySQLi PHP extension is unavailable.');
    }
    http_response_code(500);
    die("<div style='font-family:sans-serif; background:#0b0f19; color:#f87171; padding:30px; text-align:center; min-height:100vh;'>
        <h2>Database Connection Error</h2>
        <p>The MySQLi PHP extension is not enabled by the hosting provider.</p>
    </div>");
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = new mysqli($host, $user, $pass, $db, $port);
    $conn->set_charset('utf8mb4');
} catch (Throwable $exception) {
    error_log('Database connection failed: ' . $exception->getMessage());
    if (defined('THEATER_DATABASE_ERRORS_AS_EXCEPTIONS')) {
        throw new RuntimeException('Database connection failed.', 0, $exception);
    }
    http_response_code(500);
    die("<div style='font-family:sans-serif; background:#0b0f19; color:#f87171; padding:30px; text-align:center; min-height:100vh;'>
        <h2>Database Connection Error</h2>
        <p>Check that MySQL is running and DB_HOST, DB_NAME, DB_USER, and DB_PASS are configured correctly.</p>
    </div>");
}

function theaterIsLostDatabaseConnection(mysqli_sql_exception $exception) {
    return in_array((int)$exception->getCode(), [2006, 2013, 2055], true);
}

function theaterReconnectDatabase(&$conn, $host, $user, $pass, $db, $port) {
    if ($conn instanceof mysqli) {
        $conn->close();
    }

    try {
        $conn = new mysqli($host, $user, $pass, $db, $port);
        $conn->set_charset('utf8mb4');
    } catch (mysqli_sql_exception $exception) {
        error_log('Database reconnection failed: ' . $exception->getMessage());
        throw $exception;
    }
}

function theaterEnsureDatabaseConnection(&$conn, $host, $user, $pass, $db, $port) {
    try {
        if ($conn->ping()) {
            return;
        }
    } catch (mysqli_sql_exception $exception) {
        if (!theaterIsLostDatabaseConnection($exception)) {
            throw $exception;
        }
    }

    theaterReconnectDatabase($conn, $host, $user, $pass, $db, $port);
}

function theaterQueryWithReconnect(&$conn, $query, $host, $user, $pass, $db, $port) {
    try {
        return $conn->query($query);
    } catch (mysqli_sql_exception $exception) {
        if (!theaterIsLostDatabaseConnection($exception)) {
            throw $exception;
        }

        error_log('Database connection lost during idempotent user normalization; reconnecting: ' . $exception->getMessage());
        theaterReconnectDatabase($conn, $host, $user, $pass, $db, $port);
        return $conn->query($query);
    }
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

function theaterIsValidShowtime($showtime) {
    $showtime = strtoupper(trim((string)$showtime));
    foreach (['!g:i A', '!H:i'] as $format) {
        $candidate = DateTimeImmutable::createFromFormat($format, $showtime, new DateTimeZone('Asia/Kathmandu'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($candidate !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return true;
        }
    }

    return false;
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

function theaterDefaultSeatLayout() {
    $layout = [];
    foreach (range('A', 'H') as $row) {
        $layout[] = [
            'label' => in_array($row, ['D', 'E'], true) ? 'VIP' : 'Std',
            'row' => $row,
            'seats' => 12,
            'is_vip' => in_array($row, ['D', 'E'], true),
        ];
    }
    return $layout;
}

function theaterParseSeatLayout($seatLayout) {
    if ($seatLayout === null) {
        return theaterDefaultSeatLayout();
    }
    if (!is_string($seatLayout)) {
        throw new InvalidArgumentException('Seat layout must be configured as text.');
    }
    if (trim($seatLayout) === '') {
        throw new InvalidArgumentException('Enter the actual seat layout for this show.');
    }

    $rows = [];
    $seenRows = [];
    $capacity = 0;
    foreach (explode(',', $seatLayout) as $rowDefinition) {
        $rowDefinition = trim($rowDefinition);
        if (!preg_match('/\A([A-Z]):([1-9]|1[0-9]|2[0-4]):(standard|vip)\z/i', $rowDefinition, $matches)) {
            throw new InvalidArgumentException('Use seat layout rows like A:12:standard,D:10:vip.');
        }
        $row = strtoupper($matches[1]);
        $count = (int)$matches[2];
        $isVip = strtolower($matches[3]) === 'vip';
        if (isset($seenRows[$row])) {
            throw new InvalidArgumentException('Each seat row can appear only once.');
        }
        $seenRows[$row] = true;
        $capacity += $count;
        if ($capacity > 96) {
            throw new InvalidArgumentException('A show layout cannot exceed 96 seats.');
        }
        $rows[] = [
            'label' => $isVip ? 'VIP' : 'Std',
            'row' => $row,
            'seats' => $count,
            'is_vip' => $isVip,
        ];
    }
    if (!$rows) {
        throw new InvalidArgumentException('Configure at least one seat row.');
    }
    return $rows;
}

function theaterFormatSeatLayout($seatLayout) {
    $rows = is_array($seatLayout) ? $seatLayout : theaterParseSeatLayout($seatLayout);
    $definitions = [];
    foreach ($rows as $row) {
        $definitions[] = $row['row'] . ':' . (int)$row['seats'] . ':' . ($row['is_vip'] ? 'vip' : 'standard');
    }
    return implode(',', $definitions);
}

function theaterSeatLayoutCapacity($seatLayout) {
    $rows = is_array($seatLayout) ? $seatLayout : theaterParseSeatLayout($seatLayout);
    return array_sum(array_map(static function ($row) {
        return (int)$row['seats'];
    }, $rows));
}

function theaterGetMovieScreeningSchedule($conn, $movieId, $startDate) {
    if (!is_string($startDate) || trim($startDate) === '' || !theaterIsValidReleaseDate($startDate)) {
        throw new InvalidArgumentException('A valid screening start date is required.');
    }

    $windowStart = $startDate;
    $movieId = (int)$movieId;
    $schedule = [];
    $movieStmt = $conn->prepare('SELECT release_date, preorder_start_date, status FROM movies WHERE id = ? LIMIT 1');
    if (!$movieStmt) {
        throw new RuntimeException('Unable to load the movie booking window.');
    }
    $movieStmt->bind_param('i', $movieId);
    $movieStmt->execute();
    $movie = $movieStmt->get_result()->fetch_assoc();
    $movieStmt->close();
    if (!$movie) {
        return $schedule;
    }

    $today = (new DateTimeImmutable($windowStart, new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
    $releaseDate = trim((string)($movie['release_date'] ?? ''));
    $advanceOpenDate = trim((string)($movie['preorder_start_date'] ?? ''));
    if ($releaseDate !== '' && theaterIsValidReleaseDate($releaseDate)) {
        $release = new DateTimeImmutable($releaseDate, new DateTimeZone('Asia/Kathmandu'));
        $advanceOpenDate = $release->modify('-7 days')->format('Y-m-d');
    }
    if ($advanceOpenDate !== '' && $today < $advanceOpenDate) {
        return $schedule;
    }

    $stmt = $conn->prepare("SELECT show_id, DATE_FORMAT(show_time, '%h:%i %p') AS show_time, show_date,
            ticket_price, screen_name, seat_layout, advance_booking_enabled,
            booking_open_date, booking_close_date
        FROM shows
        WHERE movie_id = ? AND show_date >= ?
          AND LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'scheduled')
        ORDER BY show_date ASC, show_time ASC");
    if (!$stmt) {
        throw new RuntimeException('Unable to load published screening dates.');
    }
    $stmt->bind_param('is', $movieId, $windowStart);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($show = $result->fetch_assoc()) {
        if (!theaterShowIsWithinBookingWindow(
            $show['show_date'],
            $show['advance_booking_enabled'],
            $show['booking_open_date'],
            $show['booking_close_date'],
            new DateTimeImmutable($today, new DateTimeZone('Asia/Kathmandu'))
        )) {
            continue;
        }
        $showTime = trim((string)$show['show_time']);
        $price = (float)$show['ticket_price'];
        $screenName = trim((string)($show['screen_name'] ?? ''));
        if (!theaterIsValidShowtime($showTime) || $price <= 0
            || $screenName === '' || trim((string)($show['seat_layout'] ?? '')) === '') {
            continue;
        }
        try {
            $seatLayout = theaterParseSeatLayout($show['seat_layout']);
        } catch (InvalidArgumentException $exception) {
            error_log('Ignoring show with invalid seat layout, show id ' . (int)$show['show_id'] . ': ' . $exception->getMessage());
            continue;
        }
        $date = (string)$show['show_date'];
        $schedule[$date][$showTime] = [
            'price' => $price,
            'screen_name' => $screenName,
            'seat_layout' => $seatLayout,
        ];
    }
    $stmt->close();
    return $schedule;
}

function theaterGetNextAdvanceScreeningDate($conn, $movieId) {
    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
    $stmt = $conn->prepare("SELECT show_date, booking_open_date
        FROM shows
        WHERE movie_id = ? AND show_date > ?
          AND advance_booking_enabled = 1
          AND LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'scheduled')
          AND (booking_open_date IS NULL OR booking_open_date <= ?)
          AND ticket_price > 0
        ORDER BY show_date, show_time
        LIMIT 1");
    if (!$stmt) {
        throw new RuntimeException('Unable to check upcoming advance screenings.');
    }
    $movieId = (int)$movieId;
    $stmt->bind_param('iss', $movieId, $today, $today);
    $stmt->execute();
    $show = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $show ?: null;
}

function theaterGetScreeningSeatCounts($conn, $movieId, $showDate) {
    $availability = theaterGetSeatStatesForShowDate($conn, (int)$movieId, (string)$showDate);
    $seatsByTime = [];
    foreach ($availability as $state => $stateSeatsByTime) {
        foreach ($stateSeatsByTime as $time => $seats) {
            foreach (array_keys($seats) as $seat) {
                $seatsByTime[$time][$seat] = true;
            }
        }
    }
    $counts = [];
    foreach ($seatsByTime as $time => $seats) {
        $counts[$time] = count($seats);
    }
    return $counts;
}

function theaterGetSeatStatesForShowDate($conn, $movieId, $showDate) {
    theaterExpirePendingBookings($conn, (int)$movieId);
    $stmt = $conn->prepare("SELECT show_time, seat_number, payment_status FROM bookings
        WHERE movie_id = ? AND COALESCE(show_date, DATE(booking_date)) = ?
          AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled', 'expired')
          AND LOWER(TRIM(COALESCE(payment_status, ''))) IN ('success', 'verified', 'pending')
          AND (LOWER(TRIM(COALESCE(payment_status, ''))) <> 'pending'
               OR booking_date > DATE_SUB(NOW(), INTERVAL 15 MINUTE))");
    if (!$stmt) {
        throw new RuntimeException('Unable to check screening seat availability.');
    }
    $movieId = (int)$movieId;
    $showDate = (string)$showDate;
    $stmt->bind_param('is', $movieId, $showDate);
    $stmt->execute();
    $result = $stmt->get_result();
    $seatsByState = ['booked' => [], 'reserved' => []];
    while ($booking = $result->fetch_assoc()) {
        $timeKey = strtolower(theaterFormatShowtime($booking['show_time']));
        $state = strtolower(trim((string)$booking['payment_status'])) === 'pending' ? 'reserved' : 'booked';
        foreach (explode(',', (string)$booking['seat_number']) as $seat) {
            $seat = trim($seat);
            if ($timeKey !== '' && $seat !== '') {
                $seatsByState[$state][$timeKey][$seat] = true;
            }
        }
    }
    $stmt->close();
    return $seatsByState;
}

function theaterGetSeatStatesForShow($conn, $movieId, $showDate, $showTime) {
    $seatStates = theaterGetSeatStatesForShowDate($conn, $movieId, $showDate);
    $timeKey = strtolower(theaterFormatShowtime($showTime));
    return [
        'booked' => array_keys($seatStates['booked'][$timeKey] ?? []),
        'reserved' => array_keys($seatStates['reserved'][$timeKey] ?? []),
    ];
}

function theaterGetBookedSeatsForShow($conn, $movieId, $showDate, $showTime) {
    $seatStates = theaterGetSeatStatesForShow($conn, $movieId, $showDate, $showTime);
    return array_values(array_unique(array_merge($seatStates['booked'], $seatStates['reserved'])));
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
    if (in_array($status, ['past', 'previous', 'previous_movie', 'archived', 'expired'], true)) {
        return true;
    }
    if (in_array($status, ['now_showing', 'now showing', 'active'], true)) {
        return false;
    }
    return $release_date !== '' && $release_date < $today;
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
            && is_file(THEATER_APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative_path))) {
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

    $directory = THEATER_APP_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'posters';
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

function theaterLockScreeningSeats($conn, $movieId, $showDate, $showTime, $requestedSeats, $excludeBookingId = null) {
    $movieId = (int)$movieId;
    if ($excludeBookingId === null && !theaterShowIsWithinBookingWindow($showDate, true, null, null)) {
        return ['exists' => false, 'conflicts' => []];
    }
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

    $showStmt = $conn->prepare("SELECT show_id, show_date, advance_booking_enabled, booking_open_date, booking_close_date FROM shows
        WHERE movie_id = ? AND show_date = ?
          AND TIME_FORMAT(show_time, '%l:%i %p') = ?
          AND LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'scheduled')
        LIMIT 1 FOR UPDATE");
    if (!$showStmt) {
        throw new RuntimeException('Unable to lock the selected showtime.');
    }
    $formattedShowTime = theaterFormatShowtime($showTime);
    $showStmt->bind_param('iss', $movieId, $showDate, $formattedShowTime);
    $showStmt->execute();
    $lockedShow = $showStmt->get_result()->fetch_assoc();
    $showStmt->close();
    $showId = (int)($lockedShow['show_id'] ?? 0);
    if ($showId < 1) {
        return ['exists' => false, 'conflicts' => []];
    }
    if ($excludeBookingId === null && !theaterShowIsWithinBookingWindow(
            $lockedShow['show_date'],
            $lockedShow['advance_booking_enabled'],
            $lockedShow['booking_open_date'],
            $lockedShow['booking_close_date']
        )) {
        return ['exists' => false, 'conflicts' => []];
    }

    theaterExpirePendingBookings($conn, $movieId);
    $excludeSql = $excludeBookingId === null ? '' : ' AND id <> ?';
    $bookings = $conn->prepare("SELECT id, show_time, seat_number FROM bookings
        WHERE movie_id = ? AND COALESCE(show_date, DATE(booking_date)) = ?
          AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled', 'expired', 'completed')
          AND LOWER(TRIM(COALESCE(payment_status, ''))) IN ('success', 'verified', 'pending')
          AND (LOWER(TRIM(COALESCE(payment_status, ''))) <> 'pending'
               OR booking_date > DATE_SUB(NOW(), INTERVAL 15 MINUTE))" . $excludeSql . "
        FOR UPDATE");
    if (!$bookings) {
        throw new RuntimeException('Unable to check current screening availability.');
    }
    if ($excludeBookingId === null) {
        $bookings->bind_param('is', $movieId, $showDate);
    } else {
        $excludeBookingId = (int)$excludeBookingId;
        $bookings->bind_param('isi', $movieId, $showDate, $excludeBookingId);
    }
    $bookings->execute();
    $result = $bookings->get_result();
    $bookedSeats = [];
    $reservation = $conn->prepare('INSERT IGNORE INTO booking_seat_reservations (show_id, booking_id, seat_number) VALUES (?, ?, ?)');
    if (!$reservation) {
        throw new RuntimeException('Unable to prepare the existing seat reservation.');
    }
    while ($row = $result->fetch_assoc()) {
        if (strtolower(theaterFormatShowtime($row['show_time'])) !== strtolower(theaterFormatShowtime($showTime))) {
            continue;
        }
        foreach (explode(',', (string)$row['seat_number']) as $seat) {
            $seat = trim($seat);
            if ($seat !== '') {
                $bookedSeats[$seat] = true;
                $existingBookingId = (int)$row['id'];
                $reservation->bind_param('iis', $showId, $existingBookingId, $seat);
                $reservation->execute();
            }
        }
    }
    $reservation->close();
    $bookings->close();

    $reservationSql = 'SELECT seat_number FROM booking_seat_reservations WHERE show_id = ?';
    if ($excludeBookingId !== null) {
        $reservationSql .= ' AND booking_id <> ?';
    }
    $reservationSql .= ' FOR UPDATE';
    $reservations = $conn->prepare($reservationSql);
    if (!$reservations) {
        throw new RuntimeException('Unable to check unique seat reservations.');
    }
    if ($excludeBookingId === null) {
        $reservations->bind_param('i', $showId);
    } else {
        $reservations->bind_param('ii', $showId, $excludeBookingId);
    }
    $reservations->execute();
    $reservationResult = $reservations->get_result();
    while ($reservation = $reservationResult->fetch_assoc()) {
        $bookedSeats[trim((string)$reservation['seat_number'])] = true;
    }
    $reservations->close();

    $conflicts = [];
    foreach ($requestedSeats as $seat) {
        $seat = trim((string)$seat);
        if ($seat !== '' && isset($bookedSeats[$seat])) {
            $conflicts[] = $seat;
        }
    }
    return ['exists' => true, 'show_id' => $showId, 'conflicts' => $conflicts];
}

function theaterReserveBookingSeats($conn, $showId, $bookingId, $seats) {
    $showId = (int)$showId;
    $bookingId = (int)$bookingId;
    if ($showId < 1 || $bookingId < 1 || !$seats) {
        throw new InvalidArgumentException('A showtime, booking, and seat selection are required.');
    }

    $stmt = $conn->prepare('INSERT INTO booking_seat_reservations (show_id, booking_id, seat_number) VALUES (?, ?, ?)');
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare the seat reservation.');
    }
    try {
        foreach ($seats as $seat) {
            $seat = trim((string)$seat);
            $stmt->bind_param('iis', $showId, $bookingId, $seat);
            $stmt->execute();
        }
    } catch (mysqli_sql_exception $exception) {
        if ((int)$exception->getCode() === 1062) {
            throw new DomainException('One or more selected seats have just been booked. Please choose other seats.');
        }
        throw $exception;
    } finally {
        $stmt->close();
    }
}

function theaterReleaseBookingSeatReservations($conn, $bookingId = null) {
    if ($bookingId === null) {
        $conn->query("DELETE reservation FROM booking_seat_reservations reservation
            JOIN bookings booking ON booking.id = reservation.booking_id
            WHERE LOWER(TRIM(COALESCE(booking.status, ''))) IN ('cancelled', 'canceled', 'expired')
               OR LOWER(TRIM(COALESCE(booking.payment_status, ''))) IN ('failed', 'cancelled', 'canceled', 'refund', 'refunded', 'expired')");
        return;
    }

    $bookingId = (int)$bookingId;
    $stmt = $conn->prepare('DELETE FROM booking_seat_reservations WHERE booking_id = ?');
    if (!$stmt) {
        throw new RuntimeException('Unable to release unavailable seats.');
    }
    $stmt->bind_param('i', $bookingId);
    $stmt->execute();
    $stmt->close();
}

function theaterExpirePendingBookings($conn, $movieId = null) {
    if ($movieId === null) {
        $stmt = $conn->prepare("UPDATE bookings SET status = 'Expired'
            WHERE LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'pending')
              AND LOWER(TRIM(COALESCE(payment_status, ''))) = 'pending'
              AND booking_date <= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
    } else {
        $stmt = $conn->prepare("UPDATE bookings SET status = 'Expired'
            WHERE movie_id = ?
              AND LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'pending')
              AND LOWER(TRIM(COALESCE(payment_status, ''))) = 'pending'
              AND booking_date <= DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
        $movieId = (int)$movieId;
        $stmt->bind_param('i', $movieId);
    }
    $stmt->execute();
    $stmt->close();
    theaterReleaseBookingSeatReservations($conn);
}

function theaterParseSeatSelection($rawSeats, $seatLayout = null) {
    if (!is_string($rawSeats) || trim($rawSeats) === '') {
        return null;
    }

    try {
        $layout = is_array($seatLayout) ? $seatLayout : theaterParseSeatLayout($seatLayout);
    } catch (InvalidArgumentException $exception) {
        return null;
    }
    $allowedSeats = [];
    foreach ($layout as $row) {
        if (!isset($row['row'], $row['seats'])) {
            return null;
        }
        for ($number = 1; $number <= (int)$row['seats']; $number++) {
            $allowedSeats[$row['row'] . $number] = true;
        }
    }

    $seats = array_map('trim', explode(',', $rawSeats));
    if (count($seats) > count($allowedSeats)) {
        return null;
    }

    $seen = [];
    foreach ($seats as $seat) {
        if (!isset($allowedSeats[$seat]) || isset($seen[$seat])) {
            return null;
        }
        $seen[$seat] = true;
    }

    return $seats;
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

function theaterGetRollingBookingWindow($now = null) {
    $timezone = new DateTimeZone('Asia/Kathmandu');
    $now = $now instanceof DateTimeImmutable ? $now->setTimezone($timezone) : new DateTimeImmutable('now', $timezone);
    $today = $now->format('Y-m-d');
    return [
        'start' => $today,
        'end' => $now->modify('+6 days')->format('Y-m-d'),
    ];
}

function theaterShowIsWithinBookingWindow($showDate, $advanceBookingEnabled, $bookingOpenDate = null, $bookingCloseDate = null, $now = null) {
    $timezone = new DateTimeZone('Asia/Kathmandu');
    $now = $now instanceof DateTimeImmutable ? $now->setTimezone($timezone) : new DateTimeImmutable('now', $timezone);
    $window = theaterGetRollingBookingWindow($now);
    $showDate = (string)$showDate;
    if ($showDate === '' || !theaterIsValidReleaseDate($showDate)
        || $showDate < $window['start']
        || ($showDate > $window['end'] && !(bool)$advanceBookingEnabled)) {
        return false;
    }

    $bookingToday = $window['start'];
    if ($bookingOpenDate !== null && $bookingOpenDate !== '') {
        if (!theaterIsValidReleaseDate($bookingOpenDate)
            || $bookingOpenDate > $showDate
            || $bookingToday < $bookingOpenDate) {
            return false;
        }
    }
    if ($bookingCloseDate !== null && $bookingCloseDate !== '') {
        if (!theaterIsValidReleaseDate($bookingCloseDate)
            || $bookingCloseDate < $showDate
            || $bookingToday > $bookingCloseDate
            || ($bookingOpenDate !== null && $bookingOpenDate !== '' && $bookingOpenDate > $bookingCloseDate)) {
            return false;
        }
    }
    return true;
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
theaterEnsureDatabaseConnection($conn, $host, $user, $pass, $db, $port);
theaterQueryWithReconnect($conn, "UPDATE users SET account_status = 'active' WHERE account_status IS NULL OR TRIM(account_status) = ''", $host, $user, $pass, $db, $port);
theaterQueryWithReconnect($conn, "UPDATE users SET account_status = LOWER(TRIM(account_status)) WHERE LOWER(TRIM(account_status)) IN ('active', 'suspended') AND BINARY account_status <> BINARY LOWER(TRIM(account_status))", $host, $user, $pass, $db, $port);
theaterQueryWithReconnect($conn, "UPDATE users SET account_status = 'active' WHERE LOWER(TRIM(account_status)) NOT IN ('active', 'suspended')", $host, $user, $pass, $db, $port);
theaterQueryWithReconnect($conn, "UPDATE users SET role = LOWER(TRIM(role)) WHERE LOWER(TRIM(role)) IN ('member', 'admin') AND BINARY role <> BINARY LOWER(TRIM(role))", $host, $user, $pass, $db, $port);
theaterQueryWithReconnect($conn, "UPDATE users SET role = 'member' WHERE role IS NULL OR TRIM(role) = '' OR LOWER(TRIM(role)) NOT IN ('member', 'admin')", $host, $user, $pass, $db, $port);
if (columnExists($conn, 'users', 'is_admin')) {
    theaterQueryWithReconnect($conn, "UPDATE users SET role = 'admin' WHERE is_admin = 1", $host, $user, $pass, $db, $port);
}
$admin_users_table = $conn->query("SHOW TABLES LIKE 'admins'");
if ($admin_users_table && $admin_users_table->num_rows > 0 && columnExists($conn, 'admins', 'user_id')) {
    theaterQueryWithReconnect($conn, "UPDATE users u JOIN admins a ON a.user_id = u.id SET u.role = 'admin' WHERE a.user_id IS NOT NULL", $host, $user, $pass, $db, $port);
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
if (!columnExists($conn, 'movies', 'director')) {
    $conn->query("ALTER TABLE movies ADD COLUMN director VARCHAR(150) DEFAULT NULL");
}
if (!columnExists($conn, 'movies', 'cast_members')) {
    $conn->query("ALTER TABLE movies ADD COLUMN cast_members TEXT DEFAULT NULL");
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

$conn->query("CREATE TABLE IF NOT EXISTS shows (
    show_id INT AUTO_INCREMENT PRIMARY KEY,
    movie_id INT NOT NULL,
    screen_name VARCHAR(100) DEFAULT '4K Laser & Dolby Atmos',
    show_date DATE NOT NULL,
    show_time TIME NOT NULL,
    ticket_price DECIMAL(10,2) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'Active',
    UNIQUE KEY uq_shows_movie_date_time (movie_id, show_date, show_time),
    INDEX idx_shows_movie_date_status (movie_id, show_date, status),
    CONSTRAINT fk_movie_show FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if (!columnExists($conn, 'shows', 'screen_name')) {
    $conn->query("ALTER TABLE shows ADD COLUMN screen_name VARCHAR(100) DEFAULT 'Screen 1'");
}
if (!columnExists($conn, 'shows', 'seat_layout')) {
    $conn->query("ALTER TABLE shows ADD COLUMN seat_layout TEXT DEFAULT NULL");
}
if (!columnExists($conn, 'shows', 'advance_booking_enabled')) {
    $conn->query("ALTER TABLE shows ADD COLUMN advance_booking_enabled TINYINT(1) NOT NULL DEFAULT 1");
}
if (!columnExists($conn, 'shows', 'booking_open_date')) {
    $conn->query("ALTER TABLE shows ADD COLUMN booking_open_date DATE DEFAULT NULL");
}
if (!columnExists($conn, 'shows', 'booking_close_date')) {
    $conn->query("ALTER TABLE shows ADD COLUMN booking_close_date DATE DEFAULT NULL");
}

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
if (!columnExists($conn, 'bookings', 'seat_number')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN seat_number VARCHAR(2000) DEFAULT NULL");
}
$conn->query("UPDATE bookings SET show_date = DATE(booking_date) WHERE show_date IS NULL");
if (!columnExists($conn, 'bookings', 'cancelled_at')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN cancelled_at DATETIME NULL");
}
if (!columnExists($conn, 'bookings', 'archived_at')) {
    $conn->query("ALTER TABLE bookings ADD COLUMN archived_at DATETIME NULL");
}
$conn->query("CREATE TABLE IF NOT EXISTS booking_archive LIKE bookings");
foreach (['payment_screenshot' => 'VARCHAR(500) DEFAULT NULL', 'show_date' => 'DATE DEFAULT NULL', 'cancelled_at' => 'DATETIME NULL', 'archived_at' => 'DATETIME NULL'] as $archive_column => $archive_definition) {
    if (!columnExists($conn, 'booking_archive', $archive_column)) {
        $conn->query("ALTER TABLE booking_archive ADD COLUMN {$archive_column} {$archive_definition}");
    }
}
foreach (['bookings', 'booking_archive'] as $booking_table) {
    $seatLength = $conn->query("SELECT CHARACTER_MAXIMUM_LENGTH
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$booking_table}' AND COLUMN_NAME = 'seat_number'")
        ->fetch_assoc();
    if ($seatLength && (int)$seatLength['CHARACTER_MAXIMUM_LENGTH'] < 2000) {
        $conn->query("ALTER TABLE {$booking_table} MODIFY seat_number VARCHAR(2000) DEFAULT NULL");
    }
}
$conn->query("CREATE TABLE IF NOT EXISTS booking_seat_reservations (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    show_id INT NOT NULL,
    booking_id INT NOT NULL,
    seat_number VARCHAR(10) NOT NULL,
    UNIQUE KEY uq_show_seat (show_id, seat_number),
    INDEX idx_booking_seat_reservations_booking (booking_id),
    CONSTRAINT fk_booking_seat_reservations_show FOREIGN KEY (show_id) REFERENCES shows(show_id) ON DELETE CASCADE,
    CONSTRAINT fk_booking_seat_reservations_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure default rich sample movies exist if database is fresh
$check_movies = $conn->query("SELECT COUNT(*) as cnt FROM movies");
if ($check_movies && $check_movies->fetch_assoc()['cnt'] == 0) {
    $conn->query("INSERT INTO movies (title, genre, language, duration, release_date, price, poster_url, poster_image, description, rating, show_times, status, trailer_url) VALUES
    ('Batulo Jun', 'Romance / Drama', 'Nepali', 154, '2026-11-12', 350.00, 'uploads/posters/batulo-jun.jpg', 'uploads/posters/batulo-jun.jpg', 'A Nepali romantic drama directed by Bhuwan K.C. and starring Anmol K.C., Princy Khatiwada, and Garima Panta.', 4.1, '10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM', 'now_showing', 'https://www.youtube.com/watch?v=1HKKPAe-V2k'),
    ('Ramayan', 'Epic / Fantasy / Drama', 'Hindi', 195, '2026-11-05', 450.00, 'uploads/posters/ramayan-poster.jpg', 'uploads/posters/ramayan-poster.jpg', 'A sweeping mythological epic retelling the journey of Rama, Sita, Lakshmana, and their fight against Ravana.', 4.4, '10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM', 'now_showing', 'https://www.youtube.com/watch?v=1zip1rNaNYs'),
    ('Avengers: Doomsday', 'Action / Sci-Fi / Adventure', 'English', 150, '2026-12-18', 500.00, 'uploads/posters/avengers-doomsday.jpg', 'uploads/posters/avengers-doomsday.jpg', 'Earth heroes unite against a new threat to the multiverse.', 4.0, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'coming_soon', 'https://www.youtube.com/watch?v=Wb8Tq_HD4E8'),
    ('Dune: Part Three', 'Sci-Fi / Adventure / Drama', 'English', 165, '2026-12-18', 500.00, 'uploads/posters/dune-part-three.jpg', 'uploads/posters/dune-part-three.jpg', 'The next chapter of a sweeping science-fiction saga on Arrakis.', 4.1, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'coming_soon', 'https://www.youtube.com/watch?v=uJqaGLmZpGo'),
    ('The Angry Birds Movie 3', 'Animation / Comedy / Family', 'English', 100, '2026-12-23', 350.00, 'uploads/posters/angry-birds-movie-3.jpg', 'uploads/posters/angry-birds-movie-3.jpg', 'Red, Chuck, and the flock return for another animated adventure.', 3.5, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'coming_soon', 'https://www.youtube.com/watch?v=FjYzudbOzlY'),
    ('Jumanji: Open World', 'Action / Adventure / Comedy', 'English', 125, '2026-12-25', 400.00, 'uploads/posters/jumanji-open-world.jpg', 'uploads/posters/jumanji-open-world.jpg', 'A new game draws its players into an unpredictable world.', 3.6, '11:00 AM, 02:30 PM, 06:00 PM, 09:00 PM', 'coming_soon', 'https://www.youtube.com/watch?v=zhApeaHMvfs')
    ");
}

?>