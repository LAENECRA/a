<?php
// Put this at the TOP of every dashboard/portal page:
//   require __DIR__ . "/../auth/guard.php";
//   require_role("admin");            // or "staff" or "client"

session_start();

// Stop the browser from keeping a copy of protected pages.
// (Without this, the Back button can show the page again after logout.)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// ===== CHANGE THIS to match your folder name in htdocs =====
$LOGIN_PAGE = "/abn88/signin.html";

$HOME = [
    "admin"  => "/abn88/admin/dashboard.php",
    "staff"  => "/abn88/staff/dashboard.php",
    "client" => "/abn88/client/dashboard.php",
];

function require_role(...$allowed) {
    global $LOGIN_PAGE, $HOME;

    // Not logged in -> back to the sign in page
    if (empty($_SESSION["user_id"])) {
        header("Location: $LOGIN_PAGE");
        exit;
    }

    // Logged in but wrong portal -> send them to their own dashboard
    if (!in_array($_SESSION["role"], $allowed, true)) {
        $target = $HOME[$_SESSION["role"]] ?? $LOGIN_PAGE;

        // If their own dashboard is THIS page, stop here (prevents a redirect loop)
        if ($target === $_SERVER["PHP_SELF"]) {
            http_response_code(403);
            exit("Access denied: this page's require_role() does not match your role (" . $_SESSION["role"] . ").");
        }

        header("Location: $target");
        exit;
    }
}