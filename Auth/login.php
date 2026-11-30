<?php
session_start();
header("Content-Type: application/json");
require __DIR__ . "/../config/db.php";

// Where each role goes after login (relative to the sign in page)
$dashboards = [
    "admin"  => "../admin/dashboard.php",
    "staff"  => "../staff/dashboard.php",
    "client" => "../client/dashboard.php",
];

function fail($message, $field = null) {
    echo json_encode(["ok" => false, "field" => $field, "message" => $message]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    fail("Invalid request.");
}

// 1. Get the form values
$email    = trim($_POST["email"] ?? "");
$password = $_POST["password"] ?? "";

if ($email === "")    fail("Please enter your email address.", "email");
if ($password === "") fail("Please enter your password.", "password");

// 2. Find the user by email
$stmt = $pdo->prepare(
    "SELECT user_id, role, first_name, last_name, password_hash, status
     FROM users WHERE email = ?"
);
$stmt->execute([$email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// 3. Check the password (same message for wrong email or wrong password)
if (!$user || !password_verify($password, $user["password_hash"])) {
    fail("Incorrect email or password.");
}

// 4. Block inactive accounts
if ($user["status"] !== "active") {
    fail("Your account is inactive. Please contact the admin.");
}

// 5. Log the user in
session_regenerate_id(true);
$_SESSION["user_id"]    = $user["user_id"];
$_SESSION["role"]       = $user["role"];
$_SESSION["first_name"] = $user["first_name"];
$_SESSION["last_name"]  = $user["last_name"];

// 6. Tell the page where to go, based on the role
echo json_encode([
    "ok"       => true,
    "redirect" => $dashboards[$user["role"]] ?? "client/dashboard.php",
]);
