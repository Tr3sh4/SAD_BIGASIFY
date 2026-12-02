<?php
require_once __DIR__ . '/env.php';

// Credentials come from .env (see config/env.php) — never hardcode them here.
$DB_HOST = env('DB_HOST');
$DB_USER = env('DB_USER');
$DB_PASS = env('DB_PASS');
$DB_NAME = env('DB_NAME');

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>