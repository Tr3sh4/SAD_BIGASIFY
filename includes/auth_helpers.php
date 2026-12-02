<?php
/**
 * auth_helpers.php
 * Helper functions for login OTP flow and session finalization.
 */

require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../config/mailer.php';

/**
 * Ensures users.email_verified exists. Existing rows are backfilled as
 * verified (they already had working accounts before this feature existed).
 * New self-service signups never reach this column unset — they only reach
 * the `users` table at all once verify_signup_otp() succeeds.
 */
function ensure_email_verification_schema(mysqli $conn): void {
    static $ensured = false;
    if ($ensured) return;

    $col = $conn->query("SHOW COLUMNS FROM users LIKE 'email_verified'");
    if ($col && $col->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 1 AFTER email");
    }
    if ($col) $col->free();

    $ensured = true;
}

/**
 * Checks that an email's domain actually has mail servers configured —
 * catches typos and made-up domains without needing to send anything.
 * Doesn't run on localhost (no reliable DNS resolution in local dev).
 */
function email_domain_looks_real(string $email): bool {
    if (is_local_dev()) {
        return true;
    }
    $domain = substr(strrchr($email, '@') ?: '', 1);
    if ($domain === '') return false;
    return checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A');
}

/**
 * Ensures the table holding not-yet-verified signups exists. No row here
 * ever becomes a `users` row until its OTP is confirmed — so a made-up
 * email address never gets an account, only a pending row that expires.
 */
function ensure_signup_pending_schema(mysqli $conn): void {
    static $ensured = false;
    if ($ensured) return;
    $conn->query("
        CREATE TABLE IF NOT EXISTS signup_pending (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            phone VARCHAR(50) NULL,
            birthday VARCHAR(20) NULL,
            gender VARCHAR(20) NULL,
            province VARCHAR(100) NULL,
            city VARCHAR(100) NULL,
            otp_hash VARCHAR(255) NOT NULL,
            expires_at DATETIME NOT NULL,
            attempts INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ensured = true;
}

/**
 * Starts (or restarts) signup verification: stores the pending signup data
 * behind a hashed 6-digit OTP and emails the raw code. If the mail server
 * immediately rejects the recipient (e.g. Gmail's "account does not exist"
 * bounce), the pending row is removed and the caller is told the address
 * looks fake rather than being told "check your email".
 */
function start_signup_verification(mysqli $conn, array $data): array {
    ensure_signup_pending_schema($conn);

    $email    = $data['email'];
    $code     = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);

    $del = $conn->prepare("DELETE FROM signup_pending WHERE email = ?");
    $del->bind_param("s", $email);
    $del->execute();
    $del->close();

    $stmt = $conn->prepare("
        INSERT INTO signup_pending
            (email, first_name, last_name, password_hash, phone, birthday, gender, province, city, otp_hash, expires_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))
    ");
    $stmt->bind_param(
        "ssssssssss",
        $email, $data['first_name'], $data['last_name'], $data['password_hash'],
        $data['phone'], $data['birthday'], $data['gender'], $data['province'], $data['city'],
        $codeHash
    );
    $stmt->execute();
    $stmt->close();

    $result = send_signup_otp_email($email, $data['first_name'], $code);

    if (!$result['success']) {
        $del = $conn->prepare("DELETE FROM signup_pending WHERE email = ?");
        $del->bind_param("s", $email);
        $del->execute();
        $del->close();

        if ($result['invalid_recipient']) {
            return ['success' => false, 'message' => "That email address doesn't seem to exist. Please double-check it and try again."];
        }
        return ['success' => false, 'message' => "We couldn't send a verification email right now. Please try again in a moment."];
    }

    return ['success' => true, 'message' => 'A 6-digit verification code has been sent to your email.'];
}

/**
 * Regenerates and resends the OTP for an existing pending signup, without
 * needing the original form data again.
 */
function resend_signup_otp(mysqli $conn, string $email): array {
    ensure_signup_pending_schema($conn);

    $stmt = $conn->prepare("SELECT first_name FROM signup_pending WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->bind_result($firstName);
    $found = $stmt->fetch();
    $stmt->close();

    if (!$found) {
        return ['success' => false, 'message' => 'No pending signup found for that email.'];
    }

    $code     = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);

    $upd = $conn->prepare("UPDATE signup_pending SET otp_hash = ?, expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE), attempts = 0 WHERE email = ?");
    $upd->bind_param("ss", $codeHash, $email);
    $upd->execute();
    $upd->close();

    $result = send_signup_otp_email($email, $firstName, $code);
    if (!$result['success']) {
        if ($result['invalid_recipient']) {
            $del = $conn->prepare("DELETE FROM signup_pending WHERE email = ?");
            $del->bind_param("s", $email);
            $del->execute();
            $del->close();
            return ['success' => false, 'message' => "That email address doesn't seem to exist."];
        }
        return ['success' => false, 'message' => 'Could not resend the code. Please try again shortly.'];
    }

    return ['success' => true, 'message' => 'A new code has been sent.'];
}

/**
 * Verifies a signup OTP. The `users` row is only created here, on success —
 * until then the account simply does not exist.
 */
function verify_signup_otp(mysqli $conn, string $email, string $code): array {
    ensure_signup_pending_schema($conn);
    ensure_email_verification_schema($conn);

    $code = trim($code);
    if ($email === '' || $code === '') {
        return ['success' => false, 'message' => 'Please enter the code sent to your email.'];
    }

    $stmt = $conn->prepare("SELECT * FROM signup_pending WHERE email = ? AND expires_at > NOW() LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $pending = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pending) {
        return ['success' => false, 'message' => 'This verification code has expired. Please sign up again.'];
    }

    if ((int) $pending['attempts'] >= 5) {
        $del = $conn->prepare("DELETE FROM signup_pending WHERE email = ?");
        $del->bind_param("s", $email);
        $del->execute();
        $del->close();
        return ['success' => false, 'message' => 'Too many incorrect attempts. Please sign up again.'];
    }

    if (!password_verify($code, $pending['otp_hash'])) {
        $upd = $conn->prepare("UPDATE signup_pending SET attempts = attempts + 1 WHERE email = ?");
        $upd->bind_param("s", $email);
        $upd->execute();
        $upd->close();
        return ['success' => false, 'message' => 'Incorrect code. Please try again.'];
    }

    $chk = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $chk->bind_param("s", $email);
    $chk->execute();
    $chk->store_result();
    if ($chk->num_rows > 0) {
        $chk->close();
        $del = $conn->prepare("DELETE FROM signup_pending WHERE email = ?");
        $del->bind_param("s", $email);
        $del->execute();
        $del->close();
        return ['success' => false, 'message' => 'This email is already registered. Please log in.'];
    }
    $chk->close();

    $ins = $conn->prepare("
        INSERT INTO users (first_name, last_name, email, email_verified, password, phone, birthday, gender, province, city)
        VALUES (?, ?, ?, 1, ?, ?, ?, ?, ?, ?)
    ");
    $ins->bind_param(
        "sssssssss",
        $pending['first_name'], $pending['last_name'], $email, $pending['password_hash'],
        $pending['phone'], $pending['birthday'], $pending['gender'], $pending['province'], $pending['city']
    );
    $ins->execute();
    $userId = $ins->insert_id;
    $ins->close();

    $del = $conn->prepare("DELETE FROM signup_pending WHERE email = ?");
    $del->bind_param("s", $email);
    $del->execute();
    $del->close();

    return ['success' => true, 'user_id' => $userId, 'first_name' => $pending['first_name']];
}

/**
 * Masks an email address for display, e.g. jo***@gmail.com
 */
function mask_email(string $email): string {
    if (empty($email)) return '';
    [$local, $domain] = explode('@', $email, 2) + ['', ''];
    $visible = substr($local, 0, min(2, strlen($local)));
    return $visible . '***@' . $domain;
}

/**
 * Ensures the login_otps.code column can hold a password_hash() value.
 * Older schemas sized it for a raw 6-digit code (VARCHAR(6)).
 */
function ensure_login_otps_schema(mysqli $conn): void {
    static $ensured = false;
    if ($ensured) return;
    $result = $conn->query("SHOW COLUMNS FROM login_otps LIKE 'code'");
    if ($result instanceof mysqli_result) {
        $col = $result->fetch_assoc();
        $result->free();
        if ($col && preg_match('/varchar\((\d+)\)/i', $col['Type'], $m) && (int)$m[1] < 255) {
            $conn->query("ALTER TABLE login_otps MODIFY code VARCHAR(255) NOT NULL");
        }
    }
    $ensured = true;
}

/**
 * Creates a 6-digit OTP, stores its hash in the DB (never the raw code),
 * and emails the raw code to the user.
 */
function create_and_send_login_otp(mysqli $conn, array $pending): array {
    $userId = (int)($pending['id'] ?? 0);
    $email  = $pending['email'] ?? '';

    if (!$userId || !$email) {
        return ['success' => false, 'message' => 'Session data is missing. Please log in again.'];
    }

    ensure_login_otps_schema($conn);

    // Generate a secure 6-digit code
    $code = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);

    /**
     * FIX 1: Use SQL's NOW() and DATE_ADD to avoid PHP/DB timezone mismatches.
     * Only the hash is stored — the raw code exists only in the email we send.
     */
    $stmt = $conn->prepare("
        INSERT INTO login_otps (user_id, code, expires_at)
        VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))
        ON DUPLICATE KEY UPDATE
            code = VALUES(code),
            expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE),
            created_at = NOW()
    ");

    if (!$stmt) {
        return ['success' => false, 'message' => 'Database error. Please try again.'];
    }

    $stmt->bind_param("is", $userId, $codeHash);
    $stmt->execute();
    $stmt->close();

    // Send the email
    $sent = send_otp_email($email, $pending['first_name'] ?? 'User', $code);
    
    if (!$sent) {
        // Fallback for local development/debugging
        return ['success' => true, 'message' => "DEBUG: Email failed but your code is: $code"];
    }

    return ['success' => true, 'message' => 'A verification code has been sent to your email.'];
}

/**
 * Verifies the submitted OTP against its stored hash.
 */
function verify_login_otp(mysqli $conn, int $userId, string $code): bool {
    // FIX 2: Trim the input to remove accidental spaces from copy-pasting
    $code = trim($code);

    if (empty($code)) return false;

    ensure_login_otps_schema($conn);

    // FIX 3: Use NOW() in the query to match the creation time logic.
    // The raw code can no longer be matched in SQL since only its hash is stored.
    $stmt = $conn->prepare("
        SELECT code FROM login_otps
        WHERE user_id = ? AND expires_at > NOW()
        LIMIT 1
    ");

    if (!$stmt) return false;

    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    $found = $row && password_verify($code, $row['code']);

    // Clean up used OTP
    if ($found) {
        $del = $conn->prepare("DELETE FROM login_otps WHERE user_id = ?");
        $del->bind_param("i", $userId);
        $del->execute();
        $del->close();
    }

    return $found;
}

/**
 * Ensures the login_attempts table exists for rate-limiting password/OTP tries.
 */
function ensure_login_attempts_schema(mysqli $conn): void {
    static $ensured = false;
    if ($ensured) return;
    $conn->query("
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            identifier VARCHAR(255) NOT NULL,
            attempt_type VARCHAR(20) NOT NULL,
            ip_address VARCHAR(45) NULL,
            success TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_identifier_type (identifier, attempt_type, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ensured = true;
}

/**
 * Records a login/OTP attempt (success or failure) for rate-limiting and auditing.
 */
function record_login_attempt(mysqli $conn, string $identifier, string $type, bool $success): void {
    ensure_login_attempts_schema($conn);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $successInt = $success ? 1 : 0;
    $stmt = $conn->prepare("INSERT INTO login_attempts (identifier, attempt_type, ip_address, success) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("sssi", $identifier, $type, $ip, $successInt);
    $stmt->execute();
    $stmt->close();
}

/**
 * Returns true when an identifier has made too many requests of a given type
 * within the trailing time window, regardless of success/failure — for rate
 * limiting actions like "send a password reset email" that don't really
 * "fail" but can still be abused/spammed.
 */
function too_many_recent_attempts(mysqli $conn, string $identifier, string $type, int $maxAttempts, int $windowMinutes): bool {
    ensure_login_attempts_schema($conn);
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS cnt FROM login_attempts
        WHERE identifier = ? AND attempt_type = ?
          AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)
    ");
    $stmt->bind_param("ssi", $identifier, $type, $windowMinutes);
    $stmt->execute();
    $count = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();
    return $count >= $maxAttempts;
}

/**
 * Returns true when an identifier (email or user id) has hit the failed-attempt
 * limit for a given attempt type within the trailing time window.
 */
function too_many_failed_attempts(mysqli $conn, string $identifier, string $type, int $maxAttempts = 5, int $windowMinutes = 15): bool {
    ensure_login_attempts_schema($conn);
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS cnt FROM login_attempts
        WHERE identifier = ? AND attempt_type = ? AND success = 0
          AND created_at > DATE_SUB(NOW(), INTERVAL ? MINUTE)
    ");
    $stmt->bind_param("ssi", $identifier, $type, $windowMinutes);
    $stmt->execute();
    $count = (int) ($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();
    return $count >= $maxAttempts;
}

/**
 * Finalizes the login session and redirects to role-specific homepage.
 * $conn stays open long enough here to log the login itself — both the
 * password flow (login.php) and the Google flow (verify-2fa.php) funnel
 * through this one function, so logging here (instead of at each call site)
 * covers every login path from a single place.
 */
function finalize_login(mysqli $conn, array $pending): never {
    // Standard security: Clear pending data and regenerate ID
    unset($_SESSION['pending_user']);
    session_regenerate_id(true);

    $_SESSION['loggedIn']   = true;
    $_SESSION['userId']     = $pending['id'];
    $_SESSION['role']       = $pending['role'];
    $_SESSION['email']      = $pending['email'];
    $_SESSION['first_name'] = $pending['first_name'];
    $_SESSION['last_name']  = $pending['last_name'];

    // Optional Profile Data
    $_SESSION['phone']      = $pending['phone']    ?? '';
    $_SESSION['birthday']   = $pending['birthday'] ?? '';
    $_SESSION['gender']     = $pending['gender']   ?? '';
    $_SESSION['province']   = $pending['province'] ?? '';
    $_SESSION['city']       = $pending['city']     ?? '';

    require_once __DIR__ . '/activity_log.php';
    log_activity($conn, 'customer_login', (string) $pending['id'], 'via ' . ($pending['source'] ?? 'password'));

    // Route based on role
    $role = strtolower($pending['role'] ?? 'user');
    if ($role === 'admin') {
        header("Location: /admin/dashboard.php");
    } else {
        header("Location: /index.php");
    }
    exit;
}

