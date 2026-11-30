<?php
// ===== DATABASE SETTINGS (change these) =====
$DB_HOST = "localhost";
$DB_NAME = "abn88_db";
$DB_USER = "root";     // XAMPP default
$DB_PASS = "";         // XAMPP default is empty

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    header("Content-Type: application/json");
    echo json_encode(["ok" => false, "message" => "Could not connect to the database."]);
    exit;
}
