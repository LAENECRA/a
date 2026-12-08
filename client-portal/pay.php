<?php
require __DIR__ . '/includes/functions.php';
$u = require_client(); $pdo = db();
$kind = ($_GET['type'] ?? $_POST['type'] ?? '') === 'reservation' ? 'reservation' : 'order';
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($kind === 'order') {
    $st = $pdo->prepare('SELECT order_id id, order_no no, status FROM orders WHERE order_id = ? AND client_id = ?'); $closed = ['cancelled', 'completed']; $back = 'order.php?id=' . $id;
} else {
    $st = $pdo->prepare('SELECT reservation_id id, reservation_no no, status FROM reservations WHERE reservation_id = ? AND client_id = ?'); $closed = ['cancelled', 'expired', 'picked_up']; $back = 'reservation.php?id=' . $id;
}
$st->execute([$id, $u['user_id']]); $rec = $st->fetch();
if (!$rec || in_array($rec['status'], $closed, true)) { flash('error', 'Payment is not available for this record.'); redirect($kind === 'order' ? 'orders.php' : 'reservations.php'); }
$m = money_summary($kind, $id);
if ($m['balance'] <= 0) { flash('info', 'Nothing left to pay. Thank you!'); redirect($back); }

$err = '';
$downAmt = min($m['balance'], round($m['total'] * DOWNPAYMENT_PERCENT / 100, 2));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ptype = $_POST['payment_type'] ?? '';
    if ($ptype === 'downpayment' && $m['paid'] <= 0) $amt = $downAmt;
    elseif ($ptype === 'partial') $amt = round((float)($_POST['amount'] ?? 0), 2);
    elseif ($ptype === 'full') $amt = $m['balance'];
    else { $amt = 0; $ptype = ''; }
    if ($ptype === '' || $amt <= 0) $err = 'Please choose a payment option and a valid amount.';
    elseif ($amt > $m['balance'] + 0.001) $err = 'The amount is more than your balance of ' . peso($m['balance']) . '.';
    else {
        $token = bin2hex(random_bytes(16));
        $desc = ($kind === 'order' ? 'Order ' : 'Reservation ') . $rec['no'] . ' (' . $ptype . ')';
        if (PAYMONGO_SECRET_KEY !== '') {
            try {
                $res = paymongo('POST', '/checkout_sessions', ['data' => ['attributes' => [
                    'send_email_receipt' => false, 'show_description' => true, 'show_line_items' => true,
                    'description' => $desc, 'reference_number' => $rec['no'],
                    'line_items' => [['currency' => 'PHP', 'amount' => (int)round($amt * 100), 'name' => $desc, 'quantity' => 1]],
                    'payment_method_types' => ['gcash', 'paymaya', 'card'],
                    'success_url' => base_url() . '/payment_return.php?token=' . $token,
                    'cancel_url' => base_url() . '/' . $back,
                ]]]);
                $sid = $res['data']['id'] ?? null; $url = $res['data']['attributes']['checkout_url'] ?? null;
                if (!$sid || !$url) throw new RuntimeException('PayMongo did not return a checkout link.');
                $_SESSION['pay_pending'][$token] = ['sid' => $sid, 'kind' => $kind, 'id' => $id, 'amount' => $amt, 'ptype' => $ptype];
                redirect($url);
            } catch (RuntimeException $x) { $err = 'Online payment is unavailable right now: ' . $x->getMessage(); }
        } elseif (ALLOW_DEMO_PAYMENTS && isset($_POST['demo'])) {
            record_online_payment($kind, $id, $amt, $ptype, 'other', 'DEMO-' . strtoupper(bin2hex(random_bytes(5))));
            flash('ok', 'Demo payment of ' . peso($amt) . ' recorded (testing only).');
            redirect($back);
        } else $err = 'Online payment is not set up yet. Please pay at the shop.';
    }
}
page_start('Pay ' . ($kind === 'order' ? 'Order ' : 'Reservation ') . $rec['no'], $kind === 'order' ? 'orders.php' : 'reservations.php');
?>
<p class="sub">Secure online payment. Payments are not refundable and cannot be cancelled once made.</p>
<?php if ($err): ?><div class="alert error"><?= e($err) ?></div><?php endif; ?>
<?php if (PAYMONGO_SECRET_KEY === ''): ?><div class="alert info">PayMongo is not connected yet.<?= ALLOW_DEMO_PAYMENTS ? ' The button below records a demo payment for testing only.' : '' ?></div><?php endif; ?>
<form method="post" class="card" style="max-width:560px"><?= csrf_field() ?><input type="hidden" name="type" value="<?= e($kind) ?>"><input type="hidden" name="id" value="<?= $id ?>">
  <table><tr><td class="mut">Total</td><td class="right"><?= peso($m['total']) ?></td></tr><tr><td class="mut">Already paid</td><td class="right"><?= peso($m['paid']) ?></td></tr>
  <tr><td><b>Balance</b></td><td class="right"><b><?= peso($m['balance']) ?></b></td></tr></table>
  <label>Payment option</label>
  <?php if ($m['paid'] <= 0): ?><label style="font-weight:400"><input type="radio" name="payment_type" value="downpayment" style="width:auto" checked> Downpayment (<?= DOWNPAYMENT_PERCENT ?>%) · <?= peso($downAmt) ?></label><?php endif; ?>
  <label style="font-weight:400"><input type="radio" name="payment_type" value="partial" style="width:auto" <?= $m['paid'] > 0 ? 'checked' : '' ?>> Partial payment</label>
  <input type="number" step="0.01" min="1" max="<?= e($m['balance']) ?>" name="amount" placeholder="Amount" style="margin:4px 0 8px 22px;width:200px">
  <label style="font-weight:400"><input type="radio" name="payment_type" value="full" style="width:auto"> Pay in full · <?= peso($m['balance']) ?></label>
  <div class="mt">
    <?php if (PAYMONGO_SECRET_KEY !== ''): ?><button class="btn">Continue to PayMongo</button>
    <?php elseif (ALLOW_DEMO_PAYMENTS): ?><button class="btn" name="demo" value="1">Record demo payment</button><?php endif; ?>
    <a class="btn ghost" href="<?= e($back) ?>">Back</a></div>
</form>
<?php page_end();
