<?php
// Client Orders - connected to the abn88_db database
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

// ----- small helpers used by the page -----
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function peso($v) { return "₱" . number_format((float)$v, 2); }
function label($v) { return ucwords(str_replace("_", " ", (string)$v)); }
function show_date($d) { return $d ? date("M j, Y", strtotime($d)) : "-"; }

// which status an order may move to next
$STATUS_FLOW = [
    "pending"          => ["confirmed", "cancelled"],
    "confirmed"        => ["in_production", "cancelled"],
    "in_production"    => ["ready_for_pickup", "cancelled"],
    "ready_for_pickup" => ["completed", "cancelled"],
    "completed"        => [],
    "cancelled"        => [],
];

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

function go_back($type, $msg, $orderId = 0) {
    $_SESSION["flash"] = [$type, $msg];
    $url = strtok($_SERVER["REQUEST_URI"], "#");
    if ($orderId > 0) $url .= "#order-" . $orderId;
    header("Location: " . $url);
    exit;
}

// =====================================================================
//  POST: change an order's status  /  record a payment
// =====================================================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], (string)($_POST["csrf"] ?? ""))) {
        go_back("err", "Session expired. Please try again.");
    }
    if ($meId <= 0) go_back("err", "Could not tell who is logged in. Please log in again.");

    $action  = $_POST["action"] ?? "";
    $orderId = (int)($_POST["order_id"] ?? 0);
    if ($orderId <= 0) go_back("err", "Order not found.");

    // ---------- CHANGE STATUS ----------
    if ($action === "status") {
        $new     = $_POST["new_status"] ?? "";
        $remarks = mb_substr(trim($_POST["remarks"] ?? ""), 0, 255);
        $remarks = $remarks === "" ? null : $remarks;

        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT order_no, status FROM orders WHERE order_id = ? FOR UPDATE");
            $st->execute([$orderId]);
            $o = $st->fetch();
            if (!$o) throw new RuntimeException("Order not found.");
            if (!in_array($new, $STATUS_FLOW[$o["status"]] ?? [], true)) {
                throw new RuntimeException("This order cannot move from " . label($o["status"]) . " to " . label($new) . ".");
            }
            if ($new === "cancelled" && $remarks === null) {
                throw new RuntimeException("Please write a reason (remarks) to cancel an order.");
            }

            $pdo->prepare("UPDATE orders SET status = ? WHERE order_id = ?")->execute([$new, $orderId]);
            $pdo->prepare(
                "INSERT INTO order_status_history (order_id, old_status, new_status, changed_by, remarks)
                 VALUES (?, ?, ?, ?, ?)"
            )->execute([$orderId, $o["status"], $new, $meId, $remarks]);

            $pdo->commit();
            go_back("ok", "Order " . $o["order_no"] . " is now " . label($new) . ".", $orderId);
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            go_back("err", $e->getMessage(), $orderId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            go_back("err", "Could not change the status. Please try again.", $orderId);
        }
    }

    // ---------- RECORD A PAYMENT ----------
    if ($action === "payment") {
        $amount = round((float)($_POST["amount"] ?? 0), 2);
        $method = $_POST["method"] ?? "cash";
        if (!in_array($method, ["cash", "gcash", "bank_transfer", "other"], true)) $method = "cash";
        $ref = mb_substr(trim($_POST["reference_no"] ?? ""), 0, 100);
        $ref = $ref === "" ? null : $ref;

        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT order_no, status, total_amount FROM orders WHERE order_id = ? FOR UPDATE");
            $st->execute([$orderId]);
            $o = $st->fetch();
            if (!$o) throw new RuntimeException("Order not found.");
            if ($o["status"] === "cancelled") throw new RuntimeException("A cancelled order cannot receive payments.");
            if ($amount <= 0) throw new RuntimeException("Enter a payment amount.");

            $st = $pdo->prepare("SELECT COALESCE(SUM(amount), 0), COUNT(*) FROM payments WHERE order_id = ?");
            $st->execute([$orderId]);
            [$paidBefore, $countBefore] = $st->fetch(PDO::FETCH_NUM);
            $balance = round((float)$o["total_amount"] - (float)$paidBefore, 2);

            if ($balance <= 0) throw new RuntimeException("This order is already fully paid.");
            if ($amount > $balance + 0.001) throw new RuntimeException("Amount is more than the balance of " . peso($balance) . ".");

            $type = $amount >= $balance - 0.001 ? "full" : ((int)$countBefore === 0 ? "downpayment" : "partial");
            $pdo->prepare(
                "INSERT INTO payments (order_id, amount, method, reference_no, payment_type, received_by)
                 VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([$orderId, $amount, $method, $ref, $type, $meId]);

            $paidNow = round((float)$paidBefore + $amount, 2);
            $payStatus = $paidNow >= (float)$o["total_amount"] - 0.001 ? "paid" : "partial";
            $pdo->prepare("UPDATE orders SET payment_status = ? WHERE order_id = ?")->execute([$payStatus, $orderId]);

            $pdo->commit();
            go_back("ok", "Payment of " . peso($amount) . " saved for " . $o["order_no"] . ".", $orderId);
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            go_back("err", $e->getMessage(), $orderId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            go_back("err", "Could not save the payment. Please try again.", $orderId);
        }
    }

    go_back("err", "Unknown action.");
}

// =====================================================================
//  GET: filters, stats, orders and their details
// =====================================================================
$isDate = function ($d) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1; };

$fFrom = $_GET["from"] ?? "";
$fTo   = $_GET["to"]   ?? "";
if (!$isDate($fFrom)) $fFrom = "";
if (!$isDate($fTo))   $fTo   = "";

$fStatus = $_GET["status"] ?? "";
if (!isset($STATUS_FLOW[$fStatus])) $fStatus = "";
$fPay = $_GET["payment"] ?? "";
if (!in_array($fPay, ["unpaid", "partial", "paid"], true)) $fPay = "";
$q = trim($_GET["q"] ?? "");

// ----- the 4 stat cards (all orders, not affected by the filters) -----
$weekStart = date("Y-m-d", strtotime("monday this week"));
$weekEnd   = date("Y-m-d", strtotime("sunday this week"));
$st = $pdo->prepare(
    "SELECT
        SUM(status = 'pending') AS pending,
        SUM(payment_status IN ('unpaid','partial') AND status <> 'cancelled') AS unpaid,
        SUM(pickup_date BETWEEN ? AND ? AND status <> 'cancelled') AS pickups,
        SUM(status = 'completed') AS done
     FROM orders"
);
$st->execute([$weekStart, $weekEnd]);
$s = $st->fetch();
$stats = [
    "pending" => (int)$s["pending"],
    "unpaid"  => (int)$s["unpaid"],
    "pickups" => (int)$s["pickups"],
    "done"    => (int)$s["done"],
];

// ----- the orders table (latest 100) -----
$where = "1=1";
$params = [];
if ($fFrom !== "") { $where .= " AND o.event_date >= ?"; $params[] = $fFrom; }
if ($fTo   !== "") { $where .= " AND o.event_date <= ?"; $params[] = $fTo; }
if ($fStatus !== "") { $where .= " AND o.status = ?"; $params[] = $fStatus; }
if ($fPay    !== "") { $where .= " AND o.payment_status = ?"; $params[] = $fPay; }
if ($q !== "") {
    $where .= " AND (o.order_no LIKE ? OR o.event_type LIKE ? OR o.customer_name LIKE ?
                     OR CONCAT(c.first_name, ' ', c.last_name) LIKE ?)";
    $like = "%$q%";
    array_push($params, $like, $like, $like, $like);
}

$st = $pdo->prepare(
    "SELECT o.*,
            COALESCE(NULLIF(TRIM(CONCAT(c.first_name, ' ', c.last_name)), ''), o.customer_name, 'Walk-in') AS client_name,
            COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.order_id = o.order_id), 0) AS paid
     FROM orders o
     LEFT JOIN users c ON c.user_id = o.client_id
     WHERE $where
     ORDER BY o.created_at DESC, o.order_id DESC
     LIMIT 100"
);
$st->execute($params);
$orders = $st->fetchAll();

// ----- details of each order: items, options, payments, status history -----
$itemsByOrder = $optionsByItem = $paymentsByOrder = $historyByOrder = [];
if ($orders) {
    $ids = array_column($orders, "order_id");
    $in  = implode(",", array_fill(0, count($ids), "?"));

    $st = $pdo->prepare(
        "SELECT oi.*, oc.name, oc.item_type
         FROM order_items oi
         JOIN order_catalog oc ON oc.catalog_id = oi.catalog_id
         WHERE oi.order_id IN ($in)
         ORDER BY oi.order_item_id"
    );
    $st->execute($ids);
    $itemIds = [];
    foreach ($st->fetchAll() as $it) {
        $itemsByOrder[$it["order_id"]][] = $it;
        $itemIds[] = $it["order_item_id"];
    }

    if ($itemIds) {
        $inItems = implode(",", array_fill(0, count($itemIds), "?"));
        $st = $pdo->prepare("SELECT * FROM order_item_options WHERE order_item_id IN ($inItems) ORDER BY item_option_id");
        $st->execute($itemIds);
        foreach ($st->fetchAll() as $op) $optionsByItem[$op["order_item_id"]][] = $op;
    }

    $st = $pdo->prepare(
        "SELECT p.*, CONCAT(u.first_name, ' ', u.last_name) AS receiver
         FROM payments p LEFT JOIN users u ON u.user_id = p.received_by
         WHERE p.order_id IN ($in)
         ORDER BY p.paid_at, p.payment_id"
    );
    $st->execute($ids);
    foreach ($st->fetchAll() as $pay) $paymentsByOrder[$pay["order_id"]][] = $pay;

    $st = $pdo->prepare(
        "SELECT hs.*, CONCAT(u.first_name, ' ', u.last_name) AS changer
         FROM order_status_history hs JOIN users u ON u.user_id = hs.changed_by
         WHERE hs.order_id IN ($in)
         ORDER BY hs.changed_at DESC, hs.history_id DESC"
    );
    $st->execute($ids);
    foreach ($st->fetchAll() as $hs) $historyByOrder[$hs["order_id"]][] = $hs;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Client Orders</title>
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

  /* ===== PAGE ADDITIONS (same colours, only new parts) ===== */
  .filters { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; align-items: center; }
  .filters input, .filters select, .form input, .form select, .form textarea { height: 34px; border: 1px solid var(--border); background: #fff; border-radius: 8px; padding: 0 10px; font: inherit; color: var(--text); }
  .form textarea { height: 64px; padding: 8px 10px; resize: vertical; }
  .filters input[type="search"] { flex: 1; min-width: 140px; }
  input:focus, select:focus, textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
  .btn.ghost { background: var(--soft); color: var(--accent-text); }
  .btn.small { height: 28px; padding: 0 10px; font-size: 12px; }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-size: 11px; color: var(--muted); font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  td { padding: 10px; border-bottom: 1px solid var(--border); vertical-align: top; }
  .num { text-align: right; white-space: nowrap; }
  th.num { text-align: right; }
  .empty { text-align: center; color: var(--muted); padding: 22px 0; }
  .row3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; }
  .mini { margin: 0 0 8px; font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .4px; }
  .form { display: grid; gap: 10px; }
  .form label { font-size: 12px; font-weight: 600; margin-bottom: -4px; }
  .form input, .form select, .form textarea { width: 100%; }
  .two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
  .two > div { display: grid; gap: 4px; }

  /* order status pills */
  .pill { font-size: 11px; padding: 3px 9px; border-radius: 10px; white-space: nowrap; background: var(--soft); color: var(--accent-text); }
  .pill.pending, .pill.partial { background: #fdf0d5; color: #b7791f; }
  .pill.confirmed { background: #d9f2ef; color: var(--teal); }
  .pill.in_production { background: #ece9fd; color: #6a5bd8; }
  .pill.ready_for_pickup { background: var(--soft); color: var(--accent-text); }
  .pill.completed, .pill.paid { background: #dcf5e5; color: var(--green); }
  .pill.cancelled, .pill.unpaid { background: #fde8e8; color: #c0392b; }

  /* order details row */
  tr.detail { display: none; }
  tr.detail.open { display: table-row; }
  tr.detail > td { background: var(--page-bg); padding: 16px; }
  .box { background: var(--card-bg); border: 1px solid var(--border); border-radius: 10px; padding: 12px; }
  .list-line { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; border-top: 1px solid var(--border); }
  .list-line:first-of-type { border-top: 0; }
  .list-line small, .muted { display: block; color: var(--muted); font-size: 11px; }
  .gap { display: grid; gap: 12px; align-content: start; }
  .flash { padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
  .flash.ok  { background: #dcf5e5; color: var(--green); }
  .flash.err { background: #fde8e8; color: #c0392b; }

  @media (max-width: 1000px) { .row3 { grid-template-columns: 1fr; } }
  @media print { .sidebar, .topbar, .filters { display: none; } body { background: #fff; } }

  /* ===== SMALL SCREENS ===== */
  @media (max-width: 1000px) { .stats { grid-template-columns: 1fr 1fr; } }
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
  <a href="client_orders.php" class="active"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>Client Orders</a>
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

  <div class="content">
    <h1>Client Orders</h1>
    <p class="welcome">Custom orders placed by clients: souvenirs, tarpaulins and invitations.</p>

    <?php if ($flash): ?>
      <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif; ?>

    <!-- ===== STAT CARDS ===== -->
    <div class="stats">
      <div class="card stat"><small>Pending Orders</small><div class="value"><?= $stats["pending"] ?></div><span class="icon" style="background:#fdf0d5">⏳</span></div>
      <div class="card stat"><small>Unpaid / Partial</small><div class="value"><?= $stats["unpaid"] ?></div><span class="icon" style="background:#fde8e8">💳</span></div>
      <div class="card stat"><small>Pickups This Week</small><div class="value"><?= $stats["pickups"] ?></div><span class="icon" style="background:#d9f2ef">📅</span></div>
      <div class="card stat"><small>Completed</small><div class="value"><?= $stats["done"] ?></div><span class="icon" style="background:#dcf5e5">✅</span></div>
    </div>

    <div class="card">
      <h3>Orders</h3><p class="sub">Open an order to see its items, chosen options, payments and status history · latest 100</p>

      <form class="filters" method="get">
        <input type="date" name="from" value="<?= h($fFrom) ?>" aria-label="Event date from">
        <input type="date" name="to" value="<?= h($fTo) ?>" aria-label="Event date to">
        <select name="status">
          <option value="">All status</option>
          <?php foreach (array_keys($STATUS_FLOW) as $s): ?>
            <option value="<?= h($s) ?>" <?= $fStatus === $s ? "selected" : "" ?>><?= h(label($s)) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="payment">
          <option value="">All payments</option>
          <option value="unpaid"  <?= $fPay === "unpaid"  ? "selected" : "" ?>>Unpaid</option>
          <option value="partial" <?= $fPay === "partial" ? "selected" : "" ?>>Partial</option>
          <option value="paid"    <?= $fPay === "paid"    ? "selected" : "" ?>>Paid</option>
        </select>
        <input type="search" name="q" value="<?= h($q) ?>" placeholder="Order no, client or event type...">
        <button class="btn ghost" type="submit">Filter</button>
      </form>

      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>Order No</th><th>Client</th><th>Event</th><th>Event date</th><th>Pickup date</th><th class="num">Total</th><th>Payment</th><th>Status</th><th></th></tr>
          </thead>
          <tbody>
            <?php foreach ($orders as $o):
              $oid     = (int)$o["order_id"];
              $balance = max(0, round((float)$o["total_amount"] - (float)$o["paid"], 2));
              $next    = $STATUS_FLOW[$o["status"]] ?? [];
            ?>
              <tr>
                <td><b><?= h($o["order_no"]) ?></b><small class="muted"><?= h(label($o["order_source"])) ?></small></td>
                <td><?= h($o["client_name"]) ?></td>
                <td><?= h($o["event_type"] ?: "-") ?></td>
                <td><?= h(show_date($o["event_date"])) ?></td>
                <td><?= h(show_date($o["pickup_date"])) ?></td>
                <td class="num"><?= peso($o["total_amount"]) ?></td>
                <td><span class="pill <?= h($o["payment_status"]) ?>"><?= h(label($o["payment_status"])) ?></span></td>
                <td><span class="pill <?= h($o["status"]) ?>"><?= h(label($o["status"])) ?></span></td>
                <td><button type="button" class="btn ghost small toggle" data-target="order-<?= $oid ?>">Open</button></td>
              </tr>

              <!-- details of this order -->
              <tr class="detail" id="order-<?= $oid ?>">
                <td colspan="9">
                  <div class="row3">

                    <!-- items and chosen options -->
                    <div class="box">
                      <p class="mini">Items</p>
                      <?php foreach ($itemsByOrder[$oid] ?? [] as $it): ?>
                        <div class="list-line">
                          <span>
                            <?= (int)$it["quantity"] ?> × <?= h($it["name"]) ?>
                            <small><?= h(label($it["item_type"])) ?> · <?= peso($it["unit_price"]) ?> each</small>
                            <?php foreach ($optionsByItem[$it["order_item_id"]] ?? [] as $op): ?>
                              <small><?= h($op["option_name"]) ?>: <?= h($op["option_value"]) ?><?= (float)$op["price_adjustment"] != 0 ? " (" . peso($op["price_adjustment"]) . ")" : "" ?></small>
                            <?php endforeach; ?>
                            <?php if ($it["custom_text"]): ?><small>Text: <?= h($it["custom_text"]) ?></small><?php endif; ?>
                            <?php if ($it["design_notes"]): ?><small>Design notes: <?= h($it["design_notes"]) ?></small><?php endif; ?>
                            <?php if ($it["design_file"]): ?><small>Design file: <?= h($it["design_file"]) ?></small><?php endif; ?>
                          </span>
                          <b><?= peso($it["subtotal"]) ?></b>
                        </div>
                      <?php endforeach; ?>
                      <?php if (empty($itemsByOrder[$oid])): ?><div class="muted">No items.</div><?php endif; ?>
                      <?php if ($o["notes"]): ?><p class="muted" style="margin-top:10px">Notes: <?= h($o["notes"]) ?></p><?php endif; ?>
                    </div>

                    <!-- payments -->
                    <div class="gap">
                      <div class="box">
                        <p class="mini">Payments</p>
                        <?php foreach ($paymentsByOrder[$oid] ?? [] as $pay): ?>
                          <div class="list-line">
                            <span>
                              <?= h(label($pay["payment_type"])) ?> · <?= h(label($pay["method"])) ?>
                              <small><?= h(date("M j, g:i A", strtotime($pay["paid_at"]))) ?><?= $pay["receiver"] ? " · " . h($pay["receiver"]) : "" ?><?= $pay["reference_no"] ? " · Ref " . h($pay["reference_no"]) : "" ?></small>
                            </span>
                            <b><?= peso($pay["amount"]) ?></b>
                          </div>
                        <?php endforeach; ?>
                        <?php if (empty($paymentsByOrder[$oid])): ?><div class="muted">No payments yet.</div><?php endif; ?>
                        <div class="list-line"><span>Paid</span><b><?= peso($o["paid"]) ?></b></div>
                        <div class="list-line"><span>Balance</span><b><?= peso($balance) ?></b></div>
                      </div>

                      <?php if ($balance > 0 && $o["status"] !== "cancelled"): ?>
                      <form class="form box" method="post">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
                        <input type="hidden" name="action" value="payment">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <p class="mini">Record payment</p>
                        <div class="two">
                          <div><label>Amount</label><input type="number" name="amount" min="0.01" max="<?= h($balance) ?>" step="0.01" value="<?= h($balance) ?>" required></div>
                          <div><label>Method</label>
                            <select name="method">
                              <option value="cash">Cash</option>
                              <option value="gcash">GCash</option>
                              <option value="bank_transfer">Bank transfer</option>
                              <option value="other">Other</option>
                            </select></div>
                        </div>
                        <label>Reference no (optional)</label>
                        <input type="text" name="reference_no" maxlength="100">
                        <button class="btn small" type="submit">Save payment</button>
                      </form>
                      <?php endif; ?>
                    </div>

                    <!-- status history and change -->
                    <div class="gap">
                      <div class="box">
                        <p class="mini">Status history</p>
                        <?php foreach ($historyByOrder[$oid] ?? [] as $hs): ?>
                          <div class="list-line">
                            <span>
                              <?= $hs["old_status"] ? h(label($hs["old_status"])) . " → " : "" ?><b><?= h(label($hs["new_status"])) ?></b>
                              <small><?= h($hs["changer"]) ?><?= $hs["remarks"] ? " · " . h($hs["remarks"]) : "" ?></small>
                            </span>
                            <small><?= h(date("M j, g:i A", strtotime($hs["changed_at"]))) ?></small>
                          </div>
                        <?php endforeach; ?>
                        <?php if (empty($historyByOrder[$oid])): ?><div class="muted">No status changes yet.</div><?php endif; ?>
                      </div>

                      <?php if ($next): ?>
                      <form class="form box" method="post">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
                        <input type="hidden" name="action" value="status">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <p class="mini">Change status</p>
                        <select name="new_status">
                          <?php foreach ($next as $n): ?>
                            <option value="<?= h($n) ?>"><?= h(label($n)) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <label>Remarks (required to cancel)</label>
                        <textarea name="remarks" maxlength="255"></textarea>
                        <button class="btn small" type="submit">Update status</button>
                      </form>
                      <?php endif; ?>
                    </div>

                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$orders): ?>
              <tr><td colspan="9" class="empty">No client orders found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
  // ===== open / close the details row of an order =====
  function toggleOrder(id, forceOpen) {
    var row = document.getElementById(id);
    if (!row) return;
    var open = forceOpen === true ? true : !row.classList.contains("open");
    row.classList.toggle("open", open);
    var btn = document.querySelector('.toggle[data-target="' + id + '"]');
    if (btn) btn.textContent = open ? "Close" : "Open";
  }
  document.querySelectorAll(".toggle").forEach(function (b) {
    b.addEventListener("click", function () { toggleOrder(b.dataset.target); });
  });
  // after saving, the page comes back with #order-ID: open that order again
  if (location.hash.indexOf("#order-") === 0) toggleOrder(location.hash.slice(1), true);
</script>

</body>
</html>