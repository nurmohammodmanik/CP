<?php
// Website / vhost management — STANDALONE, no API.
// A website = a row in the websites table + a real document-root folder on
// disk + a real Apache vhost file under storage/vhosts/.
// The vhost is NOT live until root runs scripts/apply-vhosts.sh (it copies
// the file to /etc/apache2/sites-available/ and reloads Apache) — the panel
// never pretends the site is live before that. See README "How a website
// goes live".
function sites_vhosts_dir(): string
{
    $d = __DIR__ . '/../storage/vhosts';
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}
function sites_cron_dir(): string
{
    $d = __DIR__ . '/../storage/cron';
    if (!is_dir($d)) mkdir($d, 0750, true);
    return $d;
}
/** Document root for a site.
 *  IP-only (domain ''): home/<user>/public_html.
 *  Primary domain (the account's own domain, $primary=true): also
 *  home/<user>/public_html — the account's main site IS the public_html.
 *  Extra domains: home/<user>/web/<domain>/public_html. */
function site_docroot(string $username, string $domain, bool $primary = false): string
{
    global $CFG;
    $home = rtrim($CFG['home_path'], '/') . '/' . $username;
    if ($domain === '' || $primary) return $home . '/public_html';
    return $home . '/web/' . $domain . '/public_html';
}
function site_vhost_filename(string $username, string $domain): string
{
    $safe = $domain === '' ? 'ip' : preg_replace('/[^a-z0-9.-]/i', '_', $domain);
    return $username . '__' . $safe . '.conf';
}
function site_vhost_path(string $username, string $domain): string
{
    return sites_vhosts_dir() . '/' . site_vhost_filename($username, $domain);
}
/** Apache vhost text. IP-only sites answer for the server IP itself. */
function site_vhost_conf(string $username, string $domain, string $docroot): string
{
    global $CFG;
    $ip = $CFG['server_ip'] ?? '127.0.0.1';
    if ($domain === '') {
        $serverName = $ip;
        $aliases = '';
    } else {
        $serverName = $domain;
        $aliases = "\n    ServerAlias www." . $domain;
    }
    return "<VirtualHost *:80>\n"
        . "    ServerName " . $serverName . $aliases . "\n"
        . "    DocumentRoot " . $docroot . "\n"
        . "    <Directory " . $docroot . ">\n"
        . "        Options -Indexes +FollowSymLinks\n"
        . "        AllowOverride All\n"
        . "        Require all granted\n"
        . "    </Directory>\n"
        . "    ErrorLog \${APACHE_LOG_DIR}/19io-" . $username . "-error.log\n"
        . "    CustomLog \${APACHE_LOG_DIR}/19io-" . $username . "-access.log combined\n"
        . "</VirtualHost>\n";
}
/** Create a website: docroot folder + index.html from the Default Web Page
 *  template + vhost file + DB row. Returns [ok, message].
 *  $primary=true: the account's own domain — docroot is public_html. */
function site_create(array $acct, string $domain, bool $primary = false): array
{
    $username = $acct['username'];
    $docroot = site_docroot($username, $domain, $primary);
    $vhostFile = site_vhost_filename($username, $domain);
    $st = db()->prepare('SELECT COUNT(*) FROM websites WHERE docroot=? OR (username=? AND domain=?)');
    $st->execute([$docroot, $username, $domain]);
    if ((int)$st->fetchColumn() > 0) return [false, 'A website already uses that document root / domain for this user.'];
    if (!@mkdir($docroot, 0755, true) && !is_dir($docroot)) {
        return [false, 'Could not create the document root folder: ' . $docroot . ' — check that home_path is writable by the web server user.'];
    }
    if (!is_file($docroot . '/index.html')) {
        @file_put_contents($docroot . '/index.html', template_render('default', $domain === '' ? ($GLOBALS['CFG']['server_ip'] ?? '') : $domain, $username));
    }
    $vhostPath = site_vhost_path($username, $domain);
    if (file_put_contents($vhostPath, site_vhost_conf($username, $domain, $docroot)) === false) {
        return [false, 'Document root created, but the vhost file could not be written to storage/vhosts/.'];
    }
    $st = db()->prepare("INSERT INTO websites (account_id, username, domain, docroot, vhost_file, status, created_at) VALUES (?,?,?,?,?,'active',?)");
    $st->execute([$acct['id'], $username, $domain, $docroot, $vhostFile, date('Y-m-d H:i:s')]);
    return [true, 'Website created: ' . ($domain === '' ? 'IP-only site at http://' . ($GLOBALS['CFG']['server_ip'] ?? '') . '/' : $domain)
        . ' — document root ' . $docroot . '. Run scripts/apply-vhosts.sh as root to make the vhost live.'];
}
/** Websites visible to the current session (same scope as accounts). */
function visible_websites(): array
{
    $role = current_role();
    if ($role === 'root') {
        return db()->query('SELECT * FROM websites ORDER BY created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($role === 'reseller') {
        $st = db()->prepare('SELECT w.* FROM websites w JOIN accounts a ON a.id=w.account_id WHERE a.owner=? ORDER BY w.created_at DESC');
        $st->execute([current_user()]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
    $acct = acting_account();
    if (!$acct) return [];
    $st = db()->prepare('SELECT * FROM websites WHERE account_id=? ORDER BY created_at DESC');
    $st->execute([$acct['id']]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
function get_website(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM websites WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}
function can_manage_website(array $site): bool
{
    $acct = get_account((int)$site['account_id']);
    return $acct !== null && can_manage_account($acct);
}
/** Suspend a website: swap its index.html for the Suspended template
 *  (the original is kept as index.html.19io-bak and restored on unsuspend). */
function site_suspend(array $site): void
{
    $idx = rtrim($site['docroot'], '/') . '/index.html';
    $bak = $idx . '.19io-bak';
    if (is_file($idx) && !is_file($bak)) @rename($idx, $bak);
    @file_put_contents($idx, template_render('suspended', $site['domain'] === '' ? ($GLOBALS['CFG']['server_ip'] ?? '') : $site['domain'], $site['username']));
    $st = db()->prepare("UPDATE websites SET status='suspended' WHERE id=?");
    $st->execute([$site['id']]);
}
function site_unsuspend(array $site): void
{
    $idx = rtrim($site['docroot'], '/') . '/index.html';
    $bak = $idx . '.19io-bak';
    if (is_file($bak)) { @unlink($idx); @rename($bak, $idx); }
    $st = db()->prepare("UPDATE websites SET status='active' WHERE id=?");
    $st->execute([$site['id']]);
}
/** Delete a website record + its vhost file. Files in the document root
 *  are KEPT (never delete a user's files silently) — the page says so. */
function site_delete(array $site): void
{
    $vf = sites_vhosts_dir() . '/' . $site['vhost_file'];
    if (is_file($vf)) @unlink($vf);
    $st = db()->prepare('DELETE FROM websites WHERE id=?');
    $st->execute([$site['id']]);
}
/** Number of vhost files written since the last apply (apply script touches
 *  storage/vhosts/.applied). 0 or unknown means "nothing pending / never applied". */
function sites_pending_apply_count(): int
{
    $dir = sites_vhosts_dir();
    $marker = $dir . '/.applied';
    $appliedAt = is_file($marker) ? filemtime($marker) : 0;
    $n = 0;
    foreach (scandir($dir) as $f) {
        if (!str_ends_with($f, '.conf')) continue;
        if (filemtime($dir . '/' . $f) > $appliedAt) $n++;
    }
    return $n;
}
/** Export one account's enabled cron jobs to storage/cron/<username>.txt
 *  in crontab format. The apply script installs it (needs root). */
function cron_export(array $acct): string
{
    $st = db()->prepare('SELECT * FROM cron_jobs WHERE account_id=? AND enabled=1 ORDER BY id');
    $st->execute([$acct['id']]);
    $lines = ['# 19IO Panel cron export for ' . $acct['username'] . ' — installed by scripts/apply-vhosts.sh (root)'];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $j) {
        $lines[] = $j['min'] . ' ' . $j['hour'] . ' ' . $j['day'] . ' ' . $j['month'] . ' ' . $j['dow'] . ' ' . $j['command'];
    }
    $path = sites_cron_dir() . '/' . $acct['username'] . '.txt';
    file_put_contents($path, implode("\n", $lines) . "\n");
    return $path;
}
