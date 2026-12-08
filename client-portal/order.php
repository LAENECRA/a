<?php
require __DIR__ . '/includes/functions.php';
$u = require_client(); $pdo = db(); $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM orders WHERE order_id = ? AND client_id = ?'); $st->execute([$id, $u['user_id']]); $o = $st->fetch();
if (!$o) { flash('error', 'Order not found.'); redirect('orders.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel') {
    csrf_check();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT status FROM orders WHERE order_id = ? AND client_id = ? FOR UPDATE'); $st->execute([$id, $u['user_id']]);
        $cur = $st->fetchColumn(); $paid = money_summary('order', $id)['paid'];
        if ($cur !== 'pending') throw new RuntimeException('This order can no longer be cancelled.');
        if ($paid > 0) throw new RuntimeException('You can no longer cancel because a payment was already made. Refunds are not offered.');
        $pdo->prepare("UPDATE orders SET status='cancelled' WHERE order_id = ?")->execute([$id]);
        $pdo->prepare("INSERT INTO order_status_history (order_id, old_status, new_status, changed_by, remarks, changed_at) VALUES (?,?, 'cancelled', ?, 'Cancelled by client before payment', NOW())")
            ->execute([$id, $cur, $u['user_id']]);
        $pdo->commit(); flash('ok', 'Order cancelled.');
    } catch (RuntimeException $x) { $pdo->rollBack(); flash('error', $x->getMessage()); }
    redirect('order.php?id=' . $id);
}
$items = $pdo->prepare('SELECT oi.*, c.name FROM order_items oi JOIN order_catalog c ON c.catalog_id = oi.catalog_id WHERE oi.order_id = ?'); $items->execute([$id]); $items = $items->fetchAll();
$opt = $pdo->prepare('SELECT * FROM order_item_options WHERE order_item_id = ?');
$hist = $pdo->prepare('SELECT h.*, u.role FROM order_status_history h JOIN users u ON u.user_id = h.changed_by WHERE h.order_id = ? ORDER BY h.changed_at, h.history_id'); $hist->execute([$id]); $hist = $hist->fetchAll();
$pays = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY paid_at'); $pays->execute([$id]); $pays = $pays->fetchAll();
$m = money_summary('order', $id);
page_start('Order ' . $o['order_no'], 'orders.php');
?>
<p class="sub"><?= badge($o['status']) ?> &nbsp; <?= badge($o['payment_status']) ?> · Pick-up at the shop on <b><?= fmt_date($o['pickup_date']) ?></b><?= $o['event_type'] ? ' · ' . e($o['event_type']) . ' on ' . fmt_date($o['event_date']) : '' ?></p>
<div class="grid g2">
  <div>
    <div class="card"><h3>Items</h3>
    <?php foreach ($items as $i): $opt->execute([$i['order_item_id']]); ?>
      <div style="padding:8px 0;border-bottom:1px solid var(--line)"><b><?= e($i['name']) ?></b> × <?= (int)$i['quantity'] ?> <span class="mut">at <?= peso($i['unit_price']) ?> each</span>
        <div class="mut"><?php foreach ($opt->fetchAll() as $x) echo e($x['option_name'] . ': ' . $x['option_value']) . ' · '; ?></div>
        <?php if ($i['custom_text']): ?><div>Text: “<?= e($i['custom_text']) ?>”</div><?php endif; ?>
        <?php if ($i['design_notes']): ?><div class="mut">Design notes: <?= e($i['design_notes']) ?></div><?php endif; ?>
        <?php if ($i['design_file']): ?><div class="mut">Design file uploaded ✔</div><?php endif; ?>
      </div>
    <?php endforeach; ?></div>
    <div class="card mt"><h3>Order progress</h3><p class="s">Every status change is recorded.</p>
      <ul class="steps"><?php foreach ($hist as $h): ?><li><b><?= e(ucwords(str_replace('_', ' ', $h['new_status']))) ?></b> <span class="mut">· <?= e(date('M j, Y g:i A', strtotime($h['changed_at']))) ?></span><?= $h['remarks'] ? '<div class="mut">' . e($h['remarks']) . '</div>' : '' ?></li><?php endforeach; ?></ul></div>
  </div>
  <div>
    <div class="card"><h3>Payment</h3>
      <table><tr><td class="mut">Total</td><td class="right"><?= peso($m['total']) ?></td></tr><tr><td class="mut">Paid</td><td class="right"><?= peso($m['paid']) ?></td></tr>
      <tr><td><b>Balance</b></td><td class="right"><b><?= peso($m['balance']) ?></b></td></tr></table>
      <?php foreach ($pays as $p): ?><div class="hint">• <?= peso($p['amount']) ?> <?= e($p['payment_type']) ?> via <?= e($p['method']) ?> on <?= e(date('M j, Y', strtotime($p['paid_at']))) ?></div><?php endforeach; ?>
      <div class="mt">
        <?php if (!in_array($o['status'], ['cancelled', 'completed'], true) && $m['balance'] > 0): ?><a class="btn" href="pay.php?type=order&id=<?= $id ?>">Pay online</a><?php endif; ?>
        <?php if ($o['status'] === 'pending' && $m['paid'] <= 0): ?>
        <form method="post" style="display:inline" onsubmit="return confirm('Cancel this order?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="cancel"><button class="btn danger">Cancel order</button></form><?php endif; ?>
      </div>
      <p class="hint">You can cancel only before any payment. Once a payment is made, there is no cancellation and no refund.</p>
    </div>
  </div>
</div>
<?php page_end();
