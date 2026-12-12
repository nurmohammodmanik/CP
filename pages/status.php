<?php
// Service Status + Server Information — REAL readings from this server only.
// Load, memory, disk and uptime come from /proc and PHP; service checks are
// live TCP connects to localhost ports. Nothing is invented.
require_role('root', 'reseller');
require_once __DIR__ . '/../lib/layout.php';
$view = $_GET['view'] ?? 'status';

function mem_info(): array
{
    $out = ['total' => 0, 'free' => 0, 'available' => 0];
    $txt = @file_get_contents('/proc/meminfo');
    if ($txt) foreach (explode("\n", $txt) as $line) {
        if (preg_match('/^(MemTotal|MemFree|MemAvailable):\s+(\d+)/', $line, $m)) {
            $out[strtolower($m[1]) === 'memtotal' ? 'total' : (strtolower($m[1]) === 'memfree' ? 'free' : 'available')] = (int)$m[2] * 1024;
        }
    }
    return $out;
}
function port_open(int $port): bool
{
    $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1);
    if ($fp) { fclose($fp); return true; }
    return false;
}
page_head($view === 'info' ? 'Server Information' : 'Service Status', false);
if ($view === 'info'):
?>
<h1>Server Information</h1>
<table>
<tr><th>Item</th><th>Value</th></tr>
<tr><td>Hostname</td><td><?= h((string)(gethostname() ?: 'unknown')) ?></td></tr>
<tr><td>Operating system</td><td><?= h(php_uname()) ?></td></tr>
<tr><td>PHP version</td><td><?= h(PHP_VERSION) ?> (<?= h(PHP_SAPI) ?>)</td></tr>
<tr><td>Server software</td><td><?= h($_SERVER['SERVER_SOFTWARE'] ?? 'built-in / unknown') ?></td></tr>
<tr><td>CPU cores</td><td><?= h((string)(substr_count((string)@file_get_contents('/proc/cpuinfo'), 'processor') ?: '?')) ?></td></tr>
<tr><td>Memory total</td><td><?= fmt_bytes(mem_info()['total']) ?></td></tr>
<tr><td>Disk (panel home)</td><td><?= fmt_bytes((int)@disk_total_space($CFG['home_path'])) ?> total, <?= fmt_bytes((int)@disk_free_space($CFG['home_path'])) ?> free</td></tr>
<tr><td>Disk (root /)</td><td><?= fmt_bytes((int)@disk_total_space('/')) ?> total, <?= fmt_bytes((int)@disk_free_space('/')) ?> free</td></tr>
<tr><td>Panel mode</td><td>Standalone — no API. Local SQLite + local files + vhost files in storage/vhosts/.</td></tr>
<tr><td>Server IP</td><td><?= h($CFG['server_ip'] ?? '') ?> (<?= h($CFG['hostname'] ?? '') ?>)</td></tr>
<tr><td>WHM / cPanel / Webmail ports</td><td><?= (int)($CFG['whm_port'] ?? 3099) ?> / <?= (int)($CFG['cpanel_port'] ?? 2099) ?> / <?= (int)($CFG['webmail_port'] ?? 2065) ?></td></tr>
<tr><td>Vhosts pending apply</td><td><?= sites_pending_apply_count() ?> — run scripts/apply-vhosts.sh as root to apply them.</td></tr>
<tr><td>Loaded PHP extensions</td><td><?= h(implode(', ', get_loaded_extensions())) ?></td></tr>
</table>
<?php else:
$load = function_exists('sys_getloadavg') ? sys_getloadavg() : [0, 0, 0];
$mem = mem_info();
$up = @file_get_contents('/proc/uptime');
$uptime = $up ? (int)explode(' ', trim($up))[0] : 0;
$services = [
    ['HTTP', 80], ['HTTPS', 443], ['MySQL/MariaDB', 3306],
    ['SMTP', 25], ['IMAP', 143], ['POP3', 110], ['DNS', 53], ['SSH', 22],
    ['WHM', (int)($CFG['whm_port'] ?? 3099)], ['cPanel', (int)($CFG['cpanel_port'] ?? 2099)], ['Webmail', (int)($CFG['webmail_port'] ?? 2065)],
];
?>
<h1>Service Status</h1>
<p class="sub">Live checks on this server (TCP connect to localhost, 1s timeout). A closed port means nothing is listening on it here — it does not prove the service is down elsewhere.</p>
<div class="statgrid">
  <div class="stat"><div class="v"><?= h((string)round($load[0], 2)) ?></div><div class="l">Load 1 min</div></div>
  <div class="stat"><div class="v"><?= h((string)round($load[1], 2)) ?></div><div class="l">Load 5 min</div></div>
  <div class="stat"><div class="v"><?= $mem['total'] ? round(100 * ($mem['total'] - $mem['available']) / $mem['total']) . '%' : '?' ?></div><div class="l">Memory used</div></div>
  <div class="stat"><div class="v"><?= $uptime ? gmdate('H:i', $uptime) . 'h' : '?' ?></div><div class="l">Uptime (hh:mm)</div></div>
</div>
<table>
<tr><th>Service</th><th>Port</th><th>Status</th></tr>
<?php foreach ($services as [$name, $port]): $open = port_open($port); ?>
<tr><td><?= h($name) ?></td><td><?= (int)$port ?></td><td><?= $open ? '<span class="ok">Listening</span>' : '<span class="bad">Not listening</span>' ?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php page_foot(); ?>
