<?php
// Users - connected to the abn88_db database (this page connects by itself)
require __DIR__ . "/../auth/guard.php";
require_role("admin");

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

// ===== small helpers =====
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION["csrf"])) $_SESSION["csrf"] = bin2hex(random_bytes(16));
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function flash($type, $text) { $_SESSION["flash"] = [$type, $text]; header("Location: users.php"); exit; }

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

// ===== actions (activate/deactivate + add user) =====
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], (string)($_POST["csrf"] ?? ""))) flash("err", "Invalid request. Please try again.");
    $action = $_POST["action"] ?? "";

    if ($action === "toggle") {
        $id = (int)($_POST["user_id"] ?? 0);
        if ($id === $meId) flash("err", "You can't deactivate your own account.");
        $pdo->prepare("UPDATE users SET status = IF(status='active','inactive','active') WHERE user_id = ?")->execute([$id]);
        flash("ok", "User status updated.");
    }

    if ($action === "add") {
        $first    = trim($_POST["first_name"] ?? "");
        $last     = trim($_POST["last_name"] ?? "");
        $username = trim($_POST["username"] ?? "");
        $email    = trim($_POST["email"] ?? "");
        $phone    = trim($_POST["phone"] ?? "");
        $pass     = $_POST["password"] ?? "";
        $role     = $_POST["role"] ?? "";

        if ($first === "" || $last === "")                        flash("err", "Please enter first and last name.");
        if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username))    flash("err", "Username must be 3-30 characters: letters, numbers, dot or underscore.");
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))           flash("err", "Please enter a valid email address.");
        if (strlen($pass) < 8)                                    flash("err", "Password must be at least 8 characters.");
        if (!in_array($role, ["admin", "staff", "client"], true)) flash("err", "Please choose a role.");

        // username and email must both be unique (users.username UK, users.email UK)
        $stmt = $pdo->prepare("SELECT username, email FROM users WHERE username = ? OR email = ? LIMIT 1");
        $stmt->execute([$username, $email]);
        if ($dup = $stmt->fetch(PDO::FETCH_ASSOC)) {
            flash("err", strcasecmp($dup["username"], $username) === 0 ? "This username is already taken." : "This email is already registered.");
        }

        // accounts made here are admin_created; created_by records which admin made it
        $pdo->prepare(
            "INSERT INTO users (role, username, email, password_hash, first_name, last_name, phone, address, status, registered_via, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 'active', 'admin_created', ?)"
        )->execute([
            $role, $username, $email, password_hash($pass, PASSWORD_DEFAULT),
            $first, $last, $phone !== "" ? $phone : null, $meId > 0 ? $meId : null
        ]);
        flash("ok", "User added.");
    }
}

// ===== numbers for the 4 cards =====
$c = $pdo->query(
    "SELECT COUNT(*) AS total, SUM(role='client') AS clients, SUM(role='staff') AS staff, SUM(status='inactive') AS inactive FROM users"
)->fetch(PDO::FETCH_ASSOC);

// ===== the user list (search + filters) =====
$q      = trim($_GET["q"] ?? "");
$fRole  = $_GET["role"] ?? "";
$fState = $_GET["status"] ?? "";
$where = []; $args = [];
if ($q !== "") {
    $where[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?)";
    $like = "%$q%"; array_push($args, $like, $like, $like, $like);
}
if (in_array($fRole, ["admin", "staff", "client"], true))  { $where[] = "u.role = ?";   $args[] = $fRole; }
if (in_array($fState, ["active", "inactive"], true))       { $where[] = "u.status = ?"; $args[] = $fState; }

// users has no created_at column, so newest accounts are found by user_id
$stmt = $pdo->prepare(
    "SELECT u.user_id, u.role, u.username, u.first_name, u.last_name, u.email, u.phone, u.status, u.registered_via,
            CONCAT(cb.first_name, ' ', cb.last_name) AS created_by_name
     FROM users u
     LEFT JOIN users cb ON cb.user_id = u.created_by"
    . ($where ? " WHERE " . implode(" AND ", $where) : "") . " ORDER BY u.user_id DESC"
);
$stmt->execute($args);
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION["flash"] ?? null;
unset($_SESSION["flash"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Users</title>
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

  .stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 16px; }
  .stat { position: relative; }
  .stat small { color: var(--muted); }
  .stat .value { font-size: 22px; font-weight: 700; margin: 4px 0 2px; }
  .stat .icon { position: absolute; right: 16px; top: 16px; width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; font-size: 15px; }

  .row { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; margin-bottom: 16px; }

  /* ===== USERS PAGE ADDITIONS (same colours, only new parts) ===== */
  .filters { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; }
  .filters input, .filters select, .form input, .form select { height: 34px; border: 1px solid var(--border); background: #fff; border-radius: 8px; padding: 0 10px; font: inherit; color: var(--text); }
  .filters input[type="search"] { flex: 1; min-width: 160px; }
  .filters input:focus, .filters select:focus, .form input:focus, .form select:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
  .btn.ghost { background: var(--soft); color: var(--accent-text); }
  .btn.small { height: 28px; padding: 0 10px; font-size: 12px; }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-size: 11px; color: var(--muted); font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  td { padding: 10px; border-bottom: 1px solid var(--border); vertical-align: middle; }
  tr:last-child td { border-bottom: 0; }
  .who { display: flex; align-items: center; gap: 10px; }
  .who small { display: block; color: var(--muted); }
  .pill { font-size: 11px; padding: 3px 9px; border-radius: 10px; text-transform: capitalize; white-space: nowrap; }
  .pill.admin { background: var(--soft); color: var(--accent-text); }
  .pill.staff { background: #d9f2ef; color: var(--teal); }
  .pill.client { background: #dcf5e5; color: var(--green); }
  .pill.active { background: #dcf5e5; color: var(--green); }
  .pill.inactive { background: #eef0f0; color: var(--muted); }
  .empty { text-align: center; color: var(--muted); padding: 24px 0; }
  .form { display: grid; gap: 10px; }
  .form label { font-size: 12px; font-weight: 600; margin-bottom: -4px; }
  .form input, .form select { width: 100%; }
  .flash { padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
  .flash.ok  { background: #dcf5e5; color: var(--green); }
  .flash.err { background: #fde8e8; color: #c0392b; }

  /* ===== SMALL SCREENS ===== */
  @media (max-width: 1000px) { .stats { grid-template-columns: 1fr 1fr; } .row { grid-template-columns: 1fr; } }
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
  <a href="users.php" class="active"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>Users</a>
  <a href="reports.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>Reports</a>

  <div class="group">ACCOUNT</div>
  <a href="profile.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M7 20.662V19a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.662"/></svg>My Profile</a>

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
    <h1>Users</h1>
    <p class="welcome">Manage admin, staff and client accounts.</p>

    <?php if ($flash): ?>
      <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif; ?>

    <!-- ===== STAT CARDS (numbers come from the database) ===== -->
    <div class="stats">
      <div class="card stat">
        <small>Total Users</small>
        <div class="value"><?= (int)$c["total"] ?></div>
        <span class="icon" style="background:var(--soft)">👥</span>
      </div>
      <div class="card stat">
        <small>Clients</small>
        <div class="value"><?= (int)$c["clients"] ?></div>
        <span class="icon" style="background:#dcf5e5">🎉</span>
      </div>
      <div class="card stat">
        <small>Staff</small>
        <div class="value"><?= (int)$c["staff"] ?></div>
        <span class="icon" style="background:#d9f2ef">🧑‍💼</span>
      </div>
      <div class="card stat">
        <small>Inactive</small>
        <div class="value"><?= (int)$c["inactive"] ?></div>
        <span class="icon" style="background:#eef0f0">⏸</span>
      </div>
    </div>

    <div class="row">

      <!-- ===== ALL USERS TABLE ===== -->
      <div class="card">
        <h3>All Users</h3><p class="sub">Search, filter and activate or deactivate accounts. Inactive users cannot log in.</p>

        <form class="filters" method="get">
          <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search name, username or email...">
          <select name="role">
            <option value="">All roles</option>
            <?php foreach (["admin", "staff", "client"] as $r): ?>
              <option value="<?= $r ?>" <?= $fRole === $r ? "selected" : "" ?>><?= ucfirst($r) ?></option>
            <?php endforeach; ?>
          </select>
          <select name="status">
            <option value="">All status</option>
            <option value="active"   <?= $fState === "active"   ? "selected" : "" ?>>Active</option>
            <option value="inactive" <?= $fState === "inactive" ? "selected" : "" ?>>Inactive</option>
          </select>
          <button class="btn ghost" type="submit">Filter</button>
        </form>

        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>User</th><th>Username</th><th>Phone</th><th>Role</th><th>Status</th><th>Registered</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <tr>
                  <td>
                    <div class="who">
                      <div class="avatar"><?= h(strtoupper(substr($u["first_name"], 0, 1))) ?></div>
                      <div><?= h($u["first_name"] . " " . $u["last_name"]) ?><small><?= h($u["email"]) ?></small></div>
                    </div>
                  </td>
                  <td><?= h($u["username"]) ?></td>
                  <td><?= $u["phone"] ? h($u["phone"]) : "—" ?></td>
                  <td><span class="pill <?= h($u["role"]) ?>"><?= h($u["role"]) ?></span></td>
                  <td><span class="pill <?= h($u["status"]) ?>"><?= h($u["status"]) ?></span></td>
                  <td>
                    <?php if ($u["registered_via"] === "self_signup"): ?>
                      Self sign-up
                    <?php else: ?>
                      Admin created<?php if ($u["created_by_name"]): ?><small style="display:block;color:var(--muted)">by <?= h($u["created_by_name"]) ?></small><?php endif; ?>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ((int)$u["user_id"] !== $meId): ?>
                      <form method="post" onsubmit="return confirm('Change this user\'s status?')">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="user_id" value="<?= (int)$u["user_id"] ?>">
                        <button class="btn ghost small" type="submit"><?= $u["status"] === "active" ? "Deactivate" : "Activate" ?></button>
                      </form>
                    <?php else: ?>
                      <small style="color:var(--muted)">You</small>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$users): ?>
                <tr><td colspan="7" class="empty">No users found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- ===== ADD USER (sign-up only makes clients, so staff/admin are added here) ===== -->
      <div class="card">
        <h3>Add User</h3><p class="sub">Create a staff, admin or client account</p>
        <form class="form" method="post" autocomplete="off">
          <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
          <input type="hidden" name="action" value="add">

          <label>First name</label><input type="text" name="first_name" required>
          <label>Last name</label><input type="text" name="last_name" required>
          <label>Username (login name)</label><input type="text" name="username" pattern="[A-Za-z0-9_.]{3,30}" title="3-30 characters: letters, numbers, dot or underscore" required>
          <label>Email</label><input type="email" name="email" required>
          <label>Phone (optional)</label><input type="text" name="phone">
          <label>Password (min 8 characters)</label><input type="password" name="password" minlength="8" required>
          <label>Role</label>
          <select name="role" required>
            <option value="staff">Staff</option>
            <option value="admin">Admin</option>
            <option value="client">Client</option>
          </select>

          <button class="btn" type="submit">Add user</button>
        </form>
      </div>
    </div>
  </div>
</div>

</body>
</html>