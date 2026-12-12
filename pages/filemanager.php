<?php
// File Manager — cPanel style: +/- folder tree, right-click menu, Show
// Hidden Files, Home / username breadcrumb. Operates ONLY inside the
// session home (fm_home()): a user sees only their own home, root sees
// all homes, a reseller sees only their own accounts' folders.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$fm = file_manager();
$err = ''; $msg = '';
$path = $_GET['path'] ?? '';
if ($fm->resolve($path) === null || !fm_path_allowed($path)) $path = '';

// --- File Manager display prefs (per session) ---
// Show Hidden Files toggle: dotfiles (names starting with .) are hidden
// from the tree and the file list unless this is on.
if (isset($_GET['show_hidden'])) {
    $_SESSION['fm_show_hidden'] = ($_GET['show_hidden'] === '1');
    redirect('index.php?page=filemanager&path=' . urlencode($path));
}
$showHidden = !empty($_SESSION['fm_show_hidden']);
// Folder-tree expand/collapse state (per session): '+' = collapsed,
// click expands and becomes '−'; '−' = expanded, click collapses.
if (!isset($_SESSION['fm_expanded']) || !is_array($_SESSION['fm_expanded'])) {
    $_SESSION['fm_expanded'] = [''];
}
if (isset($_GET['toggle_tree'])) {
    $t = trim((string)$_GET['toggle_tree'], '/');
    if ($fm->resolve($t) !== null) {
        $ex = &$_SESSION['fm_expanded'];
        $k = array_search($t, $ex, true);
        if ($k === false) $ex[] = $t; else unset($ex[$k]);
    }
    redirect('index.php?page=filemanager&path=' . urlencode($path));
}
// Always expand the ancestors of the folder currently open, so the
// tree shows where you are.
$expanded = $_SESSION['fm_expanded'];
$acc = '';
foreach (explode('/', trim($path, '/')) as $seg) {
    if ($seg === '') continue;
    $acc .= ($acc === '' ? '' : '/') . $seg;
    if (!in_array($acc, $expanded, true)) $expanded[] = $acc;
}
$clip = &$_SESSION['clipboard']; // ['mode'=>'copy|move','items'=>[...], 'from'=>path]

// --- actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? '';
    try {
        switch ($act) {
            case 'mkdir':
                $ok = $fm->mkdir(ltrim($path . '/' . trim($_POST['name'] ?? ''), '/'));
                $ok ? $msg = 'Folder created.' : $err = 'Could not create folder.';
                break;
            case 'mkfile':
                $ok = $fm->mkfile(ltrim($path . '/' . trim($_POST['name'] ?? ''), '/'));
                $ok ? $msg = 'File created.' : $err = 'Could not create file.';
                break;
            case 'delete':
                $ok = true;
                foreach ((array)($_POST['sel'] ?? []) as $s) $ok = $fm->delete($s) && $ok;
                $ok ? $msg = 'Deleted.' : $err = 'Delete failed (check the path).';
                audit('fm_delete', implode(',', (array)($_POST['sel'] ?? [])));
                break;
            case 'rename':
                $ok = $fm->rename($_POST['old'] ?? '', $_POST['new'] ?? '');
                $ok ? $msg = 'Renamed.' : $err = 'Rename failed.';
                break;
            case 'move':
                $ok = true;
                foreach ((array)($_POST['sel'] ?? []) as $s) {
                    $dest = ltrim(($_POST['dest'] ?? '') . '/' . basename($s), '/');
                    $ok = $fm->move($s, $dest) && $ok;
                }
                $ok ? $msg = 'Moved.' : $err = 'Move failed.';
                break;
            case 'copy':
                $clip = ['mode' => 'copy', 'items' => (array)($_POST['sel'] ?? [])];
                $msg = 'Copied to clipboard — open the destination folder and press Paste.';
                break;
            case 'cut':
                $clip = ['mode' => 'move', 'items' => (array)($_POST['sel'] ?? [])];
                $msg = 'Cut to clipboard — open the destination folder and press Paste.';
                break;
            case 'paste':
                if (!empty($clip['items'])) {
                    $ok = true;
                    foreach ($clip['items'] as $s) {
                        $dest = ltrim($path . '/' . basename($s), '/');
                        $ok = ($clip['mode'] === 'copy' ? $fm->copy($s, $dest) : $fm->move($s, $dest)) && $ok;
                    }
                    $clip = null;
                    $ok ? $msg = 'Pasted.' : $err = 'Paste failed.';
                }
                break;
            case 'chmod':
                $mode = octdec(preg_replace('/[^0-7]/', '', (string)($_POST['mode'] ?? '644')));
                $ok = $fm->chmod($_POST['target'] ?? '', $mode);
                $ok ? $msg = 'Permissions updated.' : $err = 'Permission change failed.';
                break;
            case 'save':
                $ok = $fm->write($_POST['target'] ?? '', (string)($_POST['content'] ?? ''));
                $ok ? $msg = 'File saved.' : $err = 'Save failed.';
                break;
            case 'zip':
                $tmp = $fm->zip($path, (array)($_POST['sel'] ?? []));
                if ($tmp) {
                    $name = 'archive-' . date('Ymd-His') . '.zip';
                    $dest = ltrim($path . '/' . $name, '/');
                    $ok = $fm->copy($tmp, $dest) || copy($tmp, $fm->resolve($dest));
                    // store zip inside the folder directly:
                    if (!$ok) { copy($tmp, $fm->resolve($dest)); }
                    unlink($tmp);
                    $msg = 'Zip created: ' . $name;
                } else $err = 'Zip failed.';
                break;
            case 'zip_one': // context menu: Compress one file/folder
                $t = $_POST['target'] ?? '';
                $parent = dirname($t) === '.' ? '' : dirname($t);
                $tmp = $fm->zip($parent, [basename($t)]);
                if ($tmp) {
                    $name = 'archive-' . date('Ymd-His') . '.zip';
                    $dest = ltrim($parent . '/' . $name, '/');
                    $ok = $fm->copy($tmp, $dest) || copy($tmp, $fm->resolve($dest));
                    if (!$ok) { copy($tmp, $fm->resolve($dest)); }
                    unlink($tmp);
                    $msg = 'Zip created: ' . $name;
                } else $err = 'Zip failed.';
                break;
            case 'unzip':
                $ok = $fm->unzip($_POST['target'] ?? '', $path);
                $ok ? $msg = 'Extracted.' : $err = 'Unzip failed.';
                break;
            case 'upload':
                if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
                    $dest = $fm->resolve(ltrim($path . '/' . basename($_FILES['file']['name']), '/'));
                    if ($dest && move_uploaded_file($_FILES['file']['tmp_name'], $dest)) $msg = 'Uploaded: ' . basename($_FILES['file']['name']);
                    else $err = 'Upload failed.';
                } else $err = 'No file received.';
                break;
        }
    } catch (Throwable $e) { $err = $e->getMessage(); }
    if ($msg) flash($msg);
    if ($err) $_SESSION['fm_err'] = $err;
    redirect('index.php?page=filemanager&path=' . urlencode($path));
}
$err = $_SESSION['fm_err'] ?? ''; unset($_SESSION['fm_err']);
if (isset($_GET['download'])) {
    $p = $fm->resolve($_GET['download']);
    if ($p && is_file($p)) {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($p) . '"');
        header('Content-Length: ' . filesize($p));
        readfile($p); exit;
    }
    $err = 'File not found.';
}
$edit = $_GET['edit'] ?? null;
$editContent = $edit !== null ? $fm->read($edit) : null;
$view = $_GET['view'] ?? null; // context menu: read-only View (files only)
$viewContent = $view !== null ? $fm->read($view) : null;
$items = $fm->list($path, $showHidden);
// Reseller at the root listing sees only their own accounts' folders.
if (current_role() === 'reseller' && $path === '' && view_as_account() === null) {
    $owned = array_map(fn($a) => $a['username'], visible_accounts());
    $items = array_values(array_filter($items, fn($it) => !$it['is_dir'] || in_array($it['name'], $owned, true)));
}

/** Render one folder-tree row (cPanel style): a + / − toggle BEFORE the
 *  folder name. '+' = collapsed, click expands real subfolders and the
 *  sign becomes '−'; '−' = expanded, click collapses and becomes '+'.
 *  Files get no sign. Children are loaded from the real filesystem
 *  only for expanded folders. */
function fm_tree_row(FileManager $fm, string $rel, string $label, array $expanded, bool $showHidden, string $curPath, int $depth): void
{
    if ($depth > 10) return;
    $isOpen = in_array($rel, $expanded, true);
    $sign = $isOpen ? '−' : '+';
    $tglUrl = 'index.php?page=filemanager&path=' . urlencode($curPath) . '&toggle_tree=' . urlencode($rel);
    $openUrl = 'index.php?page=filemanager&path=' . urlencode($rel);
    $cls = ($rel === $curPath || ($rel === '' && $curPath === '')) ? ' class="cur"' : '';
    echo '<li' . $cls . '><a class="tgl" href="' . h($tglUrl) . '" title="' . ($isOpen ? 'Collapse' : 'Expand') . '">' . $sign . '</a> '
        . '📁 <a href="' . h($openUrl) . '" data-fm-item data-rel="' . h($rel) . '" data-is-dir="1">' . h($label) . '</a>';
    if ($isOpen) {
        $kids = $fm->subfolders($rel, $showHidden);
        if ($kids) {
            echo '<ul class="tree">';
            foreach ($kids as $k) fm_tree_row($fm, $k['rel'], $k['name'], $expanded, $showHidden, $curPath, $depth + 1);
            echo '</ul>';
        }
    }
    echo '</li>';
}
page_head('File Manager');
?>
<h1>File Manager</h1>
<p class="sub">Home: <code><?= h($fm->base()) ?></code></p>
<?php if ($err): ?><div class="error"><?= h($err) ?></div><?php endif; ?>
<div class="breadcrumb">
  <a href="index.php?page=filemanager">Home</a> / <?= h(fm_scope_label()) ?>
  <?php $acc=''; foreach (explode('/', trim($path,'/')) as $seg) { if($seg==='')continue; $acc.='/'.$seg; echo ' / <a href="index.php?page=filemanager&path='.urlencode(ltrim($acc,'/')).'">'.h($seg).'</a>'; } ?>
</div>
<form method="post" id="fmform" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<div class="toolbar">
  <button class="btn" type="button" onclick="openModal('m-newfile')">+ New File</button>
  <button class="btn" type="button" onclick="openModal('m-newfolder')">+ New Folder</button>
  <button class="btn" type="button" onclick="openModal('m-upload')">⬆ Upload</button>
  <button class="btn" type="submit" name="action" value="copy">Copy</button>
  <button class="btn" type="submit" name="action" value="cut">Cut</button>
  <button class="btn" type="submit" name="action" value="paste" <?= empty($clip['items']) ? 'disabled' : '' ?>>Paste<?= !empty($clip['items']) ? ' ('.count($clip['items']).')' : '' ?></button>
  <button class="btn" type="submit" name="action" value="zip">Zip</button>
  <button class="btn danger" type="submit" name="action" value="delete" onclick="return confirmDelete()">Delete</button>
  <span class="sp"></span>
  <a class="btn" href="index.php?page=filemanager&path=<?= urlencode($path) ?>&show_hidden=<?= $showHidden ? '0' : '1' ?>" title="Show or hide dotfiles (.htaccess, .env, …)"><?= $showHidden ? '✓ Hide Hidden Files' : 'Show Hidden Files' ?></a>
  <label style="display:inline"><input type="checkbox" id="selall"> Select all</label>
</div>
<div class="fm-wrap">
<div class="fm-tree">
  <h3>Folders</h3>
  <ul class="tree"><?php fm_tree_row($fm, '', 'Home', $expanded, $showHidden, $path, 0); ?></ul>
</div>
<div class="fm-main">
<table><thead><tr><th></th><th>Name</th><th>Size</th><th>Modified</th><th>Perms</th><th>Actions</th></tr></thead><tbody>
<?php if ($path !== ''): ?><tr><td></td><td><a href="index.php?page=filemanager&path=<?= urlencode(dirname($path) === '.' ? '' : dirname($path)) ?>">⬆ Parent directory</a></td><td></td><td></td><td></td><td></td></tr><?php endif; ?>
<?php foreach ($items as $it): ?>
<tr data-fm-item data-rel="<?= h($it['rel']) ?>" data-is-dir="<?= $it['is_dir'] ? '1' : '0' ?>" data-is-zip="<?= (!$it['is_dir'] && str_ends_with(strtolower($it['name']), '.zip')) ? '1' : '0' ?>">
  <td><input type="checkbox" name="sel[]" value="<?= h($it['rel']) ?>"></td>
  <td><?= $it['is_dir'] ? '📁' : '📄' ?> <?php if ($it['is_dir']): ?><a href="index.php?page=filemanager&path=<?= urlencode($it['rel']) ?>"><?= h($it['name']) ?></a><?php else: ?><a href="index.php?page=filemanager&path=<?= urlencode($path) ?>&edit=<?= urlencode($it['rel']) ?>"><?= h($it['name']) ?></a><?php endif; ?></td>
  <td><?= $it['is_dir'] ? '—' : fmt_bytes($it['size']) ?></td>
  <td><?= date('Y-m-d H:i', $it['mtime']) ?></td>
  <td><?= h($it['perms']) ?></td>
  <td>
    <?php if (!$it['is_dir']): ?>
      <a href="index.php?page=filemanager&path=<?= urlencode($path) ?>&download=<?= urlencode($it['rel']) ?>">Download</a> ·
      <a href="index.php?page=filemanager&path=<?= urlencode($path) ?>&edit=<?= urlencode($it['rel']) ?>">Edit</a> ·
      <a href="#" onclick="openModal('m-unzip');document.getElementById('unzip-target').value='<?= h($it['rel']) ?>';return false;">Extract</a> ·
    <?php endif; ?>
    <a href="#" onclick="openModal('m-rename');document.getElementById('rename-old').value='<?= h($it['rel']) ?>';document.getElementById('rename-new').value='<?= h($it['rel']) ?>';return false;">Rename</a> ·
    <a href="#" onclick="openModal('m-chmod');document.getElementById('chmod-target').value='<?= h($it['rel']) ?>';document.getElementById('chmod-mode').value='<?= h($it['perms']) ?>';return false;">Permissions</a>
  </td>
</tr>
<?php endforeach; ?>
</tbody></table>
<p class="sub" style="margin-top:8px"><?= count($items) ?> items in this folder.</p>

<!-- move destination -->
<div style="margin-top:10px"><label>Move selected to folder</label>
<div style="display:flex;gap:8px"><input type="text" name="dest" placeholder="e.g. public_html/blog" style="flex:1">
<button class="btn" type="submit" name="action" value="move">Move</button></div></div>
</div><!-- /fm-main -->
</div><!-- /fm-wrap -->
</form>

<?php if ($edit !== null && $editContent !== null): ?>
<div class="card"><h3>Edit: <?= h($edit) ?></h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="action" value="save"><input type="hidden" name="target" value="<?= h($edit) ?>">
<textarea name="content" rows="20" style="font-family:monospace"><?= h($editContent) ?></textarea>
<p style="margin-top:10px"><button class="btn primary" type="submit">Save</button>
<a class="btn" href="index.php?page=filemanager&path=<?= urlencode($path) ?>">Close</a></p></form></div>
<?php endif; ?>

<?php if ($view !== null && $viewContent !== null): ?>
<div class="card"><h3>View: <?= h($view) ?></h3>
<pre style="white-space:pre-wrap;word-break:break-word;font-family:monospace;max-height:60vh;overflow:auto"><?= h($viewContent) ?></pre>
<p style="margin-top:10px"><a class="btn" href="index.php?page=filemanager&path=<?= urlencode($path) ?>&edit=<?= urlencode($view) ?>">Edit</a>
<a class="btn" href="index.php?page=filemanager&path=<?= urlencode($path) ?>">Close</a></p></div>
<?php endif; ?>

<!-- Right-click context menu (cPanel style): appears at the mouse position
     on any file or folder row. Items run the real server actions. -->
<div id="ctxmenu" role="menu" style="display:none">
  <button type="button" data-act="view">👁 View</button>
  <button type="button" data-act="edit">✏️ Edit</button>
  <button type="button" data-act="download">⬇ Download</button>
  <button type="button" data-act="rename">✏️ Rename</button>
  <button type="button" data-act="copy">📋 Copy</button>
  <button type="button" data-act="move">➡️ Move</button>
  <button type="button" data-act="delete">🗑 Delete</button>
  <button type="button" data-act="zip">🗜 Zip (Compress)</button>
  <button type="button" data-act="unzip">📦 Unzip (Extract)</button>
  <button type="button" data-act="chmod">🔐 Permissions</button>
</div>

<div class="modal-back" id="m-newfile"><div class="modal"><h3>New File</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="mkfile">
<label>File name</label><input type="text" name="name" required placeholder="index.html">
<p style="margin-top:12px"><button class="btn primary" type="submit">Create</button> <button class="btn" type="button" onclick="closeModal('m-newfile')">Cancel</button></p></form></div></div>
<div class="modal-back" id="m-newfolder"><div class="modal"><h3>New Folder</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="mkdir">
<label>Folder name</label><input type="text" name="name" required placeholder="blog">
<p style="margin-top:12px"><button class="btn primary" type="submit">Create</button> <button class="btn" type="button" onclick="closeModal('m-newfolder')">Cancel</button></p></form></div></div>
<div class="modal-back" id="m-upload"><div class="modal"><h3>Upload File</h3>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="upload">
<label>Choose file</label><input type="file" name="file" required>
<p style="margin-top:12px"><button class="btn primary" type="submit">Upload</button> <button class="btn" type="button" onclick="closeModal('m-upload')">Cancel</button></p></form></div></div>
<div class="modal-back" id="m-rename"><div class="modal"><h3>Rename</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="rename">
<input type="hidden" name="old" id="rename-old"><label>New path</label><input type="text" name="new" id="rename-new" required>
<p style="margin-top:12px"><button class="btn primary" type="submit">Rename</button> <button class="btn" type="button" onclick="closeModal('m-rename')">Cancel</button></p></form></div></div>
<div class="modal-back" id="m-chmod"><div class="modal"><h3>Change Permissions</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="chmod">
<input type="hidden" name="target" id="chmod-target"><label>Mode (e.g. 644 files, 755 folders)</label><input type="text" name="mode" id="chmod-mode" required>
<p style="margin-top:12px"><button class="btn primary" type="submit">Save</button> <button class="btn" type="button" onclick="closeModal('m-chmod')">Cancel</button></p></form></div></div>
<div class="modal-back" id="m-unzip"><div class="modal"><h3>Extract Zip</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="unzip">
<input type="hidden" name="target" id="unzip-target"><p>Extract into the current folder.</p>
<p style="margin-top:12px"><button class="btn primary" type="submit">Extract</button> <button class="btn" type="button" onclick="closeModal('m-unzip')">Cancel</button></p></form></div></div>
<div class="modal-back" id="m-move"><div class="modal"><h3>Move</h3>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="action" value="move">
<input type="hidden" name="sel[]" id="move-item"><label>Destination folder</label><input type="text" name="dest" id="move-dest" required placeholder="e.g. public_html/blog">
<p style="margin-top:12px"><button class="btn primary" type="submit">Move</button> <button class="btn" type="button" onclick="closeModal('m-move')">Cancel</button></p></form></div></div>
<script>
document.getElementById('selall')?.addEventListener('change', e => {
  document.querySelectorAll('input[name="sel[]"]').forEach(c => c.checked = e.target.checked);
});
// --- Right-click context menu ---
(function () {
  const menu = document.getElementById('ctxmenu');
  const curPath = <?= json_encode($path) ?>;
  const csrf = document.querySelector('#fmform input[name="csrf"]')?.value || '';
  let target = null; // {rel, isDir, isZip}
  function hideMenu() { menu.style.display = 'none'; target = null; }
  function postAction(action, extra) {
    const f = document.createElement('form');
    f.method = 'post';
    f.innerHTML = '<input type="hidden" name="csrf" value="' + csrf + '">'
      + '<input type="hidden" name="action" value="' + action + '">';
    for (const [k, v] of Object.entries(extra || {})) {
      const i = document.createElement('input');
      i.type = 'hidden'; i.name = k; i.value = v; f.appendChild(i);
    }
    document.body.appendChild(f); f.submit();
  }
  document.addEventListener('contextmenu', e => {
    const el = e.target.closest('[data-fm-item]');
    if (!el) { hideMenu(); return; }
    e.preventDefault();
    target = { rel: el.dataset.rel, isDir: el.dataset.isDir === '1', isZip: el.dataset.isZip === '1' };
    // Files only: View / Edit / Download. Unzip only for .zip files.
    menu.querySelector('[data-act="view"]').style.display = target.isDir ? 'none' : '';
    menu.querySelector('[data-act="edit"]').style.display = target.isDir ? 'none' : '';
    menu.querySelector('[data-act="download"]').style.display = target.isDir ? 'none' : '';
    menu.querySelector('[data-act="unzip"]').style.display = target.isZip ? '' : 'none';
    menu.style.display = 'block';
    const w = menu.offsetWidth, hgt = menu.offsetHeight;
    menu.style.left = Math.min(e.clientX, window.innerWidth - w - 8) + 'px';
    menu.style.top = Math.min(e.clientY, window.innerHeight - hgt - 8) + 'px';
  });
  document.addEventListener('click', e => { if (!menu.contains(e.target)) hideMenu(); });
  document.addEventListener('keydown', e => { if (e.key === 'Escape') hideMenu(); });
  window.addEventListener('scroll', hideMenu, true);
  menu.addEventListener('click', e => {
    const btn = e.target.closest('[data-act]');
    if (!btn || !target) return;
    const rel = target.rel, act = btn.dataset.act;
    const base = 'index.php?page=filemanager&path=' + encodeURIComponent(curPath);
    hideMenu();
    switch (act) {
      case 'view': location.href = base + '&view=' + encodeURIComponent(rel); break;
      case 'edit': location.href = base + '&edit=' + encodeURIComponent(rel); break;
      case 'download': location.href = base + '&download=' + encodeURIComponent(rel); break;
      case 'rename':
        openModal('m-rename');
        document.getElementById('rename-old').value = rel;
        document.getElementById('rename-new').value = rel;
        break;
      case 'chmod':
        openModal('m-chmod');
        document.getElementById('chmod-target').value = rel;
        break;
      case 'move':
        openModal('m-move');
        document.getElementById('move-item').value = rel;
        break;
      case 'copy': postAction('copy', { 'sel[]': rel }); break;
      case 'delete':
        if (confirm('Delete ' + rel + '?')) postAction('delete', { 'sel[]': rel });
        break;
      case 'zip': postAction('zip_one', { target: rel }); break;
      case 'unzip': postAction('unzip', { target: rel }); break;
    }
  });
})();
</script>
<?php page_foot(); ?>
