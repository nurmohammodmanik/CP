<?php
// Cron Jobs — STANDALONE.
// Jobs are stored in the panel database and exported to
// storage/cron/<username>.txt in crontab format. They are NOT live until
// root installs that file into the user's crontab — run
// scripts/apply-vhosts.sh (it installs cron files too) or copy the file
// by hand: crontab -u <username> storage/cron/<username>.txt
// The page says so honestly instead of pretending the job is running.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$acct = acting_account();
$msg = ''; $err = '';
if (!$acct && current_role() === 'user') $err = 'No account linked to your login.';
function cron_field_ok(string $v): bool
{
    return (bool)preg_match('/^(\*|[0-9,\-\/]+)$/', $v);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $acct) {
    csrf_check();
    $act = $_POST['action'] ?? '';
    if ($act === 'add') {
        $min = trim($_POST['min'] ?? '*'); $hour = trim($_POST['hour'] ?? '*');
        $day = trim($_POST['day'] ?? '*'); $month = trim($_POST['month'] ?? '*');
        $dow = trim($_POST['dow'] ?? '*'); $cmd = trim($_POST['cmd'] ?? '');
        if (!cron_field_ok($min) || !cron_field_ok($hour) || !cron_field_ok($day) || !cron_field_ok($month) || !cron_field_ok($dow)) $err = 'Schedule fields may only contain digits, *, commas, dashes and slashes.';
        elseif ($cmd === '') $err = 'Command is required.';
        else {
            $st = db()->prepare('INSERT INTO cron_jobs (account_id, username, min, hour, day, month, dow, command, created_at) VALUES (?,?,?,?,?,?,?,?,?)');
            $st->execute([$acct['id'], $acct['username'], $min, $hour, $day, $month, $dow, $cmd, date('Y-m-d H:i:s')]);
            cron_export($acct);
            audit('cron_add', $acct['username'] . ' ' . $cmd);
            $msg = 'Cron job saved and exported to storage/cron/' . $acct['username'] . '.txt — run scripts/apply-vhosts.sh as root to install it into the crontab.';
        }
    } elseif ($act === 'delete') {
        $id = (int)($_POST['job'] ?? 0);
        $st = db()->prepare('DELETE FROM cron_jobs WHERE id=? AND account_id=?');
        $st->execute([$id, $acct['id']]);
        cron_export($acct);
        audit('cron_delete', $acct['username'] . ' job ' . $id);
        $msg = 'Cron job deleted (export updated — re-run the apply script as root to remove it from the crontab).';
    } elseif ($act === 'toggle') {
        $id = (int)($_POST['job'] ?? 0);
        $st = db()->prepare('UPDATE cron_jobs SET enabled = 1 - enabled WHERE id=? AND account_id=?');
        $st->execute([$id, $acct['id']]);
        cron_export($acct);
        $msg = 'Cron job toggled (export updated — re-run the apply script as root).';
    }
}
page_head('Cron Jobs', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Cron Jobs</h1>
<p class="sub">Jobs are stored here and exported to <code>storage/cron/&lt;username&gt;.txt</code>. They run only after root installs that file into the user's crontab (<code>scripts/apply-vhosts.sh</code> does it).</p>
<?php if ($acct): ?>
<div class="card"><h3>Add Cron Job</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="add">
<div style="display:grid;grid-template-columns:repeat(5,1fr);gap:8px">
<div><label>Minute</label><input type="text" name="min" value="*" required></div>
<div><label>Hour</label><input type="text" name="hour" value="*" required></div>
<div><label>Day</label><input type="text" name="day" value="*" required></div>
<div><label>Month</label><input type="text" name="month" value="*" required></div>
<div><label>Weekday</label><input type="text" name="dow" value="*" required></div></div>
<label>Command</label><input type="text" name="cmd" required placeholder="curl -s https://example.com/cron.php">
<p style="margin-top:12px"><button class="btn primary" type="submit">Add Cron Job</button></p></form></div>
<?php
$st = db()->prepare('SELECT * FROM cron_jobs WHERE account_id=? ORDER BY id');
$st->execute([$acct['id']]);
$jobs = $st->fetchAll(PDO::FETCH_ASSOC);
if (!$jobs) echo '<div class="card">No cron jobs yet.</div>';
else {
    echo '<table><tr><th>Schedule</th><th>Command</th><th>Enabled</th><th>Actions</th></tr>';
    foreach ($jobs as $j) {
        echo '<tr><td>' . h($j['min'] . ' ' . $j['hour'] . ' ' . $j['day'] . ' ' . $j['month'] . ' ' . $j['dow']) . '</td><td><code>' . h($j['command']) . '</code></td><td>' . ((int)$j['enabled'] ? 'Yes' : 'No') . '</td><td>'
            . '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><input type="hidden" name="action" value="toggle"><input type="hidden" name="job" value="' . (int)$j['id'] . '"><button class="linkbtn" type="submit">' . ((int)$j['enabled'] ? 'Disable' : 'Enable') . '</button></form> &middot; '
            . '<form method="post" style="display:inline" onsubmit="return confirm(\'Delete this cron job?\')"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="job" value="' . (int)$j['id'] . '"><button class="linkbtn danger" type="submit">Delete</button></form></td></tr>';
    }
    echo '</table>';
}
endif; ?>
<?php page_foot(); ?>
