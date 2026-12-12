<?php
// Web terminal — SAFE allowlist only. Runs as the web-server user (never
// root), only read-only / diagnostic commands, no pipes to destructive
// tools, no sudo, no rm/mv/chmod/chown, no network writes.
require_login();
if (!terminal_allowed()) { http_response_code(403); die('Terminal is not enabled for your account.'); }
require_once __DIR__ . '/../lib/layout.php';
$out = ''; $err = '';
$ALLOWED = [
    'pwd' => ['pwd'], 'whoami' => ['whoami'], 'ls' => ['ls', '-la'],
    'df' => ['df', '-h'], 'free' => ['free', '-h'], 'uptime' => ['uptime'],
    'php -v' => ['php', '-v'], 'date' => ['date'],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $cmd = trim($_POST['cmd'] ?? '');
    // Allow "ls <safe relative path>" only as an extra argument.
    $parts = preg_split('/\s+/', $cmd);
    $base = $parts[0] ?? '';
    $args = array_slice($parts, 1);
    $spec = null;
    if (isset($ALLOWED[$cmd])) $spec = $ALLOWED[$cmd];
    elseif ($base === 'ls' && count($args) === 1 && !str_contains($args[0], '..') && !str_starts_with($args[0], '/')) {
        $spec = ['ls', '-la', $args[0]];
    }
    if ($spec === null) {
        $err = 'Command not allowed. Allowed: ' . implode(', ', array_keys($ALLOWED)) . ' and "ls <folder>".';
    } else {
        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($spec, $descriptors, $pipes, fm_home());
        if (is_resource($proc)) {
            $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            proc_close($proc);
            audit('terminal', $cmd);
        } else $err = 'Could not run command.';
    }
}
page_head('Terminal');
?>
<h1>Terminal</h1><p class="sub">Safe commands only — runs as the web user, never root. Allowed: <code><?= h(implode(', ', array_keys($ALLOWED))) ?></code> and <code>ls &lt;folder&gt;</code>.</p>
<?php if ($err): ?><div class="error"><?= h($err) ?></div><?php endif; ?>
<div class="card"><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
<label>Command</label><input type="text" name="cmd" required placeholder="ls -la" autocomplete="off">
<p style="margin-top:12px"><button class="btn primary" type="submit">Run</button></p></form></div>
<?php if ($out !== ''): ?><div class="card"><pre style="white-space:pre-wrap;font-family:monospace"><?= h($out) ?></pre></div><?php endif; ?>
<?php page_foot(); ?>
