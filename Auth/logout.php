<?php
session_start();

// 1. Empty the session data
$_SESSION = [];

// 2. Delete the session cookie in the browser
if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), "", time() - 3600, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
}

// 3. Destroy the session on the server
session_destroy();

// Don't let the browser keep this response either
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

header("Location: /abn88/auth/loginpage.html");   // change abn88 to your folder name
exit;