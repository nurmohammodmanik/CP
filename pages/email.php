<?php
// Email Accounts — LOCAL RECORDS ONLY.
// This page records mail accounts (address, domain, quota, password hash)
// in the panel database so they are ready when a mail server exists.
// It does NOT create a real mailbox: real delivery needs Postfix/Dovecot
// (or similar) installed on the VPS — see README. The page says so
// honestly instead of pretending the account works.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$acct = acting_account();
$msg = ''; $err = '';
if (!$acct && current_role() === 'user') $err = 'No account linked to your login.';
$domains = [];
if ($acct) {
    $st = db()->prepare('SELECT DISTINCT domain FROM websites WHERE account_id=? AND domain<>"" ORDER BY domain');
    $st->execute([$acct['id']]);
    $domains = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'domain');
    if ($acct['domain'] !== '' && !in_array($acct['domain'], $domains, true)) $domains[] = $acct['domain'];
}
$domain = $_GET['domain'] ?? ($_POST['domain'] ?? ($domains[0] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $acct) {
    csrf_check();
    $act = $_POST['action'] ?? '';
    $domain = $_POST['domain'] ?? $domain;
    if ($act === 'add') {
        $local = preg_replace('/[^a-z0-9._-]/', '', strtolower(trim($_POST['account'] ?? '')));
        $pw = (string)($_POST['password'] ?? '');
        $quota = max(10, (int)($_POST['quota'] ?? 250));
        if ($local === '' || strlen($pw) < 6) $err = 'Account name required, password at least 6 characters.';
        elseif ($domain === '' || !in_array($domain, $domains, true)) $err = 'Pick one of your own domains first.';
        else {
            $address = $local . '@' . $domain;
            $st = db()->prepare('SELECT COUNT(*) FROM email_accounts WHERE address=?');
            $st->execute([$address]);
            if ((int)$st->fetchColumn() > 0) $err = 'That email account already exists.';
            else {
                $st = db()->prepare('INSERT INTO email_accounts (account_id, username, address, domain, password_hash, quota_mb, created_at) VALUES (?,?,?,?,?,?,?)');
                $st->execute([$acct['id'], $acct['username'], $address, $domain, password_hash($pw, PASSWORD_DEFAULT), $quota, date('Y-m-d H:i:s')]);
                audit('mail_add', $address . ' (local record only)');
                $msg = 'Email account recorded: ' . $address . ' — LOCAL RECORD ONLY. No mailbox exists yet; install a mail server on the VPS first (see README).';
            }
        }
    } elseif ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare('SELECT * FROM email_accounts WHERE id=? AND account_id=?');
        $st->execute([$id, $acct['id']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) $err = 'Account not found.';
        else {
            $st = db()->prepare('DELETE FROM email_accounts WHERE id=?');
            $st->execute([$id]);
            audit('mail_delete', $row['address']);
            $msg = 'Email account "' . $row['address'] . '" deleted.';
        }
    }
}
page_head('Email Accounts', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Email Accounts</h1>
<p class="sub">Local records only — no mailbox is created until a mail server (Postfix/Dovecot) is installed on the VPS. Webmail (port <?= (int)($CFG['webmail_port'] ?? 2065) ?>) redirects to <code><?= h($CFG['webmail_url'] ?? '') ?></code>.</p>
<?php if ($acct): ?>
<?php if (!$domains): ?><div class="error">No domains on this account yet. Add a domain on the Domains page first.</div><?php endif; ?>
<div class="card"><h3>Create Email Account</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="add">
<label>Domain</label><select name="domain"><?php foreach ($domains as $d): ?><option <?= $d === $domain ? 'selected' : '' ?>><?= h($d) ?></option><?php endforeach; ?></select>
<label>Account (before @)</label><input type="text" name="account" required placeholder="info">
<label>Password (min 6 chars)</label><input type="password" name="password" required>
<label>Quota (MB)</label><input type="number" name="quota" value="250">
<p style="margin-top:12px"><button class="btn primary" type="submit">Create Account</button></p></form></div>
<?php
$st = db()->prepare('SELECT * FROM email_accounts WHERE account_id=? ORDER BY address');
$st->execute([$acct['id']]);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) echo '<div class="card">No email accounts yet.</div>';
else {
    echo '<table><tr><th>Account</th><th>Quota</th><th>Created</th><th>Actions</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . h($r['address']) . '</td><td>' . (int)$r['quota_mb'] . ' MB</td><td>' . h($r['created_at']) . '</td><td>'
            . '<form method="post" style="display:inline" onsubmit="return confirm(\'Delete email account ' . h($r['address']) . '?\')"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'
            . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . (int)$r['id'] . '">'
            . '<button class="btn danger small" type="submit">Delete</button></form></td></tr>';
    }
    echo '</table>';
}
endif; ?>
<?php page_foot(); ?>
