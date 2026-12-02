<?php
require_once __DIR__ . '/../config/env.php';

/**
 * True only when APP_ENV=local is explicitly set server-side (in .env).
 * Deliberately NOT based on $_SERVER['HTTP_HOST'] — that header is sent by
 * the client and can be forged. On hosting that doesn't hard-lock Apache to
 * one ServerName, a request with a spoofed "Host: localhost" could otherwise
 * trick the app into skipping HTTPS enforcement / secure cookies in
 * production. APP_ENV comes from the server's own .env file, which a
 * request can't touch.
 */
function is_local_dev(): bool {
    return env('APP_ENV') === 'local';
}

// Hide PHP errors/warnings/stack traces from visitors everywhere except local dev —
// a production stack trace leaks file paths and internals to anyone who triggers an
// error. Errors are still logged server-side either way. Runs once, as soon as this
// file (required by every page) loads.
(function (): void {
    if (is_local_dev()) {
        return;
    }
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL);
})();

/**
 * Forces HTTPS on pages that handle credentials, tokens, or payment data.
 * Skipped in local dev (APP_ENV=local) so XAMPP keeps working over plain HTTP.
 * Call this before any output (right after the opening <?php tag).
 */
function enforce_https(): void {
    if (is_local_dev()) {
        return;
    }
    $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';

    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    if (!$isSecure) {
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'));
        exit;
    }

    // Already on HTTPS — tell browsers to keep it that way for the next year.
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

/**
 * Starts the session with hardened cookie flags:
 *  - httponly: JavaScript can never read the session cookie (blocks XSS-based theft)
 *  - samesite=Lax: cookie isn't sent on cross-site requests (blocks CSRF-style abuse)
 *  - secure: only sent over HTTPS (skipped on localhost, where there is no HTTPS)
 * Use this everywhere instead of calling session_start() directly.
 */
function secure_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;

    $isLocalDev = is_local_dev();

    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isSecure && !$isLocalDev,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Builds an absolute URL to a path on this site, using the actual request's
 * host and scheme. Use this for any link sent outside the page itself (email,
 * SMS) — a hardcoded domain breaks the moment the site moves, and hardcoding
 * http:// would send a security-sensitive token (password reset, etc.) over
 * an unencrypted link.
 */
function site_url(string $path): string {
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $isSecure ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . '/' . ltrim($path, '/');
}

/**
 * True if the caller looks like an API/AJAX/JSON client rather than a browser
 * navigating to a page. Used to decide between a JSON error body and a redirect.
 */
function wants_json_response(): bool {
    return stripos($_SERVER['CONTENT_TYPE'] ?? '', 'json') !== false
        || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'json') !== false
        || !empty($_SERVER['HTTP_X_REQUESTED_WITH']);
}

/**
 * Call immediately after an admin page/endpoint's loggedIn+admin check passes
 * (no database connection needed for this one). An admin session with no
 * activity for $idleMinutes gets force-logged-out, so a browser left open on
 * an admin page can't be walked up to and used later by someone else.
 */
function enforce_admin_idle_timeout(int $idleMinutes = 15): void {
    $now = time();

    if (!empty($_SESSION['admin_last_activity']) && ($now - $_SESSION['admin_last_activity']) > $idleMinutes * 60) {
        session_unset();
        session_destroy();

        if (wants_json_response()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Session expired due to inactivity. Please log in again.']);
        } else {
            header('Location: /auth/login.php?timeout=1');
        }
        exit;
    }

    $_SESSION['admin_last_activity'] = $now;
}

/**
 * Call right after secure_session_start() on any customer-facing storefront
 * page/endpoint. An Admin account has no business shopping as a customer —
 * this keeps the two roles fully separated by bouncing Admins to their own
 * dashboard instead of letting them browse/checkout/manage a "customer" profile.
 */
function block_admin_from_storefront(): void {
    if (strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) return;

    if (wants_json_response()) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Admin accounts cannot use the customer storefront. Please use the admin dashboard.']);
    } else {
        header('Location: /admin/dashboard.php');
    }
    exit;
}

/**
 * Call once $conn is available in an admin page/endpoint, to record the
 * access in activity_log — gives the security log a full trail of what
 * admin pages/endpoints were hit and by whom. Never throws.
 */
function log_admin_access(?mysqli $conn): void {
    if (!$conn) return;
    // Function declarations from a require'd file are registered globally in PHP
    // even when the require happens inside a function body, so this is safe.
    require_once __DIR__ . '/activity_log.php';
    try {
        log_activity($conn, 'admin_page_access', $_SERVER['REQUEST_URI'] ?? null);
    } catch (\Throwable $e) {
        // ignore — logging must never break the page
    }
}

/**
 * True if $value contains a pattern commonly used in XSS payloads (script
 * tags, event-handler attributes, javascript: URIs, etc.). This is a
 * detection signal only — every page already escapes output with
 * htmlspecialchars()/nl2br(), so a match here is safely rendered as inert
 * text either way. It just tells you someone tried.
 */
function looks_like_xss(string $value): bool {
    $patterns = [
        '/<\s*script\b/i',
        '/<\s*iframe\b/i',
        '/<\s*svg\b/i',
        '/<\s*\/?\s*(object|embed|link|meta|base)\b/i',
        '/on[a-z]+\s*=\s*["\']?/i',   // onerror=, onload=, onclick=, ...
        '/javascript\s*:/i',
        '/data\s*:\s*text\/html/i',
        '/document\s*\.\s*(cookie|write|location)/i',
        '/<\s*img[^>]+onerror/i',
    ];
    foreach ($patterns as $p) {
        if (preg_match($p, $value) === 1) return true;
    }
    return false;
}

/**
 * Logs a possible XSS attempt to activity_log (shows up in the admin Security
 * Log page alongside login/OTP and admin activity). Call after
 * looks_like_xss() matches on any free-text field a visitor or customer
 * submits. Never throws — logging must never break the request.
 */
function flag_suspicious_input(?mysqli $conn, string $field, string $value): void {
    if (!$conn) return;
    try {
        require_once __DIR__ . '/activity_log.php';
        log_activity($conn, 'xss_attempt', $field, mb_substr($value, 0, 300));
    } catch (\Throwable $e) {
        // ignore — logging must never break the page
    }
}
