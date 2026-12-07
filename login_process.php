<?php
require_once __DIR__ . '/includes/session.php';
theaterConfigureSession();
session_start();
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
                    header("Location: login.php?error=account_suspended&redirect=" . rawurlencode($redirect));
                    exit();
                }
                // Start the authenticated customer session.
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                
                header("Location: " . $redirect);
                exit();
            } else {
                // Redirect with a generic invalid-password error.
                header("Location: login.php?error=invalid_password&redirect=" . rawurlencode($redirect));
                exit();
            }
        } else {
            // Redirect when no account matches the email.
            header("Location: login.php?error=user_not_found&redirect=" . rawurlencode($redirect));
            exit();
        }
        $stmt->close();
    } else {
        // Require both credentials.
        header("Location: login.php?error=empty_fields&redirect=" . rawurlencode($redirect));
        exit();
    }
} else {
    // Send direct requests to the login page.
    header("Location: login.php");
    exit();
}
?>