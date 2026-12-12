# DEPLOY CHECKLIST — 19IO Panel (combined, standalone)

Merged from `whm-real/` (36 files: role-based WHM, plugin system, Suspended /
Default HTML editor, ports, install/uninstall/update) and `19io-panel-real/`
(25 files: cPanel-style File Manager, terminal, user pages). **All Hestia API
code was removed** — there is no `lib/hestia.php`, no API key, no API call
anywhere in this build. Verified by grep: the only remaining "Hestia" words
are comments saying the panel does NOT use/touch it.

## Verified locally (2026-12-13, PHP 8.3, built-in server)

Smoke test: `/tmp/panel-smoke.sh` — **54/54 checks passed** (rerun from
scratch: install, login, accounts, websites, suspend, plugins, templates,
user isolation, terminal allowlist, ports, databases, cron, email, view_as,
apply --check). Test copy only; nothing was deployed to the real VPS.

- `php -l` on **all** PHP files: zero errors.
- Install: `install.php` creates the SQLite DB + first root user, registers
  the bundled `hello-whm` plugin, seeds templates, creates home/vhost/cron
  folders.
- Root login on port 3099 → WHM dashboard (role chip, stats, plugin widgets).
- Create account `testuser` / `example.com`: home folder
  `/tmp/panel-test-home/testuser/public_html` created on disk, `index.html`
  seeded from the Default Web Page template (contains the domain), vhost file
  `storage/vhosts/testuser__example.com.conf` written with correct
  `ServerName` + `DocumentRoot`.
- Create domain website `blog.example.com`: docroot
  `testuser/web/blog.example.com/public_html` + vhost file.
- Create IP-only website (domain blank): vhost `testuser__ip.conf` with
  `ServerName 144.79.218.50`; message says reachable at
  `http://144.79.218.50/`.
- Delete website: vhost file removed, document-root files KEPT (verified).
- Suspend account: `index.html` swapped for the Suspended template, original
  kept as `index.html.19io-bak`; unsuspend restores the original.
- Plugin install from zip (top-folder zip), disable, delete: folder created
  and removed on disk; enabled widget shows on the root dashboard.
- Template edit: saved custom HTML, public preview renders `{{domain}}`
  replaced; Restore Default works.
- User login on port 2099: cPanel dashboard, General Information with
  Statistics directly below it (user's layout rule); resellers page 403;
  accounts list shows only their own account (no leak of other users);
  File Manager breadcrumb `Home / testuser`, `path=../` traversal blocked,
  no storage leak; Terminal 403 for user (root only by default).
- Terminal as root: `rm -rf /` blocked ("Command not allowed");
  `pwd` allowed and runs in the home dir.
- Port 2065: HTTP 302 redirect to the configured webmail URL.
- Local SQLite database created (`mysite.sqlite` file on disk).
- Cron job saved and exported to `storage/cron/testuser.txt`.
- Email account recorded with an explicit "LOCAL RECORD ONLY" message.
- Root "Enter panel" (view_as): shows the user panel with a banner; exit
  returns to WHM.
- `scripts/apply-vhosts.sh --check` lists pending vhosts without changing
  anything.

## Bugs found and fixed during the merge (were in the source builds)

1. **Account domain docroot was wrong**: the merged `site_docroot()` put the
   account's own domain under `web/<domain>/public_html` instead of
   `public_html`. Fixed with a `$primary` flag — account domain and IP-only
   sites use `public_html`; extra domains use `web/<domain>/public_html`.
2. **Plugin zip install lost files**: `ZipArchive::extractTo()` with a
   non-zero-based entries array (from `array_filter` without `array_values`)
   silently skipped files — `plugin.json missing after extract`. Fixed with
   `array_values(...)`. (This bug was in `whm-real` too.)
3. **File Manager breadcrumb fatal**: `$fm_scope_label()` (variable function
   call) instead of `fm_scope_label()`. Fixed.

## NOT verified (needs the real VPS / Manik's decisions)

- **Not deployed to the VPS.** Nothing here has run on `144.79.218.50`.
- **Apache vhost + ports on the real server**: the README's Apache config
  (Listen 3099/2099/2065, PHP-FPM socket) is written from the Hestia
  layout, not tested against the live server. The FPM socket path
  (`php8.2-fpm.sock`) must be checked with `ls /run/php/` first.
- **IP-only site actually loading at `http://144.79.218.50/`**: verified only
  as files on disk + vhost text. Needs the apply script run as root on the
  VPS + a browser check.
- **`scripts/apply-vhosts.sh` full run**: only `--check` was tested. The real
  run (copy to `/etc/apache2/sites-available`, `a2ensite`, `systemctl reload
  apache2`, `crontab -u`) needs root on the VPS and was not run.
- **Cron install**: export file verified; `crontab -u <user>` install not
  run (needs an OS user per account, which the panel does not create).
- **Domain to run the panel on**: undecided. README uses `panel.19io.com`
  as an example — Manik must pick the real domain (or use IP:port only).
- **Ports to open**: 3099 / 2099 / 2065 TCP in the VPS firewall (UFW
  commands in README, not run).
- **Webmail URL**: `config.php.example` has a placeholder
  (`https://144.79.218.50/webmail/`). No real webmail is installed yet;
  port 2065 redirects there, so it will 404 until webmail exists.
- **Hestia deletion**: not done, not attempted. Only delete Hestia after
  the panel is fully tested (see README).
- **WordPress / app installs**: download+extract path not tested here
  (needs internet from the test box; the code path is the same as the
  19io build minus the Hestia DB step).
- **MySQL, real mail delivery, AutoSSL issuance, real DNS publishing**:
  intentionally not implemented — see README "What the panel does NOT do".
