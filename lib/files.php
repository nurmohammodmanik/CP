<?php
// File Manager backend — operates ONLY inside the configured home_path.
// Every path is resolved with realpath() and checked against the base.
class FileManager
{
    private string $base;

    public function __construct(string $base)
    {
        $this->base = rtrim($base, '/');
        if (!is_dir($this->base)) throw new RuntimeException('Home path does not exist: ' . $this->base);
    }

    public function base(): string { return $this->base; }

    /** Resolve a user-supplied relative path; null if it escapes the base. */
    public function resolve(string $rel): ?string
    {
        $rel = trim($rel, '/');
        if ($rel === '' || $rel === '.') return $this->base;
        $parts = explode('/', $rel);
        foreach ($parts as $p) {
            if ($p === '' || $p === '.' || $p === '..') return null;
        }
        $full = $this->base . '/' . $rel;
        // Allow not-yet-existing paths (new file/folder) by resolving the parent.
        $parent = realpath(dirname($full));
        if ($parent === false) return null;
        $resolved = $parent . '/' . basename($full);
        if (strpos($resolved, $this->base) !== 0) return null;
        return $resolved;
    }

    public function list(string $rel, bool $showHidden = false): array
    {
        $dir = $this->resolve($rel);
        if ($dir === null || !is_dir($dir)) return [];
        $out = [];
        foreach (scandir($dir) as $name) {
            if ($name === '.' || $name === '..') continue;
            if (!$showHidden && str_starts_with($name, '.')) continue;
            $p = $dir . '/' . $name;
            $out[] = [
                'name' => $name,
                'rel'  => ltrim(($rel === '' ? '' : $rel . '/') . $name, '/'),
                'is_dir' => is_dir($p),
                'size' => is_dir($p) ? 0 : filesize($p),
                'mtime' => filemtime($p),
                'perms' => substr(sprintf('%o', fileperms($p)), -4),
            ];
        }
        usort($out, fn($a, $b) => [$b['is_dir'], $a['name']] <=> [$a['is_dir'], $b['name']]);
        return $out;
    }

    public function tree(string $rel = '', int $depth = 0, bool $showHidden = false): array
    {
        if ($depth > 3) return [];
        $out = [];
        foreach ($this->list($rel, $showHidden) as $it) {
            if ($it['is_dir']) {
                $it['children'] = $this->tree($it['rel'], $depth + 1, $showHidden);
                $out[] = $it;
            }
        }
        return $out;
    }

    /** Direct subfolders of $rel (real filesystem), each with a
     *  'has_children' flag — used by the +/- folder tree. */
    public function subfolders(string $rel = '', bool $showHidden = false): array
    {
        $out = [];
        foreach ($this->list($rel, $showHidden) as $it) {
            if ($it['is_dir']) {
                $it['has_children'] = $this->has_subfolders($it['rel'], $showHidden);
                $out[] = $it;
            }
        }
        return $out;
    }

    public function has_subfolders(string $rel, bool $showHidden = false): bool
    {
        $dir = $this->resolve($rel);
        if ($dir === null || !is_dir($dir)) return false;
        foreach (scandir($dir) as $name) {
            if ($name === '.' || $name === '..') continue;
            if (!$showHidden && str_starts_with($name, '.')) continue;
            if (is_dir($dir . '/' . $name)) return true;
        }
        return false;
    }

    public function mkdir(string $rel): bool { $p = $this->resolve($rel); return $p !== null && mkdir($p, 0755, true); }
    public function mkfile(string $rel, string $content = ''): bool
    { $p = $this->resolve($rel); return $p !== null && file_put_contents($p, $content) !== false; }
    public function read(string $rel): ?string { $p = $this->resolve($rel); return ($p !== null && is_file($p)) ? file_get_contents($p) : null; }
    public function write(string $rel, string $content): bool { $p = $this->resolve($rel); return $p !== null && file_put_contents($p, $content) !== false; }
    public function delete(string $rel): bool
    {
        $p = $this->resolve($rel);
        if ($p === null || $p === $this->base) return false;
        if (is_dir($p)) { $this->rmdirRecursive($p); return !is_dir($p); }
        return is_file($p) ? unlink($p) : false;
    }
    private function rmdirRecursive(string $dir): void
    {
        foreach (scandir($dir) as $n) {
            if ($n === '.' || $n === '..') continue;
            $p = $dir . '/' . $n;
            is_dir($p) ? $this->rmdirRecursive($p) : unlink($p);
        }
        rmdir($dir);
    }
    public function rename(string $from, string $to): bool
    { $a = $this->resolve($from); $b = $this->resolve($to); return $a !== null && $b !== null && rename($a, $b); }
    public function copy(string $from, string $to): bool
    {
        $a = $this->resolve($from); $b = $this->resolve($to);
        if ($a === null || $b === null) return false;
        if (is_dir($a)) { $this->copyRecursive($a, $b); return is_dir($b); }
        return copy($a, $b);
    }
    private function copyRecursive(string $src, string $dst): void
    {
        mkdir($dst, 0755, true);
        foreach (scandir($src) as $n) {
            if ($n === '.' || $n === '..') continue;
            is_dir($src . '/' . $n) ? $this->copyRecursive($src . '/' . $n, $dst . '/' . $n) : copy($src . '/' . $n, $dst . '/' . $n);
        }
    }
    public function move(string $from, string $to): bool { return $this->rename($from, $to); }
    public function chmod(string $rel, int $mode): bool { $p = $this->resolve($rel); return $p !== null && chmod($p, $mode); }

    public function zip(string $rel, array $names): ?string
    {
        $dir = $this->resolve($rel); if ($dir === null) return null;
        $tmp = tempnam(sys_get_temp_dir(), '19io-zip-') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) return null;
        foreach ($names as $n) {
            $p = $this->resolve(ltrim($rel . '/' . $n, '/'));
            if ($p === null) continue;
            if (is_dir($p)) $this->zipDir($zip, $p, $n); else $zip->addFile($p, $n);
        }
        $zip->close();
        return $tmp;
    }
    private function zipDir(ZipArchive $zip, string $dir, string $prefix): void
    {
        $zip->addEmptyDir($prefix);
        foreach (scandir($dir) as $n) {
            if ($n === '.' || $n === '..') continue;
            $p = $dir . '/' . $n;
            is_dir($p) ? $this->zipDir($zip, $p, $prefix . '/' . $n) : $zip->addFile($p, $prefix . '/' . $n);
        }
    }
    public function unzip(string $rel, string $destRel): bool
    {
        $p = $this->resolve($rel); $d = $this->resolve($destRel);
        if ($p === null || $d === null || !is_file($p)) return false;
        $zip = new ZipArchive();
        if ($zip->open($p) !== true) return false;
        // Zip-slip guard: reject entries escaping the destination.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_contains($name, '..')) { $zip->close(); return false; }
        }
        $ok = $zip->extractTo($d);
        $zip->close();
        return $ok;
    }
}
