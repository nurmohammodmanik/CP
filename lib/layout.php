<?php
// Page shell: sticky top bar + LEFT sidebar (role-based) + content.
// cPanel rules kept from the 19IO panel build:
//  - the menu button (hamburger) appears ONLY on the home/dashboard page —
//    it must NOT follow/stick on tool screens;
//  - the sidebar sits on the LEFT on desktop and inside the hamburger menu
//    on mobile — NOT in the header;
//  - the header STAYS visible while scrolling (sticky top bar).
// WHM (root/reseller) gets the WHM sidebar; the user side gets the cPanel
// section sidebar. Root "viewing as" a user sees the user sidebar + a banner.
function page_head(string $title, bool $isHome = false): void
{
    global $CFG;
    $flash = flash();
    $role = current_role();
    $va = view_as_account();
    $panelName = $CFG['panel_name'] ?? '19IO Panel';
    ?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> — <?= h($panelName) ?></title>
    <link rel="stylesheet" href="assets/style.css"></head><body>
    <header class="top">
      <?php if ($isHome): ?><button class="hamb" id="hamb" aria-label="Menu">&#9776;</button><?php endif; ?>
      <a class="logo" href="index.php">19<span>IO</span> Panel</a>
      <span class="port-tag">WHM :<?= (int)($CFG['whm_port'] ?? 3099) ?> &middot; cPanel :<?= (int)($CFG['cpanel_port'] ?? 2099) ?> &middot; Webmail :<?= (int)($CFG['webmail_port'] ?? 2065) ?></span>
      <div class="search"><input id="tool-search" type="text" placeholder="Search tools…"></div>
      <span class="userchip"><?= h(current_user() ?? '') ?> (<?= h((string)$role) ?><?= $va ? ' viewing as ' . h($va['username']) : '' ?>) &middot; <a href="index.php?page=logout">Logout</a></span>
    </header>
    <div class="layout">
    <?php if ($isHome): ?><aside class="sidebar" id="sidebar">
      <?php if ($role === 'user' || $va): ?>
      <a href="index.php">🏠 Dashboard</a>
      <h4>Files</h4>
      <a href="index.php?page=filemanager">📁 File Manager</a>
      <a href="index.php?page=backup">💾 Backup</a>
      <a href="index.php?page=jetbackup">🗄️ JetBackup</a>
      <h4>Domains</h4>
      <a href="index.php?page=domains">🌐 Domains</a>
      <a href="index.php?page=dns">🌐 DNS Zone Manager</a>
      <a href="index.php?page=ssl">🔒 SSL / TLS &amp; AutoSSL</a>
      <a href="index.php?page=deliverability">✉️ Email Deliverability</a>
      <h4>Databases</h4>
      <a href="index.php?page=databases">🛢️ Databases</a>
      <h4>Email</h4>
      <a href="index.php?page=email">✉️ Email Accounts</a>
      <h4>Software</h4>
      <a href="index.php?page=apps">📦 App Installer</a>
      <h4>Advanced</h4>
      <a href="index.php?page=cron">⏰ Cron Jobs</a>
      <?php if (terminal_allowed()): ?><a href="index.php?page=terminal">⌨️ Terminal</a><?php endif; ?>
      <h4>Preferences</h4>
      <a href="index.php?page=password">🔑 Change Password</a>
      <a href="<?= h($CFG['webmail_url'] ?? '#') ?>" target="_blank" rel="noopener">Webmail</a>
      <?php if ($va): ?><h4>WHM</h4><a href="index.php?exit_view=1">← Back to WHM (root)</a><?php endif; ?>
      <?php else: ?>
      <a href="index.php">🏠 Home</a>
      <h4>Accounts</h4>
      <a href="index.php?page=accounts">List Accounts</a>
      <a href="index.php?page=accounts&amp;action=create">Create a New Account</a>
      <?php if ($role === 'root'): ?><a href="index.php?page=resellers">Manage Resellers</a><?php endif; ?>
      <h4>Domains</h4>
      <a href="index.php?page=domains">Websites / Domains</a>
      <a href="index.php?page=dns">DNS Zone Manager</a>
      <a href="index.php?page=deliverability">Email Deliverability</a>
      <a href="index.php?page=ssl">Manage SSL / AutoSSL</a>
      <h4>Server</h4>
      <a href="index.php?page=status">Service Status</a>
      <a href="index.php?page=status&amp;view=info">Server Information</a>
      <a href="index.php?page=backup">Backup Configuration</a>
      <?php if ($role === 'root'): ?><a href="index.php?page=tweak">Tweak Settings</a><?php endif; ?>
      <h4>Customization</h4>
      <?php if ($role === 'root'): ?>
      <a href="index.php?page=templates">Suspended / Default Pages</a>
      <a href="index.php?page=plugins">Manage Plugins</a>
      <?php endif; ?>
      <h4>Preferences</h4>
      <a href="index.php?page=password">Password Modification</a>
      <a href="<?= h($CFG['webmail_url'] ?? '#') ?>" target="_blank" rel="noopener">Webmail</a>
      <?php endif; ?>
    </aside>
    <?php endif; ?>
    <main>
    <?php if ($va): ?><div class="flash">You are viewing the user panel as <b><?= h($va['username']) ?></b> (<?= h($va['domain']) ?>). <a href="index.php?exit_view=1">Back to WHM</a></div><?php endif; ?>
    <?php if (!$isHome): ?><p><a href="index.php">&larr; Back to Home</a></p><?php endif; ?>
    <?php if ($flash): ?><div class="flash"><?= h($flash) ?></div><?php endif; ?>
    <?php
}
function page_foot(): void
{
    ?></main></div><script src="assets/app.js"></script></body></html><?php
}
function tool_card(string $page, string $icon, string $name): void
{
    echo '<a class="tool" data-name="' . h($name) . '" href="index.php?page=' . h($page) . '"><div class="ic">' . $icon . '</div><div class="nm">' . h($name) . '</div></a>';
}
