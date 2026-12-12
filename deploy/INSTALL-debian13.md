# Install web_amrV2 on a fresh Debian 13 server

This guide installs web_amrV2 (CodeIgniter 3, PHP 8.4, MariaDB 11.8, Apache with PHP-FPM) on a freshly installed Debian 13 ("trixie") server, with an empty database and one Admin account. It follows the layout that the repository's own `deploy/README.md` uses on the running test and MARIGOLD servers, so the new server will look the same as those.

It is a **fresh install**, not a migration. To copy users, sites and meters from an existing server, use the export/restore procedure in `deploy/README.md` (sections 3 to 6) instead of step 4 below.

**How to read the marks.** Lines marked **[Guess]** are judgement calls, not something the repository states or that was tested. Everything else comes from the repository's code, its config templates, or `deploy/README.md`.

**What was tested (2026-12-12).** Steps 4 to 9 (option B) were run end to end on Ubuntu 24.04 with MariaDB 10.11, PHP 8.3 and Apache 2.4, because the Debian package mirror was not reachable from the test machine. That covered the schema import, the app account, the Admin insert, the release copy, the PHP-FPM pool, the Apache site, the Admin login, every admin menu page on an empty database, the private-file blocks, and one test reading into the throwaway test database. PHP 8.3 needed the app's PHP 8.4 version check relaxed in the test copy only. Debian 13 itself, MariaDB 11.8, PHP 8.4 and the certbot step were **not** tested here; the operating record in `deploy/README.md` shows the same stack running on Debian 13 with MariaDB 11.8.6 and PHP 8.4.27.

**How to paste the commands.** Paste one code block at a time, and stop if a command prints an error. Type the blocks that contain `read` prompts (4.4 and the password reset) line by line: if more commands are pasted after a `read` prompt, the prompt takes the next pasted line as its answer (for example, a command becomes the Admin username).

---

## 0. Before you start

You need:

- A Debian 13 server (64-bit) with root access (log in as root, or use `sudo -i`).
- For HTTPS (recommended): a DNS name such as `amr.example.com` whose A record points at the server, with ports 80 and 443 reachable from the internet so Let's Encrypt can issue a certificate.
- For a private network without a DNS name: the server's IP address. The app then runs over plain HTTP (see step 7, option B).

Pick your values once and use them everywhere below:

| Placeholder | Example | Meaning |
|---|---|---|
| `amr.example.com` | `amr.dychitan.com` | Public hostname (option A) |
| `203.0.113.10` | `172.16.47.155` | Server IP address |
| `RELEASE_ID` | `20261212-6eed6c4` | Folder name for this copy of the code |

Paths used (same as the existing servers):

| Path | Purpose |
|---|---|
| `/opt/web-amr-src` | Private Git checkout. Never served by Apache. |
| `/srv/web-amr/releases/RELEASE_ID` | The code Apache serves, owned by root, read-only for `www-data` |
| `/srv/web-amr/current` | Symlink to the active release |
| `/srv/web-amr/empty` | Empty, denied document root; the app is served at `/amr/` |
| `/var/lib/web-amr/sessions` | Private PHP session files |
| `/etc/web-amr/web-amr.env` | Database password and settings (root only) |

The app is always served under **`/amr/`**, e.g. `https://amr.example.com/amr/`.

**Local network over plain HTTP (option B) at a glance:** give the server a fixed IP first (static address or DHCP reservation); leave `certbot python3-certbot-apache` out in step 2; in step 4.3 use `AMR_BASE_URL='http://YOUR_IP/amr/'` and `AMR_ALLOW_HTTP_IP=1` (an IP, not a name: the app refuses plain HTTP with a hostname); in step 7.1 set `ServerName YOUR_IP`; skip step 7.2; in step 9 use the `http://127.0.0.1/...` checks. If the IP changes later, update `AMR_BASE_URL` and `ServerName`, restart `php8.4-fpm`, reload Apache, and repoint the gateways.

---

## 1. Update the system and set the time zone

```bash
apt-get update
apt-get -y full-upgrade
timedatectl set-timezone Asia/Manila
timedatectl
```

The PHP pool template sets `date.timezone = Asia/Manila`, and `deploy/README.md` says to align the server with it. **[Guess]** Setting the whole server (and therefore MariaDB's `NOW()` and `current_timestamp()`) to the same zone avoids readings and logs disagreeing by hours. Asia/Manila and Asia/Singapore are both UTC+8.

---

## 2. Install the packages

Everything comes from Debian 13's own repositories. Do not add the Sury PHP repository or the MariaDB repository: Debian 13 already ships PHP 8.4 and MariaDB 11.8.

```bash
apt-get install -y \
  apache2 \
  mariadb-server mariadb-client \
  php8.4-fpm php8.4-cli php8.4-common php8.4-mysql php8.4-mbstring \
  php8.4-xml php8.4-zip php8.4-gd php8.4-curl php8.4-opcache php8.4-sqlite3 \
  git rsync python3 ca-certificates curl \
  certbot python3-certbot-apache
```

The PHP module list is the one `deploy/README.md` gives. `mysqli` (from `php8.4-mysql`) is the database driver; XML, ZIP, mbstring and GD are needed by the Excel report exports; `php8.4-sqlite3` is only needed for the optional offline test suite (step 10). Skip `certbot` and `python3-certbot-apache` if you will use option B (HTTP by IP).

Check the versions:

```bash
php8.4 -v          # expect 8.4.x
mariadb --version  # expect 11.8.x
apache2 -v         # expect 2.4.x
php8.4 -m | grep -Ei 'mysqli|mbstring|xml|zip|gd|curl'
```

Do **not** install `libapache2-mod-php8.4` (or the `php8.4` metapackage, which can pull it in). The app must run through its own PHP-FPM pool, not mod_php. If it was installed, run `a2dismod php8.4`.

---

## 3. Secure MariaDB

On Debian, MariaDB listens only on `127.0.0.1` and `root` logs in through the Unix socket (as the system root user, without a password). Keep both. Check:

```bash
systemctl enable --now mariadb
mariadb -e "SELECT VERSION(), @@bind_address, @@character_set_server, @@collation_server;"
```

`@@bind_address` should be `127.0.0.1`. Do not open port 3306 in the firewall.

Optionally run `mariadb-secure-installation` and answer: switch to unix_socket = **n** (already), change root password = **n**, remove anonymous users = **Y**, disallow root remotely = **Y**, remove test database = **Y**, reload = **Y**.

---

## 4. Create the database, the app account and the Admin

### 4.1 Get the code

```bash
git clone https://github.com/jundychitan/web_amrV2.git /opt/web-amr-src
cd /opt/web-amr-src
git log -1 --oneline
chmod 0750 /opt/web-amr-src
```

### 4.2 Create the schema

The repository ships the full structure (no data) in `database/meter_reading_db_schema.sql`: 27 tables, 3 views and 1 trigger. It creates the `meter_reading` database itself. It already contains the line-to-line voltage columns and the single-session columns, so **do not** run `database/add_line_to_line_voltages.sql` or `database/single_active_session.sql` on a fresh install.

```bash
mariadb < /opt/web-amr-src/database/meter_reading_db_schema.sql
```

Then add the unique key on `live_meter_data.meter_id`. The schema file does not include it, but the reading receiver (`Meter_ingest_model`) relies on it for its `INSERT ... ON DUPLICATE KEY UPDATE`. Without it, every reading adds another "live" row instead of replacing it.

```bash
mariadb meter_reading < /opt/web-amr-src/database/live_meter_data_unique_meter_id.sql
```

(On an empty table its DELETE step removes nothing.)

Check:

```bash
mariadb meter_reading -e "SELECT TABLE_TYPE, COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='meter_reading' GROUP BY TABLE_TYPE; SHOW TRIGGERS\G" | head -20
mariadb meter_reading -e "SHOW INDEX FROM live_meter_data WHERE Key_name='uq_live_meter_data_meter_id';"
```

Expect `BASE TABLE 27`, `VIEW 3`, the trigger `after_update_meter_model_config`, and one index row.

The three views have no explicit owner in the file, so MariaDB records the importing account (`root@localhost`) as their definer. That account always exists on Debian, so the views work. **[Guess]** That is fine for a single-server install; the MARIGOLD server instead remapped them to a locked `web_amr_definer` account, which you can copy later if you want the app's views not to depend on root.

### 4.3 Create the app's database account

The app needs only `SELECT, INSERT, UPDATE, DELETE` on `meter_reading`. This generates a random password, creates the account, and writes the app's settings file in one go, so the password never appears on screen or in shell history.

Set `AMR_BASE_URL` on the first line to your real address (option A: `https://amr.example.com/amr/`; option B: `http://203.0.113.10/amr/`) and `AMR_ALLOW_HTTP_IP` to `0` for option A or `1` for option B.

```bash
AMR_BASE_URL='https://amr.example.com/amr/'
AMR_ALLOW_HTTP_IP=0

DB_PW="$(tr -dc 'A-Za-z0-9' </dev/urandom | head -c 32)"

mariadb <<SQL
CREATE USER 'web_amr_app'@'localhost' IDENTIFIED BY '${DB_PW}';
GRANT SELECT, INSERT, UPDATE, DELETE ON \`meter_reading\`.* TO 'web_amr_app'@'localhost';
SQL

install -d -m 0700 /etc/web-amr
umask 077
cat > /etc/web-amr/web-amr.env <<ENV
AMR_BASE_URL=${AMR_BASE_URL}
AMR_ALLOW_HTTP_IP=${AMR_ALLOW_HTTP_IP}
AMR_SESSION_PATH=/var/lib/web-amr/sessions
AMR_DB_HOST=localhost
AMR_DB_PORT=3306
AMR_DB_NAME=meter_reading
AMR_DB_USER=web_amr_app
AMR_DB_PASSWORD=${DB_PW}
AMR_DB_CHARSET=utf8mb4
AMR_DB_COLLATION=utf8mb4_general_ci
ENV
umask 022
unset DB_PW
chmod 0600 /etc/web-amr/web-amr.env
ls -l /etc/web-amr/web-amr.env   # -rw------- root root
```

Notes:

- `AMR_DB_HOST=localhost` makes PHP use the local Unix socket, which matches the `'web_amr_app'@'localhost'` account. If you use `127.0.0.1` instead, create the account as `'web_amr_app'@'127.0.0.1'`.
- The app reads these values from the environment only; it does not load `.env` files. Production startup fails on purpose if the URL, database settings or session folder are missing.
- `AMR_BASE_URL` must be `https://...`, unless `AMR_ALLOW_HTTP_IP=1` **and** the URL is `http://` followed by an IPv4 address. A hostname over plain HTTP is refused.
- **[Guess]** `AMR_DB_CHARSET=utf8mb4` / `utf8mb4_general_ci`. The code's own default is `utf8` / `utf8_general_ci`, which also works. utf8mb4 is the safer connection character set for MariaDB 11.8; the tables themselves keep the `latin1`/`utf8mb4` settings from the schema file.
- The app's account cannot change table structure. Some old chart-report code (`Re_model`) runs `ALTER TABLE` and will fail with this account; `deploy/README.md` reports the same limitation on MARIGOLD.

### 4.4 Create the first Admin

There is no installer or seed data, so the first user is inserted directly. The login code compares an **unsalted MD5** of the password (`Login_model`), and the "Admin" role is the exact string `Admin`. Choose a long password without leading or trailing spaces (the login form trims them).

```bash
read -r -p 'Admin username: ' ADMIN_USER
read -r -p 'Admin full name: ' ADMIN_NAME
read -r -s -p 'Admin password: ' ADMIN_PW; echo
ADMIN_HASH="$(printf '%s' "$ADMIN_PW" | md5sum | cut -d' ' -f1)"
unset ADMIN_PW

mariadb meter_reading <<SQL
INSERT INTO user_tb
  (user_id_sap, user_name, user_real_name, user_password, user_type,
   user_expiration, default_location, created_by, date_created, modified_by,
   user_list_src, user_access)
VALUES
  ('', '${ADMIN_USER}', '${ADMIN_NAME}', '${ADMIN_HASH}', 'Admin',
   '2099-12-31', '', 'install', NOW(), 'install',
   'AMR', 'All');
SQL
unset ADMIN_HASH

mariadb meter_reading -e "SELECT id, user_name, user_type, user_access, user_list_src FROM user_tb;"
```

The new user's `id` will be 967, not 1: the schema file keeps the old server's AUTO_INCREMENT counters. That is harmless.

Why these values: `user_type='Admin'` sends the login to the admin pages; `user_list_src='AMR'` marks a local (non-SAP) user; `user_access='All'` gives access to every site. The table requires `user_id_sap`, `user_expiration` and `default_location`, so they get harmless values. **[Guess]** `user_expiration` does not appear to be checked by the login code, so the far-future date is only a placeholder. Avoid single quotes in the username and full name.

Further users can be created from the app's User Management page once you are logged in.

### 4.5 Reset the Admin password (or fix the username)

There is no default password and the stored MD5 cannot be read back. To set a new one, type these line by line as root:

```bash
read -r -p 'Admin username: ' ADMIN_USER
read -r -s -p 'New password: ' ADMIN_PW; echo
ADMIN_HASH="$(printf '%s' "$ADMIN_PW" | md5sum | cut -d' ' -f1)"; unset ADMIN_PW
mariadb meter_reading -e "UPDATE user_tb SET user_password='${ADMIN_HASH}', active_session_hash=NULL, active_session_activity=NULL WHERE user_name='${ADMIN_USER}';"
unset ADMIN_HASH
```

List the Admin accounts with `mariadb meter_reading -e "SELECT id, user_name, user_type FROM user_tb WHERE user_type='Admin';"`. To fix a wrong username, use `WHERE id=<id>` and add `user_name='...'` to the `SET` list. Once logged in, the password can also be changed on the Account Settings page.

---

## 5. Build the release folder

This copies only what the web server needs, owned by root and readable (not writable) by `www-data`. The exclusion list is the one from `deploy/README.md` section 7.2, plus the two old standalone gateway scripts in the repository root, which need a `connection.php` that is not in the repository and are replaced by routed controllers.

```bash
RELEASE_ID="$(date +%Y%m%d)-$(git -C /opt/web-amr-src rev-parse --short HEAD)"
echo "$RELEASE_ID"

install -d -m 0755 /srv/web-amr /srv/web-amr/releases /srv/web-amr/empty
mkdir -m 0750 "/srv/web-amr/releases/$RELEASE_ID"

rsync -a --chown=root:www-data --chmod=D750,F640 \
  --exclude=/.git/ --exclude='/.env*' --exclude=/.gitignore \
  --exclude=/tests/ --exclude=/deploy/ --exclude=/database/ \
  --exclude=/application/OLD/ --exclude=/application/third_party/BACKUP/ \
  --exclude=/application/config/database.php \
  --exclude=/templates/highcharts/scripts/db_config.php \
  --exclude='/reports/***' --exclude='/meter_upload_list/***' \
  --exclude='/application/logs/***' --exclude='/application/cache/***' \
  --exclude='*.php.gz' --exclude='*.php.bak' \
  --exclude=/http_post_server.php --exclude=/Rtu.php \
  /opt/web-amr-src/ "/srv/web-amr/releases/$RELEASE_ID/"
```

`application/config/database.php` is excluded because it holds old development credentials; in production the app reads `application/config/production/database.php`, which takes everything from the environment. Keep that file.

Create the folders the app writes to, empty and owned by `www-data`:

```bash
R="/srv/web-amr/releases/$RELEASE_ID"
install -d -m 0755 /var/lib/web-amr
install -d -o www-data -g www-data -m 0700 /var/lib/web-amr/sessions
for d in reports meter_upload_list application/logs application/cache; do
  install -d -o www-data -g www-data -m 0750 "$R/$d"
done

ln -s "$R" /srv/web-amr/current
ls -l /srv/web-amr/current
```

What each writable folder is for: `reports/` (legacy report files), `meter_upload_list/` (meter CSV uploads), `application/logs/` (CodeIgniter error log), `application/cache/` (ingest discard log). Generated Excel downloads are written to the system temp folder and deleted after streaming.

---

## 6. Configure PHP-FPM

### 6.1 The pool

This is `deploy/php-fpm.conf.example` with the socket filled in and a working directory added (the app writes `reports/` and `meter_upload_list/` relative to it).

```bash
sed 's#@@PHP_FPM_SOCKET@@#/run/php/web-amr.sock#' \
  /opt/web-amr-src/deploy/php-fpm.conf.example > /etc/php/8.4/fpm/pool.d/web-amr.conf
sed -i 's#^\[web-amr\]$#[web-amr]\nchdir = /srv/web-amr/current#' /etc/php/8.4/fpm/pool.d/web-amr.conf
grep -nE '^\[web-amr\]|^chdir|^listen ' /etc/php/8.4/fpm/pool.d/web-amr.conf
```

The pool runs as `www-data`, clears the environment and passes only `CI_ENV=production` and the `AMR_*` values, turns off `display_errors`, and sets `Asia/Manila`, 90 MB uploads and up to 5 workers. Raise `pm.max_children` if many people will use the site at once.

### 6.2 Give PHP-FPM the settings file

```bash
install -d -m 0755 /etc/systemd/system/php8.4-fpm.service.d
cat > /etc/systemd/system/php8.4-fpm.service.d/web-amr.conf <<'EOF'
[Service]
EnvironmentFile=/etc/web-amr/web-amr.env
EOF
systemctl daemon-reload
```

### 6.3 Test and restart

```bash
systemd-run --wait --pipe --property=EnvironmentFile=/etc/web-amr/web-amr.env /usr/sbin/php-fpm8.4 -t
systemctl restart php8.4-fpm
ls -l /run/php/web-amr.sock
```

Use `-t`, never `-tt` (it prints the expanded settings, including the database password). A change to `/etc/web-amr/web-amr.env` needs `systemctl restart php8.4-fpm`; a reload does not re-read it.

---

## 7. Configure Apache

Enable the modules and turn off Debian's default site and any global PHP handler:

```bash
a2enmod alias rewrite ssl proxy proxy_fcgi headers env
a2dissite 000-default
a2disconf php8.4-fpm 2>/dev/null || true
```

Turning off `000-default` makes this the only site, so requests by IP address (from gateways) also reach the app. The operating record notes that on the test server, IP requests fell through to the default site until an alias was added.

### 7.1 The site file

Replace `amr.example.com` (and, if you have one, uncomment the IP alias) before running. This is the port-80 version of `deploy/apache.conf.example`, with the gateway routes and the `/` and `/amr` redirects described in `deploy/README.md` section 12. For HTTPS, certbot copies it into a port-443 site in step 7.2.

```bash
cat > /etc/apache2/sites-available/001-web-amr.conf <<'EOF'
<VirtualHost *:80>
    ServerName amr.example.com
    # ServerAlias 203.0.113.10
    DocumentRoot /srv/web-amr/empty

    RewriteEngine On
    # Send visitors from / and /amr to the app.
    RewriteRule ^/$ /amr/ [R=302,L]
    RewriteRule ^/amr$ /amr/ [R=301,L]
    # Gateway endpoints, routed through the front controller. Keep these
    # before any HTTPS redirect so gateways can keep posting over HTTP.
    RewriteRule ^/check_time\.php$ /amr/index.php/check_time.php [PT,L,QSA]
    RewriteRule ^/http_post_server\.php$ /amr/index.php/http_post_server.php [PT,L,QSA]
    RewriteRule ^/amr/http_post_server\.php$ /amr/index.php/http_post_server.php [PT,L,QSA]
    RewriteRule ^/rtu/index\.php/rtu/rtu_check_update/([0-9A-Fa-f:]{17})/(get_update_csv|get_content_csv|reset_update_csv|get_update_location|get_content_location|reset_update_location)$ /amr/index.php/rtu/rtu_check_update/$1/$2 [PT,L,QSA]

    Header always set X-Content-Type-Options nosniff
    SetEnv CI_ENV production

    Alias /amr/ /srv/web-amr/current/
    <Directory /srv/web-amr/empty>
        Require all denied
    </Directory>
    <Directory /srv/web-amr/current>
        Require all granted
        AllowOverride None
        Options -Indexes -Includes -ExecCGI -MultiViews
        DirectoryIndex index.php
        RewriteEngine On
        RewriteBase /amr/
        RewriteRule ^(?:application|system|database|tests|deploy|reports|\.git)(?:/|$) - [F,L,NC]
        RewriteRule (^|/)\. - [F,L]
        RewriteCond %{REQUEST_FILENAME} !-f
        RewriteCond %{REQUEST_FILENAME} !-d
        RewriteRule ^(.*)$ index.php/$1 [L]
        <FilesMatch "^(?!index\.php$).*\.(?:php|phtml|phar)(?:\.gz|\.bak|~)?$">
            Require all denied
        </FilesMatch>
        <FilesMatch "\.(?:sql|ini|env|log|conf|ya?ml|toml|py)(?:\.gz|\.bak|~)?$">
            Require all denied
        </FilesMatch>
        <Files "index.php">
            AcceptPathInfo On
            SetHandler "proxy:unix:/run/php/web-amr.sock|fcgi://localhost/"
        </Files>
    </Directory>
    <DirectoryMatch "^/srv/web-amr/current/(?:application|system|database|tests|deploy|reports|meter_upload_list)(?:/|$)">
        Require all denied
    </DirectoryMatch>

    ErrorLog ${APACHE_LOG_DIR}/web-amr-error.log
    CustomLog ${APACHE_LOG_DIR}/web-amr-access.log combined
</VirtualHost>
EOF

a2ensite 001-web-amr
apache2ctl configtest
systemctl reload apache2
```

### 7.2 Option A: HTTPS with a hostname (recommended)

With DNS pointing at the server and port 80 open:

```bash
certbot --apache -d amr.example.com --redirect
certbot renew --dry-run
```

Certbot creates `001-web-amr-le-ssl.conf` (port 443) from the site above and adds a redirect to HTTPS at the end of the port-80 site. Because the gateway rules come first and end with `[L]`, gateways can still post over plain HTTP, which is how the test server is set up. If you later add a gateway path, add its rule above the redirect in **both** files.

`AMR_BASE_URL` must be `https://amr.example.com/amr/` with `AMR_ALLOW_HTTP_IP=0`. Session cookies are then marked Secure, so browser logins only work over HTTPS.

### 7.3 Option B: plain HTTP by IP address (private networks only)

Skip certbot. In `/etc/web-amr/web-amr.env` use `AMR_BASE_URL=http://203.0.113.10/amr/` and `AMR_ALLOW_HTTP_IP=1`, then `systemctl restart php8.4-fpm`. This is how MARIGOLD runs. Passwords and session cookies then travel unencrypted, so use it only on a network you trust (VPN or private LAN), and move to option A when you can.

---

## 8. Clean up old session files

Debian's own PHP session cleanup only deletes files named `sess_*`. This app stores its sessions as `amr_primark…` files, so nothing removes them and they slowly use up inodes. The repository's `deploy/session_cleanup.py` does this job but is hard-coded to the MARIGOLD hostname, so use a simple cron job instead. **[Guess]** Two days is a safe age: sessions expire after 2 hours.

```bash
cat > /etc/cron.d/web-amr-session-cleanup <<'EOF'
SHELL=/bin/sh
PATH=/usr/sbin:/usr/bin:/sbin:/bin
MAILTO=""
*/30 * * * * root find /var/lib/web-amr/sessions -maxdepth 1 -type f -name 'amr_primark*' -mmin +2880 -delete
EOF
chmod 0644 /etc/cron.d/web-amr-session-cleanup
```

Also clean old app logs, e.g. monthly: `find /srv/web-amr/current/application/logs -name 'log-*.php' -mtime +90 -delete`. **[Guess]** at 90 days; pick your own retention.

---

## 9. Check that it works

```bash
systemctl is-active apache2 php8.4-fpm mariadb

# Login page: expect HTTP 200
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1/amr/index.php/login        # option B
curl -s -o /dev/null -w '%{http_code}\n' https://amr.example.com/amr/index.php/login  # option A

# Gateway endpoints: time check returns 200 and the server time; the reading
# receiver answers GET with 405 (it only accepts POST).
curl -i http://127.0.0.1/check_time.php
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1/http_post_server.php

# Private files must be blocked: expect 403 or 404 for each
for p in application/config/config.php system/core/CodeIgniter.php database/meter_reading_db_schema.sql .git/config; do
  printf '%s  ' "$p"; curl -s -o /dev/null -w '%{http_code}\n' "http://127.0.0.1/amr/$p"
done
```

Then open the site in a browser and log in with the Admin you created. You should land on the Site Management page, with the admin menu (Site, Gateway/RTU, Meter Model, Meter Upload, User Management, reports).

Do **not** test the reading receiver by posting made-up readings to a real database: they become real data.

If something fails, look at:

- `/var/log/apache2/web-amr-error.log` (Apache and PHP-FPM errors)
- `/var/log/php8.4-fpm.log` (pool start-up errors)
- `/srv/web-amr/current/application/logs/log-YYYY-MM-DD.php` (app errors)

Common causes: a blank page or 500 right after install usually means a missing or wrong value in `/etc/web-amr/web-amr.env` (the app refuses to start), or PHP-FPM was not restarted after editing it. A 503 page saying "This application requires PHP 8.4 or newer" means Apache is talking to the wrong PHP version. **[Guess]** A login that keeps returning to the login page while you browse over plain HTTP means `AMR_ALLOW_HTTP_IP` is `0`, so the session cookie is marked Secure and the browser drops it.

---

## 10. Optional: run the offline test suite

The repository's own PHP 8.4 tests need no database credentials and never touch the live database:

```bash
python3 /opt/web-amr-src/tests/run_php84_tests.py --php /usr/bin/php8.4
```

Some UI tests (`tests/*.js`) need Node.js, which this guide does not install; they are run separately with `node`.

---

## 11. Next steps in the app

1. Log in as the Admin.
2. Add a meter model (Meter Model Management, with its `.cfg` file name), then a site (Site Management), then the gateway (RTU Management), then the meters. Gateway Upload and Meter Upload accept CSV files for bulk entry.
3. Point each gateway at `http://<server>/http_post_server.php` (readings) and `http://<server>/check_time.php` (time).
4. Create the other users and give them site access.

---

## Known gaps on a fresh install

These come from reading the code; none blocks the install or login.

- **Single-session login is switched off in code.** The session-lock columns are used, but `Session_lock_model::ENFORCE_SINGLE_SESSION` is `FALSE`, so the same account can log in from two browsers at once (confirmed in the test).
- **Passwords are stored as unsalted MD5.** That is how the app's login and password-change code work today. Changing it is a code change, not an install step.
- **Some legacy features need tables that the schema file does not create**: sub-groups (`meter_site_sub_group`), the old client list (`client_tb`), saved chart reports (`*_report_request_data*`, `*_report_chart_data*`), `meter_data_view`, and the energy report name lists. Their menu links are mostly commented out. **[Guess]** they are unused leftovers; if someone opens one of these pages it will show a database error.
- **The reading receiver has no device authentication.** Anyone who can reach `/http_post_server.php` can submit readings. Restrict it with a firewall or VPN where possible.
- **The gateway update endpoint** (`/rtu/index.php/rtu/rtu_check_update/...`) is routed, but `deploy/README.md` says its protocol and authorization still need review before you rely on it.
- **Repeated readings are not de-duplicated** in `meter_data` (no unique key), so gateway retries can create duplicate history rows.
- **Updates.** To deploy a newer version, build a new `releases/RELEASE_ID` folder from a fresh `git pull` in `/opt/web-amr-src` (step 5), point `/srv/web-amr/current` at it, and run `systemctl reload php8.4-fpm`. Check the `database/` folder for any new `.sql` files first. The `web-amr-deploy` tool in `deploy/` is built for the two existing servers (its install profiles check for their release names, and MARIGOLD's hostname), so it does not fit a new server as is.
