<?php
require __DIR__ . '/includes/functions.php';
$u = require_client();
$token = $_GET['token'] ?? '';
$p = $_SESSION['pay_pending'][$token] ?? null;
if (!$p || PAYMONGO_SECRET_KEY === '') { flash('error', 'We could not find that payment. If you were charged, please contact the shop.'); redirect('payments.php'); }
$kind = $p['kind']; $id = (int)$p['id'];
$back = $kind === 'order' ? 'order.php?id=' . $id : 'reservation.php?id=' . $id;
try {
    $res = paymongo('GET', '/checkout_sessions/' . urlencode($p['sid']));
    $paid = null;
    foreach (($res['data']['attributes']['payments'] ?? []) as $pay) {
        if (($pay['attributes']['status'] ?? '') === 'paid') { $paid = $pay; break; }
    }
    if (!$paid) { flash('error', 'The payment was not completed. You have not been charged.'); redirect($back); }
    $src = $paid['attributes']['source']['type'] ?? '';
    $method = $src === 'gcash' ? 'gcash' : 'other';
    // Trust the amount PayMongo actually received
    $amount = ((int)($paid['attributes']['amount'] ?? 0)) / 100;
    if ($amount <= 0) $amount = (float)$p['amount'];
    $new = record_online_payment($kind, $id, $amount, $p['ptype'], $method, (string)($paid['id'] ?? ''));
    unset($_SESSION['pay_pending'][$token]);
    flash('ok', $new ? 'Payment of ' . peso($amount) . ' received. Thank you!' : 'This payment was already recorded.');
} catch (Throwable $t) {
    flash('error', 'We could not confirm the payment right now. Please check your payments page or contact the shop.');
}
redirect($back);
