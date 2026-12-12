<?php
// Manage Plugins (root only).
// Install = upload a .zip containing plugin.json (+ plugin.php).
// List / Enable / Disable / Delete / Scan for folders already on disk.
// Plugin code runs as the web-server user when enabled — install only
// plugins you trust.
require_role('root');
require_once __DIR__ . '/../lib/layout.php';
$msg = ''; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    $slug = trim($_POST['slug'] ?? '');
    if ($do === 'scan') {
        $n = plugin_scan();
        audit('plugin_scan', 'registered ' . $n . ' new plugin(s)');
        $msg = 'Scan done — ' . $n . ' new plugin(s) registered from the plugins/ folder.';
    } elseif ($do === 'install' && !empty($_FILES['plugin_zip']['tmp_name'])) {
        [$ok, $m] = plugin_install_zip($_FILES['plugin_zip']['tmp_name'], (string)($_FILES['plugin_zip']['name'] ?? ''));
        if ($ok) { audit('plugin_install', $m); $msg = $m; } else $err = $m;
    } elseif ($do === 'enable' && plugin_slug_ok($slug)) {
        plugin_set_enabled($slug, true);
        audit('plugin_enable', $slug);
        $msg = 'Plugin "' . $slug . '" enabled.';
    } elseif ($do === 'disable' && plugin_slug_ok($slug)) {
        plugin_set_enabled($slug, false);
        audit('plugin_disable', $slug);
        $msg = 'Plugin "' . $slug . '" disabled.';
    } elseif ($do === 'delete' && plugin_slug_ok($slug)) {
        [$ok, $m] = plugin_delete($slug);
        if ($ok) { audit('plugin_delete', $slug); $msg = $m; } else $err = $m;
    }
}
page_head('Manage Plugins', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Manage Plugins</h1>
<p class="sub">A plugin is a folder under <code>plugins/</code> with <code>plugin.json</code> (manifest) + <code>plugin.php</code> (code). Enabled plugins may add a widget to the root dashboard. Plugin code runs as the web-server user — install only plugins you trust.</p>
<h2>Install a Plugin</h2>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="install">
<label>Plugin .zip (must contain plugin.json at its root)</label>
<input type="file" name="plugin_zip" accept=".zip" required>
<p style="margin-top:14px"><button class="btn primary" type="submit">Install Plugin</button></p>
</form>
<form method="post" style="margin-top:10px">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="scan">
<button class="btn" type="submit">Scan plugins/ folder for unregistered plugins</button>
</form>
<h2>Installed Plugins</h2>
<?php
$list = plugin_list();
if (!$list) echo '<div class="card">No plugins installed yet.</div>';
else {
    echo '<table><tr><th>Name</th><th>Slug</th><th>Version</th><th>Author</th><th>Description</th><th>Status</th><th>Actions</th></tr>';
    foreach ($list as $p) {
        echo '<tr><td>' . h($p['name']) . '</td><td>' . h($p['slug']) . '</td><td>' . h($p['version']) . '</td><td>' . h($p['author']) . '</td><td>' . h($p['description']) . '</td><td>' . ((int)$p['enabled'] ? '<span class="ok">Enabled</span>' : 'Disabled') . '</td><td>';
        $csrf = h(csrf_token());
        if ((int)$p['enabled']) {
            echo '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="do" value="disable"><input type="hidden" name="slug" value="' . h($p['slug']) . '"><button class="linkbtn" type="submit">Disable</button></form>';
        } else {
            echo '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="do" value="enable"><input type="hidden" name="slug" value="' . h($p['slug']) . '"><button class="linkbtn" type="submit">Enable</button></form>';
        }
        echo ' &middot; <form method="post" style="display:inline" onsubmit="return confirm(\'Delete plugin ' . h($p['slug']) . '? Its folder will be removed.\')"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="do" value="delete"><input type="hidden" name="slug" value="' . h($p['slug']) . '"><button class="linkbtn danger" type="submit">Delete</button></form>';
        echo '</td></tr>';
    }
    echo '</table>';
}
page_foot();
