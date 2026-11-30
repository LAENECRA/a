<?php
// Shared sales logic for admin/sales.php and staff/sales.php.
// The page sets these two switches BEFORE including this file:
//   $OWN_ONLY = true  -> staff only see their own sales
//   $CAN_VOID = true  -> only the admin can void a sale
// It needs $pdo (config/db.php) and the session (auth/guard.php).

if (empty($_SESSION["csrf"])) $_SESSION["csrf"] = bin2hex(random_bytes(16));
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function peso($v) { return "₱" . number_format((float)$v, 2); }
function flash($type, $text) { $_SESSION["flash"] = [$type, $text]; header("Location: sales.php"); exit; }
function variant_label($r) {
    $parts = array_filter([$r["color"], $r["size"], $r["specification"]], function ($x) { return $x !== "" && $x !== null; });
    return $parts ? implode(" · ", $parts) : "Standard";
}
$me = (int)$_SESSION["user_id"];

// ================= ACTIONS =================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf"], $_POST["csrf"] ?? "")) flash("err", "Invalid request. Please try again.");
    $action = $_POST["action"] ?? "";

    // ---------- NEW SALE ----------
    if ($action === "sale") {
        $ids = $_POST["variant_id"] ?? [];
        $qtys = $_POST["qty"] ?? [];
        $lines = [];                                   // variant_id => quantity (same item twice is added up)
        foreach ($ids as $i => $vid) {
            $vid = (int)$vid; $qty = (int)($qtys[$i] ?? 0);
            if ($vid > 0 && $qty > 0) $lines[$vid] = ($lines[$vid] ?? 0) + $qty;
        }
        if (!$lines) flash("err", "Add at least one item with a quantity.");

        $method = $_POST["payment_method"] ?? "";
        if (!in_array($method, ["cash", "gcash", "bank_transfer", "other"], true)) flash("err", "Choose a payment method.");
        $customer = trim($_POST["customer_name"] ?? "") ?: "Walk-in";
        $remarks  = trim($_POST["remarks"] ?? "");
        $received = ($_POST["received"] ?? "") !== "" ? (float)$_POST["received"] : null;

        try {
            $pdo->beginTransaction();
            $get = $pdo->prepare(
                "SELECT v.stock_quantity, COALESCE(v.selling_price, p.selling_price) AS price, p.name
                 FROM product_variants v JOIN products p ON p.product_id = v.product_id
                 WHERE v.variant_id = ? AND v.is_active = 1 AND p.is_active = 1 FOR UPDATE"
            );
            $total = 0; $prepared = [];
            ksort($lines);
            foreach ($lines as $vid => $qty) {
                $get->execute([$vid]);
                $v = $get->fetch(PDO::FETCH_ASSOC);
                if (!$v) { $pdo->rollBack(); flash("err", "One of the items is no longer available."); }
                if ((int)$v["stock_quantity"] < $qty) {
                    $pdo->rollBack();
                    flash("err", "Not enough stock for " . $v["name"] . "." . ($CAN_VOID ? " Only " . (int)$v["stock_quantity"] . " left." : " Please tell the admin."));
                }
                $prepared[$vid] = [$qty, (float)$v["price"], (int)$v["stock_quantity"]];
                $total += $qty * (float)$v["price"];
            }
            $total = round($total, 2);
            if ($received !== null && $received < $total) {
                $pdo->rollBack();
                flash("err", "Amount received is less than the total (" . peso($total) . ").");
            }

            // receipt number: RCP-20260101-0001 (counts up each day)
            $receipt = $pdo->query(
                "SELECT CONCAT('RCP-', DATE_FORMAT(NOW(), '%Y%m%d'), '-', LPAD(COUNT(*) + 1, 4, '0')) FROM sales WHERE DATE(sold_at) = CURDATE()"
            )->fetchColumn();

            $pdo->prepare(
                "INSERT INTO sales (receipt_no, sold_by, customer_name, total_amount, amount_paid, payment_method, status, remarks)
                 VALUES (?, ?, ?, ?, ?, ?, 'completed', ?)"
            )->execute([$receipt, $me, $customer, $total, $total, $method, $remarks !== "" ? $remarks : null]);
            $saleId = $pdo->lastInsertId();

            $addItem = $pdo->prepare("INSERT INTO sale_items (sale_id, variant_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
            $cut     = $pdo->prepare("UPDATE product_variants SET stock_quantity = stock_quantity - ? WHERE variant_id = ?");
            $move    = $pdo->prepare(
                "INSERT INTO stock_movements (variant_id, user_id, movement_type, quantity, quantity_before, quantity_after, sale_id, supplier, remarks)
                 VALUES (?, ?, 'sale', ?, ?, ?, ?, NULL, ?)"
            );
            foreach ($prepared as $vid => [$qty, $price, $before]) {
                $addItem->execute([$saleId, $vid, $qty, $price]);
                $cut->execute([$qty, $vid]);
                $move->execute([$vid, $me, $qty, $before, $before - $qty, $saleId, $receipt]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash("err", $e->getCode() == 23000 ? "Receipt number clash. Please save again." : "Could not save the sale.");
        }
        $change = $received !== null ? "  Change: " . peso($received - $total) : "";
        flash("ok", "Sale $receipt saved (" . peso($total) . ")." . $change);
    }

    // ---------- VOID A SALE (admin only) ----------
    if ($action === "void") {
        if (!$CAN_VOID) flash("err", "Only an admin can void a sale.");
        $sid = (int)($_POST["sale_id"] ?? 0);
        $reason = trim($_POST["reason"] ?? "");
        if ($reason === "") flash("err", "Please give a reason for voiding.");

        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare("SELECT status, receipt_no FROM sales WHERE sale_id = ? FOR UPDATE");
            $s->execute([$sid]);
            $sale = $s->fetch(PDO::FETCH_ASSOC);
            if (!$sale || $sale["status"] !== "completed") { $pdo->rollBack(); flash("err", "This sale can't be voided."); }

            $items = $pdo->prepare("SELECT variant_id, quantity FROM sale_items WHERE sale_id = ? ORDER BY variant_id");
            $items->execute([$sid]);
            $lock = $pdo->prepare("SELECT stock_quantity FROM product_variants WHERE variant_id = ? FOR UPDATE");
            $back = $pdo->prepare("UPDATE product_variants SET stock_quantity = stock_quantity + ? WHERE variant_id = ?");
            $move = $pdo->prepare(
                "INSERT INTO stock_movements (variant_id, user_id, movement_type, quantity, quantity_before, quantity_after, sale_id, supplier, remarks)
                 VALUES (?, ?, 'return', ?, ?, ?, ?, NULL, ?)"
            );
            foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $it) {
                $lock->execute([$it["variant_id"]]);
                $before = (int)$lock->fetchColumn();
                $back->execute([$it["quantity"], $it["variant_id"]]);
                $move->execute([$it["variant_id"], $me, $it["quantity"], $before, $before + (int)$it["quantity"], $sid, "Void " . $sale["receipt_no"] . ": " . $reason]);
            }
            $pdo->prepare("UPDATE sales SET status = 'voided', voided_by = ?, voided_at = NOW(), void_reason = ? WHERE sale_id = ?")
                ->execute([$me, $reason, $sid]);
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash("err", "Could not void the sale.");
        }
        flash("ok", "Sale " . $sale["receipt_no"] . " voided and the stock was returned.");
    }
}

// ================= DATA FOR THE PAGE =================
$today   = date("Y-m-d");
$from    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET["from"] ?? "") ? $_GET["from"] : $today;
$to      = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET["to"] ?? "")   ? $_GET["to"]   : $today;
if ($to < $from) $to = $from;
$fStatus = $_GET["status"] ?? "";
$fStaff  = (int)($_GET["staff"] ?? 0);
$q       = trim($_GET["q"] ?? "");

$where = ["s.sold_at >= ?", "s.sold_at < DATE_ADD(?, INTERVAL 1 DAY)"];
$args  = [$from, $to];
if ($OWN_ONLY)        { $where[] = "s.sold_by = ?"; $args[] = $me; }
elseif ($fStaff > 0)  { $where[] = "s.sold_by = ?"; $args[] = $fStaff; }
if ($q !== "")        { $where[] = "(s.receipt_no LIKE ? OR s.customer_name LIKE ?)"; $args[] = "%$q%"; $args[] = "%$q%"; }
$base = implode(" AND ", $where);

// the 4 cards
$st = $pdo->prepare(
    "SELECT COALESCE(SUM(CASE WHEN s.status = 'completed' THEN s.total_amount END), 0) AS revenue,
            COALESCE(SUM(s.status = 'completed'), 0) AS tx,
            COALESCE(SUM(s.status = 'voided'), 0) AS voided
     FROM sales s WHERE $base"
);
$st->execute($args);
$stats = $st->fetch(PDO::FETCH_ASSOC);
$it = $pdo->prepare("SELECT COALESCE(SUM(si.quantity), 0) FROM sale_items si JOIN sales s ON s.sale_id = si.sale_id WHERE s.status = 'completed' AND $base");
$it->execute($args);
$stats["units"] = (int)$it->fetchColumn();

// the table
$w2 = $where; $a2 = $args;
if (in_array($fStatus, ["completed", "voided"], true)) { $w2[] = "s.status = ?"; $a2[] = $fStatus; }
$list = $pdo->prepare(
    "SELECT s.sale_id, s.receipt_no, s.customer_name, s.total_amount, s.payment_method, s.status, s.void_reason, s.voided_at, s.sold_at,
            CONCAT(u.first_name, ' ', u.last_name) AS seller,
            CONCAT(vu.first_name, ' ', vu.last_name) AS voider
     FROM sales s
     JOIN users u ON u.user_id = s.sold_by
     LEFT JOIN users vu ON vu.user_id = s.voided_by
     WHERE " . implode(" AND ", $w2) . " ORDER BY s.sold_at DESC, s.sale_id DESC LIMIT 100"
);
$list->execute($a2);
$sales = $list->fetchAll(PDO::FETCH_ASSOC);

// the items inside each listed sale
$itemsBySale = [];
if ($sales) {
    $ids = array_column($sales, "sale_id");
    $in = $pdo->prepare(
        "SELECT si.sale_id, p.name, v.color, v.size, v.specification, si.quantity, si.unit_price, si.subtotal
         FROM sale_items si
         JOIN product_variants v ON v.variant_id = si.variant_id
         JOIN products p ON p.product_id = v.product_id
         WHERE si.sale_id IN (" . implode(",", array_fill(0, count($ids), "?")) . ") ORDER BY si.sale_item_id"
    );
    $in->execute($ids);
    foreach ($in->fetchAll(PDO::FETCH_ASSOC) as $row) $itemsBySale[$row["sale_id"]][] = $row;
}

// items that can be sold + people for the filter
$variants = $pdo->query(
    "SELECT v.variant_id, v.color, v.size, v.specification, v.stock_quantity, p.name, COALESCE(v.selling_price, p.selling_price) AS price
     FROM product_variants v JOIN products p ON p.product_id = v.product_id
     WHERE v.is_active = 1 AND p.is_active = 1 AND v.stock_quantity > 0 ORDER BY p.name, v.color, v.size"
)->fetchAll(PDO::FETCH_ASSOC);
$people = $OWN_ONLY ? [] : $pdo->query("SELECT user_id, first_name, last_name FROM users WHERE role IN ('admin','staff') ORDER BY first_name")->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION["flash"] ?? null;
unset($_SESSION["flash"]);
