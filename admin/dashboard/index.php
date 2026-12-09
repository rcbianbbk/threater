<?php
$page_title = "Admin Dashboard | Cine Premiere Pro";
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

$msg = "";
$err = "";
$theater_capacity = 100; // total seats per show (change to match your seat map)
$csrf_token = $_SESSION['admin_csrf_token'] ?? '';
if (!is_string($csrf_token) || strlen($csrf_token) !== 64) {
    $csrf_token = bin2hex(random_bytes(32));
    $_SESSION['admin_csrf_token'] = $csrf_token;
}

$allowed_tabs = ['overviewTab', 'usersTab', 'moviesTab', 'bookingsTab', 'archiveTab', 'ticketsTab', 'reviewsTab', 'reportsTab'];
$active_tab = $_GET['tab'] ?? 'overviewTab';
if (!in_array($active_tab, $allowed_tabs, true)) {
    $active_tab = 'overviewTab';
}

if (isset($_SESSION['admin_flash']) && is_array($_SESSION['admin_flash'])) {
    $flash = $_SESSION['admin_flash'];
    $msg = ($flash['type'] ?? '') === 'success' ? (string)($flash['message'] ?? '') : '';
    $err = ($flash['type'] ?? '') === 'error' ? (string)($flash['message'] ?? '') : '';
    unset($_SESSION['admin_flash']);
}

$submitted_csrf_token = $_POST['csrf_token'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && (!is_string($submitted_csrf_token) || !hash_equals($csrf_token, $submitted_csrf_token))) {
    http_response_code(403);
    exit('Your session expired or this request could not be verified. Reload the page and try again.');
}

/* ---------- Archive, preorder, and expired-screening migrations ---------- */
$migration_transaction_started = false;
try {
    if (!columnExists($conn, 'bookings', 'show_date')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN show_date DATE NULL");
        $conn->query("UPDATE bookings SET show_date = DATE(booking_date) WHERE show_date IS NULL");
    }
    if (!columnExists($conn, 'bookings', 'cancelled_at')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN cancelled_at DATETIME NULL");
    }
    if (!columnExists($conn, 'bookings', 'archived_at')) {
        $conn->query("ALTER TABLE bookings ADD COLUMN archived_at DATETIME NULL");
    }
    if (!columnExists($conn, 'movies', 'preorder_start_date')) {
          $conn->query("ALTER TABLE movies ADD COLUMN preorder_start_date DATE NULL");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS booking_archive LIKE bookings");

    // Move previously flagged tickets out of the active bookings table.
    $conn->query("UPDATE bookings
        SET cancelled_at = COALESCE(cancelled_at, NOW()), archived_at = NOW()
        WHERE archived_at IS NULL
          AND (LOWER(TRIM(COALESCE(status, ''))) IN ('cancelled', 'canceled')
               OR LOWER(TRIM(COALESCE(payment_status, ''))) IN ('refund', 'refunded'))");

    $conn->begin_transaction();
    $migration_transaction_started = true;
    $conn->query("INSERT IGNORE INTO booking_archive
        (id, user_id, movie_id, seat_number, status, show_time, total_amount, payment_method, payment_status,
         transaction_id, ticket_code, booking_date, payment_screenshot, show_date, cancelled_at, archived_at)
        SELECT id, user_id, movie_id, seat_number, status, show_time, total_amount, payment_method, payment_status,
               transaction_id, ticket_code, booking_date, payment_screenshot, show_date, cancelled_at, archived_at
        FROM bookings WHERE archived_at IS NOT NULL");
    $conn->query("DELETE FROM bookings WHERE archived_at IS NOT NULL");
    $conn->commit();
    $migration_transaction_started = false;

    $theater_timezone = new DateTimeZone('Asia/Kathmandu');
    $theater_now = new DateTimeImmutable('now', $theater_timezone);
    $today_date = $theater_now->format('Y-m-d');
    $expired_stmt = $conn->prepare("
          SELECT id, COALESCE(show_date, DATE(booking_date)) AS effective_show_date, show_time
          FROM bookings
          WHERE archived_at IS NULL
            AND COALESCE(show_date, DATE(booking_date)) <= ?
    ");
    $expired_stmt->bind_param('s', $today_date);
    $expired_stmt->execute();
    $expired_candidates = $expired_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $expired_stmt->close();

    $expired_booking_ids = [];
    foreach ($expired_candidates as $candidate) {
          $show_date = (string)$candidate['effective_show_date'];
          if ($show_date < $today_date
              || ($show_date === $today_date && theaterShowtimeHasPassed($candidate['show_time'] ?? '', $theater_now) === true)) {
              $expired_booking_ids[] = (int)$candidate['id'];
          }
    }

    if ($expired_booking_ids) {
          $conn->begin_transaction();
          $migration_transaction_started = true;
          $expire_stmt = $conn->prepare("UPDATE bookings SET status = 'Expired', archived_at = NOW() WHERE id = ?");
          $archive_expired_stmt = $conn->prepare("INSERT IGNORE INTO booking_archive
              (id, user_id, movie_id, seat_number, status, show_time, total_amount, payment_method, payment_status,
               transaction_id, ticket_code, booking_date, payment_screenshot, show_date, cancelled_at, archived_at)
              SELECT id, user_id, movie_id, seat_number, status, show_time, total_amount, payment_method, payment_status,
                     transaction_id, ticket_code, booking_date, payment_screenshot, show_date, cancelled_at, archived_at
              FROM bookings WHERE id = ?");
          $delete_expired_stmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
          foreach ($expired_booking_ids as $expired_booking_id) {
              $expire_stmt->bind_param('i', $expired_booking_id);
              $expire_stmt->execute();
              $archive_expired_stmt->bind_param('i', $expired_booking_id);
              $archive_expired_stmt->execute();
              $delete_expired_stmt->bind_param('i', $expired_booking_id);
              $delete_expired_stmt->execute();
              if ($delete_expired_stmt->affected_rows !== 1) {
                  throw new RuntimeException('An expired booking could not be released.');
              }
          }
          $conn->commit();
          $migration_transaction_started = false;
    }
} catch (Throwable $migration_error) {
    if ($migration_transaction_started) {
          $conn->rollback();
    }
    error_log('Dashboard migration failed: ' . $migration_error->getMessage());
    http_response_code(500);
    exit('Dashboard data could not be prepared. Please check the server logs and try again.');
}

$protected_admin_user_ids = [];
$admin_actor = trim((string)($_SESSION['admin_user'] ?? $_SESSION['admin'] ?? 'Administrator'));
foreach (['admin_user_id', 'user_id'] as $session_user_key) {
    $session_user_id = filter_var($_SESSION[$session_user_key] ?? null, FILTER_VALIDATE_INT);
    if ($session_user_id !== false && $session_user_id > 0) {
        $protected_admin_user_ids[] = (int)$session_user_id;
    }
}
$admin_table_result = $conn->query("SHOW TABLES LIKE 'admins'");
if ($admin_table_result && $admin_table_result->num_rows > 0 && columnExists($conn, 'admins', 'user_id')) {
    $admin_user_result = $conn->query("SELECT user_id FROM admins WHERE user_id IS NOT NULL");
    if ($admin_user_result) {
        while ($admin_row = $admin_user_result->fetch_assoc()) {
            $protected_admin_user_ids[] = (int)$admin_row['user_id'];
        }
    }
}

function isProtectedCustomerAccount($user, $protected_admin_user_ids) {
    $role = strtolower(trim((string)($user['role'] ?? '')));
    $active_admin_identity = strtolower(trim((string)($_SESSION['admin_email'] ?? $_SESSION['admin_user'] ?? $_SESSION['admin'] ?? '')));
    $identity_matches_admin = $active_admin_identity !== ''
        && in_array($active_admin_identity, [
            strtolower((string)($user['email'] ?? '')),
            strtolower((string)($user['username'] ?? '')),
            strtolower((string)($user['name'] ?? '')),
        ], true);

    return !empty($user['is_admin'])
        || in_array($role, ['admin', 'super_admin', 'administrator'], true)
        || in_array((int)$user['id'], $protected_admin_user_ids, true)
        || $identity_matches_admin;
}

function redirectAdminWithFlash($tab, $type, $message) {
    $_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
    theaterRedirect('dashboard.php?tab=' . rawurlencode($tab));
}

function countSeats($seat_string) {
    $seat_string = trim((string)$seat_string);
    return $seat_string === '' ? 0 : substr_count($seat_string, ',') + 1;
}

/* ---------- Customer: create ---------- */
if (isset($_POST['create_user'])) {
    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $role = strtolower(trim((string)($_POST['role'] ?? 'member')));
    $password = (string)($_POST['password'] ?? '');

    if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 100 || strlen($phone) > 20 || !in_array($role, ['member', 'admin'], true)
        || strlen($password) < 8) {
        redirectAdminWithFlash('usersTab', 'error', 'Enter valid account details and a password of at least 8 characters.');
    }

    $transaction_started = false;
    try {
        $conn->begin_transaction();
        $transaction_started = true;
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $username = theaterGenerateUsername($conn, $email);
        $create_stmt = $conn->prepare("INSERT INTO users (name, username, email, phone, password, role, is_verified, account_status, is_suspended) VALUES (?, ?, ?, ?, ?, ?, 1, 'active', 0)");
        $create_stmt->bind_param("ssssss", $name, $username, $email, $phone, $password_hash, $role);
        $create_stmt->execute();
        theaterLogAdminAction($conn, $admin_actor, 'create_customer', (int)$create_stmt->insert_id, $name, $email, 'role=' . $role);
        $conn->commit();
        $transaction_started = false;
        redirectAdminWithFlash('usersTab', 'success', 'Customer account created successfully.');
    } catch (mysqli_sql_exception $exception) {
        if ($transaction_started) {
            $conn->rollback();
        }
        error_log('Admin customer creation failed: ' . $exception->getMessage());
        $message = (int)$exception->getCode() === 1062
            ? 'An account already uses that email address.'
            : 'Unable to create this account. Please try again.';
        redirectAdminWithFlash('usersTab', 'error', $message);
    }
}

/* ---------- Customer: update ---------- */
if (isset($_POST['update_user'])) {
    $user_id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $username = trim((string)($_POST['username'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $role = strtolower(trim((string)($_POST['role'] ?? 'member')));
    $is_verified = filter_var($_POST['is_verified'] ?? null, FILTER_VALIDATE_INT);
    $account_status = strtolower(trim((string)($_POST['account_status'] ?? '')));

    if ($user_id === false || $user_id < 1 || $name === '' || strlen($name) > 100
        || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100
        || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)
        || strlen($phone) > 20 || !in_array($role, ['member', 'admin'], true)
        || !in_array($is_verified, [0, 1], true)
        || !in_array($account_status, ['active', 'suspended'], true)) {
        redirectAdminWithFlash('usersTab', 'error', 'Enter valid customer details before saving.');
    }

    $customer_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $customer_stmt->bind_param("i", $user_id);
    $customer_stmt->execute();
    $customer = $customer_stmt->get_result()->fetch_assoc();
    if (!$customer) {
        redirectAdminWithFlash('usersTab', 'error', 'That customer account no longer exists.');
    }
    if (isProtectedCustomerAccount($customer, $protected_admin_user_ids)) {
        redirectAdminWithFlash('usersTab', 'error', 'Admin accounts cannot be modified from Customer Accounts.');
    }

    $username_stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1");
    $username_stmt->bind_param('si', $username, $user_id);
    $username_stmt->execute();
    if ($username_stmt->get_result()->num_rows > 0) {
        redirectAdminWithFlash('usersTab', 'error', 'That username is already assigned to another account.');
    }

    $transaction_started = false;
    try {
        $conn->begin_transaction();
        $transaction_started = true;
        $is_suspended = $account_status === 'suspended' ? 1 : 0;
        $update_stmt = $conn->prepare("UPDATE users SET name = ?, username = ?, email = ?, phone = ?, role = ?, is_verified = ?, account_status = ?, is_suspended = ? WHERE id = ?");
        $update_stmt->bind_param("sssssisii", $name, $username, $email, $phone, $role, $is_verified, $account_status, $is_suspended, $user_id);
        $update_stmt->execute();
        $audit_action = strtolower(trim((string)$customer['account_status'])) === $account_status
            ? 'update_customer'
            : ($account_status === 'suspended' ? 'suspend_customer' : 'reactivate_customer');
        theaterLogAdminAction($conn, $admin_actor, $audit_action, $user_id, $name, $email, 'role=' . $role . '; account_status=' . $account_status);
        $conn->commit();
        $transaction_started = false;
        redirectAdminWithFlash('usersTab', 'success', 'Customer account details were updated.');
    } catch (mysqli_sql_exception $exception) {
        if ($transaction_started) {
            $conn->rollback();
        }
        error_log('Admin customer update failed: ' . $exception->getMessage());
        $message = (int)$exception->getCode() === 1062
            ? 'That username or email address is already assigned to another account.'
            : 'Unable to update this customer account. Please try again.';
        redirectAdminWithFlash('usersTab', 'error', $message);
    }
}

/* ---------- Customer: suspend / reactivate ---------- */
if (isset($_POST['set_user_status'])) {
    $user_id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $account_status = strtolower(trim((string)($_POST['account_status'] ?? '')));
    if ($user_id === false || $user_id < 1 || !in_array($account_status, ['active', 'suspended'], true)) {
        redirectAdminWithFlash('usersTab', 'error', 'Select a valid customer and account status.');
    }

    $customer_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $customer_stmt->bind_param("i", $user_id);
    $customer_stmt->execute();
    $customer = $customer_stmt->get_result()->fetch_assoc();
    if (!$customer) {
        redirectAdminWithFlash('usersTab', 'error', 'That customer account no longer exists.');
    }
    if (isProtectedCustomerAccount($customer, $protected_admin_user_ids)) {
        redirectAdminWithFlash('usersTab', 'error', 'Admin accounts cannot be suspended or reactivated here.');
    }

    $transaction_started = false;
    try {
        $conn->begin_transaction();
        $transaction_started = true;
        $is_suspended = $account_status === 'suspended' ? 1 : 0;
        $status_stmt = $conn->prepare("UPDATE users SET account_status = ?, is_suspended = ? WHERE id = ?");
        $status_stmt->bind_param("sii", $account_status, $is_suspended, $user_id);
        $status_stmt->execute();
        theaterLogAdminAction($conn, $admin_actor, $account_status === 'suspended' ? 'suspend_customer' : 'reactivate_customer', $user_id, (string)$customer['name'], (string)$customer['email']);
        $conn->commit();
        $transaction_started = false;
        $status_label = $account_status === 'suspended' ? 'suspended' : 'reactivated';
        redirectAdminWithFlash('usersTab', 'success', 'Customer account ' . $status_label . ' successfully.');
    } catch (Throwable $exception) {
        if ($transaction_started) {
            $conn->rollback();
        }
        error_log('Admin customer status update failed: ' . $exception->getMessage());
        redirectAdminWithFlash('usersTab', 'error', 'Unable to change this customer account status. Please try again.');
    }
}

/* ---------- Customer: delete ---------- */
if (isset($_POST['delete_user'])) {
    $user_id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    if ($user_id === false || $user_id < 1) {
        redirectAdminWithFlash('usersTab', 'error', 'Select a valid customer account.');
    }

    $transaction_started = false;
    try {
        $conn->begin_transaction();
        $transaction_started = true;

        $user_stmt = $conn->prepare("SELECT * FROM users WHERE id = ? FOR UPDATE");
        if (!$user_stmt) {
            throw new RuntimeException('Unable to prepare the customer account lookup.');
        }
        $user_stmt->bind_param("i", $user_id);
        $user_stmt->execute();
        $user = $user_stmt->get_result()->fetch_assoc();

        if (!$user) {
            $conn->rollback();
            $transaction_started = false;
            redirectAdminWithFlash('usersTab', 'error', 'That customer account no longer exists.');
        }

        if (isProtectedCustomerAccount($user, $protected_admin_user_ids)) {
            $conn->rollback();
            $transaction_started = false;
            redirectAdminWithFlash('usersTab', 'error', 'Admin accounts cannot be deleted from Customer Accounts.');
        }

        $booking_stmt = $conn->prepare("DELETE FROM bookings WHERE user_id = ?");
        $booking_stmt->bind_param("i", $user_id);
        $booking_stmt->execute();

        $archived_booking_stmt = $conn->prepare("DELETE FROM booking_archive WHERE user_id = ?");
        $archived_booking_stmt->bind_param("i", $user_id);
        $archived_booking_stmt->execute();

        if ($notifications_table_available) {
            $notification_stmt = $conn->prepare("DELETE FROM notifications WHERE user_id = ?");
            $notification_stmt->bind_param("i", $user_id);
            $notification_stmt->execute();
        }

        $delete_stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $delete_stmt->bind_param("i", $user_id);
        $delete_stmt->execute();
        if ($delete_stmt->affected_rows !== 1) {
            throw new RuntimeException('The account was not deleted.');
        }

        theaterLogAdminAction($conn, $admin_actor, 'delete_customer', $user_id, (string)$user['name'], (string)$user['email']);
        $conn->commit();
        $transaction_started = false;
        redirectAdminWithFlash('usersTab', 'success', 'Customer account and related bookings were deleted.');
    } catch (Throwable $exception) {
        if ($transaction_started) {
            $conn->rollback();
        }
        error_log('Admin user deletion failed: ' . $exception->getMessage());
        redirectAdminWithFlash('usersTab', 'error', 'Unable to delete this account. Related records may prevent deletion; no changes were saved.');
    }
}

/* ---------- Reports ---------- */
if (isset($_POST['update_report'])) {
    $report_id = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
    $report_status = trim((string)($_POST['report_status'] ?? ''));
    $admin_note = trim((string)($_POST['admin_note'] ?? ''));
    if ($report_id === false || $report_id < 1 || !in_array($report_status, ['Pending', 'Reviewed', 'Resolved'], true)) {
        redirectAdminWithFlash('reportsTab', 'error', 'Choose a valid report and status.');
    }

    try {
        $stmt = $conn->prepare("UPDATE reports SET status = ?, admin_note = ? WHERE id = ?");
        $stmt->bind_param("ssi", $report_status, $admin_note, $report_id);
        $stmt->execute();
        if ($stmt->affected_rows === 0) {
            $exists_stmt = $conn->prepare("SELECT id FROM reports WHERE id = ?");
            $exists_stmt->bind_param("i", $report_id);
            $exists_stmt->execute();
            if ($exists_stmt->get_result()->num_rows === 0) {
                redirectAdminWithFlash('reportsTab', 'error', 'That report no longer exists.');
            }
        }
        redirectAdminWithFlash('reportsTab', 'success', 'Report status and admin note were updated.');
    } catch (Throwable $exception) {
        error_log('Admin report update failed: ' . $exception->getMessage());
        redirectAdminWithFlash('reportsTab', 'error', 'Unable to update this report. Please try again.');
    }
}

if (isset($_POST['delete_report'])) {
    $report_id = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
    if ($report_id === false || $report_id < 1) {
        redirectAdminWithFlash('reportsTab', 'error', 'Select a valid report.');
    }

    try {
        $stmt = $conn->prepare("DELETE FROM reports WHERE id = ?");
        $stmt->bind_param("i", $report_id);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) {
            redirectAdminWithFlash('reportsTab', 'error', 'That report no longer exists.');
        }
        redirectAdminWithFlash('reportsTab', 'success', 'Report deleted successfully.');
    } catch (Throwable $exception) {
        error_log('Admin report deletion failed: ' . $exception->getMessage());
        redirectAdminWithFlash('reportsTab', 'error', 'Unable to delete this report. Please try again.');
    }
}

/* ---------- Customer review moderation ---------- */
if (isset($_POST['moderate_movie_review'])) {
    $reviewId = filter_var($_POST['review_id'] ?? null, FILTER_VALIDATE_INT);
    $reviewStatus = is_string($_POST['review_status'] ?? null) ? $_POST['review_status'] : '';
    if ($reviewId === false || $reviewId < 1 || !in_array($reviewStatus, ['approved', 'rejected'], true)) {
        redirectAdminWithFlash('reviewsTab', 'error', 'Choose a valid review and moderation action.');
    }
    try {
        $approved = $reviewStatus === 'approved' ? 1 : 0;
        $reviewStmt = $conn->prepare('UPDATE movie_ratings SET is_approved = ?, review_status = ?, updated_at = NOW() WHERE id = ?');
        $reviewStmt->bind_param('isi', $approved, $reviewStatus, $reviewId);
        $reviewStmt->execute();
        $reviewStmt->close();
        redirectAdminWithFlash('reviewsTab', 'success', $reviewStatus === 'approved' ? 'Review approved and published.' : 'Review rejected and hidden.');
    } catch (Throwable $exception) {
        error_log('Admin movie review moderation failed: ' . $exception->getMessage());
        redirectAdminWithFlash('reviewsTab', 'error', 'Unable to update this review.');
    }
}

/* ---------- Movies: add / edit / delete ---------- */
if (isset($_POST['add_movie']) || isset($_POST['edit_movie'])) {
    $is_edit = isset($_POST['edit_movie']);
    $movie_id = $is_edit ? filter_var($_POST['movie_id'] ?? null, FILTER_VALIDATE_INT) : 1;
    $title = trim((string)($_POST['title'] ?? ''));
    $genre = trim((string)($_POST['genre'] ?? ''));
    $language = trim((string)($_POST['language'] ?? ''));
    $director = trim((string)($_POST['director'] ?? ''));
    $cast_members = trim((string)($_POST['cast_members'] ?? ''));
    $duration = filter_var($_POST['duration'] ?? null, FILTER_VALIDATE_INT);
    $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
    $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_FLOAT);
    $release_date = trim((string)($_POST['release_date'] ?? ''));
    $release_date = $release_date === '' ? null : $release_date;
    $preorder_start_date = trim((string)($_POST['preorder_start_date'] ?? ''));
    $preorder_start_date = $preorder_start_date === '' ? null : $preorder_start_date;
    $poster_image = trim((string)($_POST['poster_image'] ?? ''));
    $poster_url = $poster_image;
    $description = trim((string)($_POST['description'] ?? ''));
    $trailer_url = trim((string)($_POST['trailer_url'] ?? ''));
    $show_times = trim((string)($_POST['show_times'] ?? ''));
    $status = trim((string)($_POST['status'] ?? ''));

    if ($movie_id === false || $movie_id < 1 || $title === '' || strlen($title) > 200
        || $genre === '' || strlen($genre) > 100 || strlen($language) > 50
        || strlen($director) > 150 || strlen($cast_members) > 5000
        || $duration === false || $duration < 1
        || $price === false || $price < 0 || $rating === false || $rating < 0 || $rating > 5
        || !theaterIsValidReleaseDate($release_date) || !theaterIsValidReleaseDate($preorder_start_date)
        || !in_array($status, ['now_showing', 'coming_soon'], true)
        || ($trailer_url !== '' && !theaterYouTubeVideoId($trailer_url)) || strlen($poster_image) > 500
        || strlen($description) > 65535 || strlen($show_times) > 255) {
        $err = 'Enter valid movie details and a direct YouTube trailer URL.';
    } else {
        try {
            $titleChanged = true;
            if ($is_edit) {
                $currentTitleStmt = $conn->prepare('SELECT title FROM movies WHERE id = ? LIMIT 1');
                $currentTitleStmt->bind_param('i', $movie_id);
                $currentTitleStmt->execute();
                $currentMovie = $currentTitleStmt->get_result()->fetch_assoc();
                $currentTitleStmt->close();
                $titleChanged = !$currentMovie || strcasecmp(trim((string)$currentMovie['title']), $title) !== 0;
            }
            if ($titleChanged && theaterDuplicateMovieTitle($conn, $title, $is_edit ? $movie_id : 0)) {
                $err = 'A movie with this title already exists. Review the existing title before adding another copy.';
            } else {
                $uploadedPoster = theaterMoviePosterUpload($_FILES['poster_file'] ?? null, $is_edit ? $movie_id : null);
                if ($uploadedPoster !== null) {
                    $poster_image = $uploadedPoster;
                    $poster_url = $uploadedPoster;
                }

                if ($is_edit) {
                    $stmt = $conn->prepare("UPDATE movies SET title=?, genre=?, language=?, duration=?, price=?, release_date=?, preorder_start_date=?, poster_image=?, poster_url=?, description=?, director=?, cast_members=?, rating=?, trailer_url=?, show_times=?, status=? WHERE id=?");
                    $stmt->bind_param("sssidsssssssdsssi", $title, $genre, $language, $duration, $price, $release_date, $preorder_start_date, $poster_image, $poster_url, $description, $director, $cast_members, $rating, $trailer_url, $show_times, $status, $movie_id);
                } else {
                    $stmt = $conn->prepare("INSERT INTO movies (title, genre, language, duration, price, release_date, preorder_start_date, poster_image, poster_url, description, director, cast_members, rating, trailer_url, show_times, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssidsssssssdsss", $title, $genre, $language, $duration, $price, $release_date, $preorder_start_date, $poster_image, $poster_url, $description, $director, $cast_members, $rating, $trailer_url, $show_times, $status);
                }
                if ($stmt->execute()) {
                    $msg = $is_edit ? "Movie updated successfully!" : "Movie added successfully!";
                } else {
                    error_log('Admin movie save failed: ' . $stmt->error);
                    $err = 'Unable to save the movie. Please try again.';
                }
                $stmt->close();
            }
        } catch (RuntimeException $exception) {
            $err = $exception->getMessage();
        } catch (mysqli_sql_exception $exception) {
            error_log('Admin movie save failed: ' . $exception->getMessage());
            $err = 'Unable to save the movie. Please try again.';
        }
    }
}

if (isset($_POST['delete_movie'])) {
    $movie_id = filter_var($_POST['movie_id'] ?? null, FILTER_VALIDATE_INT);
    if ($movie_id === false || $movie_id < 1) {
        redirectAdminWithFlash('moviesTab', 'error', 'Select a valid movie.');
    }
    try {
        $stmt = $conn->prepare("DELETE FROM movies WHERE id = ?");
        $stmt->bind_param("i", $movie_id);
        $stmt->execute();
        redirectAdminWithFlash('moviesTab', 'success', 'Movie deleted successfully.');
    } catch (Throwable $exception) {
        error_log('Admin movie deletion failed: ' . $exception->getMessage());
        redirectAdminWithFlash('moviesTab', 'error', 'Unable to delete this movie. It may still have bookings.');
    }
}

/* ---------- Bookings: status update (cancel => archive box) ---------- */
if (isset($_POST['update_payment_status'])) {
    $payment_status = trim((string)($_POST['payment_status'] ?? ''));
    $booking_status = strtolower(trim((string)($_POST['booking_status'] ?? 'active')));
    $booking_id = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
    if (!in_array($payment_status, ['Success', 'Verified', 'Pending', 'Failed', 'Refunded'], true)
        || !in_array($booking_status, ['active', 'cancelled'], true)
        || $booking_id === false || $booking_id < 1) {
        redirectAdminWithFlash('bookingsTab', 'error', 'Choose a valid booking and status.');
    }

    if ($booking_status === 'cancelled' || $payment_status === 'Refunded') {
        $transaction_started = false;
        try {
            $conn->begin_transaction();
            $transaction_started = true;
            $booking_lock = $conn->prepare("SELECT id, user_id, movie_id, show_date, show_time FROM bookings WHERE id = ? FOR UPDATE");
            $booking_lock->bind_param('i', $booking_id);
            $booking_lock->execute();
            $lockedBooking = $booking_lock->get_result()->fetch_assoc();
            if (!$lockedBooking) {
                $conn->rollback();
                $transaction_started = false;
                redirectAdminWithFlash('bookingsTab', 'error', 'That booking no longer exists.');
            }

            $cancel_stmt = $conn->prepare("UPDATE bookings SET status = 'Cancelled', payment_status = ?,
                cancelled_at = COALESCE(cancelled_at, NOW()), archived_at = NOW() WHERE id = ?");
            $cancel_stmt->bind_param('si', $payment_status, $booking_id);
            $cancel_stmt->execute();
            $archive_stmt = $conn->prepare("INSERT INTO booking_archive
                (id, user_id, movie_id, seat_number, status, show_time, total_amount, payment_method, payment_status,
                 transaction_id, ticket_code, booking_date, payment_screenshot, show_date, cancelled_at, archived_at)
                SELECT id, user_id, movie_id, seat_number, status, show_time, total_amount, payment_method, payment_status,
                       transaction_id, ticket_code, booking_date, payment_screenshot, show_date, cancelled_at, archived_at
                FROM bookings WHERE id = ?");
            $archive_stmt->bind_param('i', $booking_id);
            $archive_stmt->execute();
            $remove_stmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
            $remove_stmt->bind_param('i', $booking_id);
            $remove_stmt->execute();
            if ($remove_stmt->affected_rows !== 1) {
                throw new RuntimeException('The cancelled booking was not removed from active bookings.');
            }
            $movieTitleStmt = $conn->prepare('SELECT title FROM movies WHERE id = ?');
            $movieTitleStmt->bind_param('i', $lockedBooking['movie_id']);
            $movieTitleStmt->execute();
            $movieTitle = (string)($movieTitleStmt->get_result()->fetch_assoc()['title'] ?? 'your movie');
            $notification = 'Booking #' . $booking_id . ' for ' . $movieTitle . ' on '
                . (string)($lockedBooking['show_date'] ?? '') . ' at ' . (string)($lockedBooking['show_time'] ?? '')
                . ' was cancelled. Payment status: ' . $payment_status . '.';
            theaterCreateUserNotification($conn, (int)$lockedBooking['user_id'], $notification, 'payment_status');

            $conn->commit();
            $transaction_started = false;
        } catch (Throwable $exception) {
            if ($transaction_started) {
                $conn->rollback();
            }
            error_log('Admin booking cancellation failed: ' . $exception->getMessage());
            redirectAdminWithFlash('bookingsTab', 'error', 'Unable to cancel this booking. No changes were saved.');
        }
        redirectAdminWithFlash('archiveTab', 'success', 'Ticket cancelled, seats released and moved to the Archive Box.');
    }

    $initialBookingStmt = $conn->prepare('SELECT movie_id, show_date, show_time, seat_number FROM bookings WHERE id = ? LIMIT 1');
    $initialBookingStmt->bind_param('i', $booking_id);
    $initialBookingStmt->execute();
    $initialBooking = $initialBookingStmt->get_result()->fetch_assoc();
    $initialBookingStmt->close();
    if (!$initialBooking) {
        redirectAdminWithFlash('bookingsTab', 'error', 'That booking no longer exists.');
    }

    $transaction_started = false;
    try {
        $conn->begin_transaction();
        $transaction_started = true;
        $requestedSeats = theaterParseSeatSelection((string)$initialBooking['seat_number']);
        if ($requestedSeats === null) {
            throw new DomainException('The booking has invalid seat data and cannot be verified.');
        }
        $availability = theaterLockScreeningSeats(
            $conn,
            (int)$initialBooking['movie_id'],
            (string)$initialBooking['show_date'],
            (string)$initialBooking['show_time'],
            $requestedSeats,
            $booking_id
        );
        if (!$availability['exists']) {
            throw new DomainException('The movie for this booking no longer exists.');
        }

        $currentBookingStmt = $conn->prepare("SELECT user_id, movie_id, show_date, show_time, seat_number, payment_status, status,
                booking_date <= DATE_SUB(NOW(), INTERVAL 15 MINUTE) AS hold_expired
            FROM bookings WHERE id = ? FOR UPDATE");
        $currentBookingStmt->bind_param('i', $booking_id);
        $currentBookingStmt->execute();
        $currentBooking = $currentBookingStmt->get_result()->fetch_assoc();
        $currentBookingStmt->close();
        if (!$currentBooking) {
            throw new DomainException('That booking no longer exists.');
        }
        if ((int)$currentBooking['movie_id'] !== (int)$initialBooking['movie_id']
            || (string)$currentBooking['show_date'] !== (string)$initialBooking['show_date']
            || (string)$currentBooking['show_time'] !== (string)$initialBooking['show_time']) {
            throw new DomainException('The booking changed. Reload the page before verifying payment.');
        }

        $currentPayment = strtolower(trim((string)$currentBooking['payment_status']));
        $currentStatus = strtolower(trim((string)$currentBooking['status']));
        if ($currentStatus === 'expired' && $currentPayment === 'pending') {
            $conn->commit();
            $transaction_started = false;
            redirectAdminWithFlash('bookingsTab', 'error', 'The 15-minute pending hold expired. Ask the customer to make a new booking.');
        }
        if (in_array($currentStatus, ['cancelled', 'canceled', 'expired', 'completed'], true)
            || in_array($currentPayment, ['failed', 'expired', 'cancelled', 'canceled', 'refund', 'refunded'], true)) {
            throw new DomainException('Cancelled, failed, expired, or completed bookings cannot be reactivated.');
        }
        if ((int)$currentBooking['hold_expired'] === 1 && $currentPayment === 'pending') {
            $expireStmt = $conn->prepare("UPDATE bookings SET status = 'Expired' WHERE id = ?");
            $expireStmt->bind_param('i', $booking_id);
            $expireStmt->execute();
            $conn->commit();
            $transaction_started = false;
            redirectAdminWithFlash('bookingsTab', 'error', 'The 15-minute pending hold expired. Ask the customer to make a new booking.');
        }
        if ($availability['conflicts']) {
            throw new DomainException('One or more seats conflict with another active booking.');
        }
        if ($payment_status === 'Pending' && in_array($currentPayment, ['success', 'verified'], true)) {
            throw new DomainException('A verified payment cannot be changed back to Pending.');
        }

        $nextBookingStatus = $payment_status === 'Pending'
            ? 'Pending'
            : ($payment_status === 'Failed' ? 'Expired' : 'Active');
        $stmt = $conn->prepare("UPDATE bookings SET status = ?, payment_status = ?, archived_at = NULL, cancelled_at = NULL WHERE id = ?");
        $stmt->bind_param('ssi', $nextBookingStatus, $payment_status, $booking_id);
        $stmt->execute();
        if ($nextBookingStatus === 'Expired') {
            theaterReleaseBookingSeatReservations($conn, $booking_id);
        }
        if (strcasecmp((string)$currentBooking['payment_status'], $payment_status) !== 0) {
            $movieTitleStmt = $conn->prepare('SELECT title FROM movies WHERE id = ?');
            $movieTitleStmt->bind_param('i', $currentBooking['movie_id']);
            $movieTitleStmt->execute();
            $movieTitle = (string)($movieTitleStmt->get_result()->fetch_assoc()['title'] ?? 'your movie');
            $notification = 'Payment status for booking #' . $booking_id . ' (' . $movieTitle . ') on '
                . (string)($currentBooking['show_date'] ?? '') . ' at ' . (string)($currentBooking['show_time'] ?? '')
                . ' changed to ' . $payment_status . '.';
            theaterCreateUserNotification($conn, (int)$currentBooking['user_id'], $notification, 'payment_status');
        }
        $conn->commit();
        $transaction_started = false;
    } catch (DomainException $exception) {
        if ($transaction_started) {
            $conn->rollback();
        }
        redirectAdminWithFlash('bookingsTab', 'error', $exception->getMessage());
    } catch (Throwable $exception) {
        if ($transaction_started) {
            $conn->rollback();
        }
        error_log('Admin payment verification failed: ' . $exception->getMessage());
        redirectAdminWithFlash('bookingsTab', 'error', 'Unable to update this payment. No changes were saved.');
    }
    redirectAdminWithFlash('bookingsTab', 'success', 'Booking and payment statuses were updated.');
}

/* ---------- Archive: restore ---------- */
if (isset($_POST['restore_booking'])) {
    $booking_id = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
    if ($booking_id === false || $booking_id < 1) {
        redirectAdminWithFlash('archiveTab', 'error', 'Select a valid archived ticket.');
    }

    $transaction_started = false;
    try {
        $conn->begin_transaction();
        $transaction_started = true;
        $find = $conn->prepare("SELECT * FROM booking_archive WHERE id = ? FOR UPDATE");
        $find->bind_param("i", $booking_id);
        $find->execute();
        $booking = $find->get_result()->fetch_assoc();
        if (!$booking) {
            $conn->rollback();
            $transaction_started = false;
            redirectAdminWithFlash('archiveTab', 'error', 'That ticket no longer exists.');
        }

        $show_date = (string)($booking['show_date'] ?: substr((string)$booking['booking_date'], 0, 10));
        $show_time = (string)($booking['show_time'] ?? '');
        if ($show_date < $today_date
            || ($show_date === $today_date && theaterShowtimeHasPassed($show_time, $theater_now) === true)) {
            $conn->rollback();
            $transaction_started = false;
            redirectAdminWithFlash('archiveTab', 'error', 'Completed screenings cannot be restored.');
        }
        $movie_id = (int)$booking['movie_id'];
        $own_seats = array_filter(array_map('trim', explode(',', (string)$booking['seat_number'])));
        $movie_lock = $conn->prepare('SELECT id FROM movies WHERE id = ? FOR UPDATE');
        $movie_lock->bind_param('i', $movie_id);
        $movie_lock->execute();
        if ($movie_lock->get_result()->num_rows !== 1) {
            throw new RuntimeException('The movie for the archived booking no longer exists.');
        }

        $check = $conn->prepare("SELECT seat_number FROM bookings
            WHERE movie_id = ? AND id <> ? AND COALESCE(show_date, DATE(booking_date)) = ? AND COALESCE(show_time, '') = ?
              AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
              AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')");
        $check->bind_param("iiss", $movie_id, $booking_id, $show_date, $show_time);
        $check->execute();
        $taken = [];
        $check_result = $check->get_result();
        while ($row = $check_result->fetch_assoc()) {
            foreach (explode(',', (string)$row['seat_number']) as $seat) {
                $taken[strtoupper(trim($seat))] = true;
            }
        }
        $conflicts = [];
        foreach ($own_seats as $seat) {
            if (isset($taken[strtoupper($seat)])) {
                $conflicts[] = $seat;
            }
        }
        if ($conflicts) {
            $conn->rollback();
            $transaction_started = false;
            redirectAdminWithFlash('archiveTab', 'error', 'Cannot restore: seat ' . implode(', ', $conflicts) . ' was booked by someone else for that show.');
        }

        $restore = $conn->prepare("INSERT INTO bookings
            (id, user_id, movie_id, seat_number, status, show_time, total_amount, payment_method, payment_status,
             transaction_id, ticket_code, booking_date, payment_screenshot, show_date, cancelled_at, archived_at)
            SELECT id, user_id, movie_id, seat_number, status, show_time, total_amount, payment_method, payment_status,
                   transaction_id, ticket_code, booking_date, payment_screenshot, show_date, cancelled_at, archived_at
            FROM booking_archive WHERE id = ?");
        $restore->bind_param("i", $booking_id);
        $restore->execute();
        theaterReserveBookingSeats($conn, $availability['show_id'], $booking_id, $own_seats);
        $activate = $conn->prepare("UPDATE bookings SET status = 'Active', payment_status = 'Pending', archived_at = NULL, cancelled_at = NULL WHERE id = ?");
        $activate->bind_param('i', $booking_id);
        $activate->execute();
        $movieTitleStmt = $conn->prepare('SELECT title FROM movies WHERE id = ?');
        $movieTitleStmt->bind_param('i', $booking['movie_id']);
        $movieTitleStmt->execute();
        $movieTitle = (string)($movieTitleStmt->get_result()->fetch_assoc()['title'] ?? 'your movie');
        $notification = 'Booking #' . $booking_id . ' for ' . $movieTitle . ' on '
            . $show_date . ' at ' . $show_time . ' was restored. Payment status: Pending.';
        theaterCreateUserNotification($conn, (int)$booking['user_id'], $notification, 'payment_status');
        $remove_archive = $conn->prepare("DELETE FROM booking_archive WHERE id = ?");
        $remove_archive->bind_param('i', $booking_id);
        $remove_archive->execute();
        if ($remove_archive->affected_rows !== 1) {
            throw new RuntimeException('The archived ticket was not removed after restoration.');
        }
        $conn->commit();
        $transaction_started = false;
        redirectAdminWithFlash('bookingsTab', 'success', 'Ticket restored. Payment is set to Pending, verify it before confirming.');
    } catch (Throwable $exception) {
        if ($transaction_started) {
            $conn->rollback();
        }
        error_log('Admin booking restore failed: ' . $exception->getMessage());
        redirectAdminWithFlash('archiveTab', 'error', 'Unable to restore this ticket. Please try again.');
    }
}

/* ---------- Archive: permanent delete ---------- */
if (isset($_POST['purge_booking'])) {
    $booking_id = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
    if ($booking_id === false || $booking_id < 1) {
        redirectAdminWithFlash('archiveTab', 'error', 'Select a valid archived ticket.');
    }
    try {
        $stmt = $conn->prepare("DELETE FROM booking_archive WHERE id = ?");
        $stmt->bind_param("i", $booking_id);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) {
            redirectAdminWithFlash('archiveTab', 'error', 'That archived ticket no longer exists.');
        }
        redirectAdminWithFlash('archiveTab', 'success', 'Archived ticket deleted permanently.');
    } catch (Throwable $exception) {
        error_log('Admin archived ticket deletion failed: ' . $exception->getMessage());
        redirectAdminWithFlash('archiveTab', 'error', 'Unable to delete this ticket. Please try again.');
    }
}

/* ---------- KPI stats ---------- */
$active_booking_filter = "LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')";
$seat_count_sql = "CASE WHEN seat_number IS NULL OR TRIM(seat_number) = '' THEN 0
        ELSE 1 + LENGTH(seat_number) - LENGTH(REPLACE(seat_number, ',', '')) END";

$total_revenue_res = $conn->query("
    SELECT COALESCE(SUM(total_amount), 0) AS total
    FROM (
        SELECT total_amount FROM bookings
        WHERE LOWER(TRIM(COALESCE(payment_status, ''))) IN ('success', 'verified')
        UNION ALL
        SELECT total_amount FROM booking_archive
        WHERE LOWER(TRIM(COALESCE(payment_status, ''))) IN ('success', 'verified')
    ) AS paid_bookings
");
$total_revenue = $total_revenue_res ? $total_revenue_res->fetch_assoc()['total'] : 0;

$total_bookings_res = $conn->query("SELECT COUNT(*) as cnt FROM bookings WHERE $active_booking_filter");
$total_bookings = $total_bookings_res ? $total_bookings_res->fetch_assoc()['cnt'] : 0;

$archived_res = $conn->query("SELECT COUNT(*) AS cnt FROM booking_archive");
$archived_count = $archived_res ? (int)$archived_res->fetch_assoc()['cnt'] : 0;

$today_date = $theater_now->format('Y-m-d');
$preorder_stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM bookings WHERE $active_booking_filter AND show_date > ?");
$preorder_stmt->bind_param('s', $today_date);
$preorder_stmt->execute();
$preorder_res = $preorder_stmt->get_result();
$preorder_count = $preorder_res ? (int)$preorder_res->fetch_assoc()['cnt'] : 0;
$preorder_stmt->close();

$customer_summary_res = $conn->query("
    SELECT COUNT(*) AS total,
           SUM(CASE WHEN LOWER(TRIM(COALESCE(account_status, 'active'))) = 'active' THEN 1 ELSE 0 END) AS active,
           SUM(CASE WHEN LOWER(TRIM(COALESCE(account_status, 'active'))) = 'suspended' THEN 1 ELSE 0 END) AS suspended
    FROM users
    WHERE LOWER(TRIM(COALESCE(role, 'member'))) NOT IN ('admin', 'super_admin', 'administrator')
");
$customer_summary = $customer_summary_res ? $customer_summary_res->fetch_assoc() : [];
$total_customers = (int)($customer_summary['total'] ?? 0);
$active_customers = (int)($customer_summary['active'] ?? 0);
$suspended_customers = (int)($customer_summary['suspended'] ?? 0);
$total_users = $total_customers;
$deleted_customers_res = $conn->query("SELECT COUNT(*) AS cnt FROM admin_audit_log WHERE action = 'delete_customer'");
$deleted_customers = $deleted_customers_res ? (int)$deleted_customers_res->fetch_assoc()['cnt'] : 0;
$total_movies_res = $conn->query("SELECT COUNT(*) as cnt FROM movies");
$total_movies = $total_movies_res ? $total_movies_res->fetch_assoc()['cnt'] : 0;
$pending_reviews_res = $conn->query("SELECT COUNT(*) AS cnt FROM movie_ratings WHERE review_status = 'pending'");
$pending_reviews = $pending_reviews_res ? (int)$pending_reviews_res->fetch_assoc()['cnt'] : 0;
$review_moderation_res = $conn->query("SELECT r.id, r.rating, r.review, r.review_status, r.updated_at, u.name AS customer_name, m.title AS movie_title
    FROM movie_ratings r
    JOIN users u ON u.id = r.user_id
    JOIN movies m ON m.id = r.movie_id
    WHERE r.review IS NOT NULL AND TRIM(r.review) <> '' AND r.review_status IN ('pending', 'rejected')
    ORDER BY r.updated_at DESC, r.id DESC
    LIMIT 100");
$review_moderation_rows = $review_moderation_res ? $review_moderation_res->fetch_all(MYSQLI_ASSOC) : [];
$active_movies_res = $conn->query("SELECT COUNT(*) AS cnt FROM movies WHERE LOWER(TRIM(COALESCE(status, ''))) IN ('now_showing', 'now showing', 'active')");
$active_movies = $active_movies_res ? (int)$active_movies_res->fetch_assoc()['cnt'] : 0;
$total_tickets_res = $conn->query("SELECT COALESCE(SUM($seat_count_sql), 0) AS cnt FROM bookings WHERE $active_booking_filter");
$total_tickets = $total_tickets_res ? (int)$total_tickets_res->fetch_assoc()['cnt'] : 0;
$total_reports_res = $conn->query("SELECT COUNT(*) as cnt FROM reports");
$total_reports = $total_reports_res ? $total_reports_res->fetch_assoc()['cnt'] : 0;
$pending_reports_res = $conn->query("SELECT COUNT(*) as cnt FROM reports WHERE status = 'Pending'");
$pending_reports = $pending_reports_res ? $pending_reports_res->fetch_assoc()['cnt'] : 0;
$recent_registrations = $conn->query("SELECT id, name, username, email, profile_image, created_at FROM users WHERE LOWER(TRIM(COALESCE(role, 'member'))) NOT IN ('admin', 'super_admin', 'administrator') ORDER BY created_at DESC, id DESC LIMIT 6");

/* Today's shows + seat occupancy */
$todays_shows = [];
$todays_stmt = $conn->prepare("
    SELECT m.title, b.show_time, COUNT(b.id) AS bookings, COALESCE(SUM($seat_count_sql), 0) AS tickets
    FROM bookings b INNER JOIN movies m ON m.id = b.movie_id
    WHERE COALESCE(b.show_date, DATE(b.booking_date)) = ?
      AND LOWER(TRIM(COALESCE(b.status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(b.payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
    GROUP BY m.id, m.title, b.show_time ORDER BY b.show_time ASC, m.title ASC
");
if ($todays_stmt) {
    $todays_stmt->bind_param('s', $today_date);
    $todays_stmt->execute();
    $todays_shows = $todays_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $todays_stmt->close();
}

/* Recent activity */
$recent_audit_result = $conn->query("SELECT actor, action, target_name, target_email, details, created_at FROM admin_audit_log ORDER BY created_at DESC, id DESC LIMIT 8");
$recent_activities = [];
if ($recent_audit_result) {
    while ($audit_activity = $recent_audit_result->fetch_assoc()) {
        $audit_activity['activity_label'] = ucwords(str_replace('_', ' ', $audit_activity['action']));
        $audit_activity['activity_detail'] = (string)($audit_activity['details'] ?? '');
        $recent_activities[] = $audit_activity;
    }
}
$recent_booking_activity_result = $conn->query("
    SELECT b.id, b.seat_number, b.status, b.payment_status, b.booking_date, u.name AS customer_name, m.title AS movie_title
    FROM bookings b
    INNER JOIN users u ON u.id = b.user_id
    INNER JOIN movies m ON m.id = b.movie_id
    ORDER BY b.booking_date DESC, b.id DESC
    LIMIT 8
");
if ($recent_booking_activity_result) {
    while ($booking_activity = $recent_booking_activity_result->fetch_assoc()) {
        $is_cancelled_activity = theaterBookingIsCancelled($booking_activity);
        $recent_activities[] = [
            'actor' => (string)$booking_activity['customer_name'],
            'action' => $is_cancelled_activity ? 'cancelled_booking' : 'created_booking',
            'activity_label' => $is_cancelled_activity ? 'Booking cancelled / refunded' : 'Ticket booking',
            'target_name' => (string)$booking_activity['movie_title'],
            'activity_detail' => 'Seats: ' . (string)$booking_activity['seat_number'],
            'created_at' => (string)$booking_activity['booking_date'],
        ];
    }
}
usort($recent_activities, function ($left, $right) {
    return strtotime((string)$right['created_at']) <=> strtotime((string)$left['created_at']);
});
$recent_activities = array_slice($recent_activities, 0, 8);

/* 7-day chart */
$chart_timezone = new DateTimeZone('Asia/Kathmandu');
$chart_today = new DateTimeImmutable('today', $chart_timezone);
$chart_start_date = $chart_today->modify('-6 days');
$chart_start = $chart_start_date->format('Y-m-d 00:00:00');
$chart_end = $chart_today->modify('+1 day')->format('Y-m-d 00:00:00');
$chart_values = [];
for ($day_offset = 0; $day_offset < 7; $day_offset++) {
    $day = $chart_start_date->modify('+' . $day_offset . ' days');
    $chart_values[$day->format('Y-m-d')] = ['label' => $day->format('D'), 'bookings' => 0, 'tickets' => 0];
}
$chart_stmt = $conn->prepare("
    SELECT DATE(booking_date) AS day, COUNT(*) AS bookings, COALESCE(SUM($seat_count_sql), 0) AS tickets
    FROM bookings
    WHERE $active_booking_filter AND booking_date >= ? AND booking_date < ?
    GROUP BY DATE(booking_date)
");
$chart_stmt->bind_param('ss', $chart_start, $chart_end);
$chart_stmt->execute();
$chart_result = $chart_stmt->get_result();
while ($chart_row = $chart_result->fetch_assoc()) {
    if (isset($chart_values[$chart_row['day']])) {
        $chart_values[$chart_row['day']]['bookings'] = (int)$chart_row['bookings'];
        $chart_values[$chart_row['day']]['tickets'] = (int)$chart_row['tickets'];
    }
}
$chart_stmt->close();

/* Sales report */
$report_period = (string)($_GET['report_period'] ?? 'weekly');
if (!in_array($report_period, ['daily', 'weekly', 'monthly'], true)) {
    $report_period = 'weekly';
}
$report_movie_id = filter_var($_GET['report_movie'] ?? null, FILTER_VALIDATE_INT);
$report_movie_id = $report_movie_id !== false && $report_movie_id > 0 ? $report_movie_id : 0;
$report_today = new DateTimeImmutable('today', $chart_timezone);
if ($report_period === 'daily') {
    $report_start_date = $report_today;
    $report_end_date = $report_start_date->modify('+1 day');
} elseif ($report_period === 'monthly') {
    $report_start_date = $report_today->modify('first day of this month');
    $report_end_date = $report_start_date->modify('+1 month');
} else {
    $report_start_date = $report_today->modify('-' . ((int)$report_today->format('N') - 1) . ' days');
    $report_end_date = $report_start_date->modify('+7 days');
}
$report_start = $report_start_date->format('Y-m-d 00:00:00');
$report_end = $report_end_date->format('Y-m-d 00:00:00');
$movie_report_sql = "
    SELECT m.id, m.title, COUNT(b.id) AS booking_count,
           COALESCE(SUM(CASE WHEN b.seat_number IS NULL OR TRIM(b.seat_number) = '' THEN 0
               ELSE 1 + LENGTH(b.seat_number) - LENGTH(REPLACE(b.seat_number, ',', '')) END), 0) AS ticket_count,
           COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(b.payment_status, ''))) IN ('success', 'verified')
               THEN b.total_amount ELSE 0 END), 0) AS revenue
    FROM bookings b
    INNER JOIN movies m ON m.id = b.movie_id
    WHERE LOWER(TRIM(COALESCE(b.status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(b.payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
      AND b.booking_date >= ? AND b.booking_date < ?
";
if ($report_movie_id > 0) {
    $movie_report_sql .= " AND m.id = ?";
}
$movie_report_sql .= " GROUP BY m.id, m.title ORDER BY booking_count DESC, m.title ASC";
$movie_report_stmt = $conn->prepare($movie_report_sql);
if ($report_movie_id > 0) {
    $movie_report_stmt->bind_param('ssi', $report_start, $report_end, $report_movie_id);
} else {
    $movie_report_stmt->bind_param('ss', $report_start, $report_end);
}
$movie_report_stmt->execute();
$movie_report_rows = $movie_report_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$movie_report_stmt->close();
$report_totals = ['bookings' => 0, 'tickets' => 0, 'revenue' => 0.0];
foreach ($movie_report_rows as $movie_report_row) {
    $report_totals['bookings'] += (int)$movie_report_row['booking_count'];
    $report_totals['tickets'] += (int)$movie_report_row['ticket_count'];
    $report_totals['revenue'] += (float)$movie_report_row['revenue'];
}
$report_movie_options = $conn->query("SELECT id, title FROM movies ORDER BY title ASC");

/* Data fetching */
$movies = $conn->query("SELECT m.*,
    r.average_rating AS approved_rating,
    COALESCE(r.rating_count, 0) AS approved_rating_count
    FROM movies m
    LEFT JOIN (
        SELECT movie_id, AVG(rating) AS average_rating, COUNT(*) AS rating_count
        FROM movie_ratings
        WHERE is_approved = 1 AND review_status = 'approved'
        GROUP BY movie_id
    ) r ON r.movie_id = m.id
    ORDER BY m.id DESC");
$bookings = $conn->query("
    SELECT b.*, u.name as user_name, u.email as user_email, m.title as movie_title
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN movies m ON b.movie_id = m.id
    WHERE b.archived_at IS NULL
    ORDER BY b.id DESC
");
$archive_by_movie = [];
$archive_result = $conn->query("
    SELECT b.id, b.ticket_code, b.seat_number, b.show_time, b.show_date, b.total_amount, b.payment_status, b.status,
           b.cancelled_at, b.archived_at, b.booking_date,
           COALESCE(u.name, CONCAT('Deleted account #', b.user_id)) AS user_name,
           COALESCE(u.email, '') AS user_email,
           COALESCE(m.title, CONCAT('Deleted movie #', b.movie_id)) AS movie_title
    FROM booking_archive b
    LEFT JOIN users u ON u.id = b.user_id
    LEFT JOIN movies m ON m.id = b.movie_id
    ORDER BY movie_title ASC, b.show_date DESC, b.archived_at DESC
");
if ($archive_result) {
    while ($archive_row = $archive_result->fetch_assoc()) {
        $archive_by_movie[$archive_row['movie_title']][] = $archive_row;
    }
}
$tickets = $conn->query("
    SELECT b.id, b.ticket_code, b.seat_number, b.show_time, b.show_date, b.status, b.payment_status, b.booking_date,
           u.name AS user_name, u.email AS user_email, m.title AS movie_title
    FROM bookings b
    INNER JOIN users u ON u.id = b.user_id
    INNER JOIN movies m ON m.id = b.movie_id
    ORDER BY b.booking_date DESC, b.id DESC
");
$users_list = $conn->query("SELECT id, name, username, email, phone, profile_image, role, is_verified, account_status, is_suspended, created_at FROM users ORDER BY id DESC");
$users_rows = $users_list ? $users_list->fetch_all(MYSQLI_ASSOC) : [];
$user_activity = [];
$user_activity_result = $conn->query("
    SELECT user_id, COUNT(*) AS booking_count,
           COALESCE(SUM(1 + LENGTH(seat_number) - LENGTH(REPLACE(seat_number, ',', ''))), 0) AS ticket_count
    FROM bookings WHERE $active_booking_filter GROUP BY user_id
");
if ($user_activity_result) {
    while ($activity = $user_activity_result->fetch_assoc()) {
        $user_activity[(int)$activity['user_id']] = [
            'booking_count' => (int)$activity['booking_count'],
            'ticket_count' => (int)$activity['ticket_count'],
        ];
    }
}
$user_filter_counts = ['all' => count($users_rows), 'active' => 0, 'suspended' => 0, 'admins' => 0];
foreach ($users_rows as $account_row) {
    $account_status = strtolower(trim((string)($account_row['account_status'] ?? 'active')));
    $account_is_suspended = !empty($account_row['is_suspended']) || $account_status === 'suspended';
    $user_filter_counts[$account_is_suspended ? 'suspended' : 'active']++;
    if (isProtectedCustomerAccount($account_row, $protected_admin_user_ids)) {
        $user_filter_counts['admins']++;
    }
}
$admin_page_titles = [
    'overviewTab' => ['Dashboard', 'Platform overview and live theater operations.'],
    'usersTab' => ['User Management', 'Audit, moderate, and manage registered marketplace accounts.'],
    'moviesTab' => ['Movies Management', 'Manage releases, screenings, and movie metadata.'],
    'bookingsTab' => ['Booking Management', 'Review active bookings, payments, and pre-orders. Cancelled tickets move to the Archive Box.'],
    'archiveTab' => ['Archive Box', 'Cancelled and refunded tickets, grouped by movie. Their seats are open for booking again.'],
    'ticketsTab' => ['Ticket Management', 'Search ticket records and review ticket status and history.'],
    'reviewsTab' => ['Customer Reviews', 'Moderate customer-submitted movie reviews before publication.'],
    'reportsTab' => ['Reports', 'Analyze ticket sales, customer activity, and support reports.'],
];
$admin_page_title = $admin_page_titles[$active_tab][0];
$admin_page_subtitle = $admin_page_titles[$active_tab][1];
$admin_display_name = trim((string)($_SESSION['admin_user'] ?? $_SESSION['admin'] ?? 'Administrator'));
if ($admin_display_name === '') {
    $admin_display_name = 'Administrator';
}
$reports_list = $conn->query("
    SELECT r.*, u.name AS user_name, u.email AS user_email
    FROM reports r
    LEFT JOIN users u ON r.user_id = u.id
    ORDER BY FIELD(r.status, 'Pending', 'Reviewed', 'Resolved'), r.created_at DESC
");
$h = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); };
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="<?= htmlspecialchars(theaterPageBaseUrl(), ENT_QUOTES, 'UTF-8') ?>">
    <script>
        (function () {
            var preference = 'system';
            try {
                var stored = localStorage.getItem('theater-theme');
                if (['system', 'light', 'dark'].indexOf(stored) !== -1) preference = stored;
            } catch (error) { preference = 'system'; }
            var dark = preference === 'dark' || (preference === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.themePreference = preference;
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        })();
    </script>
    <script defer src="assets/js/theme-switcher.js"></script>
    <title><?= $page_title ?></title>
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --pro-bg:#05070b; --pro-surface:rgba(15,20,32,.75); --pro-surface-hover:rgba(22,29,47,.85); --pro-border:rgba(255,255,255,.08); --accent-primary:#6366f1; }
        body { background-color:var(--pro-bg) !important; font-family:'Inter',sans-serif; color:#f8fafc; margin:0; padding:0 0 0 260px; position:relative; overflow-x:hidden; -webkit-font-smoothing:antialiased; min-height:100vh; }
        h1,h2,h3,h4,h5 { font-family:'Outfit',sans-serif; }

        /* Sidebar */
        .admin-sidebar { position:fixed; inset:0 auto 0 0; z-index:1200; display:flex; flex-direction:column; width:260px; padding:24px 16px 18px; border-right:1px solid rgba(148,163,184,.12); background:rgba(8,11,18,.96); box-sizing:border-box; overflow-y:auto; }
        .admin-sidebar-brand { display:flex; align-items:center; gap:12px; padding:0 8px 26px; border-bottom:1px solid rgba(148,163,184,.12); }
        .admin-sidebar-brand-icon { display:grid; width:42px; height:42px; place-items:center; border-radius:12px; background:linear-gradient(135deg,#7c3aed,#4f46e5); color:#fff; font-size:18px; }
        .admin-sidebar-brand strong { display:block; color:#f8fafc; font:800 14px 'Outfit',sans-serif; }
        .admin-sidebar-brand small { display:block; margin-top:4px; color:#64748b; font-size:9px; font-weight:800; letter-spacing:1.2px; }
        .admin-sidebar-label { padding:24px 10px 10px; color:#64748b; font-size:10px; font-weight:800; letter-spacing:1.2px; }
        .admin-side-nav { display:grid; gap:5px; }
        .admin-side-link, .admin-sidebar-utility a, .admin-sidebar-utility button { display:flex; align-items:center; justify-content:space-between; gap:12px; min-height:44px; padding:0 12px; border:1px solid transparent; border-radius:10px; color:#94a3b8; font-size:13px; font-weight:650; text-decoration:none; transition:background .18s ease,color .18s ease; }
        .admin-sidebar-utility form { margin:0; }
        .admin-sidebar-utility button { width:100%; background:transparent; cursor:pointer; font:inherit; text-align:left; }
        .admin-side-link > span:first-child, .admin-sidebar-utility a > span, .admin-sidebar-utility button > span { display:flex; align-items:center; gap:11px; }
        .admin-side-link i, .admin-sidebar-utility i { width:18px; text-align:center; }
        .admin-side-link:hover, .admin-sidebar-utility a:hover, .admin-sidebar-utility button:hover, .admin-side-link.active { color:#fff; background:rgba(99,102,241,.14); }
        .admin-side-link.active { border-color:rgba(99,102,241,.22); box-shadow:inset 3px 0 #818cf8; }
        .admin-side-count { min-width:24px; padding:3px 7px; border-radius:999px; background:rgba(148,163,184,.12); color:#cbd5e1; font-size:10px; text-align:center; }
        .admin-sidebar-utility { display:grid; gap:5px; margin-top:auto; padding-top:18px; border-top:1px solid rgba(148,163,184,.12); }
        .admin-sidebar-utility a.sign-out, .admin-sidebar-utility button.sign-out { color:#f87171; }
        .admin-sidebar-backdrop { display:none; }
        .admin-menu-toggle { display:none; width:40px; height:40px; border:1px solid var(--pro-border); border-radius:10px; background:rgba(255,255,255,.04); color:#e2e8f0; font-size:16px; cursor:pointer; }
        .admin-theme-toggle { display:grid; width:40px; height:40px; place-items:center; border:1px solid var(--pro-border); border-radius:10px; background:rgba(255,255,255,.035); color:#cbd5e1; font-size:14px; cursor:pointer; }
        .admin-theme-toggle:hover { border-color:rgba(129,140,248,.4); color:#c7d2fe; }

        /* Topbar */
        .admin-topbar-left, .admin-topbar-actions, .admin-indicator, .admin-profile-pill { display:flex; align-items:center; }
        .admin-topbar-left { gap:14px; } .admin-topbar-actions { gap:12px; }
        .admin-indicator { gap:7px; color:#94a3b8; font-size:11px; font-weight:700; }
        .admin-indicator .online-dot { width:7px; height:7px; border-radius:50%; background:#34d399; box-shadow:0 0 12px rgba(52,211,153,.7); }
        .admin-notification-link { position:relative; display:grid; width:40px; height:40px; place-items:center; border:1px solid var(--pro-border); border-radius:10px; color:#cbd5e1; text-decoration:none; }
        .admin-notification-link span { position:absolute; top:-5px; right:-5px; min-width:16px; height:16px; padding:0 3px; border:2px solid #0b0f19; border-radius:999px; background:#ef4444; color:#fff; font-size:9px; line-height:12px; text-align:center; }
        .admin-profile-pill { gap:10px; padding:5px 12px 5px 6px; border:1px solid var(--pro-border); border-radius:999px; background:rgba(255,255,255,.035); }
        .admin-profile-avatar { display:grid; width:32px; height:32px; place-items:center; border-radius:50%; background:linear-gradient(135deg,#7c3aed,#4f46e5); color:#fff; font-size:12px; font-weight:800; }
        .admin-profile-pill strong { color:#f8fafc; font-size:11px; }
        .admin-profile-pill small { display:block; margin-top:2px; color:#64748b; font-size:9px; }
        .pro-topbar { background:rgba(11,15,25,.65); backdrop-filter:blur(20px); -webkit-backdrop-filter:blur(20px); border-bottom:1px solid var(--pro-border); padding:18px 40px; display:flex; justify-content:space-between; align-items:center; position:sticky; top:0; z-index:1000; box-shadow:0 10px 30px rgba(0,0,0,.3); }
        .pro-logo { display:flex; align-items:center; gap:14px; font-size:21px; font-weight:800; color:#fff; letter-spacing:-.5px; }
        .pro-logo-icon { width:40px; height:40px; background:linear-gradient(135deg,#6366f1,#a855f7); border-radius:10px; display:flex; align-items:center; justify-content:center; color:#fff; font-size:18px; box-shadow:0 8px 20px rgba(99,102,241,.4); }
        .pro-badge { background:linear-gradient(135deg,rgba(99,102,241,.2),rgba(168,85,247,.2)); color:#a5b4fc; border:1px solid rgba(99,102,241,.3); font-size:10px; padding:4px 10px; border-radius:6px; font-weight:700; letter-spacing:1px; text-transform:uppercase; }

        /* Page heading */
        .admin-section-eyebrow { margin-bottom:5px; color:#818cf8; font-size:10px; font-weight:800; letter-spacing:1.4px; }
        .admin-page-title { margin:0 0 6px; color:#f8fafc; font:800 28px 'Outfit',sans-serif; }
        .admin-page-subtitle { margin:0; color:#94a3b8; font-size:13px; }
        .admin-page-actions { display:flex; align-items:center; gap:9px; flex-wrap:wrap; }
        .system-active-pill, .refresh-button, .primary-page-action { display:inline-flex; align-items:center; justify-content:center; gap:7px; min-height:39px; padding:8px 12px; border-radius:9px; font-size:11px; font-weight:750; white-space:nowrap; }
        .system-active-pill { border:1px solid rgba(16,185,129,.24); background:rgba(16,185,129,.1); color:#34d399; }
        .refresh-button { border:1px solid var(--pro-border); background:rgba(255,255,255,.03); color:#cbd5e1; cursor:pointer; }
        .primary-page-action { border:0; background:linear-gradient(135deg,#6366f1,#4f46e5); color:#fff; box-shadow:0 7px 18px rgba(79,70,229,.22); cursor:pointer; }
        .registered-accounts-heading { display:flex; justify-content:space-between; align-items:flex-end; gap:12px; margin-bottom:18px; }
        .registered-accounts-heading h2 { margin:0 0 5px; color:#f8fafc; font-size:18px; }
        .registered-accounts-heading p { margin:0; color:#64748b; font-size:12px; }
        .users-summary-row { display:flex; align-items:center; justify-content:space-between; gap:12px; margin:-5px 0 12px; color:#64748b; font-size:11px; }
        .users-summary-row > span:first-child { color:#cbd5e1; font-weight:650; }
        .users-summary-row i { margin-right:5px; color:#34d399; font-size:10px; }

        /* Stats */
        .admin-stat-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:16px; margin:-20px 0 28px; }
        .admin-stat-card { display:flex; align-items:center; gap:14px; min-width:0; padding:18px; border:1px solid var(--pro-border); border-radius:15px; background:rgba(15,20,32,.72); }
        .admin-stat-icon { display:grid; width:42px; height:42px; flex:0 0 42px; place-items:center; border-radius:12px; background:rgba(99,102,241,.14); color:#a5b4fc; }
        .admin-stat-icon.active { background:rgba(16,185,129,.13); color:#6ee7b7; }
        .admin-stat-icon.suspended { background:rgba(245,158,11,.13); color:#fbbf24; }
        .admin-stat-icon.deleted { background:rgba(239,68,68,.13); color:#fca5a5; }
        .admin-stat-icon.tickets { background:rgba(6,182,212,.13); color:#67e8f9; }
        .admin-stat-card small { display:block; color:#94a3b8; font-size:11px; }
        .admin-stat-card strong { display:block; margin-top:5px; color:#f8fafc; font-size:20px; }
        .dashboard-insight-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; margin-bottom:28px; }
        .dashboard-insight-card { min-width:0; padding:22px; }
        .dashboard-insight-heading, .ticket-management-toolbar, .ticket-filters, .user-table-pagination, .user-table-pagination > div { display:flex; align-items:center; justify-content:space-between; gap:12px; }
        .dashboard-insight-heading h2, .ticket-management-toolbar h2 { margin:4px 0 0; color:#f8fafc; font-size:17px; }
        .dashboard-insight-heading > a, #ticketsTable a { color:#a5b4fc; font-size:12px; text-decoration:none; }
        .activity-chart { display:grid; grid-template-columns:repeat(7,minmax(24px,1fr)); align-items:end; gap:12px; height:190px; margin-top:20px; padding-top:12px; }
        .activity-chart-column { display:flex; height:100%; flex-direction:column; align-items:center; justify-content:flex-end; gap:7px; color:#94a3b8; font-size:11px; }
        .activity-chart-value { color:#c7d2fe; font-size:10px; font-weight:700; }
        .activity-chart-track { display:flex; width:100%; height:130px; align-items:flex-end; overflow:hidden; border-radius:8px; background:rgba(148,163,184,.08); }
        .activity-chart-bar { display:block; width:100%; min-height:4px; border-radius:8px 8px 2px 2px; background:linear-gradient(180deg,#818cf8,#4f46e5); transition:height .25s ease; }
        .recent-registration-list, .recent-activity-list { display:flex; flex-direction:column; gap:13px; margin-top:18px; }
        .recent-registration { display:flex; align-items:center; gap:11px; color:inherit; text-decoration:none; }
        .recent-registration img, .recent-registration-avatar { display:grid; width:36px; height:36px; flex:0 0 36px; place-items:center; object-fit:cover; border-radius:50%; background:#312e81; color:#c7d2fe; font-weight:700; }
        .recent-registration strong, .recent-registration small, .recent-activity-item strong, .recent-activity-item small { display:block; }
        .recent-registration strong, .recent-activity-item strong { color:#e2e8f0; font-size:12px; }
        .recent-registration small, .recent-activity-item small { margin-top:4px; color:#94a3b8; font-size:10px; }
        .recent-activity-item { display:flex; align-items:flex-start; gap:10px; }
        .recent-activity-dot { width:8px; height:8px; flex:0 0 8px; margin-top:4px; border-radius:50%; background:#818cf8; }
        .empty-activity, .table-empty { color:#94a3b8; font-size:13px; text-align:center; }

        /* Today's shows */
        .show-occupancy-list { display:grid; gap:14px; margin-top:18px; }
        .show-occupancy-row strong { color:#e2e8f0; font-size:12px; }
        .show-occupancy-row small { display:block; margin:3px 0 7px; color:#94a3b8; font-size:10px; }
        .occupancy-track { height:7px; overflow:hidden; border-radius:99px; background:rgba(148,163,184,.15); }
        .occupancy-track span { display:block; height:100%; border-radius:inherit; background:linear-gradient(90deg,#34d399,#06b6d4); }

        /* Users */
        .user-profile-link { color:#f8fafc; font-weight:700; text-decoration:none; }
        .user-profile-link:hover { color:#a5b4fc; }
        .muted-cell { color:#64748b; font-size:11px; }
        #usersTable thead th[role="button"] { cursor:pointer; user-select:none; }
        #usersTable thead th[role="button"]:hover { color:#a5b4fc; }
        .user-table-pagination { margin-top:18px; color:#94a3b8; font-size:12px; }
        .user-table-pagination button, .report-export-button { padding:9px 12px; border:1px solid var(--pro-border); border-radius:9px; background:rgba(255,255,255,.04); color:#e2e8f0; cursor:pointer; }
        .user-table-pagination button:disabled { opacity:.4; cursor:not-allowed; }
        .ticket-management-toolbar { margin-bottom:20px; flex-wrap:wrap; }
        .ticket-management-toolbar p { margin:5px 0 0; color:#94a3b8; font-size:12px; }
        .ticket-filters input, .ticket-filters select, .operational-report-filters input { min-width:190px; padding:10px 12px; border:1px solid var(--pro-border); border-radius:9px; background:#0b1220; color:#e2e8f0; }
        .ticket-user-email { display:block; margin-top:3px; color:#94a3b8; font-size:10px; }
        .operational-reports-card { margin-bottom:22px; padding:22px; border:1px solid var(--pro-border); border-radius:16px; background:rgba(15,20,32,.72); }
        .report-export-button { white-space:nowrap; color:#c7d2fe; }
        .operational-report-filters { display:flex; align-items:flex-end; flex-wrap:wrap; gap:12px; margin:20px 0; }
        .operational-report-filters > label { display:grid; gap:6px; color:#94a3b8; font-size:11px; }
        .operational-report-filters .report-inline-search { margin-left:auto; }
        .operational-report-filters .report-action-btn { padding:10px 14px; }
        .report-summary-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(140px,1fr)); gap:12px; margin-bottom:18px; }
        .report-summary-grid > div { padding:14px; border:1px solid var(--pro-border); border-radius:11px; background:rgba(255,255,255,.025); }
        .report-summary-grid small { display:block; color:#94a3b8; font-size:10px; text-transform:uppercase; }
        .report-summary-grid strong { display:block; margin-top:6px; color:#f8fafc; font-size:17px; }
        .report-share-track { display:inline-block; width:70px; height:7px; margin-right:7px; vertical-align:middle; overflow:hidden; border-radius:99px; background:rgba(148,163,184,.15); }
        .report-share-track span { display:block; height:100%; border-radius:inherit; background:#818cf8; }
        .overview-settings-card { display:flex; align-items:center; justify-content:space-between; gap:18px; padding:22px 24px; border:1px solid var(--pro-border); border-radius:16px; background:rgba(15,20,32,.72); }
        .overview-settings-card h2 { margin:3px 0 6px; color:#f8fafc; font-size:18px; }
        .overview-settings-card p { margin:0; color:#94a3b8; font-size:12px; }
        .overview-settings-card code { color:#c4b5fd; }
        .overview-setting-status { padding:8px 11px; border-radius:999px; background:rgba(16,185,129,.12); color:#34d399; font-size:11px; font-weight:700; white-space:nowrap; }
        .users-toolbar { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:20px; }
        .users-search { position:relative; width:min(100%,360px); }
        .users-search i { position:absolute; top:50%; left:13px; color:#64748b; transform:translateY(-50%); }
        .users-search input { width:100%; min-height:42px; padding:10px 12px 10px 38px; border:1px solid var(--pro-border); border-radius:10px; background:rgba(5,7,11,.7); color:#f8fafc; font:inherit; font-size:12px; box-sizing:border-box; }
        .user-filter-pills { display:flex; flex-wrap:wrap; gap:7px; }
        .user-filter-pill { min-height:36px; padding:7px 11px; border:1px solid var(--pro-border); border-radius:999px; background:rgba(255,255,255,.03); color:#94a3b8; font-size:11px; font-weight:700; cursor:pointer; }
        .user-filter-pill.active { border-color:rgba(129,140,248,.45); background:rgba(99,102,241,.18); color:#c7d2fe; }
        .user-filter-pill span { margin-left:5px; opacity:.75; }
        .user-profile-cell { display:flex; align-items:center; gap:10px; min-width:190px; }
        .user-avatar-initial { display:grid; width:36px; height:36px; flex:0 0 36px; place-items:center; object-fit:cover; border:1px solid rgba(129,140,248,.25); border-radius:50%; background:rgba(99,102,241,.16); color:#c7d2fe; font-size:13px; font-weight:800; }
        .user-avatar-preview { width:36px; height:36px; flex:0 0 36px; padding:0; border:0; border-radius:50%; background:transparent; cursor:zoom-in; }
        .user-avatar-preview .user-avatar-initial { width:36px; height:36px; }
        .profile-preview-image { max-width:min(80vw,560px); max-height:75vh; border:1px solid var(--pro-border); border-radius:14px; object-fit:contain; }
        .user-profile-meta strong, .user-profile-meta small { display:block; }
        .user-role-badge { display:inline-flex; padding:5px 9px; border-radius:999px; background:rgba(148,163,184,.12); color:#cbd5e1; font-size:10px; font-weight:800; }
        .user-role-badge.admin { background:rgba(168,85,247,.15); color:#d8b4fe; }
        .user-activity-pill { display:inline-flex; align-items:center; gap:5px; padding:5px 8px; border-radius:999px; background:rgba(56,189,248,.1); color:#7dd3fc; font-size:10px; font-weight:700; }

        /* Booking badges */
        .booking-status-badge { display:block; width:max-content; max-width:100%; padding:5px 8px; border:1px solid rgba(16,185,129,.22); border-radius:999px; background:rgba(16,185,129,.1); color:#34d399; font-size:10px; font-weight:800; }
        .booking-status-badge.cancelled { border-color:rgba(239,68,68,.35); background:rgba(220,38,38,.14); color:#ef4444; }
        .booking-status-badge.payment { border-color:rgba(148,163,184,.2); background:rgba(148,163,184,.08); color:#cbd5e1; }
        .booking-status-badge.preorder { border-color:rgba(168,85,247,.3); background:rgba(168,85,247,.12); color:#d8b4fe; }
        .booking-status-form { display:grid; gap:5px; min-width:128px; margin-top:7px; }
        .booking-status-form select { width:100%; min-height:34px; padding:5px 7px; border:1px solid var(--status-color,var(--pro-border)); border-radius:7px; background:var(--status-background,rgba(5,7,11,.75)); color:var(--status-color,#cbd5e1); font-size:10px; font-weight:700; }
        .show-date-chip { display:inline-block; padding:4px 8px; border-radius:8px; background:rgba(168,85,247,.12); color:#d8b4fe; font-size:11px; font-weight:700; white-space:nowrap; }
        .movie-preorder-toolbar { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:20px; padding:16px; border:1px solid var(--pro-border); border-radius:12px; background:rgba(255,255,255,.025); }
        .movie-preorder-toolbar p { margin:4px 0 0; color:#94a3b8; font-size:12px; }
        .movie-preorder-toolbar label { display:grid; gap:6px; color:#94a3b8; font-size:11px; font-weight:700; }
        .movie-preorder-toolbar input { min-height:38px; padding:7px 10px; border:1px solid var(--pro-border); border-radius:8px; background:#0b1220; color:#e2e8f0; font:inherit; }
        .movie-preorder-link { display:inline-flex; align-items:center; gap:6px; padding:7px 10px; border:1px solid rgba(129,140,248,.3); border-radius:8px; background:rgba(99,102,241,.12); color:#c7d2fe; font-size:11px; font-weight:750; text-decoration:none; white-space:nowrap; }

        /* Archive box */
        .archive-toolbar { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:22px; }
        .archive-movie-group { margin-bottom:16px; border:1px solid var(--pro-border); border-radius:14px; background:rgba(255,255,255,.02); overflow:hidden; }
        .archive-movie-group > summary { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:16px 18px; cursor:pointer; list-style:none; color:#f8fafc; font:700 15px 'Outfit',sans-serif; }
        .archive-movie-group > summary::-webkit-details-marker { display:none; }
        .archive-movie-group > summary i.fa-chevron-down { transition:transform .2s ease; color:#818cf8; font-size:12px; }
        .archive-movie-group[open] > summary i.fa-chevron-down { transform:rotate(180deg); }
        .archive-movie-title { display:flex; align-items:center; gap:10px; }
        .archive-count { padding:3px 9px; border-radius:999px; background:rgba(239,68,68,.12); color:#f87171; font-size:11px; font-weight:700; }
        .archive-table-wrap { padding:0 12px 12px; }
        .archive-actions { display:flex; gap:7px; }
        .archive-actions form { margin:0; }
        .archive-restore-btn, .archive-purge-btn { min-height:34px; padding:7px 10px; border-radius:8px; font-size:12px; font-weight:700; cursor:pointer; white-space:nowrap; }
        .archive-restore-btn { color:#34d399; background:rgba(16,185,129,.1); border:1px solid rgba(16,185,129,.25); }
        .archive-purge-btn { color:#f87171; background:rgba(239,68,68,.1); border:1px solid rgba(239,68,68,.25); }
        .archive-empty { padding:60px 20px; text-align:center; color:#94a3b8; }
        .archive-empty i { display:block; margin-bottom:14px; font-size:34px; color:#475569; }

        /* Background orbs */
        .live-bg-container { position:fixed; top:0; left:0; width:100%; height:100%; overflow:hidden; z-index:-1; pointer-events:none; }
        .glow-orb { position:absolute; border-radius:50%; filter:blur(120px); opacity:.35; animation:floatGlow 12s infinite alternate ease-in-out; }
        .orb-1 { width:450px; height:450px; background:#6366f1; top:-100px; left:-100px; animation-duration:14s; }
        .orb-2 { width:500px; height:500px; background:#a855f7; bottom:-150px; right:-100px; animation-duration:18s; animation-delay:-3s; }
        .orb-3 { width:350px; height:350px; background:#06b6d4; top:40%; left:30%; animation-duration:10s; animation-delay:-6s; opacity:.2; }
        @keyframes floatGlow { 0% { transform:translate(0,0) scale(1); } 50% { transform:translate(60px,80px) scale(1.15); } 100% { transform:translate(-40px,50px) scale(.9); } }
        @media (prefers-reduced-motion: reduce) { .glow-orb { animation:none; } }

        .pro-container { max-width:1500px; margin:35px auto; padding:0 30px 80px; position:relative; z-index:1; }
        .pro-card { background:var(--pro-surface); backdrop-filter:blur(16px); -webkit-backdrop-filter:blur(16px); border:1px solid var(--pro-border); border-radius:20px; box-shadow:0 20px 40px rgba(0,0,0,.4); transition:border-color .3s ease; }
        .pro-card:hover { border-color:rgba(99,102,241,.25); }
        .pro-table { width:100%; border-collapse:separate; border-spacing:0; }
        .pro-table th { background:rgba(5,7,11,.6); color:#94a3b8; font-weight:600; font-size:12px; text-transform:uppercase; letter-spacing:.8px; padding:16px 18px; border-bottom:1px solid var(--pro-border); font-family:'Outfit',sans-serif; text-align:left; }
        .pro-table td { padding:16px 18px; border-bottom:1px solid var(--pro-border); font-size:14px; color:#cbd5e1; vertical-align:middle; }
        .pro-table tbody tr { transition:background .2s ease; }
        .pro-table tbody tr:hover { background:var(--pro-surface-hover); }
        .table-responsive { max-width:100%; overflow-x:auto; }
        #usersTab .pro-table { min-width:1180px; }
        #bookingsTable { min-width:1100px; }

        /* Account actions + modals */
        .account-actions { display:flex; align-items:center; gap:7px; min-width:410px; }
        .account-actions form { margin:0; }
        .account-profile-button, .account-edit-button, .account-status-button, .account-delete-button { min-height:36px; padding:8px 10px; border-radius:8px; font-size:12px; font-weight:700; white-space:nowrap; cursor:pointer; }
        .account-profile-button { color:#7dd3fc; background:rgba(56,189,248,.09); border:1px solid rgba(56,189,248,.22); }
        .account-edit-button { color:#c4b5fd; background:rgba(139,92,246,.12); border:1px solid rgba(139,92,246,.28); }
        .account-status-button { color:#fbbf24; background:rgba(245,158,11,.1); border:1px solid rgba(245,158,11,.25); }
        .account-status-button.reactivate { color:#34d399; background:rgba(16,185,129,.1); border-color:rgba(16,185,129,.25); }
        .account-delete-button { color:#f87171; background:rgba(239,68,68,.1); border:1px solid rgba(239,68,68,.25); min-height:44px; padding:10px 12px; }
        .account-badge { display:inline-flex; align-items:center; border-radius:999px; padding:5px 9px; font-size:11px; font-weight:700; }
        .account-badge.active, .account-badge.verified { color:#34d399; background:rgba(16,185,129,.12); }
        .account-badge.suspended, .account-badge.unverified { color:#fbbf24; background:rgba(245,158,11,.12); }
        .account-badge.active::before, .account-badge.suspended::before { content:""; width:6px; height:6px; margin-right:6px; border-radius:50%; background:currentColor; }
        .account-modal { position:fixed; inset:0; z-index:10000; display:flex; align-items:center; justify-content:center; padding:18px; overflow-y:auto; background:rgba(2,4,10,.82); backdrop-filter:blur(10px); }
        .account-modal-card { width:min(100%,620px); max-height:calc(100dvh - 36px); overflow-y:auto; padding:24px; border:1px solid rgba(99,102,241,.26); border-radius:18px; background:#0e131f; box-shadow:0 24px 70px rgba(0,0,0,.55); }
        .account-modal-header, .account-modal-actions { display:flex; align-items:center; justify-content:space-between; gap:12px; }
        .account-modal-header { margin-bottom:20px; }
        .account-modal-kicker { color:#a5b4fc; font-size:10px; font-weight:800; letter-spacing:1.2px; }
        .account-modal-header h2 { margin-top:4px; color:#fff; font-size:22px; }
        .account-modal-close { width:38px; height:38px; color:#cbd5e1; border:1px solid var(--pro-border); border-radius:10px; background:rgba(255,255,255,.04); font-size:24px; cursor:pointer; }
        .account-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:15px; }
        .account-form-grid label { display:grid; gap:7px; color:#cbd5e1; font-size:12px; font-weight:700; }
        .account-password-field { grid-column:1/-1; }
        .account-password-control { position:relative; }
        .account-password-control input { padding-right:48px !important; }
        .account-password-toggle { position:absolute; top:50%; right:8px; display:grid; width:34px; height:34px; place-items:center; transform:translateY(-50%); border:0; border-radius:7px; background:transparent; color:#94a3b8; cursor:pointer; }
        .account-form-grid input, .account-form-grid select { width:100%; min-height:42px; padding:10px 12px; color:#f8fafc; border:1px solid var(--pro-border); border-radius:9px; background:#080b12; font:inherit; box-sizing:border-box; }
        .account-modal-actions { justify-content:flex-end; margin-top:22px; }
        .account-cancel-button, .account-save-button { min-height:42px; padding:10px 15px; border-radius:9px; font-weight:700; cursor:pointer; }
        .account-confirm-card { max-width:480px; }
        .account-confirm-message { margin:0; color:#cbd5e1; line-height:1.6; }
        .account-profile-modal { max-width:560px; }
        .account-profile-summary { display:flex; align-items:center; gap:13px; padding:16px; border:1px solid var(--pro-border); border-radius:13px; background:rgba(255,255,255,.025); }
        .account-profile-avatar { display:grid; width:48px; height:48px; flex:0 0 48px; place-items:center; border-radius:50%; background:linear-gradient(135deg,#6366f1,#0ea5e9); color:#fff; font:800 18px 'Outfit',sans-serif; }
        .account-profile-summary strong, .account-profile-summary small { display:block; }
        .account-profile-summary strong { color:#f8fafc; font-size:15px; }
        .account-profile-summary small { margin-top:4px; color:#94a3b8; font-size:12px; }
        .account-profile-details { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:0 18px; margin:16px 0 0; }
        .account-profile-details > div { padding:13px 0; border-bottom:1px solid var(--pro-border); }
        .account-profile-details dt { color:#64748b; font-size:10px; font-weight:800; letter-spacing:.8px; text-transform:uppercase; }
        .account-profile-details dd { margin:5px 0 0; color:#e2e8f0; font-size:12px; overflow-wrap:anywhere; }
        .account-modal-actions a { display:inline-flex; align-items:center; text-decoration:none; }
        .account-cancel-button { color:#cbd5e1; border:1px solid var(--pro-border); background:transparent; }
        .account-save-button { color:#fff; border:0; background:linear-gradient(135deg,#6366f1,#4f46e5); }

        /* Reports */
        .reports-toolbar { display:flex; align-items:center; justify-content:space-between; gap:18px; flex-wrap:wrap; margin-bottom:22px; }
        .report-filter-label { display:flex; align-items:center; gap:10px; color:#94a3b8; font-size:13px; }
        .report-status-filter, .report-update-form textarea { background:rgba(5,7,11,.8); color:#e2e8f0; border:1px solid var(--pro-border); border-radius:8px; padding:8px 10px; font:inherit; }
        .report-table { min-width:980px; }
        .report-detail-cell { min-width:260px; max-width:400px; }
        .report-detail-cell details { margin-top:8px; }
        .report-detail-cell summary { color:#a5b4fc; cursor:pointer; font-size:12px; }
        .report-message, .report-note-preview { white-space:normal; overflow-wrap:anywhere; line-height:1.5; }
        .report-user-email { display:block; color:#64748b; font-size:12px; overflow-wrap:anywhere; }
        .report-status-badge { display:inline-block; padding:5px 9px; border-radius:999px; background:rgba(245,158,11,.12); color:#fbbf24; font-size:12px; font-weight:700; }
        .report-status-badge.reviewed { background:rgba(99,102,241,.15); color:#a5b4fc; }
        .report-status-badge.resolved { background:rgba(16,185,129,.15); color:#34d399; }
        .report-update-form { display:grid; gap:8px; min-width:170px; }
        .report-update-form textarea { width:100%; resize:vertical; box-sizing:border-box; }
        .report-action-btn, .report-delete-btn { min-height:38px; border-radius:8px; padding:8px 10px; font-weight:700; cursor:pointer; }
        .report-action-btn { color:#fff; background:linear-gradient(135deg,#6366f1,#4f46e5); border:0; }
        .report-delete-btn { margin-top:8px; color:#f87171; background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.3); }
        .sr-only { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0; }
        .flash-banner { padding:16px 20px; border-radius:12px; margin-bottom:30px; display:flex; align-items:center; gap:12px; font-weight:500; }
        .flash-banner.success { background:rgba(16,185,129,.12); border:1px solid rgba(16,185,129,.35); color:#34d399; }
        .flash-banner.error { background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.35); color:#f87171; }
        .flash-banner i { font-size:20px; }
        :focus-visible { outline:2px solid #818cf8; outline-offset:2px; }

        @media (max-width:760px) {
            body { padding-left:0; }
            .admin-sidebar { transform:translateX(-100%); transition:transform .22s ease; }
            body.admin-sidebar-open .admin-sidebar { transform:translateX(0); }
            .admin-sidebar-backdrop { position:fixed; inset:0; z-index:1150; background:rgba(0,0,0,.62); }
            body.admin-sidebar-open .admin-sidebar-backdrop { display:block; }
            .admin-menu-toggle { display:grid; place-items:center; flex:0 0 40px; }
            .pro-topbar { padding:11px 14px; gap:10px; justify-content:space-between; }
            .admin-topbar-left { min-width:0; gap:9px; }
            .pro-logo { gap:6px; font-size:13px; }
            .pro-logo-icon { width:30px; height:30px; }
            .pro-badge, .admin-indicator, .admin-profile-pill strong { display:none; }
            .admin-profile-pill { gap:0; padding:4px; }
            .admin-notification-link { width:36px; height:36px; }
            .admin-topbar-actions { gap:7px; }
            .pro-container { margin:22px auto; padding:0 14px 50px; }
            .admin-page-title { font-size:24px; }
            .admin-page-actions { width:100%; }
            .admin-page-actions > * { flex:1 1 auto; }
            .users-toolbar { align-items:stretch; }
            .users-search { width:100%; }
            .users-summary-row { align-items:flex-start; flex-direction:column; }
            .user-filter-pills { overflow-x:auto; flex-wrap:nowrap; padding-bottom:4px; }
            .user-filter-pill { flex:0 0 auto; }
            .tab-pane.pro-card { padding:16px !important; }
            .report-table { min-width:920px; }
            .dashboard-insight-grid { grid-template-columns:minmax(0,1fr); }
            .ticket-filters, .operational-report-filters { width:100%; flex-wrap:wrap; }
            .ticket-filters > *, .operational-report-filters > label, .operational-report-filters > button { flex:1 1 180px; }
            .operational-report-filters .report-inline-search { margin-left:0; }
            .account-modal { align-items:flex-start; padding:12px; }
            .account-modal-card { max-height:calc(100dvh - 24px); padding:18px; }
        }
        @media (max-width:400px) {
            .overview-settings-card { align-items:flex-start; flex-direction:column; padding:18px; }
            .user-table-pagination, .ticket-management-toolbar { align-items:flex-start; flex-direction:column; }
            .account-form-grid { grid-template-columns:minmax(0,1fr); }
            .account-modal-actions { flex-direction:column-reverse; align-items:stretch; }
            .account-modal-actions button { width:100%; }
            .admin-theme-selector { min-width:76px !important; width:76px; padding-left:6px; padding-right:4px; font-size:10px; }
            .admin-profile-pill { display:none; }
        }

        /* Light theme */
        html[data-theme="light"] body { background:#f4f6fb !important; color:#172033 !important; }
        html[data-theme="light"] .live-bg-container { opacity:0; }
        html[data-theme="light"] .admin-sidebar, html[data-theme="light"] .pro-topbar { background:#fff !important; border-color:rgba(15,23,42,.13) !important; box-shadow:0 8px 26px rgba(15,23,42,.07); }
        html[data-theme="light"] .admin-sidebar-brand strong, html[data-theme="light"] .admin-side-link, html[data-theme="light"] .admin-sidebar-utility a, html[data-theme="light"] .admin-sidebar-utility button, html[data-theme="light"] .pro-logo, html[data-theme="light"] .admin-profile-pill strong, html[data-theme="light"] .registered-accounts-heading h2, html[data-theme="light"] .overview-settings-card h2, html[data-theme="light"] .dashboard-insight-heading h2, html[data-theme="light"] .ticket-management-toolbar h2, html[data-theme="light"] .user-profile-link, html[data-theme="light"] .recent-registration strong, html[data-theme="light"] .recent-activity-item strong, html[data-theme="light"] .admin-stat-card strong, html[data-theme="light"] .admin-page-title, html[data-theme="light"] .show-occupancy-row strong, html[data-theme="light"] .archive-movie-group > summary { color:#172033 !important; }
        html[data-theme="light"] .admin-sidebar-label, html[data-theme="light"] .admin-sidebar-brand small, html[data-theme="light"] .admin-indicator, html[data-theme="light"] .admin-profile-pill small, html[data-theme="light"] .admin-page-subtitle, html[data-theme="light"] .registered-accounts-heading p, html[data-theme="light"] .overview-settings-card p, html[data-theme="light"] .ticket-management-toolbar p, html[data-theme="light"] .recent-registration small, html[data-theme="light"] .recent-activity-item small, html[data-theme="light"] .admin-stat-card small, html[data-theme="light"] .show-occupancy-row small { color:#526174 !important; }
        html[data-theme="light"] .admin-side-link.active, html[data-theme="light"] .admin-side-link:hover { background:#f1f5f9 !important; color:#9a3412 !important; }
        html[data-theme="light"] .admin-sidebar-utility button.sign-out { color:#dc2626 !important; }
        html[data-theme="light"] .admin-menu-toggle, html[data-theme="light"] .pro-card, html[data-theme="light"] .overview-settings-card, html[data-theme="light"] .account-modal-card, html[data-theme="light"] .admin-stat-card, html[data-theme="light"] .operational-reports-card, html[data-theme="light"] .archive-movie-group { background:#fff !important; border-color:rgba(15,23,42,.14) !important; color:#172033 !important; }
        html[data-theme="light"] .pro-card h2, html[data-theme="light"] .pro-card h3 { color:#172033 !important; }
        html[data-theme="light"] .pro-table th { background:#f1f5f9 !important; color:#334155 !important; }
        html[data-theme="light"] .pro-table td, html[data-theme="light"] .pro-table td strong { color:#334155 !important; border-color:rgba(15,23,42,.1) !important; }
        html[data-theme="light"] .pro-table tbody tr:hover { background:#f8fafc !important; }
        html[data-theme="light"] .users-search input, html[data-theme="light"] .booking-status-form select, html[data-theme="light"] .account-modal-card input, html[data-theme="light"] .account-modal-card select, html[data-theme="light"] .account-modal-card textarea { background:#fff !important; border-color:rgba(15,23,42,.2) !important; color:#172033 !important; }
        html[data-theme="light"] .ticket-filters input, html[data-theme="light"] .ticket-filters select, html[data-theme="light"] .operational-report-filters input, html[data-theme="light"] .operational-report-filters select { background:#fff; border-color:rgba(15,23,42,.2); color:#172033; }
        html[data-theme="light"] .account-confirm-message, html[data-theme="light"] .account-profile-details dd { color:#334155; }
        html[data-theme="light"] .account-profile-summary strong { color:#172033; }
        html[data-theme="light"] .account-profile-summary { background:#f8fafc; }
        html[data-theme="light"] .report-summary-grid strong, html[data-theme="light"] .user-table-pagination, html[data-theme="light"] .account-confirm-card h2 { color:#172033 !important; }
        html[data-theme="light"] .user-filter-pill { background:#fff; border-color:rgba(15,23,42,.18); color:#334155; }
        html[data-theme="light"] .admin-theme-selector { min-width:92px; }
    </style>
</head>
<body>

    <div class="live-bg-container">
        <div class="glow-orb orb-1"></div>
        <div class="glow-orb orb-2"></div>
        <div class="glow-orb orb-3"></div>
    </div>

    <aside class="admin-sidebar" id="adminSidebar" aria-label="Admin navigation">
        <div class="admin-sidebar-brand">
            <div class="admin-sidebar-brand-icon"><i class="fa-solid fa-film"></i></div>
            <div><strong>Admin Console</strong><small>PLATFORM CONTROL</small></div>
        </div>
        <div class="admin-sidebar-label">NAVIGATION</div>
        <nav class="admin-side-nav">
            <a class="admin-side-link <?= $active_tab === 'overviewTab' ? 'active' : '' ?>" href="dashboard.php?tab=overviewTab"><span><i class="fa-solid fa-chart-pie"></i> Dashboard</span></a>
            <a class="admin-side-link <?= $active_tab === 'usersTab' ? 'active' : '' ?>" href="dashboard.php?tab=usersTab"><span><i class="fa-solid fa-users"></i> Users</span><span class="admin-side-count"><?= (int)$total_users ?></span></a>
            <a class="admin-side-link <?= $active_tab === 'moviesTab' ? 'active' : '' ?>" href="dashboard.php?tab=moviesTab"><span><i class="fa-solid fa-clapperboard"></i> Movies Management</span><span class="admin-side-count"><?= (int)$total_movies ?></span></a>
            <a class="admin-side-link <?= $active_tab === 'bookingsTab' ? 'active' : '' ?>" href="dashboard.php?tab=bookingsTab"><span><i class="fa-solid fa-calendar-check"></i> Booking Management</span><span class="admin-side-count"><?= (int)$total_bookings ?></span></a>
            <a class="admin-side-link <?= $active_tab === 'archiveTab' ? 'active' : '' ?>" href="dashboard.php?tab=archiveTab"><span><i class="fa-solid fa-box-archive"></i> Archive Box</span><span class="admin-side-count"><?= (int)$archived_count ?></span></a>
            <a class="admin-side-link <?= $active_tab === 'ticketsTab' ? 'active' : '' ?>" href="dashboard.php?tab=ticketsTab"><span><i class="fa-solid fa-ticket"></i> Ticket Management</span><span class="admin-side-count"><?= (int)$total_tickets ?></span></a>
            <a class="admin-side-link <?= $active_tab === 'reviewsTab' ? 'active' : '' ?>" href="dashboard.php?tab=reviewsTab"><span><i class="fa-solid fa-star"></i> Customer Reviews</span><span class="admin-side-count"><?= (int)$pending_reviews ?></span></a>
            <a class="admin-side-link <?= $active_tab === 'reportsTab' ? 'active' : '' ?>" href="dashboard.php?tab=reportsTab"><span><i class="fa-solid fa-chart-column"></i> Reports</span><span class="admin-side-count"><?= (int)$total_reports ?></span></a>
        </nav>
        <div class="admin-sidebar-utility">
            <a href="index.php"><span><i class="fa-solid fa-arrow-up-right-from-square"></i> View Theater</span></a>
            <a href="dashboard.php?tab=overviewTab#settings"><span><i class="fa-solid fa-gear"></i> Settings</span></a>
            <form method="POST" action="admin_logout.php">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                <button type="submit" class="sign-out"><span><i class="fa-solid fa-right-from-bracket"></i> Sign Out</span></button>
            </form>
        </div>
    </aside>
    <div class="admin-sidebar-backdrop" id="adminSidebarBackdrop" onclick="closeAdminSidebar()"></div>

    <header class="pro-topbar">
        <div class="admin-topbar-left">
            <button type="button" class="admin-menu-toggle" id="adminMenuToggle" aria-label="Open admin navigation" aria-expanded="false" onclick="toggleAdminSidebar()"><i class="fa-solid fa-bars"></i></button>
            <div class="pro-logo">
                <div class="pro-logo-icon"><i class="fa-solid fa-crown"></i></div>
                <span>CINE PREMIERE</span>
                <span class="pro-badge">PRO v2.5</span>
            </div>
        </div>
        <div class="admin-topbar-actions">
            <label class="sr-only" for="adminThemeSelect">Color theme preference</label>
            <select id="adminThemeSelect" class="sr-only admin-theme-selector" data-theme-select aria-label="Color theme preference">
                <option value="system">System</option>
                <option value="light">Light</option>
                <option value="dark">Dark</option>
            </select>
            <button type="button" class="admin-theme-toggle" id="adminThemeToggle" aria-label="Change color theme"><i class="fa-solid fa-moon"></i></button>
            <span class="admin-indicator"><span class="online-dot"></span> SYSTEM ONLINE</span>
            <a class="admin-notification-link" href="dashboard.php?tab=reportsTab" aria-label="<?= (int)$pending_reports ?> pending reports">
                <i class="fa-regular fa-bell"></i>
                <?php if ($pending_reports > 0): ?><span><?= min((int)$pending_reports, 99) ?></span><?php endif; ?>
            </a>
            <div class="admin-profile-pill">
                <span class="admin-profile-avatar"><?= $h(strtoupper(substr($admin_display_name, 0, 1))) ?></span>
                <span><strong><?= $h($admin_display_name) ?></strong><small>Administrator</small></span>
            </div>
        </div>
    </header>

    <main class="pro-container">

        <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:28px; flex-wrap:wrap; gap:18px;">
            <div>
                <div class="admin-section-eyebrow">CONSOLE / <?= $h(strtoupper(str_replace('Tab', '', $active_tab))) ?></div>
                <h1 class="admin-page-title"><?= $h($admin_page_title) ?></h1>
                <p class="admin-page-subtitle"><?= $h($admin_page_subtitle) ?></p>
            </div>
            <div class="admin-page-actions">
                <span class="system-active-pill"><i class="fa-solid fa-circle-check"></i> System Active</span>
                <button type="button" class="refresh-button" onclick="window.location.reload()"><i class="fa-solid fa-rotate"></i> Refresh</button>
                <?php if ($active_tab === 'usersTab'): ?>
                    <button type="button" class="primary-page-action" onclick="openCreateCustomerModal()"><i class="fa-solid fa-user-plus"></i> New User</button>
                <?php elseif (in_array($active_tab, ['overviewTab', 'moviesTab'], true)): ?>
                    <button type="button" class="primary-page-action" onclick="document.getElementById('addMovieModal').style.display='flex'"><i class="fa-solid fa-plus"></i> Add Movie</button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($msg !== ""): ?>
            <div class="flash-banner success" role="status"><i class="fa-solid fa-circle-check"></i><span><?= $h($msg) ?></span></div>
        <?php endif; ?>
        <?php if ($err !== ""): ?>
            <div class="flash-banner error" role="alert"><i class="fa-solid fa-triangle-exclamation"></i><span><?= $h($err) ?></span></div>
        <?php endif; ?>

        <!-- OVERVIEW -->
        <section id="overviewTab" class="tab-pane" style="<?= $active_tab === 'overviewTab' ? '' : 'display:none;' ?>">
        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:24px; margin-bottom:40px;">
            <?php
            $kpis = [
                ['#10b981', 'rgba(16,185,129,.15)', '#34d399', 'fa-wallet', 'Total Revenue', 'Rs. ' . number_format((float)$total_revenue, 2)],
                ['#06b6d4', 'rgba(6,182,212,.15)', '#22d3ee', 'fa-ticket', 'Active Bookings', (string)(int)$total_bookings],
                ['#6366f1', 'rgba(99,102,241,.15)', '#818cf8', 'fa-film', 'Active Movies', (string)$active_movies],
                ['#f59e0b', 'rgba(245,158,11,.15)', '#fbbf24', 'fa-box-archive', 'Archive Box', (string)(int)$archived_count],
            ];
            foreach ($kpis as $kpi): ?>
            <div class="pro-card" style="padding:24px; display:flex; align-items:center; gap:20px; border-left:5px solid <?= $kpi[0] ?>;">
                <div style="width:58px; height:58px; border-radius:16px; background:<?= $kpi[1] ?>; display:flex; align-items:center; justify-content:center; font-size:24px; color:<?= $kpi[2] ?>;"><i class="fa-solid <?= $kpi[3] ?>"></i></div>
                <div>
                    <small style="color:#94a3b8; text-transform:uppercase; font-size:11px; font-weight:700; letter-spacing:1px;"><?= $kpi[4] ?></small>
                    <h3 style="font-size:26px; color:#fff; margin:6px 0 0; font-weight:700;"><?= $h($kpi[5]) ?></h3>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="admin-stat-grid">
            <div class="admin-stat-card"><span class="admin-stat-icon active"><i class="fa-solid fa-user-check"></i></span><div><small>Active Customers</small><strong><?= $active_customers ?></strong></div></div>
            <div class="admin-stat-card"><span class="admin-stat-icon suspended"><i class="fa-solid fa-user-slash"></i></span><div><small>Suspended Customers</small><strong><?= $suspended_customers ?></strong></div></div>
            <div class="admin-stat-card"><span class="admin-stat-icon deleted"><i class="fa-solid fa-user-minus"></i></span><div><small>Deleted Accounts</small><strong><?= $deleted_customers ?></strong></div></div>
            <div class="admin-stat-card"><span class="admin-stat-icon tickets"><i class="fa-solid fa-ticket"></i></span><div><small>Tickets Sold</small><strong><?= $total_tickets ?></strong></div></div>
            <div class="admin-stat-card"><span class="admin-stat-icon"><i class="fa-regular fa-calendar-plus"></i></span><div><small>Upcoming Pre-orders</small><strong><?= $preorder_count ?></strong></div></div>
            <div class="admin-stat-card"><span class="admin-stat-icon deleted"><i class="fa-solid fa-box-archive"></i></span><div><small>Archived Tickets</small><strong><?= $archived_count ?></strong></div></div>
        </div>

        <?php
            $chart_max = 1;
            foreach ($chart_values as $chart_value) {
                $chart_max = max($chart_max, $chart_value['bookings']);
            }
        ?>
        <div class="dashboard-insight-grid">
            <section class="pro-card dashboard-insight-card">
                <div class="dashboard-insight-heading">
                    <div><span class="admin-section-eyebrow">LAST 7 DAYS</span><h2>Booking Activity</h2></div>
                    <label class="sr-only" for="activityMetric">Chart metric</label>
                    <select id="activityMetric" class="report-status-filter"><option value="bookings">Bookings</option><option value="tickets">Tickets</option></select>
                </div>
                <div class="activity-chart" id="activityChart" role="img" aria-label="Bookings and tickets over the last seven days">
                    <?php foreach ($chart_values as $chart_value): ?>
                        <?php $chart_height = max(4, (int)round(($chart_value['bookings'] / $chart_max) * 100)); ?>
                        <div class="activity-chart-column" data-bookings="<?= (int)$chart_value['bookings'] ?>" data-tickets="<?= (int)$chart_value['tickets'] ?>" title="<?= $h($chart_value['label'] . ': ' . $chart_value['bookings'] . ' bookings, ' . $chart_value['tickets'] . ' tickets') ?>">
                            <span class="activity-chart-value"><?= (int)$chart_value['bookings'] ?></span>
                            <div class="activity-chart-track"><span class="activity-chart-bar" style="height:<?= $chart_height ?>%;"></span></div>
                            <small><?= $h($chart_value['label']) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="pro-card dashboard-insight-card">
                <div class="dashboard-insight-heading"><div><span class="admin-section-eyebrow"><?= $h(date('D, M d')) ?></span><h2>Today's Shows</h2></div><a href="dashboard.php?tab=bookingsTab">View bookings</a></div>
                <div class="show-occupancy-list">
                    <?php if ($todays_shows): ?>
                        <?php foreach ($todays_shows as $show):
                            $occupancy = min(100, (int)round(((int)$show['tickets'] / max(1, $theater_capacity)) * 100)); ?>
                            <div class="show-occupancy-row">
                                <strong><?= $h($show['title']) ?> · <?= $h(theaterFormatShowtime($show['show_time'] ?? '') ?: 'Time not set') ?></strong>
                                <small><?= (int)$show['tickets'] ?> of <?= (int)$theater_capacity ?> seats booked (<?= $occupancy ?>%)</small>
                                <div class="occupancy-track"><span style="width:<?= $occupancy ?>%;"></span></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="empty-activity">No tickets booked for today's shows yet.</p>
                    <?php endif; ?>
                </div>
            </section>

            <section class="pro-card dashboard-insight-card">
                <div class="dashboard-insight-heading"><div><span class="admin-section-eyebrow">NEW MEMBERS</span><h2>Recent Registrations</h2></div><a href="dashboard.php?tab=usersTab">View all</a></div>
                <div class="recent-registration-list">
                    <?php if ($recent_registrations && $recent_registrations->num_rows > 0): ?>
                        <?php while ($registration = $recent_registrations->fetch_assoc()):
                            $registration_avatar = basename((string)($registration['profile_image'] ?? ''));
                            $registration_avatar_path = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $registration_avatar;
                            $registration_has_avatar = $registration_avatar !== '' && is_file($registration_avatar_path);
                        ?>
                            <a class="recent-registration" href="admin_customer.php?id=<?= (int)$registration['id'] ?>">
                                <?php if ($registration_has_avatar): ?>
                                    <img src="<?= $h('uploads/' . rawurlencode($registration_avatar)) ?>" alt="">
                                <?php else: ?>
                                    <span class="recent-registration-avatar"><?= $h(strtoupper(substr((string)$registration['name'], 0, 1))) ?></span>
                                <?php endif; ?>
                                <span><strong><?= $h($registration['name']) ?></strong><small>@<?= $h($registration['username']) ?> · <?= $h(date('M d, Y', strtotime($registration['created_at']))) ?></small></span>
                            </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="empty-activity">No customer registrations yet.</p>
                    <?php endif; ?>
                </div>
            </section>

            <section class="pro-card dashboard-insight-card">
                <div class="dashboard-insight-heading"><div><span class="admin-section-eyebrow">AUDIT LOG</span><h2>Recent Admin Activity</h2></div><a href="dashboard.php?tab=usersTab">Manage customers</a></div>
                <div class="recent-activity-list">
                    <?php if ($recent_activities): ?>
                        <?php foreach ($recent_activities as $activity): ?>
                            <div class="recent-activity-item">
                                <span class="recent-activity-dot"></span>
                                <div><strong><?= $h($activity['activity_label'] ?? ucwords(str_replace('_', ' ', $activity['action']))) ?><?= !empty($activity['target_name']) ? ' · ' . $h($activity['target_name']) : '' ?></strong><small><?= $h($activity['actor']) ?><?= !empty($activity['activity_detail']) ? ' · ' . $h($activity['activity_detail']) : '' ?> · <?= $h(date('M d, H:i', strtotime($activity['created_at']))) ?></small></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="empty-activity">Admin actions will appear here.</p>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <div id="settings" class="overview-settings-card">
            <div>
                <span class="admin-section-eyebrow">SYSTEM SETTINGS</span>
                <h2>Environment & Database</h2>
                <p>Connection details are managed through the server environment and <code>db.php</code>.</p>
            </div>
            <span class="overview-setting-status"><i class="fa-solid fa-shield-halved"></i> Secure configuration</span>
        </div>
        </section>

        <!-- MOVIES -->
        <div id="moviesTab" class="tab-pane pro-card" style="padding:24px;<?= $active_tab === 'moviesTab' ? '' : ' display:none;' ?>">
            <div class="movie-preorder-toolbar">
                <div>
                    <span class="admin-section-eyebrow">CALENDAR PREORDER</span>
                    <p>Select a screening date to update the booking link for every movie.</p>
                </div>
                <label for="preorderDate">Preorder date
                    <input type="date" id="preorderDate" value="<?= $h($today_date) ?>" min="<?= $h($today_date) ?>">
                </label>
            </div>
            <p style="display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin:0 0 14px;">
                <a class="btn btn-primary btn-sm" href="<?= $h(theaterUrl('admin_shows.php')) ?>"><i class="fa-solid fa-calendar-days"></i> Manage showtimes &amp; prices</a>
                <a class="btn btn-outline btn-sm" href="<?= $h(theaterUrl('admin_movie_duplicates.php')) ?>"><i class="fa-solid fa-clone"></i> Review duplicate titles</a>
            </p>
            <div class="table-responsive">
                <table class="pro-table">
                    <thead>
                        <tr><th>Poster</th><th>Title & Details</th><th>Genre</th><th>Duration</th><th>Price</th><th>Status</th><th>Preorder</th><th style="text-align:right;">Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($movies && $movies->num_rows > 0): ?>
                            <?php while ($m = $movies->fetch_assoc()):
                                $poster = theaterMoviePosterUrl($m);
                            ?>
                                <tr>
                                    <td style="width:80px;"><img src="<?= $h($poster) ?>" alt="Poster" style="width:50px; height:70px; object-fit:cover; border-radius:8px; border:1px solid var(--pro-border);"></td>
                                    <td>
                                        <strong style="color:#fff; font-size:15px; display:block; font-family:'Outfit',sans-serif;"><?= $h($m['title']) ?></strong>
                                        <small style="color:#fbbf24; font-weight:600;"><?php if ((int)$m['approved_rating_count'] > 0): ?><i class="fa-solid fa-star"></i> <?= number_format((float)$m['approved_rating'], 1) ?> / 5 · <?= (int)$m['approved_rating_count'] ?> approved reviews<?php else: ?>Not rated yet<?php endif; ?></small>
                                    </td>
                                    <td><span style="background:rgba(99,102,241,.15); color:#818cf8; padding:4px 10px; border-radius:6px; font-size:12px; font-weight:600;"><?= $h($m['genre']) ?></span></td>
                                    <td><span style="font-weight:500;"><?= (int)$m['duration'] ?> Mins</span></td>
                                    <td><strong style="color:#34d399; font-size:15px;">Rs. <?= number_format((float)$m['price'], 2) ?></strong></td>
                                    <td><span class="badge-status <?= ($m['status'] == 'coming_soon') ? 'coming_soon' : '' ?>"><?= ($m['status'] == 'coming_soon') ? 'Coming Soon' : 'Now Showing' ?></span></td>
                                    <td>
                                        <a class="movie-preorder-link" data-movie-id="<?= (int)$m['id'] ?>" href="book.php?movie_id=<?= (int)$m['id'] ?>&amp;mode=preorder&amp;date=<?= $h($today_date) ?>"><i class="fa-solid fa-ticket"></i> Book</a>
                                        <?php if (!empty($m['preorder_start_date'])): ?><small class="ticket-user-email">Starts <?= $h(date('M d, Y', strtotime($m['preorder_start_date']))) ?></small><?php endif; ?>
                                    </td>
                                    <td style="text-align:right;">
                                        <button onclick='openEditModal(<?= json_encode($m, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)' class="btn btn-outline btn-sm" title="Edit Movie" style="border-radius:8px; padding:6px 12px;"><i class="fa-solid fa-pen-to-square"></i></button>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this movie?');">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                                            <input type="hidden" name="movie_id" value="<?= (int)$m['id'] ?>">
                                            <button type="submit" name="delete_movie" class="btn btn-danger btn-sm" title="Delete Movie" style="border-radius:8px; padding:6px 12px;"><i class="fa-solid fa-trash-can"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center; color:#94a3b8; padding:50px;">No movies found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- BOOKINGS -->
        <div id="bookingsTab" class="tab-pane pro-card" style="padding:30px;<?= $active_tab === 'bookingsTab' ? '' : ' display:none;' ?>">
            <div style="margin-bottom:28px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:20px;">
                <div style="position:relative; max-width:400px; width:100%;">
                    <i class="fa-solid fa-magnifying-glass" style="position:absolute; left:16px; top:50%; transform:translateY(-50%); color:#64748b; font-size:14px;"></i>
                    <input type="text" id="bookingSearch" placeholder="Search customer, movie, or seat..." oninput="filterBookingsTable()" style="width:100%; background:rgba(5,7,11,.6); border:1px solid rgba(255,255,255,.08); padding:14px 16px 14px 46px; border-radius:14px; color:#fff; font-size:14px; outline:none; box-sizing:border-box;">
                </div>
                <div style="display:flex; align-items:center; gap:10px; background:rgba(16,185,129,.08); border:1px solid rgba(16,185,129,.2); padding:8px 16px; border-radius:12px;">
                    <i class="fa-solid fa-shield-halved" style="color:#34d399; font-size:14px;"></i>
                    <span style="color:#34d399; font-size:13px; font-weight:600;">Transaction Verification Secure</span>
                </div>
            </div>

            <div class="table-responsive">
                <table class="pro-table" id="bookingsTable">
                    <thead>
                        <tr>
                            <th>Ticket Code</th><th>Customer</th><th>Movie</th><th>Show Date</th><th>Seats</th><th>Amount</th><th>Txn Ref</th><th>Booking / Payment</th><th style="text-align:center;">Receipt</th><th style="text-align:right;">Booked</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($bookings && $bookings->num_rows > 0): ?>
                            <?php while ($b = $bookings->fetch_assoc()):
                                $ticket_code = $b['ticket_code'] ?: ('CW-' . str_pad($b['id'], 6, '0', STR_PAD_LEFT));
                                $receipt_image = !empty($b['payment_screenshot']) ? $b['payment_screenshot'] : (strpos((string)$b['transaction_id'], 'uploads/') !== false ? $b['transaction_id'] : '');
                                $booking_cancelled = theaterBookingIsCancelled($b);
                                $row_payment_status = strtolower(trim((string)($b['payment_status'] ?? 'pending')));
                                $row_payment_status = in_array($row_payment_status, ['refund', 'refunded'], true) ? 'Refunded' : ucfirst($row_payment_status);
                                $status_color = $booking_cancelled || $row_payment_status === 'Refunded' ? '#ef4444' : (in_array($row_payment_status, ['Success', 'Verified'], true) ? '#34d399' : '#f59e0b');
                                $status_bg = $booking_cancelled || $row_payment_status === 'Refunded' ? 'rgba(239,68,68,.12)' : (in_array($row_payment_status, ['Success', 'Verified'], true) ? 'rgba(16,185,129,.1)' : 'rgba(245,158,11,.1)');
                                $row_show_date = $b['show_date'] ?: substr((string)$b['booking_date'], 0, 10);
                                $is_preorder = $row_show_date > $today_date;
                            ?>
                                <tr>
                                    <td><a href="ticket.php?id=<?= (int)$b['id'] ?>" target="_blank" rel="noopener" style="color:#a5b4fc; font-weight:700; text-decoration:none;"><i class="fa-solid fa-ticket" style="font-size:12px; color:#818cf8;"></i> <?= $h($ticket_code) ?></a></td>
                                    <td><strong style="color:#fff; display:block;"><?= $h($b['user_name']) ?></strong><span style="color:#64748b; font-size:12px;"><?= $h($b['user_email']) ?></span></td>
                                    <td><span style="font-weight:600; color:#e2e8f0;"><?= $h($b['movie_title']) ?></span></td>
                                    <td>
                                        <span class="show-date-chip"><i class="fa-regular fa-calendar"></i> <?= $h(date('M d, Y', strtotime($row_show_date))) ?></span>
                                        <small style="display:block; margin-top:5px; color:#94a3b8; font-size:11px;"><?= $h(theaterFormatShowtime($b['show_time'] ?? '')) ?></small>
                                        <?php if ($is_preorder): ?><span class="booking-status-badge preorder" style="margin-top:5px;">Pre-order</span><?php endif; ?>
                                    </td>
                                    <td><span style="color:#38bdf8; background:rgba(56,189,248,.1); padding:5px 10px; border-radius:8px; font-size:12px; font-weight:700;"><?= $h($b['seat_number']) ?></span></td>
                                    <td><strong style="color:#34d399;">Rs. <?= number_format((float)($b['total_amount'] ?? 350), 2) ?></strong></td>
                                    <td><span style="background:rgba(5,7,11,.5); padding:6px 10px; border-radius:8px; color:#94a3b8; font-size:11px;"><?= $h($b['transaction_id'] ?? 'N/A') ?></span></td>
                                    <td>
                                        <span class="booking-status-badge <?= $booking_cancelled ? 'cancelled' : 'active' ?>"><?= $booking_cancelled ? 'Cancelled' : 'Active' ?></span>
                                        <span class="booking-status-badge <?= $row_payment_status === 'Refunded' ? 'cancelled' : 'payment' ?>" style="margin-top:5px;"><?= $h($row_payment_status) ?></span>
                                        <form method="POST" class="booking-status-form" data-cancel-confirm="1">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                            <select name="booking_status" aria-label="Booking status" onchange="submitBookingStatus(this.form, this);">
                                                <option value="active" <?= !$booking_cancelled ? 'selected' : '' ?>>Active</option>
                                                <option value="cancelled" <?= $booking_cancelled ? 'selected' : '' ?>>Cancel &amp; archive</option>
                                            </select>
                                            <select name="payment_status" aria-label="Payment status" onchange="submitBookingStatus(this.form, this);" style="--status-color:<?= $status_color ?>; --status-background:<?= $status_bg ?>;">
                                                <?php foreach (['Success', 'Verified', 'Pending', 'Failed', 'Refunded'] as $payment_option): ?>
                                                    <option value="<?= $payment_option ?>" <?= $row_payment_status === $payment_option ? 'selected' : '' ?>><?= $payment_option ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="hidden" name="update_payment_status" value="1">
                                        </form>
                                    </td>
                                    <td style="text-align:center;">
                                        <?php if (!empty($receipt_image)): ?>
                                            <button type="button" onclick="openScreenshotModal(this.dataset.src)" data-src="<?= $h($receipt_image) ?>" style="padding:6px 12px; font-size:12px; background:rgba(99,102,241,.15); color:#818cf8; border:1px solid rgba(99,102,241,.3); border-radius:8px; font-weight:600; cursor:pointer;"><i class="fa-solid fa-image"></i> View SS</button>
                                        <?php else: ?>
                                            <span style="color:#475569; font-size:12px; font-style:italic;">No SS</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align:right; color:#64748b; font-size:12px;"><?= $h(date('M d, H:i', strtotime($b['booking_date']))) ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="10" style="text-align:center; color:#64748b; padding:60px;">No active bookings. Cancelled tickets are in the Archive Box.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ARCHIVE BOX -->
        <div id="archiveTab" class="tab-pane pro-card" style="padding:24px;<?= $active_tab === 'archiveTab' ? '' : ' display:none;' ?>">
            <div class="archive-toolbar">
                <div class="users-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" id="archiveSearch" placeholder="Search movie, customer, or ticket code" aria-label="Search archived tickets">
                </div>
                <span class="archive-count"><i class="fa-solid fa-box-archive"></i> <?= (int)$archived_count ?> archived tickets · <?= count($archive_by_movie) ?> movies</span>
            </div>
            <?php if ($archive_by_movie): ?>
                <?php foreach ($archive_by_movie as $archive_movie => $archive_rows): ?>
                    <details class="archive-movie-group" <?= count($archive_by_movie) === 1 ? 'open' : '' ?> data-archive-group>
                        <summary>
                            <span class="archive-movie-title"><i class="fa-solid fa-clapperboard" style="color:#818cf8;"></i> <?= $h($archive_movie) ?> <span class="archive-count"><?= count($archive_rows) ?></span></span>
                            <i class="fa-solid fa-chevron-down"></i>
                        </summary>
                        <div class="archive-table-wrap table-responsive">
                            <table class="pro-table" style="min-width:1100px;">
                                <thead><tr><th>Ticket</th><th>Customer</th><th>Movie</th><th>Seats</th><th>Show</th><th>Seat status</th><th>Archived</th><th>Actions</th></tr></thead>
                                <tbody>
                                <?php foreach ($archive_rows as $arch):
                                    $arch_code = $arch['ticket_code'] ?: ('CW-' . str_pad((string)$arch['id'], 6, '0', STR_PAD_LEFT));
                                    $arch_show_date = $arch['show_date'] ?: substr((string)$arch['booking_date'], 0, 10);
                                    $arch_search = strtolower($archive_movie . ' ' . $arch_code . ' ' . $arch['user_name'] . ' ' . $arch['user_email']);
                                ?>
                                    <tr data-archive-search="<?= $h($arch_search) ?>">
                                        <td><strong><?= $h($arch_code) ?></strong></td>
                                        <td><?= $h($arch['user_name']) ?><small class="ticket-user-email"><?= $h($arch['user_email']) ?></small></td>
                                        <td><?= $h($archive_movie) ?></td>
                                        <td><span style="color:#38bdf8; font-weight:700;"><?= $h($arch['seat_number']) ?></span></td>
                                        <td><span class="show-date-chip"><?= $h(date('M d, Y', strtotime($arch_show_date))) ?></span><small class="ticket-user-email"><?= $h(theaterFormatShowtime($arch['show_time'] ?? '')) ?></small></td>
                                        <td><span class="account-badge active">Released</span></td>
                                        <td style="white-space:nowrap; color:#94a3b8;"><?= $h(date('M d, Y H:i', strtotime((string)$arch['archived_at']))) ?></td>
                                        <td>
                                            <div class="archive-actions">
                                                <?php if (strtolower((string)$arch['status']) !== 'expired'): ?>
                                                    <form method="POST" onsubmit="return confirm('Restore this ticket? Its seats will be reserved again if they are still free.');">
                                                        <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                                                        <input type="hidden" name="booking_id" value="<?= (int)$arch['id'] ?>">
                                                        <button type="submit" name="restore_booking" class="archive-restore-btn"><i class="fa-solid fa-rotate-left"></i> Restore</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="muted-cell">Expired screening</span>
                                                <?php endif; ?>
                                                <form method="POST" onsubmit="return confirm('Delete this archived ticket permanently? This cannot be undone.');">
                                                    <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                                                    <input type="hidden" name="booking_id" value="<?= (int)$arch['id'] ?>">
                                                    <button type="submit" name="purge_booking" class="archive-purge-btn"><i class="fa-solid fa-trash-can"></i> Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endforeach; ?>
                <p id="noArchiveMatches" class="table-empty" style="display:none;">No archived tickets match your search.</p>
            <?php else: ?>
                <div class="archive-empty"><i class="fa-solid fa-box-open"></i>The archive box is empty. Cancelled and refunded tickets will appear here, grouped by movie.</div>
            <?php endif; ?>
        </div>

        <!-- TICKETS -->
        <div id="ticketsTab" class="tab-pane pro-card" style="padding:24px;<?= $active_tab === 'ticketsTab' ? '' : ' display:none;' ?>">
            <div class="ticket-management-toolbar">
                <div><h2>Ticket Records</h2><p>Search issued tickets and review active, cancelled, and refunded records.</p></div>
                <div class="ticket-filters">
                    <a class="btn btn-primary btn-sm" href="<?= $h(theaterUrl('admin_verify_ticket.php')) ?>"><i class="fa-solid fa-qrcode"></i> Verify a ticket</a>
                    <input type="search" id="ticketSearch" placeholder="Search customer, ticket, or movie" aria-label="Search tickets">
                    <select id="ticketStatusFilter" aria-label="Filter tickets by status">
                        <option value="all">All ticket statuses</option>
                        <option value="active">Active</option>
                        <option value="cancelled">Cancelled / Refunded</option>
                    </select>
                </div>
            </div>
            <div class="table-responsive">
                <table class="pro-table" id="ticketsTable">
                    <thead><tr><th>Ticket Code</th><th>Customer</th><th>Movie</th><th>Seats</th><th>Show</th><th>Status</th><th>Booked</th><th>View</th></tr></thead>
                    <tbody>
                    <?php if ($tickets && $tickets->num_rows > 0): ?>
                        <?php while ($ticket = $tickets->fetch_assoc()):
                            $ticket_cancelled = theaterBookingIsCancelled($ticket);
                            $ticket_payment = strtolower(trim((string)($ticket['payment_status'] ?? 'pending')));
                            $ticket_booking = strtolower(trim((string)($ticket['status'] ?? 'active')));
                            $ticket_inactive = $ticket_cancelled || in_array($ticket_booking, ['expired', 'completed'], true)
                                || in_array($ticket_payment, ['failed', 'expired'], true);
                            $ticket_code = $ticket['ticket_code'] ?: ('CW-' . str_pad((string)$ticket['id'], 6, '0', STR_PAD_LEFT));
                            $ticket_show_date = $ticket['show_date'] ?: substr((string)$ticket['booking_date'], 0, 10);
                            $ticket_status_label = $ticket_cancelled ? 'Cancelled / Refunded'
                                : (in_array($ticket_booking, ['expired', 'completed'], true) ? ucfirst($ticket_booking)
                                    : ucfirst($ticket_payment));
                        ?>
                            <tr data-ticket-search="<?= $h(strtolower($ticket_code . ' ' . $ticket['user_name'] . ' ' . $ticket['user_email'] . ' ' . $ticket['movie_title'])) ?>" data-ticket-status="<?= $ticket_inactive ? 'cancelled' : 'active' ?>">
                                <td><strong><?= $h($ticket_code) ?></strong></td>
                                <td><?= $h($ticket['user_name']) ?><small class="ticket-user-email"><?= $h($ticket['user_email']) ?></small></td>
                                <td><?= $h($ticket['movie_title']) ?></td>
                                <td><?= $h($ticket['seat_number']) ?></td>
                                <td><?= $h(date('M d, Y', strtotime($ticket_show_date))) ?><small class="ticket-user-email"><?= $h(theaterFormatShowtime($ticket['show_time'] ?? '')) ?></small></td>
                                <td><span class="booking-status-badge <?= $ticket_inactive ? 'cancelled' : (in_array($ticket_payment, ['success', 'verified'], true) ? 'active' : 'payment') ?>"><?= $h($ticket_status_label) ?></span></td>
                                <td><?= $h(date('M d, Y H:i', strtotime($ticket['booking_date']))) ?></td>
                                <td><a href="ticket.php?id=<?= (int)$ticket['id'] ?>" target="_blank" rel="noopener">Open</a> · <a href="admin_verify_ticket.php?ticket=<?= rawurlencode($ticket_code) ?>">Verify</a></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="8" class="table-empty">No tickets found.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p id="noTicketMatches" class="table-empty" style="display:none;">No tickets match your search and status filter.</p>
        </div>

        <!-- CUSTOMERS -->
        <div id="usersTab" class="tab-pane pro-card" style="padding:24px;<?= $active_tab === 'usersTab' ? '' : ' display:none;' ?>">
            <div class="registered-accounts-heading">
                <div><h2>Registered Accounts</h2><p>Audit user activity, manage roles, and enforce moderation.</p></div>
            </div>
            <div class="users-toolbar">
                <div class="users-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" id="usersSearch" placeholder="Search by name, @username, or email" aria-label="Search registered accounts">
                </div>
                <div class="user-filter-pills" role="group" aria-label="Filter customer accounts">
                    <button type="button" class="user-filter-pill active" data-user-filter="all" aria-pressed="true">All <span><?= (int)$user_filter_counts['all'] ?></span></button>
                    <button type="button" class="user-filter-pill" data-user-filter="active" aria-pressed="false">Active <span><?= (int)$user_filter_counts['active'] ?></span></button>
                    <button type="button" class="user-filter-pill" data-user-filter="suspended" aria-pressed="false">Suspended <span><?= (int)$user_filter_counts['suspended'] ?></span></button>
                    <button type="button" class="user-filter-pill" data-user-filter="admin" aria-pressed="false">Admins <span><?= (int)$user_filter_counts['admins'] ?></span></button>
                </div>
            </div>
            <div class="users-summary-row">
                <span id="usersResultSummary" aria-live="polite">Showing <?= count($users_rows) ?> of <?= count($users_rows) ?> total registered accounts</span>
                <span><i class="fa-solid fa-signal"></i> Showing live user accounts</span>
            </div>
            <div class="table-responsive">
                <table class="pro-table" id="usersTable">
                    <thead>
                        <tr><th>ID</th><th>USER PROFILE</th><th>EMAIL</th><th>ROLE</th><th>STATUS</th><th>MEMBER SINCE</th><th>ACTIVITY</th><th>ACTIONS</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($users_rows): ?>
                            <?php foreach ($users_rows as $u): ?>
                                <?php
                                    $user_is_admin = isProtectedCustomerAccount($u, $protected_admin_user_ids);
                                    $user_status = !empty($u['is_suspended'])
                                        ? 'suspended'
                                        : strtolower(trim((string)($u['account_status'] ?? 'active')));
                                    if (!in_array($user_status, ['active', 'suspended'], true)) {
                                        $user_status = 'active';
                                    }
                                    $user_role = $user_is_admin ? 'admin' : strtolower(trim((string)($u['role'] ?? 'member')));
                                    $user_role = $user_role === 'admin' ? 'admin' : 'member';
                                    $activity = $user_activity[(int)$u['id']] ?? ['booking_count' => 0, 'ticket_count' => 0];
                                    $user_edit_payload = [
                                        'id' => (int)$u['id'], 'name' => (string)$u['name'], 'username' => (string)($u['username'] ?? ''),
                                        'email' => (string)$u['email'], 'phone' => (string)($u['phone'] ?? ''), 'role' => $user_role,
                                        'is_verified' => (int)($u['is_verified'] ?? 0), 'account_status' => $user_status,
                                        'member_since' => date('M d, Y', strtotime($u['created_at'] ?? 'now')),
                                        'booking_count' => $activity['booking_count'],
                                        'ticket_count' => $activity['ticket_count'],
                                    ];
                                    $user_search_text = strtolower((string)$u['name'] . ' ' . (string)($u['username'] ?? '') . ' ' . (string)$u['email'] . ' ' . (string)($u['phone'] ?? '') . ' ' . (int)$u['id']);
                                    $user_avatar_file = basename((string)($u['profile_image'] ?? ''));
                                    $user_avatar_path = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $user_avatar_file;
                                    $user_has_avatar = $user_avatar_file !== '' && is_file($user_avatar_path);
                                ?>
                                <tr data-user-search="<?= $h($user_search_text) ?>" data-user-status="<?= $h($user_status) ?>" data-user-role="<?= $h($user_role) ?>">
                                    <td><span style="color:#818cf8; font-weight:800;">#<?= (int)$u['id'] ?></span></td>
                                    <td>
                                        <div class="user-profile-cell">
                                            <?php if ($user_has_avatar): ?>
                                                <button type="button" class="user-avatar-preview" data-profile-src="<?= $h('uploads/' . rawurlencode($user_avatar_file)) ?>" aria-label="Enlarge <?= $h($u['name']) ?> profile picture">
                                                    <img class="user-avatar-initial" src="<?= $h('uploads/' . rawurlencode($user_avatar_file)) ?>" alt="<?= $h($u['name']) ?> profile picture">
                                                </button>
                                            <?php else: ?>
                                                <span class="user-avatar-initial"><?= $h(strtoupper(substr(trim((string)$u['name']), 0, 1))) ?></span>
                                            <?php endif; ?>
                                            <span class="user-profile-meta"><a href="admin_customer.php?id=<?= (int)$u['id'] ?>" class="user-profile-link"><?= $h($u['name']) ?></a><small>@<?= $h($u['username'] ?? 'member') ?></small></span>
                                        </div>
                                    </td>
                                    <td><?= $h($u['email']) ?></td>
                                    <td><span class="user-role-badge <?= $user_role ?>"><?= $user_role === 'admin' ? 'Admin' : 'Member' ?></span></td>
                                    <td><span class="account-badge <?= $user_status === 'suspended' ? 'suspended' : 'active' ?>"><?= ucfirst($user_status) ?></span></td>
                                    <td style="color:#94a3b8; white-space:nowrap;"><?= date('M d, Y', strtotime($u['created_at'] ?? 'now')) ?></td>
                                    <td>
                                        <span class="user-activity-pill"><i class="fa-solid fa-receipt"></i> <?= (int)$activity['booking_count'] ?> bookings</span>
                                        <span class="user-activity-pill" style="margin-top:5px;"><i class="fa-solid fa-ticket"></i> <?= (int)$activity['ticket_count'] ?> tickets</span>
                                    </td>
                                    <td>
                                        <?php if ($user_is_admin): ?>
                                            <div class="account-actions">
                                                <button type="button" class="account-profile-button" data-user="<?= $h(json_encode($user_edit_payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>"><i class="fa-regular fa-id-card"></i> Profile</button>
                                                <span class="user-role-badge admin">Protected</span>
                                            </div>
                                        <?php else: ?>
                                            <div class="account-actions">
                                                <button type="button" class="account-profile-button" data-user="<?= $h(json_encode($user_edit_payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>"><i class="fa-regular fa-id-card"></i> Profile</button>
                                                <button type="button" class="account-edit-button" data-user="<?= $h(json_encode($user_edit_payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>"><i class="fa-solid fa-user-pen"></i> Edit</button>
                                                <form method="POST" class="account-confirm-form" data-action-label="<?= $user_status === 'active' ? 'Suspend account' : 'Reactivate account' ?>" data-action-message="<?= $user_status === 'active' ? 'This customer will not be able to sign in until the account is reactivated.' : 'This customer will regain access to their account.' ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <input type="hidden" name="account_status" value="<?= $user_status === 'active' ? 'suspended' : 'active' ?>">
                                                    <input type="hidden" name="set_user_status" value="1">
                                                    <button type="submit" class="account-status-button <?= $user_status === 'active' ? 'suspend' : 'reactivate' ?>"><i class="fa-solid <?= $user_status === 'active' ? 'fa-user-slash' : 'fa-user-check' ?>"></i> <?= $user_status === 'active' ? 'Suspend' : 'Reactivate' ?></button>
                                                </form>
                                                <form method="POST" class="account-confirm-form" data-action-label="Delete account permanently" data-action-message="Are you sure you want to delete this account and its bookings?">
                                                    <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <input type="hidden" name="delete_user" value="1">
                                                    <button type="submit" class="account-delete-button"><i class="fa-solid fa-trash-can"></i> Delete</button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" style="text-align:center; color:#94a3b8; padding:50px;">No registered users found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p id="noUserMatches" style="display:none; margin:18px 0 0; color:#94a3b8; text-align:center;">No accounts match your search and filters.</p>
            <div class="user-table-pagination">
                <span id="usersPageSummary">Showing 0 of 0 accounts</span>
                <div>
                    <button type="button" id="usersPreviousPage" aria-label="Previous customer page">Previous</button>
                    <span id="usersPageNumber">1 / 1</span>
                    <button type="button" id="usersNextPage" aria-label="Next customer page">Next</button>
                </div>
            </div>
        </div>

        <!-- Customer modals -->
        <div id="viewCustomerModal" class="account-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="viewCustomerTitle">
            <div class="account-modal-card account-profile-modal">
                <div class="account-modal-header">
                    <div><span class="account-modal-kicker">ACCOUNT PROFILE</span><h2 id="viewCustomerTitle">User Profile</h2></div>
                    <button type="button" class="account-modal-close" id="closeViewCustomer" aria-label="Close user profile">&times;</button>
                </div>
                <div class="account-profile-summary">
                    <span class="account-profile-avatar" id="viewCustomerInitial"></span>
                    <div><strong id="viewCustomerName"></strong><small id="viewCustomerUsername"></small></div>
                </div>
                <dl class="account-profile-details">
                    <div><dt>Email</dt><dd id="viewCustomerEmail"></dd></div>
                    <div><dt>Phone</dt><dd id="viewCustomerPhone"></dd></div>
                    <div><dt>Role</dt><dd id="viewCustomerRole"></dd></div>
                    <div><dt>Status</dt><dd id="viewCustomerStatus"></dd></div>
                    <div><dt>Member since</dt><dd id="viewCustomerSince"></dd></div>
                    <div><dt>Activity</dt><dd id="viewCustomerActivity"></dd></div>
                </dl>
                <div class="account-modal-actions">
                    <a id="openFullCustomerProfile" class="account-cancel-button" href="#">Open full profile</a>
                    <button type="button" class="account-save-button" id="closeViewCustomerButton">Done</button>
                </div>
            </div>
        </div>
        <div id="editCustomerModal" class="account-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="editCustomerTitle">
            <form method="POST" class="account-modal-card">
                <div class="account-modal-header">
                    <div><span class="account-modal-kicker">CUSTOMER PROFILE</span><h2 id="editCustomerTitle">Edit Account</h2></div>
                    <button type="button" class="account-modal-close" onclick="closeCustomerModal()" aria-label="Close edit customer dialog">&times;</button>
                </div>
                <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                <input type="hidden" name="user_id" id="edit_customer_id">
                <input type="hidden" name="update_user" value="1">
                <div class="account-form-grid">
                    <label>Full name<input type="text" name="name" id="edit_customer_name" maxlength="100" required></label>
                    <label>Username<input type="text" name="username" id="edit_customer_username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._\x2D]+" required></label>
                    <label>Email address<input type="email" name="email" id="edit_customer_email" maxlength="100" required></label>
                    <label>Phone<input type="text" name="phone" id="edit_customer_phone" maxlength="20"></label>
                    <label>Role<select name="role" id="edit_customer_role"><option value="member">Customer</option><option value="admin">Admin</option></select></label>
                    <label>Verification<select name="is_verified" id="edit_customer_verified"><option value="1">Verified</option><option value="0">Unverified</option></select></label>
                    <label>Account status<select name="account_status" id="edit_customer_status"><option value="active">Active</option><option value="suspended">Suspended</option></select></label>
                </div>
                <div class="account-modal-actions">
                    <button type="button" class="account-cancel-button" onclick="closeCustomerModal()">Cancel</button>
                    <button type="submit" class="account-save-button"><i class="fa-solid fa-check"></i> Save Changes</button>
                </div>
            </form>
        </div>

        <div id="createCustomerModal" class="account-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="createCustomerTitle">
            <form method="POST" class="account-modal-card">
                <div class="account-modal-header">
                    <div><span class="account-modal-kicker">NEW CUSTOMER</span><h2 id="createCustomerTitle">Add User</h2></div>
                    <button type="button" class="account-modal-close" onclick="closeCreateCustomerModal()" aria-label="Close add user dialog">&times;</button>
                </div>
                <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                <div class="account-form-grid">
                    <label>Full name<input type="text" name="name" maxlength="100" required></label>
                    <label>Email address<input type="email" name="email" maxlength="100" required></label>
                    <label>Phone<input type="text" name="phone" maxlength="20"></label>
                    <label>Role<select name="role"><option value="member">Customer</option><option value="admin">Admin</option></select></label>
                    <label class="account-password-field">Temporary password<div class="account-password-control"><input id="temporaryCustomerPassword" type="password" name="password" minlength="8" autocomplete="new-password" required><button type="button" class="account-password-toggle" data-password-toggle="temporaryCustomerPassword" aria-label="Show password"><i class="fa-regular fa-eye" aria-hidden="true"></i></button></div></label>
                </div>
                <div class="account-modal-actions">
                    <button type="button" class="account-cancel-button" onclick="closeCreateCustomerModal()">Cancel</button>
                    <button type="submit" name="create_user" class="account-save-button"><i class="fa-solid fa-user-plus"></i> Create Account</button>
                </div>
            </form>
        </div>

        <div id="accountActionModal" class="account-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="accountActionTitle">
            <div class="account-modal-card account-confirm-card">
                <div class="account-modal-header">
                    <div><span class="account-modal-kicker">CONFIRM ACTION</span><h2 id="accountActionTitle">Confirm action</h2></div>
                    <button type="button" class="account-modal-close" id="closeAccountAction" aria-label="Close confirmation dialog">&times;</button>
                </div>
                <p id="accountActionMessage" class="account-confirm-message"></p>
                <div class="account-modal-actions">
                    <button type="button" class="account-cancel-button" id="cancelAccountAction">Cancel</button>
                    <button type="button" class="account-save-button" id="confirmAccountAction">Confirm</button>
                </div>
            </div>
        </div>

        <section id="reviewsTab" class="tab-pane pro-card" style="padding:24px;<?= $active_tab === 'reviewsTab' ? '' : ' display:none;' ?>">
            <div class="dashboard-insight-heading"><div><span class="admin-section-eyebrow">CUSTOMER VOICE</span><h2>Review Moderation</h2><p>New ratings and reviews remain hidden until approved.</p></div><span class="admin-side-count"><?= (int)$pending_reviews ?> pending</span></div>
            <?php if (!$review_moderation_rows): ?>
                <p class="empty-activity">No reviews are waiting for moderation.</p>
            <?php else: ?>
                <div class="review-moderation-list">
                <?php foreach ($review_moderation_rows as $review): ?>
                    <article class="review-moderation-card">
                        <div class="review-moderation-meta"><strong><?= $h($review['movie_title']) ?></strong><span><?= $h($review['customer_name']) ?> · <?= number_format((float)$review['rating'], 1) ?>/5 · <?= $h(ucfirst((string)$review['review_status'])) ?></span></div>
                        <p><?= nl2br($h((string)$review['review'])) ?></p>
                        <form method="post" class="review-moderation-actions">
                            <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                            <input type="hidden" name="review_id" value="<?= (int)$review['id'] ?>">
                            <button type="submit" name="moderate_movie_review" value="1" class="account-save-button" onclick="this.form.review_status.value='approved'"><i class="fa-solid fa-check"></i> Approve</button>
                            <button type="submit" name="moderate_movie_review" value="1" class="account-cancel-button" onclick="this.form.review_status.value='rejected'"><i class="fa-solid fa-xmark"></i> Reject</button>
                            <input type="hidden" name="review_status" value="">
                        </form>
                    </article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- REPORTS (sales report + user reports, both inside reportsTab) -->
        <div id="reportsTab" class="tab-pane pro-card" style="padding:24px;<?= $active_tab === 'reportsTab' ? '' : ' display:none;' ?>">

            <section class="operational-reports-card">
                <div class="reports-toolbar">
                    <div>
                        <span class="admin-section-eyebrow">THEATER PERFORMANCE</span>
                        <h2 style="margin:4px 0 6px; color:#fff;">Ticket Sales Report</h2>
                        <p style="margin:0; color:#94a3b8;">Movie-wise bookings and paid ticket sales from <?= $h($report_start_date->format('M d, Y')) ?> to <?= $h($report_end_date->modify('-1 day')->format('M d, Y')) ?>.</p>
                    </div>
                    <button type="button" class="report-export-button" onclick="exportMovieReport()"><i class="fa-solid fa-file-csv"></i> Export CSV</button>
                </div>
                <form method="GET" class="operational-report-filters">
                    <input type="hidden" name="tab" value="reportsTab">
                    <label>Reporting period
                        <select name="report_period" class="report-status-filter">
                            <option value="daily" <?= $report_period === 'daily' ? 'selected' : '' ?>>Daily</option>
                            <option value="weekly" <?= $report_period === 'weekly' ? 'selected' : '' ?>>Weekly</option>
                            <option value="monthly" <?= $report_period === 'monthly' ? 'selected' : '' ?>>Monthly</option>
                        </select>
                    </label>
                    <label>Movie
                        <select name="report_movie" class="report-status-filter">
                            <option value="0">All movies</option>
                            <?php if ($report_movie_options): ?>
                                <?php while ($report_movie = $report_movie_options->fetch_assoc()): ?>
                                    <option value="<?= (int)$report_movie['id'] ?>" <?= $report_movie_id === (int)$report_movie['id'] ? 'selected' : '' ?>><?= $h($report_movie['title']) ?></option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </label>
                    <button type="submit" class="report-action-btn"><i class="fa-solid fa-filter"></i> Apply Filters</button>
                    <label class="report-inline-search">Search report rows<input type="search" id="movieReportSearch" placeholder="Search movie title"></label>
                </form>
                <div class="report-summary-grid">
                    <div><small>Registered Customers</small><strong><?= $total_customers ?></strong></div>
                    <div><small>Active Accounts</small><strong><?= $active_customers ?></strong></div>
                    <div><small>Suspended Accounts</small><strong><?= $suspended_customers ?></strong></div>
                    <div><small>Deleted Accounts</small><strong><?= $deleted_customers ?></strong></div>
                    <div><small>Bookings</small><strong><?= (int)$report_totals['bookings'] ?></strong></div>
                    <div><small>Tickets Sold</small><strong><?= (int)$report_totals['tickets'] ?></strong></div>
                    <div><small>Paid Sales</small><strong>Rs. <?= number_format((float)$report_totals['revenue'], 2) ?></strong></div>
                </div>
                <div class="table-responsive">
                    <table class="pro-table" id="movieReportTable">
                        <thead><tr><th>Movie</th><th>Bookings</th><th>Tickets Sold</th><th>Paid Sales</th><th>Share</th></tr></thead>
                        <tbody>
                        <?php if ($movie_report_rows): ?>
                            <?php foreach ($movie_report_rows as $movie_report_row):
                                $report_share = $report_totals['tickets'] > 0 ? (int)round(((int)$movie_report_row['ticket_count'] / $report_totals['tickets']) * 100) : 0;
                            ?>
                                <tr data-movie-report-search="<?= $h(strtolower((string)$movie_report_row['title'])) ?>">
                                    <td><?= $h($movie_report_row['title']) ?></td>
                                    <td><?= (int)$movie_report_row['booking_count'] ?></td>
                                    <td><?= (int)$movie_report_row['ticket_count'] ?></td>
                                    <td>Rs. <?= number_format((float)$movie_report_row['revenue'], 2) ?></td>
                                    <td><div class="report-share-track" aria-label="<?= $report_share ?> percent of tickets"><span style="width:<?= $report_share ?>%;"></span></div><?= $report_share ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="table-empty">No active booking data for this period and filter.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <p id="noMovieReportMatches" class="table-empty" style="display:none;">No movie report rows match your search.</p>
            </section>

            <div class="reports-toolbar">
                <div>
                    <h2 style="margin:0 0 6px; color:#fff;">User Reports</h2>
                    <p style="margin:0; color:#94a3b8;">Review customer-submitted issues and update their status.</p>
                </div>
                <label class="report-filter-label">Filter status
                    <select id="reportStatusFilter" class="report-status-filter" onchange="filterReports()">
                        <option value="all">All reports</option>
                        <option value="pending">Pending</option>
                        <option value="reviewed">Reviewed</option>
                        <option value="resolved">Resolved</option>
                    </select>
                </label>
            </div>
            <div class="table-responsive report-table-wrap">
                <table class="pro-table report-table" id="reportsTable">
                    <thead><tr><th>ID</th><th>Submitted By</th><th>Subject &amp; Details</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php if ($reports_list && $reports_list->num_rows > 0): ?>
                            <?php while ($report = $reports_list->fetch_assoc()):
                                $report_status = in_array($report['status'], ['Pending', 'Reviewed', 'Resolved'], true) ? $report['status'] : 'Pending';
                            ?>
                                <tr data-report-status="<?= $h(strtolower($report_status)) ?>">
                                    <td>#<?= (int)$report['id'] ?></td>
                                    <td>
                                        <strong style="color:#fff;"><?= $h($report['user_name'] ?: 'Guest') ?></strong>
                                        <?php if (!empty($report['user_email'])): ?><span class="report-user-email"><?= $h($report['user_email']) ?></span><?php endif; ?>
                                    </td>
                                    <td class="report-detail-cell">
                                        <strong style="color:#e2e8f0;"><?= $h($report['subject']) ?></strong>
                                        <details><summary>View full report</summary><p class="report-message"><?= nl2br($h($report['message'])) ?></p></details>
                                        <?php if (!empty($report['admin_note'])): ?><p class="report-note-preview"><strong>Admin note:</strong> <?= nl2br($h($report['admin_note'])) ?></p><?php endif; ?>
                                    </td>
                                    <td><span class="report-status-badge <?= $h(strtolower($report_status)) ?>"><?= $h($report_status) ?></span></td>
                                    <td><?= $h(date('M d, Y H:i', strtotime($report['created_at']))) ?></td>
                                    <td>
                                        <form method="POST" class="report-update-form">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                                            <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                                            <label class="sr-only" for="report-status-<?= (int)$report['id'] ?>">Report status</label>
                                            <select id="report-status-<?= (int)$report['id'] ?>" name="report_status" class="report-status-filter">
                                                <?php foreach (['Pending', 'Reviewed', 'Resolved'] as $status_option): ?>
                                                    <option value="<?= $status_option ?>" <?= $report_status === $status_option ? 'selected' : '' ?>><?= $status_option ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <label class="sr-only" for="report-note-<?= (int)$report['id'] ?>">Admin note</label>
                                            <textarea id="report-note-<?= (int)$report['id'] ?>" name="admin_note" rows="2" placeholder="Optional admin note"><?= $h($report['admin_note'] ?? '') ?></textarea>
                                            <button type="submit" name="update_report" class="report-action-btn">Save review</button>
                                        </form>
                                        <form method="POST" onsubmit="return confirm('Delete this report permanently?');">
                                            <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                                            <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                                            <button type="submit" name="delete_report" class="report-delete-btn"><i class="fa-solid fa-trash-can"></i> Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr class="no-reports-row"><td colspan="6" style="text-align:center; color:#94a3b8; padding:50px;">No user reports have been submitted.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p id="noFilteredReports" style="display:none; color:#94a3b8; padding:20px; text-align:center;">No reports match this status.</p>
        </div>

    </main>

    <!-- Screenshot modal -->
    <div id="screenshotModal" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;">
        <div class="pro-card" style="width:100%; max-width:520px; max-height:90vh; display:flex; flex-direction:column; padding:24px; text-align:center;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid var(--pro-border); padding-bottom:12px;">
                <h3 style="color:#fff; font-size:18px; margin:0;"><i class="fa-solid fa-receipt" style="color:var(--accent-primary); margin-right:8px;"></i> Payment Screenshot Viewer</h3>
                <button onclick="closeScreenshotModal()" aria-label="Close" style="background:none; border:none; color:#94a3b8; font-size:20px; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div style="overflow-y:auto; flex-grow:1; display:flex; justify-content:center; align-items:center;">
                <img id="modalImageSrc" src="" alt="Payment Screenshot" style="max-width:100%; max-height:70vh; border-radius:10px; border:1px solid var(--pro-border); object-fit:contain;">
            </div>
            <div style="margin-top:18px;">
                <a id="downloadImageBtn" href="" target="_blank" rel="noopener" class="btn btn-outline btn-sm" style="font-size:13px; border-radius:8px; padding:8px 16px;"><i class="fa-solid fa-arrow-up-right-from-square"></i> Open Original Image</a>
            </div>
        </div>
    </div>
    <div id="profilePreviewModal" style="display:none; position:fixed; inset:0; z-index:10000; background:rgba(0,0,0,.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;" role="dialog" aria-modal="true" aria-label="Customer profile picture preview">
        <button type="button" id="closeProfilePreview" aria-label="Close profile picture preview" style="position:absolute; top:24px; right:28px; border:0; background:transparent; color:#fff; font-size:30px; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
        <img id="profilePreviewImage" class="profile-preview-image" src="" alt="Customer profile picture">
    </div>

    <?php
    $movie_modal_input = 'background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius:10px; padding:12px;';
    $movie_modal_label = 'color:#94a3b8; font-size:13px; font-weight:600;';
    foreach (['add' => ['addMovieModal', 'fa-plus-circle', 'Add New Movie', 'add_movie', 'fa-check', 'Save & Publish Movie', ''],
              'edit' => ['editMovieModal', 'fa-pen-to-square', 'Edit Movie Details', 'edit_movie', 'fa-floppy-disk', 'Update Movie Details', 'edit_']] as $mode => $cfg):
        [$modal_id, $modal_icon, $modal_title, $submit_name, $submit_icon, $submit_label, $p] = $cfg;
        $is_add = $mode === 'add';
    ?>
    <div id="<?= $modal_id ?>" style="display:none; position:fixed; inset:0; z-index:999; background:rgba(0,0,0,.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;">
        <div class="pro-card" style="width:100%; max-width:650px; max-height:90vh; overflow-y:auto; padding:35px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; border-bottom:1px solid var(--pro-border); padding-bottom:15px;">
                <h3 style="color:#fff; margin:0; font-size:20px;"><i class="fa-solid <?= $modal_icon ?>" style="color:#6366f1; margin-right:8px;"></i> <?= $modal_title ?></h3>
                <button type="button" onclick="document.getElementById('<?= $modal_id ?>').style.display='none'" aria-label="Close" style="background:none; border:none; color:#94a3b8; font-size:22px; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>">
                <?php if (!$is_add): ?><input type="hidden" name="movie_id" id="edit_id"><?php endif; ?>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:18px;">
                    <div class="form-group" style="grid-column:1/-1;"><label class="form-label" style="<?= $movie_modal_label ?>">Movie Title *</label><input type="text" name="title" <?= $is_add ? '' : 'id="edit_title"' ?> class="form-control" style="<?= $movie_modal_input ?>" required></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Genre *</label><input type="text" name="genre" <?= $is_add ? '' : 'id="edit_genre"' ?> class="form-control" style="<?= $movie_modal_input ?>" required></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Language</label><input type="text" name="language" <?= $is_add ? '' : 'id="edit_language"' ?> maxlength="50" class="form-control" style="<?= $movie_modal_input ?>"></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Duration (Mins) *</label><input type="number" name="duration" <?= $is_add ? '' : 'id="edit_duration"' ?> class="form-control" style="<?= $movie_modal_input ?>" required></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Director</label><input type="text" name="director" <?= $is_add ? '' : 'id="edit_director"' ?> maxlength="150" class="form-control" style="<?= $movie_modal_input ?>"></div>
                    <div class="form-group" style="grid-column:1/-1;"><label class="form-label" style="<?= $movie_modal_label ?>">Cast</label><textarea name="cast_members" <?= $is_add ? '' : 'id="edit_cast_members"' ?> maxlength="5000" class="form-control" style="<?= $movie_modal_input ?>" rows="2"></textarea></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Ticket Price (Rs.) *</label><input type="number" step="0.01" name="price" <?= $is_add ? '' : 'id="edit_price"' ?> class="form-control" style="<?= $movie_modal_input ?>" required></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Base Rating (0 - 5)</label><input type="number" min="0" max="5" step="0.1" name="rating" <?= $is_add ? 'value="4.5"' : 'id="edit_rating"' ?> class="form-control" style="<?= $movie_modal_input ?>"></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Screening / Release Date</label><input type="date" name="release_date" <?= $is_add ? '' : 'id="edit_release_date"' ?> class="form-control" style="<?= $movie_modal_input ?>"></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Preorder Start Date (Optional)</label><input type="date" name="preorder_start_date" <?= $is_add ? '' : 'id="edit_preorder_start_date"' ?> class="form-control" style="<?= $movie_modal_input ?>"></div>
                    <div class="form-group" style="grid-column:1/-1;"><label class="form-label" style="<?= $movie_modal_label ?>">Poster Image URL</label><input type="url" name="poster_image" <?= $is_add ? '' : 'id="edit_poster"' ?> class="form-control" style="<?= $movie_modal_input ?>"></div>
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="<?= $movie_modal_label ?>">Upload Poster (JPG, PNG, WEBP · max 5 MB)</label>
                        <input type="file" name="poster_file" <?= $is_add ? 'id="add_poster_file"' : 'id="edit_poster_file"' ?> class="form-control movie-poster-upload" accept="image/jpeg,image/png,image/webp" style="<?= $movie_modal_input ?>">
                        <img <?= $is_add ? 'id="add_poster_preview"' : 'id="edit_poster_preview"' ?> src="assets/images/movie-poster-placeholder.svg" alt="Poster preview" onerror="this.onerror=null;this.src='assets/images/movie-poster-placeholder.svg'" style="display:block;width:90px;height:128px;object-fit:cover;border-radius:8px;margin-top:10px;border:1px solid var(--pro-border);">
                    </div>
                    <div class="form-group" style="grid-column:1/-1;"><label class="form-label" style="<?= $movie_modal_label ?>">YouTube Trailer URL (optional)</label><input type="url" name="trailer_url" <?= $is_add ? '' : 'id="edit_trailer"' ?> placeholder="Leave blank to show Trailer Coming Soon" class="form-control" style="<?= $movie_modal_input ?>"></div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Movie Status</label>
                        <select name="status" <?= $is_add ? '' : 'id="edit_status"' ?> class="form-control" style="<?= $movie_modal_input ?>">
                            <option value="now_showing" style="background:#0f1420;">Now Showing</option>
                            <option value="coming_soon" style="background:#0f1420;">Coming Soon</option>
                        </select>
                    </div>
                    <div class="form-group"><label class="form-label" style="<?= $movie_modal_label ?>">Legacy showtime text (not live availability)</label><input type="text" name="show_times" <?= $is_add ? '' : 'id="edit_show_times"' ?> class="form-control" style="<?= $movie_modal_input ?>"><small>Only dated records in Manage Showtimes are bookable.</small></div>
                    <div class="form-group" style="grid-column:1/-1;"><label class="form-label" style="<?= $movie_modal_label ?>">Description</label><textarea name="description" <?= $is_add ? '' : 'id="edit_desc"' ?> class="form-control" style="<?= $movie_modal_input ?>" rows="3"></textarea></div>
                </div>
                <button type="submit" name="<?= $submit_name ?>" class="btn btn-accent btn-lg" style="width:100%; margin-top:20px; border-radius:12px; font-weight:700; background:linear-gradient(135deg,#6366f1,#4f46e5); padding:14px;"><i class="fa-solid <?= $submit_icon ?>"></i> <?= $submit_label ?></button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>

    <script>
    function toggleAdminSidebar() {
        const isOpen = document.body.classList.toggle('admin-sidebar-open');
        document.getElementById('adminMenuToggle').setAttribute('aria-expanded', String(isOpen));
    }
    function closeAdminSidebar() {
        document.body.classList.remove('admin-sidebar-open');
        document.getElementById('adminMenuToggle').setAttribute('aria-expanded', 'false');
    }
    const adminThemeSelect = document.getElementById('adminThemeSelect');
    const adminThemeToggle = document.getElementById('adminThemeToggle');
    function updateAdminThemeToggle() {
        const isDark = document.documentElement.dataset.theme === 'dark';
        adminThemeToggle.innerHTML = `<i class="fa-solid ${isDark ? 'fa-moon' : 'fa-sun'}"></i>`;
        adminThemeToggle.setAttribute('aria-label', `Change color theme, currently ${isDark ? 'dark' : 'light'}`);
    }
    adminThemeSelect.addEventListener('change', () => requestAnimationFrame(updateAdminThemeToggle));
    adminThemeToggle.addEventListener('click', () => {
        adminThemeSelect.value = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        adminThemeSelect.dispatchEvent(new Event('change', { bubbles: true }));
        requestAnimationFrame(updateAdminThemeToggle);
    });
    updateAdminThemeToggle();

    /* Customer modals */
    function openCustomerModal(user) {
        document.getElementById('edit_customer_id').value = user.id;
        document.getElementById('edit_customer_name').value = user.name || '';
        document.getElementById('edit_customer_username').value = user.username || '';
        document.getElementById('edit_customer_email').value = user.email || '';
        document.getElementById('edit_customer_phone').value = user.phone || '';
        document.getElementById('edit_customer_role').value = user.role || 'member';
        document.getElementById('edit_customer_verified').value = String(user.is_verified);
        document.getElementById('edit_customer_status').value = user.account_status || 'active';
        document.getElementById('editCustomerModal').dataset.originalStatus = user.account_status || 'active';
        document.getElementById('editCustomerModal').style.display = 'flex';
        document.getElementById('edit_customer_name').focus();
    }
    function closeCustomerModal() { document.getElementById('editCustomerModal').style.display = 'none'; }
    function openCreateCustomerModal() {
        document.getElementById('createCustomerModal').style.display = 'flex';
        document.querySelector('#createCustomerModal input[name="name"]').focus();
    }
    function closeCreateCustomerModal() { document.getElementById('createCustomerModal').style.display = 'none'; }

    document.querySelectorAll('.account-edit-button').forEach((button) => {
        button.addEventListener('click', () => openCustomerModal(JSON.parse(button.dataset.user)));
    });
    ['viewCustomerModal', 'editCustomerModal', 'createCustomerModal'].forEach((id) => {
        document.getElementById(id).addEventListener('click', (event) => {
            if (event.target.id === id) document.getElementById(id).style.display = 'none';
        });
    });
    function openCustomerProfile(user) {
        document.getElementById('viewCustomerInitial').textContent = (user.name || '?').trim().charAt(0).toUpperCase();
        document.getElementById('viewCustomerName').textContent = user.name || 'Unknown user';
        document.getElementById('viewCustomerUsername').textContent = '@' + (user.username || 'member');
        document.getElementById('viewCustomerEmail').textContent = user.email || 'Not provided';
        document.getElementById('viewCustomerPhone').textContent = user.phone || 'Not provided';
        document.getElementById('viewCustomerRole').textContent = user.role === 'admin' ? 'Administrator' : 'Member';
        document.getElementById('viewCustomerStatus').textContent = user.account_status === 'suspended' ? 'Suspended' : 'Active';
        document.getElementById('viewCustomerSince').textContent = user.member_since || 'Unknown';
        document.getElementById('viewCustomerActivity').textContent = `${user.booking_count || 0} bookings · ${user.ticket_count || 0} tickets`;
        document.getElementById('openFullCustomerProfile').href = `admin_customer.php?id=${encodeURIComponent(user.id)}`;
        document.getElementById('viewCustomerModal').style.display = 'flex';
        document.getElementById('closeViewCustomerButton').focus();
    }
    function closeCustomerProfile() { document.getElementById('viewCustomerModal').style.display = 'none'; }
    document.querySelectorAll('.account-profile-button').forEach((button) => {
        button.addEventListener('click', () => openCustomerProfile(JSON.parse(button.dataset.user)));
    });
    document.getElementById('closeViewCustomer').addEventListener('click', closeCustomerProfile);
    document.getElementById('closeViewCustomerButton').addEventListener('click', closeCustomerProfile);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeCustomerModal(); closeCreateCustomerModal(); closeCustomerProfile(); closeAdminSidebar(); closeAccountActionModal();
        }
    });

    /* Confirmation dialog (suspend / reactivate / delete) */
    let pendingAccountForm = null;
    const accountActionModal = document.getElementById('accountActionModal');
    function openAccountActionConfirmation(form, label, message) {
        pendingAccountForm = form;
        document.getElementById('accountActionTitle').textContent = label;
        document.getElementById('accountActionMessage').textContent = message;
        const submitButton = form.querySelector('[type="submit"]');
        document.getElementById('confirmAccountAction').textContent = submitButton ? submitButton.innerText.trim() : 'Confirm';
        accountActionModal.style.display = 'flex';
    }
    function closeAccountActionModal() { accountActionModal.style.display = 'none'; pendingAccountForm = null; }
    document.querySelectorAll('.account-confirm-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            openAccountActionConfirmation(form, form.dataset.actionLabel, form.dataset.actionMessage);
        });
    });
    document.querySelector('#editCustomerModal form').addEventListener('submit', (event) => {
        const previousStatus = document.getElementById('editCustomerModal').dataset.originalStatus;
        const nextStatus = document.getElementById('edit_customer_status').value;
        if (previousStatus !== nextStatus) {
            event.preventDefault();
            const action = nextStatus === 'suspended' ? 'Suspend account' : 'Reactivate account';
            const message = nextStatus === 'suspended'
                ? 'This customer will not be able to sign in until the account is reactivated.'
                : 'This customer will regain access to their account.';
            openAccountActionConfirmation(event.currentTarget, action, message);
        }
    });
    document.getElementById('cancelAccountAction').addEventListener('click', closeAccountActionModal);
    document.getElementById('closeAccountAction').addEventListener('click', closeAccountActionModal);
    accountActionModal.addEventListener('click', (event) => { if (event.target === accountActionModal) closeAccountActionModal(); });
    document.getElementById('confirmAccountAction').addEventListener('click', () => {
        if (pendingAccountForm) HTMLFormElement.prototype.submit.call(pendingAccountForm);
    });

    /* Users table: search, filter, sort, pagination */
    let activeUserFilter = 'all';
    let activeUserSort = { column: 0, direction: -1 };
    let usersPage = 1;
    const usersPageSize = 10;
    const usersSearch = document.getElementById('usersSearch');
    function filterUsersTable() {
        const query = usersSearch.value.trim().toLowerCase();
        const rows = Array.from(document.querySelectorAll('#usersTable tbody tr[data-user-search]'));
        const matchingRows = rows.filter((row) => {
            const matchesQuery = row.dataset.userSearch.includes(query);
            const matchesFilter = activeUserFilter === 'all'
                || (activeUserFilter === 'admin' && row.dataset.userRole === 'admin')
                || row.dataset.userStatus === activeUserFilter;
            return matchesQuery && matchesFilter;
        });
        matchingRows.sort((left, right) => {
            const leftValue = left.cells[activeUserSort.column].innerText.trim();
            const rightValue = right.cells[activeUserSort.column].innerText.trim();
            if (activeUserSort.column === 0) return (Number(leftValue.replace('#', '')) - Number(rightValue.replace('#', ''))) * activeUserSort.direction;
            if (activeUserSort.column === 5) return (Date.parse(leftValue) - Date.parse(rightValue)) * activeUserSort.direction;
            return leftValue.localeCompare(rightValue, undefined, { numeric: true, sensitivity: 'base' }) * activeUserSort.direction;
        });
        const pageCount = Math.max(1, Math.ceil(matchingRows.length / usersPageSize));
        usersPage = Math.min(usersPage, pageCount);
        const firstVisible = (usersPage - 1) * usersPageSize;
        const visibleRows = new Set(matchingRows.slice(firstVisible, firstVisible + usersPageSize));
        const tbody = document.querySelector('#usersTable tbody');
        matchingRows.forEach((row) => tbody.appendChild(row));
        rows.forEach((row) => { row.style.display = visibleRows.has(row) ? '' : 'none'; });
        document.getElementById('noUserMatches').style.display = rows.length > 0 && matchingRows.length === 0 ? 'block' : 'none';
        document.getElementById('usersResultSummary').textContent = `Showing ${Math.min(visibleRows.size, matchingRows.length)} of ${rows.length} total registered accounts`;
        document.getElementById('usersPageSummary').textContent = matchingRows.length === 0
            ? 'Showing 0 of 0 accounts'
            : `Showing ${firstVisible + 1}–${Math.min(firstVisible + usersPageSize, matchingRows.length)} of ${matchingRows.length} accounts`;
        document.getElementById('usersPageNumber').textContent = `${usersPage} / ${pageCount}`;
        document.getElementById('usersPreviousPage').disabled = usersPage <= 1;
        document.getElementById('usersNextPage').disabled = usersPage >= pageCount;
    }
    usersSearch.addEventListener('input', () => { usersPage = 1; filterUsersTable(); });
    document.getElementById('usersPreviousPage').addEventListener('click', () => { usersPage = Math.max(1, usersPage - 1); filterUsersTable(); });
    document.getElementById('usersNextPage').addEventListener('click', () => { usersPage++; filterUsersTable(); });
    document.querySelectorAll('#usersTable thead th').forEach((header, index) => {
        if (index === 7) return;
        header.tabIndex = 0;
        header.setAttribute('role', 'button');
        header.addEventListener('click', () => {
            activeUserSort = activeUserSort.column === index
                ? { column: index, direction: activeUserSort.direction * -1 }
                : { column: index, direction: 1 };
            usersPage = 1;
            filterUsersTable();
        });
        header.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); header.click(); }
        });
    });
    document.querySelectorAll('.user-filter-pill').forEach((button) => {
        button.addEventListener('click', () => {
            activeUserFilter = button.dataset.userFilter;
            usersPage = 1;
            document.querySelectorAll('.user-filter-pill').forEach((pill) => pill.classList.remove('active'));
            button.classList.add('active');
            document.querySelectorAll('.user-filter-pill').forEach((pill) => pill.setAttribute('aria-pressed', String(pill === button)));
            filterUsersTable();
        });
    });
    filterUsersTable();

    /* Activity chart metric switch */
    document.getElementById('activityMetric').addEventListener('change', (event) => {
        const metric = event.target.value;
        const columns = document.querySelectorAll('.activity-chart-column');
        let maximum = 1;
        columns.forEach((column) => maximum = Math.max(maximum, Number(column.dataset[metric]) || 0));
        columns.forEach((column) => {
            const value = Number(column.dataset[metric]) || 0;
            column.querySelector('.activity-chart-value').textContent = String(value);
            column.querySelector('.activity-chart-bar').style.height = `${Math.max(4, Math.round((value / maximum) * 100))}%`;
        });
    });

    /* Tickets filter */
    function filterTicketTable() {
        const query = document.getElementById('ticketSearch').value.trim().toLowerCase();
        const status = document.getElementById('ticketStatusFilter').value;
        let visible = 0;
        document.querySelectorAll('#ticketsTable tbody tr[data-ticket-search]').forEach((row) => {
            const matches = row.dataset.ticketSearch.includes(query) && (status === 'all' || row.dataset.ticketStatus === status);
            row.style.display = matches ? '' : 'none';
            if (matches) visible++;
        });
        document.getElementById('noTicketMatches').style.display = visible === 0 ? 'block' : 'none';
    }
    document.getElementById('ticketSearch').addEventListener('input', filterTicketTable);
    document.getElementById('ticketStatusFilter').addEventListener('change', filterTicketTable);

    /* Archive search */
    const archiveSearch = document.getElementById('archiveSearch');
    if (archiveSearch) {
        archiveSearch.addEventListener('input', () => {
            const query = archiveSearch.value.trim().toLowerCase();
            let totalVisible = 0;
            document.querySelectorAll('[data-archive-group]').forEach((group) => {
                let groupVisible = 0;
                group.querySelectorAll('tr[data-archive-search]').forEach((row) => {
                    const matches = row.dataset.archiveSearch.includes(query);
                    row.style.display = matches ? '' : 'none';
                    if (matches) groupVisible++;
                });
                group.style.display = groupVisible > 0 ? '' : 'none';
                if (query !== '' && groupVisible > 0) group.open = true;
                totalVisible += groupVisible;
            });
            const empty = document.getElementById('noArchiveMatches');
            if (empty) empty.style.display = totalVisible === 0 ? 'block' : 'none';
        });
    }

    /* Sales report */
    document.getElementById('movieReportSearch').addEventListener('input', () => {
        const query = document.getElementById('movieReportSearch').value.trim().toLowerCase();
        let visible = 0;
        document.querySelectorAll('#movieReportTable tbody tr[data-movie-report-search]').forEach((row) => {
            const matches = row.dataset.movieReportSearch.includes(query);
            row.style.display = matches ? '' : 'none';
            if (matches) visible++;
        });
        document.getElementById('noMovieReportMatches').style.display = visible === 0 ? 'block' : 'none';
    });
    function exportMovieReport() {
        const table = document.getElementById('movieReportTable');
        const rows = [Array.from(table.querySelectorAll('thead th')).map((cell) => cell.innerText.trim())];
        table.querySelectorAll('tbody tr[data-movie-report-search]').forEach((row) => {
            if (row.style.display === 'none') return;
            rows.push(Array.from(row.cells).map((cell) => cell.innerText.trim()));
        });
        const csv = rows.map((row) => row.map((value) => {
            const safeValue = /^\s*[=+\-@]/.test(value) ? `'${value}` : value;
            return `"${safeValue.replace(/"/g, '""')}"`;
        }).join(',')).join('\r\n');
        const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = 'theater-movie-sales-report.csv';
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    /* Movies */
    function openEditModal(movie) {
        document.getElementById('edit_id').value = movie.id;
        document.getElementById('edit_title').value = movie.title || '';
        document.getElementById('edit_genre').value = movie.genre || '';
        document.getElementById('edit_language').value = movie.language || '';
        document.getElementById('edit_duration').value = movie.duration || 120;
        document.getElementById('edit_director').value = movie.director || '';
        document.getElementById('edit_cast_members').value = movie.cast_members || '';
        document.getElementById('edit_price').value = movie.price ?? 0;
        document.getElementById('edit_rating').value = movie.rating ?? 4.5;
        document.getElementById('edit_release_date').value = movie.release_date || '';
        document.getElementById('edit_preorder_start_date').value = movie.preorder_start_date || '';
        document.getElementById('edit_poster').value = movie.poster_image || '';
        const posterPreview = document.getElementById('edit_poster_preview');
        posterPreview.src = movie.poster_image || movie.poster_url || 'assets/images/movie-poster-placeholder.svg';
        document.getElementById('edit_poster_file').value = '';
        document.getElementById('edit_trailer').value = movie.trailer_url || '';
        document.getElementById('edit_status').value = movie.status || 'now_showing';
        document.getElementById('edit_show_times').value = movie.show_times || '';
        document.getElementById('edit_desc').value = movie.description || '';
        document.getElementById('editMovieModal').style.display = 'flex';
    }

    document.querySelectorAll('.movie-poster-upload').forEach((input) => {
        input.addEventListener('change', () => {
            const previewId = input.id === 'add_poster_file' ? 'add_poster_preview' : 'edit_poster_preview';
            const preview = document.getElementById(previewId);
            if (input.files && input.files[0]) {
                preview.src = URL.createObjectURL(input.files[0]);
            }
        });
    });

    const preorderDatePicker = document.getElementById('preorderDate');
    function updatePreorderLinks() {
        const selectedDate = preorderDatePicker.value;
        if (!selectedDate) return;
        document.querySelectorAll('.movie-preorder-link[data-movie-id]').forEach((link) => {
            const params = new URLSearchParams({
                movie_id: link.dataset.movieId,
                mode: 'preorder',
                date: selectedDate
            });
            link.href = `book.php?${params.toString()}`;
        });
    }
    preorderDatePicker.addEventListener('change', updatePreorderLinks);
    updatePreorderLinks();

    /* Bookings */
    function filterBookingsTable() {
        const filter = document.getElementById('bookingSearch').value.toLowerCase();
        document.querySelectorAll('#bookingsTable tbody tr').forEach((row) => {
            row.style.display = row.innerText.toLowerCase().includes(filter) ? '' : 'none';
        });
    }
    function submitBookingStatus(form, select) {
        const cancelling = form.elements.booking_status.value === 'cancelled' || form.elements.payment_status.value === 'Refunded';
        if (cancelling && !confirm('Cancel this ticket? Its seats will be released and the ticket moves to the Archive Box.')) {
            window.location.reload();
            return;
        }
        form.submit();
    }

    /* Reports */
    function filterReports() {
        const filter = document.getElementById('reportStatusFilter').value;
        const rows = document.querySelectorAll('#reportsTable tbody tr[data-report-status]');
        let visibleCount = 0;
        rows.forEach((row) => {
            const matches = filter === 'all' || row.dataset.reportStatus === filter;
            row.style.display = matches ? '' : 'none';
            if (matches) visibleCount++;
        });
        document.getElementById('noFilteredReports').style.display = rows.length > 0 && visibleCount === 0 ? 'block' : 'none';
    }

    /* Screenshot viewer */
    function openScreenshotModal(imageUrl) {
        document.getElementById('modalImageSrc').src = imageUrl;
        document.getElementById('downloadImageBtn').href = imageUrl;
        document.getElementById('screenshotModal').style.display = 'flex';
    }
    function closeScreenshotModal() {
        document.getElementById('screenshotModal').style.display = 'none';
        document.getElementById('modalImageSrc').src = '';
    }
    const profilePreviewModal = document.getElementById('profilePreviewModal');
    function closeProfilePreview() {
        profilePreviewModal.style.display = 'none';
        document.getElementById('profilePreviewImage').src = '';
    }
    document.querySelectorAll('.user-avatar-preview').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('profilePreviewImage').src = button.dataset.profileSrc;
            profilePreviewModal.style.display = 'flex';
        });
    });
    document.getElementById('closeProfilePreview').addEventListener('click', closeProfilePreview);
    profilePreviewModal.addEventListener('click', (event) => {
        if (event.target === profilePreviewModal) closeProfilePreview();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeProfilePreview();
    });
    </script>
<script defer src="assets/js/password-toggle.js"></script>
</body>
</html>