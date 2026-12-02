<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not authorized']);
    exit;
}
enforce_admin_idle_timeout();

// POST-only: a plain GET link/redirect here could be triggered by a cross-site
// top-level navigation (SameSite=Lax still allows cookies on those). Requiring
// POST means only same-site fetch()/form submissions can reach this endpoint.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

require_once __DIR__ . '/../config/db_connect.php';
log_admin_access($conn);
require_once __DIR__ . '/../includes/activity_log.php';
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'DB connection failed']);
    exit;
}

$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid product id']);
    exit;
}

$stmt = $conn->prepare("DELETE FROM products WHERE id=?");
$stmt->bind_param("i", $id);
if ($stmt->execute()) {
    log_activity($conn, 'product_delete', (string) $id);
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to delete product']);
}
$stmt->close();
$conn->close();
