<?php
// UI ONLY: this page is NOT connected to the database and shows no information.
// Only logged-in admins can open this page (the guard does not use the database).
// (Delete the two lines below if you only want to preview the design.)
require __DIR__ . "/../auth/guard.php";
require_role("admin");   // use "staff" for the staff portal
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard</title>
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
  .stat { padding-bottom: 0; overflow: hidden; position: relative; }
  .stat small { color: var(--muted); }
  .stat .value { font-size: 22px; font-weight: 700; margin: 4px 0 6px; }
  .stat .icon { position: absolute; right: 16px; top: 16px; width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; font-size: 15px; }
  .up { color: var(--green); font-size: 12px; font-weight: 600; }
  .spark { display: block; width: calc(100% + 36px); height: 36px; margin: 8px -18px 0; }

  .row { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; margin-bottom: 16px; }

  /* ===== PATIENT VISITS CHART ===== */
  #chart { width: 100%; height: auto; display: block; }
  .key { display: flex; gap: 16px; font-size: 12px; color: var(--muted); margin-top: 6px; }
  .dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: 6px; }

  /* ===== DEPARTMENT DONUT (change the % numbers to change the slices) ===== */
  .donut-box { position: relative; width: 150px; height: 150px; margin: 0 auto 16px; }
  .donut {
    width: 100%; height: 100%; border-radius: 50%;
    background: conic-gradient(var(--accent) 0 35%, var(--teal) 35% 55%, var(--green) 55% 73%, var(--purple) 73% 88%, var(--amber) 88% 100%);
    -webkit-mask: radial-gradient(circle, transparent 56%, #000 57%);
            mask: radial-gradient(circle, transparent 56%, #000 57%);
  }
  .center { position: absolute; inset: 0; display: grid; place-content: center; text-align: center; }
  .center b { font-size: 20px; }
  .center small { color: var(--muted); font-size: 11px; }
  .legend div { display: flex; justify-content: space-between; padding: 4px 0; }

  /* ===== LISTS (appointments + activity) ===== */
  .item { display: flex; align-items: center; gap: 12px; padding: 10px 0; border-top: 1px solid var(--border); }
  .item:first-of-type { border-top: 0; }
  .item .time { width: 64px; font-weight: 600; }
  .item small { display: block; color: var(--muted); }
  .item .tag { margin-left: auto; font-size: 11px; padding: 3px 9px; border-radius: 10px; background: var(--soft); color: var(--accent-text); }
  .item .tag.ok { background: #dcf5e5; color: var(--green); }
  .pulse { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }

  /* ===== PAGE ADDITIONS (same colours, only new parts) ===== */
  .filters { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; align-items: center; }
  .filters input, .filters select, .form input, .form select, .form textarea { height: 34px; border: 1px solid var(--border); background: #fff; border-radius: 8px; padding: 0 10px; font: inherit; color: var(--text); }
  .form textarea { height: 64px; padding: 8px 10px; resize: vertical; }
  .filters input[type="search"] { flex: 1; min-width: 140px; }
  input:focus, select:focus, textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
  .btn.ghost { background: var(--soft); color: var(--accent-text); }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-size: 11px; color: var(--muted); font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  td { padding: 10px; border-bottom: 1px solid var(--border); vertical-align: top; }
  .empty { text-align: center; color: var(--muted); padding: 22px 0; }
  .col { display: grid; gap: 16px; align-content: start; min-width: 0; }
  .row3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px; }
  .mini { margin: 10px 0 0; font-size: 12px; color: var(--muted); font-weight: 600; }
  .form { display: grid; gap: 10px; }
  .form label { font-size: 12px; font-weight: 600; margin-bottom: -4px; }
  .form input, .form select, .form textarea { width: 100%; }
  .form input[type="checkbox"] { width: auto; height: auto; }
  .check { display: flex; align-items: center; gap: 8px; font-weight: 400; }
  .two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
  .two > div { display: grid; gap: 4px; }
  @media (max-width: 1000px) { .row3 { grid-template-columns: 1fr; } }
  @media print { .sidebar, .topbar, .filters { display: none; } body { background: #fff; } }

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
  <a href="dashboard.php" class="active"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>Dashboard</a>

  <div class="group">STORE</div>
  <a href="inventory.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>Inventory</a>
  <a href="sales.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>Sales (Store)</a>

  <div class="group">CLIENT ORDERS</div>
  <a href="client_orders.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>Client Orders</a>
  <a href="order_catalog.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>Order Catalog</a>

  <div class="group">MANAGEMENT</div>
  <a href="users.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>Users</a>
  <a href="reports.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>Reports</a>

  <div class="group">ACCOUNT</div>
  <a href="profile.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="10" r="3"/><path d="M7 20.662V19a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.662"/></svg>My Profile</a>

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
    <div class="avatar"><?= strtoupper(substr($_SESSION["first_name"] ?? "U", 0, 1)) ?></div>
  </div>

  <!-- UI ONLY: nothing on this page is connected to the database, and no information is shown -->
  <div class="content">
    <h1>Dashboard</h1>
    <p class="welcome">Overview of store sales, client orders and stock.</p>

    <div class="stats">
      <div class="card stat"><small>Sales Today</small><div class="value">₱0.00</div><span class="icon" style="background:var(--soft)">💰</span></div>
      <div class="card stat"><small>Open Client Orders</small><div class="value">0</div><span class="icon" style="background:#d9f2ef">📋</span></div>
      <div class="card stat"><small>Low Stock Items</small><div class="value">0</div><span class="icon" style="background:#fdf0d5">⚠️</span></div>
      <div class="card stat"><small>Out of Stock</small><div class="value">0</div><span class="icon" style="background:#fde8e8">⛔</span></div>
    </div>

    <div class="row">
      <div class="card"><h3>Sales: last 7 days</h3><p class="sub">Store sales total per day</p><svg viewBox="0 0 600 220" style="width:100%;height:auto;display:block" role="img" aria-label="Empty chart"><g stroke="#e1efee"><line x1="10" x2="590" y1="20" y2="20"/><line x1="10" x2="590" y1="65" y2="65"/><line x1="10" x2="590" y1="110" y2="110"/><line x1="10" x2="590" y1="155" y2="155"/><line x1="10" x2="590" y1="200" y2="200"/></g><text x="300" y="115" text-anchor="middle" font-size="12" fill="#6e7a79">No data yet</text></svg></div>
      <div class="card">
        <h3>Stock Movement</h3><p class="sub">Based on the rate of sale</p>
        <p class="mini">Fast moving</p><div class="empty">No sales yet.</div>
        <p class="mini">Slow moving</p><div class="empty">No sales yet.</div>
      </div>
    </div>

    <div class="row">
      <div class="card"><h3>Recent Sales</h3><p class="sub">Latest store transactions</p><div class="table-wrap"><table><thead><tr><th>Receipt</th><th>When</th><th>Sold by</th><th>Total</th><th>Status</th></tr></thead><tbody><tr><td colspan="5" class="empty">No sales yet.</td></tr></tbody></table></div></div>
      <div class="card"><h3>Upcoming Pickups</h3><p class="sub">Client orders to hand over soon</p><div class="empty">No upcoming pickups.</div></div>
    </div>
  </div>
</div>

</body>
</html>
