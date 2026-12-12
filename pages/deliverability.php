<?php
// Email Deliverability — REAL checks against public DNS (no fake data).
// SPF: TXT record at the domain. DKIM: TXT at <selector>._domainkey.
// DMARC: TXT at _dmarc. MX: MX records. Uses PHP dns_get_record() live.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$domain = strtolower(trim($_GET['domain'] ?? ''));
$results = null;
if ($domain !== '') {
    if (!preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.[a-z0-9-]{1,63})+$/i', $domain)) {
        $err = 'Enter a valid domain.';
    } else {
        $txt = function (string $host): array {
            $out = [];
            $recs = @dns_get_record($host, DNS_TXT);
            if (is_array($recs)) foreach ($recs as $r) $out[] = is_array($r['txt'] ?? null) ? implode('', $r['txt']) : (string)($r['txt'] ?? '');
            return $out;
        };
        $allTxt = $txt($domain);
        $spf = array_values(array_filter($allTxt, fn($t) => str_starts_with(trim($t), 'v=spf1')));
        $dmarc = $txt('_dmarc.' . $domain);
        $dmarc = array_values(array_filter($dmarc, fn($t) => str_starts_with(trim($t), 'v=DMARC1')));
        $dkim = [];
        foreach (['default', 'mail', 'dkim', 's1', 'google'] as $sel) {
            $found = $txt($sel . '._domainkey.' . $domain);
            $found = array_values(array_filter($found, fn($t) => str_starts_with(trim($t), 'v=DKIM1')));
            if ($found) $dkim[$sel] = $found[0];
        }
        $mx = @dns_get_record($domain, DNS_MX);
        $mxList = [];
        if (is_array($mx)) foreach ($mx as $m) $mxList[] = (string)($m['target'] ?? '') . ' (priority ' . (int)($m['pri'] ?? 0) . ')';
        $results = ['spf' => $spf, 'dmarc' => $dmarc, 'dkim' => $dkim, 'mx' => $mxList];
        audit('deliverability_check', $domain);
    }
}
page_head('Email Deliverability', false);
if (!empty($err)) echo '<div class="error">' . h($err) . '</div>';
?>
<h1>Email Deliverability</h1>
<p class="sub">Live DNS checks for SPF, DKIM, DMARC and MX — read from public DNS right now, not from stored data.</p>
<form method="get" action="index.php">
<input type="hidden" name="page" value="deliverability">
<label>Domain</label><input type="text" name="domain" value="<?= h($domain) ?>" placeholder="example.com" required>
<p style="margin-top:14px"><button class="btn primary" type="submit">Check Deliverability</button></p>
</form>
<?php if ($results !== null): ?>
<div class="card">
<h2>Results for <?= h($domain) ?></h2>
<p><b>SPF:</b> <?= $results['spf'] ? 'FOUND — <code>' . h($results['spf'][0]) . '</code>' : '<span class="bad">NOT FOUND — mail from this domain is more likely to be marked as spam.</span>' ?></p>
<p><b>DMARC:</b> <?= $results['dmarc'] ? 'FOUND — <code>' . h($results['dmarc'][0]) . '</code>' : '<span class="bad">NOT FOUND.</span>' ?></p>
<p><b>DKIM:</b>
<?php if ($results['dkim']): foreach ($results['dkim'] as $sel => $v) echo '<br>Selector <code>' . h($sel) . '</code> — FOUND: <code>' . h($v) . '</code>';
else: echo '<span class="bad">NOT FOUND for selectors default, mail, dkim, s1, google.</span> DKIM keys are created by your mail server — this panel only checks, it does not generate keys.'; endif; ?></p>
<p><b>MX records:</b> <?= $results['mx'] ? '<br>' . implode('<br>', array_map(fn($m) => h($m), $results['mx'])) : '<span class="bad">NONE — this domain cannot receive mail.</span>' ?></p>
</div>
<?php endif; ?>
<?php page_foot(); ?>
