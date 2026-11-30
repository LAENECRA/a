<?php
// UI ONLY: this page is NOT connected to the database.
// The data below is empty, so the page shows no information.
// Only logged-in admins can open this page (the guard does not use the database).
require __DIR__ . "/../auth/guard.php";
require_role("admin");

$OWN_ONLY = false;   // true = only the person's own sales   (staff)
$CAN_VOID = true;   // true = Void button is shown          (admin)

// ----- small helpers used by the page -----
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function peso($v) { return "₱" . number_format((float)$v, 2); }
function variant_label($r) {
    $parts = array_filter([$r["color"], $r["size"], $r["specification"]], function ($x) { return $x !== "" && $x !== null; });
    return $parts ? implode(" · ", $parts) : "Standard";
}
if (empty($_SESSION["csrf"])) $_SESSION["csrf"] = "ui-only";

// ===== EMPTY DATA (no information is shown until you connect the database) =====
$flash       = null;                   // e.g. ["ok", "Sale saved."]
$today       = date("Y-m-d");
$from        = $today;  $to = $today;  $fStatus = "";  $fStaff = 0;  $q = "";

$stats       = ["revenue" => 0, "tx" => 0, "units" => 0, "voided" => 0];   // the 4 cards
$people      = [];                     // "Everyone" filter (admin page)
$variants    = [];                     // items in the New Sale dropdown
$sales       = [];                     // rows of the Transactions table
$itemsBySale = [];                     // the items inside each sale
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sales (Store)</title>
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
  .stat { position: relative; }
  .stat small { color: var(--muted); }
  .stat .value { font-size: 22px; font-weight: 700; margin: 4px 0 2px; }
  .stat .icon { position: absolute; right: 16px; top: 16px; width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; font-size: 15px; }

  .row { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; margin-bottom: 16px; }
  .col { display: grid; gap: 16px; align-content: start; min-width: 0; }

  /* ===== SALES PAGE ADDITIONS (same colours, only new parts) ===== */
  .filters { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; align-items: center; }
  .filters input, .filters select, .form input, .form select { height: 34px; border: 1px solid var(--border); background: #fff; border-radius: 8px; padding: 0 10px; font: inherit; color: var(--text); }
  .filters input[type="search"] { flex: 1; min-width: 140px; }
  input:focus, select:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
  .btn.ghost { background: var(--soft); color: var(--accent-text); }
  .btn.small { height: 28px; padding: 0 10px; font-size: 12px; }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-size: 11px; color: var(--muted); font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  td { padding: 10px; border-bottom: 1px solid var(--border); vertical-align: top; }
  tr:last-child td { border-bottom: 0; }
  td small { display: block; color: var(--muted); font-size: 11px; }
  .num { text-align: right; white-space: nowrap; }
  th.num { text-align: right; }
  .pill { font-size: 11px; padding: 3px 9px; border-radius: 10px; white-space: nowrap; text-transform: capitalize; }
  .pill.completed { background: #dcf5e5; color: var(--green); }
  .pill.voided { background: #fde8e8; color: #c0392b; }
  .empty { text-align: center; color: var(--muted); padding: 24px 0; }
  details summary { cursor: pointer; font-weight: 600; }
  .lineitems { margin-top: 6px; color: var(--muted); font-size: 12px; }
  .lineitems div { display: flex; justify-content: space-between; gap: 12px; padding: 2px 0; }
  .form { display: grid; gap: 10px; }
  .form label { font-size: 12px; font-weight: 600; margin-bottom: -4px; }
  .form input, .form select { width: 100%; }
  .two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
  .two > div { display: grid; gap: 4px; }
  .line { display: grid; grid-template-columns: 1fr 62px 78px 26px; gap: 6px; align-items: center; }
  .line .lt { text-align: right; font-weight: 600; font-size: 12px; }
  .line .x { border: 0; background: none; color: var(--muted); font-size: 18px; cursor: pointer; }
  #lines .line:first-child .x { visibility: hidden; }
  .totals { display: flex; justify-content: space-between; font-size: 14px; }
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
  <a href="dashboard.php" class="unactive">Dashboard</a>
 
  <div class="group">STORE</div>
  <a href="inventory.php" class="unactive">Inventory</a>
  <a href="sales.php" class="active">Sales (Store)</a>
 
  <div class="group">CLIENT ORDERS</div>
  <a href="client_orders.php" class="unactive">Client Orders</a>
  <a href="order_catalog.php" class="unactive">Order Catalog</a>
 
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

  <div class="content">
    <h1>Sales (Store)</h1>
    <p class="welcome"><?= $OWN_ONLY ? "Record store sales and see the ones you made." : "Every store sale made by the admin and staff. The admin can also record sales and void mistakes." ?></p>

    <?php if ($flash): ?>
      <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif; ?>

    <!-- ===== STAT CARDS (for the dates chosen below) ===== -->
    <div class="stats">
      <div class="card stat"><small>Sales Total</small><div class="value"><?= peso($stats["revenue"]) ?></div><span class="icon" style="background:var(--soft)">💰</span></div>
      <div class="card stat"><small>Transactions</small><div class="value"><?= (int)$stats["tx"] ?></div><span class="icon" style="background:#dcf5e5">🧾</span></div>
      <div class="card stat"><small>Items Sold</small><div class="value"><?= (int)$stats["units"] ?></div><span class="icon" style="background:#d9f2ef">📦</span></div>
      <div class="card stat"><small>Voided</small><div class="value"><?= (int)$stats["voided"] ?></div><span class="icon" style="background:#fde8e8">🚫</span></div>
    </div>

    <div class="row">

      <!-- ===== SALES TRANSACTIONS ===== -->
      <div class="card">
        <h3>Transactions</h3>
        <p class="sub"><?= h($from) ?> to <?= h($to) ?><?= $OWN_ONLY ? " · your sales only" : "" ?> · latest 100</p>

        <form class="filters" method="get">
          <input type="date" name="from" value="<?= h($from) ?>">
          <input type="date" name="to" value="<?= h($to) ?>">
          <?php if (!$OWN_ONLY): ?>
          <select name="staff">
            <option value="0">Everyone</option>
            <?php foreach ($people as $p): ?>
              <option value="<?= (int)$p["user_id"] ?>" <?= $fStaff === (int)$p["user_id"] ? "selected" : "" ?>><?= h($p["first_name"] . " " . $p["last_name"]) ?></option>
            <?php endforeach; ?>
          </select>
          <?php endif; ?>
          <select name="status">
            <option value="">All status</option>
            <option value="completed" <?= $fStatus === "completed" ? "selected" : "" ?>>Completed</option>
            <option value="voided"    <?= $fStatus === "voided"    ? "selected" : "" ?>>Voided</option>
          </select>
          <input type="search" name="q" value="<?= h($q) ?>" placeholder="Receipt or customer...">
          <button class="btn ghost" type="submit">Filter</button>
        </form>

        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Receipt</th><th>When</th>
                <?php if (!$OWN_ONLY): ?><th>Sold by</th><?php endif; ?>
                <th>Customer</th><th>Payment</th><th class="num">Total</th><th>Status</th>
                <?php if ($CAN_VOID): ?><th></th><?php endif; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($sales as $s): ?>
                <tr>
                  <td>
                    <details>
                      <summary><?= h($s["receipt_no"]) ?></summary>
                      <div class="lineitems">
                        <?php foreach ($itemsBySale[$s["sale_id"]] ?? [] as $li): ?>
                          <div><span><?= (int)$li["quantity"] ?> × <?= h($li["name"]) ?> (<?= h(variant_label($li)) ?>)</span><span><?= peso($li["subtotal"]) ?></span></div>
                        <?php endforeach; ?>
                      </div>
                    </details>
                  </td>
                  <td><?= h(date("M j, g:i A", strtotime($s["sold_at"]))) ?></td>
                  <?php if (!$OWN_ONLY): ?><td><?= h($s["seller"]) ?></td><?php endif; ?>
                  <td><?= h($s["customer_name"]) ?></td>
                  <td><?= h(str_replace("_", " ", $s["payment_method"])) ?></td>
                  <td class="num"><?= peso($s["total_amount"]) ?></td>
                  <td>
                    <span class="pill <?= h($s["status"]) ?>"><?= h($s["status"]) ?></span>
                    <?php if ($s["status"] === "voided"): ?>
                      <small>by <?= h($s["voider"]) ?>: <?= h($s["void_reason"]) ?></small>
                    <?php endif; ?>
                  </td>
                  <?php if ($CAN_VOID): ?>
                    <td>
                      <?php if ($s["status"] === "completed"): ?>
                        <form method="post" onsubmit="var r = prompt('Reason for voiding this sale?'); if (r) alert('UI only: not connected to the database yet.'); return false;">
                          <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
                          <input type="hidden" name="action" value="void">
                          <input type="hidden" name="sale_id" value="<?= (int)$s["sale_id"] ?>">
                          <input type="hidden" name="reason" value="">
                          <button class="btn ghost small" type="submit">Void</button>
                        </form>
                      <?php endif; ?>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
              <?php if (!$sales): ?>
                <tr><td colspan="<?= 6 + ($OWN_ONLY ? 0 : 1) + ($CAN_VOID ? 1 : 0) ?>" class="empty">No sales found for these dates.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- ===== NEW SALE ===== -->
      <div class="col">
        <div class="card">
          <h3>New Sale</h3><p class="sub">Choose the items, then save. Stock is deducted automatically</p>
          <form class="form" method="post" id="saleForm" onsubmit="alert('UI only: not connected to the database yet.'); return false;">
            <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
            <input type="hidden" name="action" value="sale">

            <div id="lines">
              <div class="line">
                <select name="variant_id[]">
                  <option value="" data-price="0" data-stock="0">Choose item...</option>
                  <?php foreach ($variants as $v): ?>
                    <option value="<?= (int)$v["variant_id"] ?>" data-price="<?= h($v["price"]) ?>" data-stock="<?= (int)$v["stock_quantity"] ?>">
                      <?= h($v["name"] . " — " . variant_label($v) . " (" . (int)$v["stock_quantity"] . " left)") ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <input type="number" name="qty[]" min="1" value="1">
                <span class="lt">₱0.00</span>
                <button type="button" class="x" title="Remove">×</button>
              </div>
            </div>
            <button type="button" class="btn ghost small" id="addLine">+ Add item</button>

            <label>Customer (optional)</label>
            <input type="text" name="customer_name" placeholder="Walk-in">
            <div class="two">
              <div><label>Payment</label>
                <select name="payment_method" required>
                  <option value="cash">Cash</option>
                  <option value="gcash">GCash</option>
                  <option value="bank_transfer">Bank transfer</option>
                  <option value="other">Other</option>
                </select></div>
              <div><label>Amount received</label><input type="number" name="received" id="received" min="0" step="0.01"></div>
            </div>
            <label>Remarks (optional)</label>
            <input type="text" name="remarks">

            <div class="totals"><span>Total</span><b id="total">₱0.00</b></div>
            <div class="totals"><span>Change</span><b id="change">₱0.00</b></div>
            <button class="btn" type="submit">Save sale</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  // ===== NEW SALE FORM: lines, total and change =====
  var linesBox = document.getElementById("lines");
  function money(n) { return "₱" + n.toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }

  function recalc() {
    var total = 0;
    linesBox.querySelectorAll(".line").forEach(function (line) {
      var opt = line.querySelector("select").selectedOptions[0];
      var qtyBox = line.querySelector("input");
      var price = parseFloat(opt.dataset.price) || 0, stock = parseInt(opt.dataset.stock) || 0;
      if (stock > 0) qtyBox.max = stock; else qtyBox.removeAttribute("max");
      var sub = price * (parseInt(qtyBox.value) || 0);
      line.querySelector(".lt").textContent = money(sub);
      total += sub;
    });
    var got = parseFloat(document.getElementById("received").value) || 0;
    document.getElementById("total").textContent = money(total);
    document.getElementById("change").textContent = money(Math.max(0, got - total));
  }

  document.getElementById("saleForm").addEventListener("input", recalc);
  document.getElementById("addLine").onclick = function () {
    var copy = linesBox.querySelector(".line").cloneNode(true);
    copy.querySelector("select").selectedIndex = 0;
    copy.querySelector("input").value = 1;
    linesBox.appendChild(copy);
    recalc();
  };
  linesBox.addEventListener("click", function (e) {
    if (e.target.classList.contains("x") && linesBox.querySelectorAll(".line").length > 1) {
      e.target.closest(".line").remove();
      recalc();
    }
  });
  recalc();
</script>

</body>
</html>