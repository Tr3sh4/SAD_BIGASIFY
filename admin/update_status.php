<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not authorized']);
    exit;
}
enforce_admin_idle_timeout();
$requirePath = __DIR__ . '/../config/db_connect.php';
if (file_exists($requirePath)) require_once $requirePath; else require_once __DIR__ . '/../customer/config.php';
log_admin_access($conn);
require_once __DIR__ . '/../includes/activity_log.php';
if($conn->connect_error) die("Connection failed: ".$conn->connect_error);

if(isset($_GET['id'])){
    $id = intval($_GET['id']);
    // Get current status
    $stmt = $conn->prepare("SELECT status FROM users WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    if($res->num_rows > 0){
        $row = $res->fetch_assoc();
        $newStatus = $row['status'] === 'Active' ? 'Suspended' : 'Active';
        // Update status
        $updStmt = $conn->prepare("UPDATE users SET status=? WHERE id=?");
        $updStmt->bind_param("si", $newStatus, $id);
        $update = $updStmt->execute();
        $updStmt->close();
        if($update){
            log_activity($conn, 'user_status_change', (string) $id, "Status changed to $newStatus");
            echo json_encode(['success'=>true,'status'=>$newStatus]);
        } else {
            echo json_encode(['success'=>false]);
        }
    } else echo json_encode(['success'=>false]);
}
$conn->close();
?>
