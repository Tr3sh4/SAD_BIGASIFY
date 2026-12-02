<?php
/**
 * Records admin/database mutations (product, user, order changes) for later review.
 * Complements login_attempts (see auth_helpers.php), which already tracks login/OTP activity.
 */
function ensure_activity_log_schema(mysqli $conn): void {
    static $ensured = false;
    if ($ensured) return;
    $conn->query("
        CREATE TABLE IF NOT EXISTS activity_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            event_type VARCHAR(50) NOT NULL,
            actor_id INT NULL,
            actor_email VARCHAR(255) NULL,
            target VARCHAR(255) NULL,
            details VARCHAR(500) NULL,
            ip_address VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_event_type (event_type, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $ensured = true;
}

/**
 * Logs one admin/database mutation event. Call this after a write succeeds.
 */
function log_activity(mysqli $conn, string $eventType, ?string $target = null, ?string $details = null): void {
    ensure_activity_log_schema($conn);
    $actorId = isset($_SESSION['userId']) ? (int) $_SESSION['userId'] : null;
    $actorEmail = $_SESSION['email'] ?? null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $stmt = $conn->prepare("INSERT INTO activity_log (event_type, actor_id, actor_email, target, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sissss", $eventType, $actorId, $actorEmail, $target, $details, $ip);
    $stmt->execute();
    $stmt->close();
}
