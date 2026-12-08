<?php
require __DIR__ . '/includes/functions.php';
$u = require_client(); $pdo = db();
$vid = (int)($_GET['variant_id'] ?? $_POST['variant_id'] ?? 0);
$sel = "SELECT v.*, p.name, p.unit, p.is_reservable, p.is_active pa, COALESCE(v.selling_price, p.selling_price) price,
               COALESCE(NULLIF(v.image_path,''), p.image_path) img FROM product_variants v JOIN products p ON p.product_id = v.product_id WHERE v.variant_id = ?";
$st = $pdo->prepare($sel); $st->execute([$vid]); $v = $st->fetch();
if (!$v || !$v['is_active'] || !$v['pa'] || !$v['is_reservable']) { flash('error', 'That item cannot be reserved.'); redirect('products.php'); }

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $qty = (int)($_POST['quantity'] ?? 0); $pick = $_POST['pickup_date'] ?? ''; $notes = trim($_POST['notes'] ?? '');
    $d = DateTime::createFromFormat('Y-m-d', $pick);
    $today = new DateTime('today'); $max = (clone $today)->modify('+' . RESERVATION_MAX_AHEAD_DAYS . ' days');
    if ($qty < 1) $err = 'Enter a quantity of at least 1.';
    elseif (!$d || $d->format('Y-m-d') !== $pick || $d < $today || $d > $max) $err = 'Choose a pick-up date from today up to ' . $max->format('M j, Y') . '.';
    else {
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare($sel . ' FOR UPDATE'); $st->execute([$vid]); $lv = $st->fetch();
            $avail = (int)$lv['stock_quantity'] - (int)$lv['reserved_quantity'];
            if (!$lv['is_active'] || !$lv['pa'] || !$lv['is_reservable']) throw new RuntimeException('That item can no longer be reserved.');
            if ($qty > $avail) throw new RuntimeException("Only $avail available right now. Please lower the quantity.");
            $no = next_number('reservations', 'reservation_no', 'RSV');
            $exp = (clone $d)->modify('+' . RESERVATION_HOLD_DAYS . ' days')->format('Y-m-d');
            $pdo->prepare("INSERT INTO reservations (reservation_no, client_id, status, pickup_date, expires_at, payment_status, notes, created_at)
                           VALUES (?,?,'pending',?,?,'unpaid',?,NOW())")->execute([$no, $u['user_id'], $pick, $exp, $notes ?: null]);
            $rid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO reservation_items (reservation_id, variant_id, quantity, unit_price) VALUES (?,?,?,?)')
                ->execute([$rid, $vid, $qty, $lv['price']]);
            $pdo->prepare('UPDATE product_variants SET reserved_quantity = reserved_quantity + ? WHERE variant_id = ?')->execute([$qty, $vid]);
            $pdo->commit();
            flash('ok', "Reservation $no created. The shop will confirm it soon.");
            redirect('reservation.php?id=' . $rid);
        } catch (RuntimeException $x) { $pdo->rollBack(); $err = $x->getMessage(); }
        catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
    }
}
page_start('Reserve Item', 'products.php');
$avail = max(0, (int)$v['stock_quantity'] - (int)$v['reserved_quantity']);
?>
<p class="sub">Reserving holds the item for you. Stock is deducted only when you pick it up at the shop.</p>
<?php if ($err): ?><div class="alert error"><?= e($err) ?></div><?php endif; ?>
<div class="grid two">
  <div class="card"><div class="pimg"><?php if ($v['img']): ?><img src="<?= e(img_url($v['img'])) ?>" alt=""><?php else: ?>🎁<?php endif; ?></div>
    <h3><?= e($v['name']) ?></h3><div class="mut"><?= e(variant_label($v)) ?></div>
    <div class="price" style="margin:8px 0"><?= peso($v['price']) ?> / <?= e($v['unit']) ?></div>
    <span class="badge <?= $avail > 0 ? 'ok' : 'bad' ?>"><?= $avail ?> available</span></div>
  <div class="card"><form method="post"><?= csrf_field() ?><input type="hidden" name="variant_id" value="<?= $vid ?>">
    <label>Quantity</label><input type="number" name="quantity" min="1" max="<?= $avail ?>" value="<?= e($_POST['quantity'] ?? 1) ?>" required>
    <label>Pick-up date</label><input type="date" name="pickup_date" min="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d', strtotime('+' . RESERVATION_MAX_AHEAD_DAYS . ' days')) ?>" value="<?= e($_POST['pickup_date'] ?? '') ?>" required>
    <div class="hint">We hold the item up to <?= RESERVATION_HOLD_DAYS ?> days after this date.</div>
    <label>Notes (optional)</label><textarea name="notes" rows="3"><?= e($_POST['notes'] ?? '') ?></textarea>
    <button class="btn mt" <?= $avail < 1 ? 'disabled' : '' ?>>Reserve</button> <a class="btn ghost mt" href="products.php">Back</a>
  </form></div>
</div>
<?php page_end();
