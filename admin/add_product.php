<?php
require_once __DIR__ . '/../includes/security.php';
enforce_https();
secure_session_start();
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn'] || strcasecmp($_SESSION['role'] ?? '', 'admin') !== 0) {
    header("Location: /auth/login.php");
    exit;
}
enforce_admin_idle_timeout();

// Database connection
require_once __DIR__ . '/../config/db_connect.php';
log_admin_access($conn);
require_once __DIR__ . '/../includes/activity_log.php';
require_once __DIR__ . '/../includes/uploads.php';

// Check if form was submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = $_POST['name'] ?? '';
    $category = $_POST['category'] ?? '';
    $subcategory = $_POST['subcategory'] ?? ''; // Added subcategory
    $price = $_POST['price'] ?? 0;
    $stock = $_POST['stock'] ?? 0;
    $description = $_POST['description'] ?? '';
    $image = '';

    // Handle Image Upload
    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $validation = validate_uploaded_image($_FILES['image']);
        if (!$validation['ok']) {
            echo "Error: " . htmlspecialchars($validation['error']);
            $conn->close();
            exit;
        }

        $targetDir = "uploads/";
        if (!is_dir($targetDir)) mkdir($targetDir);
        $fileName = safe_upload_filename($validation['ext']);
        $targetFilePath = $targetDir . $fileName;

        if (move_uploaded_file($_FILES["image"]["tmp_name"], $targetFilePath)) {
            $image = $fileName;
        }
    }

    // Insert into Database including subcategory
    $stmt = $conn->prepare("INSERT INTO products (name, category, subcategory, price, stock, description, image) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssddss", $name, $category, $subcategory, $price, $stock, $description, $image);

    if ($stmt->execute()) {
        log_activity($conn, 'product_create', (string) $stmt->insert_id, "Created product: $name");
        header("Location: products_admin.php?success=1");
        exit;
    } else {
        echo "Error: " . $conn->error;
    }

    $stmt->close();
}

$conn->close();
?>
