<?php
// Inventory - connected to the abn88_db database (this page connects by itself)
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
$pdo->exec("SET time_zone = '+08:00'");   // so dates match Philippine time

// ===== small helpers =====
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION["csrf"])) $_SESSION["csrf"] = bin2hex(random_bytes(16));
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function peso($v) { return "₱" . number_format((float)$v, 2); }
function flash($type, $text) { $_SESSION["flash"] = [$type, $text]; header("Location: inventory.php"); exit; }
function variant_label($r) {
    $parts = array_filter([$r["color"], $r["size"], $r["specification"]], function ($x) { return $x !== "" && $x !== null; });
    return $parts ? implode(" · ", $parts) : "Standard";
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

// ===== shop settings for the low-stock rule (table: shop_settings) =====
// The table is not in the original database dump, so the page creates it if it is missing.
try {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS shop_settings (
            setting_key   VARCHAR(50)  NOT NULL PRIMARY KEY,
            setting_value VARCHAR(255) NOT NULL
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
} catch (PDOException $e) { /* no permission to create it: the defaults below are used */ }

$buffer = 7;    // buffer days: how many days of stock the shop wants to keep
$window = 30;   // look-back days used to measure the rate of sale
try {
    foreach ($pdo->query("SELECT setting_key, setting_value FROM shop_settings") as $st) {
        if ($st["setting_key"] === "buffer_days")        $buffer = max(1, (int)$st["setting_value"]);
        if ($st["setting_key"] === "sales_window_days")  $window = max(7, (int)$st["setting_value"]);
    }
} catch (PDOException $e) { /* table not available: the defaults above are used */ }

// ===== actions =====
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], (string)($_POST["csrf"] ?? ""))) flash("err", "Invalid request. Please try again.");
    $action = $_POST["action"] ?? "";
    $me = $meId;
    if ($me <= 0) flash("err", "Could not tell who is logged in. Please log in again.");

    // --- 0. Low-stock rule (buffer days + look-back window) ---
    if ($action === "settings") {
        $b = (int)($_POST["buffer_days"] ?? 0);
        $w = (int)($_POST["window_days"] ?? 0);
        if ($b < 1 || $b > 90)  flash("err", "Buffer days must be between 1 and 90.");
        if ($w < 7 || $w > 180) flash("err", "Look-back must be between 7 and 180 days.");
        try {
            $st = $pdo->prepare("INSERT INTO shop_settings (setting_key, setting_value) VALUES (?, ?)
                                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            $st->execute(["buffer_days", $b]);
            $st->execute(["sales_window_days", $w]);
        } catch (PDOException $e) {
            flash("err", "Could not save the rule. The shop_settings table is missing and could not be created.");
        }
        flash("ok", "Low-stock rule saved.");
    }

    // --- 1. Stock in / stock out / adjustment (logged in stock_movements) ---
    if ($action === "move") {
        $vid  = (int)($_POST["variant_id"] ?? 0);
        $type = $_POST["movement_type"] ?? "";
        $qty  = (int)($_POST["quantity"] ?? -1);
        $supplier = trim($_POST["supplier"] ?? "");
        $remarks  = trim($_POST["remarks"] ?? "");

        if (!in_array($type, ["stock_in", "stock_out", "adjustment"], true)) flash("err", "Please choose a movement type.");
        if ($type !== "adjustment" && $qty < 1) flash("err", "Enter a quantity of 1 or more.");
        if ($type === "adjustment" && $qty < 0) flash("err", "Counted quantity can't be negative.");

        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare("SELECT stock_quantity FROM product_variants WHERE variant_id = ? FOR UPDATE");
            $s->execute([$vid]);
            $before = $s->fetchColumn();
            if ($before === false) { $pdo->rollBack(); flash("err", "Item not found."); }
            $before = (int)$before;

            if ($type === "stock_in")       $after = $before + $qty;
            elseif ($type === "stock_out")  $after = $before - $qty;
            else                            $after = $qty;                 // adjustment = the counted quantity

            if ($after < 0)       { $pdo->rollBack(); flash("err", "Not enough stock. Only $before in stock."); }
            if ($after === $before) { $pdo->rollBack(); flash("err", "That is the same as the current stock. Nothing changed."); }

            $pdo->prepare("UPDATE product_variants SET stock_quantity = ? WHERE variant_id = ?")->execute([$after, $vid]);
            $pdo->prepare(
                "INSERT INTO stock_movements (variant_id, user_id, movement_type, quantity, quantity_before, quantity_after, sale_id, supplier, remarks)
                 VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?)"
            )->execute([$vid, $me, $type, abs($after - $before), $before, $after, $supplier !== "" ? $supplier : null, $remarks !== "" ? $remarks : null]);
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash("err", "Could not save the stock change.");
        }
        flash("ok", "Stock updated.");
    }

    // --- 2. New product (with its first variant) ---
    if ($action === "product") {
        $cat   = trim($_POST["category"] ?? "");
        $sku   = trim($_POST["sku"] ?? "");
        $name  = trim($_POST["name"] ?? "");
        $unit  = trim($_POST["unit"] ?? "") ?: "pc";
        $cost  = max(0, (float)($_POST["cost_price"] ?? 0));
        $sell  = max(0, (float)($_POST["selling_price"] ?? 0));
        $color = trim($_POST["color"] ?? "");
        $size  = trim($_POST["size"] ?? "");
        $spec  = trim($_POST["specification"] ?? "");
        $stock = max(0, (int)($_POST["stock"] ?? 0));
        $thr   = max(0, (int)($_POST["threshold"] ?? 5));

        if ($cat === "" || $sku === "" || $name === "") flash("err", "Category, SKU and name are required.");

        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare("SELECT category_id FROM categories WHERE name = ?");
            $s->execute([$cat]);
            $cid = $s->fetchColumn();
            if (!$cid) {                                              // new category is created on the fly
                $pdo->prepare("INSERT INTO categories (name) VALUES (?)")->execute([$cat]);
                $cid = $pdo->lastInsertId();
            }
            $pdo->prepare(
                "INSERT INTO products (category_id, sku, name, unit, cost_price, selling_price, is_active, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, 1, ?)"
            )->execute([$cid, $sku, $name, $unit, $cost, $sell, $me]);
            $pid = $pdo->lastInsertId();

            $pdo->prepare(
                "INSERT INTO product_variants (product_id, sku, color, size, specification, selling_price, stock_quantity, low_stock_threshold, is_active)
                 VALUES (?, ?, ?, ?, ?, NULL, ?, ?, 1)"
            )->execute([$pid, $sku . "-01", $color, $size, $spec, $stock, $thr]);
            $vid = $pdo->lastInsertId();

            if ($stock > 0) {
                $pdo->prepare(
                    "INSERT INTO stock_movements (variant_id, user_id, movement_type, quantity, quantity_before, quantity_after, remarks)
                     VALUES (?, ?, 'stock_in', ?, 0, ?, 'Opening stock')"
                )->execute([$vid, $me, $stock, $stock]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash("err", $e->getCode() == 23000 ? "That SKU is already used by another product." : "Could not save the product.");
        }
        flash("ok", "Product added.");
    }

    // --- 3. New variant for an existing product ---
    if ($action === "variant") {
        $pid   = (int)($_POST["product_id"] ?? 0);
        $color = trim($_POST["color"] ?? "");
        $size  = trim($_POST["size"] ?? "");
        $spec  = trim($_POST["specification"] ?? "");
        $price = ($_POST["selling_price"] ?? "") !== "" ? max(0, (float)$_POST["selling_price"]) : null;   // blank = use product price
        $stock = max(0, (int)($_POST["stock"] ?? 0));
        $thr   = max(0, (int)($_POST["threshold"] ?? 5));

        $s = $pdo->prepare("SELECT sku FROM products WHERE product_id = ?");
        $s->execute([$pid]);
        $psku = $s->fetchColumn();
        if ($psku === false) flash("err", "Please choose a product.");

        try {
            $pdo->beginTransaction();
            $n = $pdo->prepare("SELECT COUNT(*) FROM product_variants WHERE product_id = ?");
            $n->execute([$pid]);
            $vsku = sprintf("%s-%02d", $psku, (int)$n->fetchColumn() + 1);

            $pdo->prepare(
                "INSERT INTO product_variants (product_id, sku, color, size, specification, selling_price, stock_quantity, low_stock_threshold, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)"
            )->execute([$pid, $vsku, $color, $size, $spec, $price, $stock, $thr]);
            $vid = $pdo->lastInsertId();

            if ($stock > 0) {
                $pdo->prepare(
                    "INSERT INTO stock_movements (variant_id, user_id, movement_type, quantity, quantity_before, quantity_after, remarks)
                     VALUES (?, ?, 'stock_in', ?, 0, ?, 'Opening stock')"
                )->execute([$vid, $me, $stock, $stock]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash("err", $e->getCode() == 23000 ? "This variant already exists (same color, size and specification)." : "Could not save the variant.");
        }
        flash("ok", "Variant added.");
    }
}

// ===== stock list with RATE OF SALE and BUFFER DAYS =====
// rate of sale   = units sold in the last $window days / $window
// reorder point  = rate of sale x $buffer days      (item is LOW when stock <= reorder point)
// no recent sales = falls back to the fixed low_stock_threshold of the variant
$q      = trim($_GET["q"] ?? "");
$fCat   = (int)($_GET["category"] ?? 0);
$fState = $_GET["status"] ?? "";

$all = $pdo->query(
    "SELECT v.variant_id, v.sku AS vsku, v.color, v.size, v.specification, v.stock_quantity, v.low_stock_threshold,
            COALESCE(v.selling_price, p.selling_price) AS price,
            p.product_id, p.category_id, p.name, p.sku, p.unit, c.name AS category,
            COALESCE(r.sold, 0) AS sold
     FROM product_variants v
     JOIN products p ON p.product_id = v.product_id
     LEFT JOIN categories c ON c.category_id = p.category_id
     LEFT JOIN (
        SELECT si.variant_id, SUM(si.quantity) AS sold
        FROM sale_items si JOIN sales s ON s.sale_id = si.sale_id
        WHERE s.status = 'completed' AND s.sold_at >= DATE_SUB(NOW(), INTERVAL " . (int)$window . " DAY)
        GROUP BY si.variant_id
     ) r ON r.variant_id = v.variant_id
     WHERE v.is_active = 1 AND p.is_active = 1
     ORDER BY p.name, v.color, v.size"
)->fetchAll(PDO::FETCH_ASSOC);

$c = ["products" => [], "units" => 0, "low" => 0, "outs" => 0];
$rows = [];
foreach ($all as $r) {
    $qty   = (int)$r["stock_quantity"];
    $sold  = (int)$r["sold"];
    $rate  = $sold / $window;                                   // units per day
    $point = $sold > 0 ? (int)ceil($rate * $buffer) : (int)$r["low_stock_threshold"];
    $state = $qty === 0 ? "out" : ($qty <= $point ? "low" : "in");

    $r["rate"] = $rate;
    $r["point"] = $point;
    $r["state"] = $state;
    $r["days_left"] = $rate > 0 ? (int)floor($qty / $rate) : null;

    // numbers for the 4 cards (always counted over every item)
    $c["products"][$r["product_id"]] = 1;
    $c["units"] += $qty;
    if ($state === "low") $c["low"]++;
    if ($state === "out") $c["outs"]++;

    // search + filters for the table
    if ($q !== "" && stripos($r["name"] . " " . $r["sku"] . " " . $r["vsku"], $q) === false) continue;
    if ($fCat > 0 && (int)$r["category_id"] !== $fCat) continue;
    if (in_array($fState, ["in", "low", "out"], true) && $state !== $fState) continue;
    $rows[] = $r;
}
$c["products"] = count($c["products"]);

// ===== lists for the forms and the recent movements =====
$categories = $pdo->query("SELECT category_id, name FROM categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$products   = $pdo->query("SELECT product_id, name, sku FROM products WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$allVariants = $pdo->query(
    "SELECT v.variant_id, v.color, v.size, v.specification, v.stock_quantity, p.name
     FROM product_variants v JOIN products p ON p.product_id = v.product_id
     WHERE v.is_active = 1 AND p.is_active = 1 ORDER BY p.name, v.color, v.size"
)->fetchAll(PDO::FETCH_ASSOC);
$moves = $pdo->query(
    "SELECT m.movement_type, m.quantity_before, m.quantity_after, m.supplier, m.remarks, m.created_at,
            p.name AS product, v.color, v.size, v.specification, u.first_name, u.last_name
     FROM stock_movements m
     JOIN product_variants v ON v.variant_id = m.variant_id
     JOIN products p ON p.product_id = v.product_id
     JOIN users u ON u.user_id = m.user_id
     ORDER BY m.created_at DESC, m.movement_id DESC LIMIT 8"
)->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION["flash"] ?? null;
unset($_SESSION["flash"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inventory</title>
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
  .col { display: grid; gap: 16px; align-content: start; min-width: 0; }

  /* ===== INVENTORY PAGE ADDITIONS (same colours, only new parts) ===== */
  .filters { display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; }
  .filters input, .filters select, .form input, .form select { height: 34px; border: 1px solid var(--border); background: #fff; border-radius: 8px; padding: 0 10px; font: inherit; color: var(--text); }
  .filters input[type="search"] { flex: 1; min-width: 160px; }
  input:focus, select:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
  .btn.ghost { background: var(--soft); color: var(--accent-text); }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-size: 11px; color: var(--muted); font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  td { padding: 10px; border-bottom: 1px solid var(--border); vertical-align: middle; }
  tr:last-child td { border-bottom: 0; }
  td small, .sub-line { display: block; color: var(--muted); font-size: 11px; }
  .num { text-align: right; white-space: nowrap; }
  th.num { text-align: right; }
  .pill { font-size: 11px; padding: 3px 9px; border-radius: 10px; white-space: nowrap; }
  .pill.in, .pill.stock_in { background: #dcf5e5; color: var(--green); }
  .pill.low { background: #fdf0d5; color: #b7791f; }
  .pill.out, .pill.stock_out { background: #fde8e8; color: #c0392b; }
  .pill.sale { background: #d9f2ef; color: var(--teal); }
  .pill.return { background: #ebe8fd; color: #6a5acd; }
  .pill.adjustment { background: var(--soft); color: var(--accent-text); }
  .empty { text-align: center; color: var(--muted); padding: 24px 0; }
  .form { display: grid; gap: 10px; }
  .form label { font-size: 12px; font-weight: 600; margin-bottom: -4px; }
  .form input, .form select { width: 100%; }
  .two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
  .three { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
  .two > div, .three > div { display: grid; gap: 4px; }
  .flash { padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
  .flash.ok  { background: #dcf5e5; color: var(--green); }
  .flash.err { background: #fde8e8; color: #c0392b; }
  .plus { color: var(--green); font-weight: 600; } .minus { color: #c0392b; font-weight: 600; }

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
  <a href="inventory.php" class="active"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>Inventory</a>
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

  <div class="content">
    <h1>Inventory</h1>
    <p class="welcome">Store products, variants and stock levels.</p>

    <?php if ($flash): ?>
      <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif; ?>

    <!-- ===== STAT CARDS (numbers come from the database) ===== -->
    <div class="stats">
      <div class="card stat"><small>Products</small><div class="value"><?= (int)$c["products"] ?></div><span class="icon" style="background:var(--soft)">🎈</span></div>
      <div class="card stat"><small>Units in Stock</small><div class="value"><?= number_format((int)$c["units"]) ?></div><span class="icon" style="background:#dcf5e5">📦</span></div>
      <div class="card stat"><small>Low Stock</small><div class="value"><?= (int)$c["low"] ?></div><span class="icon" style="background:#fdf0d5">⚠️</span></div>
      <div class="card stat"><small>Out of Stock</small><div class="value"><?= (int)$c["outs"] ?></div><span class="icon" style="background:#fde8e8">⛔</span></div>
    </div>

    <div class="row">

      <!-- ===== INVENTORY TABLE (one row per variant) ===== -->
      <div class="card">
        <h3>Stock List</h3><p class="sub">Low = will run out within <?= (int)$buffer ?> days at the current rate of sale (last <?= (int)$window ?> days)</p>

        <form class="filters" method="get">
          <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search product or SKU...">
          <select name="category">
            <option value="0">All categories</option>
            <?php foreach ($categories as $cat): ?>
              <option value="<?= (int)$cat["category_id"] ?>" <?= $fCat === (int)$cat["category_id"] ? "selected" : "" ?>><?= h($cat["name"]) ?></option>
            <?php endforeach; ?>
          </select>
          <select name="status">
            <option value="">All stock</option>
            <option value="in"  <?= $fState === "in"  ? "selected" : "" ?>>In stock</option>
            <option value="low" <?= $fState === "low" ? "selected" : "" ?>>Low stock</option>
            <option value="out" <?= $fState === "out" ? "selected" : "" ?>>Out of stock</option>
          </select>
          <button class="btn ghost" type="submit">Filter</button>
        </form>

        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>Product</th><th>Variant</th><th class="num">Price</th><th class="num">Stock</th><th class="num">Sold / day</th><th class="num">Days left</th><th>Status</th></tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r):
                  $qty = (int)$r["stock_quantity"];
                  $state = $r["state"];
              ?>
                <tr>
                  <td><?= h($r["name"]) ?><small><?= h($r["sku"]) ?><?= $r["category"] ? " · " . h($r["category"]) : "" ?></small></td>
                  <td><?= h(variant_label($r)) ?></td>
                  <td class="num"><?= peso($r["price"]) ?><small>per <?= h($r["unit"]) ?></small></td>
                  <td class="num"><b><?= $qty ?></b><small>reorder at <?= (int)$r["point"] ?></small></td>
                  <td class="num"><?= $r["sold"] > 0 ? number_format($r["rate"], 1) : "—" ?><small><?= (int)$r["sold"] ?> sold in <?= (int)$window ?>d</small></td>
                  <td class="num"><?= $r["days_left"] !== null ? (int)$r["days_left"] . " days" : "—" ?></td>
                  <td><span class="pill <?= $state ?>"><?= ["in" => "In stock", "low" => "Low", "out" => "Out"][$state] ?></span></td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$rows): ?>
                <tr><td colspan="7" class="empty">No items found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="col">

        <!-- ===== LOW-STOCK RULE (buffer days + look-back) ===== -->
        <div class="card">
          <h3>Low-Stock Rule</h3><p class="sub">An item is low when it will run out within the buffer days</p>
          <form class="form" method="post">
            <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
            <input type="hidden" name="action" value="settings">
            <div class="two">
              <div><label>Buffer days</label><input type="number" name="buffer_days" min="1" max="90" value="<?= (int)$buffer ?>" required></div>
              <div><label>Sales look-back (days)</label><input type="number" name="window_days" min="7" max="180" value="<?= (int)$window ?>" required></div>
            </div>
            <button class="btn" type="submit">Save rule</button>
          </form>
        </div>

        <!-- ===== STOCK IN / OUT / ADJUSTMENT ===== -->
        <div class="card">
          <h3>Update Stock</h3><p class="sub">Every change is saved in the movement history</p>
          <form class="form" method="post">
            <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
            <input type="hidden" name="action" value="move">

            <label>Item</label>
            <select name="variant_id" required>
              <option value="">Choose an item...</option>
              <?php foreach ($allVariants as $v): ?>
                <option value="<?= (int)$v["variant_id"] ?>"><?= h($v["name"] . " — " . variant_label($v) . " (" . (int)$v["stock_quantity"] . ")") ?></option>
              <?php endforeach; ?>
            </select>

            <div class="two">
              <div><label>Type</label>
                <select name="movement_type" required>
                  <option value="stock_in">Stock in (received)</option>
                  <option value="stock_out">Stock out (damaged / lost)</option>
                  <option value="adjustment">Adjustment (counted qty)</option>
                </select></div>
              <div><label>Quantity</label><input type="number" name="quantity" min="0" required></div>
            </div>
            <label>Supplier (optional)</label><input type="text" name="supplier">
            <label>Remarks (optional)</label><input type="text" name="remarks">
            <button class="btn" type="submit">Save stock change</button>
          </form>
        </div>

        <!-- ===== NEW PRODUCT (with its first variant) ===== -->
        <div class="card">
          <h3>Add Product</h3><p class="sub">Creates the product and its first variant</p>
          <form class="form" method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
            <input type="hidden" name="action" value="product">

            <label>Category (type a new one to create it)</label>
            <input type="text" name="category" list="cats" required>
            <datalist id="cats"><?php foreach ($categories as $cat): ?><option value="<?= h($cat["name"]) ?>"><?php endforeach; ?></datalist>

            <div class="two">
              <div><label>SKU</label><input type="text" name="sku" required></div>
              <div><label>Unit</label><input type="text" name="unit" placeholder="pc, pack, set"></div>
            </div>
            <label>Product name</label><input type="text" name="name" required>
            <div class="two">
              <div><label>Cost price</label><input type="number" name="cost_price" min="0" step="0.01" value="0"></div>
              <div><label>Selling price</label><input type="number" name="selling_price" min="0" step="0.01" value="0"></div>
            </div>
            <div class="three">
              <div><label>Color</label><input type="text" name="color"></div>
              <div><label>Size</label><input type="text" name="size"></div>
              <div><label>Spec</label><input type="text" name="specification"></div>
            </div>
            <div class="two">
              <div><label>Opening stock</label><input type="number" name="stock" min="0" value="0"></div>
              <div><label>Fallback alert (no recent sales)</label><input type="number" name="threshold" min="0" value="5"></div>
            </div>
            <button class="btn" type="submit">Add product</button>
          </form>
        </div>

        <!-- ===== NEW VARIANT FOR AN EXISTING PRODUCT ===== -->
        <div class="card">
          <h3>Add Variant</h3><p class="sub">Another color, size or specification</p>
          <form class="form" method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
            <input type="hidden" name="action" value="variant">

            <label>Product</label>
            <select name="product_id" required>
              <option value="">Choose a product...</option>
              <?php foreach ($products as $p): ?>
                <option value="<?= (int)$p["product_id"] ?>"><?= h($p["name"] . " (" . $p["sku"] . ")") ?></option>
              <?php endforeach; ?>
            </select>
            <div class="three">
              <div><label>Color</label><input type="text" name="color"></div>
              <div><label>Size</label><input type="text" name="size"></div>
              <div><label>Spec</label><input type="text" name="specification"></div>
            </div>
            <label>Selling price (blank = product price)</label>
            <input type="number" name="selling_price" min="0" step="0.01">
            <div class="two">
              <div><label>Opening stock</label><input type="number" name="stock" min="0" value="0"></div>
              <div><label>Fallback alert (no recent sales)</label><input type="number" name="threshold" min="0" value="5"></div>
            </div>
            <button class="btn" type="submit">Add variant</button>
          </form>
        </div>

      </div>
    </div>

    <!-- ===== RECENT STOCK MOVEMENTS ===== -->
    <div class="card">
      <h3>Recent Stock Movements</h3><p class="sub">Latest changes, including sales and returns from the store</p>
      <div class="table-wrap">
        <table>
          <thead><tr><th>When</th><th>Item</th><th>Type</th><th class="num">Change</th><th class="num">Stock</th><th>By</th><th>Note</th></tr></thead>
          <tbody>
            <?php foreach ($moves as $m):
                $delta = (int)$m["quantity_after"] - (int)$m["quantity_before"];
            ?>
              <tr>
                <td><?= h(date("M j, g:i A", strtotime($m["created_at"]))) ?></td>
                <td><?= h($m["product"]) ?><small><?= h(variant_label($m)) ?></small></td>
                <td><span class="pill <?= h($m["movement_type"]) ?>"><?= h(str_replace("_", " ", $m["movement_type"])) ?></span></td>
                <td class="num"><span class="<?= $delta >= 0 ? "plus" : "minus" ?>"><?= $delta >= 0 ? "+" : "" ?><?= $delta ?></span></td>
                <td class="num"><?= (int)$m["quantity_before"] ?> → <?= (int)$m["quantity_after"] ?></td>
                <td><?= h($m["first_name"] . " " . $m["last_name"]) ?></td>
                <td><?= h($m["supplier"] ?: $m["remarks"] ?: "—") ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$moves): ?>
              <tr><td colspan="7" class="empty">No stock movements yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

</body>
</html>