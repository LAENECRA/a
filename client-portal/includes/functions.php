<?php
require_once __DIR__ . '/../config.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
if (session_status() === PHP_SESSION_NONE) session_start();

/* ---------- basics ---------- */
function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function peso($n): string { return '₱' . number_format((float)$n, 2); }
function redirect(string $url): void { header('Location: ' . $url); exit; }
function flash(?string $type = null, ?string $msg = null) {
    if ($type !== null) { $_SESSION['flash'][] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400); exit('Invalid request. Please go back and try again.');
    }
}
function img_url(?string $path): string { return $path ? SHOP_FILES_URL . ltrim($path, '/') : ''; }
function base_url(): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
}
function fmt_date(?string $d): string { return $d ? date('M j, Y', strtotime($d)) : '-'; }

/* ---------- login / roles ---------- */
function current_user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $st = db()->prepare('SELECT user_id, role, username, email, first_name, last_name, phone, address, status FROM users WHERE user_id = ?');
            $st->execute([$_SESSION['uid']]);
            $row = $st->fetch();
            if ($row && $row['status'] === 'active' && $row['role'] === 'client') $u = $row;
            else unset($_SESSION['uid']);
        }
    }
    return $u;
}
function require_client(): array {
    $u = current_user();
    if (!$u) redirect('login.php');
    return $u;
}

/* ---------- numbering ---------- */
function next_number(string $table, string $col, string $prefix): string {
    $stamp = $prefix . '-' . date('Ymd') . '-';
    $st = db()->prepare("SELECT MAX($col) FROM $table WHERE $col LIKE ? FOR UPDATE");
    $st->execute([$stamp . '%']);
    $max = $st->fetchColumn();
    $n = $max ? ((int)substr($max, -4)) + 1 : 1;
    return $stamp . str_pad((string)$n, 4, '0', STR_PAD_LEFT);
}

/* ---------- reservations ---------- */
function release_hold(int $reservationId): void {
    db()->prepare('UPDATE product_variants v JOIN reservation_items ri ON ri.variant_id = v.variant_id
                   SET v.reserved_quantity = GREATEST(0, v.reserved_quantity - ri.quantity)
                   WHERE ri.reservation_id = ?')->execute([$reservationId]);
}
/** Marks reservations past their expiration date as expired and frees the held stock. */
function expire_reservations(): void {
    $pdo = db();
    $ids = $pdo->query("SELECT reservation_id FROM reservations
                        WHERE status IN ('pending','confirmed') AND expires_at < CURDATE()")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT reservation_id FROM reservations
                                 WHERE reservation_id = ? AND status IN ('pending','confirmed') FOR UPDATE");
            $st->execute([$id]);
            if (!$st->fetch()) { $pdo->rollBack(); continue; }
            release_hold((int)$id);
            $pdo->prepare("UPDATE reservations SET status = 'expired' WHERE reservation_id = ?")->execute([$id]);
            $pdo->commit();
        } catch (Throwable $t) { if ($pdo->inTransaction()) $pdo->rollBack(); }
    }
}

/* ---------- payments ---------- */
/** Returns [total, paid, balance] for an order or a reservation. */
function money_summary(string $kind, int $id): array {
    $pdo = db();
    if ($kind === 'order') {
        $st = $pdo->prepare('SELECT total_amount FROM orders WHERE order_id = ?');
        $st->execute([$id]);
        $total = (float)$st->fetchColumn();
        $st = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE order_id = ?');
    } else {
        $st = $pdo->prepare('SELECT COALESCE(SUM(subtotal),0) FROM reservation_items WHERE reservation_id = ?');
        $st->execute([$id]);
        $total = (float)$st->fetchColumn();
        $st = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM payments WHERE reservation_id = ?');
    }
    $st->execute([$id]);
    $paid = (float)$st->fetchColumn();
    return ['total' => $total, 'paid' => $paid, 'balance' => max(0, $total - $paid)];
}
function refresh_payment_status(string $kind, int $id): void {
    $m = money_summary($kind, $id);
    $status = $m['paid'] <= 0 ? 'unpaid' : ($m['paid'] >= $m['total'] ? 'paid' : 'partial');
    if ($kind === 'order') db()->prepare('UPDATE orders SET payment_status = ? WHERE order_id = ?')->execute([$status, $id]);
    else db()->prepare('UPDATE reservations SET payment_status = ? WHERE reservation_id = ?')->execute([$status, $id]);
}
function record_online_payment(string $kind, int $id, float $amount, string $ptype, string $method, string $ref): bool {
    $pdo = db();
    if ($ref !== '') {
        $dup = $pdo->prepare('SELECT 1 FROM payments WHERE reference_no = ?');
        $dup->execute([$ref]);
        if ($dup->fetch()) return false; // already recorded (page refreshed)
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO payments (order_id, reservation_id, amount, method, reference_no, payment_type, received_by, paid_at)
                       VALUES (?,?,?,?,?,?,NULL,NOW())')
            ->execute([$kind === 'order' ? $id : null, $kind === 'reservation' ? $id : null, $amount, $method, $ref ?: null, $ptype]);
        refresh_payment_status($kind, $id);
        $pdo->commit();
        return true;
    } catch (Throwable $t) { $pdo->rollBack(); throw $t; }
}

/* ---------- PayMongo ---------- */
function paymongo(string $method, string $path, ?array $body = null): array {
    $ch = curl_init('https://api.paymongo.com/v1' . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json',
            'Authorization: Basic ' . base64_encode(PAYMONGO_SECRET_KEY . ':')],
        CURLOPT_TIMEOUT => 30,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $res = curl_exec($ch);
    if ($res === false) throw new RuntimeException('Could not reach PayMongo.');
    curl_close($ch);
    return json_decode($res, true) ?: [];
}

/* ---------- display helpers ---------- */
function badge(string $s): string {
    $map = ['pending' => 'warn', 'confirmed' => 'info', 'in_production' => 'info', 'ready_for_pickup' => 'ok',
            'picked_up' => 'ok', 'completed' => 'ok', 'paid' => 'ok', 'partial' => 'warn', 'unpaid' => 'bad',
            'cancelled' => 'bad', 'expired' => 'muted'];
    return '<span class="badge ' . ($map[$s] ?? 'muted') . '">' . e(ucwords(str_replace('_', ' ', $s))) . '</span>';
}
function variant_label(array $v): string {
    return trim(implode(' · ', array_filter([$v['color'] ?? '', $v['size'] ?? '', $v['specification'] ?? ''])));
}

function page_start(string $title, string $active): void {
    $u = require_client();
    expire_reservations();
    $nav = [
        'OVERVIEW' => [['index.php', 'Dashboard', '🏠']],
        'READY-MADE ITEMS' => [['products.php', 'Browse Items', '🛍️'], ['reservations.php', 'My Reservations', '📌']],
        'MADE-TO-ORDER' => [['catalog.php', 'Order Catalog', '🎨'], ['orders.php', 'My Orders', '📦']],
        'ACCOUNT' => [['payments.php', 'Payments', '💳'], ['profile.php', 'My Profile', '👤'], ['logout.php', 'Log out', '🚪']],
    ];
    ?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title><link rel="stylesheet" href="assets/style.css"></head>
<body><div class="shell">
<aside class="side">
  <div class="brand"><span class="logo">🎈</span><b><?= e(APP_NAME) ?></b></div>
  <nav>
  <?php foreach ($nav as $group => $items): ?>
    <div class="grp"><?= e($group) ?></div>
    <?php foreach ($items as [$href, $label, $ico]): ?>
      <a href="<?= e($href) ?>" class="<?= $active === $href ? 'on' : '' ?>"><span><?= $ico ?></span><?= e($label) ?></a>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </nav>
  <div class="me"><span class="av"><?= e(strtoupper(substr($u['first_name'], 0, 1))) ?></span>
    <div><b><?= e($u['first_name'] . ' ' . $u['last_name']) ?></b><small>Client</small></div></div>
</aside>
<main class="main">
  <header class="top">
    <form action="products.php" method="get" class="search"><input name="q" placeholder="Search products…" value="<?= e($_GET['q'] ?? '') ?>"></form>
    <a class="btn" href="catalog.php">+ New Order</a>
    <span class="av"><?= e(strtoupper(substr($u['first_name'], 0, 1))) ?></span>
  </header>
  <section class="content">
    <?php foreach (flash() as [$t, $m]): ?><div class="alert <?= e($t) ?>"><?= e($m) ?></div><?php endforeach; ?>
    <h1><?= e($title) ?></h1>
<?php }
function page_end(): void { echo "  </section>\n</main></div></body></html>"; }
