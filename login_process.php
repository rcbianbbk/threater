<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_SESSION['login_csrf'] ?? '';
    $submitted_csrf = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf_token) || strlen($csrf_token) !== 64
        || !is_string($submitted_csrf) || !hash_equals($csrf_token, $submitted_csrf)) {
        theaterRedirect('login.php?error=empty_fields&redirect=' . rawurlencode(theaterSafeLocalRedirect($_POST['redirect'] ?? 'index.php')));
        exit();
    }

    // Read the submitted credentials.
    $identity_input = $_POST['identity'] ?? $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $identity = is_string($identity_input) ? trim($identity_input) : '';
    $password = is_string($password) ? $password : '';
    $redirect = theaterSafeLocalRedirect($_POST['redirect'] ?? 'index.php');

    if ($identity !== '' && $password !== '') {
        $stmt = $conn->prepare("SELECT id, name, password, account_status
            FROM users
            WHERE email = ? OR username = ?
            LIMIT 1");
        $stmt->bind_param("ss", $identity, $identity);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            if (theaterVerifyAndUpgradePassword($conn, 'users', (int)$user['id'], $password, (string)$user['password'])) {
                if (strtolower(trim((string)$user['account_status'])) !== 'active') {
                    theaterRedirect('login.php?error=account_suspended&redirect=' . rawurlencode($redirect));
                    exit();
                }
                // Start the authenticated customer session.
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                if (isset($_POST['remember']) && $_POST['remember'] === '1') {
                    $params = session_get_cookie_params();
                    setcookie(session_name(), session_id(), [
                        'expires' => time() + (30 * 24 * 60 * 60),
                        'path' => $params['path'],
                        'domain' => $params['domain'],
                        'secure' => $params['secure'],
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }
                
                theaterRedirect($redirect);
            } else {
                // Redirect with a generic invalid-password error.
                theaterRedirect('login.php?error=invalid_password&redirect=' . rawurlencode($redirect));
                exit();
            }
        } else {
            // Redirect when no account matches the email.
            theaterRedirect('login.php?error=user_not_found&redirect=' . rawurlencode($redirect));
            exit();
        }
        $stmt->close();
    } else {
        // Require both credentials.
        theaterRedirect('login.php?error=empty_fields&redirect=' . rawurlencode($redirect));
        exit();
    }
} else {
    // Send direct requests to the login page.
    theaterRedirect('login.php');
}
?>