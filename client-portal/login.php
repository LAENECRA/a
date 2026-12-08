<?php
require __DIR__ . '/includes/functions.php';
if (current_user()) redirect('index.php');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = trim($_POST['login'] ?? ''); $pw = $_POST['password'] ?? '';
    $st = db()->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
    $st->execute([$id, $id]);
    $u = $st->fetch();
    if (!$u || !password_verify($pw, $u['password_hash'])) $err = 'Wrong username/email or password.';
    elseif ($u['status'] !== 'active') $err = 'This account is inactive. Please contact the shop.';
    elseif ($u['role'] !== 'client') $err = 'This portal is for clients only. Please use the staff/admin portal.';
    else { session_regenerate_id(true); $_SESSION['uid'] = (int)$u['user_id']; redirect('index.php'); }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign in · <?= e(APP_NAME) ?></title><link rel="stylesheet" href="assets/style.css"></head><body>
<div class="auth"><div class="card">
  <div style="text-align:center"><span class="logo" style="display:inline-grid;width:44px;height:44px">🎈</span>
  <h1 style="color:#d6336c;margin-top:8px">Welcome back</h1><p class="sub">Sign in to your <?= e(APP_NAME) ?> client account</p></div>
  <?php foreach (flash() as [$t, $m]): ?><div class="alert <?= e($t) ?>"><?= e($m) ?></div><?php endforeach; ?>
  <?php if ($err): ?><div class="alert error"><?= e($err) ?></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Email or username</label><input name="login" required autofocus value="<?= e($_POST['login'] ?? '') ?>">
    <label>Password</label><input type="password" name="password" required>
    <button class="btn" style="width:100%;margin-top:18px">Sign in</button>
  </form>
  <p class="hint" style="text-align:center;margin-top:14px">No account yet? <a href="register.php">Sign up</a></p>
</div></div></body></html>
