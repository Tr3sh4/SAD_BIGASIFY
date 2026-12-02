<?php
/**
 * Receives Content-Security-Policy violation reports from browsers (see the
 * Content-Security-Policy-Report-Only header set in .htaccess) and logs them
 * to activity_log, visible in the admin Security Log. No auth/CSRF — this is
 * called by the browser itself, not a logged-in user action.
 */
require_once __DIR__ . '/includes/activity_log.php';
require_once __DIR__ . '/config/db_connect.php';

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
$report = $data['csp-report'] ?? (is_array($data) ? $data : []);

$violated = is_string($report['violated-directive'] ?? null)
    ? $report['violated-directive']
    : (is_string($report['effective-directive'] ?? null) ? $report['effective-directive'] : 'unknown-directive');
$blocked = is_string($report['blocked-uri'] ?? null) ? $report['blocked-uri'] : 'unknown';
$docUri  = is_string($report['document-uri'] ?? null) ? $report['document-uri'] : '';

try {
    log_activity($conn, 'csp_violation', mb_substr($violated, 0, 255), mb_substr("blocked: $blocked on $docUri", 0, 500));
} catch (\Throwable $e) {
    // ignore — logging must never break the response
}
$conn->close();

http_response_code(204);
