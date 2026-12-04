<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db.php'; // आफ्नो mysqli कनेक्सन ($conn) भएको फाइल

// Redirect हुने URL (आफ्नो पेज र ट्याबअनुसार मिलाउनुहोस्)
$redirectBase = 'admin.php?tab=customers';

// १. Admin लगइन छ कि छैन जाँच्ने
$role = $_SESSION['role'] ?? $_SESSION['user_role'] ?? '';
$isAdmin = !empty($_SESSION['admin_logged_in']) || strtolower((string)$role) === 'admin';

if (!$isAdmin) {
    http_response_code(403);
    die("Access denied: Admin मात्रले खाता डिलिट गर्न सक्छ।");
}

// २. POST अनुरोध मात्र स्वीकार गर्ने
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: {$redirectBase}");
    exit;
}

// ३. CSRF Token जाँच्ने
$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    die("Invalid CSRF token. कृपया पेज रिफ्रेस गरेर फेरि प्रयास गर्नुहोस्।");
}

// ४. User ID भ्यालिडेट गर्ने
$userId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
if (!$userId || $userId <= 0) {
    header("Location: {$redirectBase}&msg=invalid_user");
    exit;
}

// ५. आफ्नै चालु Admin सेसनको खाता डिलिट हुनबाट जोगाउने
$currentAdminId = (int)($_SESSION['user_id'] ?? $_SESSION['admin_id'] ?? 0);
if ($currentAdminId > 0 && $userId === $currentAdminId) {
    header("Location: {$redirectBase}&msg=cannot_delete_self");
    exit;
}

// ६. Transaction सुरु गरेर युजर (र आवश्यक भए सम्बन्धित bookings) डिलिट गर्ने
$conn->begin_transaction();

try {
    // यदि bookings टेबलमा user_id कलम छ भने पहिले त्यसका रेकर्ड हटाउने
    // (तपाईंको bookings टेबलमा user_id छैन भने यो ब्लक हटाउन सक्नुहुन्छ)
    $checkCol = $conn->query("SHOW COLUMNS FROM `bookings` LIKE 'user_id'");
    if ($checkCol && $checkCol->num_rows > 0) {
        $delBookings = $conn->prepare("DELETE FROM `bookings` WHERE `user_id` = ?");
        if (!$delBookings) {
            throw new Exception("Bookings cleanup failed: " . $conn->error);
        }
        $delBookings->bind_param("i", $userId);
        if (!$delBookings->execute()) {
            throw new Exception("Bookings delete failed: " . $delBookings->error);
        }
        $delBookings->close();
    }

    // users टेबलबाट खाता डिलिट गर्ने
    // (तपाईंको टेबलको नाम 'users' र primary key 'id' होइन भने त्यही अनुसार बदल्नुहोस्)
    $stmt = $conn->prepare("DELETE FROM `users` WHERE `id` = ?");
    if (!$stmt) {
        throw new Exception("User delete prepare failed: " . $conn->error);
    }
    $stmt->bind_param("i", $userId);
    if (!$stmt->execute()) {
        throw new Exception("User delete failed: " . $conn->error);
    }

    $affected = $stmt->affected_rows;
    $stmt->close();

    $conn->commit();

    if ($affected > 0) {
        header("Location: {$redirectBase}&msg=user_deleted");
    } else {
        header("Location: {$redirectBase}&msg=user_not_found");
    }
    exit;
} catch (Exception $e) {
    $conn->rollback();
    die("खाता डिलिट गर्न सकिएन: " . htmlspecialchars($e->getMessage()));
}