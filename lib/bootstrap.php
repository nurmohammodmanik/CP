<?php
// 19IO Panel (combined) bootstrap — config, sessions, auth, CSRF, SQLite, helpers.
// STANDALONE: no Hestia API, no external API at all. The panel manages the
// server directly: local filesystem, local SQLite, vhost files it writes
// under storage/vhosts/ (applied by scripts/apply-vhosts.sh, needs root).
declare(strict_types=1);

$configFile = __DIR__ . '/../config.php';
if (!file_exists($configFile)) {
    http_response_code(500);
    die('config.php missing — copy config.php.example to config.php (see README.md).');
}
$CFG = require $configFile;
if (!empty($CFG['timezone'])) date_default_timezone_set($CFG['timezone']);
else date_default_timezone_set('Asia/Dhaka');

session_name('PANELSESSID');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

require_once __DIR__ . '/files.php';
require_once __DIR__ . '/plugins.php';
require_once __DIR__ . '/templates.php';
require_once __DIR__ . '/sites.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        global $CFG;
        $dir = dirname($CFG['db_path']);
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        $pdo = new PDO('sqlite:' . $CFG['db_path']);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE IF NOT EXISTS whm_users (
            id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'user',
            email TEXT NOT NULL DEFAULT '', account_id INTEGER,
            created_at TEXT NOT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
            id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL,
            ip TEXT NOT NULL, at TEXT NOT NULL, success INTEGER NOT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS audit_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT NOT NULL,
            action TEXT NOT NULL, detail TEXT, at TEXT NOT NULL)");
        // Hosting accounts. owner = 'root' or a reseller username.
        $pdo->exec("CREATE TABLE IF NOT EXISTS accounts (
            id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL,
            domain TEXT NOT NULL, email TEXT NOT NULL, package TEXT NOT NULL DEFAULT 'default',
            owner TEXT NOT NULL DEFAULT 'root', status TEXT NOT NULL DEFAULT 'active',
            disk_quota_mb INTEGER NOT NULL DEFAULT 1000, bw_quota_mb INTEGER NOT NULL DEFAULT 10000,
            created_at TEXT NOT NULL, suspended_at TEXT)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS plugins (
            id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE NOT NULL,
            name TEXT NOT NULL, version TEXT NOT NULL DEFAULT '1.0',
            author TEXT NOT NULL DEFAULT '', description TEXT NOT NULL DEFAULT '',
            enabled INTEGER NOT NULL DEFAULT 1, installed_at TEXT NOT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY, value TEXT NOT NULL DEFAULT '')");
        $pdo->exec("CREATE TABLE IF NOT EXISTS dns_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT, domain TEXT NOT NULL,
            type TEXT NOT NULL, name TEXT NOT NULL, value TEXT NOT NULL,
            ttl INTEGER NOT NULL DEFAULT 14400, source TEXT NOT NULL DEFAULT 'local')");
        $pdo->exec("CREATE TABLE IF NOT EXISTS backups (
            id INTEGER PRIMARY KEY AUTOINCREMENT, filename TEXT NOT NULL,
            size INTEGER NOT NULL DEFAULT 0, note TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL)");
        // Websites served by this panel. domain '' = IP-only site, reachable
        // at http://<server_ip>/. docroot + vhost_file are real paths on disk.
        $pdo->exec("CREATE TABLE IF NOT EXISTS websites (
            id INTEGER PRIMARY KEY AUTOINCREMENT, account_id INTEGER NOT NULL,
            username TEXT NOT NULL, domain TEXT NOT NULL DEFAULT '',
            docroot TEXT NOT NULL, vhost_file TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'active', created_at TEXT NOT NULL)");
        // Local SQLite databases managed by the panel (one .sqlite file each).
        $pdo->exec("CREATE TABLE IF NOT EXISTS databases (
            id INTEGER PRIMARY KEY AUTOINCREMENT, account_id INTEGER NOT NULL,
            username TEXT NOT NULL, name TEXT NOT NULL, path TEXT NOT NULL,
            size INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL)");
        // Email accounts — LOCAL RECORDS ONLY. Real delivery needs a mail
        // server (Postfix/Dovecot) on the VPS; see README.
        $pdo->exec("CREATE TABLE IF NOT EXISTS email_accounts (
            id INTEGER PRIMARY KEY AUTOINCREMENT, account_id INTEGER NOT NULL,
            username TEXT NOT NULL, address TEXT NOT NULL, domain TEXT NOT NULL,
            password_hash TEXT NOT NULL, quota_mb INTEGER NOT NULL DEFAULT 250,
            created_at TEXT NOT NULL)");
        // Cron jobs — stored here and exported to storage/cron/<user>.txt;
        // scripts/apply-vhosts.sh installs them into the user's crontab (root).
        $pdo->exec("CREATE TABLE IF NOT EXISTS cron_jobs (
            id INTEGER PRIMARY KEY AUTOINCREMENT, account_id INTEGER NOT NULL,
            username TEXT NOT NULL, min TEXT NOT NULL DEFAULT '*',
            hour TEXT NOT NULL DEFAULT '*', day TEXT NOT NULL DEFAULT '*',
            month TEXT NOT NULL DEFAULT '*', dow TEXT NOT NULL DEFAULT '*',
            command TEXT NOT NULL, enabled INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL)");
        // Default tweakable settings (only if not already set).
        $defaults = [
            'panel_name' => '19IO Panel',
            'default_disk_mb' => '1000',
            'default_bw_mb' => '10000',
            'backup_enabled' => '0',
            'backup_keep_days' => '7',
            'backup_note' => 'Panel-data backup (accounts, websites, plugins, templates). Full-server backup needs a root cron — see README.',
            'suspend_reason_default' => 'Account suspended by administrator.',
        ];
        $st = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)');
        foreach ($defaults as $k => $v) $st->execute([$k, $v]);
    }
    return $pdo;
}

function setting(string $key, string $fallback = ''): string
{
    $st = db()->prepare('SELECT value FROM settings WHERE key=?');
    $st->execute([$key]);
    $v = $st->fetchColumn();
    return $v === false ? $fallback : (string)$v;
}

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function redirect(string $url): void { header('Location: ' . $url); exit; }
function audit(string $action, string $detail = ''): void
{
    $st = db()->prepare('INSERT INTO audit_log (username, action, detail, at) VALUES (?,?,?,?)');
    $st->execute([$_SESSION['user'] ?? 'guest', $action, $detail, date('Y-m-d H:i:s')]);
}
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_check(): void
{
    $t = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$t)) {
        http_response_code(403); die('CSRF check failed.');
    }
}
function current_user(): ?string { return $_SESSION['user'] ?? null; }
function current_role(): ?string { return $_SESSION['role'] ?? null; }
function require_login(): void
{
    if (empty($_SESSION['user'])) redirect('index.php?page=login');
}
/** $roles: one or more of root / reseller / user. Dies 403 otherwise. */
function require_role(string ...$roles): void
{
    require_login();
    if (!in_array(current_role(), $roles, true)) {
        http_response_code(403); die('Forbidden — this section needs role: ' . h(implode(' or ', $roles)) . '.');
    }
}
function flash(?string $msg = null): ?string
{
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $m;
}
function fmt_bytes(int $b): string
{
    foreach (['B','KB','MB','GB','TB'] as $u) { if ($b < 1024) return round($b, 1) . ' ' . $u; $b /= 1024; }
    return round($b, 1) . ' PB';
}
/** Accounts visible to the current user (root: all; reseller: own; user: own). */
function visible_accounts(): array
{
    $role = current_role();
    if ($role === 'root') {
        return db()->query('SELECT * FROM accounts ORDER BY created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($role === 'reseller') {
        $st = db()->prepare('SELECT * FROM accounts WHERE owner=? ORDER BY created_at DESC');
        $st->execute([current_user()]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
    // user: account linked to their panel login, or matching username
    $st = db()->prepare('SELECT * FROM accounts WHERE id=? OR username=? ORDER BY created_at DESC');
    $st->execute([(int)($_SESSION['account_id'] ?? 0), current_user()]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
function get_account(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM accounts WHERE id=?');
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}
/** Can the current user act on this account? Root: yes. Reseller: own only. User: own only. */
function can_manage_account(array $acct): bool
{
    $role = current_role();
    if ($role === 'root') return true;
    if ($role === 'reseller') return $acct['owner'] === current_user();
    return $acct['username'] === current_user()
        || (int)$acct['id'] === (int)($_SESSION['account_id'] ?? 0);
}
/** Root "enters" a user panel: $_SESSION['view_as'] = account id. Returns that account or null. */
function view_as_account(): ?array
{
    if (current_role() !== 'root') return null;
    $id = (int)($_SESSION['view_as'] ?? 0);
    return $id ? get_account($id) : null;
}
/** The account the current session is acting as (user role, or root viewing as a user). */
function acting_account(): ?array
{
    $va = view_as_account();
    if ($va) return $va;
    $accts = visible_accounts();
    return $accts[0] ?? null;
}
/** Home directory the File Manager may touch for this session. */
function fm_home(): string
{
    global $CFG;
    $base = rtrim($CFG['home_path'], '/');
    $role = current_role();
    if ($role === 'user') return $base . '/' . current_user();
    $va = view_as_account();
    if ($va) return $base . '/' . $va['username'];
    return $base;
}
function file_manager(): FileManager
{
    return new FileManager(fm_home());
}
/** Is a File Manager relative path allowed for this session?
 *  User: inside their own home (base already enforces it).
 *  Reseller: root listing, or inside one of their own accounts' folders.
 *  Root / root-viewing-as: anything under the base. */
function fm_path_allowed(string $rel): bool
{
    $rel = trim($rel, '/');
    if (current_role() === 'reseller' && view_as_account() === null) {
        if ($rel === '') return true;
        $first = explode('/', $rel)[0];
        $owned = array_map(fn($a) => $a['username'], visible_accounts());
        return in_array($first, $owned, true);
    }
    return true;
}
/** Terminal is permission-based: only panel roles listed in config
 *  'terminal_roles' (default: root) ever see it. Others get 403
 *  and no Terminal link anywhere. */
/** Breadcrumb scope label for the File Manager: Home / <username> for a
 *  user (or root viewing as one); "your accounts" for a reseller;
 *  "all homes" for root. */
function fm_scope_label(): string
{
    $va = view_as_account();
    if ($va) return $va['username'];
    if (current_role() === 'user') return (string)current_user();
    if (current_role() === 'reseller') return 'your accounts';
    return 'all homes';
}
function terminal_allowed(): bool
{
    global $CFG;
    $roles = $CFG['terminal_roles'] ?? ['root'];
    return in_array(current_role(), (array)$roles, true);
}
/** Valid panel username: 3–16 chars, starts with a letter, lowercase/digits/_ */
function valid_username(string $u): bool { return (bool)preg_match('/^[a-z][a-z0-9_]{2,15}$/', $u); }
function valid_domain(string $d): bool { return (bool)preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.[a-z0-9-]{1,63})+$/i', $d); }
