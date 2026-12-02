<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
header('Content-Type: application/json');

// 1. Basic Security Check
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not authorized']);
    exit;
}
enforce_admin_idle_timeout();

// POST-only: see delete_product.php for why (GET+top-level-navigation still
// carries SameSite=Lax cookies, so a plain link/redirect here would be CSRF-able).
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// 2. Input Validation
if (!isset($_POST['id']) || !is_numeric($_POST['id']) || !isset($_POST['action'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$product_id = (int) $_POST['id'];
$action = strtolower($_POST['action']);
$new_status = ($action === 'deactivate') ? 0 : 1; // 0 for Deactivate, 1 for Activate
$message = ($new_status === 0) ? "deactivated" : "activated";

// 3. Database Connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "store_db";

require_once __DIR__ . '/../config/db_connect.php';
log_admin_access($conn);
require_once __DIR__ . '/../includes/activity_log.php';
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'DB connection failed']);
    exit;
}

// 4. Update the Database using a Prepared Statement
$sql = "UPDATE products SET status = ? WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $new_status, $product_id);

if ($stmt->execute()) {
    log_activity($conn, 'product_status_change', (string) $product_id, "Product $message");
    echo json_encode(['success' => true, 'message' => $message]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update product status']);
}

$stmt->close();
$conn->close();