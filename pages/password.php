<?php
// Password Modification — change your own WHM/cPanel login password.
// (Changing a hosting account's password is on the Accounts page.)
require_login();
require_once __DIR__ . '/../lib/layout.php';
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $st = db()->prepare('SELECT * FROM whm_users WHERE username=?');
    $st->execute([current_user()]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row || !password_verify($cur, $row['password_hash'])) $err = 'Current password is wrong.';
    elseif (strlen($new) < 8) $err = 'New password must be at least 8 characters.';
    else {
        $st = db()->prepare('UPDATE whm_users SET password_hash=? WHERE username=?');
        $st->execute([password_hash($new, PASSWORD_DEFAULT), current_user()]);
        audit('password_change', (string)current_user());
        $msg = 'Your password has been changed.';
    }
}
page_head('Password Modification', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Password Modification</h1>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<label>Current password</label><input type="password" name="current" required>
<label>New password (min 8 chars)</label><input type="password" name="new" required>
<p style="margin-top:14px"><button class="btn primary" type="submit">Change Password</button></p>
</form>
<?php page_foot(); ?>
