<?php
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
if (!isset($_SESSION['loggedIn']) || $_SESSION['loggedIn'] !== true || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    http_response_code(401);
    echo json_encode(['status'=>'error','message'=>'Not logged in']);
    exit;
}
enforce_admin_idle_timeout();

$requirePath = __DIR__ . '/../config/db_connect.php';
if (file_exists($requirePath)) require_once $requirePath; else require_once __DIR__ . '/../customer/config.php';
require_once __DIR__ . '/../includes/uploads.php';
log_admin_access($conn);
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>'DB connection failed']);
    exit;
}

// Sanitize and validate inputs
$id = (int)($_POST['id'] ?? 0);
$title = trim($_POST['title'] ?? '');
$url = trim($_POST['url'] ?? '');

if (!$id || $title === '' || $url === '') {
    http_response_code(400);
    echo json_encode(['status'=>'error','message'=>'Missing banner ID, title, or URL.']);
    exit;
}

$image_path = null;

// --- 1. Handle image upload if exists ---
if (!empty($_FILES['bannerImage']['name']) && $_FILES['bannerImage']['error'] === UPLOAD_ERR_OK) {

    $validation = validate_uploaded_image($_FILES['bannerImage']);
    if (!$validation['ok']) {
        http_response_code(400);
        echo json_encode(['status'=>'error','message'=>$validation['error']]);
        exit;
    }

    $uploadDir = 'uploads/banners/';
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0777, true)) {
             http_response_code(500);
             echo json_encode(['status'=>'error','message'=>'Failed to create upload directory. Check file permissions.']);
             exit;
        }
    }

    $fileName = safe_upload_filename($validation['ext']);
    $targetFile = $uploadDir . $fileName;

    if (move_uploaded_file($_FILES['bannerImage']['tmp_name'], $targetFile)) {
        $image_path = $targetFile;

        // Delete the old file
        $old_path_stmt = $conn->prepare("SELECT image_path FROM banners WHERE id = ?");
        $old_path_stmt->bind_param("i", $id);
        $old_path_stmt->execute();
        $result = $old_path_stmt->get_result();
        
        if ($old_banner = $result->fetch_assoc()) {
            if ($old_banner['image_path'] && file_exists($old_banner['image_path'])) {
                if (strpos($old_banner['image_path'], $uploadDir) === 0) { 
                    @unlink($old_banner['image_path']);
                }
            }
        }
        $old_path_stmt->close();

    } else {
        http_response_code(500);
        echo json_encode(['status'=>'error','message'=>'Image upload failed. Check server limits.']);
        exit;
    }
}


// --- 2. Update banner in DB ---
if ($image_path) {
    $stmt = $conn->prepare("UPDATE banners SET title=?, url=?, image_path=? WHERE id=?");
    $stmt->bind_param("sssi", $title, $url, $image_path, $id);
} else {
    $stmt = $conn->prepare("UPDATE banners SET title=?, url=? WHERE id=?");
    $stmt->bind_param("ssi", $title, $url, $id);
}

if ($stmt->execute()) {
    echo json_encode(['status'=>'success', 'image_path'=>$image_path]);
} else {
    http_response_code(500);
    error_log('update_banner.php DB error: ' . $stmt->error);
    echo json_encode(['status'=>'error','message'=>'Database update failed.']);
}

$stmt->close();
$conn->close();
?>