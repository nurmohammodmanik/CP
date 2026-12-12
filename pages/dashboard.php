<?php
// Role-based dashboard.
// Root: server-wide (all accounts, server stats, plugins, pending vhosts).
// Reseller: only their own accounts. User (or root viewing as a user):
// cPanel style — General Information FIRST, Statistics directly BELOW it
// (the user's correction: statistics must sit below General Information,
// on desktop and mobile alike), then the tool grid.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$role = current_role();
$va = view_as_account();
$port = (int)($_SERVER['SERVER_PORT'] ?? 0);
$isCpanelPort = $port === (int)($CFG['cpanel_port'] ?? 2099);
$accts = visible_accounts();
$active = count(array_filter($accts, fn($a) => $a['status'] === 'active'));
$susp = count(array_filter($accts, fn($a) => $a['status'] === 'suspended'));
$home = $CFG['home_path'];
$free = @disk_free_space($home); $total = @disk_total_space($home);
$load = function_exists('sys_getloadavg') ? sys_getloadavg() : false;
$plugins = plugin_list();
$enabledPlugins = count(array_filter($plugins, fn($p) => (int)$p['enabled']));
$resellers = 0;
if ($role === 'root') {
    $resellers = (int)db()->query("SELECT COUNT(*) FROM whm_users WHERE role='reseller'")->fetchColumn();
}
$pendingVhosts = sites_pending_apply_count();
page_head('Dashboard', true);
?>
<h1>Welcome, <?= h(current_user()) ?></h1>
<p class="sub"><?= $va ? 'cPanel — viewing as ' . h($va['username']) : ($role === 'root' ? 'WHM — server-wide dashboard' : ($role === 'reseller' ? 'WHM — your accounts' : 'cPanel — your hosting account')) ?></p>
<?php if ($role === 'root' && $pendingVhosts > 0): ?><div class="error"><?= $pendingVhosts ?> vhost file(s) written but not yet applied to the web server. Run <code>scripts/apply-vhosts.sh</code> as root (see README).</div><?php endif; ?>

<?php if ($role === 'user' || $va): ?>
  <?php
  // On the cPanel port, root/reseller without view_as pick an account to enter.
  if ($isCpanelPort && !$va && $role !== 'user'):
  ?>
  <div class="card"><h2>Enter a user panel</h2>
  <p class="sub">You are on the cPanel port (<?= (int)($CFG['cpanel_port'] ?? 2099) ?>). Pick an account to enter its user panel, or go to the <a href="http://<?= h($CFG['server_ip'] ?? '') ?>:<?= (int)($CFG['whm_port'] ?? 3099) ?>/">WHM port <?= (int)($CFG['whm_port'] ?? 3099) ?></a>.</p>
  <?php if (!$accts): ?>No accounts yet — <a href="index.php?page=accounts&amp;action=create">create one</a>.<?php else: ?>
  <table><tr><th>Username</th><th>Domain</th><th>Status</th><th></th></tr>
  <?php foreach ($accts as $a): ?><tr><td><?= h($a['username']) ?></td><td><?= h($a['domain']) ?></td><td><?= h($a['status']) ?></td><td><a class="btn small primary" href="index.php?enter=<?= (int)$a['id'] ?>">Enter panel</a></td></tr><?php endforeach; ?>
  </table><?php endif; ?></div>
  <?php else: $a = $accts[0] ?? null; ?>
  <?php if ($a): ?>
  <h2>General Information</h2>
  <div class="card"><table>
  <tr><th>Username</th><td><?= h($a['username']) ?></td></tr>
  <tr><th>Domain</th><td><?= h($a['domain']) ?></td></tr>
  <tr><th>Package</th><td><?= h($a['package']) ?></td></tr>
  <tr><th>Status</th><td><b><?= h($a['status']) ?></b><?php if ($a['status'] === 'suspended'): ?> &middot; <a href="index.php?page=view_template&amp;t=suspended&amp;domain=<?= urlencode($a['domain']) ?>" target="_blank" rel="noopener">View suspended page</a><?php endif; ?></td></tr>
  <tr><th>Contact email</th><td><?= h($a['email']) ?></td></tr>
  <tr><th>Home directory</th><td><code><?= h(rtrim($CFG['home_path'], '/') . '/' . $a['username']) ?></code></td></tr>
  <tr><th>Server IP</th><td><?= h($CFG['server_ip'] ?? '') ?> (<?= h($CFG['hostname'] ?? '') ?>)</td></tr>
  </table></div>
  <?php
  // Statistics DIRECTLY below General Information (user's layout call).
  $sites = visible_websites();
  $dbCount = (int)db()->query('SELECT COUNT(*) FROM databases WHERE account_id=' . (int)$a['id'])->fetchColumn();
  $mailCount = (int)db()->query('SELECT COUNT(*) FROM email_accounts WHERE account_id=' . (int)$a['id'])->fetchColumn();
  $cronCount = (int)db()->query('SELECT COUNT(*) FROM cron_jobs WHERE account_id=' . (int)$a['id'])->fetchColumn();
  $used = 0;
  $userHome = rtrim($CFG['home_path'], '/') . '/' . $a['username'];
  if (is_dir($userHome)) {
      $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($userHome, FilesystemIterator::SKIP_DOTS));
      foreach ($it as $f) { if ($f->isFile()) $used += $f->getSize(); }
  }
  ?>
  <h2>Statistics</h2>
  <div class="statgrid">
    <div class="stat"><div class="v"><?= count($sites) ?></div><div class="l">Websites / Domains</div></div>
    <div class="stat"><div class="v"><?= $dbCount ?></div><div class="l">Databases</div></div>
    <div class="stat"><div class="v"><?= $mailCount ?></div><div class="l">Email accounts</div></div>
    <div class="stat"><div class="v"><?= $cronCount ?></div><div class="l">Cron jobs</div></div>
    <div class="stat"><div class="v"><?= fmt_bytes($used) ?></div><div class="l">Disk used (of <?= (int)$a['disk_quota_mb'] ?> MB quota)</div></div>
    <div class="stat"><div class="v"><?= $free !== false ? fmt_bytes((int)$free) : '?' ?></div><div class="l">Disk free (server)</div></div>
  </div>
  <?php else: ?><div class="card">No hosting account is linked to your login yet. Ask the root admin to create one for you.</div><?php endif; ?>
  <div class="tool-section"><div class="section-title">Files</div><div class="grid">
  <?php tool_card('filemanager','📁','File Manager'); tool_card('backup','💾','Backup'); tool_card('jetbackup','🗄️','JetBackup'); ?>
  </div></div>
  <div class="tool-section"><div class="section-title">Domains</div><div class="grid">
  <?php tool_card('domains','🌐','Domains'); tool_card('dns','🌐','DNS Zone Manager'); tool_card('ssl','🔒','SSL / TLS &amp; AutoSSL'); tool_card('deliverability','✉️','Email Deliverability'); ?>
  </div></div>
  <div class="tool-section"><div class="section-title">Databases</div><div class="grid">
  <?php tool_card('databases','🛢️','Databases'); ?>
  </div></div>
  <div class="tool-section"><div class="section-title">Email</div><div class="grid">
  <?php tool_card('email','✉️','Email Accounts'); ?>
  </div></div>
  <div class="tool-section"><div class="section-title">Software</div><div class="grid">
  <?php tool_card('apps','📦','App Installer'); ?>
  </div></div>
  <div class="tool-section"><div class="section-title">Advanced</div><div class="grid">
  <?php tool_card('cron','⏰','Cron Jobs'); if (terminal_allowed()) tool_card('terminal','⌨️','Terminal'); ?>
  </div></div>
  <div class="tool-section"><div class="section-title">Preferences</div><div class="grid">
  <?php tool_card('password','🔑','Change Password'); ?>
  </div></div>
  <p><a href="<?= h($CFG['webmail_url'] ?? '#') ?>" target="_blank" rel="noopener">Open Webmail (port <?= (int)($CFG['webmail_port'] ?? 2065) ?>)</a></p>
  <?php endif; ?>
<?php else: ?>
  <div class="statgrid">
    <div class="stat"><div class="v"><?= count($accts) ?></div><div class="l">Accounts</div></div>
    <div class="stat"><div class="v"><?= $active ?></div><div class="l">Active</div></div>
    <div class="stat"><div class="v"><?= $susp ?></div><div class="l">Suspended</div></div>
    <?php if ($role === 'root'): ?>
    <div class="stat"><div class="v"><?= $resellers ?></div><div class="l">Resellers</div></div>
    <div class="stat"><div class="v"><?= $enabledPlugins ?> / <?= count($plugins) ?></div><div class="l">Plugins enabled</div></div>
    <div class="stat"><div class="v"><?= $pendingVhosts ?></div><div class="l">Vhosts pending apply</div></div>
    <?php endif; ?>
    <div class="stat"><div class="v"><?= $free !== false ? fmt_bytes((int)$free) : '?' ?></div><div class="l">Disk free (server)</div></div>
    <?php if ($role === 'root' && $load !== false): ?>
    <div class="stat"><div class="v"><?= h((string)round($load[0], 2)) ?></div><div class="l">Load (1 min)</div></div>
    <?php endif; ?>
  </div>
  <div class="tool-section"><div class="section-title">Accounts</div><div class="grid">
  <?php tool_card('accounts','👥','List Accounts'); tool_card('accounts&action=create','➕','Create a New Account'); ?>
  <?php if ($role === 'root') tool_card('resellers','🏢','Manage Resellers'); ?>
  </div></div>
  <div class="tool-section"><div class="section-title">Domains</div><div class="grid">
  <?php tool_card('domains','🌐','Websites / Domains'); tool_card('dns','🌐','DNS Zone Manager'); tool_card('deliverability','✉️','Email Deliverability'); tool_card('ssl','🔒','Manage SSL / AutoSSL'); ?>
  </div></div>
  <div class="tool-section"><div class="section-title">Server</div><div class="grid">
  <?php tool_card('status','📊','Service Status'); tool_card('status','🖥️','Server Information'); tool_card('backup','💾','Backup Configuration'); ?>
  <?php if ($role === 'root') tool_card('tweak','⚙️','Tweak Settings'); ?>
  </div></div>
  <?php if ($role === 'root'): ?>
  <div class="tool-section"><div class="section-title">Customization</div><div class="grid">
  <?php tool_card('templates','📄','Suspended / Default Pages'); tool_card('plugins','🧩','Manage Plugins'); ?>
  </div></div>
  <?php endif; ?>
  <h2>Recent activity</h2>
  <div class="card"><?php
    $rows = db()->query('SELECT * FROM audit_log ORDER BY id DESC LIMIT 10')->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) echo 'No activity yet.';
    else { echo '<table><tr><th>When</th><th>User</th><th>Action</th><th>Detail</th></tr>';
      foreach ($rows as $r) echo '<tr><td>' . h($r['at']) . '</td><td>' . h($r['username']) . '</td><td>' . h($r['action']) . '</td><td>' . h((string)$r['detail']) . '</td></tr>';
      echo '</table>'; }
  ?></div>
  <?= plugin_widgets_html() ?>
<?php endif; ?>
<?php page_foot(); ?>
