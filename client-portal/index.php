<?php
require __DIR__ . '/includes/functions.php';
$u = require_client(); $uid = (int)$u['user_id']; $pdo = db();
page_start('Dashboard', 'index.php');

$q = fn($sql, $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s; })();
$activeRes = (int)$q("SELECT COUNT(*) FROM reservations WHERE client_id=? AND status IN ('pending','confirmed')", [$uid])->fetchColumn();
$openOrders = (int)$q("SELECT COUNT(*) FROM orders WHERE client_id=? AND status NOT IN ('completed','cancelled')", [$uid])->fetchColumn();
$balRes = (float)$q("SELECT COALESCE(SUM(GREATEST(0, t.total - COALESCE(p.paid,0))),0) FROM
    (SELECT r.reservation_id, SUM(ri.subtotal) total FROM reservations r JOIN reservation_items ri ON ri.reservation_id=r.reservation_id
     WHERE r.client_id=? AND r.status IN ('pending','confirmed') GROUP BY r.reservation_id) t
    LEFT JOIN (SELECT reservation_id, SUM(amount) paid FROM payments GROUP BY reservation_id) p ON p.reservation_id=t.reservation_id", [$uid])->fetchColumn();
$balOrd = (float)$q("SELECT COALESCE(SUM(GREATEST(0, o.total_amount - COALESCE(p.paid,0))),0) FROM orders o
    LEFT JOIN (SELECT order_id, SUM(amount) paid FROM payments GROUP BY order_id) p ON p.order_id=o.order_id
    WHERE o.client_id=? AND o.status NOT IN ('completed','cancelled')", [$uid])->fetchColumn();
$soon = (int)$q("SELECT (SELECT COUNT(*) FROM reservations WHERE client_id=? AND status IN ('pending','confirmed') AND pickup_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY))
               + (SELECT COUNT(*) FROM orders WHERE client_id=? AND status NOT IN ('completed','cancelled') AND pickup_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY))", [$uid, $uid])->fetchColumn();
$recentRes = $q("SELECT reservation_no, status, pickup_date, reservation_id FROM reservations WHERE client_id=? ORDER BY created_at DESC LIMIT 5", [$uid])->fetchAll();
$recentOrd = $q("SELECT order_no, status, pickup_date, total_amount, order_id FROM orders WHERE client_id=? ORDER BY created_at DESC LIMIT 5", [$uid])->fetchAll();
?>
<p class="sub">Overview of your reservations, custom orders, and payments.</p>
<div class="grid g4">
  <div class="card stat"><div><small>Active Reservations</small><b><?= $activeRes ?></b></div><span class="ico">📌</span></div>
  <div class="card stat"><div><small>Open Custom Orders</small><b><?= $openOrders ?></b></div><span class="ico">📦</span></div>
  <div class="card stat"><div><small>Balance Due</small><b><?= peso($balRes + $balOrd) ?></b></div><span class="ico">💳</span></div>
  <div class="card stat"><div><small>Pick-ups in 7 days</small><b><?= $soon ?></b></div><span class="ico">🗓️</span></div>
</div>

<div class="grid two mt">
  <div class="info-box" style="margin:0"><b>Reserve a ready-made item</b><br>Pick an item from the shop's stock. We hold it for you until your pick-up date. <a href="products.php">Browse items →</a></div>
  <div class="info-box" style="margin:0"><b>Order a custom item</b><br>Souvenirs, tarpaulins, and invitations made for your event. <a href="catalog.php">Open the order catalog →</a></div>
</div>

<div class="grid two mt">
  <div class="card"><h3>My Reservations</h3><p class="s">Ready-made items held for you</p>
    <?php if (!$recentRes): ?><div class="empty">No reservations yet.</div><?php else: ?>
    <table><tr><th>No.</th><th>Pick-up</th><th>Status</th><th></th></tr>
    <?php foreach ($recentRes as $r): ?><tr><td><?= e($r['reservation_no']) ?></td><td><?= fmt_date($r['pickup_date']) ?></td><td><?= badge($r['status']) ?></td><td class="right"><a href="reservation.php?id=<?= (int)$r['reservation_id'] ?>">View</a></td></tr><?php endforeach; ?></table><?php endif; ?></div>
  <div class="card"><h3>My Custom Orders</h3><p class="s">Made-to-order items</p>
    <?php if (!$recentOrd): ?><div class="empty">No orders yet.</div><?php else: ?>
    <table><tr><th>No.</th><th>Total</th><th>Status</th><th></th></tr>
    <?php foreach ($recentOrd as $o): ?><tr><td><?= e($o['order_no']) ?></td><td><?= peso($o['total_amount']) ?></td><td><?= badge($o['status']) ?></td><td class="right"><a href="order.php?id=<?= (int)$o['order_id'] ?>">View</a></td></tr><?php endforeach; ?></table><?php endif; ?></div>
</div>
<?php page_end();
