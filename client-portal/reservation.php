<?php
require __DIR__ . '/includes/functions.php';
$u = require_client(); $pdo = db(); $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM reservations WHERE reservation_id = ? AND client_id = ?'); $st->execute([$id, $u['user_id']]);
$r = $st->fetch();
if (!$r) { flash('error', 'Reservation not found.'); redirect('reservations.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    csrf_check();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT status FROM reservations WHERE reservation_id = ? AND client_id = ? FOR UPDATE'); $st->execute([$id, $u['user_id']]);
        $cur = $st->fetchColumn();
        $paid = money_summary('reservation', $id)['paid'];
        if (!in_array($cur, ['pending', 'confirmed'], true)) throw new RuntimeException('This reservation can no longer be cancelled.');
        if ($paid > 0) throw new RuntimeException('You can no longer cancel because a payment was already made. Refunds are not offered.');
        release_hold($id);
        $pdo->prepare("UPDATE reservations SET status='cancelled' WHERE reservation_id = ?")->execute([$id]);
        $pdo->commit(); flash('ok', 'Reservation cancelled. The items were released.');
    } catch (RuntimeException $x) { $pdo->rollBack(); flash('error', $x->getMessage()); }
    redirect('reservation.php?id=' . $id);
}
$items = $pdo->prepare('SELECT ri.*, p.name, v.color, v.size, v.specification FROM reservation_items ri JOIN product_variants v ON v.variant_id=ri.variant_id JOIN products p ON p.product_id=v.product_id WHERE ri.reservation_id = ?');
$items->execute([$id]); $items = $items->fetchAll();
$m = money_summary('reservation', $id);
$open = in_array($r['status'], ['pending', 'confirmed'], true);
page_start('Reservation ' . $r['reservation_no'], 'reservations.php');
?>
<p class="sub"><?= badge($r['status']) ?> &nbsp; <?= badge($r['payment_status']) ?></p>
<div class="grid g2">
  <div class="card"><h3>Items held</h3><p class="s">Stock is held for you, not removed, until you pick it up.</p>
    <table><tr><th>Item</th><th>Qty</th><th class="right">Price</th><th class="right">Subtotal</th></tr>
    <?php foreach ($items as $i): ?><tr><td><?= e($i['name']) ?><div class="mut"><?= e(variant_label($i)) ?></div></td><td><?= (int)$i['quantity'] ?></td><td class="right"><?= peso($i['unit_price']) ?></td><td class="right"><?= peso($i['subtotal']) ?></td></tr><?php endforeach; ?></table>
    <?php if ($r['notes']): ?><p class="mut mt">Your notes: <?= e($r['notes']) ?></p><?php endif; ?></div>
  <div class="card"><h3>Details</h3>
    <table><tr><td class="mut">Pick-up date</td><td class="right"><?= fmt_date($r['pickup_date']) ?></td></tr>
    <tr><td class="mut">Held until</td><td class="right"><?= fmt_date($r['expires_at']) ?></td></tr>
    <tr><td class="mut">Total</td><td class="right"><?= peso($m['total']) ?></td></tr>
    <tr><td class="mut">Paid</td><td class="right"><?= peso($m['paid']) ?></td></tr>
    <tr><td><b>Balance</b></td><td class="right"><b><?= peso($m['balance']) ?></b></td></tr></table>
    <div class="mt">
      <?php if ($open && $m['balance'] > 0): ?><a class="btn" href="pay.php?type=reservation&id=<?= $id ?>">Pay online</a><?php endif; ?>
      <?php if ($open && $m['paid'] <= 0): ?>
      <form method="post" style="display:inline" onsubmit="return confirm('Cancel this reservation?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cancel"><button class="btn danger">Cancel</button></form>
      <?php endif; ?>
    </div>
    <?php if ($open && $m['paid'] > 0): ?><p class="hint">A payment was recorded, so this reservation can no longer be cancelled. No refunds.</p><?php endif; ?>
    <p class="hint">Bring your reservation number when you pick up at the shop. If it is not picked up by the held-until date, it expires and the items are released.</p>
  </div>
</div>
<?php page_end();
