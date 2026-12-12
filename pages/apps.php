<?php
// Softaculous-style app installer — file install only, and honest about it:
// downloads the app zip from the vendor, extracts it into the chosen
// folder inside your home. Database setup is NOT automated here: WordPress
// needs a MySQL database, and this standalone panel manages local SQLite
// databases (Databases page) — create the MySQL database on the server
// first, then finish setup in the browser. No API is used.
require_login();
require_once __DIR__ . '/../lib/layout.php';
$fm = file_manager();
$err = ''; $msg = '';
$APPS = [
    'wordpress' => ['name' => 'WordPress', 'url' => 'https://wordpress.org/latest.zip', 'desc' => 'Blog / CMS'],
    'joomla'    => ['name' => 'Joomla', 'url' => 'https://downloads.joomla.org/cms/joomla5/5-2-2/Joomla_5-2-2-Stable-Full_Package.zip', 'desc' => 'CMS'],
    'drupal'    => ['name' => 'Drupal', 'url' => 'https://www.drupal.org/download', 'desc' => 'CMS (download the zip from drupal.org first)'],
    'prestashop'=> ['name' => 'PrestaShop', 'url' => 'https://github.com/PrestaShop/PrestaShop/releases', 'desc' => 'E-commerce'],
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $app = $_POST['app'] ?? '';
    $folder = trim($_POST['folder'] ?? '', '/');
    if (!isset($APPS[$app])) $err = 'Unknown app.';
    elseif ($folder === '' || str_contains($folder, '..')) $err = 'Choose a folder inside your home (e.g. public_html/blog).';
    else {
        $dest = $fm->resolve($folder);
        if ($dest === null) $err = 'Folder is outside your home directory.';
        else {
            @mkdir($dest, 0755, true);
            $zipFile = tempnam(sys_get_temp_dir(), '19io-app-') . '.zip';
            $dl = @file_get_contents($APPS[$app]['url']);
            if ($dl === false) $err = 'Download failed from ' . $APPS[$app]['url'] . ' — check the server can reach the internet.';
            else {
                file_put_contents($zipFile, $dl);
                $zip = new ZipArchive();
                if ($zip->open($zipFile) !== true) $err = 'Downloaded file is not a valid zip.';
                else {
                    $zip->extractTo($dest);
                    $zip->close();
                    // WordPress ships in a wordpress/ subfolder — move it up.
                    if ($app === 'wordpress' && is_dir($dest . '/wordpress')) {
                        foreach (scandir($dest . '/wordpress') as $n) {
                            if ($n === '.' || $n === '..') continue;
                            rename($dest . '/wordpress/' . $n, $dest . '/' . $n);
                        }
                        rmdir($dest . '/wordpress');
                    }
                    $msg = $APPS[$app]['name'] . ' files extracted to ' . $folder . '. Database setup is NOT automated — create the database on the server first, then open your site to finish setup.';
                    audit('app_install', $app . ' -> ' . $folder);
                }
                unlink($zipFile);
            }
        }
    }
    if ($msg) flash($msg);
}
page_head('App Installer');
?>
<h1>App Installer</h1><p class="sub">Downloads the app from the vendor and extracts it into a folder inside your home. Database setup is not automated — create the database on the server first, then finish setup in the browser.</p>
<?php if ($err): ?><div class="error"><?= h($err) ?></div><?php endif; ?>
<div class="grid">
<?php foreach ($APPS as $key => $a): ?>
<div class="card"><h3><?= h($a['name']) ?></h3><p class="sub"><?= h($a['desc']) ?></p>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>"><input type="hidden" name="app" value="<?= h($key) ?>">
<label>Install folder (inside home)</label><input type="text" name="folder" required placeholder="public_html/blog">
<p style="margin-top:12px"><button class="btn primary" type="submit">Install <?= h($a['name']) ?></button></p></form></div>
<?php endforeach; ?>
</div>
<?php page_foot(); ?>
