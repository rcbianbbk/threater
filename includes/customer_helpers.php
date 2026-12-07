<?php
function theaterIsValidPhoneNumber($phone) {
    $phone = trim((string)$phone);
    $digits = preg_replace('/\D/', '', $phone);

    return preg_match('/^\+?[0-9][0-9\s().-]{5,19}$/', $phone) === 1
        && strlen($digits) >= 7
        && strlen($digits) <= 15;
}

function theaterStoreProfileImage($file) {
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !isset($file['tmp_name'], $file['size'])
        || (int)$file['size'] < 1
        || (int)$file['size'] > 5 * 1024 * 1024
        || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Choose an image smaller than 5 MB and try again.');
    }

    if (!class_exists('finfo')) {
        throw new RuntimeException('Image validation is unavailable on this server.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extensions[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('Profile pictures must be JPG, PNG, or WEBP images.');
    }

    $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('The profile picture folder could not be created.');
    }

    $fileName = 'profile_' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $destination = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('The profile picture could not be saved.');
    }

    return $fileName;
}

function theaterRemoveProfileImage($fileName) {
    if (!is_string($fileName) || preg_match('/^profile_[a-f0-9]{32}\.(?:jpg|png|webp)$/', $fileName) !== 1) {
        return;
    }

    $imagePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $fileName;
    if (is_file($imagePath) && !unlink($imagePath)) {
        error_log('Unable to remove unused profile image: ' . $fileName);
    }
}

function theaterValidOptionalBirthDate($value) {
    if ($value === '') {
        return true;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false
        && $date->format('Y-m-d') === $value
        && $date <= new DateTimeImmutable('today')
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
}
