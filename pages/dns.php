<?php
// DNS Zone Manager — STANDALONE, local records only.
// Records are stored in SQLite (dns_records) and labelled "Local only":
// they do NOT change real DNS. To publish DNS, add the same records at
// your domain registrar / DNS host (or run your own nameserver — see
// README). The panel never pretends a local record is live DNS.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$accts = visible_accounts();
$msg = ''; $err = '';
$domain = trim($_GET['domain'] ?? ($_POST['domain'] ?? ''));
$acct = null;
foreach ($accts as $a) { if ($a['domain'] === $domain) { $acct = $a; break; } }
if ($domain !== '' && $acct === null) { $err = 'Domain not found in your accounts.'; $domain = ''; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    if (!$acct || !can_manage_account($acct)) $err = 'Pick one of your own domains first.';
    elseif ($do === 'add') {
        $name = trim($_POST['name'] ?? '');
        $type = strtoupper(trim($_POST['type'] ?? 'A'));
        $value = trim($_POST['value'] ?? '');
        $ttl = max(60, (int)($_POST['ttl'] ?? 14400));
        $allowed = ['A','AAAA','CNAME','MX','TXT','NS','SRV','CAA'];
        if ($name === '' || $value === '' || !in_array($type, $allowed, true)) $err = 'Name, type and value are required (type: A, AAAA, CNAME, MX, TXT, NS, SRV, CAA).';
        else {
            $st = db()->prepare('INSERT INTO dns_records (domain, type, name, value, ttl, source) VALUES (?,?,?,?,?,?)');
            $st->execute([$domain, $type, $name, $value, $ttl, 'local']);
            audit('dns_add_local', $domain . ' ' . $type . ' ' . $name);
            $msg = 'DNS record saved LOCALLY. This does not change real DNS — add the same record at your registrar / DNS host to make it live.';
        }
    } elseif ($do === 'delete') {
        $name = trim($_POST['name'] ?? '');
        $type = strtoupper(trim($_POST['type'] ?? ''));
        $st = db()->prepare('DELETE FROM dns_records WHERE domain=? AND name=? AND type=?');
        $st->execute([$domain, $name, $type]);
        audit('dns_delete_local', $domain . ' ' . $type . ' ' . $name);
        $msg = 'Local DNS record deleted.';
    }
}

page_head('DNS Zone Manager', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>DNS Zone Manager</h1>
<p class="sub">Local DNS records only — they do <b>not</b> change real DNS. Add the same records at your registrar / DNS host to make them live.</p>
<form method="get" action="index.php">
<input type="hidden" name="page" value="dns">
<label>Domain</label>
<select name="domain" onchange="this.form.submit()">
<option value="">— pick a domain —</option>
<?php foreach ($accts as $a): ?>
<option value="<?= h($a['domain']) ?>" <?= $a['domain'] === $domain ? 'selected' : '' ?>><?= h($a['domain']) ?> (<?= h($a['username']) ?>)</option>
<?php endforeach; ?>
</select>
</form>
<?php if ($domain !== '' && $acct !== null): ?>
<p class="sub">Zone for <b><?= h($domain) ?></b> — source: Local only</p>
<?php
$st = db()->prepare('SELECT * FROM dns_records WHERE domain=? ORDER BY type, name');
$st->execute([$domain]);
$records = $st->fetchAll(PDO::FETCH_ASSOC);
if (!$records) echo '<div class="card">No DNS records in this zone yet.</div>';
else {
    echo '<table><tr><th>Name</th><th>Type</th><th>Value</th><th>TTL</th><th>Actions</th></tr>';
    foreach ($records as $rec) {
        echo '<tr><td>' . h((string)$rec['name']) . '</td><td>' . h((string)$rec['type']) . '</td><td>' . h((string)$rec['value']) . '</td><td>' . h((string)$rec['ttl']) . '</td><td>'
            . '<form method="post" style="display:inline" onsubmit="return confirm(\'Delete this DNS record?\')">'
            . '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'
            . '<input type="hidden" name="do" value="delete"><input type="hidden" name="domain" value="' . h($domain) . '">'
            . '<input type="hidden" name="name" value="' . h((string)$rec['name']) . '"><input type="hidden" name="type" value="' . h((string)$rec['type']) . '">'
            . '<button class="linkbtn danger" type="submit">Delete</button></form></td></tr>';
    }
    echo '</table>';
}
?>
<h2>Add DNS Record</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="add">
<input type="hidden" name="domain" value="<?= h($domain) ?>">
<label>Name (e.g. @, www, mail)</label><input type="text" name="name" required>
<label>Type</label>
<select name="type"><option>A</option><option>AAAA</option><option>CNAME</option><option>MX</option><option>TXT</option><option>NS</option><option>SRV</option><option>CAA</option></select>
<label>Value</label><input type="text" name="value" required>
<label>TTL</label><input type="number" name="ttl" value="14400">
<p style="margin-top:14px"><button class="btn primary" type="submit">Add Record</button></p>
</form>
<?php endif; ?>
<?php page_foot(); ?>
