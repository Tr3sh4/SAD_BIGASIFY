<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/auth_helpers.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_SESSION['pending_signup_email'] ?? '');

    if ($email !== '' && !too_many_recent_attempts($conn, $email, 'resend_signup_otp', 3, 15)) {
        record_login_attempt($conn, $email, 'resend_signup_otp', true);
        resend_signup_otp($conn, $email);
    }
}

$conn->close();
header('Location: /auth/verify_signup.php?resent=1');
exit;
