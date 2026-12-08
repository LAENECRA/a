<?php
require __DIR__ . '/includes/functions.php';
$u = require_client();
page_start('Payments', 'payments.php');
$st = db()->prepare("SELECT p.*, o.order_no, r.reservation_no FROM payments p
    LEFT JOIN orders o ON o.order_id = p.order_id LEFT JOIN reservations r ON r.reservation_id = p.reservation_id
    WHERE o.client_id = ? OR r.client_id = ? ORDER BY p.paid_at DESC");
$st->execute([$u['user_id'], $u['user_id']]); $rows = $st->fetchAll();
?>
<p class="sub">Your payment history. Payments are final and non-refundable.</p>
<div class="card"><?php if (!$rows): ?><div class="empty">No payments yet.</div><?php else: ?>
<table><tr><th>Date</th><th>For</th><th>Type</th><th>Method</th><th>Reference</th><th class="right">Amount</th></tr>
<?php foreach ($rows as $p): ?><tr><td><?= e(date('M j, Y g:i A', strtotime($p['paid_at']))) ?></td>
<td><?php if ($p['order_id']): ?><a href="order.php?id=<?= (int)$p['order_id'] ?>"><?= e($p['order_no']) ?></a><?php else: ?><a href="reservation.php?id=<?= (int)$p['reservation_id'] ?>"><?= e($p['reservation_no']) ?></a><?php endif; ?></td>
<td><?= e(ucfirst($p['payment_type'])) ?></td><td><?= e(strtoupper(str_replace('_', ' ', $p['method']))) ?></td><td><?= e($p['reference_no'] ?? '-') ?></td><td class="right"><?= peso($p['amount']) ?></td></tr><?php endforeach; ?></table><?php endif; ?></div>
<?php page_end();
