<?php
// WHM accounts: Create a New Account, List Accounts, Modify an Account,
// Suspend / Unsuspend, Terminate, Password Modification.
// STANDALONE: accounts are real local records + real folders on disk.
// Creating an account creates its home folder, seeds public_html/index.html
// from the Default Web Page template, and writes a real Apache vhost file
// (storage/vhosts/) — the vhost goes live when root runs
// scripts/apply-vhosts.sh. No API, no Hestia.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$role = current_role();
$action = $_GET['action'] ?? 'list';
$msg = ''; $err = '';

// ---------- POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $acct = $id ? get_account($id) : null;

    if ($do === 'create') {
        require_role('root', 'reseller');
        $u = strtolower(trim($_POST['username'] ?? ''));
        $domain = strtolower(trim($_POST['domain'] ?? ''));
        $email = trim($_POST['email'] ?? '');
        $pass = (string)($_POST['password'] ?? '');
        $package = trim($_POST['package'] ?? $CFG['default_package']);
        $disk = max(0, (int)($_POST['disk_quota_mb'] ?? setting('default_disk_mb', '1000')));
        $bw = max(0, (int)($_POST['bw_quota_mb'] ?? setting('default_bw_mb', '10000')));
        if (!valid_username($u)) $err = 'Username: 3–16 chars, starts with a letter, lowercase letters/digits/_ only.';
        elseif (!valid_domain($domain)) $err = 'Enter a valid domain (e.g. example.com).';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email address.';
        elseif (strlen($pass) < 8) $err = 'Account password must be at least 8 characters.';
        else {
            $st = db()->prepare('SELECT COUNT(*) FROM accounts WHERE username=? OR domain=?');
            $st->execute([$u, $domain]);
            if ((int)$st->fetchColumn() > 0) $err = 'That username or domain already exists in the panel.';
            else {
                $owner = $role === 'reseller' ? (string)current_user() : 'root';
                $st = db()->prepare('INSERT INTO accounts (username, domain, email, package, owner, status, disk_quota_mb, bw_quota_mb, created_at) VALUES (?,?,?,?,?,?,?,?,?)');
                $st->execute([$u, $domain, $email, $package, $owner, 'active', $disk, $bw, date('Y-m-d H:i:s')]);
                $acctId = (int)db()->lastInsertId();
                // Panel login for the account owner (role user), so they
                // can sign in on the cPanel port (2099) and see their account.
                $st = db()->prepare('INSERT INTO whm_users (username, password_hash, role, email, account_id, created_at) VALUES (?,?,?,?,?,?)');
                $st->execute([$u, password_hash($pass, PASSWORD_DEFAULT), 'user', $email, $acctId, date('Y-m-d H:i:s')]);
                // Real home folder + default web page + vhost (primary site).
                $newAcct = get_account($acctId);
                [$ok, $siteMsg] = site_create($newAcct, $domain, true);
                audit('account_create', $u . ' / ' . $domain);
                $msg = 'Account "' . $u . '" created for ' . $domain . '. ' . $siteMsg;
                if (!$ok) $err = $siteMsg;
                $action = 'list';
            }
        }
    } elseif ($do === 'modify' && $acct && can_manage_account($acct)) {
        $email = trim($_POST['email'] ?? $acct['email']);
        $package = trim($_POST['package'] ?? $acct['package']);
        $disk = max(0, (int)($_POST['disk_quota_mb'] ?? $acct['disk_quota_mb']));
        $bw = max(0, (int)($_POST['bw_quota_mb'] ?? $acct['bw_quota_mb']));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email address.';
        else {
            $st = db()->prepare('UPDATE accounts SET email=?, package=?, disk_quota_mb=?, bw_quota_mb=? WHERE id=?');
            $st->execute([$email, $package, $disk, $bw, $id]);
            $st = db()->prepare('UPDATE whm_users SET email=? WHERE account_id=?');
            $st->execute([$email, $id]);
            audit('account_modify', $acct['username'] . ' package=' . $package);
            $msg = 'Account "' . $acct['username'] . '" updated.';
            $action = 'list';
        }
    } elseif ($do === 'password' && $acct && can_manage_account($acct)) {
        $pass = (string)($_POST['password'] ?? '');
        if (strlen($pass) < 8) $err = 'New password must be at least 8 characters.';
        else {
            $st = db()->prepare('UPDATE whm_users SET password_hash=? WHERE account_id=? OR username=?');
            $st->execute([password_hash($pass, PASSWORD_DEFAULT), $id, $acct['username']]);
            audit('account_password', $acct['username']);
            $msg = 'Password changed for "' . $acct['username'] . '".';
            $action = 'list';
        }
    } elseif ($do === 'suspend' && $acct && can_manage_account($acct)) {
        $st = db()->prepare("UPDATE accounts SET status='suspended', suspended_at=? WHERE id=?");
        $st->execute([date('Y-m-d H:i:s'), $id]);
        $st = db()->prepare('SELECT * FROM websites WHERE account_id=?');
        $st->execute([$id]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $site) site_suspend($site);
        audit('account_suspend', $acct['username']);
        $msg = 'Account "' . $acct['username'] . '" suspended. Its websites now show the Suspended page template.';
        $action = 'list';
    } elseif ($do === 'unsuspend' && $acct && can_manage_account($acct)) {
        $st = db()->prepare("UPDATE accounts SET status='active', suspended_at=NULL WHERE id=?");
        $st->execute([$id]);
        $st = db()->prepare('SELECT * FROM websites WHERE account_id=?');
        $st->execute([$id]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $site) site_unsuspend($site);
        audit('account_unsuspend', $acct['username']);
        $msg = 'Account "' . $acct['username'] . '" unsuspended (original index.html restored).';
        $action = 'list';
    } elseif ($do === 'terminate' && $acct && can_manage_account($acct) && $role !== 'user') {
        $st = db()->prepare('SELECT * FROM websites WHERE account_id=?');
        $st->execute([$id]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $site) site_delete($site);
        $st = db()->prepare('DELETE FROM accounts WHERE id=?');
        $st->execute([$id]);
        $st = db()->prepare('DELETE FROM whm_users WHERE account_id=?');
        $st->execute([$id]);
        audit('account_terminate', $acct['username']);
        $msg = 'Account "' . $acct['username'] . '" terminated (deleted). Its files in the home folder were KEPT — delete them in File Manager if you really want them gone.';
        $action = 'list';
    }
}

page_head($action === 'create' ? 'Create a New Account' : 'List Accounts', $action === 'list');
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';

if ($action === 'create' && in_array($role, ['root', 'reseller'], true)):
?>
<h1>Create a New Account</h1>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="create">
<label>Username (3–16 chars, lowercase, starts with a letter)</label>
<input type="text" name="username" required pattern="[a-z][a-z0-9_]{2,15}">
<label>Domain</label><input type="text" name="domain" required placeholder="example.com">
<label>Contact email</label><input type="email" name="email" required>
<label>Password (min 8 chars — also becomes the user's cPanel login)</label>
<input type="password" name="password" required>
<label>Package</label><input type="text" name="package" value="<?= h($CFG['default_package']) ?>">
<label>Disk quota (MB)</label><input type="number" name="disk_quota_mb" value="<?= (int)setting('default_disk_mb', '1000') ?>">
<label>Bandwidth quota (MB)</label><input type="number" name="bw_quota_mb" value="<?= (int)setting('default_bw_mb', '10000') ?>">
<p style="margin-top:14px"><button class="btn primary" type="submit">Create Account</button></p>
</form>
<p class="sub">Creates the account, its home folder (<code><?= h($CFG['home_path']) ?>/&lt;username&gt;/public_html</code>), seeds the Default Web Page template as its index.html, and writes a real Apache vhost file. The vhost goes live when root runs <code>scripts/apply-vhosts.sh</code>.</p>
<?php
elseif ($action === 'edit' && ($acct = get_account((int)($_GET['id'] ?? 0))) && can_manage_account($acct)):
?>
<h1>Modify an Account — <?= h($acct['username']) ?></h1>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="modify">
<input type="hidden" name="id" value="<?= (int)$acct['id'] ?>">
<label>Domain</label><input type="text" value="<?= h($acct['domain']) ?>" disabled>
<label>Contact email</label><input type="email" name="email" value="<?= h($acct['email']) ?>" required>
<label>Package</label><input type="text" name="package" value="<?= h($acct['package']) ?>">
<label>Disk quota (MB)</label><input type="number" name="disk_quota_mb" value="<?= (int)$acct['disk_quota_mb'] ?>">
<label>Bandwidth quota (MB)</label><input type="number" name="bw_quota_mb" value="<?= (int)$acct['bw_quota_mb'] ?>">
<p style="margin-top:14px"><button class="btn primary" type="submit">Save Changes</button></p>
</form>
<?php
elseif ($action === 'password' && ($acct = get_account((int)($_GET['id'] ?? 0))) && can_manage_account($acct)):
?>
<h1>Password Modification — <?= h($acct['username']) ?></h1>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="password">
<input type="hidden" name="id" value="<?= (int)$acct['id'] ?>">
<label>New password (min 8 chars)</label><input type="password" name="password" required>
<p style="margin-top:14px"><button class="btn primary" type="submit">Change Password</button></p>
</form>
<p class="sub">This changes the panel (cPanel-port) login password for the account owner.</p>
<?php
else:
$accts = visible_accounts();
?>
<h1>List Accounts</h1>
<?php if (in_array($role, ['root', 'reseller'], true)): ?>
<p><a class="btn primary" href="index.php?page=accounts&amp;action=create">+ Create a New Account</a></p>
<?php endif; ?>
<?php if (!$accts): ?><div class="card">No accounts yet.</div>
<?php else: ?>
<table>
<tr><th>Username</th><th>Domain</th><th>Owner</th><th>Package</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($accts as $a): ?>
<tr>
<td><?= h($a['username']) ?></td>
<td><?= h($a['domain']) ?></td>
<td><?= h($a['owner']) ?></td>
<td><?= h($a['package']) ?></td>
<td><?= h($a['status']) ?></td>
<td>
  <a href="index.php?page=accounts&amp;action=edit&amp;id=<?= (int)$a['id'] ?>">Modify</a> &middot;
  <a href="index.php?page=accounts&amp;action=password&amp;id=<?= (int)$a['id'] ?>">Password</a> &middot;
  <?php if ($role === 'root'): ?><a href="index.php?enter=<?= (int)$a['id'] ?>">Enter panel</a> &middot;<?php endif; ?>
  <?php if ($a['status'] === 'suspended'): ?>
  <a href="index.php?page=view_template&amp;t=suspended&amp;domain=<?= urlencode($a['domain']) ?>&amp;user=<?= urlencode($a['username']) ?>" target="_blank" rel="noopener">View suspended page</a> &middot;
  <form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="do" value="unsuspend"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
  <button class="linkbtn" type="submit">Unsuspend</button></form>
  <?php else: ?>
  <form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="do" value="suspend"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
  <button class="linkbtn" type="submit">Suspend</button></form>
  <?php endif; ?>
  <?php if ($role !== 'user'): ?> &middot;
  <form method="post" style="display:inline" onsubmit="return confirm('Terminate (delete) this account? This cannot be undone.')">
  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
  <input type="hidden" name="do" value="terminate"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
  <button class="linkbtn danger" type="submit">Terminate</button></form>
  <?php endif; ?>
</td>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php endif; ?>
<?php page_foot(); ?>
