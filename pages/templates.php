<?php
// Suspended / Default Web Page editor (root only).
// Edits the real template files files/templates/suspended.html and
// files/templates/default.html, with Preview and Restore Default.
// {{domain}} and {{username}} are replaced when a page is shown.
// Suspended accounts show the suspended template; new accounts are seeded
// with the default page template (see accounts.php).
require_role('root');
require_once __DIR__ . '/../lib/layout.php';
$msg = ''; $err = '';
$which = ($_GET['t'] ?? 'suspended') === 'default' ? 'default' : 'suspended';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = $_POST['do'] ?? '';
    $which = ($_POST['t'] ?? 'suspended') === 'default' ? 'default' : 'suspended';
    if ($do === 'save') {
        $html = (string)($_POST['html'] ?? '');
        if (trim($html) === '') $err = 'Template cannot be empty — use Restore Default instead.';
        elseif (template_save($which, $html)) { audit('template_save', $which); $msg = 'Template saved: ' . $which . '.html'; }
        else $err = 'Could not write the template file — check that files/templates/ is writable.';
    } elseif ($do === 'restore') {
        template_restore($which);
        audit('template_restore', $which);
        $msg = 'Default template restored: ' . $which . '.html';
    }
}
page_head('Suspended / Default Pages', false);
if ($err) echo '<div class="error">' . h($err) . '</div>';
if ($msg) echo '<div class="flash">' . h($msg) . '</div>';
?>
<h1>Suspended / Default Web Page</h1>
<p>
<a class="btn<?= $which === 'suspended' ? ' primary' : '' ?>" href="index.php?page=templates&amp;t=suspended">Suspended Page</a>
<a class="btn<?= $which === 'default' ? ' primary' : '' ?>" href="index.php?page=templates&amp;t=default">Default Web Page</a>
</p>
<p class="sub">
<?php if ($which === 'suspended'): ?>
Shown to visitors of a <b>suspended</b> account. File: <code>files/templates/suspended.html</code>.
<?php else: ?>
Shown for a <b>new</b> account (seeded as its <code>public_html/index.html</code>). File: <code>files/templates/default.html</code>.
<?php endif; ?>
Placeholders: <code>{{domain}}</code> and <code>{{username}}</code>.
</p>
<form method="post">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="save">
<input type="hidden" name="t" value="<?= h($which) ?>">
<label>HTML — <?= h($which) ?>.html</label>
<textarea name="html" rows="22" style="width:100%;font-family:monospace"><?= h(template_get($which)) ?></textarea>
<p style="margin-top:14px">
<button class="btn primary" type="submit">Save Template</button>
<a class="btn" href="index.php?page=view_template&amp;t=<?= h($which) ?>&amp;domain=example.com" target="_blank" rel="noopener">Preview</a>
</p>
</form>
<form method="post" onsubmit="return confirm('Restore the built-in default for this template? Your edits will be lost.')">
<input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<input type="hidden" name="do" value="restore">
<input type="hidden" name="t" value="<?= h($which) ?>">
<button class="btn" type="submit">Restore Default</button>
</form>
<?php page_foot(); ?>
