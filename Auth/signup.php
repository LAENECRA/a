<?php
header("Content-Type: application/json");
require __DIR__ . "/../config/db.php";

// Send an error back to the page and stop
function fail($message, $field = null) {
    echo json_encode(["ok" => false, "field" => $field, "message" => $message]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    fail("Invalid request.");
}

// 1. Get the form values
$first    = trim($_POST["first_name"] ?? "");
$last     = trim($_POST["last_name"] ?? "");
$email    = trim($_POST["email"] ?? "");
$password = $_POST["password"] ?? "";
$confirm  = $_POST["confirm"] ?? "";

// 2. Check them again on the server (never trust the browser only)
if ($first === "")                              fail("Please enter your first name.", "first_name");
if ($last === "")                               fail("Please enter your last name.", "last_name");
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail("Please enter a valid email address.", "email");
if (strlen($password) < 8)                      fail("Password must be at least 8 characters.", "password");
if ($password !== $confirm)                     fail("Passwords do not match.", "confirm");

// 3. Is the email already registered?
$stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
$stmt->execute([$email]);
if ($stmt->fetch()) {
    fail("This email is already registered.", "email");
}

// 4. Save the new user
//    role is ALWAYS 'client' here, phone and address stay NULL
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare(
        "INSERT INTO users (role, first_name, last_name, email, phone, address, password_hash, status)
         VALUES ('client', ?, ?, ?, NULL, NULL, ?, 'active')"
    );
    $stmt->execute([$first, $last, $email, $hash]);
} catch (PDOException $e) {
    // 23000 = duplicate entry (email unique key)
    if ($e->getCode() == 23000) fail("This email is already registered.", "email");
    fail("Something went wrong. Please try again.");
}

echo json_encode(["ok" => true]);