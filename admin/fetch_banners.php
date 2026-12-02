<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
if (!isset($_SESSION['loggedIn']) || $_SESSION['loggedIn'] !== true || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Not logged in']);
    exit;
}
enforce_admin_idle_timeout();

$requirePath = __DIR__ . '/../config/db_connect.php';
if (file_exists($requirePath)) require_once $requirePath; else require_once __DIR__ . '/../customer/config.php';
log_admin_access($conn);
if ($conn->connect_error) {
    die(json_encode(['status'=>'error','message'=>'DB connection failed']));
}

$result = $conn->query("SELECT * FROM banners ORDER BY id DESC");
$banners = [];

while ($row = $result->fetch_assoc()) {
    $banners[] = $row;
}

echo json_encode(['status'=>'success', 'banners'=>$banners]);
$conn->close();
?>
