# Enterprise HRMS — Complete End-to-End Linux Production Deployment & Domain Mapping Guide

This guide provides complete, audited, end-to-end production deployment instructions for the **Enterprise HRMS** platform (**Laravel 13**, **Inertia.js with Vue 3 + TypeScript + Vite**, **MySQL/MariaDB**, and **Nginx**) across **AlmaLinux 9**, **Rocky Linux 9**, **RHEL 9**, **Ubuntu LTS (22.04 / 24.04)**, and **Debian (12 / 13)**.

It covers:

1. Full server provisioning, PHP 8.3/8.4, Node.js 20 LTS, Composer, and MariaDB setup.
2. Application deployment, optional swap setup, Vite production build, `.env` configuration, migrations, and seeding.
3. Web server ownership, PHP-FPM socket/pool alignment, execute permissions, and SELinux hardening.
4. **Complete DNS & Custom Domain Mapping** for **root domains** (`hrms.com`), **subdomains** (`hrms.example.com`), and **multi-level subdomains** (`hrms.app.example.com`).
5. **Production SSL/TLS via Let's Encrypt (Certbot)** with canonical `www` redirect and auto-renewal verification, plus complete **Self-Signed SAN SSL** Nginx blocks for internal LAN/VMware environments.
6. **Nginx Virtual Host** configuration, `APP_URL` sync, **Reverse Proxy / Cloudflare / GCP Load Balancer trust**, and **Google Workspace / Microsoft Entra ID SSO callback URI** setup.
7. Queue worker (`systemd`), task scheduler (`cron`), verification checklist, backup/update workflow, and troubleshooting.

---

## 1. System Specifications & Directory Layout

- **Application Root:** `/var/www/enterprise-hrms`
- **Public Web Document Root:** `/var/www/enterprise-hrms/public`
- **Key Application Layout (`App\` PSR-4 mapped to `app/`):**
    - `app/Domains/` — Modular domain logic & services (`Administration/`, `EmployeeCore/`, `Identity/`, etc., including `EnterpriseSsoService` and `EmployeeUserLifecycleSyncService`)
    - `app/Http/Controllers/` — HTTP controllers (`Administration/`, `Auth/`, `EmployeeCore/`, etc.)
    - `app/Http/Middleware/` — Inertia shared props (`HandleInertiaRequests`), auth, RBAC/entity scope checks, MFA & security headers
    - `app/Console/Commands/` — Custom Artisan CLI commands (verify optional commands such as `hrms:wipe-data` exist in your repo before running)
    - `resources/js/` — Decoupled Inertia.js Vue 3 + TypeScript frontend (`Pages/`, `components/`, etc.)
    - `routes/` — Web routes (`web.php`)
    - `database/migrations/` — Versioned Laravel schema migrations tracked via `php artisan migrate`
    - `storage/` — Logs, sessions, file cache, compiled Blade views, avatars (`storage/app/avatars`), and private employee documents (`storage/app/private/documents`)
    - _(Note: Verify whether legacy/additional directories such as `app/Models/`, `app/Services/`, or `routes/auth.php` are present in your specific repository branch.)_
- **Web Server:** Nginx + PHP-FPM
- **PHP Runtime:** PHP 8.3 or 8.4 (`>=8.3` required by `composer.json`)
- **Node.js Runtime:** Node.js 20 LTS+ & NPM (for `vite build` and optional `vue-tsc` check)
- **Database Engine:** MariaDB 10.5+ (with `explicit_defaults_for_timestamp = 1`) / MariaDB 10.11+ or MySQL 8.0+
- **Required PHP Extensions:** `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `pcntl`, `posix`, `tokenizer`, `xml`, `zip`

---

## 2. Server Preparation & Package Installation

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

```bash
# 1. Update OS packages and enable EPEL + Remi repositories
sudo dnf update -y
sudo dnf install -y epel-release
sudo dnf install -y [https://rpms.remirepo.net/enterprise/remi-release-9.rpm](https://rpms.remirepo.net/enterprise/remi-release-9.rpm)
sudo dnf module reset php -y
sudo dnf module enable php:remi-8.3 -y

# 2. Install Nginx, MariaDB, CLI tools (including cronie for crond & bind-utils for dig/nslookup), SELinux tools, and PHP 8.3 FPM/extensions
# Note: php-json is built into PHP core since PHP 8.0. php-process provides pcntl/posix for graceful queue restarts.
sudo dnf install -y nginx mariadb-server mariadb git unzip zip tar curl openssl acl bind-utils cronie policycoreutils-python-utils
sudo dnf install -y php-fpm php-cli php-mysqlnd php-pdo php-mbstring php-xml \
                    php-gd php-zip php-intl php-bcmath php-curl php-opcache php-process

# 3. Install Node.js 20 LTS (required to compile Vue 3 + TypeScript frontend assets)
curl -fsSL [https://rpm.nodesource.com/setup_20.x](https://rpm.nodesource.com/setup_20.x) | sudo -E bash -
sudo dnf install -y nodejs

# 4. Verify PHP CLI version, loaded PHP extensions, Node.js, and NPM
php -v
php -m
node -v
npm -v

# 5. Start and enable MariaDB, PHP-FPM, Nginx, and Cron on boot
sudo systemctl enable --now mariadb php-fpm nginx crond
```

### Option B: Ubuntu LTS (22.04 / 24.04)

```bash
# 1. Update package index and add Ondrej PHP PPA (Ubuntu-only; ensures PHP 8.3 availability)
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common curl git unzip zip tar openssl acl dnsutils cron ca-certificates lsb-release apt-transport-https
sudo add-apt-repository ppa:ondrej/php -y
sudo apt update

# 2. Install Nginx, MariaDB, PHP 8.3 FPM, and all required PHP extensions
sudo apt install -y nginx mariadb-server mariadb-client
sudo apt install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml \
                    php8.3-gd php8.3-zip php8.3-intl php8.3-bcmath php8.3-curl php8.3-opcache

# 3. Install Node.js 20 LTS
curl -fsSL [https://deb.nodesource.com/setup_20.x](https://deb.nodesource.com/setup_20.x) | sudo -E bash -
sudo apt install -y nodejs

# 4. Verify versions and extensions
php -v
php -m
node -v
npm -v

# 5. Start and enable MariaDB, PHP-FPM, Nginx, and Cron on boot
sudo systemctl enable --now mariadb php8.3-fpm nginx cron
```

### Option C: Debian 12 (Bookworm) / Debian 13 (Trixie)

> **Important:** `ppa:ondrej/php` is Ubuntu-only and fails on Debian. On Debian, use `packages.sury.org` for PHP 8.3 (or use Debian 13's bundled PHP 8.4 if preferred, adjusting `8.3` to `8.4` in Sections 7 and 9).

```bash
# 1. Update package index and install prerequisites
sudo apt update && sudo apt upgrade -y
sudo apt install -y ca-certificates curl git unzip zip tar openssl acl dnsutils cron gnupg lsb-release apt-transport-https

# 2. Add Ondrej Sury's Debian PHP repository with GPG keyring
sudo install -d -m 0755 /usr/share/keyrings
curl -fsSL [https://packages.sury.org/php/apt.gpg](https://packages.sury.org/php/apt.gpg) | sudo gpg --dearmor -o /usr/share/keyrings/sury-php.gpg
echo "deb [signed-by=/usr/share/keyrings/sury-php.gpg] [https://packages.sury.org/php/](https://packages.sury.org/php/) $(lsb_release -sc) main" | sudo tee /etc/apt/sources.list.d/sury-php.list > /dev/null
sudo apt update

# 3. Install Nginx, MariaDB, PHP 8.3 FPM, and all required extensions
# (If Debian 13 reports php8.3-fpm unavailable on Sury, check `apt-cache policy php8.4-fpm` and install php8.4-* instead.)
sudo apt install -y nginx mariadb-server mariadb-client
sudo apt install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml \
                    php8.3-gd php8.3-zip php8.3-intl php8.3-bcmath php8.3-curl php8.3-opcache

# 4. Install Node.js 20 LTS
curl -fsSL [https://deb.nodesource.com/setup_20.x](https://deb.nodesource.com/setup_20.x) | sudo -E bash -
sudo apt install -y nodejs

# 5. Verify versions and extensions
php -v
php -m
node -v
npm -v

# 6. Start and enable MariaDB, PHP-FPM, Nginx, and Cron on boot
sudo systemctl enable --now mariadb php8.3-fpm nginx cron
```

---

## 3. Installing Composer Globally

Install Composer on both RHEL-family and Ubuntu/Debian servers:

```bash
cd /tmp
curl -sS [https://getcomposer.org/installer](https://getcomposer.org/installer) -o composer-setup.php
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f composer-setup.php

# Verify Composer installation
composer --version
```

---

## 4. Database Setup (MariaDB / MySQL)

### 4.1 Secure MariaDB / MySQL & Enable Explicit Timestamp Defaults

> **Critical for Rocky Linux 9 / AlmaLinux 9 (MariaDB 10.5):** Default MariaDB 10.5 ships with `explicit_defaults_for_timestamp = OFF`, which rejects tables containing multiple non-nullable `TIMESTAMP` columns (`SQLSTATE[42000]: 1067 Invalid default value`). Enable `explicit_defaults_for_timestamp = 1` **before** running migrations.

```bash
# 1. Run standard MariaDB hardening
sudo mysql_secure_installation

# 2. Enable explicit_defaults_for_timestamp on RHEL 9 / Rocky Linux 9 (MariaDB 10.5)
if [ -f /etc/my.cnf.d/mariadb-server.cnf ]; then
  sudo grep -q 'explicit_defaults_for_timestamp' /etc/my.cnf.d/mariadb-server.cnf || \
    sudo sed -i '/^\[mysqld\]/a explicit_defaults_for_timestamp = 1' /etc/my.cnf.d/mariadb-server.cnf
  sudo systemctl restart mariadb
fi

# Verification: Confirm explicit_defaults_for_timestamp is ON
sudo mysql -e "SHOW VARIABLES LIKE 'explicit_defaults_for_timestamp';"
```

### 4.2 Create Production Database & Local Application User

> **Password Note:** Always wrap passwords containing `$` or special characters in **single quotes** (`'...'`) both in Bash commands and inside `.env` so the shell and Laravel's `.env` parser do not expand variables.

Replace `CHANGE_THIS_STRONG_PASSWORD` with a strong database password before running:

```bash
sudo mysql <<'SQL'
CREATE DATABASE IF NOT EXISTS `enterprise_hrms`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'hrms_app'@'127.0.0.1' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
CREATE USER IF NOT EXISTS 'hrms_app'@'localhost' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
ALTER USER 'hrms_app'@'127.0.0.1' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
ALTER USER 'hrms_app'@'localhost' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';

GRANT ALL PRIVILEGES ON `enterprise_hrms`.* TO 'hrms_app'@'127.0.0.1';
GRANT ALL PRIVILEGES ON `enterprise_hrms`.* TO 'hrms_app'@'localhost';
FLUSH PRIVILEGES;
SQL

# Verify database and dedicated user login
mysql -u hrms_app -p'CHANGE_THIS_STRONG_PASSWORD' -h 127.0.0.1 -e "SELECT DATABASE(), USER(), VERSION();"
```

### 4.3 _(Optional & Restricted)_ Remote Database Access

> **Security Warning:** **Never** expose TCP port `3306` to `0.0.0.0/0` on Google Cloud or any public VPS. Keep MariaDB bound to `127.0.0.1` and connect remotely using an **SSH tunnel** (`ssh -L 3307:127.0.0.1:3306 user@YOUR_SERVER_IP`) whenever possible.

If you strictly require direct remote DB access from a fixed office/app IP, replace `YOUR_TRUSTED_SOURCE_IP` with that single IP address and restrict your **cloud VPC firewall** to that same IP:

```bash
sudo mysql <<'SQL'
CREATE USER IF NOT EXISTS 'hrms_app'@'YOUR_TRUSTED_SOURCE_IP' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
ALTER USER 'hrms_app'@'YOUR_TRUSTED_SOURCE_IP' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
GRANT ALL PRIVILEGES ON `enterprise_hrms`.* TO 'hrms_app'@'YOUR_TRUSTED_SOURCE_IP';
FLUSH PRIVILEGES;
SQL

# Only bind MariaDB externally if an SSH tunnel cannot be used:
if [ -f /etc/my.cnf.d/mariadb-server.cnf ]; then
  sudo sed -i 's/^bind-address.*/bind-address = 0.0.0.0/' /etc/my.cnf.d/mariadb-server.cnf
  grep -q '^bind-address' /etc/my.cnf.d/mariadb-server.cnf || echo -e "\n[mysqld]\nbind-address = 0.0.0.0" | sudo tee -a /etc/my.cnf.d/mariadb-server.cnf
  sudo systemctl restart mariadb
  # Restrict firewalld rich rule to ONLY YOUR_TRUSTED_SOURCE_IP
  sudo firewall-cmd --permanent --add-rich-rule='rule family="ipv4" source address="YOUR_TRUSTED_SOURCE_IP/32" port protocol="tcp" port="3306" accept'
  sudo firewall-cmd --reload
fi

sudo mysql -e "SELECT user, host FROM mysql.user WHERE user = 'hrms_app';"
ss -tulpn | grep 3306
```

---

## 5. Application Deployment, Swap, Build, `.env` & Schema Migrations

### 5.1 Deploy via Git (Recommended) or Release Archive

#### Option A: Clone from Git Repository (SSH or HTTPS)

Run `git clone` as your **deploy user (without `sudo`)** so private SSH deploy keys in `~/.ssh/` work without `Permission denied (publickey)`.

```bash
# 1. (Private GitHub repo over SSH) Generate SSH deploy key as your deploy user
ssh-keygen -t ed25519 -C "deploy@enterprise-hrms"
eval "$(ssh-agent -s)"
ssh-add ~/.ssh/id_ed25519
cat ~/.ssh/id_ed25519.pub
# -> Copy the printed ssh-ed25519 public key into GitHub -> Settings -> SSH and GPG keys -> New SSH key
# -> Test authentication: ssh -T git@github.com

# 2. Prepare application root owned by your deploy user, then clone WITHOUT sudo
sudo mkdir -p /var/www/enterprise-hrms
sudo chown "$USER:$USER" /var/www/enterprise-hrms
git clone <YOUR_GIT_REPOSITORY_URL> /var/www/enterprise-hrms

# 3. Mark directory as safe for Git (useful later if switching users during updates)
git config --global --add safe.directory /var/www/enterprise-hrms
sudo git config --global --add safe.directory /var/www/enterprise-hrms

cd /var/www/enterprise-hrms
ls -la /var/www/enterprise-hrms
```

#### Option B: Extract Release ZIP Archive

Upload `enterprise-hrms-main.zip` into `/var/www/enterprise-hrms/`, extract it, and move all files—**including hidden dotfiles like `.env.example` and `.htaccess`**—directly into `/var/www/enterprise-hrms/`:

```bash
sudo mkdir -p /var/www/enterprise-hrms
sudo chown "$USER:$USER" /var/www/enterprise-hrms
cd /var/www/enterprise-hrms

unzip enterprise-hrms-main.zip
shopt -s dotglob
mv enterprise-hrms-main/* .
shopt -u dotglob
rmdir enterprise-hrms-main
rm -f enterprise-hrms-main.zip

ls -la /var/www/enterprise-hrms
```

### 5.2 _(Recommended for 1–2 GB RAM Cloud VMs)_ Add 2 GB Swap File

Small GCP VMs (such as `e2-micro` or `e2-small`) often OOM-kill `npm ci` or `npm run build` without swap. Skip this step if your server already has >= 4 GB RAM or swap enabled:

```bash
# Check existing memory/swap
free -h

# Create and enable a 2 GB swap file if none exists
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab > /dev/null
free -h
```

### 5.3 Install PHP & Node Dependencies and Build Production Frontend Assets

> **Order Matters:** Install Composer dependencies (`vendor/autoload.php`) **before** running any `php artisan` command. Note that `--no-dev` removes PHPUnit, so run PHPUnit test suites locally or in CI/staging—never on production.

```bash
cd /var/www/enterprise-hrms

# 1. Install production PHP dependencies & rebuild optimized PSR-4 autoload classmap ("App\\" => "app/")
composer install --no-dev --optimize-autoloader --no-interaction
composer dump-autoload -o

# 2. Install Node packages (npm ci requires a committed package-lock.json; otherwise use `npm install`)
if [ -f package-lock.json ]; then
  npm ci
else
  npm install
fi

# 3. Optional TypeScript check (aborts on any pre-existing TS type error — verify locally first)
# npx vue-tsc --noEmit

# 4. Compile production Vite bundle into public/build/
npm run build

# Verify compiled Vite manifest and vendor autoloader
ls -la /var/www/enterprise-hrms/vendor/autoload.php
ls -la /var/www/enterprise-hrms/public/build/manifest.json
```

### 5.4 Configure `.env` & Generate `APP_KEY`

Create `.env`, ensure `APP_KEY=` is present before running `key:generate`, and configure your production domain and database credentials:

```bash
cd /var/www/enterprise-hrms
cp .env.example .env

# Ensure APP_KEY= exists in .env, then generate a cryptographically secure 32-byte key
grep -q '^APP_KEY=' .env || sed -i '1i APP_KEY=' .env
php artisan key:generate --force

# Verification: Confirm APP_KEY starts with base64:
grep ^APP_KEY= .env

# Edit .env with your domain and DB password
nano .env
```

Set your environment variables inside `/var/www/enterprise-hrms/.env`. Replace `https://hrms.example.com` with your **exact** chosen domain (`https://hrms.com`, `https://hrms.example.com`, or `https://hrms.app.example.com`)—do **not** append `/public` or a trailing slash `/`:

```env
APP_NAME="Enterprise HRMS"
APP_ENV=production
APP_DEBUG=false
APP_URL=[https://hrms.example.com](https://hrms.example.com)

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=enterprise_hrms
DB_USERNAME=hrms_app
DB_PASSWORD='CHANGE_THIS_STRONG_PASSWORD'

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
# Optional: Leave SESSION_DOMAIN empty for a single exact domain (recommended).
# Only set SESSION_DOMAIN=.example.com if you intentionally share cookies across subdomains.
# SESSION_DOMAIN=

CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
```

Ensure required writable runtime directories exist and link `public/storage`:

```bash
cd /var/www/enterprise-hrms
mkdir -p storage/app/avatars storage/app/private/documents storage/app/public \
         storage/framework/cache storage/framework/sessions storage/framework/views \
         storage/logs bootstrap/cache

rm -rf public/storage
php artisan storage:link
```

### 5.5 Run Database Migrations, Seed Master Data & Build Caches

Now that `.env`, `APP_KEY`, `vendor/`, and `public/build/` are ready, apply all migrations, seed initial reference data + default admin user (`admin@noorstaffing.com` / `Admin@12345!`), and build production caches:

```bash
cd /var/www/enterprise-hrms

# 1. Apply all database migrations and seed initial master data & admin account
php artisan migrate --seed --force

# 2. Verify all migrations show Ran
php artisan migrate:status

# 3. Cache configuration, routes, and views
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 6. Web Server Ownership, PHP-FPM Alignment, Permissions & SELinux

> **Important:** After this section switches ownership to `nginx:nginx` (RHEL family) or `www-data:www-data` (Ubuntu/Debian), **always** run future `php artisan` commands as that web user (`sudo -u nginx php artisan ...` or `sudo -u www-data php artisan ...`) so logs and cache files never become root-owned.

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (`nginx` user + PHP-FPM socket/pool alignment + SELinux)

> **Critical:** On AlmaLinux 9 / Rocky Linux 9 / RHEL 9:
>
> 1. `/etc/php-fpm.d/www.conf` defaults to `user = apache` and `group = apache`—switch both to `nginx`.
> 2. Verify `listen.acl_users` includes `nginx` (or set `listen.owner = nginx` and `listen.group = nginx` if `listen.acl_users` is commented out), otherwise Nginx returns `502 Bad Gateway` on `/run/php-fpm/www.sock`.
> 3. SELinux blocks PHP-FPM from connecting to MariaDB over `127.0.0.1:3306` unless `httpd_can_network_connect_db` is enabled.
> 4. `semanage fcontext` and `setsebool -P` compile the binary SELinux policy and typically take **30–90 seconds**—do **not** interrupt them with `Ctrl + C`.

```bash
# 1. Align PHP-FPM pool user & group to nginx (matches Nginx worker user)
sudo sed -i 's/^user = apache/user = nginx/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^group = apache/group = nginx/' /etc/php-fpm.d/www.conf

# Check socket ACL/ownership lines (ensure `nginx` is permitted on /run/php-fpm/www.sock)
grep -E '^(user|group|listen\.acl_users|listen\.owner|listen\.group)\s*=' /etc/php-fpm.d/www.conf
# If listen.acl_users shows only "apache", add nginx:
sudo sed -i 's/^listen\.acl_users = apache$/listen.acl_users = apache,nginx/' /etc/php-fpm.d/www.conf

# 2. Create dedicated PHP temporary upload directory
sudo mkdir -p /var/lib/php/tmp_uploads
sudo chmod 1777 /var/lib/php/tmp_uploads

# 3. Set ownership on application files, storage symlink, and existing PHP runtime directories
for d in /var/www/enterprise-hrms /var/lib/php/tmp_uploads /var/lib/php/session /var/lib/php/wsdlcache /var/lib/php/opcache; do
  [ -d "$d" ] && sudo chown -R nginx:nginx "$d"
done
[ -L /var/www/enterprise-hrms/public/storage ] && sudo chown -h nginx:nginx /var/www/enterprise-hrms/public/storage

# 4. Set safe directory/file modes AND preserve execute bits on artisan, vendor/bin, and node_modules/.bin
sudo find /var/www/enterprise-hrms -type d -exec chmod 755 {} +
sudo find /var/www/enterprise-hrms -type f -exec chmod 644 {} +
sudo chmod +x /var/www/enterprise-hrms/artisan
for d in /var/www/enterprise-hrms/vendor/bin /var/www/enterprise-hrms/node_modules/.bin; do
  [ -d "$d" ] && sudo find "$d" -type f -exec chmod +x {} +
done
sudo chmod 640 /var/www/enterprise-hrms/.env
sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache

# 5. Register persistent SELinux file contexts
sudo semanage fcontext -a -t httpd_sys_content_t "/var/www/enterprise-hrms(/.*)?" 2>/dev/null || \
  sudo semanage fcontext -m -t httpd_sys_content_t "/var/www/enterprise-hrms(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/enterprise-hrms/storage(/.*)?" 2>/dev/null || \
  sudo semanage fcontext -m -t httpd_sys_rw_content_t "/var/www/enterprise-hrms/storage(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/enterprise-hrms/bootstrap/cache(/.*)?" 2>/dev/null || \
  sudo semanage fcontext -m -t httpd_sys_rw_content_t "/var/www/enterprise-hrms/bootstrap/cache(/.*)?"
sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/lib/php/tmp_uploads(/.*)?" 2>/dev/null || \
  sudo semanage fcontext -m -t httpd_sys_rw_content_t "/var/lib/php/tmp_uploads(/.*)?"

sudo restorecon -Rv /var/www/enterprise-hrms /var/lib/php/tmp_uploads

# Verify SELinux read/write labels show `httpd_sys_rw_content_t`
ls -Zd /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache /var/lib/php/tmp_uploads

# 6. Allow PHP-FPM outbound DB (127.0.0.1:3306), SMTP, and OAuth connections
sudo setsebool -P httpd_can_network_connect 1
sudo setsebool -P httpd_can_network_connect_db 1
sudo setsebool -P httpd_can_sendmail 1
```

### Option B: Ubuntu LTS (22.04 / 24.04) & Debian (`www-data` user)

```bash
sudo chown -R www-data:www-data /var/www/enterprise-hrms
[ -L /var/www/enterprise-hrms/public/storage ] && sudo chown -h www-data:www-data /var/www/enterprise-hrms/public/storage

sudo find /var/www/enterprise-hrms -type d -exec chmod 755 {} +
sudo find /var/www/enterprise-hrms -type f -exec chmod 644 {} +
sudo chmod +x /var/www/enterprise-hrms/artisan
for d in /var/www/enterprise-hrms/vendor/bin /var/www/enterprise-hrms/node_modules/.bin; do
  [ -d "$d" ] && sudo find "$d" -type f -exec chmod +x {} +
done
sudo chmod 640 /var/www/enterprise-hrms/.env
sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache
```

---

## 7. PHP Runtime Configuration

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

```bash
sudo cp /etc/php.ini /etc/php.ini.bak

sudo tee /etc/php.d/99-enterprise-hrms.ini > /dev/null <<'EOF'
upload_tmp_dir = /var/lib/php/tmp_uploads
upload_max_filesize = 64M
post_max_size = 70M
memory_limit = 256M
max_execution_time = 120
date.timezone = UTC
EOF

sudo systemctl restart php-fpm nginx
sudo systemctl status php-fpm --no-pager
```

### Option B: Ubuntu LTS (22.04 / 24.04) & Debian

_(If running Debian 13 with PHP 8.4, replace `8.3` with `8.4` below.)_

```bash
sudo cp /etc/php/8.3/fpm/php.ini /etc/php/8.3/fpm/php.ini.bak

sudo tee /etc/php/8.3/fpm/conf.d/99-enterprise-hrms.ini > /dev/null <<'EOF'
upload_max_filesize = 64M
post_max_size = 70M
memory_limit = 256M
max_execution_time = 120
date.timezone = UTC
EOF

sudo ln -sf /etc/php/8.3/fpm/conf.d/99-enterprise-hrms.ini /etc/php/8.3/cli/conf.d/99-enterprise-hrms.ini

sudo systemctl restart php8.3-fpm nginx
sudo systemctl status php8.3-fpm --no-pager
```

---

## 8. Complete Domain Mapping & DNS Configuration

Before configuring SSL or Nginx for a public domain, point your domain's DNS records to your server's **Static Public IPv4 Address** (for example, your Google Cloud VM External IP).

### 8.1 Find & Reserve Your Server's Public IP Address

Run this on your server:

```bash
curl -4 ifconfig.me && echo ""
```

_(On Google Cloud Compute Engine, reserve that IP as a **Static External IP** under **VPC network → IP addresses** so it never changes when the VM restarts.)_

### 8.2 Create DNS Records at Your Domain Registrar / DNS Provider

Log in to your DNS provider (Cloudflare, GoDaddy, Namecheap, Google Cloud DNS, Route 53, etc.) and create the DNS record(s) matching the domain pattern you want to use:

| Your Target URL                               | Record Type      | **Host / Name** Field | **Value / Points to**            | TTL             |
| :-------------------------------------------- | :--------------- | :-------------------- | :------------------------------- | :-------------- |
| **Root Domain** (`hrms.com`)                  | `A`              | `@`                   | `YOUR_PUBLIC_IP`                 | `300` (or Auto) |
| **Root Domain + www** (`www.hrms.com`)        | `A` (or `CNAME`) | `www`                 | `YOUR_PUBLIC_IP` (or `hrms.com`) | `300` (or Auto) |
| **Subdomain** (`hrms.example.com`)            | `A`              | `hrms`                | `YOUR_PUBLIC_IP`                 | `300` (or Auto) |
| **Nested Subdomain** (`hrms.app.example.com`) | `A`              | `hrms.app`            | `YOUR_PUBLIC_IP`                 | `300` (or Auto) |

Important DNS notes:

- **Apex/root domains (`hrms.com`):** Use an **`A` record** for `@`. Standard `CNAME` records are not valid at the apex unless your DNS provider supports CNAME flattening.
- **Nested subdomains (`hrms.app.example.com`):** Enter only `hrms.app` in panels that auto-append `.example.com`. Note that a `*.example.com` wildcard certificate does **not** cover nested subdomains like `hrms.app.example.com`.
- **Stale `AAAA` / `CNAME` records:** Delete any old, parked, or conflicting `CNAME` or IPv6 `AAAA` records for that hostname. Let's Encrypt prefers IPv6 (`AAAA`) over IPv4 (`A`), so a stale `AAAA` record will break certificate issuance.
- **Cloudflare users:** During initial Certbot SSL issuance, set the Proxy Status toggle to **DNS only (Gray Cloud)**. After Certbot finishes issuing the certificate and Nginx is serving HTTPS, you may switch to **Proxied (Orange Cloud)** with SSL/TLS mode set to **Full (strict)** (and configure trusted proxies in Section 11.3).

### 8.3 Verify DNS Propagation Before Requesting SSL

Do **not** run Certbot until `A` resolves to your exact server IP and `AAAA` is empty (unless you explicitly serve IPv6):

```bash
# Replace hrms.example.com with your actual domain (e.g., hrms.com or hrms.app.example.com)
dig +short hrms.example.com A
dig +short hrms.example.com AAAA

# Only if using root domain + www:
dig +short [www.hrms.com](https://www.hrms.com) A
dig +short [www.hrms.com](https://www.hrms.com) AAAA

# Alternative check using nslookup:
nslookup hrms.example.com
```

Confirm the `A` output matches your exact `YOUR_PUBLIC_IP`. If it returns empty or an old IP, wait 5–15 minutes and re-run the check.

---

## 9. Nginx Virtual Host Configuration (Domain + HTTPS Ready)

### 9.1 Disable Stock Default Server Block (AlmaLinux 9 / Rocky Linux 9 / RHEL 9)

On RHEL 9 / Rocky Linux 9, `/etc/nginx/nginx.conf` ships with a default `server { listen 80 default_server; ... }` block that conflicts with custom configs. Comment out or remove that default `server { ... }` block inside `/etc/nginx/nginx.conf` before creating `enterprise-hrms.conf`.

### 9.2 Create the HTTP Virtual Host First (Required for Let's Encrypt Verification)

Create `/etc/nginx/conf.d/enterprise-hrms.conf` (RHEL 9 / AlmaLinux 9 / Rocky Linux 9) or `/etc/nginx/sites-available/enterprise-hrms` (Ubuntu / Debian).

Set `server_name` to match your exact domain type:

- **Subdomain:** `server_name hrms.example.com;`
- **Nested Subdomain:** `server_name hrms.app.example.com;`
- **Root Domain:** `server_name hrms.com www.hrms.com;` _(only include `www.hrms.com` if its DNS record points to this server)_

> **IPv4-Only VM Note:** If IPv6 is disabled on your server kernel, delete `listen [::]:80;` (and `listen [::]:443 ssl;`), otherwise `nginx -t` fails with `Address family not supported by protocol`.

```nginx
server {
    listen 80;
    listen [::]:80;

    # Replace with your exact domain(s):
    server_name hrms.example.com;

    root /var/www/enterprise-hrms/public;
    index index.php index.html;

    client_max_body_size 70M;

    # Security Headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # Allow Let's Encrypt HTTP-01 challenge
    location ^~ /.well-known/acme-challenge/ {
        allow all;
        root /var/www/enterprise-hrms/public;
    }

    # Route all requests to Laravel front controller
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # PHP-FPM FastCGI Handler
    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param PATH_INFO $fastcgi_path_info;

        # RHEL 9 / AlmaLinux 9 / Rocky 9 socket:
        fastcgi_pass unix:/run/php-fpm/www.sock;

        # On Ubuntu 22.04 / 24.04 / Debian, comment out the line above and uncomment below
        # (replace 8.3 with 8.4 on Debian 13 if using PHP 8.4):
        # fastcgi_pass unix:/run/php/php8.3-fpm.sock;

        fastcgi_read_timeout 120s;
    }

    # Deny direct web access to hidden files, .env, vendor, and internal directories
    location ~ /\.(?!well-known).* {
        deny all;
    }

    location ~* ^/(app|bootstrap|config|database|resources|routes|tests|vendor)/ {
        deny all;
        return 404;
    }
}
```

### 9.3 Enable Virtual Host, Open Firewall Ports (80 & 443) & Reload Nginx

```bash
# Ubuntu / Debian only: symlink sites-available -> sites-enabled and remove default
# sudo ln -sf /etc/nginx/sites-available/enterprise-hrms /etc/nginx/sites-enabled/enterprise-hrms
# sudo rm -f /etc/nginx/sites-enabled/default

# Open HTTP & HTTPS Firewall Ports
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (firewalld):
sudo firewall-cmd --permanent --add-service=http
sudo firewall-cmd --permanent --add-service=https
sudo firewall-cmd --reload

# Ubuntu LTS / Debian (UFW):
# sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw --force enable

# Test Nginx syntax and reload
sudo nginx -t && sudo systemctl reload nginx
```

_(If hosting on **Google Cloud Compute Engine**, also check **"Allow HTTP traffic"** and **"Allow HTTPS traffic"** on the VM instance, or create VPC firewall rules allowing TCP ports `80` and `443` from `0.0.0.0/0`.)_

---

## 10. Issue Production SSL/TLS Certificate & Force HTTPS

### Option A: Public Domain SSL via Let's Encrypt (Certbot — Required for Google & Microsoft SSO)

```bash
# 1. Install Certbot + Nginx plugin
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9:
sudo dnf install -y certbot python3-certbot-nginx
# Ubuntu LTS / Debian:
# sudo apt install -y certbot python3-certbot-nginx

# 2. Issue certificate AND automatically configure Nginx HTTPS + HTTP->HTTPS redirect:

# For Subdomain (hrms.example.com):
sudo certbot --nginx -d hrms.example.com --non-interactive --agree-tos -m admin@example.com --redirect

# For Nested Subdomain (hrms.app.example.com):
# sudo certbot --nginx -d hrms.app.example.com --non-interactive --agree-tos -m admin@example.com --redirect

# For Root Domain (hrms.com + [www.hrms.com](https://www.hrms.com) — include -d [www.hrms.com](https://www.hrms.com) ONLY if www DNS points to this server):
# sudo certbot --nginx -d hrms.com -d [www.hrms.com](https://www.hrms.com) --non-interactive --agree-tos -m admin@hrms.com --redirect

# 3. Verify Certbot auto-renewal timer is active
systemctl list-timers | grep -i certbot || sudo systemctl enable --now certbot-renew.timer

# 4. Dry-run automatic renewal and validate Nginx config
sudo certbot renew --dry-run
sudo nginx -t && sudo systemctl reload nginx
```

#### Root Domain Canonical `www` Redirect (Recommended When Using Both `hrms.com` and `www.hrms.com`)

Because `APP_URL` and your SSO redirect URIs use one exact origin (e.g., `https://hrms.com`), redirect `https://www.hrms.com` to `https://hrms.com` so users and `window.location.origin` inside **Site Settings → Google & Microsoft SSO** never hit the wrong host.

After Certbot writes the `443 ssl` block into `/etc/nginx/conf.d/enterprise-hrms.conf`, keep `server_name hrms.com;` on your main Laravel `443 ssl` block and add a small redirect block referencing the same certificate paths Certbot inserted:

```nginx
server {
    listen 443 ssl;
    listen [::]:443 ssl; # Delete if IPv6 is disabled
    server_name [www.hrms.com](https://www.hrms.com);

    ssl_certificate /etc/letsencrypt/live/[hrms.com/fullchain.pem](https://hrms.com/fullchain.pem);
    ssl_certificate_key /etc/letsencrypt/live/[hrms.com/privkey.pem](https://hrms.com/privkey.pem);
    include /etc/letsencrypt/options-ssl-nginx.conf;
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;

    return 301 [https://hrms.com](https://hrms.com)$request_uri;
}
```

Then verify and reload: `sudo nginx -t && sudo systemctl reload nginx`.

### Option B: Internal LAN / VMware Self-Signed SAN SSL (No Public Domain)

Replace `<YOUR_SERVER_IP>` with your server's IP address (`hostname -I`), generate the certificate, and replace `/etc/nginx/conf.d/enterprise-hrms.conf` (or `/etc/nginx/sites-available/enterprise-hrms`) with the complete HTTPS config below:

```bash
sudo mkdir -p /etc/nginx/ssl
sudo openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
  -keyout /etc/nginx/ssl/enterprise_hrms.key \
  -out /etc/nginx/ssl/enterprise_hrms.crt \
  -subj "/CN=enterprise-hrms-server" \
  -addext "subjectAltName=IP:<YOUR_SERVER_IP>"
sudo chmod 600 /etc/nginx/ssl/enterprise_hrms.key
```

Complete self-signed Nginx configuration (remove `[::]` lines if IPv6 is disabled):

```nginx
# Redirect all plain HTTP traffic to HTTPS
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;
    return 301 https://$host$request_uri;
}

# Universal HTTPS Virtual Host (accepts any LAN IP)
server {
    listen 443 ssl default_server;
    listen [::]:443 ssl default_server;
    server_name _;
    root /var/www/enterprise-hrms/public;
    index index.php index.html;

    ssl_certificate /etc/nginx/ssl/enterprise_hrms.crt;
    ssl_certificate_key /etc/nginx/ssl/enterprise_hrms.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;

    client_max_body_size 70M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param PATH_INFO $fastcgi_path_info;
        fastcgi_param HTTPS on;

        # RHEL 9 / AlmaLinux 9 / Rocky 9 socket:
        fastcgi_pass unix:/run/php-fpm/www.sock;
        # Ubuntu / Debian socket:
        # fastcgi_pass unix:/run/php/php8.3-fpm.sock;

        fastcgi_read_timeout 120s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    location ~* ^/(app|bootstrap|config|database|resources|routes|tests|vendor)/ {
        deny all;
        return 404;
    }
}
```

Test and reload: `sudo nginx -t && sudo systemctl reload nginx`.

---

## 11. Finalize Domain Sync in Laravel `.env`, SSO Callback URIs & Proxy Trust

### 11.1 Ensure `APP_URL` Matches Your Live HTTPS Domain

Run Artisan commands **as the web server user** (`nginx` on RHEL/Rocky/AlmaLinux; `www-data` on Ubuntu/Debian) so generated cache and log files keep proper ownership:

```bash
cd /var/www/enterprise-hrms

# Update APP_URL to your exact live HTTPS domain (replace hrms.example.com as needed)
grep -q '^APP_URL=' .env \
  && sudo sed -i 's|^APP_URL=.*|APP_URL=[https://hrms.example.com](https://hrms.example.com)|' .env \
  || echo 'APP_URL=[https://hrms.example.com](https://hrms.example.com)' | sudo tee -a .env > /dev/null

# Preserve restrictive .env ownership/permissions
sudo chown nginx:nginx .env
sudo chmod 640 .env

# Verify APP_URL and session cookie settings
sudo grep -E '^(APP_URL|SESSION_SECURE_COOKIE)=' .env

# Rebuild caches as the web user and reload PHP-FPM (+ restart worker if already running)
sudo -u nginx php artisan optimize:clear
sudo -u nginx php artisan config:cache
sudo -u nginx php artisan route:cache
sudo -u nginx php artisan view:cache
sudo systemctl reload php-fpm
```

_(On Ubuntu/Debian, replace `nginx` with `www-data` and `php-fpm` with `php8.3-fpm`.)_

### 11.2 Update Google Workspace & Microsoft Entra ID Redirect URIs

Once your domain is live on HTTPS, your exact OAuth callback URLs are:

- **Google Cloud Authorized Redirect URI:** `https://hrms.example.com/auth/sso/google/callback`
- **Microsoft Entra ID Redirect URI (Web):** `https://hrms.example.com/auth/sso/microsoft/callback`

_(Replace `hrms.example.com` with `hrms.com` or `hrms.app.example.com` as appropriate.)_

1. Paste the Google URI into **Google Cloud Console → APIs & Services → Credentials → OAuth 2.0 Client ID → Authorized redirect URIs**. Set the OAuth consent screen User Type to **Internal** to restrict sign-in strictly to your Google Workspace organization.
2. Paste the Microsoft URI into **Microsoft Entra Admin Center → Identity → Applications → App registrations → Authentication → Web Redirect URIs**. Select **Accounts in this organizational directory only (Single tenant)**.
3. Log in to your HRMS at `https://hrms.example.com/administration/settings?tab=sso`, confirm the copyable URIs match, enter your **Client ID**, **Client Secret**, and **Allowed Domain(s) / Tenant ID**, and click **Save SSO Provider & Policy**.

> **Critical Microsoft Entra Security Note:** The **Microsoft Entra Tenant ID (Directory ID)** field is **mandatory** for single-tenant M365 lockdown. Leaving `issuer_or_tenant_url` blank causes `EnterpriseSsoService::resolveMicrosoftTenant()` to fall back to `organizations`, allowing accounts from other M365 tenants to attempt sign-in unless restricted.

### 11.3 _(Only If Using Cloudflare Proxy or a GCP HTTPS Load Balancer)_ Configure Trusted Proxies

If TLS terminates upstream (Cloudflare **Orange Cloud** or a **Google Cloud HTTPS Load Balancer** forwarding HTTP to your VM), Laravel may see the incoming request as `http://` and generate `http://.../auth/sso/.../callback` redirect URIs (triggering `redirect_uri_mismatch`).

To trust upstream proxy headers (`X-Forwarded-Proto`, `X-Forwarded-For`), configure `trustProxies()` inside `bootstrap/app.php` inside `->withMiddleware(...)`:

```php
$middleware->trustProxies(at: [
    // Preferred in production: list your exact Load Balancer / proxy CIDR ranges
    // (or Cloudflare IP ranges). Use '*' only if the VM firewall strictly blocks
    // direct public access to ports 80/443 outside your proxy/load balancer.
]);
```

After updating `bootstrap/app.php`, rebuild config/route caches as `nginx` (`www-data`) and reload `php-fpm`.

---

## 12. Queue Worker (`systemd`), Scheduler (`cron`), Verification & Data Reset

### 12.1 Configure Laravel Queue Worker Service (`/etc/systemd/system/hrms-worker.service`)

Create `/etc/systemd/system/hrms-worker.service` (`User=www-data` and `Group=www-data` on Ubuntu/Debian; verify PHP binary path with `command -v php`):

```bash
sudo tee /etc/systemd/system/hrms-worker.service > /dev/null <<'EOF'
[Unit]
Description=Enterprise HRMS Laravel Queue Worker
After=network.target mariadb.service php-fpm.service

[Service]
Type=simple
User=nginx
Group=nginx
Restart=always
RestartSec=5
WorkingDirectory=/var/www/enterprise-hrms
ExecStart=/usr/bin/php /var/www/enterprise-hrms/artisan queue:work database --sleep=3 --tries=3 --max-time=3600

[Install]
WantedBy=multi-user.target
EOF

sudo systemctl daemon-reload
sudo systemctl enable --now hrms-worker.service
sudo systemctl status hrms-worker.service --no-pager
```

### 12.2 Configure Laravel Task Scheduler (`cron`)

Create `/etc/cron.d/enterprise-hrms` so scheduled tasks run every minute (`www-data` instead of `nginx` on Ubuntu/Debian):

```bash
echo "* * * * * nginx cd /var/www/enterprise-hrms && /usr/bin/php artisan schedule:run >> /dev/null 2>&1" | sudo tee /etc/cron.d/enterprise-hrms > /dev/null
sudo chmod 644 /etc/cron.d/enterprise-hrms
```

### 12.3 End-to-End Verification Checklist

```bash
cd /var/www/enterprise-hrms

# 1. Verify Laravel environment & migrations as the web user
sudo -u nginx php artisan about
sudo -u nginx php artisan migrate:status

# 2. Verify HTTP -> HTTPS 301 redirect and valid TLS certificate (NO -k flag for Let's Encrypt!)
curl -I [http://hrms.example.com](http://hrms.example.com)
curl -I [https://hrms.example.com/login](https://hrms.example.com/login)
# (For Option B self-signed LAN SSL only, use: curl -Ik https://<YOUR_SERVER_IP>/login)

# 3. Check latest Laravel logs for any errors
sudo tail -n 30 /var/www/enterprise-hrms/storage/logs/laravel.log
```

> **Testing Note:** Do **not** run `php artisan test --filter=EnterpriseSsoTest` on the production server. `composer install --no-dev` removes PHPUnit, `pdo_sqlite` is not installed by default, and running `RefreshDatabase` without strict SQLite isolation in `phpunit.xml` risks wiping a MySQL database. Run `EnterpriseSsoTest` locally (XAMPP) or in CI/staging.

Manual checks:

1. Open `https://hrms.example.com/login` in your browser and confirm the padlock icon shows a valid certificate.
2. Sign in with `admin@noorstaffing.com` / `Admin@12345!`, **immediately change the default password**, and enroll TOTP MFA at `/auth/mfa/setup`.
3. Verify **Site Settings** (`/administration/settings`), **Organization & Entities** (`/organization`), and **Employees, Docs & Banking** (`/employees`).

### 12.4 _(Optional)_ Wiping Transactional Data Safely

Confirm the custom `hrms:wipe-data` command exists in your repository version and **take a `mysqldump` backup first**:

```bash
cd /var/www/enterprise-hrms
sudo -u nginx php artisan list | grep hrms:
# Run only on staging or initial empty launch after backup:
# sudo -u nginx php artisan hrms:wipe-data --force
```

---

## 13. Continuous Git Updates, Backups & Troubleshooting

### 13.1 Standard Low-Downtime Update Procedure (AlmaLinux / Rocky Linux 9 / RHEL 9)

> **Note:** Rebuilding `public/build/` in place can briefly return 404s for older hashed JS/CSS chunks during the build window (low-downtime rather than strictly zero-downtime). Confirm `package-lock.json` is committed before using `npm ci`, and verify `npx vue-tsc --noEmit` passes locally before adding it here.

```bash
# 1. Take a pre-deploy database backup (stored securely under /root/backups)
sudo mkdir -p /root/backups
sudo chmod 700 /root/backups
mysqldump -u hrms_app -p'CHANGE_THIS_STRONG_PASSWORD' -h 127.0.0.1 --single-transaction enterprise_hrms \
  | gzip | sudo tee "/root/backups/enterprise_hrms_$(date +%F_%H%M).sql.gz" > /dev/null
sudo chmod 600 /root/backups/enterprise_hrms_*.sql.gz

# 2. Pull latest code (run using the user owning your Git credentials/deploy key)
cd /var/www/enterprise-hrms
sudo git pull origin main

# 3. Install dependencies and build frontend bundle
COMPOSER_ALLOW_SUPERUSER=1 sudo composer install --no-dev --optimize-autoloader --no-interaction
COMPOSER_ALLOW_SUPERUSER=1 sudo composer dump-autoload -o
if [ -f package-lock.json ]; then sudo npm ci; else sudo npm install; fi
sudo npm run build

# 4. Restore ownership, safe modes & execute bits (before running artisan as nginx)
sudo chown -R nginx:nginx /var/www/enterprise-hrms
sudo find /var/www/enterprise-hrms -type d -exec chmod 755 {} +
sudo find /var/www/enterprise-hrms -type f -exec chmod 644 {} +
sudo chmod +x /var/www/enterprise-hrms/artisan
for d in /var/www/enterprise-hrms/vendor/bin /var/www/enterprise-hrms/node_modules/.bin; do
  [ -d "$d" ] && sudo find "$d" -type f -exec chmod +x {} +
done
sudo chmod 640 /var/www/enterprise-hrms/.env
sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache
sudo restorecon -Rv /var/www/enterprise-hrms

# 5. Run migrations & rebuild caches as the nginx user, then restart/reload services
[ -L /var/www/enterprise-hrms/public/storage ] || sudo -u nginx php artisan storage:link
sudo -u nginx php artisan migrate --force
sudo -u nginx php artisan config:cache
sudo -u nginx php artisan route:cache
sudo -u nginx php artisan view:cache
sudo systemctl restart php-fpm hrms-worker.service
sudo systemctl reload nginx
```

_(On Ubuntu/Debian, replace `nginx` with `www-data`, omit `restorecon`, and restart `php8.3-fpm` instead of `php-fpm`.)_

### 13.2 Quick Troubleshooting Reference

- **Certbot fails with `Timeout during connect (likely firewall problem)`:** Verify TCP ports `80` and `443` are open in BOTH the OS firewall (`firewalld`/`ufw`) AND your cloud firewall (Google Cloud VPC Firewall rules). Confirm `dig +short <domain> A` matches your server's public IP and `dig +short <domain> AAAA` is empty if you aren't serving IPv6.
- **Certbot fails behind Cloudflare:** Temporarily switch the DNS record in Cloudflare from **Proxied (Orange Cloud)** to **DNS only (Gray Cloud)**, re-run `sudo certbot --nginx ...`, then switch back to **Proxied** with SSL/TLS mode set to **Full (strict)** and configure trusted proxies (Section 11.3).
- **Switching Domains Later (e.g., `hrms.example.com` → `hrms.com`):**
    1. Point the new domain's DNS `A` record to your server IP (and delete any stale `AAAA` records).
    2. Update `server_name` in `/etc/nginx/conf.d/enterprise-hrms.conf` (and configure the canonical `www` → apex redirect if using a root domain).
    3. Run `sudo certbot --nginx -d hrms.com -d www.hrms.com --redirect` (include `www` only if its DNS resolves to this server).
    4. Update `APP_URL=https://hrms.com` in `.env`, preserve `640` permissions and `nginx` ownership, then run `sudo -u nginx php artisan optimize:clear && sudo -u nginx php artisan config:cache`.
    5. Restart `php-fpm` and `hrms-worker.service`, and reload `nginx`.
    6. Update the redirect URIs in Google Cloud Console and Microsoft Entra Admin Center. Have users clear browser cookies if they hit `419 Page Expired`.
- **`502 Bad Gateway` from Nginx:** Check `sudo systemctl status php-fpm` and verify `listen.acl_users` includes `nginx` (or `listen.owner`/`listen.group` match `nginx`) in `/etc/php-fpm.d/www.conf` on RHEL/Rocky 9, or verify `/run/php/php8.3-fpm.sock` matches your installed PHP version on Ubuntu/Debian.
- **`Address family not supported by protocol` during `nginx -t`:** IPv6 is disabled on the VM kernel—remove `listen [::]:80;` and `listen [::]:443 ssl;` from your Nginx config.
- **`Permission denied` on `storage/logs/laravel.log`, `artisan`, or `vite`:** Re-apply ownership (`chown -R nginx:nginx` / `www-data:www-data`), restore `+x` on `artisan`, `vendor/bin/*`, and `node_modules/.bin/*`, and run `restorecon -Rv /var/www/enterprise-hrms` on RHEL/Rocky 9.
- **HTTP 500 on First Load (`No application encryption key has been specified`):** Ensure `APP_KEY=` exists in `.env`, run `sudo -u nginx php artisan key:generate --force`, rebuild `sudo -u nginx php artisan config:cache`, and reload `php-fpm`.
- **HTTP 500 on Session Initialization (`SessionManager->createDatabaseDriver()`):** Confirm `sudo setsebool -P httpd_can_network_connect_db 1` is active on RHEL/Rocky Linux and the `sessions` table exists in `enterprise_hrms`.
- **Migration Error `1067 Invalid default value` on MariaDB 10.5:** Add `explicit_defaults_for_timestamp = 1` under `[mysqld]` in `/etc/my.cnf.d/mariadb-server.cnf` and restart `mariadb`. **WARNING:** Run `php artisan migrate:fresh --seed --force` **ONLY on a brand-new, empty database with NO real data**—`migrate:fresh` drops every table and permanently destroys all data.
- **File Upload Error Code `6` (`UPLOAD_ERR_NO_TMP_DIR`):** Confirm `upload_tmp_dir = /var/lib/php/tmp_uploads` is set in `/etc/php.d/99-enterprise-hrms.ini`, owned by `nginx:nginx` with mode `1777` and SELinux type `httpd_sys_rw_content_t`, and `/etc/php-fpm.d/www.conf` uses `user = nginx` and `group = nginx`.
- **`419 Page Expired` or SSO `redirect_uri_mismatch`:** Verify `APP_URL=https://<YOUR_DOMAIN>` and `SESSION_SECURE_COOKIE=true` in `.env`, rebuild config cache as `nginx`, confirm trusted proxies are configured in `bootstrap/app.php` if behind Cloudflare/GCP Load Balancer, and access the app strictly over `https://`.
- **Logo or Avatars Missing After Fresh Clone or Backup Restore (`/storage/branding/...` returns 404):** `public/storage` is excluded from Git and must be linked once per environment (or rebuilt if stale after restoring a full `.zip` backup with attachments):
  - **Windows XAMPP (Git Bash):**
    ```bash
    cd /c/xampp/htdocs/enterprise-hrms && rm -rf public/storage && php artisan storage:link
    ```
    If Windows reports a symlink privilege error (`code 1314`), create a native junction instead:
    ```bash
    cmd //c 'mklink /J "C:\xampp\htdocs\enterprise-hrms\public\storage" "C:\xampp\htdocs\enterprise-hrms\storage\app\public"'
    ```
    Then restart `php artisan serve` (`Ctrl + C` -> `php artisan serve`) and hard-refresh the browser (`Ctrl + F5`).
  - **Linux Production (Rocky Linux / AlmaLinux / RHEL 9):**
    ```bash
    cd /var/www/enterprise-hrms && sudo rm -rf public/storage && sudo -u nginx php artisan storage:link && sudo chown -h nginx:nginx public/storage && sudo restorecon -Rv /var/www/enterprise-hrms/public/storage /var/www/enterprise-hrms/storage
    ```
    _(On Ubuntu/Debian, replace `nginx` with `www-data` and omit `restorecon`.)_
