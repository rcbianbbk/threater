<?php
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['image'])
    || !is_string($_POST['image'])
    || !preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=\r\n]+)$/', $_POST['image'], $matches)) {
    http_response_code(400);
    exit('A valid PNG image is required.');
}

$image_data = base64_decode($matches[1], true);
if ($image_data === false || $image_data === '' || strlen($image_data) > 5 * 1024 * 1024
    || substr($image_data, 0, 8) !== "\x89PNG\r\n\x1a\n") {
    http_response_code(400);
    exit('The PNG image is invalid or exceeds the 5 MB limit.');
}

$upload_dir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
if (!is_dir($upload_dir) && !mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
    http_response_code(500);
    exit('Unable to prepare image storage.');
}

$file_name = 'ss_' . bin2hex(random_bytes(12)) . '.png';
$file_path = $upload_dir . DIRECTORY_SEPARATOR . $file_name;
if (file_put_contents($file_path, $image_data, LOCK_EX) === false) {
    http_response_code(500);
    exit('Failed to save image.');
}

$stmt = $conn->prepare("INSERT INTO screenshots (image_path) VALUES (?)");
$stmt->bind_param("s", $file_name);
try {
    $stmt->execute();
    echo 'Screenshot successfully saved.';
} catch (mysqli_sql_exception $exception) {
    unlink($file_path);
    error_log('Screenshot record creation failed: ' . $exception->getMessage());
    http_response_code(500);
    echo 'Failed to save image.';
}
