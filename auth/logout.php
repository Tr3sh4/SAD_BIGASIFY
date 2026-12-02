<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();

// Destroy all session data
session_unset();
session_destroy();

// Redirect to login page
header("Location: /auth/login.php");
exit;
?>
