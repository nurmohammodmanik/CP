<?php
// Tweak Settings (root only) — panel behaviour stored in the settings table.
// NOTE: the WHM / cPanel / Webmail ports are vhost listen ports. Changing
// them here only changes what the panel displays; the web server vhost and
// firewall must be changed too (see README "Ports & vhosts").
require_role('root');
require_once __DIR__ . '/../lib/layout.php';
$msg = ''; $err = '';
$editable = [
    'panel_name' => 'Panel name',
    'default_disk_mb' => 'Default disk quota (MB) for new accounts',
    'default_bw_mb' => 'Default bandwidth quota (MB) for new accounts',
    'backup_keep_days' => 'Backup keep (days)',
    'suspend_reason_default' => 'Default suspend reason (shown in audit log)',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = db()->prepare('REPLACE INTO settings (key, value) VALUES (?, ?)');
    foreach ($editable as $k => $label) {
        if (isset($_POST[$k])) $st->execute([$k, trim((string)$_POST[$k])]);
    }
    audit('tweak_settings', 'settings updated');
    $msg = 'Settings saved.';
}
page_head('Tweak Settings', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Tweak Settings</h1>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<?php foreach ($editable as $k => $label): ?>
<label><?= h($label) ?></label>
<input type="text" name="<?= h($k) ?>" value="<?= h(setting($k)) ?>">
<?php endforeach; ?>
<p style="margin-top:14px"><button class="btn primary" type="submit">Save Settings</button></p>
</form>
<h2>Ports (display only — change in the web server, not here)</h2>
<table>
<tr><th>Service</th><th>Port</th><th>Where it is set</th></tr>
<tr><td>WHM (root / reseller)</td><td><?= (int)($CFG['whm_port'] ?? 3099) ?></td><td>config.php <code>whm_port</code> + web server vhost + firewall</td></tr>
<tr><td>cPanel (user)</td><td><?= (int)($CFG['cpanel_port'] ?? 2099) ?></td><td>config.php <code>cpanel_port</code> + web server vhost + firewall</td></tr>
<tr><td>Webmail</td><td><?= (int)($CFG['webmail_port'] ?? 2065) ?></td><td>config.php <code>webmail_port</code> + redirect to <code>webmail_url</code></td></tr>
<tr><td>Server IP</td><td><?= h($CFG['server_ip'] ?? '') ?></td><td>config.php <code>server_ip</code></td></tr>
</table>
<p class="sub">Session lifetime: <?= (int)($CFG['session_lifetime'] ?? 7200) ?>s &middot; Lockout: <?= (int)($CFG['lockout_attempts'] ?? 5) ?> failed logins = <?= (int)($CFG['lockout_seconds'] ?? 600) ?>s lockout — both set in config.php. Terminal roles: <?= h(implode(', ', (array)($CFG['terminal_roles'] ?? ['root']))) ?>.</p>
<?php page_foot(); ?>
