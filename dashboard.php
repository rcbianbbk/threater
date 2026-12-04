<?php
$page_title = "Admin Dashboard | Cine Premiere Pro";
include 'db.php';
date_default_timezone_set('Asia/Kathmandu');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin']) && !(($_SESSION['admin_logged'] ?? false) === true && !empty($_SESSION['admin_user']))) {
    header("Location: admin_login.php");
    exit();
}

$msg = "";
$err = "";
$csrf_token = $_SESSION['admin_csrf_token'] ?? '';
if (!is_string($csrf_token) || strlen($csrf_token) !== 64) {
    $csrf_token = bin2hex(random_bytes(32));
    $_SESSION['admin_csrf_token'] = $csrf_token;
}

$active_tab = $_GET['tab'] ?? 'overviewTab';
if (!in_array($active_tab, ['overviewTab', 'usersTab', 'moviesTab', 'bookingsTab', 'ticketsTab', 'reportsTab'], true)) {
    $active_tab = 'overviewTab';
}

if (isset($_SESSION['admin_flash']) && is_array($_SESSION['admin_flash'])) {
    $flash = $_SESSION['admin_flash'];
    $msg = ($flash['type'] ?? '') === 'success' ? (string)($flash['message'] ?? '') : '';
    $err = ($flash['type'] ?? '') === 'error' ? (string)($flash['message'] ?? '') : '';
    unset($_SESSION['admin_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($csrf_token, (string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(403);
    exit('Your session expired or this request could not be verified. Reload the page and try again.');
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
    header('Location: dashboard.php?tab=' . rawurlencode($tab));
    exit();
}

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
        $create_stmt = $conn->prepare("INSERT INTO users (name, username, email, phone, password, role, is_verified, account_status) VALUES (?, ?, ?, ?, ?, ?, 1, 'active')");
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
        $update_stmt = $conn->prepare("UPDATE users SET name = ?, username = ?, email = ?, phone = ?, role = ?, is_verified = ?, account_status = ? WHERE id = ?");
        $update_stmt->bind_param("sssssisi", $name, $username, $email, $phone, $role, $is_verified, $account_status, $user_id);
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
        $status_stmt = $conn->prepare("UPDATE users SET account_status = ? WHERE id = ?");
        $status_stmt->bind_param("si", $account_status, $user_id);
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
        if (!$booking_stmt) {
            throw new RuntimeException('Unable to prepare related booking cleanup.');
        }
        $booking_stmt->bind_param("i", $user_id);
        $booking_stmt->execute();

        $notification_stmt = $conn->prepare("DELETE FROM notifications WHERE user_id = ?");
        if (!$notification_stmt) {
            throw new RuntimeException('Unable to prepare related notification cleanup.');
        }
        $notification_stmt->bind_param("i", $user_id);
        $notification_stmt->execute();

        $delete_stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        if (!$delete_stmt) {
            throw new RuntimeException('Unable to prepare the customer account deletion.');
        }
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

// Movie Add Logic
if (isset($_POST['add_movie'])) {
    $title = trim((string)($_POST['title'] ?? ''));
    $genre = trim((string)($_POST['genre'] ?? ''));
    $duration = filter_var($_POST['duration'] ?? null, FILTER_VALIDATE_INT);
    $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
    $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_FLOAT);
    $release_date = trim((string)($_POST['release_date'] ?? ''));
    $release_date = $release_date === '' ? null : $release_date;
    $poster_image = trim((string)($_POST['poster_image'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $trailer_url = trim((string)($_POST['trailer_url'] ?? ''));
    $show_times = trim((string)($_POST['show_times'] ?? ''));
    $status = trim((string)($_POST['status'] ?? ''));

    if ($title === '' || strlen($title) > 200 || $genre === '' || strlen($genre) > 100
        || $duration === false || $duration < 1 || $price === false || $price < 0
        || $rating === false || $rating < 0 || $rating > 10
        || !theaterIsValidReleaseDate($release_date)
        || !in_array($status, ['now_showing', 'coming_soon'], true)
        || !theaterYouTubeVideoId($trailer_url) || strlen($poster_image) > 500
        || strlen($description) > 65535 || $show_times === '' || strlen($show_times) > 255) {
        $err = 'Enter valid movie details and a direct YouTube trailer URL.';
    } else {
        try {
            $stmt = $conn->prepare("INSERT INTO movies (title, genre, duration, price, release_date, poster_image, description, rating, trailer_url, show_times, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssidsssdsss", $title, $genre, $duration, $price, $release_date, $poster_image, $description, $rating, $trailer_url, $show_times, $status);
            if ($stmt->execute()) {
                $msg = "Movie added successfully!";
            } else {
                error_log('Admin movie creation failed: ' . $stmt->error);
                $err = 'Unable to save the movie. Please try again.';
            }
            $stmt->close();
        } catch (mysqli_sql_exception $exception) {
            error_log('Admin movie creation failed: ' . $exception->getMessage());
            $err = 'Unable to save the movie. Please try again.';
        }
    }
}

// Movie Edit Logic
if (isset($_POST['edit_movie'])) {
    $movie_id = filter_var($_POST['movie_id'] ?? null, FILTER_VALIDATE_INT);
    $title = trim((string)($_POST['title'] ?? ''));
    $genre = trim((string)($_POST['genre'] ?? ''));
    $duration = filter_var($_POST['duration'] ?? null, FILTER_VALIDATE_INT);
    $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT);
    $rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_FLOAT);
    $release_date = trim((string)($_POST['release_date'] ?? ''));
    $release_date = $release_date === '' ? null : $release_date;
    $poster_image = trim((string)($_POST['poster_image'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $trailer_url = trim((string)($_POST['trailer_url'] ?? ''));
    $show_times = trim((string)($_POST['show_times'] ?? ''));
    $status = trim((string)($_POST['status'] ?? ''));

    if ($movie_id === false || $movie_id < 1 || $title === '' || strlen($title) > 200
        || $genre === '' || strlen($genre) > 100 || $duration === false || $duration < 1
        || $price === false || $price < 0 || $rating === false || $rating < 0 || $rating > 10
        || !theaterIsValidReleaseDate($release_date)
        || !in_array($status, ['now_showing', 'coming_soon'], true)
        || !theaterYouTubeVideoId($trailer_url) || strlen($poster_image) > 500
        || strlen($description) > 65535 || $show_times === '' || strlen($show_times) > 255) {
        $err = 'Enter valid movie details and a direct YouTube trailer URL.';
    } else {
        try {
            $stmt = $conn->prepare("UPDATE movies SET title=?, genre=?, duration=?, price=?, release_date=?, poster_image=?, description=?, rating=?, trailer_url=?, show_times=?, status=? WHERE id=?");
            $stmt->bind_param("ssidsssdsssi", $title, $genre, $duration, $price, $release_date, $poster_image, $description, $rating, $trailer_url, $show_times, $status, $movie_id);
            if ($stmt->execute()) {
                $msg = "Movie updated successfully!";
            } else {
                error_log('Admin movie update failed: ' . $stmt->error);
                $err = 'Unable to update the movie. Please try again.';
            }
            $stmt->close();
        } catch (mysqli_sql_exception $exception) {
            error_log('Admin movie update failed: ' . $exception->getMessage());
            $err = 'Unable to update the movie. Please try again.';
        }
    }
}

// Movie Delete Logic
if (isset($_POST['delete_movie'])) {
    $stmt = $conn->prepare("DELETE FROM movies WHERE id = ?");
    $stmt->bind_param("i", $_POST['movie_id']);
    $stmt->execute();
    redirectAdminWithFlash('moviesTab', 'success', 'Movie deleted successfully.');
}

// Booking Payment Status Update
if (isset($_POST['update_payment_status'])) {
    $payment_status = trim((string)($_POST['payment_status'] ?? ''));
    $booking_status = strtolower(trim((string)($_POST['booking_status'] ?? 'active')));
    $booking_id = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT);
    if (!in_array($payment_status, ['Success', 'Verified', 'Pending', 'Refunded'], true)
        || !in_array($booking_status, ['active', 'cancelled'], true)
        || $booking_id === false || $booking_id < 1) {
        redirectAdminWithFlash('bookingsTab', 'error', 'Choose a valid booking and status.');
    }

    if ($booking_status === 'cancelled' || $payment_status === 'Refunded') {
        $booking_status = 'cancelled';
        $payment_status = 'Refunded';
    } else {
        $booking_status = 'Active';
    }

    $stmt = $conn->prepare("UPDATE bookings SET status = ?, payment_status = ? WHERE id = ?");
    $stmt->bind_param("ssi", $booking_status, $payment_status, $booking_id);
    $stmt->execute();
    redirectAdminWithFlash('bookingsTab', 'success', 'Booking and payment statuses were updated.');
}

// KPI Stats Calculation
$total_revenue_res = $conn->query("SELECT COALESCE(SUM(total_amount), 0) as total FROM bookings WHERE LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled') AND LOWER(TRIM(COALESCE(payment_status, ''))) IN ('success', 'verified')");
$total_revenue = $total_revenue_res ? $total_revenue_res->fetch_assoc()['total'] : 0;

$total_bookings_res = $conn->query("SELECT COUNT(*) as cnt FROM bookings WHERE LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled') AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')");
$total_bookings = $total_bookings_res ? $total_bookings_res->fetch_assoc()['cnt'] : 0;

$active_movies_res = $conn->query("SELECT COUNT(*) as cnt FROM movies WHERE status IS NULL OR TRIM(status) = '' OR LOWER(TRIM(status)) IN ('now_showing', 'now showing', 'now-showing')");
$active_movies = $active_movies_res ? $active_movies_res->fetch_assoc()['cnt'] : 0;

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
$total_tickets_res = $conn->query("
    SELECT COALESCE(SUM(
        CASE WHEN seat_number IS NULL OR TRIM(seat_number) = '' THEN 0
        ELSE 1 + LENGTH(seat_number) - LENGTH(REPLACE(seat_number, ',', '')) END
    ), 0) AS cnt
    FROM bookings
    WHERE LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
");
$total_tickets = $total_tickets_res ? (int)$total_tickets_res->fetch_assoc()['cnt'] : 0;
$total_reports_res = $conn->query("SELECT COUNT(*) as cnt FROM reports");
$total_reports = $total_reports_res ? $total_reports_res->fetch_assoc()['cnt'] : 0;
$pending_reports_res = $conn->query("SELECT COUNT(*) as cnt FROM reports WHERE status = 'Pending'");
$pending_reports = $pending_reports_res ? $pending_reports_res->fetch_assoc()['cnt'] : 0;
$recent_registrations = $conn->query("SELECT id, name, username, email, profile_image, created_at FROM users WHERE LOWER(TRIM(COALESCE(role, 'member'))) NOT IN ('admin', 'super_admin', 'administrator') ORDER BY created_at DESC, id DESC LIMIT 6");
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
    SELECT DATE(booking_date) AS day,
           COUNT(*) AS bookings,
           COALESCE(SUM(CASE WHEN seat_number IS NULL OR TRIM(seat_number) = '' THEN 0
               ELSE 1 + LENGTH(seat_number) - LENGTH(REPLACE(seat_number, ',', '')) END), 0) AS tickets
    FROM bookings
    WHERE LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
      AND booking_date >= ? AND booking_date < ?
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
$movie_report_result = $movie_report_stmt->get_result();
$movie_report_rows = $movie_report_result->fetch_all(MYSQLI_ASSOC);
$movie_report_stmt->close();
$report_totals = ['bookings' => 0, 'tickets' => 0, 'revenue' => 0.0];
foreach ($movie_report_rows as $movie_report_row) {
    $report_totals['bookings'] += (int)$movie_report_row['booking_count'];
    $report_totals['tickets'] += (int)$movie_report_row['ticket_count'];
    $report_totals['revenue'] += (float)$movie_report_row['revenue'];
}
$report_movie_options = $conn->query("SELECT id, title FROM movies ORDER BY title ASC");

// Data Fetching
$movies = $conn->query("SELECT * FROM movies ORDER BY id DESC");
$bookings = $conn->query("
    SELECT b.*, u.name as user_name, u.email as user_email, m.title as movie_title
    FROM bookings b
    JOIN users u ON b.user_id = u.id
    JOIN movies m ON b.movie_id = m.id
    ORDER BY b.id DESC
");
$tickets = $conn->query("
    SELECT b.id, b.ticket_code, b.seat_number, b.show_time, b.status, b.payment_status, b.booking_date,
           u.name AS user_name, u.email AS user_email, m.title AS movie_title
    FROM bookings b
    INNER JOIN users u ON u.id = b.user_id
    INNER JOIN movies m ON m.id = b.movie_id
    ORDER BY b.booking_date DESC, b.id DESC
");
$users_list = $conn->query("SELECT id, name, username, email, phone, profile_image, role, is_verified, account_status, created_at FROM users ORDER BY id DESC");
$users_rows = $users_list ? $users_list->fetch_all(MYSQLI_ASSOC) : [];
$user_activity = [];
$user_activity_result = $conn->query("
    SELECT user_id,
           COUNT(*) AS booking_count,
           COALESCE(SUM(1 + LENGTH(seat_number) - LENGTH(REPLACE(seat_number, ',', ''))), 0) AS ticket_count
    FROM bookings
    WHERE LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')
    GROUP BY user_id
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
    $user_filter_counts[$account_status === 'suspended' ? 'suspended' : 'active']++;
    if (isProtectedCustomerAccount($account_row, $protected_admin_user_ids)) {
        $user_filter_counts['admins']++;
    }
}
$admin_page_titles = [
    'overviewTab' => ['Dashboard', 'Platform overview and live theater operations.'],
    'usersTab' => ['Customer Management', 'Manage customer profiles, account access, and registration details.'],
    'moviesTab' => ['Movies Management', 'Manage releases, screenings, and movie metadata.'],
    'bookingsTab' => ['Booking Management', 'Review customer bookings, payments, and refunds.'],
    'ticketsTab' => ['Ticket Management', 'Search ticket records and review ticket status and history.'],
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
        (function () {
            var preference = 'system';
            try {
                var stored = localStorage.getItem('theater-theme');
                if (['system', 'light', 'dark'].indexOf(stored) !== -1) preference = stored;
            } catch (error) {
                preference = 'system';
            }
            var dark = preference === 'dark'
                || (preference === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.themePreference = preference;
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        })();
    </script>
    <script defer src="assets/js/theme-switcher.js"></script>
    <title><?= $page_title ?></title>
    <!-- CSS & FontAwesome -->
    <link rel="stylesheet" href="assets/css/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --pro-bg: #05070b;
            --pro-surface: rgba(15, 20, 32, 0.75);
            --pro-surface-hover: rgba(22, 29, 47, 0.85);
            --pro-border: rgba(255, 255, 255, 0.08);
            --accent-primary: #6366f1;
        }

        body {
            background-color: var(--pro-bg) !important;
            font-family: 'Inter', sans-serif;
            color: #f8fafc;
            margin: 0;
            padding: 0 0 0 260px;
            position: relative;
            overflow-x: hidden;
            -webkit-font-smoothing: antialiased;
            min-height: 100vh;
        }

        .admin-sidebar {
            position: fixed;
            inset: 0 auto 0 0;
            z-index: 1200;
            display: flex;
            flex-direction: column;
            width: 260px;
            padding: 24px 16px 18px;
            border-right: 1px solid rgba(148, 163, 184, 0.12);
            background: rgba(8, 11, 18, 0.96);
            box-sizing: border-box;
        }

        .admin-sidebar-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 8px 26px;
            border-bottom: 1px solid rgba(148, 163, 184, 0.12);
        }

        .admin-sidebar-brand-icon {
            display: grid;
            width: 42px;
            height: 42px;
            place-items: center;
            border-radius: 12px;
            background: linear-gradient(135deg, #7c3aed, #4f46e5);
            color: #fff;
            font-size: 18px;
        }

        .admin-sidebar-brand strong {
            display: block;
            color: #f8fafc;
            font: 800 14px 'Outfit', sans-serif;
            letter-spacing: 0.2px;
        }

        .admin-sidebar-brand small {
            display: block;
            margin-top: 4px;
            color: #64748b;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 1.2px;
        }

        .admin-sidebar-label {
            padding: 24px 10px 10px;
            color: #64748b;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.2px;
        }

        .admin-side-nav {
            display: grid;
            gap: 5px;
        }

        .admin-side-link,
        .admin-sidebar-utility a,
        .admin-sidebar-utility button {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            min-height: 44px;
            padding: 0 12px;
            border: 1px solid transparent;
            border-radius: 10px;
            color: #94a3b8;
            font-size: 13px;
            font-weight: 650;
            text-decoration: none;
            transition: background 0.18s ease, color 0.18s ease;
        }

        .admin-sidebar-utility form { margin:0; }
        .admin-sidebar-utility button { width:100%; background:transparent; cursor:pointer; font:inherit; text-align:left; }

        .admin-side-link > span:first-child,
        .admin-sidebar-utility a > span,
        .admin-sidebar-utility button > span {
            display: flex;
            align-items: center;
            gap: 11px;
        }

        .admin-side-link i,
        .admin-sidebar-utility i {
            width: 18px;
            text-align: center;
        }

        .admin-side-link:hover,
        .admin-sidebar-utility a:hover,
        .admin-sidebar-utility button:hover,
        .admin-side-link.active {
            color: #fff;
            background: rgba(99, 102, 241, 0.14);
        }

        .admin-side-link.active {
            border-color: rgba(99, 102, 241, 0.22);
            box-shadow: inset 3px 0 #818cf8;
        }

        .admin-side-count {
            min-width: 24px;
            padding: 3px 7px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.12);
            color: #cbd5e1;
            font-size: 10px;
            text-align: center;
        }

        .admin-sidebar-utility {
            display: grid;
            gap: 5px;
            margin-top: auto;
            padding-top: 18px;
            border-top: 1px solid rgba(148, 163, 184, 0.12);
        }

        .admin-sidebar-utility a.sign-out,
        .admin-sidebar-utility button.sign-out {
            color: #f87171;
        }

        .admin-sidebar-backdrop {
            display: none;
        }

        .admin-menu-toggle {
            display: none;
            width: 40px;
            height: 40px;
            border: 1px solid var(--pro-border);
            border-radius: 10px;
            background: rgba(255,255,255,0.04);
            color: #e2e8f0;
            font-size: 16px;
            cursor: pointer;
        }

        .admin-topbar-left,
        .admin-topbar-actions,
        .admin-indicator,
        .admin-profile-pill {
            display: flex;
            align-items: center;
        }

        .admin-topbar-left {
            gap: 14px;
        }

        .admin-topbar-actions {
            gap: 12px;
        }

        .admin-indicator {
            gap: 7px;
            color: #94a3b8;
            font-size: 11px;
            font-weight: 700;
        }

        .admin-indicator .online-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #34d399;
            box-shadow: 0 0 12px rgba(52, 211, 153, 0.7);
        }

        .admin-notification-link {
            position: relative;
            display: grid;
            width: 40px;
            height: 40px;
            place-items: center;
            border: 1px solid var(--pro-border);
            border-radius: 10px;
            color: #cbd5e1;
            text-decoration: none;
        }

        .admin-notification-link span {
            position: absolute;
            top: -5px;
            right: -5px;
            min-width: 16px;
            height: 16px;
            padding: 0 3px;
            border: 2px solid #0b0f19;
            border-radius: 999px;
            background: #ef4444;
            color: #fff;
            font-size: 9px;
            line-height: 12px;
            text-align: center;
        }

        .admin-profile-pill {
            gap: 10px;
            padding: 5px 12px 5px 6px;
            border: 1px solid var(--pro-border);
            border-radius: 999px;
            background: rgba(255,255,255,0.035);
        }

        .admin-profile-avatar {
            display: grid;
            width: 32px;
            height: 32px;
            place-items: center;
            border-radius: 50%;
            background: linear-gradient(135deg, #7c3aed, #4f46e5);
            color: #fff;
            font-size: 12px;
            font-weight: 800;
        }

        .admin-profile-pill strong {
            color: #f8fafc;
            font-size: 11px;
        }

        .admin-profile-pill small {
            display: block;
            margin-top: 2px;
            color: #64748b;
            font-size: 9px;
        }

        .admin-section-eyebrow {
            margin-bottom: 5px;
            color: #818cf8;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.4px;
        }

        .admin-page-title {
            margin: 0 0 6px;
            color: #f8fafc;
            font: 800 28px 'Outfit', sans-serif;
        }

        .admin-page-subtitle {
            margin: 0;
            color: #94a3b8;
            font-size: 13px;
        }

        .admin-page-actions {
            display: flex;
            align-items: center;
            gap: 9px;
            flex-wrap: wrap;
        }

        .system-active-pill,
        .refresh-button,
        .primary-page-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            min-height: 39px;
            padding: 8px 12px;
            border-radius: 9px;
            font-size: 11px;
            font-weight: 750;
            white-space: nowrap;
        }

        .system-active-pill {
            border: 1px solid rgba(16, 185, 129, 0.24);
            background: rgba(16, 185, 129, 0.1);
            color: #34d399;
        }

        .refresh-button {
            border: 1px solid var(--pro-border);
            background: rgba(255,255,255,0.03);
            color: #cbd5e1;
            cursor: pointer;
        }

        .primary-page-action {
            border: 0;
            background: linear-gradient(135deg, #6366f1, #4f46e5);
            color: #fff;
            box-shadow: 0 7px 18px rgba(79,70,229,0.22);
            cursor: pointer;
        }

        .registered-accounts-heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 12px;
            margin-bottom: 18px;
        }

        .registered-accounts-heading h2 {
            margin: 0 0 5px;
            color: #f8fafc;
            font-size: 18px;
        }

        .registered-accounts-heading p {
            margin: 0;
            color: #64748b;
            font-size: 12px;
        }

        .admin-stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 16px;
            margin: -20px 0 28px;
        }

        .admin-stat-card {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
            padding: 18px;
            border: 1px solid var(--pro-border);
            border-radius: 15px;
            background: rgba(15, 20, 32, 0.72);
        }

        .admin-stat-icon {
            display: grid;
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            place-items: center;
            border-radius: 12px;
            background: rgba(99, 102, 241, 0.14);
            color: #a5b4fc;
        }

        .admin-stat-icon.active { background: rgba(16, 185, 129, 0.13); color: #6ee7b7; }
        .admin-stat-icon.suspended { background: rgba(245, 158, 11, 0.13); color: #fbbf24; }
        .admin-stat-icon.deleted { background: rgba(239, 68, 68, 0.13); color: #fca5a5; }
        .admin-stat-icon.tickets { background: rgba(6, 182, 212, 0.13); color: #67e8f9; }
        .admin-stat-card small { display:block; color:#94a3b8; font-size:11px; }
        .admin-stat-card strong { display:block; margin-top:5px; color:#f8fafc; font-size:20px; }

        .dashboard-insight-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 28px;
        }

        .dashboard-insight-card {
            min-width: 0;
            padding: 22px;
        }

        .dashboard-insight-heading,
        .ticket-management-toolbar,
        .ticket-filters,
        .user-table-pagination,
        .user-table-pagination > div {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .dashboard-insight-heading h2,
        .ticket-management-toolbar h2 {
            margin: 4px 0 0;
            color: #f8fafc;
            font-size: 17px;
        }

        .dashboard-insight-heading > a,
        #ticketsTable a {
            color: #a5b4fc;
            font-size: 12px;
            text-decoration: none;
        }

        .activity-chart {
            display: grid;
            grid-template-columns: repeat(7, minmax(24px, 1fr));
            align-items: end;
            gap: 12px;
            height: 190px;
            margin-top: 20px;
            padding-top: 12px;
        }

        .activity-chart-column {
            display: flex;
            height: 100%;
            flex-direction: column;
            align-items: center;
            justify-content: flex-end;
            gap: 7px;
            color: #94a3b8;
            font-size: 11px;
        }

        .activity-chart-value { color:#c7d2fe; font-size:10px; font-weight:700; }
        .activity-chart-track { display:flex; width:100%; height:130px; align-items:flex-end; overflow:hidden; border-radius:8px; background:rgba(148,163,184,.08); }
        .activity-chart-bar { display:block; width:100%; min-height:4px; border-radius:8px 8px 2px 2px; background:linear-gradient(180deg,#818cf8,#4f46e5); transition:height .25s ease; }
        .recent-registration-list,.recent-activity-list { display:flex; flex-direction:column; gap:13px; margin-top:18px; }
        .recent-registration { display:flex; align-items:center; gap:11px; color:inherit; text-decoration:none; }
        .recent-registration img,.recent-registration-avatar { display:grid; width:36px; height:36px; flex:0 0 36px; place-items:center; object-fit:cover; border-radius:50%; background:#312e81; color:#c7d2fe; font-weight:700; }
        .recent-registration strong,.recent-registration small,.recent-activity-item strong,.recent-activity-item small { display:block; }
        .recent-registration strong,.recent-activity-item strong { color:#e2e8f0; font-size:12px; }
        .recent-registration small,.recent-activity-item small { margin-top:4px; color:#94a3b8; font-size:10px; }
        .recent-activity-item { display:flex; align-items:flex-start; gap:10px; }
        .recent-activity-dot { width:8px; height:8px; flex:0 0 8px; margin-top:4px; border-radius:50%; background:#818cf8; }
        .empty-activity,.table-empty { color:#94a3b8; font-size:13px; text-align:center; }

        .user-profile-link { color:#f8fafc; font-weight:700; text-decoration:none; }
        .user-profile-link:hover { color:#a5b4fc; }
        .muted-cell { color:#64748b; font-size:11px; }
        #usersTable thead th[role="button"] { cursor:pointer; user-select:none; }
        #usersTable thead th[role="button"]:hover { color:#a5b4fc; }
        .user-table-pagination { margin-top:18px; color:#94a3b8; font-size:12px; }
        .user-table-pagination button,.report-export-button {
            padding:9px 12px;
            border:1px solid var(--pro-border);
            border-radius:9px;
            background:rgba(255,255,255,.04);
            color:#e2e8f0;
            cursor:pointer;
        }
        .user-table-pagination button:disabled { opacity:.4; cursor:not-allowed; }

        .ticket-management-toolbar { margin-bottom:20px; flex-wrap:wrap; }
        .ticket-management-toolbar p { margin:5px 0 0; color:#94a3b8; font-size:12px; }
        .ticket-filters input,.ticket-filters select,.operational-report-filters input {
            min-width:190px;
            padding:10px 12px;
            border:1px solid var(--pro-border);
            border-radius:9px;
            background:#0b1220;
            color:#e2e8f0;
        }
        .ticket-user-email { display:block; margin-top:3px; color:#94a3b8; font-size:10px; }

        .operational-reports-card {
            margin-bottom:22px;
            padding:22px;
            border:1px solid var(--pro-border);
            border-radius:16px;
            background:rgba(15,20,32,.72);
        }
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

        .overview-settings-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            padding: 22px 24px;
            border: 1px solid var(--pro-border);
            border-radius: 16px;
            background: rgba(15, 20, 32, 0.72);
        }

        .overview-settings-card h2 {
            margin: 3px 0 6px;
            color: #f8fafc;
            font-size: 18px;
        }

        .overview-settings-card p {
            margin: 0;
            color: #94a3b8;
            font-size: 12px;
        }

        .overview-settings-card code {
            color: #c4b5fd;
        }

        .overview-setting-status {
            padding: 8px 11px;
            border-radius: 999px;
            background: rgba(16, 185, 129, 0.12);
            color: #34d399;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .users-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .users-search {
            position: relative;
            width: min(100%, 360px);
        }

        .users-search i {
            position: absolute;
            top: 50%;
            left: 13px;
            color: #64748b;
            transform: translateY(-50%);
        }

        .users-search input {
            width: 100%;
            min-height: 42px;
            padding: 10px 12px 10px 38px;
            border: 1px solid var(--pro-border);
            border-radius: 10px;
            background: rgba(5, 7, 11, 0.7);
            color: #f8fafc;
            font: inherit;
            font-size: 12px;
            box-sizing: border-box;
        }

        .user-filter-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
        }

        .user-filter-pill {
            min-height: 36px;
            padding: 7px 11px;
            border: 1px solid var(--pro-border);
            border-radius: 999px;
            background: rgba(255,255,255,0.03);
            color: #94a3b8;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }

        .user-filter-pill.active {
            border-color: rgba(129, 140, 248, 0.45);
            background: rgba(99, 102, 241, 0.18);
            color: #c7d2fe;
        }

        .user-filter-pill span {
            margin-left: 5px;
            opacity: 0.75;
        }

        .user-profile-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 190px;
        }

        .user-avatar-initial {
            display: grid;
            width: 36px;
            height: 36px;
            flex: 0 0 36px;
            place-items: center;
            border: 1px solid rgba(129, 140, 248, 0.25);
            border-radius: 50%;
            background: rgba(99, 102, 241, 0.16);
            color: #c7d2fe;
            font-size: 13px;
            font-weight: 800;
        }

        .user-profile-meta strong,
        .user-profile-meta small {
            display: block;
        }

        .user-profile-meta strong {
            color: #f8fafc;
        }

        .user-profile-meta small {
            max-width: 190px;
            margin-top: 3px;
            color: #64748b;
            font-size: 11px;
            overflow-wrap: anywhere;
        }

        .user-role-badge {
            display: inline-flex;
            padding: 5px 9px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.12);
            color: #cbd5e1;
            font-size: 10px;
            font-weight: 800;
        }

        .user-role-badge.admin {
            background: rgba(168, 85, 247, 0.15);
            color: #d8b4fe;
        }

        .user-activity-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 8px;
            border-radius: 999px;
            background: rgba(56, 189, 248, 0.1);
            color: #7dd3fc;
            font-size: 10px;
            font-weight: 700;
        }

        .booking-status-badge {
            display: block;
            width: max-content;
            max-width: 100%;
            padding: 5px 8px;
            border: 1px solid rgba(16, 185, 129, 0.22);
            border-radius: 999px;
            background: rgba(16, 185, 129, 0.1);
            color: #34d399;
            font-size: 10px;
            font-weight: 800;
        }

        .booking-status-badge.cancelled {
            border-color: rgba(239, 68, 68, 0.35);
            background: rgba(220, 38, 38, 0.14);
            color: #ef4444;
        }

        .booking-status-badge.payment {
            border-color: rgba(148, 163, 184, 0.2);
            background: rgba(148, 163, 184, 0.08);
            color: #cbd5e1;
        }

        .booking-status-form {
            display: grid;
            gap: 5px;
            min-width: 128px;
            margin-top: 7px;
        }

        .booking-status-form select {
            width: 100%;
            min-height: 34px;
            padding: 5px 7px;
            border: 1px solid var(--status-color, var(--pro-border));
            border-radius: 7px;
            background: var(--status-background, rgba(5, 7, 11, 0.75));
            color: var(--status-color, #cbd5e1);
            font-size: 10px;
            font-weight: 700;
        }

        /* --- LIVE DYNAMIC BACKGROUND GLOW EFFECTS --- */
        .live-bg-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            overflow: hidden;
            z-index: -1;
            pointer-events: none;
        }

        .glow-orb {
            position: absolute;
            border-radius: 50%;
            filter: blur(120px);
            opacity: 0.35;
            animation: floatGlow 12s infinite alternate ease-in-out;
        }

        .orb-1 {
            width: 450px;
            height: 450px;
            background: #6366f1;
            top: -100px;
            left: -100px;
            animation-duration: 14s;
        }

        .orb-2 {
            width: 500px;
            height: 500px;
            background: #a855f7;
            bottom: -150px;
            right: -100px;
            animation-duration: 18s;
            animation-delay: -3s;
        }

        .orb-3 {
            width: 350px;
            height: 350px;
            background: #06b6d4;
            top: 40%;
            left: 30%;
            animation-duration: 10s;
            animation-delay: -6s;
            opacity: 0.2;
        }

        @keyframes floatGlow {
            0% {
                transform: translate(0px, 0px) scale(1);
            }
            50% {
                transform: translate(60px, 80px) scale(1.15);
            }
            100% {
                transform: translate(-40px, 50px) scale(0.9);
            }
        }

        h1, h2, h3, h4, h5 { font-family: 'Outfit', sans-serif; }

        /* Pro Admin Topbar with Glassmorphism */
        .pro-topbar {
            background: rgba(11, 15, 25, 0.65);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--pro-border);
            padding: 18px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }

        .pro-logo {
            display: flex;
            align-items: center;
            gap: 14px;
            font-size: 21px;
            font-weight: 800;
            color: #fff;
            letter-spacing: -0.5px;
        }
        .pro-logo-icon {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #6366f1, #a855f7);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 18px;
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.4);
        }

        .pro-badge {
            background: linear-gradient(135deg, rgba(99,102,241,0.2), rgba(168,85,247,0.2));
            color: #a5b4fc;
            border: 1px solid rgba(99, 102, 241, 0.3);
            font-size: 10px;
            padding: 4px 10px;
            border-radius: 6px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        /* Container */
        .pro-container {
            max-width: 1500px;
            margin: 35px auto;
            padding: 0 30px 80px 30px;
            position: relative;
            z-index: 1;
        }

        /* Luxury Glass Cards */
        .pro-card {
            background: var(--pro-surface);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--pro-border);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.4);
            transition: transform 0.3s ease, border-color 0.3s ease;
        }

        .pro-card:hover {
            border-color: rgba(99, 102, 241, 0.25);
        }

        /* Pro Custom Tabs */
        .pro-tabs-wrapper {
            display: flex;
            gap: 12px;
            margin-bottom: 30px;
            background: rgba(11, 15, 25, 0.5);
            backdrop-filter: blur(12px);
            padding: 8px;
            border-radius: 14px;
            border: 1px solid var(--pro-border);
            width: fit-content;
        }

        .pro-tab-btn {
            background: transparent;
            border: none;
            color: #94a3b8;
            padding: 12px 22px;
            font-size: 14px;
            font-weight: 600;
            border-radius: 10px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.25s ease;
            font-family: 'Outfit', sans-serif;
        }

        .pro-tab-btn:hover {
            color: #fff;
            background: rgba(255, 255, 255, 0.04);
        }

        .pro-tab-btn.active {
            background: linear-gradient(135deg, #6366f1, #4f46e5);
            color: #fff;
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.35);
        }

        /* Pro Table Enhancements */
        .pro-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .pro-table th {
            background: rgba(5, 7, 11, 0.6);
            color: #94a3b8;
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            padding: 16px 18px;
            border-bottom: 1px solid var(--pro-border);
            font-family: 'Outfit', sans-serif;
        }

        .pro-table td {
            padding: 16px 18px;
            border-bottom: 1px solid var(--pro-border);
            font-size: 14px;
            color: #cbd5e1;
            vertical-align: middle;
        }

        .pro-table tbody tr {
            transition: background 0.2s ease;
        }

        .pro-table tbody tr:hover {
            background: var(--pro-surface-hover);
        }

        .table-responsive {
            max-width: 100%;
            overflow-x: auto;
        }

        #usersTab .pro-table {
            min-width: 1040px;
        }

        .account-actions {
            display: flex;
            align-items: center;
            gap: 7px;
            min-width: 330px;
        }

        .account-actions form {
            margin: 0;
        }

        .account-edit-button,
        .account-status-button,
        .account-delete-button {
            min-height: 36px;
            padding: 8px 10px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
            cursor: pointer;
        }

        .account-edit-button {
            color: #c4b5fd;
            background: rgba(139, 92, 246, 0.12);
            border: 1px solid rgba(139, 92, 246, 0.28);
        }

        .account-status-button {
            color: #fbbf24;
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.25);
        }

        .account-status-button.reactivate {
            color: #34d399;
            background: rgba(16, 185, 129, 0.1);
            border-color: rgba(16, 185, 129, 0.25);
        }

        .account-delete-button {
            color: #f87171;
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.25);
            min-height: 44px;
            padding: 10px 12px;
        }

        .account-badge {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: 5px 9px;
            font-size: 11px;
            font-weight: 700;
        }

        .account-badge.active,
        .account-badge.verified {
            color: #34d399;
            background: rgba(16, 185, 129, 0.12);
        }

        .account-badge.suspended,
        .account-badge.unverified {
            color: #fbbf24;
            background: rgba(245, 158, 11, 0.12);
        }

        .account-modal {
            position: fixed;
            inset: 0;
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 18px;
            overflow-y: auto;
            background: rgba(2, 4, 10, 0.82);
            backdrop-filter: blur(10px);
        }

        .account-modal-card {
            width: min(100%, 620px);
            max-height: calc(100dvh - 36px);
            overflow-y: auto;
            padding: 24px;
            border: 1px solid rgba(99, 102, 241, 0.26);
            border-radius: 18px;
            background: #0e131f;
            box-shadow: 0 24px 70px rgba(0, 0, 0, 0.55);
        }

        .account-modal-header,
        .account-modal-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .account-modal-header {
            margin-bottom: 20px;
        }

        .account-modal-kicker {
            color: #a5b4fc;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: 1.2px;
        }

        .account-modal-header h2 {
            margin-top: 4px;
            color: #fff;
            font-size: 22px;
        }

        .account-modal-close {
            width: 38px;
            height: 38px;
            color: #cbd5e1;
            border: 1px solid var(--pro-border);
            border-radius: 10px;
            background: rgba(255,255,255,0.04);
            font-size: 24px;
            cursor: pointer;
        }

        .account-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
        }

        .account-form-grid label {
            display: grid;
            gap: 7px;
            color: #cbd5e1;
            font-size: 12px;
            font-weight: 700;
        }

        .account-password-field {
            grid-column: 1 / -1;
        }

        .account-form-grid input,
        .account-form-grid select {
            width: 100%;
            min-height: 42px;
            padding: 10px 12px;
            color: #f8fafc;
            border: 1px solid var(--pro-border);
            border-radius: 9px;
            background: #080b12;
            font: inherit;
        }

        .account-modal-actions {
            justify-content: flex-end;
            margin-top: 22px;
        }

        .account-cancel-button,
        .account-save-button {
            min-height: 42px;
            padding: 10px 15px;
            border-radius: 9px;
            font-weight: 700;
            cursor: pointer;
        }

        .account-confirm-card { max-width:480px; }
        .account-confirm-message { margin:0; color:#cbd5e1; line-height:1.6; }

        .account-cancel-button {
            color: #cbd5e1;
            border: 1px solid var(--pro-border);
            background: transparent;
        }

        .account-save-button {
            color: #fff;
            border: 0;
            background: linear-gradient(135deg, #6366f1, #4f46e5);
        }

        .reports-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
            margin-bottom: 22px;
        }

        .report-filter-label {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #94a3b8;
            font-size: 13px;
        }

        .report-status-filter,
        .report-update-form textarea {
            background: rgba(5, 7, 11, 0.8);
            color: #e2e8f0;
            border: 1px solid var(--pro-border);
            border-radius: 8px;
            padding: 8px 10px;
            font: inherit;
        }

        .report-table {
            min-width: 980px;
        }

        .report-detail-cell {
            min-width: 260px;
            max-width: 400px;
        }

        .report-detail-cell details {
            margin-top: 8px;
        }

        .report-detail-cell summary {
            color: #a5b4fc;
            cursor: pointer;
            font-size: 12px;
        }

        .report-message,
        .report-note-preview {
            white-space: normal;
            overflow-wrap: anywhere;
            line-height: 1.5;
        }

        .report-user-email {
            display: block;
            color: #64748b;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .report-status-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 999px;
            background: rgba(245, 158, 11, 0.12);
            color: #fbbf24;
            font-size: 12px;
            font-weight: 700;
        }

        .report-status-badge.reviewed {
            background: rgba(99, 102, 241, 0.15);
            color: #a5b4fc;
        }

        .report-status-badge.resolved {
            background: rgba(16, 185, 129, 0.15);
            color: #34d399;
        }

        .report-update-form {
            display: grid;
            gap: 8px;
            min-width: 170px;
        }

        .report-update-form textarea {
            width: 100%;
            resize: vertical;
            box-sizing: border-box;
        }

        .report-action-btn,
        .report-delete-btn {
            min-height: 38px;
            border-radius: 8px;
            padding: 8px 10px;
            font-weight: 700;
            cursor: pointer;
        }

        .report-action-btn {
            color: #fff;
            background: linear-gradient(135deg, #6366f1, #4f46e5);
            border: 0;
        }

        .report-delete-btn {
            margin-top: 8px;
            color: #f87171;
            background: rgba(239, 68, 68, 0.12);
            border: 1px solid rgba(239, 68, 68, 0.3);
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

        @media (max-width: 760px) {
            body {
                padding-left: 0;
            }

            .admin-sidebar {
                transform: translateX(-100%);
                transition: transform 0.22s ease;
            }

            body.admin-sidebar-open .admin-sidebar {
                transform: translateX(0);
            }

            .admin-sidebar-backdrop {
                position: fixed;
                inset: 0;
                z-index: 1150;
                background: rgba(0, 0, 0, 0.62);
            }

            body.admin-sidebar-open .admin-sidebar-backdrop {
                display: block;
            }

            .admin-menu-toggle {
                display: grid;
                place-items: center;
                flex: 0 0 40px;
            }

            .pro-topbar {
                padding: 11px 14px;
                gap: 10px;
            }

            .admin-topbar-left {
                min-width: 0;
                gap: 9px;
            }

            .pro-topbar {
                justify-content: space-between;
            }

            .pro-logo {
                gap: 6px;
                font-size: 13px;
            }

            .pro-logo-icon {
                width: 30px;
                height: 30px;
            }

            .pro-badge {
                font-size: 9px;
                padding: 4px 6px;
                display: none;
            }

            .admin-profile {
                display: none;
            }

            .admin-indicator {
                display: none;
            }

            .admin-profile-pill {
                gap: 0;
                padding: 4px;
            }

            .admin-profile-pill strong {
                display: none;
            }

            .admin-notification-link {
                width: 36px;
                height: 36px;
            }

            .admin-topbar-actions {
                gap: 7px;
            }

            .pro-container {
                margin: 22px auto;
                padding: 0 14px 50px;
            }

            .admin-page-title {
                font-size: 24px;
            }

            .admin-page-actions {
                width: 100%;
            }

            .admin-page-actions > * {
                flex: 1 1 auto;
            }

            .users-toolbar {
                align-items: stretch;
            }

            .users-search {
                width: 100%;
            }

            .user-filter-pills {
                overflow-x: auto;
                flex-wrap: nowrap;
                padding-bottom: 4px;
            }

            .user-filter-pill {
                flex: 0 0 auto;
            }

            .pro-tabs-wrapper {
                width: 100%;
                box-sizing: border-box;
                overflow-x: auto;
                gap: 6px;
                padding: 6px;
            }

            .pro-tab-btn {
                flex: 0 0 auto;
                white-space: nowrap;
                padding: 10px 12px;
                font-size: 12px;
            }

            .tab-pane.pro-card {
                padding: 16px !important;
            }

            .report-table {
                min-width: 920px;
            }

            .dashboard-insight-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .ticket-filters,
            .operational-report-filters {
                width: 100%;
                flex-wrap: wrap;
            }

            .ticket-filters > *,
            .operational-report-filters > label,
            .operational-report-filters > button {
                flex: 1 1 180px;
            }

            .operational-report-filters .report-inline-search {
                margin-left: 0;
            }

            .account-modal {
                align-items: flex-start;
                padding: 12px;
            }

            .account-modal-card {
                max-height: calc(100dvh - 24px);
                padding: 18px;
            }
        }

        @media (max-width: 400px) {
            .pro-logo {
                font-size: 13px;
            }

            .pro-badge {
                display: none;
            }

            .admin-profile-pill > span:last-child {
                display: none;
            }

            .pro-topbar > div:last-child > a {
                padding: 8px 10px !important;
            }

            .overview-settings-card {
                align-items: flex-start;
                flex-direction: column;
                padding: 18px;
            }

            .user-table-pagination,
            .ticket-management-toolbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .account-form-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .account-modal-actions {
                flex-direction: column-reverse;
                align-items: stretch;
            }

            .account-modal-actions button {
                width: 100%;
            }
        }

        html[data-theme="light"] body {
            background: #f4f6fb !important;
            color: #172033 !important;
        }

        html[data-theme="light"] .live-bg-container {
            opacity: 0;
        }

        html[data-theme="light"] .admin-sidebar,
        html[data-theme="light"] .pro-topbar {
            background: #fff !important;
            border-color: rgba(15, 23, 42, 0.13) !important;
            box-shadow: 0 8px 26px rgba(15, 23, 42, 0.07);
        }

        html[data-theme="light"] .admin-sidebar-brand strong,
        html[data-theme="light"] .admin-side-link,
        html[data-theme="light"] .admin-sidebar-utility a,
        html[data-theme="light"] .admin-sidebar-utility button,
        html[data-theme="light"] .pro-logo,
        html[data-theme="light"] .admin-profile-pill strong,
        html[data-theme="light"] .registered-accounts-heading h2,
        html[data-theme="light"] .overview-settings-card h2,
        html[data-theme="light"] .dashboard-insight-heading h2,
        html[data-theme="light"] .ticket-management-toolbar h2,
        html[data-theme="light"] .user-profile-link,
        html[data-theme="light"] .recent-registration strong,
        html[data-theme="light"] .recent-activity-item strong,
        html[data-theme="light"] .admin-stat-card strong {
            color: #172033 !important;
        }

        html[data-theme="light"] .admin-sidebar-label,
        html[data-theme="light"] .admin-sidebar-brand small,
        html[data-theme="light"] .admin-indicator,
        html[data-theme="light"] .admin-profile-pill small,
        html[data-theme="light"] .admin-page-subtitle,
        html[data-theme="light"] .registered-accounts-heading p,
        html[data-theme="light"] .overview-settings-card p,
        html[data-theme="light"] .user-profile-meta small,
        html[data-theme="light"] .ticket-management-toolbar p,
        html[data-theme="light"] .recent-registration small,
        html[data-theme="light"] .recent-activity-item small,
        html[data-theme="light"] .admin-stat-card small {
            color: #526174 !important;
        }

        html[data-theme="light"] .admin-side-link.active,
        html[data-theme="light"] .admin-side-link:hover {
            background: #f1f5f9 !important;
            color: #9a3412 !important;
        }

        html[data-theme="light"] .admin-sidebar-utility button.sign-out {
            color: #dc2626 !important;
        }

        html[data-theme="light"] .admin-menu-toggle,
        html[data-theme="light"] .pro-card,
        html[data-theme="light"] .overview-settings-card,
        html[data-theme="light"] .account-modal-card,
        html[data-theme="light"] .admin-stat-card,
        html[data-theme="light"] .operational-reports-card {
            background: #fff !important;
            border-color: rgba(15, 23, 42, 0.14) !important;
            color: #172033 !important;
        }

        html[data-theme="light"] .pro-table th {
            background: #f1f5f9 !important;
            color: #334155 !important;
        }

        html[data-theme="light"] .pro-table td,
        html[data-theme="light"] .pro-table td strong {
            color: #334155 !important;
            border-color: rgba(15, 23, 42, 0.1) !important;
        }

        html[data-theme="light"] .pro-table tbody tr:hover {
            background: #f8fafc !important;
        }

        html[data-theme="light"] .users-search input,
        html[data-theme="light"] .booking-status-form select,
        html[data-theme="light"] .account-modal-card input,
        html[data-theme="light"] .account-modal-card select,
        html[data-theme="light"] .account-modal-card textarea {
            background: #fff !important;
            border-color: rgba(15, 23, 42, 0.2) !important;
            color: #172033 !important;
        }

        html[data-theme="light"] .ticket-filters input,
        html[data-theme="light"] .ticket-filters select,
        html[data-theme="light"] .operational-report-filters input,
        html[data-theme="light"] .operational-report-filters select {
            background: #fff;
            border-color: rgba(15, 23, 42, 0.2);
            color: #172033;
        }

        html[data-theme="light"] .account-confirm-message {
            color: #334155;
        }

        html[data-theme="light"] .report-summary-grid strong,
        html[data-theme="light"] .user-table-pagination,
        html[data-theme="light"] .account-confirm-card h2 {
            color: #172033 !important;
        }

        html[data-theme="light"] .user-filter-pill {
            background: #fff;
            border-color: rgba(15, 23, 42, 0.18);
            color: #334155;
        }

        html[data-theme="light"] .admin-theme-selector {
            min-width: 92px;
        }

        @media (max-width: 400px) {
            .admin-theme-selector {
                min-width: 76px !important;
                width: 76px;
                padding-left: 6px;
                padding-right: 4px;
                font-size: 10px;
            }

            .admin-profile-pill {
                display: none;
            }
        }
    </style>
</head>
<body>

    <!-- LIVE ANIMATED BACKGROUND GLOW ORBS -->
    <div class="live-bg-container">
        <div class="glow-orb orb-1"></div>
        <div class="glow-orb orb-2"></div>
        <div class="glow-orb orb-3"></div>
    </div>

    <aside class="admin-sidebar" id="adminSidebar" aria-label="Admin navigation">
        <div class="admin-sidebar-brand">
            <div class="admin-sidebar-brand-icon"><i class="fa-solid fa-film"></i></div>
            <div>
                <strong>Admin Console</strong>
                <small>PLATFORM CONTROL</small>
            </div>
        </div>
        <div class="admin-sidebar-label">NAVIGATION</div>
        <nav class="admin-side-nav">
            <a class="admin-side-link <?= $active_tab === 'overviewTab' ? 'active' : '' ?>" href="dashboard.php?tab=overviewTab">
                <span><i class="fa-solid fa-chart-pie"></i> Dashboard</span>
            </a>
            <a class="admin-side-link <?= $active_tab === 'usersTab' ? 'active' : '' ?>" href="dashboard.php?tab=usersTab">
                <span><i class="fa-solid fa-users"></i> Customer Management</span><span class="admin-side-count"><?= (int)$total_users ?></span>
            </a>
            <a class="admin-side-link <?= $active_tab === 'moviesTab' ? 'active' : '' ?>" href="dashboard.php?tab=moviesTab">
                <span><i class="fa-solid fa-clapperboard"></i> Movies Management</span><span class="admin-side-count"><?= (int)$total_movies ?></span>
            </a>
            <a class="admin-side-link <?= $active_tab === 'bookingsTab' ? 'active' : '' ?>" href="dashboard.php?tab=bookingsTab">
                <span><i class="fa-solid fa-calendar-check"></i> Booking Management</span><span class="admin-side-count"><?= (int)$total_bookings ?></span>
            </a>
            <a class="admin-side-link <?= $active_tab === 'ticketsTab' ? 'active' : '' ?>" href="dashboard.php?tab=ticketsTab">
                <span><i class="fa-solid fa-ticket"></i> Ticket Management</span><span class="admin-side-count"><?= (int)$total_tickets ?></span>
            </a>
            <a class="admin-side-link <?= $active_tab === 'reportsTab' ? 'active' : '' ?>" href="dashboard.php?tab=reportsTab">
                <span><i class="fa-solid fa-chart-column"></i> Reports</span><span class="admin-side-count"><?= (int)$total_reports ?></span>
            </a>
        </nav>
        <div class="admin-sidebar-utility">
            <a href="index.php"><span><i class="fa-solid fa-arrow-up-right-from-square"></i> View Theater</span></a>
            <a href="dashboard.php?tab=overviewTab#settings"><span><i class="fa-solid fa-gear"></i> Settings</span></a>
            <form method="POST" action="admin_logout.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="sign-out"><span><i class="fa-solid fa-right-from-bracket"></i> Sign Out</span></button>
            </form>
        </div>
    </aside>
    <div class="admin-sidebar-backdrop" id="adminSidebarBackdrop" onclick="closeAdminSidebar()"></div>

    <!-- Console top bar -->
    <header class="pro-topbar">
        <div class="admin-topbar-left">
            <button type="button" class="admin-menu-toggle" id="adminMenuToggle" aria-label="Open admin navigation" aria-expanded="false" onclick="toggleAdminSidebar()">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div class="pro-logo">
                <div class="pro-logo-icon"><i class="fa-solid fa-crown"></i></div>
                <span>CINE PREMIERE</span>
                <span class="pro-badge">PRO v2.5</span>
            </div>
        </div>
        <div class="admin-topbar-actions">
            <label class="sr-only" for="adminThemeSelect">Color theme</label>
            <select id="adminThemeSelect" class="theme-selector admin-theme-selector" data-theme-select aria-label="Color theme">
                <option value="system">System</option>
                <option value="light">Light</option>
                <option value="dark">Dark</option>
            </select>
            <span class="admin-indicator"><span class="online-dot"></span> SYSTEM ONLINE</span>
            <a class="admin-notification-link" href="dashboard.php?tab=reportsTab" aria-label="<?= (int)$pending_reports ?> pending reports">
                <i class="fa-regular fa-bell"></i>
                <?php if ($pending_reports > 0): ?><span><?= min((int)$pending_reports, 99) ?></span><?php endif; ?>
            </a>
            <div class="admin-profile-pill">
                <span class="admin-profile-avatar"><?= htmlspecialchars(strtoupper(substr($admin_display_name, 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                <span>
                    <strong><?= htmlspecialchars($admin_display_name, ENT_QUOTES, 'UTF-8') ?></strong>
                    <small>Administrator</small>
                </span>
            </div>
        </div>
    </header>

    <main class="pro-container">

        <!-- Page heading -->
        <div style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:28px; flex-wrap:wrap; gap:18px;">
            <div>
                <div class="admin-section-eyebrow">CONSOLE / <?= htmlspecialchars(strtoupper(str_replace('Tab', '', $active_tab)), ENT_QUOTES, 'UTF-8') ?></div>
                <h1 class="admin-page-title"><?= htmlspecialchars($admin_page_title, ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="admin-page-subtitle"><?= htmlspecialchars($admin_page_subtitle, ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <div class="admin-page-actions">
                <span class="system-active-pill"><i class="fa-solid fa-circle-check"></i> System Active</span>
                <button type="button" class="refresh-button" onclick="window.location.reload()"><i class="fa-solid fa-rotate"></i> Refresh</button>
                <?php if ($active_tab === 'usersTab'): ?>
                    <button type="button" class="primary-page-action" onclick="openCreateCustomerModal()"><i class="fa-solid fa-user-plus"></i> Add User</button>
                <?php elseif (in_array($active_tab, ['overviewTab', 'moviesTab'], true)): ?>
                    <button type="button" class="primary-page-action" onclick="document.getElementById('addMovieModal').style.display='flex'"><i class="fa-solid fa-plus"></i> Add Movie</button>
                <?php endif; ?>
            </div>
        </div>

        <?php if($msg != "" || isset($_GET['msg'])): ?>
            <div style="padding: 16px 20px; background: rgba(16,185,129,0.12); border: 1px solid rgba(16,185,129,0.35); color: #34d399; border-radius: 12px; margin-bottom: 30px; display: flex; align-items: center; gap: 12px; font-weight: 500;">
                <i class="fa-solid fa-circle-check" style="font-size: 20px;"></i>
                <span><?= htmlspecialchars($msg ?: "Action performed successfully.", ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>

        <?php if($err != ""): ?>
            <div style="padding: 16px 20px; background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.35); color: #f87171; border-radius: 12px; margin-bottom: 30px; display: flex; align-items: center; gap: 12px; font-weight: 500;">
                <i class="fa-solid fa-triangle-exclamation" style="font-size: 20px;"></i>
                <span><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>

        <section id="overviewTab" class="tab-pane" style="<?= $active_tab === 'overviewTab' ? '' : 'display:none;' ?>">
        <!-- KPI Metric Cards -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; margin-bottom: 40px;">
            <div class="pro-card" style="padding: 24px; display: flex; align-items: center; gap: 20px; border-left: 5px solid #10b981;">
                <div style="width: 58px; height: 58px; border-radius: 16px; background: rgba(16,185,129,0.15); display: flex; align-items: center; justify-content: center; font-size: 24px; color: #34d399;">
                    <i class="fa-solid fa-wallet"></i>
                </div>
                <div>
                    <small style="color: #94a3b8; text-transform: uppercase; font-size: 11px; font-weight: 700; letter-spacing: 1px;">Total Revenue</small>
                    <h3 style="font-size: 26px; color: #fff; margin: 6px 0 0 0; font-weight: 700;">Rs. <?= number_format($total_revenue, 2) ?></h3>
                </div>
            </div>

            <div class="pro-card" style="padding: 24px; display: flex; align-items: center; gap: 20px; border-left: 5px solid #06b6d4;">
                <div style="width: 58px; height: 58px; border-radius: 16px; background: rgba(6,182,212,0.15); display: flex; align-items: center; justify-content: center; font-size: 24px; color: #22d3ee;">
                    <i class="fa-solid fa-ticket"></i>
                </div>
                <div>
                    <small style="color: #94a3b8; text-transform: uppercase; font-size: 11px; font-weight: 700; letter-spacing: 1px;">Total Bookings</small>
                    <h3 style="font-size: 26px; color: #fff; margin: 6px 0 0 0; font-weight: 700;"><?= $total_bookings ?></h3>
                </div>
            </div>

            <div class="pro-card" style="padding: 24px; display: flex; align-items: center; gap: 20px; border-left: 5px solid #6366f1;">
                <div style="width: 58px; height: 58px; border-radius: 16px; background: rgba(99,102,241,0.15); display: flex; align-items: center; justify-content: center; font-size: 24px; color: #818cf8;">
                    <i class="fa-solid fa-film"></i>
                </div>
                <div>
                    <small style="color: #94a3b8; text-transform: uppercase; font-size: 11px; font-weight: 700; letter-spacing: 1px;">Total Movies</small>
                    <h3 style="font-size: 26px; color: #fff; margin: 6px 0 0 0; font-weight: 700;"><?= (int)$total_movies ?></h3>
                </div>
            </div>

            <div class="pro-card" style="padding: 24px; display: flex; align-items: center; gap: 20px; border-left: 5px solid #f59e0b;">
                <div style="width: 58px; height: 58px; border-radius: 16px; background: rgba(245,158,11,0.15); display: flex; align-items: center; justify-content: center; font-size: 24px; color: #fbbf24;">
                    <i class="fa-solid fa-users"></i>
                </div>
                <div>
                    <small style="color: #94a3b8; text-transform: uppercase; font-size: 11px; font-weight: 700; letter-spacing: 1px;">Registered Customers</small>
                    <h3 style="font-size: 26px; color: #fff; margin: 6px 0 0 0; font-weight: 700;"><?= $total_users ?></h3>
                </div>
            </div>
        </div>

        <div class="admin-stat-grid">
            <div class="admin-stat-card"><span class="admin-stat-icon active"><i class="fa-solid fa-user-check"></i></span><div><small>Active Customers</small><strong><?= $active_customers ?></strong></div></div>
            <div class="admin-stat-card"><span class="admin-stat-icon suspended"><i class="fa-solid fa-user-slash"></i></span><div><small>Suspended Customers</small><strong><?= $suspended_customers ?></strong></div></div>
            <div class="admin-stat-card"><span class="admin-stat-icon deleted"><i class="fa-solid fa-user-minus"></i></span><div><small>Deleted Accounts</small><strong><?= $deleted_customers ?></strong></div></div>
            <div class="admin-stat-card"><span class="admin-stat-icon tickets"><i class="fa-solid fa-ticket"></i></span><div><small>Tickets Sold</small><strong><?= $total_tickets ?></strong></div></div>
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
                        <div class="activity-chart-column" data-bookings="<?= (int)$chart_value['bookings'] ?>" data-tickets="<?= (int)$chart_value['tickets'] ?>" title="<?= htmlspecialchars($chart_value['label'] . ': ' . $chart_value['bookings'] . ' bookings, ' . $chart_value['tickets'] . ' tickets', ENT_QUOTES, 'UTF-8') ?>">
                            <span class="activity-chart-value"><?= (int)$chart_value['bookings'] ?></span>
                            <div class="activity-chart-track"><span class="activity-chart-bar" style="height:<?= $chart_height ?>%;"></span></div>
                            <small><?= htmlspecialchars($chart_value['label'], ENT_QUOTES, 'UTF-8') ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="pro-card dashboard-insight-card">
                <div class="dashboard-insight-heading"><div><span class="admin-section-eyebrow">NEW MEMBERS</span><h2>Recent Registrations</h2></div><a href="dashboard.php?tab=usersTab">View all</a></div>
                <div class="recent-registration-list">
                    <?php if ($recent_registrations && $recent_registrations->num_rows > 0): ?>
                        <?php while ($registration = $recent_registrations->fetch_assoc()):
                            $registration_avatar = basename((string)($registration['profile_image'] ?? ''));
                            $registration_avatar_path = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $registration_avatar;
                            $registration_has_avatar = $registration_avatar !== '' && is_file($registration_avatar_path);
                        ?>
                            <a class="recent-registration" href="admin_customer.php?id=<?= (int)$registration['id'] ?>">
                                <?php if ($registration_has_avatar): ?>
                                    <img src="<?= htmlspecialchars('uploads/' . rawurlencode($registration_avatar), ENT_QUOTES, 'UTF-8') ?>" alt="">
                                <?php else: ?>
                                    <span class="recent-registration-avatar"><?= htmlspecialchars(strtoupper(substr((string)$registration['name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endif; ?>
                                <span><strong><?= htmlspecialchars($registration['name'], ENT_QUOTES, 'UTF-8') ?></strong><small>@<?= htmlspecialchars((string)$registration['username'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars(date('M d, Y', strtotime($registration['created_at'])), ENT_QUOTES, 'UTF-8') ?></small></span>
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
                                <div><strong><?= htmlspecialchars($activity['activity_label'] ?? ucwords(str_replace('_', ' ', $activity['action'])), ENT_QUOTES, 'UTF-8') ?><?= !empty($activity['target_name']) ? ' · ' . htmlspecialchars($activity['target_name'], ENT_QUOTES, 'UTF-8') : '' ?></strong><small><?= htmlspecialchars($activity['actor'], ENT_QUOTES, 'UTF-8') ?><?= !empty($activity['activity_detail']) ? ' · ' . htmlspecialchars($activity['activity_detail'], ENT_QUOTES, 'UTF-8') : '' ?> · <?= htmlspecialchars(date('M d, H:i', strtotime($activity['created_at'])), ENT_QUOTES, 'UTF-8') ?></small></div>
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

        <!-- TAB 1: MOVIES CATALOG -->
        <div id="moviesTab" class="tab-pane pro-card" style="padding: 24px;<?= $active_tab === 'moviesTab' ? '' : ' display:none;' ?>">
            <div class="table-responsive">
                <table class="pro-table">
                    <thead>
                        <tr>
                            <th>Poster</th>
                            <th>Title & Details</th>
                            <th>Genre</th>
                            <th>Duration</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th style="text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($movies && $movies->num_rows > 0): ?>
                            <?php while($m = $movies->fetch_assoc()):
                                $poster = !empty($m['poster_image']) ? $m['poster_image'] : 'https://images.unsplash.com/photo-1489599849927-2ee91cede3ba?w=200';
                            ?>
                                <tr>
                                    <td style="width: 80px;">
                                        <img src="<?= htmlspecialchars($poster) ?>" alt="Poster" style="width: 50px; height: 70px; object-fit: cover; border-radius: 8px; border: 1px solid var(--pro-border);">
                                    </td>
                                    <td>
                                        <strong style="color: #fff; font-size: 15px; display: block; font-family: 'Outfit', sans-serif;"><?= htmlspecialchars($m['title']) ?></strong>
                                        <small style="color: #fbbf24; font-weight: 600;"><i class="fa-solid fa-star"></i> <?= $m['rating'] ?: 4.5 ?> / 10</small>
                                    </td>
                                    <td><span style="background: rgba(99,102,241,0.15); color: #818cf8; padding: 4px 10px; border-radius: 6px; font-size: 12px; font-weight: 600;"><?= htmlspecialchars($m['genre']) ?></span></td>
                                    <td><span style="font-weight: 500;"><?= $m['duration'] ?> Mins</span></td>
                                    <td><strong style="color: #34d399; font-size: 15px;">Rs. <?= number_format($m['price'], 2) ?></strong></td>
                                    <td>
                                        <span class="badge-status <?= ($m['status'] == 'coming_soon') ? 'coming_soon' : '' ?>">
                                            <?= ($m['status'] == 'coming_soon') ? 'Coming Soon' : 'Now Showing' ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;">
                                        <button onclick='openEditModal(<?= json_encode($m) ?>)' class="btn btn-outline btn-sm" title="Edit Movie" style="border-radius: 8px; padding: 6px 12px;">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </button>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this movie?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="movie_id" value="<?= (int)$m['id'] ?>">
                                            <button type="submit" name="delete_movie" class="btn btn-danger btn-sm" title="Delete Movie" style="border-radius: 8px; padding: 6px 12px;">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="7" style="text-align: center; color: #94a3b8; padding: 50px;">No movies found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- TAB 2: CUSTOMER BOOKINGS & VERIFICATION -->
        <div id="bookingsTab" class="tab-pane pro-card" style="padding: 30px;<?= $active_tab === 'bookingsTab' ? '' : ' display:none;' ?>">
            <div style="margin-bottom: 28px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
                <div style="position: relative; max-width: 400px; width: 100%;">
                    <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 16px; top: 50%; transform: translateY(-50%); color: #64748b; font-size: 14px;"></i>
                    <input type="text" id="bookingSearch" placeholder="Search customer, movie, txn ref..." onkeyup="filterBookingsTable()" style="width: 100%; background: rgba(5, 7, 11, 0.6); border: 1px solid rgba(255,255,255,0.08); padding: 14px 16px 14px 46px; border-radius: 14px; color: #fff; font-size: 14px; outline: none;">
                </div>
                <div style="display: flex; align-items: center; gap: 10px; background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.2); padding: 8px 16px; border-radius: 12px;">
                    <i class="fa-solid fa-shield-halved" style="color: #34d399; font-size: 14px;"></i>
                    <span style="color: #34d399; font-size: 13px; font-weight: 600;">Transaction Verification Secure</span>
                </div>
            </div>

            <div class="table-responsive" style="overflow-x: auto;">
                <table class="pro-table" id="bookingsTable">
                    <thead>
                        <tr style="color: #64748b; font-size: 11px; text-transform: uppercase; letter-spacing: 1px;">
                            <th>Ticket Code</th>
                            <th>Customer</th>
                            <th>Movie</th>
                            <th>Seats</th>
                            <th>Amount</th>
                            <th>Txn Ref</th>
                            <th>Booking / Payment</th>
                            <th style="text-align: center;">Receipt</th>
                            <th style="text-align: right;">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($bookings && $bookings->num_rows > 0): ?>
                            <?php while($b = $bookings->fetch_assoc()):
                                $ticket_code = $b['ticket_code'] ?: ('CW-' . str_pad($b['id'], 6, '0', STR_PAD_LEFT));
                                $receipt_image = !empty($b['payment_screenshot']) ? $b['payment_screenshot'] : (strpos($b['transaction_id'], 'uploads/') !== false ? $b['transaction_id'] : '');
                                $booking_cancelled = theaterBookingIsCancelled($b);
                                $payment_status = strtolower(trim((string)($b['payment_status'] ?? 'pending')));
                                $payment_status = in_array($payment_status, ['refund', 'refunded'], true) ? 'Refunded' : ucfirst($payment_status);
                                $status_color = $booking_cancelled || $payment_status === 'Refunded'
                                    ? '#ef4444'
                                    : (in_array($payment_status, ['Success', 'Verified'], true) ? '#34d399' : '#f59e0b');
                                $status_bg = $booking_cancelled || $payment_status === 'Refunded'
                                    ? 'rgba(239, 68, 68, 0.12)'
                                    : (in_array($payment_status, ['Success', 'Verified'], true) ? 'rgba(16, 185, 129, 0.1)' : 'rgba(245, 158, 11, 0.1)');
                            ?>
                                <tr>
                                    <td>
                                        <a href="ticket.php?id=<?= $b['id'] ?>" target="_blank" style="color: #a5b4fc; font-weight: 700; text-decoration: none;">
                                            <i class="fa-solid fa-ticket" style="font-size: 12px; color: #818cf8;"></i> <?= htmlspecialchars($ticket_code) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <strong style="color: #ffffff; display: block;"><?= htmlspecialchars($b['user_name']) ?></strong>
                                        <span style="color: #64748b; font-size: 12px;"><?= htmlspecialchars($b['user_email']) ?></span>
                                    </td>
                                    <td><span style="font-weight: 600; color: #e2e8f0;"><?= htmlspecialchars($b['movie_title']) ?></span></td>
                                    <td>
                                        <span style="color: #38bdf8; background: rgba(56,189,248,0.1); padding: 5px 10px; border-radius: 8px; font-size: 12px; font-weight: 700;">
                                            <?= htmlspecialchars($b['seat_number']) ?>
                                        </span>
                                    </td>
                                    <td><strong style="color: #34d399;">Rs. <?= number_format($b['total_amount'] ?? 350, 2) ?></strong></td>
                                    <td>
                                        <span style="background: rgba(5,7,11,0.5); padding: 6px 10px; border-radius: 8px; color: #94a3b8; font-size: 11px;">
                                            <?= htmlspecialchars($b['transaction_id'] ?? 'N/A') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="booking-status-badge <?= $booking_cancelled ? 'cancelled' : 'active' ?>">
                                            <?= $booking_cancelled ? 'Cancelled' : 'Active' ?>
                                        </span>
                                        <span class="booking-status-badge <?= $payment_status === 'Refunded' ? 'cancelled' : 'payment' ?>" style="margin-top:5px;">
                                            <?= htmlspecialchars($payment_status, ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                        <form method="POST" class="booking-status-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="booking_id" value="<?= $b['id'] ?>">
                                            <select name="booking_status" aria-label="Booking status" onchange="this.form.submit();">
                                                <option value="active" <?= !$booking_cancelled ? 'selected' : '' ?>>Active</option>
                                                <option value="cancelled" <?= $booking_cancelled ? 'selected' : '' ?>>Cancelled</option>
                                            </select>
                                            <select name="payment_status" aria-label="Payment status" onchange="this.form.submit();" style="--status-color:<?= $status_color ?>; --status-background:<?= $status_bg ?>;">
                                                <option value="Success" <?= $payment_status === 'Success' ? 'selected' : '' ?>>Success</option>
                                                <option value="Verified" <?= $payment_status === 'Verified' ? 'selected' : '' ?>>Verified</option>
                                                <option value="Pending" <?= $payment_status === 'Pending' ? 'selected' : '' ?>>Pending</option>
                                                <option value="Refunded" <?= $payment_status === 'Refunded' ? 'selected' : '' ?>>Refunded</option>
                                            </select>
                                            <input type="hidden" name="update_payment_status" value="1">
                                        </form>
                                    </td>
                                    <td style="text-align: center;">
                                        <?php if(!empty($receipt_image)): ?>
                                            <button type="button" onclick="openScreenshotModal('<?= htmlspecialchars($receipt_image, ENT_QUOTES) ?>')" style="padding: 6px 12px; font-size: 12px; background: rgba(99,102,241,0.15); color: #818cf8; border: 1px solid rgba(99,102,241,0.3); border-radius: 8px; font-weight: 600; cursor: pointer;">
                                                <i class="fa-solid fa-image"></i> View SS
                                            </button>
                                        <?php else: ?>
                                            <span style="color: #475569; font-size: 12px; font-style: italic;">No SS</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: right; color: #64748b; font-size: 12px;">
                                        <?= date('M d, H:i', strtotime($b['booking_date'])) ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="9" style="text-align: center; color: #64748b; padding: 60px;">No customer bookings recorded yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="ticketsTab" class="tab-pane pro-card" style="padding:24px;<?= $active_tab === 'ticketsTab' ? '' : ' display:none;' ?>">
            <div class="ticket-management-toolbar">
                <div>
                    <h2>Ticket Records</h2>
                    <p>Search issued tickets and review active, cancelled, and refunded records.</p>
                </div>
                <div class="ticket-filters">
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
                    <thead><tr><th>Ticket Code</th><th>Customer</th><th>Movie</th><th>Seats</th><th>Showtime</th><th>Status</th><th>Booked</th><th>View</th></tr></thead>
                    <tbody>
                    <?php if ($tickets && $tickets->num_rows > 0): ?>
                        <?php while ($ticket = $tickets->fetch_assoc()):
                            $ticket_cancelled = theaterBookingIsCancelled($ticket);
                            $ticket_code = $ticket['ticket_code'] ?: ('CW-' . str_pad((string)$ticket['id'], 6, '0', STR_PAD_LEFT));
                        ?>
                            <tr data-ticket-search="<?= htmlspecialchars(strtolower($ticket_code . ' ' . $ticket['user_name'] . ' ' . $ticket['user_email'] . ' ' . $ticket['movie_title']), ENT_QUOTES, 'UTF-8') ?>" data-ticket-status="<?= $ticket_cancelled ? 'cancelled' : 'active' ?>">
                                <td><strong><?= htmlspecialchars($ticket_code, ENT_QUOTES, 'UTF-8') ?></strong></td>
                                <td><?= htmlspecialchars($ticket['user_name'], ENT_QUOTES, 'UTF-8') ?><small class="ticket-user-email"><?= htmlspecialchars($ticket['user_email'], ENT_QUOTES, 'UTF-8') ?></small></td>
                                <td><?= htmlspecialchars($ticket['movie_title'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($ticket['seat_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($ticket['show_time'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><span class="booking-status-badge <?= $ticket_cancelled ? 'cancelled' : 'active' ?>"><?= $ticket_cancelled ? 'Cancelled / Refunded' : 'Active' ?></span></td>
                                <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($ticket['booking_date'])), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><a href="ticket.php?id=<?= (int)$ticket['id'] ?>" target="_blank" rel="noopener">Open</a></td>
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

        <!-- TAB 3: REGISTERED CUSTOMERS -->
        <div id="usersTab" class="tab-pane pro-card" style="padding: 24px;<?= $active_tab === 'usersTab' ? '' : ' display:none;' ?>">
            <div class="registered-accounts-heading">
                <div>
                    <h2>Registered Accounts</h2>
                    <p>Search by name, email, or account ID and manage access safely.</p>
                </div>
            </div>
            <div class="users-toolbar">
                <div class="users-search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" id="usersSearch" placeholder="Search name, email, or account ID" aria-label="Search registered accounts">
                </div>
                <div class="user-filter-pills" role="group" aria-label="Filter customer accounts">
                    <button type="button" class="user-filter-pill active" data-user-filter="all">All <span><?= (int)$user_filter_counts['all'] ?></span></button>
                    <button type="button" class="user-filter-pill" data-user-filter="active">Active <span><?= (int)$user_filter_counts['active'] ?></span></button>
                    <button type="button" class="user-filter-pill" data-user-filter="suspended">Suspended <span><?= (int)$user_filter_counts['suspended'] ?></span></button>
                    <button type="button" class="user-filter-pill" data-user-filter="admin">Admins <span><?= (int)$user_filter_counts['admins'] ?></span></button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="pro-table" id="usersTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>PROFILE</th>
                            <th>EMAIL</th>
                            <th>USERNAME</th>
                            <th>PHONE</th>
                            <th>ROLE</th>
                            <th>STATUS</th>
                            <th>REGISTERED</th>
                            <th>ACTIVITY</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($users_rows): ?>
                            <?php foreach($users_rows as $u): ?>
                                <?php
                                    $user_is_admin = isProtectedCustomerAccount($u, $protected_admin_user_ids);
                                    $user_status = strtolower(trim((string)($u['account_status'] ?? 'active')));
                                    if (!in_array($user_status, ['active', 'suspended'], true)) {
                                        $user_status = 'active';
                                    }
                                    $user_role = $user_is_admin ? 'admin' : strtolower(trim((string)($u['role'] ?? 'member')));
                                    $user_role = $user_role === 'admin' ? 'admin' : 'member';
                                    $activity = $user_activity[(int)$u['id']] ?? ['booking_count' => 0, 'ticket_count' => 0];
                                    $user_edit_payload = [
                                        'id' => (int)$u['id'],
                                        'name' => (string)$u['name'],
                                        'username' => (string)($u['username'] ?? ''),
                                        'email' => (string)$u['email'],
                                        'phone' => (string)($u['phone'] ?? ''),
                                        'role' => $user_role,
                                        'is_verified' => (int)($u['is_verified'] ?? 0),
                                        'account_status' => $user_status,
                                    ];
                                    $user_search_text = strtolower((string)$u['name'] . ' ' . (string)($u['username'] ?? '') . ' ' . (string)$u['email'] . ' ' . (string)($u['phone'] ?? '') . ' ' . (int)$u['id']);
                                    $user_avatar_file = basename((string)($u['profile_image'] ?? ''));
                                    $user_avatar_path = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $user_avatar_file;
                                    $user_has_avatar = $user_avatar_file !== '' && is_file($user_avatar_path);
                                ?>
                                <tr data-user-search="<?= htmlspecialchars($user_search_text, ENT_QUOTES, 'UTF-8') ?>" data-user-status="<?= htmlspecialchars($user_status, ENT_QUOTES, 'UTF-8') ?>" data-user-role="<?= htmlspecialchars($user_role, ENT_QUOTES, 'UTF-8') ?>">
                                    <td><span style="color:#818cf8; font-weight:800;">#<?= (int)$u['id'] ?></span></td>
                                    <td>
                                        <div class="user-profile-cell">
                                            <?php if ($user_has_avatar): ?>
                                                <img class="user-avatar-initial" src="<?= htmlspecialchars('uploads/' . rawurlencode($user_avatar_file), ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?> profile picture">
                                            <?php else: ?>
                                                <span class="user-avatar-initial"><?= htmlspecialchars(strtoupper(substr(trim((string)$u['name']), 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
                                            <?php endif; ?>
                                            <span class="user-profile-meta">
                                                <a href="admin_customer.php?id=<?= (int)$u['id'] ?>" class="user-profile-link"><?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?></a>
                                            </span>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>@<?= htmlspecialchars((string)($u['username'] ?? 'member'), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string)($u['phone'] ?? ''), ENT_QUOTES, 'UTF-8') ?: '<span class="muted-cell">Not provided</span>' ?></td>
                                    <td><span class="user-role-badge <?= $user_role ?>"><?= $user_role === 'admin' ? 'Admin' : 'Customer' ?></span></td>
                                    <td>
                                        <span class="account-badge <?= $user_status === 'suspended' ? 'suspended' : 'active' ?>">
                                            <?= ucfirst($user_status) ?>
                                        </span>
                                    </td>
                                    <td style="color:#94a3b8; white-space:nowrap;"><?= date('M d, Y', strtotime($u['created_at'] ?? 'now')) ?></td>
                                    <td>
                                        <span class="user-activity-pill"><i class="fa-solid fa-receipt"></i> <?= (int)$activity['booking_count'] ?> bookings</span>
                                        <span class="user-activity-pill" style="margin-top:5px;"><i class="fa-solid fa-ticket"></i> <?= (int)$activity['ticket_count'] ?> tickets</span>
                                    </td>
                                    <td>
                                        <?php if ($user_is_admin): ?>
                                            <span class="user-role-badge admin">Protected admin</span>
                                        <?php else: ?>
                                            <div class="account-actions">
                                                <button type="button" class="account-edit-button" data-user="<?= htmlspecialchars(json_encode($user_edit_payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>">
                                                    <i class="fa-solid fa-user-pen"></i> Edit
                                                </button>
                                                <form method="POST" class="account-confirm-form" data-action-label="<?= $user_status === 'active' ? 'Suspend account' : 'Reactivate account' ?>" data-action-message="<?= $user_status === 'active' ? 'This customer will not be able to sign in until the account is reactivated.' : 'This customer will regain access to their account.' ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <input type="hidden" name="account_status" value="<?= $user_status === 'active' ? 'suspended' : 'active' ?>">
                                                    <input type="hidden" name="set_user_status" value="1">
                                                    <button type="submit" class="account-status-button <?= $user_status === 'active' ? 'suspend' : 'reactivate' ?>">
                                                        <i class="fa-solid <?= $user_status === 'active' ? 'fa-user-slash' : 'fa-user-check' ?>"></i>
                                                        <?= $user_status === 'active' ? 'Suspend' : 'Reactivate' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" class="account-confirm-form" data-action-label="Delete account permanently" data-action-message="Are you sure you want to delete this account and its bookings?">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                                    <input type="hidden" name="delete_user" value="1">
                                                    <button type="submit" class="account-delete-button">
                                                        <i class="fa-solid fa-trash-can"></i> Delete
                                                    </button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="10" style="text-align: center; color: #94a3b8; padding: 50px;">No registered users found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p id="noUserMatches" style="display:none; margin:18px 0 0; color:#94a3b8; text-align:center;">No accounts match your search and filters.</p>
            <div class="user-table-pagination">
                <span id="usersPageSummary">Showing 0 of 0 customers</span>
                <div>
                    <button type="button" id="usersPreviousPage" aria-label="Previous customer page">Previous</button>
                    <span id="usersPageNumber">1 / 1</span>
                    <button type="button" id="usersNextPage" aria-label="Next customer page">Next</button>
                </div>
            </div>
        </div>

        <div id="editCustomerModal" class="account-modal" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="editCustomerTitle">
            <form method="POST" class="account-modal-card">
                <div class="account-modal-header">
                    <div>
                        <span class="account-modal-kicker">CUSTOMER PROFILE</span>
                        <h2 id="editCustomerTitle">Edit Account</h2>
                    </div>
                    <button type="button" class="account-modal-close" onclick="closeCustomerModal()" aria-label="Close edit customer dialog">&times;</button>
                </div>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="user_id" id="edit_customer_id">
                <input type="hidden" name="update_user" value="1">
                <div class="account-form-grid">
                    <label>Full name<input type="text" name="name" id="edit_customer_name" maxlength="100" required></label>
                    <label>Username<input type="text" name="username" id="edit_customer_username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" required></label>
                    <label>Email address<input type="email" name="email" id="edit_customer_email" maxlength="100" required></label>
                    <label>Phone<input type="text" name="phone" id="edit_customer_phone" maxlength="20"></label>
                    <label>Role
                        <select name="role" id="edit_customer_role">
                            <option value="member">Customer</option>
                            <option value="admin">Admin</option>
                        </select>
                    </label>
                    <label>Verification
                        <select name="is_verified" id="edit_customer_verified">
                            <option value="1">Verified</option>
                            <option value="0">Unverified</option>
                        </select>
                    </label>
                    <label>Account status
                        <select name="account_status" id="edit_customer_status">
                            <option value="active">Active</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </label>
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
                    <div>
                        <span class="account-modal-kicker">NEW CUSTOMER</span>
                        <h2 id="createCustomerTitle">Add User</h2>
                    </div>

                    <button type="button" class="account-modal-close" onclick="closeCreateCustomerModal()" aria-label="Close add user dialog">&times;</button>
                </div>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <div class="account-form-grid">
                    <label>Full name<input type="text" name="name" maxlength="100" required></label>
                    <label>Email address<input type="email" name="email" maxlength="100" required></label>
                    <label>Phone<input type="text" name="phone" maxlength="20"></label>
                    <label>Role
                        <select name="role">
                            <option value="member">Customer</option>
                            <option value="admin">Admin</option>
                        </select>
                    </label>
                    <label class="account-password-field">Temporary password<input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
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
                    <div><span class="account-modal-kicker">CONFIRM ACCOUNT ACTION</span><h2 id="accountActionTitle">Confirm action</h2></div>
                    <button type="button" class="account-modal-close" id="closeAccountAction" aria-label="Close confirmation dialog">&times;</button>
                </div>
                <p id="accountActionMessage" class="account-confirm-message"></p>
                <div class="account-modal-actions">
                    <button type="button" class="account-cancel-button" id="cancelAccountAction">Cancel</button>
                    <button type="button" class="account-save-button" id="confirmAccountAction">Confirm</button>
                </div>
            </div>
        </div>

        <section class="operational-reports-card">
            <div class="reports-toolbar">
                <div>
                    <span class="admin-section-eyebrow">THEATER PERFORMANCE</span>
                    <h2 style="margin:4px 0 6px; color:#fff;">Ticket Sales Report</h2>
                    <p style="margin:0; color:#94a3b8;">Movie-wise bookings and paid ticket sales from <?= htmlspecialchars($report_start_date->format('M d, Y'), ENT_QUOTES, 'UTF-8') ?> to <?= htmlspecialchars($report_end_date->modify('-1 day')->format('M d, Y'), ENT_QUOTES, 'UTF-8') ?>.</p>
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
                                <option value="<?= (int)$report_movie['id'] ?>" <?= $report_movie_id === (int)$report_movie['id'] ? 'selected' : '' ?>><?= htmlspecialchars($report_movie['title'], ENT_QUOTES, 'UTF-8') ?></option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </label>
                <button type="submit" class="report-action-btn"><i class="fa-solid fa-filter"></i> Apply Filters</button>
                <label class="report-inline-search">Search report rows
                    <input type="search" id="movieReportSearch" placeholder="Search movie title">
                </label>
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
                            <tr data-movie-report-search="<?= htmlspecialchars(strtolower((string)$movie_report_row['title']), ENT_QUOTES, 'UTF-8') ?>">
                                <td><?= htmlspecialchars($movie_report_row['title'], ENT_QUOTES, 'UTF-8') ?></td>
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

        <!-- TAB 4: USER REPORTS -->
        <div id="reportsTab" class="tab-pane pro-card" style="padding:24px;<?= $active_tab === 'reportsTab' ? '' : ' display:none;' ?>">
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
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Submitted By</th>
                            <th>Subject &amp; Details</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($reports_list && $reports_list->num_rows > 0): ?>
                            <?php while ($report = $reports_list->fetch_assoc()):
                                $report_status = in_array($report['status'], ['Pending', 'Reviewed', 'Resolved'], true) ? $report['status'] : 'Pending';
                            ?>
                                <tr data-report-status="<?= htmlspecialchars(strtolower($report_status), ENT_QUOTES, 'UTF-8') ?>">
                                    <td>#<?= (int)$report['id'] ?></td>
                                    <td>
                                        <strong style="color:#fff;"><?= htmlspecialchars($report['user_name'] ?: 'Guest', ENT_QUOTES, 'UTF-8') ?></strong>
                                        <?php if (!empty($report['user_email'])): ?>
                                            <span class="report-user-email"><?= htmlspecialchars($report['user_email'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="report-detail-cell">
                                        <strong style="color:#e2e8f0;"><?= htmlspecialchars($report['subject'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        <details>
                                            <summary>View full report</summary>
                                            <p class="report-message"><?= nl2br(htmlspecialchars($report['message'], ENT_QUOTES, 'UTF-8')) ?></p>
                                        </details>
                                        <?php if (!empty($report['admin_note'])): ?>
                                            <p class="report-note-preview"><strong>Admin note:</strong> <?= nl2br(htmlspecialchars($report['admin_note'], ENT_QUOTES, 'UTF-8')) ?></p>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="report-status-badge <?= htmlspecialchars(strtolower($report_status), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($report_status, ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($report['created_at'])), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <form method="POST" class="report-update-form">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="report_id" value="<?= (int)$report['id'] ?>">
                                            <label class="sr-only" for="report-status-<?= (int)$report['id'] ?>">Report status</label>
                                            <select id="report-status-<?= (int)$report['id'] ?>" name="report_status" class="report-status-filter">
                                                <?php foreach (['Pending', 'Reviewed', 'Resolved'] as $status_option): ?>
                                                    <option value="<?= $status_option ?>" <?= $report_status === $status_option ? 'selected' : '' ?>><?= $status_option ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <label class="sr-only" for="report-note-<?= (int)$report['id'] ?>">Admin note</label>
                                            <textarea id="report-note-<?= (int)$report['id'] ?>" name="admin_note" rows="2" placeholder="Optional admin note"><?= htmlspecialchars($report['admin_note'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                                            <button type="submit" name="update_report" class="report-action-btn">Save review</button>
                                        </form>
                                        <form method="POST" onsubmit="return confirm('Delete this report permanently?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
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

    <!-- SCREENSHOT PREVIEW MODAL -->
    <div id="screenshotModal" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,0.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;">
        <div class="pro-card" style="width:100%; max-width:520px; max-height:90vh; display:flex; flex-direction:column; padding:24px; text-align:center;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; border-bottom:1px solid var(--pro-border); padding-bottom:12px;">
                <h3 style="color:#fff; font-size:18px; margin:0;"><i class="fa-solid fa-receipt" style="color:var(--accent-primary); margin-right:8px;"></i> Payment Screenshot Viewer</h3>
                <button onclick="closeScreenshotModal()" style="background:none; border:none; color:#94a3b8; font-size:20px; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div style="overflow-y:auto; flex-grow:1; display:flex; justify-content:center; align-items:center;">
                <img id="modalImageSrc" src="" alt="Payment Screenshot" style="max-width:100%; max-height:70vh; border-radius:10px; border:1px solid var(--pro-border); object-fit:contain;">
            </div>
            <div style="margin-top:18px;">
                <a id="downloadImageBtn" href="" target="_blank" class="btn btn-outline btn-sm" style="font-size:13px; border-radius: 8px; padding: 8px 16px;">
                    <i class="fa-solid fa-arrow-up-right-from-square"></i> Open Original Image
                </a>
            </div>
        </div>
    </div>

    <!-- Add Movie Modal -->
    <div id="addMovieModal" style="display:none; position:fixed; inset:0; z-index:999; background:rgba(0,0,0,0.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;">
        <div class="pro-card" style="width:100%; max-width:650px; max-height:90vh; overflow-y:auto; padding:35px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; border-bottom:1px solid var(--pro-border); padding-bottom:15px;">
                <h3 style="color:#fff; margin:0; font-size:20px;"><i class="fa-solid fa-plus-circle" style="color:#6366f1; margin-right:8px;"></i> Add New Movie</h3>
                <button onclick="document.getElementById('addMovieModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:22px; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:18px;">
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Movie Title *</label>
                        <input type="text" name="title" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Genre *</label>
                        <input type="text" name="genre" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Duration (Mins) *</label>
                        <input type="number" name="duration" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Ticket Price (Rs.) *</label>
                        <input type="number" step="0.01" name="price" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Rating (0 - 10)</label>
                        <input type="number" step="0.1" name="rating" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" value="8.9">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Screening / Release Date</label>
                        <input type="date" name="release_date" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                    </div>
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Poster Image URL</label>
                        <input type="url" name="poster_image" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                    </div>
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">YouTube Trailer URL *</label>
                        <input type="url" name="trailer_url" class="form-control" placeholder="https://www.youtube.com/watch?v=XXXXXXXXXXX" required style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Movie Status</label>
                        <select name="status" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                            <option value="now_showing" style="background:#0f1420;">Now Showing</option>
                            <option value="coming_soon" style="background:#0f1420;">Coming Soon</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Daily Showtimes</label>
                        <input type="text" name="show_times" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" value="11:00 AM, 03:00 PM, 07:00 PM">
                    </div>
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Description</label>
                        <textarea name="description" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" rows="3"></textarea>
                    </div>
                </div>
                <button type="submit" name="add_movie" class="btn btn-accent btn-lg" style="width:100%; margin-top:20px; border-radius: 12px; font-weight: 700; background: linear-gradient(135deg, #6366f1, #4f46e5); padding: 14px;">
                    <i class="fa-solid fa-check"></i> Save & Publish Movie
                </button>
            </form>
        </div>
    </div>

    <!-- Edit Movie Modal -->
    <div id="editMovieModal" style="display:none; position:fixed; inset:0; z-index:999; background:rgba(0,0,0,0.85); backdrop-filter:blur(12px); align-items:center; justify-content:center; padding:20px;">
        <div class="pro-card" style="width:100%; max-width:650px; max-height:90vh; overflow-y:auto; padding:35px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; border-bottom:1px solid var(--pro-border); padding-bottom:15px;">
                <h3 style="color:#fff; margin:0; font-size:20px;"><i class="fa-solid fa-pen-to-square" style="color:#6366f1; margin-right:8px;"></i> Edit Movie Details</h3>
                <button onclick="document.getElementById('editMovieModal').style.display='none'" style="background:none; border:none; color:#94a3b8; font-size:22px; cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="movie_id" id="edit_id">
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:18px;">
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Movie Title</label>
                        <input type="text" name="title" id="edit_title" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Genre</label>
                        <input type="text" name="genre" id="edit_genre" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Duration (Mins)</label>
                        <input type="number" name="duration" id="edit_duration" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Ticket Price (Rs.)</label>
                        <input type="number" step="0.01" name="price" id="edit_price" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Rating</label>
                        <input type="number" step="0.1" name="rating" id="edit_rating" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Screening / Release Date</label>
                        <input type="date" name="release_date" id="edit_release_date" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                    </div>
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Poster Image URL</label>
                        <input type="url" name="poster_image" id="edit_poster" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                    </div>
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">YouTube Trailer URL *</label>
                        <input type="url" name="trailer_url" id="edit_trailer" placeholder="https://www.youtube.com/watch?v=XXXXXXXXXXX" required class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Status</label>
                        <select name="status" id="edit_status" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                            <option value="now_showing" style="background:#0f1420;">Now Showing</option>
                            <option value="coming_soon" style="background:#0f1420;">Coming Soon</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Daily Showtimes</label>
                        <input type="text" name="show_times" id="edit_show_times" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;">
                    </div>
                    <div class="form-group" style="grid-column:1/-1;">
                        <label class="form-label" style="color:#94a3b8; font-size:13px; font-weight:600;">Description</label>
                        <textarea name="description" id="edit_desc" class="form-control" style="background:rgba(5,7,11,0.6); border-color:var(--pro-border); color:#fff; border-radius: 10px; padding: 12px;" rows="3"></textarea>
                    </div>
                </div>
                <button type="submit" name="edit_movie" class="btn btn-accent btn-lg" style="width:100%; margin-top:20px; border-radius: 12px; font-weight: 700; background: linear-gradient(135deg, #6366f1, #4f46e5); padding: 14px;">
                    <i class="fa-solid fa-floppy-disk"></i> Update Movie Details
                </button>
            </form>
        </div>
    </div>

    <script>
    function switchTab(tabId, btn) {
        document.querySelectorAll('.tab-pane').forEach(p => p.style.display = 'none');
        document.querySelectorAll('.pro-tab-btn').forEach(b => {
            b.classList.remove('active');
            b.setAttribute('aria-selected', 'false');
        });
        document.getElementById(tabId).style.display = 'block';
        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
    }

    const initialTab = <?= json_encode($active_tab) ?>;
    const initialTabButton = document.querySelector(`[data-tab-target="${initialTab}"]`);
    if (initialTabButton) {
        switchTab(initialTab, initialTabButton);
    }

    function toggleAdminSidebar() {
        const isOpen = document.body.classList.toggle('admin-sidebar-open');
        document.getElementById('adminMenuToggle').setAttribute('aria-expanded', String(isOpen));
    }

    function closeAdminSidebar() {
        document.body.classList.remove('admin-sidebar-open');
        document.getElementById('adminMenuToggle').setAttribute('aria-expanded', 'false');
    }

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

    function closeCustomerModal() {
        document.getElementById('editCustomerModal').style.display = 'none';
    }

    function openCreateCustomerModal() {
        document.getElementById('createCustomerModal').style.display = 'flex';
        document.querySelector('#createCustomerModal input[name="name"]').focus();
    }

    function closeCreateCustomerModal() {
        document.getElementById('createCustomerModal').style.display = 'none';
    }

    document.querySelectorAll('.account-edit-button').forEach((button) => {
        button.addEventListener('click', () => openCustomerModal(JSON.parse(button.dataset.user)));
    });

    document.getElementById('editCustomerModal').addEventListener('click', (event) => {
        if (event.target.id === 'editCustomerModal') {
            closeCustomerModal();
        }
    });
    document.getElementById('createCustomerModal').addEventListener('click', (event) => {
        if (event.target.id === 'createCustomerModal') {
            closeCreateCustomerModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeCustomerModal();
            closeCreateCustomerModal();
            closeAdminSidebar();
            closeAccountActionModal();
        }
    });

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

    function closeAccountActionModal() {
        accountActionModal.style.display = 'none';
        pendingAccountForm = null;
    }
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
    accountActionModal.addEventListener('click', (event) => {
        if (event.target === accountActionModal) closeAccountActionModal();
    });
    document.getElementById('confirmAccountAction').addEventListener('click', () => {
        if (pendingAccountForm) {
            HTMLFormElement.prototype.submit.call(pendingAccountForm);
        }
    });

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
            if (activeUserSort.column === 0) {
                return (Number(leftValue.replace('#', '')) - Number(rightValue.replace('#', ''))) * activeUserSort.direction;
            }
            if (activeUserSort.column === 7) {
                return (Date.parse(leftValue) - Date.parse(rightValue)) * activeUserSort.direction;
            }
            return leftValue.localeCompare(rightValue, undefined, { numeric: true, sensitivity: 'base' }) * activeUserSort.direction;
        });
        const pageCount = Math.max(1, Math.ceil(matchingRows.length / usersPageSize));
        usersPage = Math.min(usersPage, pageCount);
        const firstVisible = (usersPage - 1) * usersPageSize;
        const visibleRows = new Set(matchingRows.slice(firstVisible, firstVisible + usersPageSize));
        rows.forEach((row) => {
            row.style.display = visibleRows.has(row) ? '' : 'none';
        });
        document.getElementById('noUserMatches').style.display = rows.length > 0 && matchingRows.length === 0 ? 'block' : 'none';
        document.getElementById('usersPageSummary').textContent = matchingRows.length === 0
            ? 'Showing 0 of 0 customers'
            : `Showing ${firstVisible + 1}–${Math.min(firstVisible + usersPageSize, matchingRows.length)} of ${matchingRows.length} customers`;
        document.getElementById('usersPageNumber').textContent = `${usersPage} / ${pageCount}`;
        document.getElementById('usersPreviousPage').disabled = usersPage <= 1;
        document.getElementById('usersNextPage').disabled = usersPage >= pageCount;
    }

    usersSearch.addEventListener('input', () => {
        usersPage = 1;
        filterUsersTable();
    });
    document.getElementById('usersPreviousPage').addEventListener('click', () => {
        usersPage = Math.max(1, usersPage - 1);
        filterUsersTable();
    });
    document.getElementById('usersNextPage').addEventListener('click', () => {
        usersPage++;
        filterUsersTable();
    });
    document.querySelectorAll('#usersTable thead th').forEach((header, index) => {
        if (index === 9) return;
        header.tabIndex = 0;
        header.setAttribute('role', 'button');
        header.addEventListener('click', () => {
            if (activeUserSort.column === index) {
                activeUserSort.direction *= -1;
            } else {
                activeUserSort = { column: index, direction: 1 };
            }
            usersPage = 1;
            filterUsersTable();
        });
        header.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                header.click();
            }
        });
    });
    document.querySelectorAll('.user-filter-pill').forEach((button) => {
        button.addEventListener('click', () => {
            activeUserFilter = button.dataset.userFilter;
            usersPage = 1;
            document.querySelectorAll('.user-filter-pill').forEach((pill) => pill.classList.remove('active'));
            button.classList.add('active');
            filterUsersTable();
        });
    });
    filterUsersTable();

    const activityMetric = document.getElementById('activityMetric');
    activityMetric.addEventListener('change', () => {
        const metric = activityMetric.value;
        const columns = document.querySelectorAll('.activity-chart-column');
        let maximum = 1;
        columns.forEach((column) => maximum = Math.max(maximum, Number(column.dataset[metric]) || 0));
        columns.forEach((column) => {
            const value = Number(column.dataset[metric]) || 0;
            column.querySelector('.activity-chart-value').textContent = String(value);
            column.querySelector('.activity-chart-bar').style.height = `${Math.max(4, Math.round((value / maximum) * 100))}%`;
            column.title = `${column.querySelector('small').textContent}: ${column.dataset.bookings} bookings, ${column.dataset.tickets} tickets`;
        });
    });

    function filterTicketTable() {
        const query = document.getElementById('ticketSearch').value.trim().toLowerCase();
        const status = document.getElementById('ticketStatusFilter').value;
        let visible = 0;
        document.querySelectorAll('#ticketsTable tbody tr[data-ticket-search]').forEach((row) => {
            const matches = row.dataset.ticketSearch.includes(query)
                && (status === 'all' || row.dataset.ticketStatus === status);
            row.style.display = matches ? '' : 'none';
            if (matches) visible++;
        });
        document.getElementById('noTicketMatches').style.display = visible === 0 ? 'block' : 'none';
    }
    document.getElementById('ticketSearch').addEventListener('input', filterTicketTable);
    document.getElementById('ticketStatusFilter').addEventListener('change', filterTicketTable);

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
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'theater-movie-sales-report.csv';
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    function openEditModal(movie) {
        document.getElementById('edit_id').value = movie.id;
        document.getElementById('edit_title').value = movie.title || '';
        document.getElementById('edit_genre').value = movie.genre || '';
        document.getElementById('edit_duration').value = movie.duration || 120;
        document.getElementById('edit_price').value = movie.price || 350;
        document.getElementById('edit_rating').value = movie.rating || 4.5;
        document.getElementById('edit_release_date').value = movie.release_date || '';
        document.getElementById('edit_poster').value = movie.poster_image || '';
        document.getElementById('edit_trailer').value = movie.trailer_url || '';
        document.getElementById('edit_status').value = movie.status || 'now_showing';
        document.getElementById('edit_show_times').value = movie.show_times || '';
        document.getElementById('edit_desc').value = movie.description || '';
        document.getElementById('editMovieModal').style.display = 'flex';
    }

    function filterBookingsTable() {
        let filter = document.getElementById('bookingSearch').value.toLowerCase();
        let rows = document.querySelectorAll('#bookingsTable tbody tr');
        rows.forEach(row => {
            let text = row.innerText.toLowerCase();
            row.style.display = text.includes(filter) ? '' : 'none';
        });
    }

    function filterReports() {
        const filter = document.getElementById('reportStatusFilter').value;
        const rows = document.querySelectorAll('#reportsTable tbody tr[data-report-status]');
        let visibleCount = 0;
        rows.forEach((row) => {
            const matches = filter === 'all' || row.dataset.reportStatus === filter;
            row.style.display = matches ? '' : 'none';
            if (matches) visibleCount++;
        });
        const emptyFilterMessage = document.getElementById('noFilteredReports');
        emptyFilterMessage.style.display = rows.length > 0 && visibleCount === 0 ? 'block' : 'none';
    }

    function openScreenshotModal(imageUrl) {
        document.getElementById('modalImageSrc').src = imageUrl;
        document.getElementById('downloadImageBtn').href = imageUrl;
        document.getElementById('screenshotModal').style.display = 'flex';
    }

    function closeScreenshotModal() {
        document.getElementById('screenshotModal').style.display = 'none';
        document.getElementById('modalImageSrc').src = '';
    }
    </script>
</body>
</html>