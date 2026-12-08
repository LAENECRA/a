<?php
require __DIR__ . '/includes/functions.php';
$u = require_client(); $pdo = db();
$cid = (int)($_GET['catalog_id'] ?? $_POST['catalog_id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM order_catalog WHERE catalog_id = ? AND is_available = 1'); $st->execute([$cid]); $item = $st->fetch();
if (!$item) { flash('error', 'That catalog item is not available.'); redirect('catalog.php'); }
$st = $pdo->prepare('SELECT * FROM catalog_options WHERE catalog_id = ? AND is_available = 1 ORDER BY option_name, option_id'); $st->execute([$cid]);
$groups = []; foreach ($st->fetchAll() as $o) $groups[$o['option_name']][] = $o;

$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $qty = (int)($_POST['quantity'] ?? 0); $pick = $_POST['pickup_date'] ?? ''; $evd = $_POST['event_date'] ?? '';
    $evt = trim($_POST['event_type'] ?? ''); $text = trim($_POST['custom_text'] ?? ''); $dn = trim($_POST['design_notes'] ?? ''); $notes = trim($_POST['notes'] ?? '');
    $chosen = []; $adj = 0.0;
    foreach ($groups as $name => $opts) {
        $oid = (int)($_POST['opt'][md5($name)] ?? 0); $found = null;
        foreach ($opts as $o) if ((int)$o['option_id'] === $oid) $found = $o;
        if (!$found) { $err = "Please choose a value for \"$name\"."; break; }
        $chosen[] = $found; $adj += (float)$found['price_adjustment'];
    }
    $minPick = (new DateTime('today'))->modify('+' . (int)$item['lead_time_days'] . ' days');
    $pd = DateTime::createFromFormat('Y-m-d', $pick);
    if (!$err && $qty < (int)$item['min_quantity']) $err = 'Minimum quantity is ' . (int)$item['min_quantity'] . '.';
    if (!$err && (!$pd || $pd->format('Y-m-d') !== $pick || $pd < $minPick)) $err = 'Earliest pick-up date is ' . $minPick->format('M j, Y') . ' (preparation time).';
    if (!$err && $evd !== '') { $ed = DateTime::createFromFormat('Y-m-d', $evd); if (!$ed || $ed->format('Y-m-d') !== $evd) $err = 'Invalid event date.'; }
    $file = null;
    if (!$err && !empty($_FILES['design_file']['name'])) {
        $f = $_FILES['design_file'];
        $mime = $f['error'] === UPLOAD_ERR_OK ? (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
        $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'application/pdf' => 'pdf'][$mime] ?? null;
        if ($f['error'] !== UPLOAD_ERR_OK || !$ext) $err = 'Design file must be a PNG, JPG, or PDF.';
        elseif ($f['size'] > MAX_UPLOAD_BYTES) $err = 'Design file is too large (max ' . (MAX_UPLOAD_BYTES / 1048576) . ' MB).';
        else {
            if (!is_dir(__DIR__ . '/uploads/designs')) mkdir(__DIR__ . '/uploads/designs', 0755, true);
            $name = 'uploads/designs/' . bin2hex(random_bytes(12)) . '.' . $ext;
            if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/' . $name)) $err = 'Could not save the design file.'; else $file = $name;
        }
    }
    if (!$err) {
        $unit = (float)$item['base_price'] + $adj; $total = $unit * $qty;
        $pdo->beginTransaction();
        try {
            $no = next_number('orders', 'order_no', 'ORD');
            $pdo->prepare("INSERT INTO orders (order_no, client_id, order_source, status, event_type, event_date, pickup_date, total_amount, payment_status, notes, created_at)
                           VALUES (?,?, 'online','pending',?,?,?,?,'unpaid',?,NOW())")
                ->execute([$no, $u['user_id'], $evt ?: null, $evd ?: null, $pick, $total, $notes ?: null]);
            $oid = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO order_items (order_id, catalog_id, quantity, unit_price, custom_text, design_notes, design_file) VALUES (?,?,?,?,?,?,?)')
                ->execute([$oid, $cid, $qty, $unit, $text ?: null, $dn ?: null, $file]);
            $iid = (int)$pdo->lastInsertId();
            foreach ($chosen as $o)
                $pdo->prepare('INSERT INTO order_item_options (order_item_id, option_id, option_name, option_value, price_adjustment) VALUES (?,?,?,?,?)')
                    ->execute([$iid, $o['option_id'], $o['option_name'], $o['option_value'], $o['price_adjustment']]);
            $pdo->prepare("INSERT INTO order_status_history (order_id, old_status, new_status, changed_by, remarks, changed_at) VALUES (?,NULL,'pending',?,'Order placed by client',NOW())")
                ->execute([$oid, $u['user_id']]);
            $pdo->commit();
            flash('ok', "Order $no placed. The shop will review it.");
            redirect('order.php?id=' . $oid);
        } catch (Throwable $x) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $x; }
    }
}
page_start('Order: ' . $item['name'], 'catalog.php');
?>
<p class="sub"><?= e($item['description']) ?> · Starts at <?= peso($item['base_price']) ?> · Ready in <?= (int)$item['lead_time_days'] ?> day(s)</p>
<?php if ($err): ?><div class="alert error"><?= e($err) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="card" style="max-width:720px"><?= csrf_field() ?><input type="hidden" name="catalog_id" value="<?= $cid ?>">
  <?php foreach ($groups as $name => $opts): ?>
    <label><?= e($name) ?></label>
    <select name="opt[<?= md5($name) ?>]" required><option value="">Choose…</option>
      <?php foreach ($opts as $o): ?><option value="<?= (int)$o['option_id'] ?>" <?= (int)($_POST['opt'][md5($name)] ?? 0) === (int)$o['option_id'] ? 'selected' : '' ?>><?= e($o['option_value']) ?><?= (float)$o['price_adjustment'] != 0 ? ' (' . ($o['price_adjustment'] > 0 ? '+' : '') . peso($o['price_adjustment']) . ')' : '' ?></option><?php endforeach; ?>
    </select>
  <?php endforeach; ?>
  <div class="row2"><div><label>Quantity (min <?= (int)$item['min_quantity'] ?>)</label><input type="number" name="quantity" min="<?= (int)$item['min_quantity'] ?>" value="<?= e($_POST['quantity'] ?? $item['min_quantity']) ?>" required></div>
  <div><label>Pick-up date</label><input type="date" name="pickup_date" min="<?= date('Y-m-d', strtotime('+' . (int)$item['lead_time_days'] . ' days')) ?>" value="<?= e($_POST['pickup_date'] ?? '') ?>" required></div></div>
  <div class="row2"><div><label>Event type (optional)</label><input name="event_type" placeholder="Birthday, Wedding…" value="<?= e($_POST['event_type'] ?? '') ?>"></div>
  <div><label>Event date (optional)</label><input type="date" name="event_date" value="<?= e($_POST['event_date'] ?? '') ?>"></div></div>
  <label>Text to print (optional)</label><textarea name="custom_text" rows="2"><?= e($_POST['custom_text'] ?? '') ?></textarea>
  <label>Design notes (optional)</label><textarea name="design_notes" rows="3" placeholder="Colors, theme, characters…"><?= e($_POST['design_notes'] ?? '') ?></textarea>
  <label>Upload a design (optional)</label><input type="file" name="design_file" accept=".png,.jpg,.jpeg,.pdf"><div class="hint">PNG, JPG, or PDF, up to 5 MB.</div>
  <label>Other notes (optional)</label><textarea name="notes" rows="2"><?= e($_POST['notes'] ?? '') ?></textarea>
  <p class="hint mt">The final price is computed by the system from the options you choose. Pick-up is at the shop only.</p>
  <button class="btn mt">Place order</button> <a class="btn ghost mt" href="catalog.php">Back</a>
</form>
<?php page_end();
