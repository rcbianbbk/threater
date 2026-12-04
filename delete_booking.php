<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'db.php'; // आफ्नो mysqli कनेक्सन ($conn) भएको फाइल

// १. Admin लगइन छ कि छैन जाँच्ने
$role = $_SESSION['role'] ?? $_SESSION['user_role'] ?? '';
$isAdmin = !empty($_SESSION['admin_logged_in']) || strtolower((string)$role) === 'admin';

if (!$isAdmin) {
    http_response_code(403);
    die("Access denied: Admin मात्रले यो रेकर्ड डिलिट गर्न सक्छ।");
}

// २. POST अनुरोध मात्र स्वीकार गर्ने
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php"); // आफ्नो मुख्य टेबल पेजको नाम राख्नुहोस्
    exit;
}

// ३. CSRF Token जाँच्ने
$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
    die("Invalid CSRF token. कृपया पेज रिफ्रेस गरेर फेरि प्रयास गर्नुहोस्।");
}

// ४. Booking ID भ्यालिडेट गर्ने
$bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
if (!$bookingId || $bookingId <= 0) {
    header("Location: index.php?msg=invalid_id");
    exit;
}

// ५. डिलिट गर्नुअघि receipt फाइलको पाथ तान्ने
$receiptPath = null;
$selectStmt = $conn->prepare("SELECT receipt_path FROM bookings WHERE id = ? LIMIT 1");
if (!$selectStmt) {
    die("Select query failed: " . htmlspecialchars($conn->error));
}
$selectStmt->bind_param("i", $bookingId);
$selectStmt->execute();
$selectStmt->bind_result($receiptPath);
$found = $selectStmt->fetch();
$selectStmt->close();

if (!$found) {
    header("Location: index.php?msg=not_found");
    exit;
}

// ६. डेटाबेसबाट रेकर्ड डिलिट गर्ने
$deleteStmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
if (!$deleteStmt) {
    die("Delete query failed: " . htmlspecialchars($conn->error));
}
$deleteStmt->bind_param("i", $bookingId);

if (!$deleteStmt->execute()) {
    $err = $deleteStmt->error;
    $deleteStmt->close();
    die("रेकर्ड डिलिट गर्न सकिएन: " . htmlspecialchars($err));
}
$deleteStmt->close();

// ७. uploads/payments भित्रको स्क्रिनसट फाइल सुरक्षित रूपमा डिलिट गर्ने
if (!empty($receiptPath)) {
    $baseDir = realpath(__DIR__ . '/uploads/payments');
    $cleanRelPath = ltrim(str_replace('\\', '/', $receiptPath), '/');
    $targetFile = realpath(__DIR__ . '/' . $cleanRelPath);

    if (
        $baseDir !== false &&
        $targetFile !== false &&
        strpos($targetFile, $baseDir . DIRECTORY_SEPARATOR) === 0 &&
        is_file($targetFile)
    ) {
        @unlink($targetFile);
    }
}

// ८. सफलतापूर्वक डिलिट भएपछि मुख्य पेजमा फर्काउने
header("Location: index.php?msg=deleted");
exit;