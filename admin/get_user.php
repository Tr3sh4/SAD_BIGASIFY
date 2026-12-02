<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    http_response_code(403);
    echo json_encode(['error' => 'Not authorized']);
    exit;
}
enforce_admin_idle_timeout();
$requirePath = __DIR__ . '/../config/db_connect.php';
if (file_exists($requirePath)) require_once $requirePath; else require_once __DIR__ . '/../customer/config.php';
log_admin_access($conn);
if($conn->connect_error) die("Connection failed: ".$conn->connect_error);

if(isset($_GET['id'])){
    $id = intval($_GET['id']);
    $stmt = $conn->prepare("SELECT id, first_name, last_name, email, status, created_at FROM users WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    if($res->num_rows > 0){
        $user = $res->fetch_assoc();
        echo json_encode($user);
    } else {
        echo json_encode(['error'=>'User not found']);
    }
}
$conn->close();
?>
