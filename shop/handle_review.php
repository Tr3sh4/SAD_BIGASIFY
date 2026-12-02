<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();

header('Content-Type: application/json');

/* ── Auth ─────────────────────────────────────────────────────────── */
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn']) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated.']);
    exit;
}

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/auth_helpers.php';

$userId = (int)($_SESSION['userId'] ?? 0);
if (!$userId) {
    echo json_encode(['success' => false, 'message' => 'Invalid session.']);
    exit;
}

if (too_many_recent_attempts($conn, (string) $userId, 'review_submit', 10, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many reviews submitted. Please try again later.']);
    exit;
}
record_login_attempt($conn, (string) $userId, 'review_submit', true);

/* ── Input ────────────────────────────────────────────────────────── */
$input     = json_decode(file_get_contents('php://input'), true);
$orderCode = trim($input['orderCode'] ?? '');   // profile.php path
$itemIndex = (int)($input['itemIndex'] ?? 0);   // profile.php path
$productId = (int)($input['productId'] ?? 0);   // product_detail.php path
$rating    = (int)($input['rating']    ?? 0);
$comment   = trim($input['comment']   ?? '');

/* ── Basic validation ─────────────────────────────────────────────── */
if ($rating < 1 || $rating > 5) {
    echo json_encode(['success' => false, 'message' => 'Rating must be between 1 and 5.']);
    exit;
}
if (mb_strlen($comment) < 5) {
    echo json_encode(['success' => false, 'message' => 'Please share a few words (minimum 5 characters).']);
    exit;
}
if (mb_strlen($comment) > 1000) {
    echo json_encode(['success' => false, 'message' => 'Reviews are limited to 1000 characters.']);
    exit;
}
if (looks_like_xss($comment)) {
    flag_suspicious_input($conn, 'review_comment', $comment);
}

/* ── Resolve productId (profile.php path via orderCode + itemIndex) ─ */
if (!$productId && $orderCode !== '') {

    // Verify order belongs to user (any status — we allow review from profile too)
    $stmt = $conn->prepare("
        SELECT id FROM orders
        WHERE order_code = ? AND user_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("si", $orderCode, $userId);
    $stmt->execute();
    $stmt->bind_result($orderId);
    $found = $stmt->fetch();
    $stmt->close();

    if (!$found || !$orderId) {
        echo json_encode(['success' => false, 'message' => 'Order not found or does not belong to you.']);
        exit;
    }

    // Get product_id at the given index for this order
    $stmt2 = $conn->prepare("
        SELECT product_id FROM order_items
        WHERE order_id = ?
        ORDER BY id ASC
        LIMIT 1 OFFSET ?
    ");
    $stmt2->bind_param("ii", $orderId, $itemIndex);
    $stmt2->execute();
    $stmt2->bind_result($productId);
    $stmt2->fetch();
    $stmt2->close();

    if (!$productId) {
        echo json_encode(['success' => false, 'message' => 'Product not found in that order.']);
        exit;
    }
}

/* ── Final product check ──────────────────────────────────────────── */
if (!$productId) {
    echo json_encode(['success' => false, 'message' => 'No product specified.']);
    exit;
}

// Make sure the product actually exists
$pChk = $conn->prepare("SELECT id FROM products WHERE id = ? LIMIT 1");
$pChk->bind_param("i", $productId);
$pChk->execute();
$pChk->store_result();
if ($pChk->num_rows === 0) {
    $pChk->close();
    echo json_encode(['success' => false, 'message' => 'Product does not exist.']);
    exit;
}
$pChk->close();

/* ── Duplicate check ──────────────────────────────────────────────── */
$dup = $conn->prepare("
    SELECT id FROM product_reviews
    WHERE user_id = ? AND product_id = ?
    LIMIT 1
");
$dup->bind_param("ii", $userId, $productId);
$dup->execute();
$dup->store_result();
if ($dup->num_rows > 0) {
    $dup->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'You have already reviewed this product.']);
    exit;
}
$dup->close();

/* ── Insert review ────────────────────────────────────────────────── */
// Change 'approved' to 'pending' if you want admin moderation before it appears.
$status = 'approved';

$ins = $conn->prepare("
    INSERT INTO product_reviews (product_id, user_id, rating, comment, status, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, NOW(), NOW())
");
$ins->bind_param("iiiss", $productId, $userId, $rating, $comment, $status);

if (!$ins->execute()) {
    $err = $ins->error;
    $ins->close();
    $conn->close();
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $err]);
    exit;
}
$ins->close();

/* ── Build display name + initials for the JS instant inject ─────── */
$first = $_SESSION['first_name'] ?? '';
$last  = $_SESSION['last_name']  ?? '';

if (!$first || !$last) {
    $uStmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE id = ? LIMIT 1");
    $uStmt->bind_param("i", $userId);
    $uStmt->execute();
    $uStmt->bind_result($first, $last);
    $uStmt->fetch();
    $uStmt->close();
}

$conn->close();

$initials    = strtoupper(substr($first ?? '', 0, 1) . substr($last ?? '', 0, 1));
$displayName = trim(($first ?? '') . ' ' . substr($last ?? '', 0, 1) . '.');

echo json_encode([
    'success'      => true,
    'message'      => 'Review submitted! Thank you.',
    'initials'     => $initials    ?: 'US',
    'display_name' => $displayName ?: 'Customer',
]);