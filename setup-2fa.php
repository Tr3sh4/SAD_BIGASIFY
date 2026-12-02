<?php
// Legacy route kept for backwards compatibility. We now use email-based 2FA.
require_once __DIR__ . '/includes/security.php';
secure_session_start();
header('Location: /auth/verify-2fa.php');
exit;

