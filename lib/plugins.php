<?php
// WHM plugin system.
// A plugin = a folder under plugins/ with plugin.json (manifest) + plugin.php.
// Manifest: {"slug":"hello-whm","name":"Hello WHM","version":"1.0",
//   "author":"19IO","description":"..."}.
// Plugins are registered in the SQLite plugins table; enabled plugins may
// render a dashboard widget by defining whm_plugin_widget_<slug>() in
// plugin.php (dashes in the slug become underscores). A plugin's code runs
// only when the plugin is enabled. Never install a plugin you do not trust:
// plugin code runs as the web-server user.
function plugins_dir(): string { return __DIR__ . '/../plugins'; }

function plugin_slug_ok(string $slug): bool
{
    return (bool)preg_match('/^[a-z0-9][a-z0-9_-]{1,63}$/', $slug);
}

function plugin_manifest(string $slug): ?array
{
    if (!plugin_slug_ok($slug)) return null;
    $f = plugins_dir() . '/' . $slug . '/plugin.json';
    if (!is_file($f)) return null;
    $m = json_decode((string)file_get_contents($f), true);
    if (!is_array($m) || empty($m['name'])) return null;
    $m['slug'] = $slug;
    $m['version'] = (string)($m['version'] ?? '1.0');
    $m['author'] = (string)($m['author'] ?? '');
    $m['description'] = (string)($m['description'] ?? '');
    return $m;
}

/** Register every plugin folder found on disk (used by install.php + Scan). */
function plugin_scan(): int
{
    $n = 0;
    $dir = plugins_dir();
    if (!is_dir($dir)) return 0;
    foreach (scandir($dir) as $slug) {
        if ($slug === '.' || $slug === '..') continue;
        $m = plugin_manifest($slug);
        if ($m === null) continue;
        $st = db()->prepare('INSERT OR IGNORE INTO plugins (slug, name, version, author, description, enabled, installed_at) VALUES (?,?,?,?,?,1,?)');
        $st->execute([$slug, $m['name'], $m['version'], $m['author'], $m['description'], date('Y-m-d H:i:s')]);
        if ($st->rowCount() > 0) $n++;
    }
    return $n;
}

function plugin_list(): array
{
    return db()->query('SELECT * FROM plugins ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
}

/** Install a plugin from an uploaded .zip. Returns [ok, message]. */
function plugin_install_zip(string $tmpPath, string $origName): array
{
    if (!is_file($tmpPath)) return [false, 'No file uploaded.'];
    if (!class_exists('ZipArchive')) return [false, 'PHP zip extension is missing.'];
    $zip = new ZipArchive();
    if ($zip->open($tmpPath) !== true) return [false, 'Not a valid .zip file.'];
    // Find plugin.json (at zip root, or one folder deep).
    $manifestIdx = -1; $prefix = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name === 'plugin.json') { $manifestIdx = $i; $prefix = ''; break; }
        if (preg_match('#^[^/]+/plugin\.json$#', $name)) { $manifestIdx = $i; $prefix = dirname($name) . '/'; break; }
    }
    if ($manifestIdx < 0) { $zip->close(); return [false, 'Zip has no plugin.json at its root.']; }
    $m = json_decode((string)$zip->getFromIndex($manifestIdx), true);
    if (!is_array($m) || empty($m['slug']) || empty($m['name'])) {
        $zip->close(); return [false, 'plugin.json is invalid (needs slug + name).'];
    }
    $slug = (string)$m['slug'];
    if (!plugin_slug_ok($slug)) { $zip->close(); return [false, 'Bad plugin slug (lowercase letters, digits, - and _ only).']; }
    $dest = plugins_dir() . '/' . $slug;
    if (is_dir($dest)) { $zip->close(); return [false, 'A plugin with slug "' . $slug . '" is already installed. Delete it first.']; }
    mkdir($dest, 0755, true);
    $ok = $zip->extractTo($dest, array_values(array_filter(
        array_map(fn($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1)),
        fn($n) => str_starts_with((string)$n, $prefix) && !str_ends_with((string)$n, '/')
    )));
    $zip->close();
    if (!$ok) return [false, 'Failed to extract the zip.'];
    // If the zip had a top folder, files landed in plugins/<slug>/<folder>/ — flatten.
    if ($prefix !== '') {
        $inner = $dest . '/' . rtrim($prefix, '/');
        if (is_dir($inner)) {
            foreach (scandir($inner) as $f) {
                if ($f === '.' || $f === '..') continue;
                rename($inner . '/' . $f, $dest . '/' . $f);
            }
            rmdir($inner);
        }
    }
    if (!is_file($dest . '/plugin.json')) return [false, 'plugin.json missing after extract.'];
    $st = db()->prepare('INSERT INTO plugins (slug, name, version, author, description, enabled, installed_at) VALUES (?,?,?,?,?,1,?)');
    $st->execute([$slug, $m['name'], $m['version'] ?? '1.0', $m['author'] ?? '', $m['description'] ?? '', date('Y-m-d H:i:s')]);
    return [true, 'Plugin "' . $m['name'] . '" installed and enabled.'];
}

function plugin_delete(string $slug): array
{
    if (!plugin_slug_ok($slug)) return [false, 'Bad slug.'];
    $dir = plugins_dir() . '/' . $slug;
    if (is_dir($dir)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
        rmdir($dir);
    }
    $st = db()->prepare('DELETE FROM plugins WHERE slug=?');
    $st->execute([$slug]);
    return [true, 'Plugin "' . $slug . '" deleted.'];
}

function plugin_set_enabled(string $slug, bool $enabled): void
{
    $st = db()->prepare('UPDATE plugins SET enabled=? WHERE slug=?');
    $st->execute([$enabled ? 1 : 0, $slug]);
}

/** Render dashboard widgets of all enabled plugins. Returns HTML string. */
function plugin_widgets_html(): string
{
    $out = '';
    foreach (plugin_list() as $p) {
        if (!(int)$p['enabled']) continue;
        $slug = $p['slug'];
        if (!plugin_slug_ok($slug)) continue;
        $code = plugins_dir() . '/' . $slug . '/plugin.php';
        if (!is_file($code)) continue;
        include_once $code;
        $fn = 'whm_plugin_widget_' . str_replace('-', '_', $slug);
        if (function_exists($fn)) {
            try { $out .= (string)$fn(); } catch (Throwable $e) { $out .= '<div class="card error">Plugin "' . h($slug) . '" widget failed: ' . h($e->getMessage()) . '</div>'; }
        }
    }
    return $out;
}
