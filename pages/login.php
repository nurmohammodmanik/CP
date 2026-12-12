<?php
// Login — role-based (root / reseller / user), brute-force lockout.
// Standalone panel: no Hestia password field, no API of any kind.
global $CFG;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $user = trim($_POST['username'] ?? '');
    $pass = (string)($_POST['password'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $st = db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE username=? AND success=0 AND at > datetime('now', '-' || ? || ' seconds')");
    $st->execute([$user, (int)$CFG['lockout_seconds']]);
    $fails = (int)$st->fetchColumn();
    if ($fails >= (int)$CFG['lockout_attempts']) {
        $error = 'Too many failed attempts. Try again in ' . (int)($CFG['lockout_seconds'] / 60) . ' minutes.';
    } else {
        $st = db()->prepare('SELECT * FROM whm_users WHERE username=?');
        $st->execute([$user]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        $ok = $row && password_verify($pass, $row['password_hash']);
        $log = db()->prepare('INSERT INTO login_attempts (username, ip, at, success) VALUES (?,?,datetime("now"),?)');
        $log->execute([$user, $ip, $ok ? 1 : 0]);
        if ($ok) {
            session_regenerate_id(true);
            $_SESSION['user'] = $row['username'];
            $_SESSION['role'] = $row['role'];
            $_SESSION['account_id'] = $row['account_id'];
            unset($_SESSION['view_as']);
            audit('login', $row['username'] . ' (' . $row['role'] . ')');
            redirect('index.php');
        }
        $error = 'Invalid username or password.';
    }
}
$port = (int)($_SERVER['SERVER_PORT'] ?? 0);
$isCpanelPort = $port === (int)($CFG['cpanel_port'] ?? 2099);
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login — <?= h($CFG['panel_name'] ?? '19IO Panel') ?></title>
<link rel="stylesheet" href="assets/style.css"></head><body>
<div class="login-wrap">
  <h1>19<span style="color:#0f6cbf">IO</span> Panel</h1>
  <p class="sub" style="text-align:center"><?= $isCpanelPort ? 'cPanel login — sign in to your hosting account' : 'WHM login — root, reseller or user' ?></p>
  <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <label>Username</label><input type="text" name="username" required autofocus>
    <label>Password</label><input type="password" name="password" required>
    <p style="margin-top:16px"><button class="btn primary" style="width:100%" type="submit">Log in</button></p>
  </form>
  <p class="sub" style="text-align:center;margin-top:12px">First run? Open <code>install.php</code> once to create the root user.</p>
</div></body></html>
