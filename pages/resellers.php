<?php
// Manage Resellers (root only).
// A reseller is a WHM login (role=reseller) who can create and manage only
// the accounts they own. Reseller limits are enforced in this panel
// (owner field on accounts) — the panel is standalone, there is no
// external server panel with a reseller concept.
require_role('root');
require_once __DIR__ . '/../lib/layout.php';
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    if ($do === 'create') {
        $u = strtolower(trim($_POST['username'] ?? ''));
        $email = trim($_POST['email'] ?? '');
        $pass = (string)($_POST['password'] ?? '');
        if (!preg_match('/^[a-z][a-z0-9_]{2,15}$/', $u)) $err = 'Username: 3–16 chars, starts with a letter, lowercase letters/digits/_ only.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email address.';
        elseif (strlen($pass) < 8) $err = 'Password must be at least 8 characters.';
        else {
            $st = db()->prepare('SELECT COUNT(*) FROM whm_users WHERE username=?');
            $st->execute([$u]);
            if ((int)$st->fetchColumn() > 0) $err = 'That username already exists.';
            else {
                $st = db()->prepare("INSERT INTO whm_users (username, password_hash, role, email, created_at) VALUES (?,?, 'reseller', ?, ?)");
                $st->execute([$u, password_hash($pass, PASSWORD_DEFAULT), $email, date('Y-m-d H:i:s')]);
                audit('reseller_create', $u);
                $msg = 'Reseller "' . $u . '" created. They log in at the WHM port (' . (int)($CFG['whm_port'] ?? 3099) . ') and see only their own accounts.';
            }
        }
    } elseif ($do === 'delete') {
        $u = trim($_POST['username'] ?? '');
        if ($u === '') $err = 'Missing reseller username.';
        else {
            // Reassign their accounts to root so nothing is orphaned.
            $st = db()->prepare("UPDATE accounts SET owner='root' WHERE owner=?");
            $st->execute([$u]);
            $st = db()->prepare("DELETE FROM whm_users WHERE username=? AND role='reseller'");
            $st->execute([$u]);
            audit('reseller_delete', $u . ' (accounts reassigned to root)');
            $msg = 'Reseller "' . $u . '" deleted; their accounts were reassigned to root.';
        }
    }
}
page_head('Manage Resellers', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Manage Resellers</h1>
<p class="sub">Resellers are a WHM concept: a reseller login can create and manage only accounts they own. Reseller limits are enforced in this panel (owner field on accounts).</p>
<h2>Create Reseller</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="create">
<label>Username</label><input type="text" name="username" required pattern="[a-z][a-z0-9_]{2,15}">
<label>Email</label><input type="email" name="email" required>
<label>Password (min 8 chars)</label><input type="password" name="password" required>
<p style="margin-top:14px"><button class="btn primary" type="submit">Create Reseller</button></p>
</form>
<h2>Resellers</h2>
<?php
$rows = db()->query("SELECT * FROM whm_users WHERE role='reseller' ORDER BY username")->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) echo '<div class="card">No resellers yet.</div>';
else {
    echo '<table><tr><th>Username</th><th>Email</th><th>Accounts owned</th><th>Created</th><th>Actions</th></tr>';
    foreach ($rows as $r) {
        $st = db()->prepare('SELECT COUNT(*) FROM accounts WHERE owner=?');
        $st->execute([$r['username']]);
        $n = (int)$st->fetchColumn();
        echo '<tr><td>' . h($r['username']) . '</td><td>' . h($r['email']) . '</td><td>' . $n . '</td><td>' . h($r['created_at']) . '</td><td>'
            . '<form method="post" style="display:inline" onsubmit="return confirm(\'Delete reseller ' . h($r['username']) . '? Their accounts move to root.\')">'
            . '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'
            . '<input type="hidden" name="do" value="delete"><input type="hidden" name="username" value="' . h($r['username']) . '">'
            . '<button class="linkbtn danger" type="submit">Delete</button></form></td></tr>';
    }
    echo '</table>';
}
page_foot();
