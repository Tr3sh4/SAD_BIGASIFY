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
if ($conn->connect_error) {
    die("DB Connection failed: " . $conn->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $id = $_POST['id'] ?? 0;
    $name = $_POST['name'] ?? '';
    $category = $_POST['category'] ?? '';
    $subcategory = $_POST['subcategory'] ?? '';
    $price = $_POST['price'] ?? 0;
    $stock = $_POST['stock'] ?? 0;
    $description = $_POST['description'] ?? '';

    // Fetch existing image
    $stmt = $conn->prepare("SELECT image FROM products WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->bind_result($existingImage);
    $stmt->fetch();
    $stmt->close();

    $imageFile = $existingImage;

    // Handle new image upload
    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $validation = validate_uploaded_image($_FILES['image']);
        if (!$validation['ok']) {
            echo "Error updating record: " . htmlspecialchars($validation['error']);
            $conn->close();
            exit;
        }

        $targetDir = "uploads/";
        if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

        $fileName = safe_upload_filename($validation['ext']);
        $targetFilePath = $targetDir . $fileName;

        if (move_uploaded_file($_FILES["image"]["tmp_name"], $targetFilePath)) {
            // Delete old image if exists
            if (!empty($existingImage) && file_exists($targetDir . $existingImage)) {
                @unlink($targetDir . $existingImage);
            }

            // Set new image for database
            $imageFile = $fileName;
        }
    }

    // Update product with new data (including new image if uploaded)
    $stmt = $conn->prepare("UPDATE products SET name=?, category=?, subcategory=?, price=?, stock=?, description=?, image=? WHERE id=?");
    $stmt->bind_param("sssdissi", $name, $category, $subcategory, $price, $stock, $description, $imageFile, $id);

    if ($stmt->execute()) {
        log_activity($conn, 'product_update', (string) $id, "Updated product: $name");
        header("Location: products_admin.php?updated=1");
        exit;
    } else {
        echo "Error updating record: " . $stmt->error;
    }

    $stmt->close();
}

$conn->close();
?>
