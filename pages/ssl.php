<?php
// Manage SSL / AutoSSL — STANDALONE.
// The SSL status column is a REAL live TLS check: it connects to
// ssl://domain:443 and reads the certificate's expiry date. Nothing is
// invented.
// AutoSSL (issuing a certificate) is NOT automated: certbot must run as
// root on the VPS. This page gives the exact certbot command for each
// domain — run it over SSH, then the live check above shows the new cert.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$accts = visible_accounts();
$sites = visible_websites();

function cert_expiry(string $domain): array
{
    $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false]]);
    $fp = @stream_socket_client('ssl://' . $domain . ':443', $errno, $errstr, 5, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) return ['ok' => false, 'error' => 'Could not connect to ' . $domain . ':443 (' . ($errstr ?: 'connection failed') . ')'];
    $params = stream_context_get_params($fp);
    fclose($fp);
    $cert = $params['options']['ssl']['peer_certificate'] ?? null;
    if (!$cert) return ['ok' => false, 'error' => 'No certificate returned.'];
    $info = openssl_x509_parse($cert);
    if (!$info) return ['ok' => false, 'error' => 'Could not parse the certificate.'];
    return ['ok' => true, 'validTo' => date('Y-m-d H:i', (int)$info['validTo_time_t']), 'issuer' => $info['issuer']['CN'] ?? ($info['issuer']['O'] ?? 'unknown'), 'days_left' => (int)floor(((int)$info['validTo_time_t'] - time()) / 86400)];
}
page_head('Manage SSL / AutoSSL', false);
?>
<h1>Manage SSL / AutoSSL</h1>
<p class="sub">SSL status below is a real live TLS check against each domain's port 443. AutoSSL is not automated — certbot runs as root over SSH (exact command per domain below).</p>
<?php if (!$sites): ?><div class="card">No websites yet — create one on the Domains page first.</div>
<?php else: ?>
<table>
<tr><th>Domain</th><th>Account</th><th>SSL status (live check)</th><th>AutoSSL command (run as root)</th></tr>
<?php foreach ($sites as $s):
    if ($s['domain'] === '') continue; // IP-only sites have no TLS cert
    $c = cert_expiry($s['domain']);
    $status = $c['ok'] ? 'Cert valid until ' . h($c['validTo']) . ' (' . $c['days_left'] . ' days left, issuer ' . h($c['issuer']) . ')' : 'No live cert: ' . h($c['error']);
?>
<tr>
<td><?= h($s['domain']) ?></td>
<td><?= h($s['username']) ?></td>
<td><?= $status ?></td>
<td><code>certbot --apache -d <?= h($s['domain']) ?> -d www.<?= h($s['domain']) ?></code></td>
</tr>
<?php endforeach; ?>
</table>
<p class="sub">DNS must already point at this server (<?= h($CFG['server_ip'] ?? '') ?>) and port 80 must be open, or certbot will fail. After certbot succeeds, refresh this page — the live check will show the new certificate. IP-only sites (http://<?= h($CFG['server_ip'] ?? '') ?>/) have no domain name, so no TLS certificate applies to them.</p>
<?php endif; ?>
<?php page_foot(); ?>
