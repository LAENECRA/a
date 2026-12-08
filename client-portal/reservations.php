<?php
require __DIR__ . '/includes/functions.php';
$u = require_client();
page_start('My Reservations', 'reservations.php');
$f = $_GET['status'] ?? '';
$ok = ['pending','confirmed','picked_up','cancelled','expired'];
$sql = "SELECT r.reservation_id, r.reservation_no, r.status, r.pickup_date, r.expires_at, r.payment_status,
               (SELECT COALESCE(SUM(subtotal),0) FROM reservation_items WHERE reservation_id=r.reservation_id) total,
               (SELECT GROUP_CONCAT(CONCAT(p.name,' x',ri.quantity) SEPARATOR ', ') FROM reservation_items ri
                  JOIN product_variants v ON v.variant_id=ri.variant_id JOIN products p ON p.product_id=v.product_id WHERE ri.reservation_id=r.reservation_id) items
        FROM reservations r WHERE r.client_id = ?";
$p = [$u['user_id']];
if (in_array($f, $ok, true)) { $sql .= ' AND r.status = ?'; $p[] = $f; }
$st = db()->prepare($sql . ' ORDER BY r.created_at DESC'); $st->execute($p); $rows = $st->fetchAll();
?>
<p class="sub">Ready-made items held for you at the shop.</p>
<div class="tabs"><a href="reservations.php" class="<?= $f === '' ? 'on' : '' ?>">All</a>
<?php foreach ($ok as $s): ?><a class="<?= $f === $s ? 'on' : '' ?>" href="?status=<?= $s ?>"><?= e(ucwords(str_replace('_', ' ', $s))) ?></a><?php endforeach; ?></div>
<div class="card"><?php if (!$rows): ?><div class="empty">No reservations found. <a href="products.php">Browse items</a></div><?php else: ?>
<table><tr><th>No.</th><th>Items</th><th>Pick-up</th><th>Held until</th><th>Total</th><th>Payment</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['reservation_no']) ?></td><td><?= e($r['items']) ?></td><td><?= fmt_date($r['pickup_date']) ?></td><td><?= fmt_date($r['expires_at']) ?></td>
<td><?= peso($r['total']) ?></td><td><?= badge($r['payment_status']) ?></td><td><?= badge($r['status']) ?></td><td class="right"><a href="reservation.php?id=<?= (int)$r['reservation_id'] ?>">View</a></td></tr><?php endforeach; ?></table><?php endif; ?></div>
<?php page_end();
