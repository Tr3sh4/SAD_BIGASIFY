<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Admin access required']);
    exit;
}
enforce_admin_idle_timeout();

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/activity_log.php';

$userId = $_SESSION['userId'] ?? 0;
$email  = $_SESSION['email']  ?? '';

$current_password     = $_POST['current_password']     ?? '';
$new_password         = $_POST['new_password']         ?? '';
$confirm_new_password = $_POST['confirm_password']      ?? '';

if (empty($current_password) || empty($new_password) || empty($confirm_new_password)) {
    echo json_encode(['success' => false, 'message' => 'All fields are required.']);
    exit;
}
if ($new_password !== $confirm_new_password) {
    echo json_encode(['success' => false, 'message' => 'New passwords do not match.']);
    exit;
}
if (strlen($new_password) < 8) {
    echo json_encode(['success' => false, 'message' => 'New password must be at least 8 characters long.']);
    exit;
}
if (!preg_match('/[A-Z]/', $new_password) || !preg_match('/[a-z]/', $new_password) || !preg_match('/[0-9]/', $new_password)) {
    echo json_encode(['success' => false, 'message' => 'Password must include uppercase, lowercase, and numbers.']);
    exit;
}

$stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$stmt->bind_result($stored_password);
$stmt->fetch();
$stmt->close();

if (!password_verify($current_password, $stored_password)) {
    echo json_encode(['success' => false, 'message' => 'Current password is incorrect.']);
    exit;
}

$hashed = password_hash($new_password, PASSWORD_DEFAULT);
$stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
$stmt->bind_param("si", $hashed, $userId);

if ($stmt->execute()) {
    log_activity($conn, 'admin_password_change', (string) $userId);
    echo json_encode(['success' => true, 'message' => 'Password updated successfully!']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update password. Please try again.']);
}
$stmt->close();
$conn->close();
