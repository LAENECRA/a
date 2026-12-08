<?php
// Order Catalog - connected to the abn88_db database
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

// ----- small helpers used by the page -----
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function peso($v) { return "₱" . number_format((float)$v, 2); }
function label($v) { return ucwords(str_replace("_", " ", (string)$v)); }
function adjust($v) {
    $v = (float)$v;
    if ($v == 0) return "no extra charge";
    return ($v > 0 ? "+" : "-") . peso(abs($v));
}

$TYPES = ["souvenir", "tarpaulin", "invitation"];

// where uploaded pictures are saved (folder is created automatically)
const UPLOAD_DIR = __DIR__ . "/../uploads/catalog";   // on disk
const UPLOAD_URL = "uploads/catalog/";                // saved in the database (relative to the project root)

// ----- CSRF token (blocks fake forms from other websites) -----
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION["csrf"])) {
    $_SESSION["csrf"] = bin2hex(random_bytes(16));
}

// flash message left by the previous request (post -> redirect -> get)
$flash = $_SESSION["flash"] ?? null;
unset($_SESSION["flash"]);

function go_back($type, $msg, $itemId = 0) {
    $_SESSION["flash"] = [$type, $msg];
    $url = strtok($_SERVER["REQUEST_URI"], "#");
    if ($itemId > 0) $url .= "#item-" . $itemId;
    header("Location: " . $url);
    exit;
}

// save an uploaded picture, returns the path to store, or null when no file was chosen
function save_image($file) {
    if (!is_array($file) || ($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file["error"] !== UPLOAD_ERR_OK) throw new RuntimeException("The image could not be uploaded.");
    if ($file["size"] > 2 * 1024 * 1024) throw new RuntimeException("The image is too big (maximum 2 MB).");

    $info  = @getimagesize($file["tmp_name"]);
    $exts  = [IMAGETYPE_JPEG => "jpg", IMAGETYPE_PNG => "png", IMAGETYPE_GIF => "gif", IMAGETYPE_WEBP => "webp"];
    if (!$info || !isset($exts[$info[2]])) throw new RuntimeException("Only JPG, PNG, GIF or WEBP images are allowed.");

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0775, true)) throw new RuntimeException("Could not create the uploads folder.");
    $name = bin2hex(random_bytes(8)) . "." . $exts[$info[2]];
    if (!move_uploaded_file($file["tmp_name"], UPLOAD_DIR . "/" . $name)) throw new RuntimeException("Could not save the image.");
    return UPLOAD_URL . $name;
}

// delete a picture we saved earlier (only inside our uploads folder)
function delete_image($path) {
    if (!$path || strpos($path, UPLOAD_URL) !== 0) return;
    $file = UPLOAD_DIR . "/" . basename($path);
    if (is_file($file)) @unlink($file);
}

// read and check the item fields sent by the Add / Edit forms
function read_item_fields($types) {
    $type  = $_POST["item_type"] ?? "";
    $name  = trim($_POST["name"] ?? "");
    $desc  = trim($_POST["description"] ?? "");
    $price = (float)($_POST["base_price"] ?? 0);
    $min   = (int)($_POST["min_quantity"] ?? 1);
    $lead  = (int)($_POST["lead_time_days"] ?? 0);

    if (!in_array($type, $types, true)) throw new RuntimeException("Choose a type.");
    if ($name === "" || mb_strlen($name) > 150) throw new RuntimeException("Enter an item name (up to 150 characters).");
    if ($price < 0) throw new RuntimeException("Base price cannot be negative.");
    if ($min < 1) throw new RuntimeException("Minimum quantity must be at least 1.");
    if ($lead < 0) throw new RuntimeException("Lead time cannot be negative.");

    return [
        "type" => $type, "name" => $name, "desc" => $desc === "" ? null : $desc,
        "price" => round($price, 2), "min" => $min, "lead" => $lead,
        "available" => isset($_POST["is_available"]) ? 1 : 0,
    ];
}

// =====================================================================
//  POST: add / edit item, add / hide / delete option
// =====================================================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], (string)($_POST["csrf"] ?? ""))) {
        go_back("err", "Session expired. Please try again.");
    }
    $action = $_POST["action"] ?? "";
    $itemId = (int)($_POST["catalog_id"] ?? 0);
    $newImage = null;

    try {
        // ---------- ADD ITEM ----------
        if ($action === "add_item") {
            $f = read_item_fields($TYPES);
            $newImage = save_image($_FILES["image"] ?? null);
            $pdo->prepare(
                "INSERT INTO order_catalog (item_type, name, description, base_price, min_quantity, lead_time_days, image_path, is_available)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$f["type"], $f["name"], $f["desc"], $f["price"], $f["min"], $f["lead"], $newImage, $f["available"]]);
            go_back("ok", "Item \"" . $f["name"] . "\" was added.", (int)$pdo->lastInsertId());
        }

        // ---------- EDIT ITEM ----------
        if ($action === "update_item") {
            $st = $pdo->prepare("SELECT image_path FROM order_catalog WHERE catalog_id = ?");
            $st->execute([$itemId]);
            $old = $st->fetch();
            if (!$old) throw new RuntimeException("Item not found.");

            $f = read_item_fields($TYPES);
            $newImage = save_image($_FILES["image"] ?? null);
            $pdo->prepare(
                "UPDATE order_catalog
                 SET item_type = ?, name = ?, description = ?, base_price = ?, min_quantity = ?, lead_time_days = ?,
                     image_path = ?, is_available = ?
                 WHERE catalog_id = ?"
            )->execute([$f["type"], $f["name"], $f["desc"], $f["price"], $f["min"], $f["lead"],
                        $newImage ?? $old["image_path"], $f["available"], $itemId]);
            if ($newImage) delete_image($old["image_path"]);
            go_back("ok", "Item \"" . $f["name"] . "\" was updated.", $itemId);
        }

        // ---------- ADD OPTION ----------
        if ($action === "add_option") {
            $name  = trim($_POST["option_name"] ?? "");
            $value = trim($_POST["option_value"] ?? "");
            $adj   = round((float)($_POST["price_adjustment"] ?? 0), 2);
            if ($name === "" || mb_strlen($name) > 50)   throw new RuntimeException("Enter an option name (up to 50 characters).");
            if ($value === "" || mb_strlen($value) > 100) throw new RuntimeException("Enter an option value (up to 100 characters).");

            $st = $pdo->prepare("SELECT catalog_id FROM order_catalog WHERE catalog_id = ?");
            $st->execute([$itemId]);
            if (!$st->fetch()) throw new RuntimeException("Choose an item for the option.");

            try {
                $pdo->prepare(
                    "INSERT INTO catalog_options (catalog_id, option_name, option_value, price_adjustment, is_available)
                     VALUES (?, ?, ?, ?, ?)"
                )->execute([$itemId, $name, $value, $adj, isset($_POST["is_available"]) ? 1 : 0]);
            } catch (PDOException $e) {
                if ($e->getCode() === "23000") throw new RuntimeException("That option already exists for this item.");
                throw $e;
            }
            go_back("ok", "Option $name: $value was added.", $itemId);
        }

        // ---------- SHOW / HIDE AN OPTION ----------
        if ($action === "toggle_option") {
            $optionId = (int)($_POST["option_id"] ?? 0);
            $st = $pdo->prepare("UPDATE catalog_options SET is_available = 1 - is_available WHERE option_id = ? AND catalog_id = ?");
            $st->execute([$optionId, $itemId]);
            go_back("ok", "Option updated.", $itemId);
        }

        // ---------- DELETE AN OPTION ----------
        if ($action === "delete_option") {
            $optionId = (int)($_POST["option_id"] ?? 0);
            try {
                $pdo->prepare("DELETE FROM catalog_options WHERE option_id = ? AND catalog_id = ?")->execute([$optionId, $itemId]);
            } catch (PDOException $e) {
                if ($e->getCode() === "23000") throw new RuntimeException("This option is already used in an order, so it cannot be deleted. Hide it instead.");
                throw $e;
            }
            go_back("ok", "Option deleted.", $itemId);
        }

        throw new RuntimeException("Unknown action.");
    } catch (RuntimeException $e) {
        if ($newImage) delete_image($newImage);
        go_back("err", $e->getMessage(), $itemId);
    } catch (Throwable $e) {
        if ($newImage) delete_image($newImage);
        go_back("err", "Something went wrong. Please try again.", $itemId);
    }
}

// =====================================================================
//  GET: filters, stats, items and their options
// =====================================================================
$fType = $_GET["type"] ?? "";
if (!in_array($fType, $TYPES, true)) $fType = "";
$q = trim($_GET["q"] ?? "");

// ----- the 4 stat cards -----
$c = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(item_type = 'souvenir')   AS souvenirs,
            SUM(item_type = 'tarpaulin')  AS tarpaulins,
            SUM(item_type = 'invitation') AS invitations
     FROM order_catalog"
)->fetch();
$stats = [
    "total"       => (int)$c["total"],
    "souvenirs"   => (int)$c["souvenirs"],
    "tarpaulins"  => (int)$c["tarpaulins"],
    "invitations" => (int)$c["invitations"],
];

// ----- every item (for the "Add Option" dropdown) -----
$allItems = $pdo->query("SELECT catalog_id, name, item_type FROM order_catalog ORDER BY item_type, name")->fetchAll();

// ----- the items table -----
$where = "1=1";
$params = [];
if ($fType !== "") { $where .= " AND oc.item_type = ?"; $params[] = $fType; }
if ($q !== "")     { $where .= " AND oc.name LIKE ?";   $params[] = "%$q%"; }

$st = $pdo->prepare(
    "SELECT oc.*, (SELECT COUNT(*) FROM catalog_options co WHERE co.catalog_id = oc.catalog_id) AS option_count
     FROM order_catalog oc
     WHERE $where
     ORDER BY oc.item_type, oc.name
     LIMIT 200"
);
$st->execute($params);
$items = $st->fetchAll();

// ----- options of each item -----
$optionsByItem = [];
if ($items) {
    $ids = array_column($items, "catalog_id");
    $in  = implode(",", array_fill(0, count($ids), "?"));
    $st = $pdo->prepare("SELECT * FROM catalog_options WHERE catalog_id IN ($in) ORDER BY option_name, option_value");
    $st->execute($ids);
    foreach ($st->fetchAll() as $op) $optionsByItem[$op["catalog_id"]][] = $op;
}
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
  .filters input, .filters select, .form input, .form select, .form textarea { height: 34px; border: 1px solid var(--border); background: #fff; border-radius: 8px; padding: 0 10px; font: inherit; color: var(--text); }
  .form textarea { height: 64px; padding: 8px 10px; resize: vertical; }
  .filters input[type="search"] { flex: 1; min-width: 140px; }
  input:focus, select:focus, textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--soft); }
  .btn.ghost { background: var(--soft); color: var(--accent-text); }
  .btn.small { height: 28px; padding: 0 10px; font-size: 12px; }
  .btn.danger { background: #fde8e8; color: #c0392b; }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-size: 11px; color: var(--muted); font-weight: 600; padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
  td { padding: 10px; border-bottom: 1px solid var(--border); vertical-align: top; }
  td small, .muted { display: block; color: var(--muted); font-size: 11px; }
  .num { text-align: right; white-space: nowrap; }
  th.num { text-align: right; }
  .empty { text-align: center; color: var(--muted); padding: 22px 0; }
  .col { display: grid; gap: 16px; align-content: start; min-width: 0; }
  .mini { margin: 0 0 8px; font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .4px; }
  .form { display: grid; gap: 10px; }
  .form label { font-size: 12px; font-weight: 600; margin-bottom: -4px; }
  .form input, .form select, .form textarea { width: 100%; }
  .form input[type="checkbox"] { width: auto; height: auto; }
  .form input[type="file"] { height: auto; padding: 6px 10px; }
  .check { display: flex; align-items: center; gap: 8px; font-weight: 400; }
  .two { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
  .two > div { display: grid; gap: 4px; }

  .pill { font-size: 11px; padding: 3px 9px; border-radius: 10px; white-space: nowrap; background: var(--soft); color: var(--accent-text); }
  .pill.yes { background: #dcf5e5; color: var(--green); }
  .pill.no  { background: #fde8e8; color: #c0392b; }
  .thumb { width: 38px; height: 38px; border-radius: 8px; object-fit: cover; background: var(--soft); flex-shrink: 0; }
  .itemcell { display: flex; gap: 10px; align-items: center; }

  /* item details row */
  tr.detail { display: none; }
  tr.detail.open { display: table-row; }
  tr.detail > td { background: var(--page-bg); padding: 16px; }
  .cols2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
  .box { background: var(--card-bg); border: 1px solid var(--border); border-radius: 10px; padding: 12px; }
  .list-line { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 6px 0; border-top: 1px solid var(--border); }
  .list-line:first-of-type { border-top: 0; }
  .actions { display: flex; gap: 6px; }
  .actions form { margin: 0; }
  .flash { padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
  .flash.ok  { background: #dcf5e5; color: var(--green); }
  .flash.err { background: #fde8e8; color: #c0392b; }

  @media (max-width: 1000px) { .cols2 { grid-template-columns: 1fr; } }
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
  <a href="dashboard.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>Dashboard</a>

  <div class="group">STORE</div>
  <a href="inventory.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>Inventory</a>
  <a href="sales.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>Sales (Store)</a>

  <div class="group">CLIENT ORDERS</div>
  <a href="client_orders.php" class="unactive"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>Client Orders</a>
  <a href="order_catalog.php" class="active"><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>Order Catalog</a>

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
    <h1>Order Catalog</h1>
    <p class="welcome">What clients can order, with its options and prices.</p>

    <?php if ($flash): ?>
      <div class="flash <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif; ?>

    <div class="stats">
      <div class="card stat"><small>Catalog Items</small><div class="value"><?= $stats["total"] ?></div><span class="icon" style="background:var(--soft)">🗂️</span></div>
      <div class="card stat"><small>Souvenirs</small><div class="value"><?= $stats["souvenirs"] ?></div><span class="icon" style="background:#dcf5e5">🎁</span></div>
      <div class="card stat"><small>Tarpaulins</small><div class="value"><?= $stats["tarpaulins"] ?></div><span class="icon" style="background:#d9f2ef">🖼️</span></div>
      <div class="card stat"><small>Invitations</small><div class="value"><?= $stats["invitations"] ?></div><span class="icon" style="background:#ebe8fd">💌</span></div>
    </div>

    <div class="row">

      <!-- ===== CATALOG ITEMS ===== -->
      <div class="card">
        <h3>Catalog Items</h3><p class="sub">Base price, minimum quantity and lead time for each item. Open an item to edit it or manage its options</p>
        <form class="filters" method="get">
          <select name="type">
            <option value="">All types</option>
            <?php foreach ($TYPES as $t): ?>
              <option value="<?= h($t) ?>" <?= $fType === $t ? "selected" : "" ?>><?= h(label($t)) ?></option>
            <?php endforeach; ?>
          </select>
          <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search item name...">
          <button class="btn ghost" type="submit">Filter</button>
        </form>

        <div class="table-wrap">
          <table>
            <thead><tr><th>Item</th><th>Type</th><th class="num">Base price</th><th class="num">Min qty</th><th>Lead time</th><th>Available</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($items as $it):
                $id = (int)$it["catalog_id"];
                $options = $optionsByItem[$id] ?? [];
              ?>
                <tr>
                  <td>
                    <div class="itemcell">
                      <?php if ($it["image_path"]): ?><img class="thumb" src="../<?= h($it["image_path"]) ?>" alt=""><?php else: ?><span class="thumb"></span><?php endif; ?>
                      <span><b><?= h($it["name"]) ?></b><small><?= (int)$it["option_count"] ?> option<?= (int)$it["option_count"] === 1 ? "" : "s" ?></small></span>
                    </div>
                  </td>
                  <td><?= h(label($it["item_type"])) ?></td>
                  <td class="num"><?= peso($it["base_price"]) ?></td>
                  <td class="num"><?= (int)$it["min_quantity"] ?></td>
                  <td><?= (int)$it["lead_time_days"] ?> day<?= (int)$it["lead_time_days"] === 1 ? "" : "s" ?></td>
                  <td><span class="pill <?= $it["is_available"] ? "yes" : "no" ?>"><?= $it["is_available"] ? "Yes" : "No" ?></span></td>
                  <td><button type="button" class="btn ghost small toggle" data-target="item-<?= $id ?>">Open</button></td>
                </tr>

                <!-- edit item + options -->
                <tr class="detail" id="item-<?= $id ?>">
                  <td colspan="7">
                    <div class="cols2">

                      <form class="form box" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
                        <input type="hidden" name="action" value="update_item">
                        <input type="hidden" name="catalog_id" value="<?= $id ?>">
                        <p class="mini">Edit item</p>
                        <label>Type</label>
                        <select name="item_type">
                          <?php foreach ($TYPES as $t): ?>
                            <option value="<?= h($t) ?>" <?= $it["item_type"] === $t ? "selected" : "" ?>><?= h(label($t)) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <label>Name</label><input type="text" name="name" maxlength="150" value="<?= h($it["name"]) ?>" required>
                        <label>Description</label><textarea name="description"><?= h($it["description"]) ?></textarea>
                        <div class="two">
                          <div><label>Base price</label><input type="number" name="base_price" min="0" step="0.01" value="<?= h($it["base_price"]) ?>" required></div>
                          <div><label>Minimum quantity</label><input type="number" name="min_quantity" min="1" value="<?= (int)$it["min_quantity"] ?>" required></div>
                        </div>
                        <label>Lead time (days)</label><input type="number" name="lead_time_days" min="0" value="<?= (int)$it["lead_time_days"] ?>" required>
                        <label>Replace image (optional)</label><input type="file" name="image" accept="image/*">
                        <label class="check"><input type="checkbox" name="is_available" <?= $it["is_available"] ? "checked" : "" ?>> Available to order</label>
                        <button class="btn small" type="submit">Save changes</button>
                      </form>

                      <div class="box">
                        <p class="mini">Options</p>
                        <?php foreach ($options as $op): ?>
                          <div class="list-line">
                            <span>
                              <?= h($op["option_name"]) ?>: <b><?= h($op["option_value"]) ?></b>
                              <small><?= h(adjust($op["price_adjustment"])) ?> · <?= $op["is_available"] ? "Available" : "Hidden" ?></small>
                            </span>
                            <span class="actions">
                              <form method="post">
                                <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
                                <input type="hidden" name="action" value="toggle_option">
                                <input type="hidden" name="catalog_id" value="<?= $id ?>">
                                <input type="hidden" name="option_id" value="<?= (int)$op["option_id"] ?>">
                                <button class="btn ghost small" type="submit"><?= $op["is_available"] ? "Hide" : "Show" ?></button>
                              </form>
                              <form method="post" onsubmit="return confirm('Delete this option?');">
                                <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
                                <input type="hidden" name="action" value="delete_option">
                                <input type="hidden" name="catalog_id" value="<?= $id ?>">
                                <input type="hidden" name="option_id" value="<?= (int)$op["option_id"] ?>">
                                <button class="btn danger small" type="submit">Delete</button>
                              </form>
                            </span>
                          </div>
                        <?php endforeach; ?>
                        <?php if (!$options): ?><div class="muted">No options yet. Add one using the "Add Option" form.</div><?php endif; ?>
                      </div>

                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$items): ?>
                <tr><td colspan="7" class="empty">No catalog items found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="col">
        <!-- ===== ADD ITEM ===== -->
        <div class="card">
          <h3>Add Catalog Item</h3><p class="sub">A new item clients can order</p>
          <form class="form" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
            <input type="hidden" name="action" value="add_item">
            <label>Type</label>
            <select name="item_type" required>
              <?php foreach ($TYPES as $t): ?><option value="<?= h($t) ?>"><?= h(label($t)) ?></option><?php endforeach; ?>
            </select>
            <label>Name</label><input type="text" name="name" maxlength="150" required>
            <label>Description</label><textarea name="description"></textarea>
            <div class="two">
              <div><label>Base price</label><input type="number" name="base_price" min="0" step="0.01" required></div>
              <div><label>Minimum quantity</label><input type="number" name="min_quantity" min="1" value="1" required></div>
            </div>
            <label>Lead time (days)</label><input type="number" name="lead_time_days" min="0" value="3" required>
            <label>Image</label><input type="file" name="image" accept="image/*">
            <label class="check"><input type="checkbox" name="is_available" checked> Available to order</label>
            <button class="btn" type="submit">Add item</button>
          </form>
        </div>

        <!-- ===== ADD OPTION ===== -->
        <div class="card">
          <h3>Add Option</h3><p class="sub">For example Size, Color or Paper type</p>
          <form class="form" method="post">
            <input type="hidden" name="csrf" value="<?= h($_SESSION["csrf"]) ?>">
            <input type="hidden" name="action" value="add_option">
            <label>Item</label>
            <select name="catalog_id" required>
              <option value="">Choose an item...</option>
              <?php foreach ($allItems as $ai): ?>
                <option value="<?= (int)$ai["catalog_id"] ?>"><?= h($ai["name"] . " (" . label($ai["item_type"]) . ")") ?></option>
              <?php endforeach; ?>
            </select>
            <div class="two">
              <div><label>Option name</label><input type="text" name="option_name" maxlength="50" placeholder="Size" required></div>
              <div><label>Option value</label><input type="text" name="option_value" maxlength="100" placeholder="3x5 ft" required></div>
            </div>
            <label>Price adjustment</label><input type="number" name="price_adjustment" step="0.01" value="0">
            <label class="check"><input type="checkbox" name="is_available" checked> Available</label>
            <button class="btn" type="submit">Add option</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
  // ===== open / close the details row of an item =====
  function toggleItem(id, forceOpen) {
    var row = document.getElementById(id);
    if (!row) return;
    var open = forceOpen === true ? true : !row.classList.contains("open");
    row.classList.toggle("open", open);
    var btn = document.querySelector('.toggle[data-target="' + id + '"]');
    if (btn) btn.textContent = open ? "Close" : "Open";
  }
  document.querySelectorAll(".toggle").forEach(function (b) {
    b.addEventListener("click", function () { toggleItem(b.dataset.target); });
  });
  // after saving, the page comes back with #item-ID: open that item again
  if (location.hash.indexOf("#item-") === 0) toggleItem(location.hash.slice(1), true);
</script>

</body>
</html>