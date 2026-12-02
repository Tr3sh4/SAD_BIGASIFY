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
require_once __DIR__ . '/../includes/uploads.php';
log_admin_access($conn);
if ($conn->connect_error) {
    die(json_encode(['status'=>'error','message'=>'DB connection failed']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['bannerTitle'] ?? '';
    $url   = $_POST['bannerTargetUrl'] ?? '';

    if (empty($title) || empty($url) || !isset($_FILES['bannerImage'])) {
        echo json_encode(['status'=>'error','message'=>'All fields are required']);
        exit;
    }

    $validation = validate_uploaded_image($_FILES['bannerImage']);
    if (!$validation['ok']) {
        echo json_encode(['status'=>'error','message'=>$validation['error']]);
        exit;
    }

    // Handle image upload
    $targetDir = "uploads/banners/";
    if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);

    $fileName = safe_upload_filename($validation['ext']);
    $targetFile = $targetDir . $fileName;

    if (move_uploaded_file($_FILES['bannerImage']['tmp_name'], $targetFile)) {
        $stmt = $conn->prepare("INSERT INTO banners (title, url, image_path) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $title, $url, $targetFile);
        if ($stmt->execute()) {
            echo json_encode(['status'=>'success','banner'=>['id'=>$stmt->insert_id,'title'=>$title,'url'=>$url,'image_path'=>$targetFile]]);
        } else {
            echo json_encode(['status'=>'error','message'=>'Failed to save banner in DB']);
        }
        $stmt->close();
    } else {
        echo json_encode(['status'=>'error','message'=>'Failed to upload image']);
    }

    $conn->close();
}
?>
