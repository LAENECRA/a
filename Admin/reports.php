<?php
// Reports - connected to the abn88_db database
require __DIR__ . "/../auth/guard.php";
require_role("admin");   // use "staff" for the staff portal

date_default_timezone_set("Asia/Manila");

// ----- DATABASE CONNECTION (this page connects by itself) -----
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
$pdo->exec("SET time_zone = '+08:00'");   // so dates match Philippine time

// ===== CHANGE THESE TO TUNE "FAST" AND "SLOW" MOVING (units sold per day) =====
const FAST_PER_DAY = 1.0;   // this many per day or more = fast moving
const SLOW_PER_DAY = 0.2;   // less than this per day (including none) = slow moving

// ----- small helpers used by the page -----
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function peso($v) { return "₱" . number_format((float)$v, 2); }
function label($v) { return ucwords(str_replace("_", " ", (string)$v)); }
function variant_label($r) {
    $parts = array_filter([$r["color"], $r["size"], $r["specification"]], function ($x) { return $x !== "" && $x !== null; });
    return $parts ? implode(" · ", $parts) : "Standard";
}
function short_peso($v) {
    if ($v >= 1000000) return "₱" . round($v / 1000000, 1) . "M";
    if ($v >= 1000)    return "₱" . round($v / 1000, 1) . "k";
    return "₱" . round($v);
}

// =====================================================================
//  The dates chosen
// =====================================================================
$today = date("Y-m-d");
$from  = $_GET["from"] ?? $today;
$to    = $_GET["to"]   ?? $today;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = $today;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   $to   = $today;
if ($to < $from) $to = $from;

$days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
$note = null;
if ($days > 366) {                        // keep the report quick: one year at most
    $to   = date("Y-m-d", strtotime($from . " +365 days"));
    $days = 366;
    $note = "The report is limited to one year, so it ends on " . date("M j, Y", strtotime($to)) . ".";
}

// the dates as a database range: from 00:00 of the first day up to the end of the last day
$range = [$from . " 00:00:00", $to . " 00:00:00"];
$inRange = function ($col) { return "$col >= ? AND $col < DATE_ADD(?, INTERVAL 1 DAY)"; };

// =====================================================================
//  The 4 stat cards
// =====================================================================
$st = $pdo->prepare(
    "SELECT COALESCE(SUM(CASE WHEN status = 'completed' THEN total_amount END), 0) AS revenue,
            COALESCE(SUM(status = 'voided'), 0) AS voided
     FROM sales WHERE " . $inRange("sold_at")
);
$st->execute($range);
$sales = $st->fetch();

$st = $pdo->prepare(
    "SELECT COALESCE(SUM(si.quantity), 0)
     FROM sale_items si JOIN sales s ON s.sale_id = si.sale_id
     WHERE s.status = 'completed' AND " . $inRange("s.sold_at")
);
$st->execute($range);
$unitsSold = (int)$st->fetchColumn();

$st = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE order_id IS NOT NULL AND " . $inRange("paid_at"));
$st->execute($range);
$orderPayments = (float)$st->fetchColumn();

// =====================================================================
//  Sales by day (by month when the dates cover more than 62 days)
// =====================================================================
$byMonth = $days > 62;
$fmt = $byMonth ? "%Y-%m" : "%Y-%m-%d";
$st = $pdo->prepare(
    "SELECT DATE_FORMAT(sold_at, '$fmt') AS k, SUM(total_amount) AS total
     FROM sales WHERE status = 'completed' AND " . $inRange("sold_at") . "
     GROUP BY k"
);
$st->execute($range);
$totals = [];
foreach ($st->fetchAll() as $r) $totals[$r["k"]] = (float)$r["total"];

$points = [];   // [label => total], every day (or month) of the range, even with no sales
if ($byMonth) {
    $cur = strtotime(date("Y-m-01", strtotime($from)));
    $end = strtotime(date("Y-m-01", strtotime($to)));
    while ($cur <= $end) {
        $points[date("M Y", $cur)] = $totals[date("Y-m", $cur)] ?? 0;
        $cur = strtotime("+1 month", $cur);
    }
} else {
    for ($i = 0; $i < $days; $i++) {
        $t = strtotime($from . " +$i days");
        $points[date("M j", $t)] = $totals[date("Y-m-d", $t)] ?? 0;
    }
}

// =====================================================================
//  Items: top selling, fast and slow moving
// =====================================================================
$st = $pdo->prepare(
    "SELECT p.name, v.color, v.size, v.specification, v.stock_quantity, COALESCE(x.sold, 0) AS sold
     FROM product_variants v
     JOIN products p ON p.product_id = v.product_id
     LEFT JOIN (
        SELECT si.variant_id, SUM(si.quantity) AS sold
        FROM sale_items si JOIN sales s ON s.sale_id = si.sale_id
        WHERE s.status = 'completed' AND " . $inRange("s.sold_at") . "
        GROUP BY si.variant_id
     ) x ON x.variant_id = v.variant_id
     WHERE v.is_active = 1 AND p.is_active = 1"
);
$st->execute($range);
$rates = $st->fetchAll();
foreach ($rates as &$r) $r["per_day"] = (int)$r["sold"] / $days;
unset($r);

// top selling: most units sold
$top = array_values(array_filter($rates, function ($r) { return (int)$r["sold"] > 0; }));
usort($top, function ($a, $b) { return $b["sold"] <=> $a["sold"]; });
$top = array_slice($top, 0, 10);

// fast: the 5 quickest sellers at or above the fast rate
$fast = array_values(array_filter($rates, function ($r) { return $r["per_day"] >= FAST_PER_DAY; }));
usort($fast, function ($a, $b) { return $b["per_day"] <=> $a["per_day"]; });
$fast = array_slice($fast, 0, 5);

// slow: the 5 slowest below the slow rate (most stock sitting on the shelf first among ties)
$slow = array_values(array_filter($rates, function ($r) { return $r["per_day"] < SLOW_PER_DAY; }));
usort($slow, function ($a, $b) {
    return [$a["per_day"], -$a["stock_quantity"]] <=> [$b["per_day"], -$b["stock_quantity"]];
});
$slow = array_slice($slow, 0, 5);

// =====================================================================
//  Low and out of stock (right now, not tied to the dates)
// =====================================================================
$lowStock = $pdo->query(
    "SELECT p.name, v.color, v.size, v.specification, v.stock_quantity, v.low_stock_threshold
     FROM product_variants v JOIN products p ON p.product_id = v.product_id
     WHERE v.is_active = 1 AND p.is_active = 1 AND v.stock_quantity <= v.low_stock_threshold
     ORDER BY v.stock_quantity, p.name
     LIMIT 20"
)->fetchAll();

// =====================================================================
//  Sales by staff
// =====================================================================
$st = $pdo->prepare(
    "SELECT CONCAT(u.first_name, ' ', u.last_name) AS name, COUNT(*) AS n, SUM(s.total_amount) AS total
     FROM sales s JOIN users u ON u.user_id = s.sold_by
     WHERE s.status = 'completed' AND " . $inRange("s.sold_at") . "
     GROUP BY s.sold_by, u.first_name, u.last_name
     ORDER BY total DESC"
);
$st->execute($range);
$byStaff = $st->fetchAll();

// =====================================================================
//  Client orders by status (orders placed in the dates chosen)
// =====================================================================
$st = $pdo->prepare(
    "SELECT status, COUNT(*) AS n, COALESCE(SUM(total_amount), 0) AS total
     FROM orders WHERE " . $inRange("created_at") . "
     GROUP BY status"
);
$st->execute($range);
$ordersByStatus = [];
foreach ($st->fetchAll() as $r) $ordersByStatus[$r["status"]] = $r;
$flow = ["pending", "confirmed", "in_production", "ready_for_pickup", "completed", "cancelled"];
$orderRows = [];
$orderCount = 0; $orderValue = 0.0;
foreach ($flow as $s) {
    if (isset($ordersByStatus[$s])) {
        $orderRows[] = ["status" => $s, "n" => (int)$ordersByStatus[$s]["n"], "total" => (float)$ordersByStatus[$s]["total"]];
        $orderCount += (int)$ordersByStatus[$s]["n"];
        $orderValue += (float)$ordersByStatus[$s]["total"];
    }
}

// =====================================================================
//  Chart: draw the bars as SVG
// =====================================================================
function sales_chart($points) {
    $max = max($points);
    if (!$points || $max <= 0) {
        return '<svg viewBox="0 0 600 225" style="width:100%;height:auto;display:block" role="img" aria-label="No sales in these dates">'
             . '<g stroke="#e1efee"><line x1="10" x2="590" y1="20" y2="20"/><line x1="10" x2="590" y1="65" y2="65"/><line x1="10" x2="590" y1="110" y2="110"/><line x1="10" x2="590" y1="155" y2="155"/><line x1="10" x2="590" y1="200" y2="200"/></g>'
             . '<text x="300" y="115" text-anchor="middle" font-size="12" fill="#6e7a79">No sales in these dates</text></svg>';
    }
    $mag = pow(10, floor(log10($max)));
    $top = ceil($max / $mag) * $mag;                    // a tidy number above the biggest day
    $x0 = 60; $x1 = 590; $y0 = 20; $y1 = 200;
    $n = count($points);
    $slot = ($x1 - $x0) / $n;
    $barW = min(40, $slot * 0.7);
    $step = max(1, (int)ceil($n / 8));                  // at most about 8 labels under the bars

    $svg = '<svg viewBox="0 0 600 225" style="width:100%;height:auto;display:block" role="img" aria-label="Sales by day chart">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $y0 + ($y1 - $y0) / 4 * $i;
        $val = $top * (1 - $i / 4);
        $svg .= '<line x1="' . $x0 . '" x2="' . $x1 . '" y1="' . $y . '" y2="' . $y . '" stroke="#e1efee"/>';
        $svg .= '<text x="' . ($x0 - 6) . '" y="' . ($y + 3) . '" text-anchor="end" font-size="10" fill="#6e7a79">' . h(short_peso($val)) . '</text>';
    }
    $i = 0;
    foreach ($points as $lbl => $v) {
        $bh = ($v / $top) * ($y1 - $y0);
        $x  = $x0 + $slot * $i + ($slot - $barW) / 2;
        if ($v > 0) {
            $svg .= '<rect x="' . round($x, 1) . '" y="' . round($y1 - $bh, 1) . '" width="' . round($barW, 1) . '" height="' . round($bh, 1) . '" rx="3" fill="#55bcb8"><title>' . h($lbl . ": " . peso($v)) . '</title></rect>';
        }
        if ($i % $step === 0) {
            $svg .= '<text x="' . round($x + $barW / 2, 1) . '" y="217" text-anchor="middle" font-size="10" fill="#6e7a79">' . h($lbl) . '</text>';
        }
        $i++;
    }
    return $svg . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reports</title>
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
  .stat .value { font-size: 22px; font-weight: 700; margin: 4px 0 6px; }
  .stat .icon { position: absolute; right: 16px; top: 16px; width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; font-size: 15px; }

  .row { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; margin-bottom: 16px; }

  /* ===== PAGE ADDITIONS (same colours, only new parts) ===== */
  .filters { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; align-items: center; }
  .filters input { height: 34px; border: 1px solid var(--border); background: #fff; border-radius: 8px; padding: 0 10px; font: inherit; color: var(--text); }
  input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
  .btn.ghost { background: var(--soft); color: var(--accent-text); }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-size: 11px; color: var(--muted); font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  td { padding: 10px; border-bottom: 1px solid var(--border); vertical-align: top; }
  td small { display: block; color: var(--muted); font-size: 11px; }
  tr.total td { font-weight: 700; border-bottom: 0; }
  .num { text-align: right; white-space: nowrap; }
  th.num { text-align: right; }
  .empty { text-align: center; color: var(--muted); padding: 22px 0; }
  .row3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; margin-bottom: 16px; }
  .period { color: var(--muted); font-size: 12px; margin: -8px 0 14px; }
  .note { background: #fdf0d5; color: #b7791f; padding: 8px 12px; border-radius: 10px; margin-bottom: 14px; font-weight: 600; }

  .pill { font-size: 11px; padding: 3px 9px; border-radius: 10px; white-space: nowrap; background: var(--soft); color: var(--accent-text); }
  .pill.fast, .pill.completed { background: #dcf5e5; color: var(--green); }
  .pill.slow, .pill.low, .pill.pending { background: #fdf0d5; color: #b7791f; }
  .pill.out, .pill.cancelled { background: #fde8e8; color: #c0392b; }
  .pill.confirmed { background: #d9f2ef; color: var(--teal); }
  .pill.in_production { background: #ece9fd; color: #6a5bd8; }

  @media (max-width: 1000px) { .row3 { grid-template-columns: 1fr; } }
  @media print { .sidebar, .topbar, .filters { display: none; } body { background: #fff; } .content { padding: 0; } }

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
  <a href="dashboard.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>Dashboard</a>

  <div class="group">STORE</div>
  <a href="inventory.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>Inventory</a>
  <a href="sales.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>Sales (Store)</a>

  <div class="group">CLIENT ORDERS</div>
  <a href="client_orders.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>Client Orders</a>
  <a href="order_catalog.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>Order Catalog</a>

  <div class="group">MANAGEMENT</div>
  <a href="users.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>Users</a>
  <a href="reports.php" class="active"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>Reports</a>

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

  <div class="content">
    <h1>Reports</h1>
    <p class="welcome">Sales, stock and client order summaries for the dates you choose.</p>

    <form class="filters" method="get">
      <input type="date" name="from" value="<?= h($from) ?>" aria-label="From"> <input type="date" name="to" value="<?= h($to) ?>" aria-label="To">
      <button class="btn ghost" type="submit">Generate</button>
      <button class="btn" type="button" onclick="window.print()">Print</button>
    </form>

    <p class="period">Report for <b><?= h(date("M j, Y", strtotime($from))) ?></b> to <b><?= h(date("M j, Y", strtotime($to))) ?></b> (<?= $days ?> day<?= $days === 1 ? "" : "s" ?>)</p>
    <?php if ($note): ?><div class="note"><?= h($note) ?></div><?php endif; ?>

    <div class="stats">
      <div class="card stat"><small>Store Sales</small><div class="value"><?= peso($sales["revenue"]) ?></div><span class="icon" style="background:var(--soft)">💰</span></div>
      <div class="card stat"><small>Client Order Payments</small><div class="value"><?= peso($orderPayments) ?></div><span class="icon" style="background:#d9f2ef">💳</span></div>
      <div class="card stat"><small>Items Sold</small><div class="value"><?= $unitsSold ?></div><span class="icon" style="background:#dcf5e5">📦</span></div>
      <div class="card stat"><small>Voided Sales</small><div class="value"><?= (int)$sales["voided"] ?></div><span class="icon" style="background:#fde8e8">🚫</span></div>
    </div>

    <div class="row">
      <div class="card">
        <h3>Sales by <?= $byMonth ? "Month" : "Day" ?></h3><p class="sub">Store sales total per <?= $byMonth ? "month" : "day" ?> (voided sales not counted)</p>
        <?= sales_chart($points) ?>
      </div>

      <div class="card">
        <h3>Top Selling Items</h3><p class="sub">Most units sold</p>
        <div class="table-wrap"><table>
          <thead><tr><th>Item</th><th class="num">Sold</th></tr></thead>
          <tbody>
            <?php foreach ($top as $r): ?>
              <tr><td><?= h($r["name"]) ?><small><?= h(variant_label($r)) ?></small></td><td class="num"><b><?= (int)$r["sold"] ?></b></td></tr>
            <?php endforeach; ?>
            <?php if (!$top): ?><tr><td colspan="2" class="empty">No sales yet.</td></tr><?php endif; ?>
          </tbody>
        </table></div>
      </div>
    </div>

    <div class="row3">
      <div class="card">
        <h3>Fast and Slow Moving</h3><p class="sub">From the rate of sale (fast: <?= h(FAST_PER_DAY) ?>+ a day, slow: under <?= h(SLOW_PER_DAY) ?> a day)</p>
        <div class="table-wrap"><table>
          <thead><tr><th>Item</th><th class="num">Sold / day</th><th>Movement</th></tr></thead>
          <tbody>
            <?php foreach ($fast as $r): ?>
              <tr><td><?= h($r["name"]) ?><small><?= h(variant_label($r)) ?></small></td><td class="num"><?= number_format($r["per_day"], 2) ?></td><td><span class="pill fast">Fast</span></td></tr>
            <?php endforeach; ?>
            <?php foreach ($slow as $r): ?>
              <tr><td><?= h($r["name"]) ?><small><?= h(variant_label($r)) ?> · <?= (int)$r["stock_quantity"] ?> in stock</small></td><td class="num"><?= number_format($r["per_day"], 2) ?></td><td><span class="pill slow">Slow</span></td></tr>
            <?php endforeach; ?>
            <?php if (!$fast && !$slow): ?><tr><td colspan="3" class="empty">No sales yet.</td></tr><?php endif; ?>
          </tbody>
        </table></div>
      </div>

      <div class="card">
        <h3>Low and Out of Stock</h3><p class="sub">Items to restock (as of now)</p>
        <div class="table-wrap"><table>
          <thead><tr><th>Item</th><th class="num">Stock</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($lowStock as $r): $out = (int)$r["stock_quantity"] <= 0; ?>
              <tr>
                <td><?= h($r["name"]) ?><small><?= h(variant_label($r)) ?></small></td>
                <td class="num"><?= (int)$r["stock_quantity"] ?></td>
                <td><span class="pill <?= $out ? "out" : "low" ?>"><?= $out ? "Out of stock" : "Low" ?></span></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$lowStock): ?><tr><td colspan="3" class="empty">Nothing to restock.</td></tr><?php endif; ?>
          </tbody>
        </table></div>
      </div>

      <div class="card">
        <h3>Sales by Staff</h3><p class="sub">Who recorded the sales</p>
        <div class="table-wrap"><table>
          <thead><tr><th>Name</th><th class="num">Sales</th><th class="num">Total</th></tr></thead>
          <tbody>
            <?php foreach ($byStaff as $r): ?>
              <tr><td><?= h($r["name"]) ?></td><td class="num"><?= (int)$r["n"] ?></td><td class="num"><?= peso($r["total"]) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$byStaff): ?><tr><td colspan="3" class="empty">No sales yet.</td></tr><?php endif; ?>
          </tbody>
        </table></div>
      </div>
    </div>

    <div class="card">
      <h3>Client Orders by Status</h3><p class="sub">How many orders placed in these dates are at each stage</p>
      <div class="table-wrap"><table>
        <thead><tr><th>Status</th><th class="num">Orders</th><th class="num">Total value</th></tr></thead>
        <tbody>
          <?php foreach ($orderRows as $r): ?>
            <tr><td><span class="pill <?= h($r["status"]) ?>"><?= h(label($r["status"])) ?></span></td><td class="num"><?= $r["n"] ?></td><td class="num"><?= peso($r["total"]) ?></td></tr>
          <?php endforeach; ?>
          <?php if ($orderRows): ?>
            <tr class="total"><td>Total</td><td class="num"><?= $orderCount ?></td><td class="num"><?= peso($orderValue) ?></td></tr>
          <?php else: ?>
            <tr><td colspan="3" class="empty">No client orders yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</div>

</body>
</html>