# Enterprise HRMS — Complete End-to-End Linux Production Deployment Guide

This guide provides complete, end-to-end production deployment instructions for the **Enterprise HRMS** platform (**Laravel 13**, **Inertia.js with Vue 3 + TypeScript + Vite**, **MySQL/MariaDB**, and **Nginx**) across **Ubuntu LTS (22.04 / 24.04)**, **Debian (12 / 13)**, **AlmaLinux 9**, **Rocky Linux 9**, and **RHEL 9**. It covers both **public domain deployments (Let's Encrypt SSL)** and **internal LAN / VMware deployments (Self-Signed SAN SSL)** with zero hostname or IP restrictions, complete permissions/SELinux hardening, background workers, scheduler cron jobs, and operational troubleshooting.

---

## 1. System Specifications & Laravel 13 + Inertia.js Directory Layout

- **Application Root:** `/var/www/enterprise-hrms`
- **Public Web Document Root:** `/var/www/enterprise-hrms/public`
- **Application Architecture (`App\` PSR-4 mapped to `app/`):**
    - `app/Http/Controllers/` — Thin HTTP request controllers, Inertia render responses, request validation & RBAC authorization (`Administration/`, `Employees/`, `LeaveAttendance/`, `Organization/`, `Payroll/`, `Recruitment/`, `Reports/`, `TalentExpenses/`, `DashboardController`, `EssController`, `MfaController`, `Auth/`)
    - `app/Http/Middleware/` — Inertia shared props (`HandleInertiaRequests`), authentication, RBAC/entity scope checks, MFA enforcement & security headers
    - `app/Models/` — Eloquent domain models (`User`, `Role`, `Permission`, `Person`, `Employment`, `Assignment`, `Document`, `DocumentVersion`, `LeaveRequest`, `LeaveBalance`, `LeavePolicy`, `Holiday`, `PayrollRun`, `Payslip`, `CustomFieldDefinition`, `Workflow`, `WorkflowInstance`, `SystemSetting`, `AuditLog`)
    - `app/Services/` — Domain engines & repositories (`ScopeService`, `DocumentManagementService`, `LeaveEngineService`, `PayrollEngineService`, `WorkflowEngineService`, `AuditService`, `ReportBuilderService`)
    - `app/Console/Commands/` — Custom Artisan CLI tools including `WipeTransactionalDataCommand` (`php artisan hrms:wipe-data --force`)
    - `resources/js/` — Decoupled Inertia.js Vue 3 + TypeScript frontend (`Layouts/AppLayout.vue`, `Pages/Dashboard/`, `Pages/Ess/`, `Pages/Approvals/`, `Pages/Organization/`, `Pages/Employees/`, `Pages/LeaveAttendance/`, `Pages/Payroll/`, `Pages/Recruitment/`, `Pages/TalentExpenses/`, `Pages/Reports/`, `Pages/Administration/`, `Pages/Auth/`)
    - `routes/` — Declarative web and auth route files (`web.php`, `auth.php`)
    - `database/migrations/` — Versioned Laravel schema migrations (`2026_01_01_000001` onward) tracked via `php artisan migrate`
    - `storage/` — Application logs, sessions, file cache, compiled Blade views, profile avatars (`storage/app/avatars`), and encrypted/private employee documents (`storage/app/private/documents`)
- **Web Server:** Nginx + PHP-FPM
- **PHP Runtime:** PHP 8.3 or 8.4 (`>=8.3` required by `composer.json`)
- **Node.js Runtime:** Node.js 20 LTS+ & NPM (for `vue-tsc` type checking and `vite build`)
- **Database Engine:** MariaDB 10.5+ (with `explicit_defaults_for_timestamp = 1`) / MariaDB 10.11+ or MySQL 8.0+
- **Required PHP Extensions:** `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `tokenizer`, `xml`, `zip`

---

## 2. Server Preparation & Package Installation

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

```bash
# 1. Update OS packages and enable EPEL + Remi repositories
sudo dnf update -y
sudo dnf install -y epel-release
sudo dnf install -y https://rpms.remirepo.net/enterprise/remi-release-9.rpm
sudo dnf module reset php -y
sudo dnf module enable php:remi-8.3 -y

# 2. Install Nginx, MariaDB, CLI tools (including unzip, acl & openssl), SELinux tools, and PHP 8.3 FPM/extensions
sudo dnf install -y nginx mariadb-server mariadb git unzip zip tar curl openssl acl policycoreutils-python-utils
sudo dnf install -y php-fpm php-cli php-mysqlnd php-pdo php-mbstring php-xml \
                    php-gd php-zip php-intl php-bcmath php-curl php-opcache php-json

# 3. Install Node.js 20 LTS (required to compile Vue 3 + TypeScript frontend assets)
curl -fsSL https://rpm.nodesource.com/setup_20.x | sudo -E bash -
sudo dnf install -y nodejs

# 4. Verify PHP CLI version, loaded PHP extensions, Node.js, and NPM
php -v
php -m
node -v
npm -v

# 5. Start and enable MariaDB, PHP-FPM, Nginx, and Cron on boot
sudo systemctl enable --now mariadb php-fpm nginx crond
```

### Option B: Ubuntu LTS (22.04 / 24.04) & Debian

```bash
# 1. Update package index and add Ondrej PHP PPA (ensures PHP 8.3/8.4 availability)
sudo apt update && sudo apt upgrade -y
sudo apt install -y software-properties-common curl git unzip zip tar openssl acl ca-certificates lsb-release apt-transport-https
sudo add-apt-repository ppa:ondrej/php -y || true
sudo apt update

# 2. Install Nginx, MariaDB, PHP 8.3 FPM, and all required PHP extensions
sudo apt install -y nginx mariadb-server mariadb-client
sudo apt install -y php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml \
                    php8.3-gd php8.3-zip php8.3-intl php8.3-bcmath php8.3-curl php8.3-opcache

# 3. Install Node.js 20 LTS (required to compile Vue 3 + TypeScript frontend assets)
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs

# 4. Verify PHP CLI version, loaded PHP extensions, Node.js, and NPM
php -v
php -m
node -v
npm -v

# 5. Start and enable MariaDB, PHP-FPM, Nginx, and Cron on boot
sudo systemctl enable --now mariadb php8.3-fpm nginx cron
```

---

## 3. Installing Composer Globally

Install Composer on both RHEL-family and Ubuntu/Debian servers so PHP dependencies and PSR-4 autoloading (`App\ -> app/`) are installed cleanly:

```bash
cd /tmp
curl -sS https://getcomposer.org/installer -o composer-setup.php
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

> **Password Note:** Always wrap passwords containing `$` or special characters in **single quotes** (`'...'`) both in Bash commands and inside `.env` so the shell and Laravel's `.env` parser do not expand `$$` as a process ID or variable.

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

# Verify database and dedicated user login (keep single quotes around password)
mysql -u hrms_app -p'CHANGE_THIS_STRONG_PASSWORD' -h 127.0.0.1 -e "SELECT DATABASE(), USER(), VERSION();"
```

### 4.3 _(Optional)_ Enable Remote Database Login from External Hosts

Skip this section if the database should only accept local connections from `127.0.0.1` (recommended). Run this standalone block **only** if you need to connect remotely from an external DB client (such as DBeaver/TablePlus) or an external app node:

```bash
sudo mysql <<'SQL'
CREATE USER IF NOT EXISTS 'hrms_app'@'%' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
ALTER USER 'hrms_app'@'%' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
GRANT ALL PRIVILEGES ON `enterprise_hrms`.* TO 'hrms_app'@'%';
FLUSH PRIVILEGES;
SQL

# Bind MariaDB to all network interfaces (0.0.0.0) and open port 3306 in firewalld
if [ -f /etc/my.cnf.d/mariadb-server.cnf ]; then
  sudo sed -i 's/^bind-address.*/bind-address = 0.0.0.0/' /etc/my.cnf.d/mariadb-server.cnf
  grep -q '^bind-address' /etc/my.cnf.d/mariadb-server.cnf || echo -e "\n[mysqld]\nbind-address = 0.0.0.0" | sudo tee -a /etc/my.cnf.d/mariadb-server.cnf
  sudo systemctl restart mariadb
  sudo firewall-cmd --permanent --add-service=mysql
  sudo firewall-cmd --reload
fi

# Verify '%' host entry and listening socket (0.0.0.0:3306)
sudo mysql -e "SELECT user, host FROM mysql.user WHERE user = 'hrms_app';"
ss -tulpn | grep 3306
```

---

## 5. Application Deployment, Composer, `.env`, Vite Build & Schema Migrations

### 5.1 Deploy via Git (Recommended) or Release Archive

#### Option A: Clone from Git Repository (SSH or HTTPS)

If cloning a private GitHub repository over SSH, generate a server deploy key first:

```bash
# 1. Generate SSH key (press Enter 3 times for default path and empty passphrase) & register it
ssh-keygen -t ed25519 -C "deploy@enterprise-hrms"
eval "$(ssh-agent -s)"
ssh-add ~/.ssh/id_ed25519
cat ~/.ssh/id_ed25519.pub
# -> Copy the printed ssh-ed25519 public key into GitHub -> Settings -> SSH and GPG keys -> New SSH key
# -> Test authentication: ssh -T git@github.com
```

Clone the repository into `/var/www/enterprise-hrms` (**do not** put `>` between the repository URL and `/var/www/enterprise-hrms`):

```bash
sudo mkdir -p /var/www/enterprise-hrms
sudo git clone <YOUR_GIT_REPOSITORY_URL> /var/www/enterprise-hrms
sudo git config --global --add safe.directory /var/www/enterprise-hrms
cd /var/www/enterprise-hrms

# Verify project structure (must list composer.json, package.json, app, public, routes, .env.example)
ls -la /var/www/enterprise-hrms
```

#### Option B: Extract Release ZIP Archive

Upload `enterprise-hrms-main.zip` into `/var/www/enterprise-hrms/`, extract it, and move all files—**including hidden dotfiles like `.env.example` and `.htaccess`**—directly into `/var/www/enterprise-hrms/`:

```bash
sudo mkdir -p /var/www/enterprise-hrms
cd /var/www/enterprise-hrms

unzip enterprise-hrms-main.zip
shopt -s dotglob
mv enterprise-hrms-main/* .
shopt -u dotglob
rmdir enterprise-hrms-main
rm -f enterprise-hrms-main.zip

# Verify project structure
ls -la /var/www/enterprise-hrms
```

### 5.2 Install PHP & Node Dependencies and Build Production Frontend Assets

> **Order Matters:** Install Composer dependencies (`vendor/autoload.php`) **before** running any `php artisan` command—running `php artisan` before `composer install` fails with `Failed opening required '.../vendor/autoload.php'`.

```bash
cd /var/www/enterprise-hrms

# 1. Install production PHP dependencies & rebuild optimized PSR-4 autoload classmap ("App\\" => "app/")
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction
COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload -o

# 2. Install Node packages, run TypeScript check, and compile production Vite bundle into public/build/
npm ci
npx vue-tsc --noEmit
npm run build

# Verify compiled Vite manifest and vendor autoloader
ls -la /var/www/enterprise-hrms/vendor/autoload.php
ls -la /var/www/enterprise-hrms/public/build/manifest.json
```

### 5.3 Configure `.env` & Generate `APP_KEY`

Create `.env`, ensure `APP_KEY=` is present before running `key:generate`, and configure your production URL and database credentials:

```bash
cd /var/www/enterprise-hrms
cp .env.example .env

# Ensure APP_KEY= exists in .env, then generate a cryptographically secure 32-byte key
grep -q '^APP_KEY=' .env || sed -i '1i APP_KEY=' .env
php artisan key:generate --force

# Verification: Confirm APP_KEY starts with base64:
grep ^APP_KEY= .env

# Edit .env with your server IP/domain and DB password
nano .env
```

Set your environment variables inside `/var/www/enterprise-hrms/.env`. Include `https://` in `APP_URL` (for example, `https://192.168.68.132` for LAN/VMware deployments or `https://hrms.yourdomain.com` for public domains—do **not** append `/public`), and wrap `DB_PASSWORD` in single quotes if it contains `$`:

```env
APP_NAME="Enterprise HRMS"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR_SERVER_IP_OR_DOMAIN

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

### 5.4 Run Database Migrations, Seed Master Data & Cache Configuration

Now that `.env`, `APP_KEY`, `vendor/`, and `public/build/` are ready, apply all migrations, seed initial reference data + default admin user (`admin@noorstaffing.com` / `Admin@12345!`), and build production caches:

```bash
cd /var/www/enterprise-hrms

# 1. Apply all database migrations and seed initial master data & admin account
php artisan migrate --seed --force

# 2. Verify all migrations show [1] Ran
php artisan migrate:status

# 3. Cache configuration, routes, and views
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 6. Web Server Ownership, PHP-FPM Alignment, Permissions & SELinux

Set proper ownership and permissions so Nginx and PHP-FPM can read application code and write to storage, cache, database sessions, and upload directories:

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (`nginx` user + PHP-FPM pool alignment + SELinux)

> **Critical:** On AlmaLinux 9 / Rocky Linux 9 / RHEL 9:
>
> 1. `/etc/php-fpm.d/www.conf` defaults to `user = apache` and `group = apache`—both must be switched to `nginx`.
> 2. SELinux blocks PHP-FPM from connecting to MariaDB over `127.0.0.1:3306` unless `httpd_can_network_connect_db` is enabled.
> 3. Note that `semanage fcontext` and `setsebool -P` compile the binary SELinux policy and typically take **30–90 seconds** to finish—do **not** interrupt them with `Ctrl + C`.

```bash
# 1. Align PHP-FPM pool user & group to nginx (matches Nginx worker user)
sudo sed -i 's/^user = apache/user = nginx/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^group = apache/group = nginx/' /etc/php-fpm.d/www.conf
grep -E '^(user|group)\s*=' /etc/php-fpm.d/www.conf

# 2. Create dedicated PHP temporary upload directory
sudo mkdir -p /var/lib/php/tmp_uploads
sudo chmod 1777 /var/lib/php/tmp_uploads

# 3. Set ownership on application files, storage symlink, and PHP runtime/cache directories
sudo chown -R nginx:nginx /var/www/enterprise-hrms /var/lib/php/tmp_uploads /var/lib/php/session /var/lib/php/wsdlcache /var/lib/php/opcache
sudo chown -h nginx:nginx /var/www/enterprise-hrms/public/storage
sudo chmod -R 755 /var/www/enterprise-hrms
sudo find /var/www/enterprise-hrms -type f -exec chmod 644 {} \;
sudo chmod 640 /var/www/enterprise-hrms/.env
sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache

# 4. Register persistent SELinux file contexts (use -a on first setup, -m if already defined)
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

# 5. Allow PHP-FPM outbound DB (127.0.0.1:3306), SMTP, and OAuth connections
sudo setsebool -P httpd_can_network_connect 1
sudo setsebool -P httpd_can_network_connect_db 1
sudo setsebool -P httpd_can_sendmail 1
```

### Option B: Ubuntu LTS (22.04 / 24.04) & Debian (`www-data` user)

```bash
sudo chown -R www-data:www-data /var/www/enterprise-hrms
sudo chown -h www-data:www-data /var/www/enterprise-hrms/public/storage
sudo chmod -R 755 /var/www/enterprise-hrms
sudo find /var/www/enterprise-hrms -type f -exec chmod 644 {} \;
sudo chmod 640 /var/www/enterprise-hrms/.env
sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache
```

---

## 7. PHP Configuration & Running the PHP Server

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

```bash
# 1. Back up /etc/php.ini
sudo cp /etc/php.ini /etc/php.ini.bak

# 2. Apply PHP runtime & 64M/70M upload settings cleanly via /etc/php.d/99-enterprise-hrms.ini
sudo tee /etc/php.d/99-enterprise-hrms.ini > /dev/null <<'EOF'
upload_tmp_dir = /var/lib/php/tmp_uploads
upload_max_filesize = 64M
post_max_size = 70M
memory_limit = 256M
max_execution_time = 120
date.timezone = UTC
EOF

# 3. Restart PHP-FPM and Nginx
sudo systemctl restart php-fpm nginx
sudo systemctl status php-fpm --no-pager
```

### Option B: Ubuntu LTS (22.04 / 24.04) & Debian

```bash
# 1. Back up /etc/php/8.3/fpm/php.ini and create clean override in conf.d
sudo cp /etc/php/8.3/fpm/php.ini /etc/php/8.3/fpm/php.ini.bak

sudo tee /etc/php/8.3/fpm/conf.d/99-enterprise-hrms.ini > /dev/null <<'EOF'
upload_max_filesize = 64M
post_max_size = 70M
memory_limit = 256M
max_execution_time = 120
date.timezone = UTC
EOF

sudo ln -sf /etc/php/8.3/fpm/conf.d/99-enterprise-hrms.ini /etc/php/8.3/cli/conf.d/99-enterprise-hrms.ini

# 2. Restart PHP-FPM and Nginx
sudo systemctl restart php8.3-fpm nginx
sudo systemctl status php8.3-fpm --no-pager
```

---

## 8. HTTPS, Secure Cookies & OAuth SSO Configuration

Because `.env` enables `SESSION_SECURE_COOKIE=true`, browsers require `https://` to send and persist encrypted session and CSRF cookies across logins, Inertia form requests, and MFA verification.

### Option A: Universal Self-Signed SSL Certificate (LAN / VMware / Internal IP)

Replace `<YOUR_SERVER_IP>` below with your server's actual IP address (check via `hostname -I`):

```bash
sudo mkdir -p /etc/nginx/ssl

sudo openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
  -keyout /etc/nginx/ssl/enterprise_hrms.key \
  -out /etc/nginx/ssl/enterprise_hrms.crt \
  -subj "/CN=enterprise-hrms-server" \
  -addext "subjectAltName=IP:<YOUR_SERVER_IP>"

sudo chmod 600 /etc/nginx/ssl/enterprise_hrms.key
```

### Option B: Public Domain SSL Certificate via Let's Encrypt (Certbot — Required for Google & Microsoft SSO)

Run after configuring Nginx in Section 9 _(Google Cloud Console and Microsoft Entra ID require a public HTTPS domain for OAuth callback URIs)_:

```bash
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9
sudo dnf install -y certbot python3-certbot-nginx
sudo certbot --nginx -d hrms.yourdomain.com --non-interactive --agree-tos -m admin@yourdomain.com --redirect

# Ubuntu LTS / Debian
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d hrms.yourdomain.com --non-interactive --agree-tos -m admin@yourdomain.com --redirect
```

---

## 9. Universal Nginx Virtual Host Configuration

### 9.1 Disable Stock Default Server Block (AlmaLinux 9 / Rocky Linux 9 / RHEL 9)

On RHEL 9 / Rocky Linux 9, `/etc/nginx/nginx.conf` includes a default `server { listen 80 default_server; ... }` block that conflicts with custom `default_server` configs. Comment out or remove that default `server { ... }` block inside `/etc/nginx/nginx.conf` before creating `enterprise-hrms.conf`.

### 9.2 Create Virtual Host File

Create `/etc/nginx/conf.d/enterprise-hrms.conf` (RHEL 9 / AlmaLinux 9 / Rocky Linux 9) or `/etc/nginx/sites-available/enterprise-hrms` (Ubuntu / Debian):

```nginx
# Redirect all plain HTTP traffic to HTTPS
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name _;
    return 301 https://$host$request_uri;
}

# Universal HTTPS Virtual Host (accepts any IP or Domain)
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

    # Security Headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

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
        fastcgi_param HTTPS on;

        # RHEL 9 / AlmaLinux 9 / Rocky 9 socket:
        fastcgi_pass unix:/run/php-fpm/www.sock;

        # On Ubuntu 22.04 / 24.04 / Debian, comment out the line above and uncomment below:
        # fastcgi_pass unix:/run/php/php8.3-fpm.sock;

        fastcgi_read_timeout 120s;
    }

    # Deny direct web access to hidden files, .env, vendor, and storage
    location ~ /\.(?!well-known).* {
        deny all;
    }

    location ~* ^/(app|bootstrap|config|database|resources|routes|tests|vendor)/ {
        deny all;
        return 404;
    }
}
```

### 9.3 Enable Virtual Host, Open Firewall Ports & Reload Nginx

```bash
# Ubuntu / Debian only: symlink sites-available -> sites-enabled
# sudo ln -sf /etc/nginx/sites-available/enterprise-hrms /etc/nginx/sites-enabled/enterprise-hrms
# sudo rm -f /etc/nginx/sites-enabled/default

# Open HTTP & HTTPS Firewall Ports
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (firewalld):
sudo firewall-cmd --permanent --add-service=http
sudo firewall-cmd --permanent --add-service=https
sudo firewall-cmd --reload

# Ubuntu LTS / Debian (UFW):
# sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw --force enable

# Test Nginx syntax and reload server
sudo nginx -t && sudo systemctl reload nginx
```

---

## 10. Queue Worker (`systemd`), Scheduler (`cron`), Verification & Clean Data Reset

### 10.1 Configure Laravel Queue Worker Service (`/etc/systemd/system/hrms-worker.service`)

Create `/etc/systemd/system/hrms-worker.service` (`User=www-data` and `Group=www-data` on Ubuntu/Debian):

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

### 10.2 Configure Laravel Task Scheduler (`cron`)

Create `/etc/cron.d/enterprise-hrms` so scheduled tasks run every minute (`www-data` instead of `nginx` on Ubuntu/Debian):

```bash
echo "* * * * * nginx cd /var/www/enterprise-hrms && /usr/bin/php artisan schedule:run >> /dev/null 2>&1" | sudo tee /etc/cron.d/enterprise-hrms > /dev/null
sudo chmod 644 /etc/cron.d/enterprise-hrms
```

### 10.3 End-to-End Verification & First-Login Checklist

1. Run CLI health checks to verify `APP_KEY`, storage link, migrations, and HTTPS `200 OK` response:

```bash
cd /var/www/enterprise-hrms
php artisan about
php artisan migrate:status
curl -Ik [https://127.0.0.1/login](https://127.0.0.1/login)
tail -n 20 /var/www/enterprise-hrms/storage/logs/laravel.log
```

2. Open `https://<YOUR_SERVER_IP_OR_DOMAIN>/login` in your browser (if using Self-Signed SSL, click **Advanced → Proceed**), sign in with `admin@noorstaffing.com` / `Admin@12345!`, immediately change the default password, and enroll TOTP MFA at `/auth/mfa/setup`.
3. Configure **Site Settings** (`/administration/settings`), **Organization & Entities** (`/organization`), **Leave & Attendance** (`/leave-attendance`), and **Employees, Docs & Banking** (`/employees`).
4. **VMware / Virtual Machine Power-On Note:** Because `mariadb`, `php-fpm`, `nginx`, `crond`, and `hrms-worker.service` are enabled in `systemd`, they start automatically whenever the VM boots. If VMware DHCP assigns a new IP address after a shutdown, check `hostname -I`, update `APP_URL` in `.env` if needed, and run `php artisan config:cache`.

### 10.4 Wiping Transactional Data Safely (Preserving Settings, Logins, RBAC & Lookup Tables)

```bash
cd /var/www/enterprise-hrms
php artisan hrms:wipe-data --force
```

---

## 11. Continuous Git Updates & Production Troubleshooting

### 11.1 Standard Zero-Downtime Update Command (AlmaLinux / Rocky Linux 9 / RHEL 9)

```bash
cd /var/www/enterprise-hrms && git pull origin main && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload -o && npm ci && npx vue-tsc --noEmit && npm run build && php artisan migrate --force && php artisan config:cache && php artisan route:cache && php artisan view:cache && sudo chown -R nginx:nginx /var/www/enterprise-hrms && sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache && sudo restorecon -Rv /var/www/enterprise-hrms && sudo systemctl restart php-fpm hrms-worker.service && sudo systemctl reload nginx
```

_(On Ubuntu/Debian, replace `nginx:nginx` with `www-data:www-data`, omit `restorecon`, and restart `php8.3-fpm` instead of `php-fpm`.)_

### 11.2 Quick Troubleshooting Reference

- **HTTP 500 on First Load (`No application encryption key has been specified`):** Ensure `APP_KEY=` exists in `.env` (`grep -q '^APP_KEY=' .env || sed -i '1i APP_KEY=' .env`), run `php artisan key:generate --force`, then rebuild `php artisan config:cache` and restart `php-fpm`.
- **HTTP 500 on Session Initialization (`SessionManager->createDatabaseDriver()`):** Confirm `sudo setsebool -P httpd_can_network_connect_db 1` is active on RHEL/Rocky Linux and the `sessions` table exists in `enterprise_hrms`.
- **Migration Error `1067 Invalid default value` on MariaDB 10.5:** Add `explicit_defaults_for_timestamp = 1` under `[mysqld]` in `/etc/my.cnf.d/mariadb-server.cnf`, restart `mariadb`, and re-run `php artisan migrate:fresh --seed --force`.
- **File Upload Error Code `6` (`UPLOAD_ERR_NO_TMP_DIR`):** Confirm `upload_tmp_dir = /var/lib/php/tmp_uploads` is set in `/etc/php.d/99-enterprise-hrms.ini`, `/var/lib/php/tmp_uploads` is owned by `nginx:nginx` with mode `1777` and SELinux type `httpd_sys_rw_content_t`, and `/etc/php-fpm.d/www.conf` uses `user = nginx` and `group = nginx`.
- **419 Page Expired / Session Cookie Issues:** Verify `APP_URL=https://<YOUR_SERVER_IP_OR_DOMAIN>` and `SESSION_SECURE_COOKIE=true` are set in `.env`, run `php artisan config:cache`, and access the app via `https://`.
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
