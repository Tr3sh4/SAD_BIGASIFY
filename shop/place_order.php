<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../config/paypal.php';
require_once __DIR__ . '/../includes/activity_log.php';
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);


$userId = $_SESSION['userId'] ?? 0;
$data   = json_decode(file_get_contents("php://input"), true);

if (!$data || !$userId) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid data or not logged in"]);
    exit;
}

// ── Extract fields ──────────────────────────────────────────────────────────
$orderCode = $data['order_id'];
$name      = $data['name'];
$phone     = $data['phone'];
$email     = $data['email'];
$city      = $data['city'];
$address   = $data['address'];
$payment   = strtolower($data['payment']);

// ── Delivery mode ───────────────────────────────────────────────────────────
$allowedDeliveryModes = ['pickup', 'store_delivery', 'third_party_courier', 'freight'];
$deliveryMode = $data['delivery_mode'] ?? 'store_delivery';
if (!in_array($deliveryMode, $allowedDeliveryModes)) {
    $deliveryMode = 'store_delivery';
}

// ── Payment mode label ──────────────────────────────────────────────────────
// For pickup, customer pays in-store — not "Cash on Delivery"
$paymentMode = match(true) {
    $payment === 'paypal'              => 'PayPal',
    $deliveryMode === 'pickup'         => 'Pay at Store',
    $payment === 'cod'                 => 'Cash on Delivery',
    default                            => ucfirst($payment)
};

$paymentRef = ($payment === 'paypal' && !empty($data['payment_reference'])) ? $data['payment_reference'] : null;
$items      = $data['items'] ?? [];

// ── Validate items ──────────────────────────────────────────────────────────
if (empty($items)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "No items in order"]);
    exit;
}

// ── Look up real prices server-side ─────────────────────────────────────────
// Never trust $item['price'] from the client — without this, a tampered
// checkout request could set any price it likes (even one a real, completed
// PayPal payment is then verified against below), buying products for far
// below their actual cost.
$productIds = array_values(array_unique(array_filter(
    array_map(fn($item) => (int) ($item['product_id'] ?? 0), $items),
    fn($id) => $id > 0
)));

$realPrices = [];
if (!empty($productIds)) {
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $priceStmt = $conn->prepare("SELECT id, price FROM products WHERE id IN ($placeholders) AND status = 1");
    $priceStmt->bind_param(str_repeat('i', count($productIds)), ...$productIds);
    $priceStmt->execute();
    $priceResult = $priceStmt->get_result();
    while ($row = $priceResult->fetch_assoc()) {
        $realPrices[(int) $row['id']] = (float) $row['price'];
    }
    $priceStmt->close();
}

$trustedItems = [];
foreach ($items as $item) {
    $pid = (int) ($item['product_id'] ?? 0);
    $qty = (int) ($item['quantity'] ?? 0);
    if ($qty < 1 || !isset($realPrices[$pid])) {
        continue; // unknown/inactive product or bad quantity — drop it rather than trust the client
    }
    $trustedItems[] = ['product_id' => $pid, 'quantity' => $qty, 'price' => $realPrices[$pid]];
}

if (empty($trustedItems)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "No valid items in order"]);
    exit;
}

// ── Validate delivery fee matches delivery mode ─────────────────────────────
$expectedFees = [
    'pickup'               => 0,
    'store_delivery'       => 50,
    'third_party_courier'  => 80,
    'freight'              => 150,
];
// Use server-side fee as the source of truth (prevents client tampering)
$trustedShipping = $expectedFees[$deliveryMode] ?? 50;
$trustedSubtotal = 0;
foreach ($trustedItems as $item) {
    $trustedSubtotal += $item['price'] * $item['quantity'];
}
$trustedTotal = $trustedSubtotal + $trustedShipping;

// ── Verify PayPal payments directly with PayPal before trusting them ───────
// Without this, anyone could submit a made-up payment_reference and get a
// "paid" order for free — the reference must correspond to a real, completed
// PayPal order whose amount matches what this order actually costs.
if ($payment === 'paypal') {
    if (!$paymentRef || !paypal_verify_order($paymentRef, $trustedTotal)) {
        http_response_code(402);
        echo json_encode(["success" => false, "message" => "Payment could not be verified. Please try again or choose a different payment method."]);
        exit;
    }
}

// ── Default order status ────────────────────────────────────────────────────
$status = 'Pending';

// ── Save order ──────────────────────────────────────────────────────────────
$stmt = $conn->prepare("
    INSERT INTO orders
        (user_id, order_code, full_name, phone, email, city, address,
         payment_mode, payment_reference, subtotal, shipping_fee, total, status, delivery_mode)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
");
$stmt->bind_param(
    "issssssssdddss",
    $userId, $orderCode, $name, $phone, $email, $city, $address,
    $paymentMode, $paymentRef,
    $trustedSubtotal, $trustedShipping, $trustedTotal,
    $status, $deliveryMode
);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to save order: " . $stmt->error]);
    $stmt->close();
    $conn->close();
    exit;
}

$orderId = $stmt->insert_id;
$stmt->close();

// ── Save each ordered item ──────────────────────────────────────────────────
$itemStmt = $conn->prepare("
    INSERT INTO order_items (order_id, product_id, quantity, price, subtotal)
    VALUES (?,?,?,?,?)
");

foreach ($trustedItems as $item) {
    $pid = $item['product_id'];
    $qty = $item['quantity'];
    $prc = $item['price'];
    $sub = $prc * $qty;
    $itemStmt->bind_param("iiidd", $orderId, $pid, $qty, $prc, $sub);
    if (!$itemStmt->execute()) {
        error_log("order_items insert failed for product $pid: " . $itemStmt->error);
    }
}
$itemStmt->close();

// ── Clear selected cart items ───────────────────────────────────────────────
$clearCart = $conn->prepare("DELETE FROM carts WHERE user_id = ? AND selected = 1");
$clearCart->bind_param("i", $userId);
$clearCart->execute();
$clearCart->close();

log_activity($conn, 'order_placed', (string) $orderId, sprintf(
    'Order %s — %d item(s), %s, total ₱%s',
    $orderCode, count($trustedItems), $paymentMode, number_format($trustedTotal, 2)
));

// ── Response ────────────────────────────────────────────────────────────────
echo json_encode([
    "success"           => true,
    "message"           => "Order placed successfully!",
    "order_id"          => $orderId,
    "order_code"        => $orderCode,
    "status"            => $status,
    "payment_reference" => $paymentRef,
    "payment_mode"      => $paymentMode,
    "delivery_mode"     => $deliveryMode,
    "subtotal"          => $trustedSubtotal,
    "shipping"          => $trustedShipping,
    "total"             => $trustedTotal,
]);

$conn->close();
?>