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
<title>Order Catalog</title>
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
  .sidebar a { display: flex; justify-content: space-between; padding: 9px 10px; border-radius: 8px; color: var(--text); text-decoration: none; }
  .sidebar a:hover { background: var(--soft); }
  .sidebar a.active { background: var(--soft); color: var(--accent-text); font-weight: 600; }
  .badge { background: var(--soft); color: var(--accent-text); border-radius: 10px; padding: 0 7px; font-size: 11px; }
  .me { margin-top: auto; display: flex; align-items: center; gap: 10px; padding: 14px 6px 0; border-top: 1px solid var(--border); }
  .me small { display: block; color: var(--muted); font-size: 11px; }
  .me a { margin-left: auto; padding: 4px 8px; }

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
  <a href="dashboard.php" class="unactive">Dashboard</a>
 
  <div class="group">STORE</div>
  <a href="inventory.php" class="unactive">Inventory</a>
  <a href="sales.php" class="unactive">Sales (Store)</a>
 
  <div class="group">CLIENT ORDERS</div>
  <a href="client_orders.php" class="unactive">Client Orders</a>
  <a href="order_catalog.php" class="active">Order Catalog</a>
 
  <div class="group">MANAGEMENT</div>
  <a href="users.php" class="unactive">Users</a>
  <a href="reports.php" class="unactive">Reports</a>
 
  <div class="group">ACCOUNT</div>
  <a href="profile.php" class="unactive">My Profile</a>

  <!-- logged-in user (comes from the PHP session) -->
  <div class="me">
    <div class="avatar"><?= strtoupper(substr($_SESSION["first_name"] ?? "U", 0, 1)) ?></div>
    <div>
      <?= htmlspecialchars(($_SESSION["first_name"] ?? "User") . " " . ($_SESSION["last_name"] ?? "")) ?>
      <small><?= htmlspecialchars(ucfirst($_SESSION["role"] ?? "")) ?></small>
    </div>
    <a href="../auth/logout.php" title="Log out">⎋</a>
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

  <!-- UI ONLY: nothing on this page is connected to the database, and no information is shown -->
  <div class="content">
    <h1>Order Catalog</h1>
    <p class="welcome">What clients can order, with its options and prices.</p>

    <div class="stats">
      <div class="card stat"><small>Catalog Items</small><div class="value">0</div><span class="icon" style="background:var(--soft)">🗂️</span></div>
      <div class="card stat"><small>Souvenirs</small><div class="value">0</div><span class="icon" style="background:#dcf5e5">🎁</span></div>
      <div class="card stat"><small>Tarpaulins</small><div class="value">0</div><span class="icon" style="background:#d9f2ef">🖼️</span></div>
      <div class="card stat"><small>Invitations</small><div class="value">0</div><span class="icon" style="background:#ebe8fd">💌</span></div>
    </div>

    <div class="row">

      <div class="card">
        <h3>Catalog Items</h3><p class="sub">Base price, minimum quantity and lead time for each item</p>
        <form class="filters" onsubmit="return false">
          <select><option>All types</option><option>Souvenir</option><option>Tarpaulin</option><option>Invitation</option></select>
          <input type="search" placeholder="Search item name...">
          <button class="btn ghost" type="submit">Filter</button>
        </form>
        <div class="table-wrap"><table><thead><tr><th>Item</th><th>Type</th><th>Base price</th><th>Min qty</th><th>Lead time</th><th>Available</th><th></th></tr></thead><tbody><tr><td colspan="7" class="empty">No catalog items yet.</td></tr></tbody></table></div>
      </div>

      <div class="col">
        <div class="card">
          <h3>Add Catalog Item</h3><p class="sub">A new item clients can order</p>
          <form class="form" onsubmit="alert('UI only: not connected to the database yet.'); return false;">
            <label>Type</label>
            <select><option>Souvenir</option><option>Tarpaulin</option><option>Invitation</option></select>
            <label>Name</label><input type="text">
            <label>Description</label><textarea></textarea>
            <div class="two">
              <div><label>Base price</label><input type="number" min="0" step="0.01"></div>
              <div><label>Minimum quantity</label><input type="number" min="1"></div>
            </div>
            <label>Lead time (days)</label><input type="number" min="0">
            <label>Image</label><input type="file" accept="image/*">
            <label class="check"><input type="checkbox" checked> Available to order</label>
            <button class="btn" type="submit">Add item</button>
          </form>
        </div>

        <div class="card">
          <h3>Add Option</h3><p class="sub">For example Size, Color or Paper type</p>
          <form class="form" onsubmit="alert('UI only: not connected to the database yet.'); return false;">
            <label>Item</label>
            <select><option>Choose an item...</option></select>
            <div class="two">
              <div><label>Option name</label><input type="text" placeholder="Size"></div>
              <div><label>Option value</label><input type="text" placeholder="3x5 ft"></div>
            </div>
            <label>Price adjustment</label><input type="number" step="0.01" value="0">
            <label class="check"><input type="checkbox" checked> Available</label>
            <button class="btn" type="submit">Add option</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

</body>
</html>