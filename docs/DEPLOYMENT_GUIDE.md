# Enterprise HRMS — Complete End-to-End Linux Production Deployment Guide

This guide provides complete, end-to-end production deployment instructions for the **Enterprise HRMS** platform (**Laravel 13**, **Inertia.js with Vue 3 + TypeScript + Vite**, **MySQL/MariaDB**, and **Nginx**) across **Ubuntu LTS (22.04 / 24.04)**, **Debian (12 / 13)**, **AlmaLinux 9**, **Rocky Linux 9**, and **RHEL 9**. It covers both **public domain deployments (Let's Encrypt SSL)** and **internal LAN / IP deployments (Self-Signed SAN SSL)** with zero hostname or IP restrictions, complete permissions/SELinux hardening, background workers, scheduler cron jobs, and operational troubleshooting.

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
- **Web Server:** Nginx + PHP-FPM (or `php artisan serve` for quick staging verification)
- **PHP Runtime:** PHP 8.3 or 8.4 (`>=8.3` required by `composer.json`)
- **Node.js Runtime:** Node.js 20 LTS+ & NPM (for `vue-tsc` type checking and `vite build`)
- **Database Engine:** MariaDB 10.11+ or MySQL 8.0+
- **Required PHP Extensions:** `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `tokenizer`, `xml`, `zip`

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

# 2. Install Nginx, MariaDB, CLI tools (including unzip, acl & openssl), SELinux tools, and PHP 8.3 FPM/extensions
sudo dnf install -y nginx mariadb-server mariadb git unzip zip tar curl openssl acl policycoreutils-python-utils
sudo dnf install -y php-fpm php-cli php-mysqlnd php-pdo php-mbstring php-xml \
                    php-gd php-zip php-intl php-bcmath php-curl php-opcache php-json

# 3. Install Node.js 20 LTS (required to compile Vue 3 + TypeScript frontend assets)
curl -fsSL [https://rpm.nodesource.com/setup_20.x](https://rpm.nodesource.com/setup_20.x) | sudo -E bash -
sudo dnf install -y nodejs

# 4. Verify PHP CLI version, loaded PHP extensions, Node.js, and NPM
php -v
php -m
node -v
npm -v

# 5. Start and enable MariaDB, PHP-FPM, and Nginx
sudo systemctl enable --now mariadb
sudo systemctl enable --now php-fpm
sudo systemctl enable --now nginx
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
curl -fsSL [https://deb.nodesource.com/setup_20.x](https://deb.nodesource.com/setup_20.x) | sudo -E bash -
sudo apt install -y nodejs

# 4. Verify PHP CLI version, loaded PHP extensions, Node.js, and NPM
php -v
php -m
node -v
npm -v

# 5. Start and enable MariaDB, PHP-FPM, and Nginx
sudo systemctl enable --now mariadb
sudo systemctl enable --now php8.3-fpm
sudo systemctl enable --now nginx
```

---

## 3. Installing Composer Globally

Install Composer on both RHEL-family and Ubuntu/Debian servers so PHP dependencies and PSR-4 autoloading (`App\ -> app/`) are installed cleanly:

```bash
cd /tmp
curl -sS [https://getcomposer.org/installer](https://getcomposer.org/installer) -o composer-setup.php
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f composer-setup.php

# Verify Composer installation
composer --version
```

---

## 4. Database Setup

### 4.1 Secure MariaDB / MySQL

```bash
sudo mysql_secure_installation
```

### 4.2 Create Production Database & Dedicated App User

Replace `CHANGE_THIS_STRONG_PASSWORD` with a strong database password before running:

```bash
sudo mysql <<'SQL'
CREATE DATABASE IF NOT EXISTS `enterprise_hrms`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'hrms_app'@'127.0.0.1' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
CREATE USER IF NOT EXISTS 'hrms_app'@'localhost' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
GRANT ALL PRIVILEGES ON `enterprise_hrms`.* TO 'hrms_app'@'127.0.0.1';
GRANT ALL PRIVILEGES ON `enterprise_hrms`.* TO 'hrms_app'@'localhost';
FLUSH PRIVILEGES;
SQL

# Verify database and dedicated user login
mysql -u hrms_app -p'CHANGE_THIS_STRONG_PASSWORD' -h 127.0.0.1 -e "SELECT DATABASE(), VERSION();"
```

---

## 5. Application Deployment, `.env`, Composer, Vite Build & Schema Migrations

### 5.1 Deploy via Git (Recommended) or Release Archive

#### Option A: Clone from Git Repository

```bash
sudo mkdir -p /var/www/enterprise-hrms
sudo git clone <YOUR_GIT_REPOSITORY_URL> /var/www/enterprise-hrms
sudo git config --global --add safe.directory /var/www/enterprise-hrms
cd /var/www/enterprise-hrms

# Verify project structure
ls -la /var/www/enterprise-hrms
```

#### Option B: Extract Release ZIP Archive

Upload `enterprise-hrms-main.zip` into `/var/www/enterprise-hrms/`, extract it, and move all files—**including hidden dotfiles like `.env.example` and `.htaccess`**—directly into `/var/www/enterprise-hrms/`:

```bash
sudo mkdir -p /var/www/enterprise-hrms
cd /var/www/enterprise-hrms

# 1. Extract the archive
unzip enterprise-hrms-main.zip

# Verification: Confirm you see the extracted folder alongside the .zip
ls -la

# 2. Move all files (including hidden dotfiles via dotglob) directly into /var/www/enterprise-hrms/
shopt -s dotglob
mv enterprise-hrms-main/* .
shopt -u dotglob

# 3. Clean up the empty extracted subfolder and archive file
rmdir enterprise-hrms-main
rm -f enterprise-hrms-main.zip

# Verification: Confirm composer.json, package.json, public, app, resources, routes, and .env.example exist
ls -la /var/www/enterprise-hrms
```

### 5.2 Configure `.env` (Universal IP or Domain)

```bash
cd /var/www/enterprise-hrms
cp .env.example .env
php artisan key:generate --force
nano .env
```

Set your environment variables inside `/var/www/enterprise-hrms/.env`. Set `APP_URL` to match the exact URL/IP users access in their browser (for example, `https://<YOUR_SERVER_IP>` for LAN deployments or `https://hrms.yourdomain.com` for public domains—do **not** append `/public` when Nginx's `root` points to `/var/www/enterprise-hrms/public`):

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
DB_PASSWORD=CHANGE_THIS_STRONG_PASSWORD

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

### 5.3 Install PHP & Node Dependencies, Build Frontend & Optimize Autoloader

Run these commands inside `/var/www/enterprise-hrms`:

```bash
cd /var/www/enterprise-hrms

# 1. Install production PHP dependencies & rebuild optimized PSR-4 autoload classmap ("App\\" => "app/")
composer install --no-dev --optimize-autoloader --no-interaction
composer dump-autoload -o

# 2. Install Node packages, run TypeScript check, and compile production Vite bundle into public/build/
npm ci
npx vue-tsc --noEmit
npm run build

# Verify compiled Vite manifest and installed PHP packages
ls -la /var/www/enterprise-hrms/public/build/manifest.json
composer show
```

Ensure required writable runtime directories exist for avatars, encrypted private employee documents, caches, sessions, and logs:

```bash
mkdir -p /var/www/enterprise-hrms/storage/app/avatars
mkdir -p /var/www/enterprise-hrms/storage/app/private/documents
mkdir -p /var/www/enterprise-hrms/storage/framework/cache
mkdir -p /var/www/enterprise-hrms/storage/framework/sessions
mkdir -p /var/www/enterprise-hrms/storage/framework/views
mkdir -p /var/www/enterprise-hrms/storage/logs
mkdir -p /var/www/enterprise-hrms/bootstrap/cache
```

### 5.4 Run Database Migrations & Cache Configuration

Now that `.env`, `vendor/`, and `public/build/` are configured, apply all versioned Laravel migrations and build production caches:

```bash
cd /var/www/enterprise-hrms

# 1. Apply all database migrations (safe & idempotent)
php artisan migrate --force

# 2. Verify migration status
php artisan migrate:status

# 3. Cache configuration, routes, and views
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 6. Web Server Ownership, PHP-FPM Alignment, Permissions & SELinux

Set proper ownership and permissions so your web server and PHP-FPM user can read application code and write to storage, cache, and upload directories:

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (`nginx` user + PHP-FPM pool alignment + SELinux)

> **Critical:** On AlmaLinux 9 / RHEL 9, `/etc/php-fpm.d/www.conf` defaults to `user = apache` and `group = apache`. Both Nginx and PHP-FPM must run as `nginx`, and PHP requires a dedicated writable `upload_tmp_dir` with the `httpd_sys_rw_content_t` SELinux label—otherwise profile photo, CSV import, and employee document uploads fail with **File upload error code: 6 (`UPLOAD_ERR_NO_TMP_DIR`)** or permission errors on `storage/`.

```bash
# 1. Align PHP-FPM pool user & group to nginx (matches Nginx worker user)
sudo sed -i 's/^user = apache/user = nginx/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^group = apache/group = nginx/' /etc/php-fpm.d/www.conf
grep -E '^(user|group)\s*=' /etc/php-fpm.d/www.conf

# 2. Create dedicated PHP temporary upload directory
sudo mkdir -p /var/lib/php/tmp_uploads
sudo chmod 1777 /var/lib/php/tmp_uploads

# 3. Set ownership on application files and PHP runtime/cache directories
sudo chown -R nginx:nginx /var/www/enterprise-hrms /var/lib/php/tmp_uploads /var/lib/php/session /var/lib/php/wsdlcache /var/lib/php/opcache
sudo chmod -R 755 /var/www/enterprise-hrms
sudo find /var/www/enterprise-hrms -type f -exec chmod 644 {} \;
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

# 5. Allow PHP-FPM outbound SMTP, OAuth, and DB connections
sudo setsebool -P httpd_can_network_connect 1
sudo setsebool -P httpd_can_sendmail 1
```

### Option B: Ubuntu LTS (22.04 / 24.04) & Debian (`www-data` user)

```bash
sudo chown -R www-data:www-data /var/www/enterprise-hrms
sudo chmod -R 755 /var/www/enterprise-hrms
sudo find /var/www/enterprise-hrms -type f -exec chmod 644 {} \;
sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache
```

---

## 7. PHP Configuration & Running the PHP Server

### 7.1 Production Mode (Clean `php.d` / `conf.d` Override + PHP-FPM Service)

In production, PHP runs as the managed **PHP-FPM daemon** behind Nginx. Instead of manually editing lines inside `php.ini`, back up `php.ini` and drop a dedicated `.ini` override file so each directive is cleanly parsed on its own line (`64M` / `70M` upload limits so employee documents, profile photos, CSV imports, and backups process cleanly):

#### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

1. **Back up `/etc/php.ini` first:**

    ```bash
    sudo cp /etc/php.ini /etc/php.ini.bak

    # Verification: Confirm /etc/php.ini.bak exists
    ls -la /etc/php.ini*
    ```

2. **Apply the PHP runtime & upload settings cleanly via `/etc/php.d/99-enterprise-hrms.ini`:**

    ```bash
    sudo tee /etc/php.d/99-enterprise-hrms.ini > /dev/null <<'EOF'
    upload_tmp_dir = /var/lib/php/tmp_uploads
    upload_max_filesize = 64M
    post_max_size = 70M
    memory_limit = 256M
    max_execution_time = 120
    date.timezone = UTC
    EOF

    # Verification: Confirm all settings appear on separate lines
    cat /etc/php.d/99-enterprise-hrms.ini
    ```

3. **Restart PHP-FPM and Nginx** (PHP-FPM caches `php.ini` and pool settings in memory until restarted):

    ```bash
    sudo systemctl enable --now php-fpm
    sudo systemctl restart php-fpm
    sudo systemctl restart nginx
    sudo systemctl status php-fpm
    ```

#### Option B: Ubuntu LTS (22.04 / 24.04) & Debian

1. **Back up `/etc/php/8.3/fpm/php.ini` and create a clean override in `conf.d`:**

    ```bash
    sudo cp /etc/php/8.3/fpm/php.ini /etc/php/8.3/fpm/php.ini.bak

    sudo tee /etc/php/8.3/fpm/conf.d/99-enterprise-hrms.ini > /dev/null <<'EOF'
    upload_max_filesize = 64M
    post_max_size = 70M
    memory_limit = 256M
    max_execution_time = 120
    date.timezone = UTC
    EOF

    # Link the same override for PHP CLI & Artisan commands
    sudo ln -sf /etc/php/8.3/fpm/conf.d/99-enterprise-hrms.ini /etc/php/8.3/cli/conf.d/99-enterprise-hrms.ini

    # Verification: Confirm all settings appear on separate lines
    cat /etc/php/8.3/fpm/conf.d/99-enterprise-hrms.ini
    ```

2. **Restart PHP-FPM and Nginx:**

    ```bash
    sudo systemctl enable --now php8.3-fpm
    sudo systemctl restart php8.3-fpm
    sudo systemctl restart nginx
    sudo systemctl status php8.3-fpm
    ```

### 7.2 Quick CLI / Staging Verification Server (`php artisan serve`)

To verify the application directly from the terminal before configuring Nginx or SSL (do **not** use for live production traffic):

```bash
cd /var/www/enterprise-hrms
php artisan serve --host=0.0.0.0 --port=8000
```

Open `http://<SERVER_IP>:8000/` in your browser, then stop the test server with `Ctrl + C` once verified.

---

## 8. HTTPS, Secure Cookies & OAuth SSO Configuration

### Why HTTPS is Required in Production

Because `.env` enables `SESSION_SECURE_COOKIE=true`, browsers require `https://` to send and persist encrypted session and CSRF cookies across logins, Inertia form requests, and MFA verification. Enabling HTTPS on Nginx ensures full compatibility across desktop and mobile browsers on any LAN IP or public domain.

### Option A: Universal Self-Signed SSL Certificate (Works for Any Server IP or Internal Hostname)

Replace `<YOUR_SERVER_IP>` below with your server's actual LAN/WAN IP address (or omit `-addext` if using an internal hostname):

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

If your server has a public DNS domain name (e.g., `hrms.yourdomain.com`), use Certbot after configuring Nginx in Section 9. _(Note: Google Cloud Console and Microsoft Entra ID reject private LAN IPs and self-signed certificates for OAuth callback URIs—use Option B whenever enabling Google or Microsoft SSO under `/administration/settings?tab=sso`.)_

```bash
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9
sudo dnf install -y certbot python3-certbot-nginx
sudo certbot --nginx -d hrms.yourdomain.com --non-interactive --agree-tos -m admin@yourdomain.com --redirect

# Ubuntu LTS / Debian
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d hrms.yourdomain.com --non-interactive --agree-tos -m admin@yourdomain.com --redirect
```

---

## 9. Universal Nginx Virtual Host Configuration (No IP/Domain Restriction)

### 9.1 Disable Stock Default Server Block (AlmaLinux 9 / RHEL 9)

On AlmaLinux 9 / RHEL 9, `/etc/nginx/nginx.conf` includes a default `server { listen 80 default_server; ... }` block that conflicts with custom `default_server` configs. Comment out or remove that default `server { ... }` block inside `/etc/nginx/nginx.conf` before creating `enterprise-hrms.conf`.

### 9.2 Create Virtual Host File

Create `/etc/nginx/conf.d/enterprise-hrms.conf` (RHEL 9 / AlmaLinux 9 / Rocky Linux 9) or `/etc/nginx/sites-available/enterprise-hrms` (Ubuntu / Debian). Using `default_server` and `server_name _;` ensures Nginx accepts requests from **any IP address or domain name** without restriction and automatically upgrades HTTP traffic to HTTPS:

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

    location ~* ^/(app|bootstrap|config|database|resources|routes|storage|tests|vendor)/ {
        deny all;
        return 404;
    }
}
```

### 9.3 Enable Virtual Host, Open Firewall Ports & Reload Nginx

```bash
# Ubuntu / Debian only: symlink sites-available -> sites-enabled
sudo ln -sf /etc/nginx/sites-available/enterprise-hrms /etc/nginx/sites-enabled/enterprise-hrms
sudo rm -f /etc/nginx/sites-enabled/default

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

> **First-Time Browser Access (Self-Signed SSL):** Open `https://<YOUR_SERVER_IP>/` in your browser, click **Advanced → Accept the Risk and Continue** (or **Proceed**) once, and all modules—including Inertia navigation, uploads, and MFA—will operate normally.

---

## 10. Queue Worker (`systemd`), Scheduler (`cron`), Post-Deployment Setup & Clean Data Reset

### 10.1 Configure Laravel Queue Worker Service (`/etc/systemd/system/hrms-worker.service`)

Create `/etc/systemd/system/hrms-worker.service` so queued notifications, emails, and background jobs run continuously (set `User=www-data` and `Group=www-data` on Ubuntu/Debian):

```ini
[Unit]
Description=Enterprise HRMS Laravel Queue Worker
After=network.target mariadb.service mysql.service mysqld.service

[Service]
Type=simple
User=nginx
Group=nginx
Restart=always
RestartSec=5
WorkingDirectory=/var/www/enterprise-hrms
ExecStart=/usr/bin/php /var/www/enterprise-hrms/artisan queue:work --sleep=3 --tries=3 --max-time=3600

[Install]
WantedBy=multi-user.target
```

Enable and start the worker:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now hrms-worker.service
sudo systemctl status hrms-worker.service --no-pager
```

### 10.2 Configure Laravel Task Scheduler (`cron`)

```bash
sudo crontab -e
```

Add the Laravel scheduler entry so scheduled jobs run every minute:

```cron
* * * * * cd /var/www/enterprise-hrms && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

### 10.3 Post-Deployment Checklist

1. Log in at `https://<YOUR_SERVER_IP_OR_DOMAIN>/` and **enroll TOTP MFA** under **TOTP MFA Setup** (`/auth/mfa/setup`).
2. Open **Site Settings** (`/administration/settings`) to configure **Branding & Theme** (site title, subtitle, colors, logo), **Date & Timezone**, **Currency & Rates**, **Pages & Pagination**, **Outgoing SMTP Mail**, **Google & Microsoft SSO**, and **Backup & Recovery**.
3. Open **Organization & Entities** (`/organization`) to create countries, legal entities, branches, departments, job positions, teams, and cost centres.
4. Open **Leave & Attendance** (`/leave-attendance`) to configure leave policies, individual/bulk leave quotas, shifts, and 3-tier paid holidays (**Company-Wide**, **Country / Legal Entity**, and **Specific Branch**).
5. Open **Employees, Docs & Banking** (`/employees` and `/employees/create`) to onboard employees with profile photos and encrypted documents (Resume/CV, ID/Passport, Offer Letter) or via bulk CSV import.
6. Run health and migration checks from CLI to confirm everything is running cleanly:

```bash
cd /var/www/enterprise-hrms
php artisan about
php artisan migrate:status
curl -I -k [https://127.0.0.1/](https://127.0.0.1/)
tail -n 30 /var/www/enterprise-hrms/storage/logs/laravel.log
```

### 10.4 Wiping Transactional Data Safely (Preserving Settings, Logins, RBAC & Lookup Tables)

Whenever you want to reset transactional and company data to a clean slate while preserving `system_settings`, user logins/passwords, RBAC roles/permissions, and core lookup reference tables, run:

```bash
cd /var/www/enterprise-hrms
php artisan hrms:wipe-data --force
```

---

## 11. Continuous Git Updates & Production Troubleshooting

### 11.1 Standard Zero-Downtime Update & Verification Command (AlmaLinux / RHEL 9)

First ensure Git trusts `/var/www/enterprise-hrms` when owned by `nginx:nginx` (one-time setup):

```bash
sudo git config --global --add safe.directory /var/www/enterprise-hrms
```

Whenever new code, migrations, or Vue/TypeScript updates are pushed to `main`, pull changes, update dependencies, rebuild Vite assets, apply migrations, refresh caches, restore ownership & SELinux contexts, and reload PHP-FPM, queue worker, and Nginx:

```bash
cd /var/www/enterprise-hrms && git pull origin main && composer install --no-dev --optimize-autoloader --no-interaction && composer dump-autoload -o && npm ci && npx vue-tsc --noEmit && npm run build && php artisan migrate --force && php artisan config:cache && php artisan route:cache && php artisan view:cache && sudo chown -R nginx:nginx /var/www/enterprise-hrms && sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache && sudo restorecon -Rv /var/www/enterprise-hrms && sudo systemctl restart php-fpm hrms-worker.service && sudo systemctl reload nginx
```

_(On Ubuntu/Debian, replace `nginx:nginx` with `www-data:www-data`, omit `restorecon`, and restart `php8.3-fpm` instead of `php-fpm`.)_

### 11.2 Resolving File Upload Errors (`error code: 6` or `storage/` Permission Denied)

- On AlmaLinux 9 / RHEL 9, verify all three layers:
    1. **PHP Temporary Upload Directory (`error code: 6` / `UPLOAD_ERR_NO_TMP_DIR`):** Confirm `upload_tmp_dir = /var/lib/php/tmp_uploads` is set in `/etc/php.d/99-enterprise-hrms.ini`, `/var/lib/php/tmp_uploads` has `1777` permissions owned by `nginx:nginx`, and its SELinux label is `httpd_sys_rw_content_t`.
    2. **PHP-FPM Pool User:** Run `grep -E '^(user|group)\s*=' /etc/php-fpm.d/www.conf` and ensure both equal `nginx` (not `apache`), then `sudo systemctl restart php-fpm`.
    3. **SELinux Write Context:** Run `ls -Zd /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache` and confirm both show `httpd_sys_rw_content_t` (configured in Section 6).

### 11.3 Resolving 419 Page Expired / Session Cookie Issues Over HTTP vs. HTTPS

- `.env` sets `SESSION_SECURE_COOKIE=true`, so browsers only send session and CSRF cookies over `https://`.
- Ensure Nginx listens on `443 ssl` with a SAN certificate (`subjectAltName=IP:<SERVER_IP>`) as shown in Sections 8–9, and set `APP_URL=https://<SERVER_IP>` in `.env` followed by `php artisan config:cache`.
- If Nginx logs `conflicting server name "_" on 0.0.0.0:80`, remove or comment out the default `server { listen 80 default_server; ... }` block inside `/etc/nginx/nginx.conf` so `/etc/nginx/conf.d/enterprise-hrms.conf` handles all HTTP-to-HTTPS redirects cleanly.

### 11.4 Resolving Blank Page or Missing JS/CSS Assets After Deployment

- Inertia.js + Vue 3 requires compiled Vite assets in `/var/www/enterprise-hrms/public/build/manifest.json`.
- If a page loads blank or returns 404 for `/build/assets/...`, verify `npm run build` completed with zero errors and confirm `/var/www/enterprise-hrms/public/build/` is readable by `nginx` / `www-data`.
