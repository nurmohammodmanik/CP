# 19IO Panel (combined) — standalone hosting panel

One panel, both sides: **WHM** (root / reseller) **and** user **cPanel**, same login
system, role-based. **No Hestia API, no external API at all.** The panel manages
the server directly: local filesystem, local SQLite database, and Apache vhost
files it writes itself.

- Server IP: `144.79.218.50` — hostname `server.sodns.cyou` — Ubuntu 24.04
- Ports: WHM **3099**, cPanel (user) **2099**, Webmail **2065**
- Accounts live under `home_path` (default `/home/19io`): each user gets
  `<home>/<username>/public_html` (+ `web/<domain>/public_html` for extra domains)

## How a website goes live (read this first)

1. Root creates an account or a website in the panel. The panel creates the
   real document-root folder, seeds `index.html` from the Default Web Page
   template, and writes a real Apache vhost file to `storage/vhosts/`.
2. The site is **not live yet**. Root runs `scripts/apply-vhosts.sh` on the
   VPS (as root) — it copies the vhost into Apache and reloads it.
3. Until then the dashboard shows how many vhosts are pending apply, and the
   Domains page says so. The panel never pretends a site is live before that.

## What the panel does NOT do (honest limits)

- **MySQL/MariaDB**: the Databases page manages real local **SQLite**
  databases (one `.sqlite` file per database). It does not create MySQL
  databases — that needs a server database user the panel does not hold.
- **Email**: the Email page records accounts locally only. No mailbox exists
  until a mail server (Postfix/Dovecot) is installed on the VPS.
- **AutoSSL**: the SSL page shows a real live TLS expiry check per domain.
  Issuing a certificate is not automated — it gives the exact `certbot`
  command to run as root over SSH.
- **DNS**: the DNS Zone Manager stores records locally only. They do not
  change real DNS — add the same records at your registrar / DNS host.
- **App Installer**: downloads and extracts the app files. Database setup is
  not automated.
- Cron jobs are stored and exported to `storage/cron/<user>.txt`; they run
  only after root installs them with `scripts/apply-vhosts.sh`.

## Install ALONGSIDE Hestia first (delete nothing)

HestiaCP stays untouched and keeps serving everything it serves today. The
panel installs next to it on different ports, with its own home folder.

**Decide first (unanswered — pick before deploying):** which domain the panel
itself runs on, e.g. `panel.19io.com`. Point its A record at `144.79.218.50`.
You can also reach it by IP: `http://144.79.218.50:3099/` (WHM) and
`http://144.79.218.50:2099/` (cPanel).

### 1. Copy the files to the VPS

Upload this folder to `/var/www/19io-panel` (any upload method — SFTP, `scp`,
or unzip a release zip on the server).

```bash
sudo mkdir -p /var/www/19io-panel /home/19io
```

```bash
sudo chown -R www-data:www-data /var/www/19io-panel /home/19io
```

### 2. Check PHP

Needs PHP 8.2+ with `pdo_sqlite`, `zip`, `mbstring`, `json`, `openssl`.

```bash
php -v
```

```bash
php -m | grep -E 'pdo_sqlite|zip|mbstring|json|openssl'
```

If a module is missing, install it (example for PHP 8.2):

```bash
sudo apt install -y php8.2-sqlite3 php8.2-zip php8.2-mbstring
```

### 3. Create the config

```bash
cp /var/www/19io-panel/config.php.example /var/www/19io-panel/config.php
```

Edit `config.php` — set `home_path` to `/home/19io` and check `server_ip`.
Do not change anything else yet.

### 4. Add the Apache ports + vhosts (Hestia's Apache serves them)

Add the listen ports:

```bash
sudo sh -c 'printf "Listen 3099\nListen 2099\nListen 2065\n" > /etc/apache2/conf-available/19io-ports.conf'
```

```bash
sudo a2enconf 19io-ports
```

Create one vhost file for the three ports. Find your PHP-FPM socket first:

```bash
ls /run/php/
```

Then create `/etc/apache2/sites-available/19io-panel.conf` with this content
(replace `php8.2-fpm.sock` with the socket you found):

```apache
<VirtualHost *:3099>
    ServerName panel.19io.com
    DocumentRoot /var/www/19io-panel
    <Directory /var/www/19io-panel>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    <FilesMatch \.php$>
        SetHandler "proxy:unix:/run/php/php8.2-fpm.sock|fcgi://localhost"
    </FilesMatch>
</VirtualHost>
<VirtualHost *:2099>
    ServerName panel.19io.com
    DocumentRoot /var/www/19io-panel
    <Directory /var/www/19io-panel>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    <FilesMatch \.php$>
        SetHandler "proxy:unix:/run/php/php8.2-fpm.sock|fcgi://localhost"
    </FilesMatch>
</VirtualHost>
<VirtualHost *:2065>
    ServerName panel.19io.com
    DocumentRoot /var/www/19io-panel
    <Directory /var/www/19io-panel>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    <FilesMatch \.php$>
        SetHandler "proxy:unix:/run/php/php8.2-fpm.sock|fcgi://localhost"
    </FilesMatch>
</VirtualHost>
```

```bash
sudo a2ensite 19io-panel
```

```bash
sudo apache2ctl configtest
```

```bash
sudo systemctl reload apache2
```

### 5. Open the firewall

```bash
sudo ufw allow 3099/tcp
```

```bash
sudo ufw allow 2099/tcp
```

```bash
sudo ufw allow 2065/tcp
```

### 6. Run the installer

Open `http://144.79.218.50:3099/install.php` in the browser, create the root
user, then **delete `install.php`**:

```bash
sudo rm /var/www/19io-panel/install.php
```

### 7. Test (do this before touching Hestia)

- Log in as root at `:3099` — WHM dashboard.
- Create a test account (e.g. `testuser`, domain `example.com`).
- On the Domains page, create a website on the server IP: leave the domain
  blank for an IP-only site, or enter a domain.
- Check the files exist on the server:

```bash
ls /home/19io/testuser/public_html/
```

```bash
ls /var/www/19io-panel/storage/vhosts/
```

- Apply the vhost (dry run first):

```bash
sudo /var/www/19io-panel/scripts/apply-vhosts.sh --check
```

```bash
sudo /var/www/19io-panel/scripts/apply-vhosts.sh
```

- Open `http://144.79.218.50/` — the IP-only site should show the Default Web
  Page. Open the domain site if you created one (DNS must point at the VPS).
- Suspend the test account, check the suspended page shows, unsuspend it.
- Log in as `testuser` at `:2099` — only their own account, File Manager
  shows only their home, Terminal is blocked (root only by default).
- Manage Plugins: install the bundled `hello-whm` sample (already there),
  disable / delete it.
- Templates page: edit the Default Web Page, Preview it, Restore Default.

## Deleting Hestia afterwards (only when the panel is fully tested)

Do **not** delete Hestia until every site you care about is created in this
panel, applied, and loading correctly — the panel does **not** migrate Hestia
accounts automatically. Back up first:

```bash
sudo tar -czf /root/hestia-backup-before-removal.tar.gz /home/mk /usr/local/hestia /etc/apache2 /etc/nginx 2>/dev/null
```

Then remove Hestia the way Hestia documents it for your install (there is no
single safe uninstall command — check the Hestia docs for your version, and
keep the backup above). After Hestia is gone, the panel keeps working: it
never talked to Hestia in the first place. Re-run the apply script once more:

```bash
sudo /var/www/19io-panel/scripts/apply-vhosts.sh
```

## File layout

```text
index.php            router + port behaviour (2065 webmail, 2099 user, 3099 WHM)
config.php.example   placeholders only — NO API keys
lib/                 bootstrap.php, files.php (File Manager backend),
                     layout.php, plugins.php, templates.php, sites.php (vhosts)
pages/               login, dashboard, accounts, resellers, domains (incl. IP
                     website creation), filemanager, databases, email, ssl,
                     cron, backup, jetbackup, apps, dns, deliverability,
                     status, tweak, plugins, templates, password, terminal
assets/              style.css, app.js
files/templates/     suspended.html, default.html (editable in the panel)
plugins/             hello-whm (sample plugin)
storage/             panel.sqlite, vhosts/, cron/, backups/ (never committed)
scripts/             apply-vhosts.sh (root: applies vhosts + installs cron)
install.php          creates SQLite DB + first root admin — DELETE after use
uninstall.sh         removes the panel app (never touches website files)
update.sh            git pull + php -l check (keeps config/storage/templates)
```

## Publish to GitHub

`.gitignore` already excludes `config.php`, `.env`, `storage/` and `*.sqlite`.
`LICENSE` is MIT. Do **not** push or create the repo from here — no
credentials are stored in this workspace. On a machine with your GitHub
account:

```bash
cd /path/to/panel-combined
```

```bash
git init
```

```bash
git add .
```

```bash
git status
```

Check the status output: `config.php` and `storage/` must NOT be listed.
If they are, stop — do not commit.

```bash
git commit -m "19IO Panel — standalone WHM + cPanel, no API"
```

```bash
git branch -M main
```

```bash
git remote add origin https://github.com/<your-username>/<repo-name>.git
```

```bash
git push -u origin main
```

## Security notes

- `install.php` must be deleted after first use — anyone who can open it
  while no root user exists can create one.
- `config.php`, `storage/` and `plugins/` are denied by `.htaccess`
  (Apache). If you serve the panel with Nginx instead, add equivalent
  deny rules — see `.htaccess`.
- Plugin code runs as the web-server user when enabled. Install only
  plugins you trust.
- Terminal is allowlist-only (read-only/diagnostic commands) and
  permission-based (`terminal_roles` in `config.php`, default root only).
  It never runs as root.
