<?php
// Databases — STANDALONE local SQLite databases.
// Each database is a real .sqlite file under the account's home
// (<home>/<username>/databases/<name>.sqlite), created with PDO so it is
// immediately usable from PHP. MySQL/MariaDB is NOT managed here: creating
// a MySQL database needs a server database user, which this panel does not
// hold — see README. The page says so honestly instead of faking MySQL.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$acct = acting_account();
$msg = ''; $err = '';
if (!$acct && current_role() === 'user') $err = 'No account linked to your login.';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $acct) {
    csrf_check();
    $act = $_POST['action'] ?? '';
    if ($act === 'add') {
        $name = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($_POST['db'] ?? '')));
        if ($name === '' || strlen($name) > 32) $err = 'Database name: lowercase letters, digits, underscore only (max 32 chars).';
        else {
            $dir = rtrim($CFG['home_path'], '/') . '/' . $acct['username'] . '/databases';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            $path = $dir . '/' . $name . '.sqlite';
            $st = db()->prepare('SELECT COUNT(*) FROM databases WHERE account_id=? AND name=?');
            $st->execute([$acct['id'], $name]);
            if ((int)$st->fetchColumn() > 0 || is_file($path)) $err = 'A database with that name already exists.';
            else {
                try {
                    $pdo2 = new PDO('sqlite:' . $path);
                    $pdo2->exec("CREATE TABLE IF NOT EXISTS _19io_meta (k TEXT PRIMARY KEY, v TEXT)");
                    $pdo2->exec("INSERT OR REPLACE INTO _19io_meta (k, v) VALUES ('created_by', '19IO Panel')");
                    $pdo2 = null;
                    $st = db()->prepare('INSERT INTO databases (account_id, username, name, path, size, created_at) VALUES (?,?,?,?,?,?)');
                    $st->execute([$acct['id'], $acct['username'], $name, $path, filesize($path), date('Y-m-d H:i:s')]);
                    audit('db_add', $acct['username'] . ' / ' . $name);
                    $msg = 'Database created: ' . $name . ' (' . $path . '). Use it from PHP with PDO sqlite:' . $path;
                } catch (Throwable $e) { $err = 'Could not create database: ' . $e->getMessage(); }
            }
        }
    } elseif ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = db()->prepare('SELECT * FROM databases WHERE id=? AND account_id=?');
        $st->execute([$id, $acct['id']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) $err = 'Database not found.';
        else {
            if (is_file($row['path'])) unlink($row['path']);
            $st = db()->prepare('DELETE FROM databases WHERE id=?');
            $st->execute([$id]);
            audit('db_delete', $acct['username'] . ' / ' . $row['name']);
            $msg = 'Database "' . $row['name'] . '" deleted (file removed).';
        }
    }
}
page_head('Databases', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Databases</h1>
<p class="sub">Local SQLite databases managed by this panel (one real <code>.sqlite</code> file per database, under your home). MySQL/MariaDB is not managed here — see README.</p>
<?php if ($acct): ?>
<div class="card"><h3>Create Database</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="add">
<label>Database name</label><input type="text" name="db" required placeholder="mysite">
<p style="margin-top:12px"><button class="btn primary" type="submit">Create Database</button></p></form></div>
<?php
$st = db()->prepare('SELECT * FROM databases WHERE account_id=? ORDER BY name');
$st->execute([$acct['id']]);
$dbs = $st->fetchAll(PDO::FETCH_ASSOC);
if (!$dbs) echo '<div class="card">No databases yet.</div>';
else {
    echo '<table><tr><th>Database</th><th>File</th><th>Size</th><th>Created</th><th>Actions</th></tr>';
    foreach ($dbs as $d) {
        $size = is_file($d['path']) ? filesize($d['path']) : (int)$d['size'];
        echo '<tr><td>' . h($d['name']) . '</td><td><code>' . h($d['path']) . '</code></td><td>' . fmt_bytes($size) . '</td><td>' . h($d['created_at']) . '</td><td>'
            . '<form method="post" style="display:inline" onsubmit="return confirm(\'Delete database ' . h($d['name']) . '? The file will be removed.\')"><input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'
            . '<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . (int)$d['id'] . '">'
            . '<button class="btn danger small" type="submit">Delete</button></form></td></tr>';
    }
    echo '</table>';
}
endif; ?>
<?php page_foot(); ?>
