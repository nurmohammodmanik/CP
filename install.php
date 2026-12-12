<?php
// 19IO Panel (combined) installer — run ONCE in the browser, then DELETE this file.
// Checks PHP extensions, creates the SQLite DB, creates the first ROOT user,
// registers the bundled sample plugin, seeds the page templates, and creates
// the panel home + vhost/cron storage folders.
// No passwords are written anywhere except the hashed root password in SQLite.
// No API keys, no external service — this panel is fully standalone.
$checks = [];
$checks['PHP >= 8.2'] = version_compare(PHP_VERSION, '8.2.0', '>=');
foreach (['pdo_sqlite', 'zip', 'mbstring', 'json', 'openssl'] as $ext) $checks['extension ' . $ext] = extension_loaded($ext);
$checks['storage/ writable'] = is_writable(__DIR__ . '/storage') || @mkdir(__DIR__ . '/storage', 0750, true);
$checks['files/templates/ writable'] = is_writable(__DIR__ . '/files/templates') || @mkdir(__DIR__ . '/files/templates', 0755, true);
$checks['config.php exists'] = file_exists(__DIR__ . '/config.php');
$done = ''; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($checks['config.php exists'])) {
    $user = trim($_POST['username'] ?? '');
    $pass = (string)($_POST['password'] ?? '');
    if ($user === '' || strlen($pass) < 8) $error = 'Username required, password at least 8 characters.';
    else {
        require __DIR__ . '/lib/bootstrap.php';
        $st = db()->prepare("SELECT COUNT(*) FROM whm_users WHERE role='root'");
        $st->execute();
        if ((int)$st->fetchColumn() > 0) $error = 'A root user already exists. Delete install.php — the panel is already installed.';
        else {
            $st = db()->prepare("INSERT INTO whm_users (username, password_hash, role, created_at) VALUES (?,?, 'root', ?)");
            $st->execute([$user, password_hash($pass, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
            ensure_templates();
            $n = plugin_scan();
            // Panel home + storage folders.
            @mkdir(rtrim($CFG['home_path'], '/'), 0755, true);
            sites_vhosts_dir();
            sites_cron_dir();
            $done = 'Root user "' . $user . '" created. ' . $n . ' plugin(s) registered. DELETE install.php now, then log in at index.php (WHM port ' . (int)($CFG['whm_port'] ?? 3099) . ', cPanel port ' . (int)($CFG['cpanel_port'] ?? 2099) . ').';
        }
    }
}
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Install — 19IO Panel</title>
<link rel="stylesheet" href="assets/style.css"></head><body>
<div class="login-wrap" style="max-width:520px">
<h1>19IO Panel — Install</h1>
<ul><?php foreach ($checks as $k => $v): ?><li><?= $v ? 'OK' : 'FAIL' ?> <?= htmlspecialchars($k) ?></li><?php endforeach; ?></ul>
<?php if (!$checks['config.php exists']): ?><div class="error">Copy <code>config.php.example</code> to <code>config.php</code> and set <code>home_path</code> / <code>server_ip</code> first (see README.md).</div>
<?php elseif ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div>
<?php elseif ($done): ?><div class="flash"><?= htmlspecialchars($done) ?></div>
<?php else: ?>
<form method="post">
<label>Root username</label><input type="text" name="username" required>
<label>Root password (min 8 chars)</label><input type="password" name="password" required>
<p style="margin-top:14px"><button class="btn primary" type="submit">Create Root User</button></p>
</form><?php endif; ?>
<p class="sub">After install: delete <code>install.php</code> from the server.</p>
</div></body></html>
