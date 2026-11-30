<?php
// Shared profile logic for admin/profile.php, staff/profile.php and client/profile.php.
// It needs $pdo (config/db.php) and the session (auth/guard.php).
// A person can only ever read and change THEIR OWN row in the users table.

if (empty($_SESSION["csrf"])) $_SESSION["csrf"] = bin2hex(random_bytes(16));
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function flash($type, $text) { $_SESSION["flash"] = [$type, $text]; header("Location: profile.php"); exit; }
$me = (int)$_SESSION["user_id"];

// ================= ACTIONS =================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) flash("err", "Invalid request. Please try again.");
    $action = $_POST["action"] ?? "";

    // ---------- save personal information ----------
    if ($action === "profile") {
        $first   = trim($_POST["first_name"] ?? "");
        $last    = trim($_POST["last_name"] ?? "");
        $phone   = trim($_POST["phone"] ?? "");
        $address = trim($_POST["address"] ?? "");

        if ($first === "" || $last === "")                       flash("err", "Please enter your first and last name.");
        if (mb_strlen($first) > 60 || mb_strlen($last) > 60)     flash("err", "Names can be at most 60 characters.");
        if (!preg_match('/^[0-9+\-() ]{0,20}$/', $phone))        flash("err", "Phone can only have numbers, spaces, + - ( ) and be at most 20 characters.");
        if (mb_strlen($address) > 255)                           flash("err", "Address can be at most 255 characters.");

        // blank phone / address are saved as NULL
        $pdo->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ?, address = ? WHERE user_id = ?")
            ->execute([$first, $last, $phone !== "" ? $phone : null, $address !== "" ? $address : null, $me]);

        $_SESSION["first_name"] = $first;      // so the sidebar shows the new name straight away
        $_SESSION["last_name"]  = $last;
        flash("ok", "Profile updated.");
    }

    // ---------- change password ----------
    if ($action === "password") {
        $current = $_POST["current"] ?? "";
        $new     = $_POST["new"] ?? "";
        $confirm = $_POST["confirm"] ?? "";

        $s = $pdo->prepare("SELECT password_hash FROM users WHERE user_id = ?");
        $s->execute([$me]);
        $hash = $s->fetchColumn();

        if ($hash === false || !password_verify($current, $hash)) flash("err", "Your current password is not correct.");
        if (strlen($new) < 8)                                    flash("err", "The new password must be at least 8 characters.");
        if ($new !== $confirm)                                   flash("err", "The new passwords do not match.");
        if (password_verify($new, $hash))                        flash("err", "The new password must be different from the current one.");

        $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?")
            ->execute([password_hash($new, PASSWORD_DEFAULT), $me]);
        session_regenerate_id(true);
        flash("ok", "Password changed.");
    }
}

// ================= DATA FOR THE PAGE =================
$s = $pdo->prepare("SELECT first_name, last_name, email, phone, address, role, status, created_at FROM users WHERE user_id = ?");
$s->execute([$me]);
$u = $s->fetch(PDO::FETCH_ASSOC);
if (!$u) { header("Location: ../auth/logout.php"); exit; }   // the account no longer exists

$flash = $_SESSION["flash"] ?? null;
unset($_SESSION["flash"]);
