<?php
require_once __DIR__ . '/../includes/security.php';
secure_session_start();
block_admin_from_storefront();
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['loggedIn']) || !$_SESSION['loggedIn']) {
    echo json_encode(['success' => false, 'message' => 'User not logged in.']);
    exit;
}

// Database connection
require_once __DIR__ . '/../config/db_connect.php';
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit;
}
require_once __DIR__ . '/../includes/activity_log.php';

$userId = $_SESSION['userId']; // Assuming you store userId in session
$action = $_POST['action'] ?? '';

// Helper for success responses
function respond($success, $message, $extra = []) {
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra));
    exit;
}

// 🔹 FETCH ADDRESSES
if ($action === 'fetch') {
    $stmt = $conn->prepare("SELECT id, label, address_line, city, province, is_default, latitude, longitude FROM addresses WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $addresses = $result->fetch_all(MYSQLI_ASSOC);
    echo json_encode($addresses);
    exit;
}

// 🔹 ADD NEW ADDRESS
if ($action === 'add') {
    $label = $_POST['addressName'] ?? '';
    $line = $_POST['addressLine'] ?? '';
    $city = $_POST['addressCity'] ?? '';
    $province = $_POST['addressProvince'] ?? '';
    $latitude = $_POST['addressLatitude'] ?? '';
    $longitude = $_POST['addressLongitude'] ?? '';
    $isDefault = isset($_POST['addressDefault']) ? 1 : 0;

    if ($label === '' || $line === '' || $city === '' || $province === '') {
        respond(false, 'All address fields are required.');
    }
    if (mb_strlen($label) > 100 || mb_strlen($line) > 255 || mb_strlen($city) > 100 || mb_strlen($province) > 100) {
        respond(false, 'One or more fields exceed the maximum allowed length.');
    }
    if ($latitude === '' || $longitude === '') {
        respond(false, 'Please drop a pin on the map to set your location.');
    }
    $latitude = (float)$latitude;
    $longitude = (float)$longitude;
    if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
        respond(false, 'Invalid map location.');
    }
    foreach (['address_label' => $label, 'address_line' => $line, 'address_city' => $city, 'address_province' => $province] as $field => $val) {
        if (looks_like_xss($val)) flag_suspicious_input($conn, $field, $val);
    }

    if ($isDefault) {
        // Unset other default addresses
        $unset = $conn->prepare("UPDATE addresses SET is_default = 0 WHERE user_id = ?");
        $unset->bind_param("i", $userId);
        $unset->execute();
        $unset->close();
    }

    $stmt = $conn->prepare("INSERT INTO addresses (user_id, label, address_line, city, province, is_default, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssidd", $userId, $label, $line, $city, $province, $isDefault, $latitude, $longitude);

    if ($stmt->execute()) {
        log_activity($conn, 'address_add', (string) $conn->insert_id, "Added address: $label, $city");
        respond(true, "✅ Address added successfully!");
    } else {
        respond(false, "Failed to add address.");
    }
}

// 🔹 UPDATE EXISTING ADDRESS
if ($action === 'update') {
    $id = $_POST['addressIdHidden'] ?? '';
    $label = $_POST['addressName'] ?? '';
    $line = $_POST['addressLine'] ?? '';
    $city = $_POST['addressCity'] ?? '';
    $province = $_POST['addressProvince'] ?? '';
    $latitude = $_POST['addressLatitude'] ?? '';
    $longitude = $_POST['addressLongitude'] ?? '';
    $isDefault = isset($_POST['addressDefault']) ? 1 : 0;

    if ($label === '' || $line === '' || $city === '' || $province === '') {
        respond(false, 'All address fields are required.');
    }
    if (mb_strlen($label) > 100 || mb_strlen($line) > 255 || mb_strlen($city) > 100 || mb_strlen($province) > 100) {
        respond(false, 'One or more fields exceed the maximum allowed length.');
    }
    if ($latitude === '' || $longitude === '') {
        respond(false, 'Please drop a pin on the map to set your location.');
    }
    $latitude = (float)$latitude;
    $longitude = (float)$longitude;
    if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
        respond(false, 'Invalid map location.');
    }
    foreach (['address_label' => $label, 'address_line' => $line, 'address_city' => $city, 'address_province' => $province] as $field => $val) {
        if (looks_like_xss($val)) flag_suspicious_input($conn, $field, $val);
    }

    if ($isDefault) {
        $unset = $conn->prepare("UPDATE addresses SET is_default = 0 WHERE user_id = ?");
        $unset->bind_param("i", $userId);
        $unset->execute();
        $unset->close();
    }

    $stmt = $conn->prepare("UPDATE addresses SET label=?, address_line=?, city=?, province=?, is_default=?, latitude=?, longitude=? WHERE id=? AND user_id=?");
    $stmt->bind_param("ssssiddii", $label, $line, $city, $province, $isDefault, $latitude, $longitude, $id, $userId);

    if ($stmt->execute()) {
        log_activity($conn, 'address_update', (string) $id, "Updated address: $label, $city");
        respond(true, "✅ Address updated successfully!");
    } else {
        respond(false, "Failed to update address.");
    }
}

// 🔹 DELETE ADDRESS
if ($action === 'delete') {
    $id = $_POST['id'] ?? '';
    $stmt = $conn->prepare("DELETE FROM addresses WHERE id=? AND user_id=?");
    $stmt->bind_param("ii", $id, $userId);

    if ($stmt->execute()) {
        log_activity($conn, 'address_delete', (string) $id);
        respond(true, "🗑️ Address deleted successfully!");
    } else {
        respond(false, "Failed to delete address.");
    }
}

// 🔹 SET AS DEFAULT
if ($action === 'set_default') {
    $id = $_POST['id'] ?? '';

    // First unset previous default
    $unset = $conn->prepare("UPDATE addresses SET is_default = 0 WHERE user_id = ?");
    $unset->bind_param("i", $userId);
    $unset->execute();
    $unset->close();

    $stmt = $conn->prepare("UPDATE addresses SET is_default = 1 WHERE id=? AND user_id=?");
    $stmt->bind_param("ii", $id, $userId);

    if ($stmt->execute()) {
        respond(true, "🌟 Default address updated!");
    } else {
        respond(false, "Failed to set default address.");
    }
}

$conn->close();
?>
