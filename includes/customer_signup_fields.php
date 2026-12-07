<?php
$signupOldValue = function ($key, $default = '') {
    $value = $_POST[$key] ?? $default;
    return htmlspecialchars(is_string($value) ? $value : (string)$default, ENT_QUOTES, 'UTF-8');
};
$signupGender = is_string($_POST['gender'] ?? null) ? $_POST['gender'] : '';
?>
<div class="customer-signup-grid">
    <div class="form-group">
        <label class="form-label" for="signupName">Full Name *</label>
        <input id="signupName" type="text" name="name" class="form-control" maxlength="100" required autocomplete="name" value="<?= $signupOldValue('name') ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="signupUsername">Username *</label>
        <input id="signupUsername" type="text" name="username" class="form-control" minlength="3" maxlength="50" pattern="[A-Za-z0-9._\x2D]+" required autocomplete="username" value="<?= $signupOldValue('username') ?>">
        <small>3–50 letters, numbers, dots, underscores, or hyphens.</small>
    </div>
    <div class="form-group">
        <label class="form-label" for="signupEmail">Email Address *</label>
        <input id="signupEmail" type="email" name="email" class="form-control" maxlength="100" required autocomplete="email" value="<?= $signupOldValue('email') ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="signupPhone">Phone Number *</label>
        <input id="signupPhone" type="tel" name="phone" class="form-control" minlength="7" maxlength="20" pattern="\+?[0-9][0-9\s\(\).\x2D]{5,19}" required autocomplete="tel" value="<?= $signupOldValue('phone') ?>" placeholder="+977 98XXXXXXXX">
    </div>
    <div class="form-group customer-signup-full">
        <label class="form-label" for="signupAddress">Full Address *</label>
        <input id="signupAddress" type="text" name="full_address" class="form-control" maxlength="255" required autocomplete="street-address" value="<?= $signupOldValue('full_address') ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="signupMunicipality">City / Municipality *</label>
        <input id="signupMunicipality" type="text" name="municipality" class="form-control" maxlength="120" required autocomplete="address-level2" value="<?= $signupOldValue('municipality') ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="signupDistrict">District *</label>
        <input id="signupDistrict" type="text" name="district" class="form-control" maxlength="120" required value="<?= $signupOldValue('district') ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="signupProvince">Province *</label>
        <input id="signupProvince" type="text" name="province" class="form-control" maxlength="120" required autocomplete="address-level1" value="<?= $signupOldValue('province') ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="signupCountry">Country *</label>
        <input id="signupCountry" type="text" name="country" class="form-control" maxlength="100" required autocomplete="country-name" value="<?= $signupOldValue('country', 'Nepal') ?>">
    </div>
    <div class="form-group">
        <label class="form-label" for="signupGender">Gender <span>(optional)</span></label>
        <select id="signupGender" name="gender" class="form-control">
            <option value="">Prefer not to say</option>
            <?php foreach (['Male', 'Female', 'Other', 'Prefer not to say'] as $genderOption): ?>
                <option value="<?= htmlspecialchars($genderOption, ENT_QUOTES, 'UTF-8') ?>" <?= $signupGender === $genderOption ? 'selected' : '' ?>><?= htmlspecialchars($genderOption, ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label" for="signupBirthDate">Date of Birth <span>(optional)</span></label>
        <input id="signupBirthDate" type="date" name="date_of_birth" class="form-control" max="<?= date('Y-m-d') ?>" value="<?= $signupOldValue('date_of_birth') ?>">
    </div>
    <div class="form-group customer-signup-full">
        <label class="form-label" for="signupProfilePicture">Profile Picture <span>(optional, JPG/PNG/WEBP, max 5 MB)</span></label>
        <input id="signupProfilePicture" type="file" name="profile_pic" class="form-control" accept="image/jpeg,image/png,image/webp">
    </div>
    <div class="form-group">
        <label class="form-label" for="signupPassword">Password *</label>
        <div class="password-toggle-field">
            <input id="signupPassword" type="password" name="password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required>
            <button type="button" class="password-toggle-button" data-password-toggle="signupPassword" aria-label="Show password"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
        </div>
    </div>
    <div class="form-group">
        <label class="form-label" for="signupConfirmPassword">Confirm Password *</label>
        <div class="password-toggle-field">
            <input id="signupConfirmPassword" type="password" name="confirm_password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required>
            <button type="button" class="password-toggle-button" data-password-toggle="signupConfirmPassword" aria-label="Show confirm password"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
        </div>
    </div>
</div>
