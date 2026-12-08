<?php
require __DIR__ . '/includes/functions.php';
if (current_user()) redirect('index.php');
$errs = []; $f = ['first_name'=>'','last_name'=>'','username'=>'','email'=>'','phone'=>'','address'=>''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');
    $pw = $_POST['password'] ?? ''; $pw2 = $_POST['password2'] ?? '';
    if ($f['first_name'] === '' || $f['last_name'] === '') $errs[] = 'First and last name are required.';
    if (!preg_match('/^[A-Za-z0-9._-]{4,30}$/', $f['username'])) $errs[] = 'Username must be 4-30 letters, numbers, dot, dash or underscore.';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errs[] = 'Please enter a valid email.';
    if (strlen($pw) < 8) $errs[] = 'Password must be at least 8 characters.';
    if ($pw !== $pw2) $errs[] = 'Passwords do not match.';
    if (!$errs) {
        $st = db()->prepare('SELECT 1 FROM users WHERE username = ? OR email = ?');
        $st->execute([$f['username'], $f['email']]);
        if ($st->fetch()) $errs[] = 'That username or email is already used.';
    }
    if (!$errs) {
        db()->prepare("INSERT INTO users (role, username, email, password_hash, first_name, last_name, phone, address, status, registered_via)
                       VALUES ('client',?,?,?,?,?,?,?,'active','self_signup')")
            ->execute([$f['username'], $f['email'], password_hash($pw, PASSWORD_DEFAULT), $f['first_name'], $f['last_name'], $f['phone'] ?: null, $f['address'] ?: null]);
        flash('ok', 'Account created. You can sign in now.');
        redirect('login.php');
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign up · <?= e(APP_NAME) ?></title><link rel="stylesheet" href="assets/style.css"></head><body>
<div class="auth"><div class="card"><h1 style="color:#d6336c">Create your account</h1><p class="sub">Order and reserve from <?= e(APP_NAME) ?></p>
<?php foreach ($errs as $m): ?><div class="alert error"><?= e($m) ?></div><?php endforeach; ?>
<form method="post"><?= csrf_field() ?>
  <div class="row2"><div><label>First name</label><input name="first_name" required value="<?= e($f['first_name']) ?>"></div>
  <div><label>Last name</label><input name="last_name" required value="<?= e($f['last_name']) ?>"></div></div>
  <label>Username</label><input name="username" required value="<?= e($f['username']) ?>">
  <label>Email</label><input type="email" name="email" required value="<?= e($f['email']) ?>">
  <label>Phone (optional)</label><input name="phone" value="<?= e($f['phone']) ?>">
  <label>Address (optional)</label><input name="address" value="<?= e($f['address']) ?>">
  <div class="row2"><div><label>Password</label><input type="password" name="password" required></div>
  <div><label>Confirm password</label><input type="password" name="password2" required></div></div>
  <button class="btn" style="width:100%;margin-top:18px">Sign up</button>
</form><p class="hint" style="text-align:center;margin-top:14px">Already have an account? <a href="login.php">Sign in</a></p></div></div></body></html>
