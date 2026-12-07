<?php
$page_title = 'My Profile';
date_default_timezone_set('Asia/Kathmandu');
include 'db.php';
require_once __DIR__ . '/includes/customer_helpers.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
theaterRequireActiveUser($conn);

if (empty($_SESSION['user_id'])) {
    theaterRedirect('login.php?redirect=' . rawurlencode($_SERVER['REQUEST_URI'] ?? theaterUrl('profile.php')));
}

$userId = (int)$_SESSION['user_id'];
$message = '';
$error = '';
$flash = $_SESSION['profile_flash'] ?? null;
unset($_SESSION['profile_flash']);
$csrfToken = $_SESSION['profile_csrf'] ?? '';
if (!is_string($csrfToken) || strlen($csrfToken) !== 64) {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['profile_csrf'] = $csrfToken;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedCsrf) || !hash_equals($csrfToken, $submittedCsrf)) {
        http_response_code(403);
        $error = 'Your session expired. Reload this page and try again.';
    } else {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        if ($action === 'update_profile') {
            $name = trim((string)($_POST['name'] ?? ''));
            $username = trim((string)($_POST['username'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $fullAddress = trim((string)($_POST['full_address'] ?? ''));
            $municipality = trim((string)($_POST['municipality'] ?? ''));
            $district = trim((string)($_POST['district'] ?? ''));
            $province = trim((string)($_POST['province'] ?? ''));
            $country = trim((string)($_POST['country'] ?? 'Nepal')) ?: 'Nepal';
            $gender = is_string($_POST['gender'] ?? null) ? trim($_POST['gender']) : '';
            $birthDate = is_string($_POST['date_of_birth'] ?? null) ? trim($_POST['date_of_birth']) : '';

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
                $error = 'Check the required fields and enter valid account details.';
            } else {
                $duplicate = $conn->prepare('SELECT username, email FROM users
                    WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
                $duplicate->bind_param('ssi', $username, $email, $userId);
                $duplicate->execute();
                $existing = $duplicate->get_result()->fetch_assoc();
                $duplicate->close();

                if ($existing) {
                    $error = strcasecmp((string)$existing['username'], $username) === 0
                        ? 'That username is already in use.'
                        : 'That email address is already registered.';
                } else {
                    $birthDateValue = $birthDate === '' ? null : $birthDate;
                    try {
                        $update = $conn->prepare('UPDATE users SET name = ?, username = ?, email = ?, phone = ?,
                            full_address = ?, municipality = ?, district = ?, province = ?, country = ?, gender = ?,
                            date_of_birth = ? WHERE id = ?');
                        $update->bind_param(
                            'sssssssssssi',
                            $name,
                            $username,
                            $email,
                            $phone,
                            $fullAddress,
                            $municipality,
                            $district,
                            $province,
                            $country,
                            $gender,
                            $birthDateValue,
                            $userId
                        );
                        $update->execute();
                        $update->close();
                        $_SESSION['user_name'] = $name;
                        $_SESSION['profile_flash'] = ['type' => 'success', 'message' => 'Account details updated.'];
                        theaterRedirect('profile.php');
                    } catch (mysqli_sql_exception $exception) {
                        if ((int)$exception->getCode() === 1062) {
                            $error = 'That username or email address is already assigned to another account.';
                        } else {
                            throw $exception;
                        }
                    }
                }
            }
        } elseif ($action === 'upload_photo') {
            try {
                $imageName = theaterStoreProfileImage($_FILES['profile_pic'] ?? null);
                if ($imageName === null) {
                    $error = 'Select a profile picture to upload.';
                } else {
                    $update = $conn->prepare('UPDATE users SET profile_image = ? WHERE id = ?');
                    $update->bind_param('si', $imageName, $userId);
                    $update->execute();
                    $update->close();
                    $_SESSION['profile_flash'] = ['type' => 'success', 'message' => 'Profile picture updated.'];
                    theaterRedirect('profile.php');
                }
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            } catch (mysqli_sql_exception $exception) {
                if (isset($imageName) && is_string($imageName)) {
                    theaterRemoveProfileImage($imageName);
                }
                error_log('Profile picture update failed: ' . $exception->getMessage());
                $error = 'The profile picture could not be saved. Please try again.';
            }
        } elseif ($action === 'change_password') {
            $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
            $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
            $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

            if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
                $error = 'Choose a password between 8 and 72 characters long.';
            } elseif (!hash_equals($newPassword, $confirmPassword)) {
                $error = 'The new passwords do not match.';
            } else {
                $passwordStmt = $conn->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
                $passwordStmt->bind_param('i', $userId);
                $passwordStmt->execute();
                $storedPassword = $passwordStmt->get_result()->fetch_assoc()['password'] ?? '';
                $passwordStmt->close();

                $currentPasswordValid = password_verify($currentPassword, (string)$storedPassword)
                    || hash_equals((string)$storedPassword, $currentPassword);
                if (!$currentPasswordValid) {
                    $error = 'Your current password is incorrect.';
                } else {
                    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    if (!is_string($passwordHash)) {
                        throw new RuntimeException('Password hashing failed.');
                    }

                    require_once __DIR__ . '/includes/password_reset_db.php';
                    passwordResetEnsureTables($conn);
                    $conn->begin_transaction();
                    try {
                        $updatePassword = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                        $updatePassword->bind_param('si', $passwordHash, $userId);
                        $updatePassword->execute();
                        $updatePassword->close();

                        $invalidateTokens = $conn->prepare('UPDATE password_reset_tokens SET used_at = NOW()
                            WHERE user_id = ? AND used_at IS NULL');
                        $invalidateTokens->bind_param('i', $userId);
                        $invalidateTokens->execute();
                        $invalidateTokens->close();
                        $conn->commit();
                        $_SESSION['profile_flash'] = ['type' => 'success', 'message' => 'Password changed successfully.'];
                        theaterRedirect('profile.php');
                    } catch (Throwable $exception) {
                        $conn->rollback();
                        throw $exception;
                    }
                }
            }
        } else {
            $error = 'Choose a valid profile action.';
        }
    }
}

$userStmt = $conn->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$userStmt->bind_param('i', $userId);
$userStmt->execute();
$user = $userStmt->get_result()->fetch_assoc();
$userStmt->close();
if (!$user) {
    unset($_SESSION['user_id'], $_SESSION['user_name']);
    theaterRedirect('login.php');
}

$message = is_array($flash) && ($flash['type'] ?? '') === 'success'
    ? (string)($flash['message'] ?? '')
    : '';
$userInitial = strtoupper(substr(trim((string)$user['name']), 0, 1));
$profileImage = basename((string)($user['profile_image'] ?? ''));
$hasProfileImage = $profileImage !== ''
    && is_file(__DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $profileImage);

$statsStmt = $conn->prepare("SELECT COUNT(*) AS total_bookings, COALESCE(SUM(total_amount), 0) AS total_spent
    FROM bookings
    WHERE user_id = ?
      AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'canceled')
      AND LOWER(TRIM(COALESCE(payment_status, ''))) NOT IN ('cancelled', 'canceled', 'refund', 'refunded')");
$statsStmt->bind_param('i', $userId);
$statsStmt->execute();
$stats = $statsStmt->get_result()->fetch_assoc() ?: ['total_bookings' => 0, 'total_spent' => 0];
$statsStmt->close();
$escape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
include 'includes/header.php';
?>

<main class="container customer-profile-page">
    <header class="customer-profile-heading">
        <div>
            <p class="customer-profile-eyebrow">CUSTOMER ACCOUNT</p>
            <h1>My Profile</h1>
            <p>Manage your account details, tickets, and security settings.</p>
        </div>
        <a class="btn btn-outline" href="logout.php"><i class="fa-solid fa-arrow-right-from-bracket"></i> Log Out</a>
    </header>

    <?php if ($message !== ''): ?>
        <div class="alert alert-success" role="status"><?= $escape($message) ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= $escape($error) ?></div>
    <?php endif; ?>

    <div class="customer-profile-grid">
        <aside class="glass-card customer-profile-sidebar">
            <div class="customer-profile-avatar">
                <?php if ($hasProfileImage): ?>
                    <img src="uploads/<?= $escape($profileImage) ?>" alt="Profile picture">
                <?php else: ?>
                    <span><?= $escape($userInitial) ?></span>
                <?php endif; ?>
            </div>
            <h2><?= $escape($user['name']) ?></h2>
            <p class="customer-profile-username">@<?= $escape($user['username'] ?? '') ?></p>
            <p class="customer-profile-email"><?= $escape($user['email']) ?></p>
            <form method="POST" enctype="multipart/form-data" class="customer-profile-photo-form">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" name="action" value="upload_photo">
                <label for="profilePicture" class="btn btn-outline btn-sm"><i class="fa-solid fa-camera"></i> Change Picture</label>
                <input id="profilePicture" type="file" name="profile_pic" accept="image/jpeg,image/png,image/webp" required>
                <button class="btn btn-primary btn-sm" type="submit">Upload</button>
                <small>JPG, PNG, or WEBP up to 5 MB.</small>
            </form>

            <div class="customer-profile-stats">
                <div><span>Total bookings</span><strong><?= (int)$stats['total_bookings'] ?></strong></div>
                <div><span>Total spent</span><strong>Rs. <?= number_format((float)$stats['total_spent'], 2) ?></strong></div>
            </div>
            <a href="my_bookings.php" class="btn btn-accent customer-profile-ticket-link"><i class="fa-solid fa-ticket"></i> Booking History &amp; Tickets</a>
        </aside>

        <section class="customer-profile-content">
            <div class="glass-card customer-profile-card">
                <h2><i class="fa-solid fa-user-pen"></i> Account Information</h2>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="update_profile">
                    <div class="customer-profile-form-grid">
                        <div class="form-group">
                            <label class="form-label" for="profileName">Full Name *</label>
                            <input id="profileName" class="form-control" type="text" name="name" maxlength="100" required value="<?= $escape($user['name']) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profileUsername">Username *</label>
                            <input id="profileUsername" class="form-control" type="text" name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._\x2D]+" required value="<?= $escape($user['username'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profileEmail">Email Address *</label>
                            <input id="profileEmail" class="form-control" type="email" name="email" maxlength="100" required value="<?= $escape($user['email']) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profilePhone">Phone Number *</label>
                            <input id="profilePhone" class="form-control" type="tel" name="phone" maxlength="20" required value="<?= $escape($user['phone'] ?? '') ?>">
                        </div>
                        <div class="form-group customer-profile-full">
                            <label class="form-label" for="profileAddress">Full Address *</label>
                            <input id="profileAddress" class="form-control" type="text" name="full_address" maxlength="255" required value="<?= $escape($user['full_address'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profileMunicipality">City / Municipality *</label>
                            <input id="profileMunicipality" class="form-control" type="text" name="municipality" maxlength="120" required value="<?= $escape($user['municipality'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profileDistrict">District *</label>
                            <input id="profileDistrict" class="form-control" type="text" name="district" maxlength="120" required value="<?= $escape($user['district'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profileProvince">Province *</label>
                            <input id="profileProvince" class="form-control" type="text" name="province" maxlength="120" required value="<?= $escape($user['province'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profileCountry">Country *</label>
                            <input id="profileCountry" class="form-control" type="text" name="country" maxlength="100" required value="<?= $escape($user['country'] ?? 'Nepal') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profileGender">Gender <span>(optional)</span></label>
                            <select id="profileGender" class="form-control" name="gender">
                                <?php foreach (['', 'Male', 'Female', 'Other', 'Prefer not to say'] as $genderOption): ?>
                                    <option value="<?= $escape($genderOption) ?>" <?= ($user['gender'] ?? '') === $genderOption ? 'selected' : '' ?>><?= $genderOption === '' ? 'Prefer not to say' : $escape($genderOption) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="profileBirthDate">Date of Birth <span>(optional)</span></label>
                            <input id="profileBirthDate" class="form-control" type="date" name="date_of_birth" max="<?= date('Y-m-d') ?>" value="<?= $escape($user['date_of_birth'] ?? '') ?>">
                        </div>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save Account Details</button>
                </form>
            </div>

            <div class="glass-card customer-profile-card">
                <h2><i class="fa-solid fa-shield-halved"></i> Change Password</h2>
                <form method="POST" class="customer-profile-form-grid">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <input type="hidden" name="action" value="change_password">
                    <div class="form-group customer-profile-full">
                        <label class="form-label" for="currentPassword">Current Password</label>
                        <div class="password-toggle-field">
                            <input id="currentPassword" class="form-control" type="password" name="current_password" autocomplete="current-password" required>
                            <button type="button" class="password-toggle-button" data-password-toggle="currentPassword" aria-label="Show password"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="newPassword">New Password</label>
                        <div class="password-toggle-field">
                            <input id="newPassword" class="form-control" type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required>
                            <button type="button" class="password-toggle-button" data-password-toggle="newPassword" aria-label="Show password"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="confirmNewPassword">Confirm New Password</label>
                        <div class="password-toggle-field">
                            <input id="confirmNewPassword" class="form-control" type="password" name="confirm_password" minlength="8" maxlength="72" autocomplete="new-password" required>
                            <button type="button" class="password-toggle-button" data-password-toggle="confirmNewPassword" aria-label="Show password"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
                        </div>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-key"></i> Change Password</button>
                </form>
            </div>
        </section>
    </div>
</main>
<script defer src="assets/js/password-toggle.js"></script>
<?php include 'includes/footer.php'; ?>
