<?php
// JetBackup-style screen: lists real snapshots created by this panel
// (stored in storage/backups/<username>/) plus the full-backup download
// from Backup. NOTE: real JetBackup is a paid cPanel plugin; this panel
// keeps its own snapshots here, using the same zip format. A snapshot is
// a zip of the session home (fm_home()): a user snapshots only their own
// home, root snapshots all homes.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$fm = file_manager();
$scope = ($a = acting_account()) ? $a['username'] : (current_role() === 'root' ? 'root' : (string)current_user());
$dir = __DIR__ . '/../storage/backups/' . preg_replace('/[^a-z0-9_]/', '_', $scope);
if (!is_dir($dir)) mkdir($dir, 0750, true);
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'snapshot') {
        $name = 'snapshot-' . date('Ymd-His') . '.zip';
        $src = tempnam(sys_get_temp_dir(), 'jb-') . '.zip';
        $zip = new ZipArchive();
        $zip->open($src, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $base = $fm->base();
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($it as $f) {
            $rel = substr($f->getPathname(), strlen($base) + 1);
            if (str_starts_with($rel, 'storage/')) continue;
            $f->isDir() ? $zip->addEmptyDir($rel) : $zip->addFile($f->getPathname(), $rel);
        }
        $zip->close();
        rename($src, $dir . '/' . $name);
        flash('Snapshot created: ' . $name); audit('jetbackup_snapshot', $name);
        redirect('index.php?page=jetbackup');
    }
    if (($_POST['action'] ?? '') === 'delete') {
        $f = basename($_POST['file'] ?? '');
        if ($f !== '' && is_file($dir . '/' . $f)) { unlink($dir . '/' . $f); flash('Snapshot deleted.'); }
        redirect('index.php?page=jetbackup');
    }
}
if (isset($_GET['download'])) {
    $f = basename($_GET['download']);
    $p = $dir . '/' . $f;
    if (is_file($p)) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $f . '"');
        header('Content-Length: ' . filesize($p));
        readfile($p); exit;
    }
    $err = 'Snapshot not found.';
}
$snaps = [];
foreach (scandir($dir) as $f) { if (str_ends_with($f, '.zip')) $snaps[] = ['name' => $f, 'size' => filesize($dir . '/' . $f), 'mtime' => filemtime($dir . '/' . $f)]; }
usort($snaps, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
page_head('JetBackup');
?>
<h1>JetBackup</h1><p class="sub">Snapshots of your files, stored on this server. (JetBackup itself is a paid cPanel plugin — this is the 19IO equivalent using the same zip format.)</p>
<?php if ($err): ?><div class="error"><?= h($err) ?></div><?php endif; ?>
<div class="card"><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="snapshot">
<button class="btn primary" type="submit">+ Create Snapshot Now</button></form></div>
<table><thead><tr><th>Snapshot</th><th>Size</th><th>Created</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($snaps as $s): ?>
<tr><td><?= h($s['name']) ?></td><td><?= fmt_bytes($s['size']) ?></td><td><?= date('Y-m-d H:i', $s['mtime']) ?></td>
<td><a class="btn small" href="index.php?page=jetbackup&download=<?= urlencode($s['name']) ?>">Download</a>
<form method="post" style="display:inline" onsubmit="return confirmDelete()"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="file" value="<?= h($s['name']) ?>"><button class="btn danger small" type="submit">Delete</button></form>
<a class="btn small" href="index.php?page=backup">Restore →</a></td></tr>
<?php endforeach; ?></tbody></table>
<?php if (!$snaps): ?><p class="sub">No snapshots yet.</p><?php endif; ?>
<?php page_foot(); ?>
