<?php
require __DIR__ . '/includes/functions.php';
$u = require_client();
page_start('My Orders', 'orders.php');
$f = $_GET['status'] ?? ''; $ok = ['pending', 'confirmed', 'in_production', 'ready_for_pickup', 'completed', 'cancelled'];
$sql = "SELECT o.order_id, o.order_no, o.status, o.payment_status, o.total_amount, o.pickup_date, o.event_date,
        (SELECT GROUP_CONCAT(CONCAT(c.name,' x',oi.quantity) SEPARATOR ', ') FROM order_items oi JOIN order_catalog c ON c.catalog_id=oi.catalog_id WHERE oi.order_id=o.order_id) items
        FROM orders o WHERE o.client_id = ?";
$p = [$u['user_id']];
if (in_array($f, $ok, true)) { $sql .= ' AND o.status = ?'; $p[] = $f; }
$st = db()->prepare($sql . ' ORDER BY o.created_at DESC'); $st->execute($p); $rows = $st->fetchAll();
?>
<p class="sub">Custom, made-to-order items you requested.</p>
<div class="tabs"><a href="orders.php" class="<?= $f === '' ? 'on' : '' ?>">All</a>
<?php foreach ($ok as $s): ?><a class="<?= $f === $s ? 'on' : '' ?>" href="?status=<?= $s ?>"><?= e(ucwords(str_replace('_', ' ', $s))) ?></a><?php endforeach; ?></div>
<div class="card"><?php if (!$rows): ?><div class="empty">No orders found. <a href="catalog.php">Open the order catalog</a></div><?php else: ?>
<table><tr><th>No.</th><th>Items</th><th>Event</th><th>Pick-up</th><th>Total</th><th>Payment</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['order_no']) ?></td><td><?= e($r['items']) ?></td><td><?= fmt_date($r['event_date']) ?></td><td><?= fmt_date($r['pickup_date']) ?></td>
<td><?= peso($r['total_amount']) ?></td><td><?= badge($r['payment_status']) ?></td><td><?= badge($r['status']) ?></td><td class="right"><a href="order.php?id=<?= (int)$r['order_id'] ?>">View</a></td></tr><?php endforeach; ?></table><?php endif; ?></div>
<?php page_end();
