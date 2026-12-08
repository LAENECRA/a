<?php
// Only logged-in staff can open this page.
require __DIR__ . "/../auth/guard.php";
require_role("staff");
require __DIR__ . "/../config/db.php";               // creates $pdo (database connection)
require __DIR__ . "/../includes/profile_core.php";   // saves the profile / password and loads $u, $flash, h()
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
    --sidebar-bg: #fff8f6;   /* left menu */
    --page-bg:    #fffaf9;
    --card-bg:    #ffffff;
    --accent:     #e5533d;   /* main accent: buttons, active menu, chart */
    --accent-text:#e5533d;   /* text on the light tint (same as the accent in this design) */
    --teal:       #0d9488;
    --green:      #16a34a;
    --purple:     #8b7cf6;
    --amber:      #f5a623;
    --text:       #1c1412;
    --muted:      #7a6e6a;
    --border:     #f1e5e2;
    --soft:       #fdeae6;   /* light tint of the accent */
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
  .sidebar a { display: flex; justify-content: space-between; padding: 9px 10px; border-radius: 8px; color: var(--text); text-decoration: none; }
  .sidebar a:hover { background: var(--soft); }
  .sidebar a.active { background: var(--soft); color: var(--accent-text); font-weight: 600; }
  .badge { background: var(--soft); color: var(--accent-text); border-radius: 10px; padding: 0 7px; font-size: 11px; }
  .me { margin-top: auto; display: flex; align-items: center; gap: 10px; padding: 14px 6px 0; border-top: 1px solid var(--border); }
  .me small { display: block; color: var(--muted); font-size: 11px; }
  .me a { margin-left: auto; padding: 4px 8px; }

  /* ===== SIDEBAR ICONS ===== */
  .sidebar a { justify-content: flex-start; align-items: center; gap: 10px; }
  .me a { padding: 6px; }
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

  /* ===== PROFILE PAGE ADDITIONS (same colours, only new parts) ===== */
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
  <a href="sales.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>Sales (Store)</a>

  <div class="group">CLIENT ORDERS</div>
  <a href="client_orders.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>Client Orders</a>
  <a href="order_catalog.php"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>Order Catalog</a>

  <div class="group">ACCOUNT</div>
  <a href="profile.php" class="active"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M7 20.662V19a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.662"/></svg>My Profile</a>

  <!-- logged-in user (comes from the PHP session) -->
  <div class="me">
    <div class="avatar"><?= strtoupper(substr($_SESSION["first_name"] ?? "U", 0, 1)) ?></div>
    <div>
      <?= htmlspecialchars(($_SESSION["first_name"] ?? "User") . " " . ($_SESSION["last_name"] ?? "")) ?>
      <small><?= htmlspecialchars(ucfirst($_SESSION["role"] ?? "")) ?></small>
    </div>
    <a href="../auth/logout.php" title="Log out"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/></svg></a>
  </div>
</aside>

<div class="main">

  <!-- ===== TOP BAR ===== -->
  <div class="topbar">
    <input type="search" placeholder="Search anything...">
    <span class="spacer"></span>
    <button class="btn">+ New Appointment</button>
    <div class="avatar"><?= strtoupper(substr($_SESSION["first_name"] ?? "U", 0, 1)) ?></div>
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
            <div><label>First name</label><input type="text" name="first_name" value="<?= h($u["first_name"]) ?>" maxlength="50" required></div>
            <div><label>Last name</label><input type="text" name="last_name" value="<?= h($u["last_name"]) ?>" maxlength="50" required></div>
          </div>
          <label>Email</label>
          <input type="email" value="<?= h($u["email"]) ?>" readonly>
          <div class="hint">Your email is what you sign in with, so it can't be changed here.</div>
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
            <div><span>Member since</span><span><?= h(date("M j, Y", strtotime($u["created_at"]))) ?></span></div>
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