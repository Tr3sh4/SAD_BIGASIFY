<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
session_unset();
session_destroy();
header("Location: /auth/login.php");
exit;
?>
