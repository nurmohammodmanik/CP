<?php
// Websites / Domains — STANDALONE.
// "Create Website on Server IP" (root/reseller): enter a domain, or leave it
// blank for an IP-only site reachable at http://<server_ip>/. The panel
// creates the document-root folder, seeds index.html from the Default Web
// Page template, writes a real Apache vhost file under storage/vhosts/, and
// lists the site here and in File Manager. The vhost goes live when root
// runs scripts/apply-vhosts.sh (needs root — the panel never fakes this).
// Users can add a domain to their own account only.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$role = current_role();
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    if ($do === 'create') {
        require_role('root', 'reseller');
        $domain = strtolower(trim($_POST['domain'] ?? ''));
        $acctId = (int)($_POST['account_id'] ?? 0);
        $acct = $acctId ? get_account($acctId) : null;
        if (!$acct || !can_manage_account($acct)) $err = 'Pick one of your own accounts first.';
        elseif ($domain !== '' && !valid_domain($domain)) $err = 'Enter a valid domain, or leave it blank for an IP-only site.';
        else {
            [$ok, $m] = site_create($acct, $domain);
            if ($ok) { audit('website_create', $acct['username'] . ' / ' . ($domain === '' ? 'IP-only' : $domain)); $msg = $m; }
            else $err = $m;
        }
    } elseif ($do === 'add_own') {
        // User adds a domain to their own account.
        $domain = strtolower(trim($_POST['domain'] ?? ''));
        $acct = acting_account();
        if (!$acct) $err = 'No account linked to your login.';
        elseif (!valid_domain($domain)) $err = 'Enter a valid domain (e.g. example.com).';
        else {
            [$ok, $m] = site_create($acct, $domain);
            if ($ok) { audit('website_create', $acct['username'] . ' / ' . $domain); $msg = $m; }
            else $err = $m;
        }
    } elseif ($do === 'delete') {
        $site = get_website((int)($_POST['id'] ?? 0));
        if (!$site || !can_manage_website($site)) $err = 'Website not found or not yours.';
        else {
            site_delete($site);
            audit('website_delete', $site['username'] . ' / ' . ($site['domain'] === '' ? 'IP-only' : $site['domain']));
            $msg = 'Website deleted (vhost file removed). Files in ' . $site['docroot'] . ' were KEPT — delete them in File Manager if you really want them gone. If the vhost was already applied, run scripts/apply-vhosts.sh again as root to remove it from Apache.';
        }
    }
}

page_head('Websites / Domains', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
$pending = sites_pending_apply_count();
if ($pending > 0 && $role === 'root') echo '<div class="error">' . $pending . ' vhost file(s) written but not yet applied to the web server. Run <code>scripts/apply-vhosts.sh</code> as root.</div>';
?>
<h1>Websites / Domains</h1>
<p class="sub">Server IP: <code><?= h($CFG['server_ip'] ?? '') ?></code> (<?= h($CFG['hostname'] ?? '') ?>). IP-only sites are reachable at <code>http://<?= h($CFG['server_ip'] ?? '') ?>/</code> once the vhost is applied.</p>

<?php if (in_array($role, ['root', 'reseller'], true)): $accts = visible_accounts(); ?>
<div class="card"><h3>Create Website on Server IP</h3>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="create">
<label>Account (user)</label>
<select name="account_id" required>
<?php foreach ($accts as $a): ?><option value="<?= (int)$a['id'] ?>"><?= h($a['username']) ?> — <?= h($a['domain']) ?></option><?php endforeach; ?>
</select>
<label>Domain — leave BLANK for an IP-only site (http://<?= h($CFG['server_ip'] ?? '') ?>/)</label>
<input type="text" name="domain" placeholder="example.com (or blank for IP-only)">
<p style="margin-top:14px"><button class="btn primary" type="submit">Create Website</button></p>
</form></div>
<?php elseif ($role === 'user'): ?>
<div class="card"><h3>Add a Domain to Your Account</h3>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="add_own">
<label>Domain (e.g. example.com)</label>
<input type="text" name="domain" required placeholder="example.com">
<p style="margin-top:14px"><button class="btn primary" type="submit">Add Domain</button></p>
</form></div>
<?php endif; ?>

<?php
$sites = visible_websites();
if (!$sites) echo '<div class="card">No websites yet.</div>';
else {
    echo '<table><tr><th>Domain / Site</th><th>User</th><th>Document Root</th><th>Vhost file</th><th>Status</th><th>Actions</th></tr>';
    foreach ($sites as $s) {
        $label = $s['domain'] === '' ? 'IP-only — http://' . h($CFG['server_ip'] ?? '') . '/' : h($s['domain']);
        echo '<tr><td>' . $label . '</td><td>' . h($s['username']) . '</td><td><code>' . h($s['docroot']) . '</code></td>'
            . '<td><code>' . h($s['vhost_file']) . '</code></td><td>' . h($s['status']) . '</td><td>'
            . '<a href="index.php?page=filemanager&amp;path=' . urlencode(str_replace(rtrim($CFG['home_path'], '/') . '/', '', $s['docroot'])) . '">Open in File Manager</a> &middot; '
            . '<form method="post" style="display:inline" onsubmit="return confirm(\'Delete this website (vhost + record)? Files are kept.\')"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'
            . '<input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="' . (int)$s['id'] . '">'
            . '<button class="linkbtn danger" type="submit">Delete</button></form></td></tr>';
    }
    echo '</table>';
}
?>
<p class="sub">How a website goes live: the panel writes the vhost file to <code>storage/vhosts/</code>. Root then runs <code>scripts/apply-vhosts.sh</code> (copies it to Apache and reloads — needs root). Until then the site exists on disk but Apache does not serve it, and this page says so.</p>
<?php page_foot(); ?>
