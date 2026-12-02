<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn']) {
    echo json_encode(['success' => false, 'message' => 'User not authenticated.']);
    exit;
}

// Get data from the POST request
$orderCode = $_POST['orderId'] ?? null;
$reason    = $_POST['reason'] ?? 'No reason provided by user.'; // <-- NEW: Capture the reason
$userId = $_SESSION['userId'] ?? null;

if (!$orderCode || !$userId) {
    echo json_encode(['success' => false, 'message' => 'Missing order ID or user ID.']);
    exit;
}

// Database connection
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/returns_helpers.php';
require_once __DIR__ . '/../includes/activity_log.php';
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit;
}

ensure_returns_schema($conn);

// 0. Verify this order actually belongs to the requesting user — without this,
// any logged-in customer could file a return request against someone else's order.
$ownerStmt = $conn->prepare("SELECT id FROM orders WHERE order_code = ? AND user_id = ?");
$ownerStmt->bind_param("si", $orderCode, $userId);
$ownerStmt->execute();
$ownerStmt->store_result();
$isOwner = $ownerStmt->num_rows > 0;
$ownerStmt->close();

if (!$isOwner) {
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Order not found or does not belong to you.']);
    exit;
}

// 1. Check if a request already exists for this order
$checkStmt = $conn->prepare("SELECT id FROM return_requests WHERE order_id = ?");
$checkStmt->bind_param("s", $orderCode);
$checkStmt->execute();
$checkResult = $checkStmt->get_result();

if ($checkResult->num_rows > 0) {
    $checkStmt->close();
    $conn->close();
    echo json_encode([
        'success' => false, 
        'message' => 'A return/refund request already exists for this order.'
    ]);
    exit;
}
$checkStmt->close();

// 2. Insert the new return request (UPDATED to include reason)
$stmt = $conn->prepare("INSERT INTO return_requests (order_id, user_id, reason, status) VALUES (?, ?, ?, 'Requested')");
// Bind s (string), i (integer), s (string)
$stmt->bind_param("sis", $orderCode, $userId, $reason); 

if ($stmt->execute()) {
    $timestamp = date('Y-m-d H:i:s');
    log_activity($conn, 'return_request', $orderCode, mb_substr($reason, 0, 200));
    echo json_encode([
        'success' => true,
        'message' => 'Return/Refund request submitted successfully. Reason logged: ' . htmlspecialchars(substr($reason, 0, 50)) . '...',
        'returnRequest' => [
            'order_id' => $orderCode,
            'status' => 'Requested',
            'reason' => $reason,
            'request_date' => $timestamp,
            'response_date' => null,
            'updated_at' => $timestamp
        ]
    ]);
} else {
    error_log('handle_return_request.php DB error: ' . $stmt->error);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to submit request. Please try again.'
    ]);
}

$stmt->close();
$conn->close();
?>