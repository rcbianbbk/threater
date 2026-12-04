<?php
session_start();
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read the submitted credentials.
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!empty($email) && !empty($password)) {
        $stmt = $conn->prepare("SELECT id, name, password, account_status FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result && $result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Support hashed and legacy plain-text passwords.
            if (password_verify($password, $user['password']) || $password === $user['password']) {
                if (strtolower(trim((string)$user['account_status'])) !== 'active') {
                    header("Location: login.php?error=account_suspended");
                    exit();
                }
                // Start the authenticated customer session.
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                
                // Redirect to the storefront after login.
                header("Location: index.php");
                exit();
            } else {
                // Redirect with a generic invalid-password error.
                header("Location: login.php?error=invalid_password");
                exit();
            }
        } else {
            // Redirect when no account matches the email.
            header("Location: login.php?error=user_not_found");
            exit();
        }
        $stmt->close();
    } else {
        // Require both credentials.
        header("Location: login.php?error=empty_fields");
        exit();
    }
} else {
    // Send direct requests to the login page.
    header("Location: login.php");
    exit();
}
?>