<?php
// 19IO Panel (combined) — front controller / router.
// ONE panel, BOTH sides: WHM (root/reseller) + user cPanel, same login,
// role-based. No API anywhere.
require __DIR__ . '/lib/bootstrap.php';

// Port behaviour (ports are vhost listen ports — see README):
//  - 2065 (webmail): send the browser to the configured webmail URL.
//  - 2099 (cPanel): the user view — users see their own panel; root/reseller
//    pick an account to enter (view_as) instead of the WHM dashboard.
//  - 3099 (WHM): root / reseller view (default).
$port = (int)($_SERVER['SERVER_PORT'] ?? 0);
if ($port === (int)($CFG['webmail_port'] ?? 2065) && !empty($CFG['webmail_url'])) {
    header('Location: ' . $CFG['webmail_url']);
    exit;
}

$page = $_GET['page'] ?? 'dashboard';

// Public template preview (a suspended page is public by nature).
if ($page === 'view_template') {
    $t = $_GET['t'] ?? 'suspended';
    if ($t !== 'suspended' && $t !== 'default') $t = 'suspended';
    echo template_render($t, (string)($_GET['domain'] ?? ''), (string)($_GET['user'] ?? ''));
    exit;
}

if ($page === 'logout') {
    audit('logout', (string)(current_user() ?? ''));
    session_destroy();
    redirect('index.php?page=login');
}
if ($page === 'login') {
    if (current_user()) redirect('index.php');
    require __DIR__ . '/pages/login.php';
    exit;
}
if (!current_user()) redirect('index.php?page=login');

// Root enters / exits a user's panel.
if (isset($_GET['enter']) && current_role() === 'root') {
    $acct = get_account((int)$_GET['enter']);
    if ($acct) {
        $_SESSION['view_as'] = $acct['id'];
        audit('enter_user_panel', $acct['username']);
        redirect('index.php');
    }
}
if (isset($_GET['exit_view'])) {
    unset($_SESSION['view_as']);
    redirect('index.php');
}

$allowed = [
    'dashboard', 'accounts', 'resellers', 'domains', 'filemanager',
    'databases', 'email', 'ssl', 'cron', 'backup', 'jetbackup', 'apps',
    'dns', 'deliverability', 'status', 'tweak', 'plugins', 'templates',
    'password', 'terminal',
];
// Role gates (dashboard + password are open to every logged-in role).
$roleGates = [
    'resellers' => ['root'],
    'tweak'     => ['root'],
    'plugins'   => ['root'],
    'templates' => ['root'],
    'accounts'  => ['root', 'reseller', 'user'],
    'domains'   => ['root', 'reseller', 'user'],
    'dns'       => ['root', 'reseller', 'user'],
    'deliverability' => ['root', 'reseller', 'user'],
    'ssl'       => ['root', 'reseller', 'user'],
    'status'    => ['root', 'reseller'],
    'backup'    => ['root', 'reseller', 'user'],
    'filemanager' => ['root', 'reseller', 'user'],
    'databases' => ['root', 'reseller', 'user'],
    'email'     => ['root', 'reseller', 'user'],
    'cron'      => ['root', 'reseller', 'user'],
    'jetbackup' => ['root', 'reseller', 'user'],
    'apps'      => ['root', 'reseller', 'user'],
    'terminal'  => ['root', 'reseller', 'user'],
];
if (!in_array($page, $allowed, true)) $page = 'dashboard';
if (isset($roleGates[$page])) require_role(...$roleGates[$page]);
require __DIR__ . '/pages/' . $page . '.php';
