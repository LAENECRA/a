<?php
require __DIR__ . '/includes/functions.php';
$u = require_client(); $pdo = db(); $errs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'profile') {
        $fn = trim($_POST['first_name'] ?? ''); $ln = trim($_POST['last_name'] ?? ''); $em = trim($_POST['email'] ?? '');
        if ($fn === '' || $ln === '') $errs[] = 'First and last name are required.';
        if (!filter_var($em, FILTER_VALIDATE_EMAIL)) $errs[] = 'Please enter a valid email.';
        if (!$errs) { $c = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND user_id <> ?'); $c->execute([$em, $u['user_id']]); if ($c->fetch()) $errs[] = 'That email is already used.'; }
        if (!$errs) {
            $pdo->prepare('UPDATE users SET first_name=?, last_name=?, email=?, phone=?, address=? WHERE user_id=?')
                ->execute([$fn, $ln, $em, trim($_POST['phone'] ?? '') ?: null, trim($_POST['address'] ?? '') ?: null, $u['user_id']]);
            flash('ok', 'Profile updated.'); redirect('profile.php');
        }
    } elseif (($_POST['action'] ?? '') === 'password') {
        $st = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ?'); $st->execute([$u['user_id']]);
        $new = $_POST['new_password'] ?? '';
        if (!password_verify($_POST['current_password'] ?? '', $st->fetchColumn())) $errs[] = 'Current password is wrong.';
        elseif (strlen($new) < 8) $errs[] = 'New password must be at least 8 characters.';
        elseif ($new !== ($_POST['new_password2'] ?? '')) $errs[] = 'New passwords do not match.';
        else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $u['user_id']]);
            session_regenerate_id(true); flash('ok', 'Password changed.'); redirect('profile.php');
        }
    }
}
page_start('My Profile', 'profile.php');
?>
<?php foreach ($errs as $m): ?><div class="alert error"><?= e($m) ?></div><?php endforeach; ?>
<div class="grid two">
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="profile"><h3>Account details</h3><p class="s">Username: <?= e($u['username']) ?></p>
  <div class="row2"><div><label>First name</label><input name="first_name" value="<?= e($u['first_name']) ?>" required></div><div><label>Last name</label><input name="last_name" value="<?= e($u['last_name']) ?>" required></div></div>
  <label>Email</label><input type="email" name="email" value="<?= e($u['email']) ?>" required>
  <label>Phone</label><input name="phone" value="<?= e($u['phone']) ?>"><label>Address</label><input name="address" value="<?= e($u['address']) ?>">
  <button class="btn mt">Save changes</button></form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="password"><h3>Change password</h3><p class="s">Use at least 8 characters.</p>
  <label>Current password</label><input type="password" name="current_password" required>
  <label>New password</label><input type="password" name="new_password" required><label>Confirm new password</label><input type="password" name="new_password2" required>
  <button class="btn mt">Change password</button></form>
</div>
<?php page_end();
