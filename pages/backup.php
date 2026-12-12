<?php
// Backup.
// Root / reseller: panel-data backup (accounts, websites, plugins, templates,
// settings) as a zip — NOT a full-server backup. Full-server backups need a
// root cron (tar + mysqldump); the README gives the commands.
// User (or root viewing as a user): real file backup — download a zip of
// their own home directory, and restore a backup zip into it.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$role = current_role();
$va = view_as_account();
$msg = ''; $err = '';
$backupDir = __DIR__ . '/../storage/backups';
if (!is_dir($backupDir)) mkdir($backupDir, 0750, true);

// ---------- user file backup: download ----------
if (isset($_GET['download_files']) && ($role === 'user' || $va)) {
    $acct = acting_account();
    if (!$acct) { $err = 'No account linked to your login.'; }
    else {
        $base = rtrim($CFG['home_path'], '/') . '/' . $acct['username'];
        $tmp = tempnam(sys_get_temp_dir(), '19io-backup-') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) $err = 'Could not create backup zip.';
        else {
            if (is_dir($base)) {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $f) {
                    $rel = substr($f->getPathname(), strlen($base) + 1);
                    $f->isDir() ? $zip->addEmptyDir($rel) : $zip->addFile($f->getPathname(), $rel);
                }
            }
            $zip->addFromString('19IO-BACKUP-MANIFEST.txt', "19IO Panel backup\nDate: " . date('Y-m-d H:i:s') . "\nAccount: " . $acct['username'] . "\nHome: $base\n");
            $zip->close();
            audit('backup_download_files', $acct['username']);
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="19io-backup-' . $acct['username'] . '-' . date('Ymd-His') . '.zip"');
            header('Content-Length: ' . filesize($tmp));
            readfile($tmp); unlink($tmp); exit;
        }
    }
}

// ---------- POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    if ($do === 'save_config' && in_array($role, ['root', 'reseller'], true)) {
        $st = db()->prepare('REPLACE INTO settings (key, value) VALUES (?, ?)');
        $st->execute(['backup_enabled', !empty($_POST['backup_enabled']) ? '1' : '0']);
        $st->execute(['backup_keep_days', (string)max(1, (int)($_POST['backup_keep_days'] ?? 7))]);
        audit('backup_config', 'enabled=' . (!empty($_POST['backup_enabled']) ? '1' : '0'));
        $msg = 'Backup configuration saved. (Scheduled full-server backups still need a root cron — see the note below.)';
    } elseif ($do === 'create' && in_array($role, ['root', 'reseller'], true)) {
        $stamp = date('Ymd_His');
        $zipName = 'panel-backup-' . $stamp . '.zip';
        $zipPath = $backupDir . '/' . $zipName;
        $export = [
            'type' => '19io-panel-backup', 'created' => date('Y-m-d H:i:s'),
            'accounts' => db()->query('SELECT * FROM accounts')->fetchAll(PDO::FETCH_ASSOC),
            'websites' => db()->query('SELECT * FROM websites')->fetchAll(PDO::FETCH_ASSOC),
            'plugins' => db()->query('SELECT * FROM plugins')->fetchAll(PDO::FETCH_ASSOC),
            'settings' => db()->query('SELECT * FROM settings')->fetchAll(PDO::FETCH_ASSOC),
            'templates' => ['suspended.html' => template_get('suspended'), 'default.html' => template_get('default')],
        ];
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) $err = 'Could not create the backup zip.';
        else {
            $zip->addFromString('panel-data.json', json_encode($export, JSON_PRETTY_PRINT));
            $zip->close();
            $st = db()->prepare('INSERT INTO backups (filename, size, note, created_at) VALUES (?,?,?,?)');
            $st->execute([$zipName, filesize($zipPath), 'Panel-data backup', date('Y-m-d H:i:s')]);
            audit('backup_create', $zipName);
            $msg = 'Backup created: ' . $zipName . ' (' . fmt_bytes((int)filesize($zipPath)) . ').';
        }
    } elseif ($do === 'delete' && in_array($role, ['root', 'reseller'], true)) {
        $fn = basename((string)($_POST['filename'] ?? ''));
        $path = $backupDir . '/' . $fn;
        if ($fn !== '' && is_file($path) && str_starts_with($fn, 'panel-backup-')) {
            unlink($path);
            $st = db()->prepare('DELETE FROM backups WHERE filename=?');
            $st->execute([$fn]);
            audit('backup_delete', $fn);
            $msg = 'Backup deleted: ' . $fn;
        } else $err = 'Backup not found.';
    } elseif ($do === 'restore' && in_array($role, ['root', 'reseller'], true) && !empty($_FILES['backup_zip']['tmp_name'])) {
        $zip = new ZipArchive();
        if ($zip->open($_FILES['backup_zip']['tmp_name']) !== true) $err = 'Not a valid .zip file.';
        else {
            $json = $zip->getFromName('panel-data.json');
            $zip->close();
            $data = json_decode((string)$json, true);
            if (!is_array($data) || ($data['type'] ?? '') !== '19io-panel-backup') $err = 'This zip is not a 19IO panel-data backup (missing panel-data.json).';
            else {
                $n = 0;
                $st = db()->prepare('INSERT OR IGNORE INTO accounts (username, domain, email, package, owner, status, disk_quota_mb, bw_quota_mb, created_at) VALUES (?,?,?,?,?,?,?,?,?)');
                foreach ($data['accounts'] as $a) {
                    $st->execute([$a['username'], $a['domain'], $a['email'], $a['package'], $a['owner'], $a['status'], (int)$a['disk_quota_mb'], (int)$a['bw_quota_mb'], $a['created_at']]);
                    $n += $st->rowCount();
                }
                if (!empty($data['templates']['suspended.html'])) template_save('suspended', $data['templates']['suspended.html']);
                if (!empty($data['templates']['default.html'])) template_save('default', $data['templates']['default.html']);
                audit('backup_restore', 'imported ' . $n . ' accounts');
                $msg = 'Restore done — ' . $n . ' new account(s) imported (existing usernames were kept, not overwritten). Templates restored from the backup. Websites are NOT re-created from a panel-data backup — re-create them on the Domains page.';
            }
        }
    } elseif ($do === 'restore_files' && ($role === 'user' || $va) && !empty($_FILES['backup']['tmp_name']) && is_uploaded_file($_FILES['backup']['tmp_name'])) {
        $acct = acting_account();
        $zip = new ZipArchive();
        if ($zip->open($_FILES['backup']['tmp_name']) !== true) $err = 'Not a valid zip file.';
        else {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_contains($zip->getNameIndex($i), '..')) { $err = 'Unsafe zip entry.'; break; }
            }
            if (!$err) {
                $base = rtrim($CFG['home_path'], '/') . '/' . $acct['username'];
                if (!is_dir($base)) mkdir($base, 0755, true);
                $ok = $zip->extractTo($base);
                $zip->close();
                $ok ? $msg = 'Backup restored into your home directory.' : $err = 'Restore failed.';
                if ($ok) audit('backup_restore_files', $acct['username'] . ' / ' . basename($_FILES['backup']['name']));
            }
        }
    }
}

if (isset($_GET['download']) && in_array($role, ['root', 'reseller'], true)) {
    $fn = basename((string)$_GET['download']);
    $path = $backupDir . '/' . $fn;
    if ($fn !== '' && is_file($path) && str_starts_with($fn, 'panel-backup-')) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $fn . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
    $err = 'Backup not found.';
}

page_head('Backup', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Backup</h1>
<?php if ($role === 'user' || $va): $acct = acting_account(); ?>
<div class="card"><h3>Download Backup</h3>
<p>Creates a zip of your home directory (<code><?= h(rtrim($CFG['home_path'], '/') . '/' . ($acct['username'] ?? '')) ?></code>).</p>
<p style="margin-top:12px"><a class="btn primary" href="index.php?page=backup&amp;download_files=1">⬇ Download Full Backup</a></p></div>
<div class="card"><h3>Restore Backup</h3>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="do" value="restore_files">
<label>Backup zip file</label><input type="file" name="backup" accept=".zip" required>
<p style="margin-top:12px"><button class="btn primary" type="submit">Restore</button></p></form></div>
<?php else: ?>
<div class="card">
<p><b>Scope — read this:</b> this page backs up <b>panel data only</b> (accounts, websites, plugins, templates, settings). It does <b>not</b> back up users' web files or databases. For a full-server backup, add a root cron on the VPS (see README) that tars the panel home and dumps the SQLite database.</p>
</div>
<h2>Settings</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="save_config">
<label><input type="checkbox" name="backup_enabled" value="1" <?= setting('backup_enabled') === '1' ? 'checked' : '' ?>> Panel-data backups enabled</label>
<label>Keep backups (days)</label><input type="number" name="backup_keep_days" value="<?= (int)setting('backup_keep_days', '7') ?>">
<p style="margin-top:14px"><button class="btn primary" type="submit">Save Configuration</button></p>
</form>
<h2>Create a Backup Now</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="create">
<button class="btn primary" type="submit">Create Panel-Data Backup</button>
</form>
<h2>Backups</h2>
<?php
$rows = db()->query('SELECT * FROM backups ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) echo '<div class="card">No backups yet.</div>';
else {
    echo '<table><tr><th>File</th><th>Size</th><th>Created</th><th>Actions</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td>' . h($r['filename']) . '</td><td>' . fmt_bytes((int)$r['size']) . '</td><td>' . h($r['created_at']) . '</td><td>'
            . '<a href="index.php?page=backup&amp;download=' . urlencode($r['filename']) . '">Download</a> &middot; '
            . '<form method="post" style="display:inline" onsubmit="return confirm(\'Delete this backup?\')">'
            . '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'
            . '<input type="hidden" name="do" value="delete"><input type="hidden" name="filename" value="' . h($r['filename']) . '">'
            . '<button class="linkbtn danger" type="submit">Delete</button></form></td></tr>';
    }
    echo '</table>';
}
?>
<h2>Restore from Backup</h2>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="restore">
<label>Panel-data backup zip (made by this page)</label>
<input type="file" name="backup_zip" accept=".zip" required>
<p style="margin-top:14px"><button class="btn primary" type="submit">Restore</button></p>
</form>
<?php endif; ?>
<?php page_foot(); ?>
