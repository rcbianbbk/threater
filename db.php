<?php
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
    $res = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    return $res && $res->num_rows > 0;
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
        header('Location: login.php?error=' . $error);
        exit();
    }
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
    role VARCHAR(30) NOT NULL DEFAULT 'member',
    is_verified TINYINT(1) DEFAULT 1,
    account_status VARCHAR(20) NOT NULL DEFAULT 'active',
    otp VARCHAR(10) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if (!columnExists($conn, 'users', 'account_status')) {
    $conn->query("ALTER TABLE users ADD COLUMN account_status VARCHAR(20) NOT NULL DEFAULT 'active' AFTER is_verified");
}
if (!columnExists($conn, 'users', 'role')) {
    $conn->query("ALTER TABLE users ADD COLUMN role VARCHAR(30) NOT NULL DEFAULT 'member' AFTER profile_image");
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

// Movies table
$conn->query("CREATE TABLE IF NOT EXISTS movies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    genre VARCHAR(100) NOT NULL,
    language VARCHAR(50) DEFAULT NULL,
    duration INT NOT NULL DEFAULT 120,
    release_date DATE DEFAULT NULL,
    description TEXT DEFAULT NULL,
    rating DECIMAL(2,1) DEFAULT 4.5,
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
    $conn->query("ALTER TABLE movies ADD COLUMN language VARCHAR(50) DEFAULT NULL AFTER genre");
}
if (!columnExists($conn, 'movies', 'release_date')) {
    $conn->query("ALTER TABLE movies ADD COLUMN release_date DATE DEFAULT NULL AFTER duration");
}
if (!columnExists($conn, 'movies', 'poster_image')) {
    $conn->query("ALTER TABLE movies ADD COLUMN poster_image VARCHAR(500) DEFAULT NULL AFTER price");
}
if (!columnExists($conn, 'movies', 'poster_url')) {
    $conn->query("ALTER TABLE movies ADD COLUMN poster_url VARCHAR(500) DEFAULT NULL AFTER show_times");
}
if (!columnExists($conn, 'movies', 'description')) {
    $conn->query("ALTER TABLE movies ADD COLUMN description TEXT DEFAULT NULL AFTER poster_image");
}
if (!columnExists($conn, 'movies', 'rating')) {
    $conn->query("ALTER TABLE movies ADD COLUMN rating DECIMAL(2,1) DEFAULT 4.5 AFTER description");
}
if (!columnExists($conn, 'movies', 'trailer_url')) {
    $conn->query("ALTER TABLE movies ADD COLUMN trailer_url VARCHAR(500) DEFAULT NULL AFTER rating");
}
if (!columnExists($conn, 'movies', 'show_times')) {
    $conn->query("ALTER TABLE movies ADD COLUMN show_times VARCHAR(255) DEFAULT '10:30 AM, 02:00 PM, 05:30 PM, 08:45 PM' AFTER trailer_url");
}
if (!columnExists($conn, 'movies', 'status')) {
    $conn->query("ALTER TABLE movies ADD COLUMN status VARCHAR(50) DEFAULT 'now_showing' AFTER trailer_url");
}

$status_column_result = $conn->query("SHOW COLUMNS FROM movies LIKE 'status'");
$status_column = $status_column_result ? $status_column_result->fetch_assoc() : null;
if ($status_column && strtolower($status_column['Type']) !== 'varchar(50)') {
    $conn->query("ALTER TABLE movies MODIFY COLUMN status VARCHAR(50) DEFAULT 'now_showing'");
}

if (columnExists($conn, 'movies', 'poster_image') && columnExists($conn, 'movies', 'poster_url')) {
    $conn->query("UPDATE movies SET poster_url = poster_image WHERE (poster_url IS NULL OR TRIM(poster_url) = '') AND poster_image IS NOT NULL AND TRIM(poster_image) != ''");
    $conn->query("UPDATE movies SET poster_image = poster_url WHERE (poster_image IS NULL OR TRIM(poster_image) = '') AND poster_url IS NOT NULL AND TRIM(poster_url) != ''");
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
    $conn->query("ALTER TABLE bookings ADD COLUMN status VARCHAR(30) NOT NULL DEFAULT 'Active' AFTER seat_number");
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

// Ensure default rich sample movies exist if database is fresh
$check_movies = $conn->query("SELECT COUNT(*) as cnt FROM movies");
if ($check_movies && $check_movies->fetch_assoc()['cnt'] == 0) {
    $conn->query("INSERT INTO movies (title, genre, duration, price, poster_image, description, rating, trailer_url, show_times, status) VALUES 
    ('Oppenheimer', 'Biography / Drama / History', 180, 400.00, 'https://images.unsplash.com/photo-1536440136628-849c177e76a1?w=800&auto=format&fit=crop&q=80', 'The story of American scientist J. Robert Oppenheimer and his role in the development of the atomic bomb.', 8.9, 'https://www.youtube.com/watch?v=uYPbbksJxIg', '11:00 AM, 02:45 PM, 06:30 PM, 10:00 PM', 'now_showing'),
    ('Dune: Part Two', 'Action / Adventure / Sci-Fi', 166, 450.00, 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?w=800&auto=format&fit=crop&q=80', 'Paul Atreides unites with Chani and the Fremen while seeking revenge against the conspirators who destroyed his family.', 8.8, 'https://www.youtube.com/watch?v=Way9Dexny3w', '10:00 AM, 01:30 PM, 05:00 PM, 08:30 PM', 'now_showing'),
    ('Spider-Man: Across the Spider-Verse', 'Animation / Action / Adventure', 140, 380.00, 'https://images.unsplash.com/photo-1635805737707-575885ab0820?w=800&auto=format&fit=crop&q=80', 'Miles Morales catapults across the Multiverse, where he encounters a team of Spider-People charged with protecting its very existence.', 8.7, 'https://www.youtube.com/watch?v=cqGjhVJWtEg', '11:30 AM, 03:00 PM, 06:15 PM, 09:15 PM', 'now_showing'),
    ('Interstellar Remastered', 'Adventure / Drama / Sci-Fi', 169, 420.00, 'https://images.unsplash.com/photo-1451187580459-43490279c0fa?w=800&auto=format&fit=crop&q=80', 'When Earth becomes uninhabitable in the future, a farmer and ex-NASA pilot is tasked to pilot a spacecraft to find a new planet.', 8.7, 'https://www.youtube.com/watch?v=zSWdZVtXT7E', '12:00 PM, 04:00 PM, 07:45 PM', 'now_showing')
    ");
}

$conn->query("
    UPDATE movies
    SET trailer_url = CONCAT(
        'https://www.youtube.com/results?search_query=',
        REPLACE(REPLACE(REPLACE(TRIM(title), '&', '%26'), ' ', '+'), ':', '%3A'),
        '+official+trailer'
    )
    WHERE trailer_url IS NULL OR TRIM(trailer_url) = ''
");
?>