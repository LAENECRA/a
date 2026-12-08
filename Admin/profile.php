<?php
// My Profile - connected to the abn88_db database (this page connects by itself)
require __DIR__ . "/../auth/guard.php";
require_role("admin");   // use "staff" for the staff portal

date_default_timezone_set("Asia/Manila");

// ----- DATABASE CONNECTION -----
$pdo = new PDO(
    "mysql:host=127.0.0.1;dbname=abn88_db;charset=utf8mb4",
    "root",   // XAMPP default user
    "",       // XAMPP default password (put yours here if you set one)
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]
);

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }

// ----- CSRF token (blocks fake forms from other websites) -----
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(16));
}

// Who is logged in? Take the id from the session; if the login did not store one,
// find the user in the database from the other session details.
$meId = (int)($_SESSION["user_id"] ?? $_SESSION["id"] ?? 0);
if ($meId <= 0) {
    $st = $pdo->prepare(
        "SELECT user_id FROM users
         WHERE status = 'active' AND role IN ('admin','staff')
           AND (username = :u OR email = :e OR (TRIM(first_name) = :f AND TRIM(last_name) = :l))
         ORDER BY role = 'admin' DESC LIMIT 1"
    );
    $st->execute([
        ":u" => (string)($_SESSION["username"] ?? "\0"),
        ":e" => (string)($_SESSION["email"] ?? "\0"),
        ":f" => trim((string)($_SESSION["first_name"] ?? "\0")),
        ":l" => trim((string)($_SESSION["last_name"] ?? "\0")),
    ]);
    $meId = (int)$st->fetchColumn();
    if ($meId > 0) $_SESSION["user_id"] = $meId;
}

// flash message left by the previous request (post -> redirect -> get)
$flash = $_SESSION["flash"] ?? null;
unset($_SESSION["flash"]);

function go_back($type, $msg) {
    $_SESSION["flash"] = [$type, $msg];
    header("Location: " . strtok($_SERVER["REQUEST_URI"], "#"));
    exit;
}

// ----- load the logged-in user's row -----
$st = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
$st->execute([$meId]);
$u = $st->fetch();
if (!$u) {
    http_response_code(403);
    exit("Your account could not be found. Please log in again.");
}

// =====================================================================
//  POST: save the profile  /  change the password
// =====================================================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], (string)($_POST["csrf"] ?? ""))) {
        go_back("err", "Session expired. Please try again.");
    }
    $action = $_POST["action"] ?? "";

    // ---------- SAVE PERSONAL INFORMATION ----------
    if ($action === "profile") {
        $first   = trim($_POST["first_name"] ?? "");
        $last    = trim($_POST["last_name"] ?? "");
        $phone   = trim($_POST["phone"] ?? "");
        $address = trim($_POST["address"] ?? "");

        if ($first === "" || mb_strlen($first) > 50) go_back("err", "Enter your first name (up to 50 characters).");
        if ($last === ""  || mb_strlen($last)  > 50) go_back("err", "Enter your last name (up to 50 characters).");
        if (mb_strlen($phone) > 20)    go_back("err", "Phone number is too long (up to 20 characters).");
        if (mb_strlen($address) > 255) go_back("err", "Address is too long (up to 255 characters).");

        $pdo->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ?, address = ? WHERE user_id = ?")
            ->execute([$first, $last, $phone === "" ? null : $phone, $address === "" ? null : $address, $meId]);

        // keep the name shown in the sidebar up to date
        $_SESSION["first_name"] = $first;
        $_SESSION["last_name"]  = $last;
        go_back("ok", "Your profile was saved.");
    }

    // ---------- CHANGE PASSWORD ----------
    if ($action === "password") {
        $current = (string)($_POST["current"] ?? "");
        $new     = (string)($_POST["new"] ?? "");
        $confirm = (string)($_POST["confirm"] ?? "");

        if (!password_verify($current, $u["password_hash"])) go_back("err", "Your current password is not correct.");
        if (strlen($new) < 8)       go_back("err", "The new password must be at least 8 characters.");
        if ($new !== $confirm)      go_back("err", "The new password and its confirmation do not match.");
        if ($new === $current)      go_back("err", "Choose a password different from the current one.");

        $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?")
            ->execute([password_hash($new, PASSWORD_DEFAULT), $meId]);

        session_regenerate_id(true);   // new session id after a password change
        go_back("ok", "Your password was changed.");
    }

    go_back("err", "Unknown action.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>My Profile</title>
<style>
  /* ===== CHANGE THESE TO RESTYLE THE WHOLE PAGE ===== */
  :root {
    --sidebar-bg: #f6fbfb;   /* left menu */
    --page-bg:    #f9fcfc;
    --card-bg:    #ffffff;
    --accent:     #55bcb8;   /* main accent: buttons, active menu, chart */
    --accent-text:#2f8f8b;   /* darker shade for text on light tint */
    --teal:       #0d9488;
    --green:      #16a34a;
    --purple:     #8b7cf6;
    --amber:      #f5a623;
    --text:       #121a19;
    --muted:      #6e7a79;
    --border:     #e1efee;
    --soft:       #e3f4f3;   /* light tint of the accent */
    --radius:     14px;
    --font:       system-ui, -apple-system, "Segoe UI", sans-serif;
  }

  /* ===== LAYOUT ===== */
  * { box-sizing: border-box; }
  body { margin: 0; display: flex; min-height: 100vh; background: var(--page-bg); color: var(--text); font-family: var(--font); font-size: 13px; }
  .main { flex: 1; min-width: 0; }
  .content { padding: 24px; }

  /* ===== SIDEBAR ===== */
  .sidebar { width: 210px; background: var(--sidebar-bg); border-right: 1px solid var(--border); padding: 14px 12px; flex-shrink: 0; position: sticky; top: 0; height: 100vh; overflow-y: auto; display: flex; flex-direction: column; }
  .brand { display: flex; align-items: center; gap: 10px; font-weight: 700; padding: 0 6px 14px; }
  .brand i { width: 32px; height: 32px; border-radius: 8px; background: var(--accent); display: block; }
  .group { font-size: 10px; letter-spacing: .8px; color: var(--muted); padding: 14px 8px 6px; }
  .sidebar a { display: flex; align-items: center; gap: 10px; padding: 9px 10px; border-radius: 8px; color: var(--text); text-decoration: none; }
  .sidebar a:hover { background: var(--soft); }
  .sidebar a.active { background: var(--soft); color: var(--accent-text); font-weight: 600; }
  .badge { background: var(--soft); color: var(--accent-text); border-radius: 10px; padding: 0 7px; font-size: 11px; }
  .me { margin-top: auto; display: flex; align-items: center; gap: 10px; padding: 14px 6px 0; border-top: 1px solid var(--border); }
  .me small { display: block; color: var(--muted); font-size: 11px; }
  .me a { margin-left: auto; padding: 6px; }

  /* ===== SIDEBAR ICONS ===== */
  .ico { width: 18px; height: 18px; flex-shrink: 0; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
  .sidebar a .ico { color: var(--muted); transition: color .15s, transform .15s; }
  .sidebar a:hover .ico { color: var(--accent-text); transform: scale(1.1); }
  .sidebar a.active { box-shadow: inset 3px 0 0 var(--accent); }
  .sidebar a.active .ico { color: var(--accent-text); }
  .me a:hover { background: #fde8e8; color: #c0392b; }
  .me a:hover .ico { color: #c0392b; transform: none; }

  /* ===== TOP BAR ===== */
  .topbar { height: 56px; background: var(--card-bg); border-bottom: 1px solid var(--border); display: flex; align-items: center; gap: 12px; padding: 0 24px; }
  .topbar input { width: 260px; height: 34px; border: 1px solid var(--border); background: var(--page-bg); border-radius: 8px; padding: 0 12px; font: inherit; }
  .spacer { margin-left: auto; }
  .btn { height: 34px; padding: 0 14px; border: 0; border-radius: 8px; background: var(--accent); color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
  .avatar { width: 32px; height: 32px; border-radius: 50%; background: var(--soft); color: var(--accent-text); display: grid; place-items: center; font-weight: 700; font-size: 11px; flex-shrink: 0; }

  /* ===== CARDS ===== */
  .card { background: var(--card-bg); border: 1px solid var(--border); border-radius: var(--radius); padding: 18px; }
  .card h3 { margin: 0 0 2px; font-size: 14px; }
  .card .sub { color: var(--muted); font-size: 12px; margin: 0 0 14px; }
  h1 { margin: 0 0 4px; font-size: 24px; }
  .welcome { color: var(--muted); margin: 0 0 20px; }

  .row { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; margin-bottom: 16px; }

  /* ===== FORM / PILLS ===== */
  .btn.ghost { background: var(--soft); color: var(--accent-text); }
  .form input, .form select { height: 34px; border: 1px solid var(--border); background: #fff; border-radius: 8px; padding: 0 10px; font: inherit; color: var(--text); }
  .form input:focus, .form select:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
  .pill { font-size: 11px; padding: 3px 9px; border-radius: 10px; text-transform: capitalize; white-space: nowrap; }
  .pill.admin { background: var(--soft); color: var(--accent-text); }
  .pill.staff { background: #d9f2ef; color: var(--teal); }
  .pill.client { background: #dcf5e5; color: var(--green); }
  .pill.active { background: #dcf5e5; color: var(--green); }
  .pill.inactive { background: #eef0f0; color: var(--muted); }
  .form { display: grid; gap: 10px; }
  .form label { font-size: 12px; font-weight: 600; margin-bottom: -4px; }
  .form input, .form select { width: 100%; }
  .flash { padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
  .flash.ok  { background: #dcf5e5; color: var(--green); }
  .flash.err { background: #fde8e8; color: #c0392b; }

  /* ===== PROFILE PAGE ADDITIONS ===== */
  a.btn { display: inline-flex; align-items: center; text-decoration: none; }
  .col { display: grid; gap: 16px; align-content: start; min-width: 0; }
  .two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
  .two > div { display: grid; gap: 4px; }
  .form input[readonly] { background: var(--page-bg); color: var(--muted); }
  .hint { color: var(--muted); font-size: 11px; margin-top: -4px; }
  .info > div { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-top: 1px solid var(--border); }
  .info > div:first-child { border-top: 0; }
  .info span:first-child { color: var(--muted); }

  /* ===== SMALL SCREENS ===== */
  @media (max-width: 1000px) { .row { grid-template-columns: 1fr; } }
  @media (max-width: 760px)  { .sidebar { display: none; } .topbar input { width: 140px; } }
</style>
</head>
<body>

<!-- ===== SIDEBAR ===== -->
<aside class="sidebar">
  <div class="brand"><i></i>ABN88 Party Needs</div>

  <div class="group">OVERVIEW</div>
  <a href="dashboard.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>Dashboard</a>

  <div class="group">STORE</div>
  <a href="inventory.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>Inventory</a>
  <a href="sales.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>Sales (Store)</a>

  <div class="group">CLIENT ORDERS</div>
  <a href="client_orders.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>Client Orders</a>
  <a href="order_catalog.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>Order Catalog</a>

  <div class="group">MANAGEMENT</div>
  <a href="users.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>Users</a>
  <a href="reports.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>Reports</a>

  <div class="group">ACCOUNT</div>
  <a href="profile.php" class="active"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M7 20.662V19a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.662"/></svg>My Profile</a>

  <!-- logged-in user (comes from the PHP session) -->
  <div class="me">
    <div class="avatar"><?= h(strtoupper(substr($_SESSION["first_name"] ?? "U", 0, 1))) ?></div>
    <div>
      <?= h(($_SESSION["first_name"] ?? "User") . " " . ($_SESSION["last_name"] ?? "")) ?>
      <small><?= h(ucfirst($_SESSION["role"] ?? "")) ?></small>
    </div>
    <a href="../auth/logout.php" title="Log out"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg></a>
  </div>
</aside>

<div class="main">

  <!-- ===== TOP BAR ===== -->
  <div class="topbar">
    <input type="search" placeholder="Search anything...">
    <span class="spacer"></span>
    <div class="avatar"><?= h(strtoupper(substr($_SESSION["first_name"] ?? "U", 0, 1))) ?></div>
  </div>

  <div class="content">
    <h1>My Profile</h1>
    <p class="welcome">Update your details and change your password.</p>

    <?php if ($flash): ?>
      <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif; ?>

    <div class="row">

      <!-- ===== PERSONAL INFORMATION ===== -->
      <div class="card">
        <h3>Personal Information</h3><p class="sub">Your name, phone number and address</p>
        <form class="form" method="post">
          <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
          <input type="hidden" name="action" value="profile">

          <div class="two">
            <div><label>First name</label><input type="text" name="first_name" value="<?= h(trim($u["first_name"])) ?>" maxlength="50" required></div>
            <div><label>Last name</label><input type="text" name="last_name" value="<?= h(trim($u["last_name"])) ?>" maxlength="50" required></div>
          </div>
          <label>Username</label>
          <input type="text" value="<?= h($u["username"] ?? "") ?>" readonly>
          <label>Email</label>
          <input type="email" value="<?= h($u["email"]) ?>" readonly>
          <div class="hint">Your username and email are what you sign in with, so they can't be changed here.</div>
          <label>Phone (optional)</label>
          <input type="text" name="phone" value="<?= h($u["phone"]) ?>" maxlength="20">
          <label>Address (optional)</label>
          <input type="text" name="address" value="<?= h($u["address"]) ?>" maxlength="255">

          <button class="btn" type="submit">Save changes</button>
        </form>
      </div>

      <div class="col">

        <!-- ===== ACCOUNT ===== -->
        <div class="card">
          <h3>Account</h3><p class="sub">Set by the shop</p>
          <div class="info">
            <div><span>Role</span><span class="pill <?= h($u["role"]) ?>"><?= h($u["role"]) ?></span></div>
            <div><span>Status</span><span class="pill <?= h($u["status"]) ?>"><?= h($u["status"]) ?></span></div>
            <div><span>Registered</span><span><?= ($u["registered_via"] ?? "") === "self_signup" ? "Self sign-up" : "Created by an admin" ?></span></div>
          </div>
        </div>

        <!-- ===== CHANGE PASSWORD ===== -->
        <div class="card">
          <h3>Change Password</h3><p class="sub">Use at least 8 characters</p>
          <form class="form" method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
            <input type="hidden" name="action" value="password">

            <label>Current password</label><input type="password" name="current" autocomplete="current-password" required>
            <label>New password</label><input type="password" name="new" minlength="8" autocomplete="new-password" required>
            <label>Confirm new password</label><input type="password" name="confirm" minlength="8" autocomplete="new-password" required>

            <button class="btn" type="submit">Change password</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

</body>
</html>