<?php
require_once __DIR__ . '/customer_helpers.php';

function theaterCreateCustomerAccount($conn, $input, $files) {
    $name = trim((string)($input['name'] ?? ''));
    $username = trim((string)($input['username'] ?? ''));
    $email = strtolower(trim((string)($input['email'] ?? '')));
    $phone = trim((string)($input['phone'] ?? ''));
    $password = is_string($input['password'] ?? null) ? $input['password'] : '';
    $confirmation = is_string($input['confirm_password'] ?? null) ? $input['confirm_password'] : '';
    $fullAddress = trim((string)($input['full_address'] ?? ''));
    $municipality = trim((string)($input['municipality'] ?? ''));
    $district = trim((string)($input['district'] ?? ''));
    $province = trim((string)($input['province'] ?? ''));
    $country = trim((string)($input['country'] ?? 'Nepal')) ?: 'Nepal';
    $gender = trim((string)($input['gender'] ?? ''));
    $birthDateInput = $input['date_of_birth'] ?? '';
    $birthDate = is_string($birthDateInput) ? trim($birthDateInput) : '';

    if ($name === '' || strlen($name) > 100
        || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)
        || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100
        || !theaterIsValidPhoneNumber($phone)
        || $fullAddress === '' || strlen($fullAddress) > 255
        || $municipality === '' || strlen($municipality) > 120
        || $district === '' || strlen($district) > 120
        || $province === '' || strlen($province) > 120
        || strlen($country) > 100
        || !in_array($gender, ['', 'Male', 'Female', 'Other', 'Prefer not to say'], true)
        || !theaterValidOptionalBirthDate($birthDate)) {
        return ['error' => 'Check the required fields and enter a valid email address, phone number, and profile details.'];
    }

    if (strlen($password) < 8 || strlen($password) > 72) {
        return ['error' => 'Password must be between 8 and 72 characters long.'];
    }
    if (!hash_equals($password, $confirmation)) {
        return ['error' => 'The passwords do not match.'];
    }

    $duplicate = $conn->prepare('SELECT username, email FROM users WHERE username = ? OR email = ? LIMIT 1');
    $duplicate->bind_param('ss', $username, $email);
    $duplicate->execute();
    $existing = $duplicate->get_result()->fetch_assoc();
    $duplicate->close();
    if ($existing) {
        if (strcasecmp((string)$existing['username'], $username) === 0) {
            return ['error' => 'That username is already in use.'];
        }
        return ['error' => 'That email address is already registered.'];
    }

    try {
        $profileImage = theaterStoreProfileImage($files['profile_pic'] ?? null);
    } catch (RuntimeException $exception) {
        return ['error' => $exception->getMessage()];
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if (!is_string($passwordHash)) {
        if ($profileImage !== null) {
            theaterRemoveProfileImage($profileImage);
        }
        throw new RuntimeException('Password hashing failed.');
    }
    $birthDateValue = $birthDate === '' ? null : $birthDate;

    try {
        $statement = $conn->prepare("INSERT INTO users
            (name, username, email, phone, password, full_address, municipality, district, province, country, gender, date_of_birth, profile_image, is_verified)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $statement->bind_param(
            'sssssssssssss',
            $name,
            $username,
            $email,
            $phone,
            $passwordHash,
            $fullAddress,
            $municipality,
            $district,
            $province,
            $country,
            $gender,
            $birthDateValue,
            $profileImage
        );
        $statement->execute();
        $statement->close();
    } catch (mysqli_sql_exception $exception) {
        if ($profileImage !== null) {
            theaterRemoveProfileImage($profileImage);
        }
        if ((int)$exception->getCode() === 1062) {
            return ['error' => 'That username or email address is already registered.'];
        }
        throw $exception;
    }

    return ['error' => ''];
}
