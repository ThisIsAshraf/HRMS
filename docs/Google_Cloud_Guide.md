# Enterprise HRMS — Complete Google Cloud, Linux Production Deployment & Domain Mapping Master Guide

This single, end-to-end guide covers every step required to provision, harden, deploy, map a custom domain, enable SSL/TLS, integrate Google Workspace / Microsoft 365 SSO, and automate backups for the **Enterprise HRMS** platform (**Laravel 13**, **Inertia.js with Vue 3 + TypeScript + Vite**, **MySQL/MariaDB**, and **Nginx**).

It supports **Rocky Linux 9 / AlmaLinux 9 / RHEL 9**, **Ubuntu LTS (22.04 / 24.04)**, and **Debian (12 / 13)**—with complete **Google Cloud Platform (GCP)** provisioning tailored for globally distributed teams (**US, Bangladesh, Philippines, Colombia, Peru, India**) scaling from **~200 users (~20 concurrent Admin/Manager/HR logins) up to 1,000 users**.

---

## 1. Architecture, Capacity Sizing & Provider Context (200–1,000 Users)

### 1.1 Recommended Hardware Sizing

| Phase                              | Target Users                | Recommended Single-VM Spec                                | Notes for Laravel 13 + Vue 3                                                                                                                                                                                    |
| :--------------------------------- | :-------------------------- | :-------------------------------------------------------- | :-------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Phase 1A (Lean / Minimal Cost)** | ~200 users (~20 concurrent) | **2 vCPU / 4 GB RAM / 50 GB SSD (`e2-medium`)**           | Lowest monthly GCP cost (`~$33.41/mo` on-demand, `~$24.36/mo` with 1-yr CUD). Requires **2 GB swap** (Section 7.2) + **MariaDB / PHP-FPM / OPcache tuning** (Sections 6.1, 8, 9) so peak RAM stays ~2.2–2.5 GB. |
| **Phase 1B (Standard Launch)**     | ~200–400 users              | **2 vCPU / 8 GB RAM / 100 GB SSD (`e2-standard-2`)**      | Extra RAM headroom for MariaDB buffer pool, PHP-FPM, `hrms-worker`, and Vite builds without relying on swap.                                                                                                    |
| **Phase 2 (Growth)**               | 500–1,000 users             | **4 vCPU / 16 GB RAM / 160–200 GB SSD (`e2-standard-4`)** | Handles 1,000 employees on one tuned VM; add Managed MySQL (Cloud SQL) and Object Storage when HA/compliance requires redundancy.                                                                               |

### 1.2 GCP Region, Network Tier & Baseline Cost (`us-east1`)

For teams split across the **Americas (US, Colombia, Peru)** and **South/Southeast Asia (Bangladesh, India, Philippines)**:

- **Primary Region / Zone:** `us-east1` (South Carolina, zone `us-east1-b`) — lowest US price tier while maintaining direct East Coast routing to the US, Colombia, and Peru. _(If >80% of daily active HR/Admin users are in South/Southeast Asia rather than the Americas, substitute `asia-south1` Mumbai or `asia-southeast1` Singapore instead.)_
- **Network Tier Choice:**
    - **`STANDARD` Tier (Lowest Cost — Recommended for Phase 1A Lean Launch):** Includes **200 GiB/month FREE egress** (then `$0.085/GiB`), eliminating Premium egress charges for ~20 concurrent HR users (~5–20 GiB/mo usage).
    - **`PREMIUM` Tier (Global Lowest Latency):** Routes cross-ocean traffic across Google's private fiber backbone with a **99.99% uptime SLA** (vs. `STANDARD` at 99.9%).
- **Estimated Phase 1A Lean Cost (`us-east1`, `e2-medium` + `50 GB` + `STANDARD` Tier, 730 hrs/mo):**
    - Compute (`e2-medium`, 2 vCPU / 4 GB, license-free Rocky Linux 9): **$24.46/mo** on-demand _(**~$15.41/mo** with 1-yr Resource CUD)_
    - Boot Disk (`50 GB` `pd-balanced`): **$5.00/mo** (`$0.10/GB`)
    - Static External IPv4 (attached to running VM): **$3.65/mo** (`$0.005/hr`)
    - Network Egress (`STANDARD` Tier, first 200 GiB free): **$0.00/mo**
    - Regional Snapshots + GCS Backups (US free tier / incremental): **~$0.30/mo**
    - **Lean Phase 1A Total:** **~$33.41/mo** _(on-demand)_ / **~$24.36/mo** _(after 1-yr CUD)_
- **Estimated Phase 1B Standard Baseline (`us-east1`, `e2-standard-2` + `100 GB` + `PREMIUM` Tier, before egress & backups):**
    - Compute (`e2-standard-2`, 2 vCPU / 8 GB, license-free OS): **$48.91/mo** (`$0.067/hr`)
    - Boot Disk (`100 GB` `pd-balanced`): **$10.00/mo** (`$0.10/GB`)
    - Static External IPv4 (attached to running VM): **$3.65/mo** (`$0.005/hr`)
    - **Standard Phase 1B Subtotal:** **~$62.56/mo**
- **Geographic Egress Rates to Monitor (Premium Tier only, 0–1,024 GiB/mo):**
    - North America (US) & Asia excl. Korea/Indonesia (Bangladesh, India, Philippines): 1 GiB free/mo, then **$0.12/GiB**.
    - South America (Colombia, Peru): **$0.19/GiB**.

### 1.3 Alternative Provider Reference (On-Demand US List Prices, Dec 2026)

| Provider                        | Phase 1A Lean (2 vCPU / 4 GB)                          | Phase 1B (~200 Users: 2 vCPU / 8 GB)               | Phase 2 (Up to 1,000 Users: 4 vCPU / 16 GB)         | Key Trade-Off                                                                                                                   |
| :------------------------------ | :----------------------------------------------------- | :------------------------------------------------- | :-------------------------------------------------- | :------------------------------------------------------------------------------------------------------------------------------ |
| **Google Cloud** (`us-east1`)   | **~$33.41/mo** (`e2-medium` + 50 GB + `STANDARD` Tier) | **~$62.56/mo** (`e2-standard-2` + 100 GB + IPv4)   | **~$117.47/mo** (`e2-standard-4` + 160 GB + IPv4)   | Best fit with Google Workspace, 28%–46% CUD discounts, IAM & Cloud SQL; choose `STANDARD` tier to avoid Premium egress charges. |
| **AWS EC2** (`us-east-1`)       | **~$41.00/mo** (`t3.medium` + 50 GB `gp3` + IPv4)      | **~$72.39/mo** (`t3.large` + 100 GB `gp3` + IPv4)  | **~$156.61/mo** (`m5.xlarge` + 160 GB `gp3` + IPv4) | Broadest enterprise ecosystem; higher on-demand compute cost.                                                                   |
| **AWS Lightsail**               | **$24/mo** (80 GB SSD, 4 TB transfer)                  | **$44/mo** (160 GB SSD, 5 TB transfer)             | **$84/mo** (320 GB SSD, 6 TB transfer)              | Predictable flat pricing with bundled IPv4/transfer; simpler networking.                                                        |
| **Microsoft Azure** (`East US`) | **~$42.50/mo** (`B2s` + 64 GiB SSD + IPv4)             | **~$73.99/mo** (`B2ms` + 128 GiB SSD + IPv4)       | **~$134.43/mo** (`B4ms` + 128 GiB SSD + IPv4)       | Best if your org already standardizes on Microsoft 365 / Entra ID agreements.                                                   |
| **DigitalOcean**                | **$28/mo** (Premium AMD, 4 TB transfer)                | **$42/mo** (Premium AMD, 4+ TB transfer)           | **$84/mo** (Premium AMD, bundled transfer)          | Clean UX, predictable billing, easy Managed MySQL + Spaces add-on.                                                              |
| **Hostinger KVM VPS**           | **$14.99/mo renewal** (`KVM 2`, 100 GB NVMe, 8 TB)     | **$14.99/mo renewal** (`KVM 2`, 100 GB NVMe, 8 TB) | **$28.99/mo renewal** (`KVM 4`, 200 GB NVMe, 16 TB) | Lowest cost (promo rates lower for 24-mo prepay); self-managed DB, no cloud HA/IAM.                                             |

> **OS Licensing Tip:** Always use free **Rocky Linux 9**, **AlmaLinux 9**, or **Ubuntu 22.04/24.04 LTS** images—avoid paid RHEL images (which add ~$21.02/mo on a 2-vCPU GCP VM).

---

## 2. System Specifications & Repository Directory Layout

- **Application Root:** `/var/www/enterprise-hrms`
- **Public Web Document Root:** `/var/www/enterprise-hrms/public`
- **Key Application Layout (`App\` PSR-4 mapped to `app/`):**
    - `app/Domains/` — Modular domain logic & services (`Administration/`, `EmployeeCore/`, `Identity/`, etc., including `EnterpriseSsoService` and `EmployeeUserLifecycleSyncService`)
    - `app/Http/Controllers/` — HTTP controllers (`Administration/`, `Api/V1/`, `Auth/`, `EmployeeCore/`, etc.)
    - `app/Http/Middleware/` — Inertia shared props (`HandleInertiaRequests`), auth, RBAC/entity scope checks, API client auth, MFA & security headers
    - `app/Console/Commands/` — Custom Artisan CLI commands (verify optional commands such as `hrms:wipe-data` exist in your repo before running)
    - `resources/js/` — Decoupled Inertia.js Vue 3 + TypeScript frontend (`Pages/`, `components/`, etc.)
    - `routes/` — Web routes (`web.php`) and REST API routes (`api.php`)
    - `database/migrations/` — Versioned Laravel schema migrations tracked via `php artisan migrate`
    - `storage/` — Logs, sessions, file cache, compiled Blade views, branding (`storage/app/public/branding`), avatars (`storage/app/avatars`), and private employee documents (`storage/app/private/documents`)
    - _(Note: Verify whether legacy/additional directories such as `app/Models/`, `app/Services/`, or `routes/auth.php` exist in your specific branch.)_
- **Web Server:** Nginx + PHP-FPM
- **PHP Runtime:** PHP 8.3 or 8.4 (`>=8.3` required by `composer.json`)
- **Node.js Runtime:** Node.js 20 LTS+ & NPM (for `vite build` and optional `vue-tsc` check)
- **Database Engine:** MariaDB 10.5+ (with `explicit_defaults_for_timestamp = 1`) / MariaDB 10.11+ or MySQL 8.0+
- **Required PHP Extensions:** `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd`, `hash`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `pcntl`, `posix`, `tokenizer`, `xml`, `zip`

---

## 3. Part A — Google Cloud Infrastructure Provisioning (Run in Cloud Shell)

Skip to **Section 4** if you are deploying to an existing VPS, VMware VM, or another cloud provider.

Open **Google Cloud Console -> Activate Cloud Shell** (top-right icon), select your GCP project, and run the blocks below after replacing `PROJECT_ID`, `BUCKET_NAME`, and `ADMIN_EMAIL`.

### 3.1 Set Variables & Reserve a Regional Static External IPv4

Adjust `MACHINE_TYPE`, `DISK_SIZE`, and `NETWORK_TIER` below to select either **Phase 1A Lean (`~$33/mo`, default below)** or **Phase 1B Standard (`~$63/mo`)**:

```bash
export PROJECT_ID="your-gcp-project-id"
export REGION="us-east1"                 # Or "asia-south1" (Mumbai) / "asia-southeast1" (Singapore)
export ZONE="us-east1-b"                 # Match region, e.g., "asia-south1-a"
export IP_NAME="hrms-prod-ip"
export VM_NAME="hrms-prod-vm"
export SNAPSHOT_POLICY="hrms-daily-snapshots"
export BUCKET_NAME="your-company-hrms-db-backups-2026" # Must be globally unique
export ADMIN_EMAIL="you@yourdomain.com"

# Phase 1A Lean (~$33.41/mo — recommended for 200 users / 20 concurrent):
export MACHINE_TYPE="e2-medium"          # Swap to "e2-standard-2" for Phase 1B (8 GB RAM)
export DISK_SIZE="50GB"                  # Swap to "100GB" for Phase 1B
export NETWORK_TIER="STANDARD"           # 200 GiB/mo FREE egress; swap to "PREMIUM" for 99.99% SLA

gcloud config set project "$PROJECT_ID"
gcloud config set compute/region "$REGION"
gcloud config set compute/zone "$ZONE"

# Reserve a Regional Static External IPv4 (matches VM NETWORK_TIER)
gcloud compute addresses create "$IP_NAME" \
  --region="$REGION" \
  --network-tier="$NETWORK_TIER"

export STATIC_IP=$(gcloud compute addresses describe "$IP_NAME" \
  --region="$REGION" \
  --format="value(address)")
echo "RESERVED STATIC IP (save this for DNS A record): $STATIC_IP"
```

### 3.2 Launch Hardened Compute Engine VM

This launches your VM (`e2-medium` or `e2-standard-2`) running Google Cloud's license-free **Rocky Linux 9** image with Shielded VM security, deletion protection, and `storage-rw` scope so nightly backups upload cleanly to Cloud Storage.

```bash
# To deploy Ubuntu 24.04 LTS instead, swap the two image flags to:
#   --image-family=ubuntu-2404-lts-amd64 --image-project=ubuntu-os-cloud
gcloud compute instances create "$VM_NAME" \
  --zone="$ZONE" \
  --machine-type="$MACHINE_TYPE" \
  --image-family=rocky-linux-9-optimized-gcp \
  --image-project=rocky-linux-cloud \
  --boot-disk-size="$DISK_SIZE" \
  --boot-disk-type=pd-balanced \
  --address="$IP_NAME" \
  --network-tier="$NETWORK_TIER" \
  --scopes=storage-rw,logging-write,monitoring-write,service-control,service-management,trace \
  --tags=http-server,https-server,hrms-iap-ssh \
  --shielded-secure-boot \
  --shielded-vtpm \
  --shielded-integrity-monitoring \
  --deletion-protection
```

_(If your Google Cloud organization enforces OS Login, ensure your admin account has `roles/compute.osAdminLogin`.)_

### 3.3 VPC Firewall Hardening (Lock Down SSH to Cloud IAP, Open Only 80/443)

Never expose SSH (`22`), RDP (`3389`), or MariaDB (`3306`) to `0.0.0.0/0`. Restrict SSH strictly to Google Cloud Identity-Aware Proxy (`35.235.240.0/20`).

```bash
# 1. Allow public HTTP (80) and HTTPS (443) ONLY to VMs with web tags
gcloud compute firewall-rules create hrms-allow-web \
  --network=default \
  --direction=INGRESS \
  --action=ALLOW \
  --rules=tcp:80,tcp:443 \
  --source-ranges=0.0.0.0/0 \
  --target-tags=http-server,https-server \
  --description="Allow public HTTP/HTTPS for Enterprise HRMS and Let's Encrypt"

# 2. Allow SSH (22) ONLY from Google Cloud IAP TCP Forwarding range
gcloud compute firewall-rules create hrms-allow-ssh-iap \
  --network=default \
  --direction=INGRESS \
  --action=ALLOW \
  --rules=tcp:22 \
  --source-ranges=35.235.240.0/20 \
  --target-tags=hrms-iap-ssh \
  --description="Allow SSH strictly via Cloud IAP tunnel"

# 3. Grant your admin account IAP tunnel access BEFORE removing default-allow-ssh
gcloud projects add-iam-policy-binding "$PROJECT_ID" \
  --member="user:${ADMIN_EMAIL}" \
  --role="roles/iap.tunnelResourceAccessor"

# 4. Verify IAP SSH works BEFORE deleting default-allow-ssh
gcloud compute ssh "$VM_NAME" --zone="$ZONE" --tunnel-through-iap --command="hostname && uptime"

# 5. Remove wide-open default SSH and unused RDP rules (ignore if already deleted)
gcloud compute firewall-rules delete default-allow-rdp --quiet || true
gcloud compute firewall-rules delete default-allow-ssh --quiet || true

# 6. Confirm active firewall rules (verify port 3306 is NOT exposed)
gcloud compute firewall-rules list \
  --format="table(name,direction,priority,sourceRanges.list(),allowed[].map().firewall_rule().list(),targetTags.list())"
```

> **Daily SSH Access Command:** Whenever you need shell access to the VM later, run:
> `gcloud compute ssh hrms-prod-vm --zone=us-east1-b --tunnel-through-iap`

### 3.4 Automated Regional Boot Disk Snapshots (14-Day Daily or 30-Day Weekly Retention)

Explicitly setting `--storage-location="$REGION"` keeps snapshots **regional** (`$0.05/GiB/mo`) instead of multi-regional (`$0.083/GiB/mo`). Scheduling at `05:00 UTC` targets midnight US East / Colombia / Peru.

```bash
# 1. Create daily regional snapshot schedule (14-day retention)
#    (Tip for lowest snapshot cost on Lean Phase 1A: swap `--daily-schedule --max-retention-days=14`
#     to `--weekly-schedule=sunday --max-retention-days=30`.)
gcloud compute resource-policies create snapshot-schedule "$SNAPSHOT_POLICY" \
  --region="$REGION" \
  --description="Enterprise HRMS boot disk snapshots (14-day retention)" \
  --max-retention-days=14 \
  --daily-schedule \
  --start-time="05:00" \
  --on-source-disk-delete=keep-auto-snapshots \
  --storage-location="$REGION" \
  --snapshot-labels=app=enterprise-hrms,env=prod

# 2. Attach snapshot schedule to the VM boot disk (disk name matches VM name)
gcloud compute disks add-resource-policies "$VM_NAME" \
  --zone="$ZONE" \
  --resource-policies="$SNAPSHOT_POLICY"

# 3. Verify attachment
gcloud compute disks describe "$VM_NAME" --zone="$ZONE" --format="value(resourcePolicies)"
```

### 3.5 Private Regional Cloud Storage Bucket for Off-VM Database & File Backups (30-Day Retention)

Disk snapshots are crash-consistent, not database-transaction-consistent. Pair them with a private regional GCS bucket (`$0.020/GB-month` Standard; 5 GB free in US regions) for nightly compressed `mysqldump --single-transaction` and uploaded-file backups (wired up on the VM in **Section 14.3**).

```bash
# 1. Create private regional bucket (no public access, IAM-only access)
gcloud storage buckets create "gs://${BUCKET_NAME}" \
  --location="$REGION" \
  --default-storage-class=STANDARD \
  --uniform-bucket-level-access \
  --public-access-prevention

# 2. Auto-delete backups older than 30 days via lifecycle policy
cat << 'EOF' > /tmp/hrms-backup-lifecycle.json
{
  "rule": [
    {
      "action": { "type": "Delete" },
      "condition": { "age": 30 }
    }
  ]
}
EOF
gcloud storage buckets update "gs://${BUCKET_NAME}" --lifecycle-file=/tmp/hrms-backup-lifecycle.json
rm -f /tmp/hrms-backup-lifecycle.json

# 3. Grant the VM's attached service account write/manage access to ONLY this bucket
VM_SA=$(gcloud compute instances describe "$VM_NAME" --zone="$ZONE" --format="value(serviceAccounts[0].email)")
gcloud storage buckets add-iam-policy-binding "gs://${BUCKET_NAME}" \
  --member="serviceAccount:${VM_SA}" \
  --role="roles/storage.objectAdmin"
```

---

## 4. Part B — OS Server Preparation & Package Installation

SSH into your server (`gcloud compute ssh hrms-prod-vm --zone=us-east1-b --tunnel-through-iap` on GCP) and run the option matching your OS.

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9

```bash
# 1. Update OS packages and enable EPEL + Remi repositories
sudo dnf update -y
sudo dnf install -y epel-release
sudo dnf install -y [https://rpms.remirepo.net/enterprise/remi-release-9.rpm](https://rpms.remirepo.net/enterprise/remi-release-9.rpm)
sudo dnf module reset php -y
sudo dnf module enable php:remi-8.3 -y

# 2. Install Nginx, MariaDB, CLI tools (cronie for crond & bind-utils for dig/nslookup), SELinux tools, and PHP 8.3 FPM/extensions
# Note: php-json is built into PHP core since PHP 8.0. php-process provides pcntl/posix for graceful queue restarts.
sudo dnf install -y nginx mariadb-server mariadb git unzip zip tar curl openssl acl bind-utils cronie policycoreutils-python-utils
sudo dnf install -y php-fpm php-cli php-mysqlnd php-pdo php-mbstring php-xml \
                    php-gd php-zip php-intl php-bcmath php-curl php-opcache php-process

# 3. Install Node.js 20 LTS (required to compile Vue 3 + TypeScript frontend assets)
curl -fsSL [https://rpm.nodesource.com/setup_20.x](https://rpm.nodesource.com/setup_20.x) | sudo -E bash -
sudo dnf install -y nodejs

# 4. Verify versions and loaded PHP extensions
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

> **Important:** `ppa:ondrej/php` is Ubuntu-only and fails on Debian. On Debian, use `packages.sury.org` for PHP 8.3 (or install Debian 13's bundled PHP 8.4 and change `8.3` to `8.4` in **Sections 9 and 11**).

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

## 5. Installing Composer Globally

Install Composer on both RHEL-family and Ubuntu/Debian servers:

```bash
cd /tmp
curl -sS [https://getcomposer.org/installer](https://getcomposer.org/installer) -o composer-setup.php
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm -f composer-setup.php

composer --version
```

---

## 6. Database Setup & Memory Tuning (MariaDB / MySQL)

### 6.1 Secure MariaDB / MySQL, Enable Explicit Timestamp Defaults & Tune Memory

> **Critical for Rocky Linux 9 / AlmaLinux 9 (MariaDB 10.5):** Default MariaDB 10.5 ships with `explicit_defaults_for_timestamp = OFF`, which rejects tables containing multiple non-nullable `TIMESTAMP` columns (`SQLSTATE[42000]: 1067 Invalid default value`). The drop-in config below enables `explicit_defaults_for_timestamp = 1` AND tunes MariaDB cleanly for a 4 GB–8 GB VM (use `innodb_buffer_pool_size = 1G` on `e2-medium` 4 GB RAM, or `2G` on `e2-standard-2` 8 GB RAM).

```bash
# 1. Run standard MariaDB hardening
sudo mysql_secure_installation

# 2. Apply explicit_defaults_for_timestamp + production memory tuning
if [ -d /etc/my.cnf.d ]; then
  TUNING_FILE="/etc/my.cnf.d/99-hrms-tuning.cnf"
else
  TUNING_FILE="/etc/mysql/mariadb.conf.d/99-hrms-tuning.cnf"
fi

sudo tee "$TUNING_FILE" > /dev/null <<'EOF'
[mysqld]
explicit_defaults_for_timestamp = 1
innodb_buffer_pool_size = 1G
innodb_log_file_size = 128M
innodb_flush_log_at_trx_commit = 2
max_connections = 80
tmp_table_size = 64M
max_heap_table_size = 64M
performance_schema = OFF
EOF

sudo systemctl restart mariadb

# Verification: Confirm explicit_defaults_for_timestamp is ON and buffer pool is active
sudo mysql -e "SHOW VARIABLES WHERE Variable_name IN ('explicit_defaults_for_timestamp','innodb_buffer_pool_size','max_connections');"
```

### 6.2 Create Production Database & Local Application User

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

### 6.3 _(Optional & Restricted)_ Remote Database Access

> **Security Warning:** **Never** expose TCP port `3306` to `0.0.0.0/0` on Google Cloud or any public VPS. Keep MariaDB bound to `127.0.0.1` and connect remotely using an **SSH tunnel** (`gcloud compute ssh hrms-prod-vm --zone=us-east1-b --tunnel-through-iap -- -L 3307:127.0.0.1:3306` on GCP, or `ssh -L 3307:127.0.0.1:3306 user@YOUR_SERVER_IP` on standard VPS).

If you strictly require direct remote DB access from a fixed office/app IP, replace `YOUR_TRUSTED_SOURCE_IP` with that single IP and restrict your **cloud VPC firewall** to that same IP:

```bash
sudo mysql <<'SQL'
CREATE USER IF NOT EXISTS 'hrms_app'@'YOUR_TRUSTED_SOURCE_IP' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
ALTER USER 'hrms_app'@'YOUR_TRUSTED_SOURCE_IP' IDENTIFIED BY 'CHANGE_THIS_STRONG_PASSWORD';
GRANT ALL PRIVILEGES ON `enterprise_hrms`.* TO 'hrms_app'@'YOUR_TRUSTED_SOURCE_IP';
FLUSH PRIVILEGES;
SQL

if [ -f /etc/my.cnf.d/mariadb-server.cnf ]; then
  sudo sed -i 's/^bind-address.*/bind-address = 0.0.0.0/' /etc/my.cnf.d/mariadb-server.cnf
  grep -q '^bind-address' /etc/my.cnf.d/mariadb-server.cnf || echo -e "\n[mysqld]\nbind-address = 0.0.0.0" | sudo tee -a /etc/my.cnf.d/mariadb-server.cnf
  sudo systemctl restart mariadb
  if systemctl is-active --quiet firewalld; then
    sudo firewall-cmd --permanent --add-rich-rule='rule family="ipv4" source address="YOUR_TRUSTED_SOURCE_IP/32" port protocol="tcp" port="3306" accept'
    sudo firewall-cmd --reload
  fi
fi

sudo mysql -e "SELECT user, host FROM mysql.user WHERE user = 'hrms_app';"
ss -tulpn | grep 3306
```

---

## 7. Application Deployment, Swap, Build, `.env` & Migrations

### 7.1 Deploy via Git (Recommended) or Release Archive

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

# 3. Mark directory as safe for Git (prevents dubious ownership errors during root/sudo updates later)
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

### 7.2 _(Required for 4 GB `e2-medium` / Recommended for 1–4 GB RAM VMs)_ Add 2 GB Swap File

**Do not skip this step on a 4 GB `e2-medium` VM**—the 2 GB swapfile (with `vm.swappiness=10`) ensures `npm ci` and `npm run build` never trigger an OOM kill on MariaDB. Skip only if your VM has >= 8 GB RAM (`e2-standard-2`) or already has swap enabled.

```bash
free -h

if [ ! -f /swapfile ]; then
  sudo fallocate -l 2G /swapfile
  sudo chmod 600 /swapfile
  sudo mkswap /swapfile
  sudo swapon /swapfile
  echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab > /dev/null
  echo 'vm.swappiness=10' | sudo tee /etc/sysctl.d/99-hrms-swap.conf > /dev/null
  sudo sysctl -p /etc/sysctl.d/99-hrms-swap.conf
fi

free -h
```

### 7.3 Install PHP & Node Dependencies and Build Production Frontend Assets

> **Order Matters:** Install Composer dependencies (`vendor/autoload.php`) **before** running any `php artisan` command. Note that `--no-dev` removes PHPUnit—run PHPUnit test suites (such as `EnterpriseSsoTest`) locally or in CI/staging, never on production.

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

### 7.4 Configure `.env` & Generate `APP_KEY`

```bash
cd /var/www/enterprise-hrms
cp .env.example .env

# Ensure APP_KEY= exists in .env, then generate a cryptographically secure 32-byte key
grep -q '^APP_KEY=' .env || sed -i '1i APP_KEY=' .env
php artisan key:generate --force

# Verification: Confirm APP_KEY starts with base64:
grep ^APP_KEY= .env

# Edit .env with your exact domain and DB password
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
# Leave SESSION_DOMAIN empty for a single exact domain (recommended).
# Only set SESSION_DOMAIN=.example.com if intentionally sharing cookies across subdomains.
# SESSION_DOMAIN=

CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

# Password login (default true). Set false for Google/Microsoft SSO-only deployments.
# When false, /login hides the password form and the app rejects POST /login
# and POST /api/v1/auth/mobile-login. Per-user sso_only is still enforced when true.
AUTH_PASSWORD_LOGIN_ENABLED=true
```

Ensure writable runtime directories (including `branding/`) exist and link `public/storage`:

```bash
cd /var/www/enterprise-hrms
mkdir -p storage/app/avatars storage/app/private/documents storage/app/public/branding \
         storage/framework/cache storage/framework/sessions storage/framework/views \
         storage/logs bootstrap/cache

rm -rf public/storage
php artisan storage:link
```

### 7.5 Run Database Migrations, Seed Master Data & Build Caches

```bash
cd /var/www/enterprise-hrms

# 1. Apply all database migrations and seed initial master data & default admin account
php artisan migrate --seed --force

# 2. Verify all migrations show Ran
php artisan migrate:status

# 3. Cache configuration, routes, and views
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

---

## 8. Web Server Ownership, PHP-FPM Alignment, Worker Tuning, Permissions & SELinux

> **Important:** After ownership switches to `nginx:nginx` (RHEL family) or `www-data:www-data` (Ubuntu/Debian), **always** run future `php artisan` commands as that web user (`sudo -u nginx php artisan ...` or `sudo -u www-data php artisan ...`) so logs and cache files never become root-owned.

### Option A: AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (`nginx` user + PHP-FPM socket/worker tuning + SELinux)

> **Critical:** On AlmaLinux 9 / Rocky Linux 9 / RHEL 9:
>
> 1. `/etc/php-fpm.d/www.conf` defaults to `user = apache` and `group = apache`—switch both to `nginx`.
> 2. Ensure `listen.acl_users` includes `nginx` (prevents `502 Bad Gateway` on `/run/php-fpm/www.sock`).
> 3. Capping `pm.max_children = 16` and `pm.max_requests = 500` keeps PHP-FPM RAM under ~720 MB on a 4 GB `e2-medium` VM while comfortably serving 20+ concurrent HR/Admin users (on 8 GB `e2-standard-2`, you can raise `pm.max_children` to `30`).
> 4. SELinux blocks PHP-FPM from connecting to MariaDB over `127.0.0.1:3306` unless `httpd_can_network_connect_db` is enabled.
> 5. `semanage fcontext` and `setsebool -P` compile the binary SELinux policy and take **30–90 seconds**—do **not** interrupt with `Ctrl + C`.

```bash
# 1. Align PHP-FPM pool user/group to nginx & tune worker ceiling for 20 concurrent users
sudo sed -i 's/^user = apache/user = nginx/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^group = apache/group = nginx/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^listen\.acl_users = apache$/listen.acl_users = apache,nginx/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^pm.max_children = .*/pm.max_children = 16/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^pm.start_servers = .*/pm.start_servers = 4/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^pm.min_spare_servers = .*/pm.min_spare_servers = 3/' /etc/php-fpm.d/www.conf
sudo sed -i 's/^pm.max_spare_servers = .*/pm.max_spare_servers = 8/' /etc/php-fpm.d/www.conf
grep -q '^pm.max_requests' /etc/php-fpm.d/www.conf || echo 'pm.max_requests = 500' | sudo tee -a /etc/php-fpm.d/www.conf

# Check socket ACL/ownership & worker lines
grep -E '^(user|group|listen\.acl_users|listen\.owner|listen\.group|pm\.max_children|pm\.max_requests)\s*=' /etc/php-fpm.d/www.conf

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

# Verify SELinux read/write labels show httpd_sys_rw_content_t
ls -Zd /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache /var/lib/php/tmp_uploads

# 6. Allow PHP-FPM outbound DB (127.0.0.1:3306), SMTP, and OAuth connections
sudo setsebool -P httpd_can_network_connect 1
sudo setsebool -P httpd_can_network_connect_db 1
sudo setsebool -P httpd_can_sendmail 1
```

### Option B: Ubuntu LTS (22.04 / 24.04) & Debian (`www-data` user)

```bash
sudo sed -i 's/^pm.max_children = .*/pm.max_children = 16/' /etc/php/8.3/fpm/pool.d/www.conf
sudo sed -i 's/^pm.start_servers = .*/pm.start_servers = 4/' /etc/php/8.3/fpm/pool.d/www.conf
sudo sed -i 's/^pm.min_spare_servers = .*/pm.min_spare_servers = 3/' /etc/php/8.3/fpm/pool.d/www.conf
sudo sed -i 's/^pm.max_spare_servers = .*/pm.max_spare_servers = 8/' /etc/php/8.3/fpm/pool.d/www.conf
grep -q '^pm.max_requests' /etc/php/8.3/fpm/pool.d/www.conf || echo 'pm.max_requests = 500' | sudo tee -a /etc/php/8.3/fpm/pool.d/www.conf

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

## 9. PHP Runtime & OPcache Configuration

> **OPcache Reminder:** Setting `opcache.validate_timestamps = 0` eliminates filesystem stat calls on every request for maximum Laravel speed in production. Always run `sudo systemctl reload php-fpm` (or `restart php-fpm`) after every `git pull` deploy so PHP picks up updated code.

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

opcache.enable = 1
opcache.memory_consumption = 192
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
opcache.revalidate_freq = 0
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

opcache.enable = 1
opcache.memory_consumption = 192
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 0
opcache.revalidate_freq = 0
EOF

sudo ln -sf /etc/php/8.3/fpm/conf.d/99-enterprise-hrms.ini /etc/php/8.3/cli/conf.d/99-enterprise-hrms.ini

sudo systemctl restart php8.3-fpm nginx
sudo systemctl status php8.3-fpm --no-pager
```

---

## 10. Complete Domain Mapping & DNS Configuration

### 10.1 Confirm Your Server's Static Public IPv4 Address

On GCP, use the `$STATIC_IP` reserved in **Section 3.1** (or run this command directly on the VM):

```bash
curl -4 ifconfig.me && echo ""
```

### 10.2 Create DNS Records at Your Domain Registrar / DNS Provider

Log in to your DNS provider (Cloudflare, GoDaddy, Namecheap, Google Cloud DNS, Route 53, etc.) and create the record(s) matching your target domain:

| Your Target URL                               | Record Type      | **Host / Name** Field | **Value / Points to**            | TTL             |
| :-------------------------------------------- | :--------------- | :-------------------- | :------------------------------- | :-------------- |
| **Root Domain** (`hrms.com`)                  | `A`              | `@`                   | `YOUR_STATIC_IP`                 | `300` (or Auto) |
| **Root Domain + www** (`www.hrms.com`)        | `A` (or `CNAME`) | `www`                 | `YOUR_STATIC_IP` (or `hrms.com`) | `300` (or Auto) |
| **Subdomain** (`hrms.example.com`)            | `A`              | `hrms`                | `YOUR_STATIC_IP`                 | `300` (or Auto) |
| **Nested Subdomain** (`hrms.app.example.com`) | `A`              | `hrms.app`            | `YOUR_STATIC_IP`                 | `300` (or Auto) |

Important DNS notes:

- **Root/apex domains (`hrms.com`):** Use an **`A` record** for `@`. Standard `CNAME` records are invalid at the apex unless your DNS provider supports CNAME flattening.
- **Nested subdomains (`hrms.app.example.com`):** Enter only `hrms.app` in DNS panels that auto-append `.example.com`. Note that a `*.example.com` wildcard SSL certificate does **not** cover nested subdomains like `hrms.app.example.com`.
- **Stale `AAAA` / `CNAME` records:** Delete any old, parked, or conflicting `CNAME` or IPv6 `AAAA` records for that hostname. Let's Encrypt prefers IPv6 (`AAAA`) over IPv4 (`A`), so a stale `AAAA` record breaks certificate issuance.
- **Cloudflare users:** During initial Certbot SSL issuance, set the Proxy Status toggle to **DNS only (Gray Cloud)**. After Certbot finishes issuing the certificate and Nginx serves HTTPS, you may switch to **Proxied (Orange Cloud)** with SSL/TLS mode set to **Full (strict)** and configure trusted proxies (**Section 13.3**).

### 10.3 Verify DNS Propagation Before Requesting SSL

Do **not** run Certbot until `A` resolves to your exact server IP and `AAAA` is empty (unless explicitly serving IPv6):

```bash
# Replace hrms.example.com with your actual domain (e.g., hrms.com or hrms.app.example.com)
dig +short hrms.example.com A
dig +short hrms.example.com AAAA

# Only if using root domain + www:
dig +short [www.hrms.com](https://www.hrms.com) A
dig +short [www.hrms.com](https://www.hrms.com) AAAA

# Alternative check:
nslookup hrms.example.com
```

Confirm the `A` record matches your exact `YOUR_STATIC_IP`. If empty or showing an old IP, wait 5–15 minutes and re-run.

---

## 11. Nginx Virtual Host Configuration

### 11.1 Disable Stock Default Server Block (AlmaLinux 9 / Rocky Linux 9 / RHEL 9)

On RHEL 9 / Rocky Linux 9, `/etc/nginx/nginx.conf` includes a stock `server { listen 80 default_server; ... }` block that conflicts with custom configs. Comment out or remove that default `server { ... }` block inside `/etc/nginx/nginx.conf` before creating `enterprise-hrms.conf`.

### 11.2 Create the HTTP Virtual Host First (Required for Let's Encrypt Verification)

Create `/etc/nginx/conf.d/enterprise-hrms.conf` (RHEL 9 / AlmaLinux 9 / Rocky Linux 9) or `/etc/nginx/sites-available/enterprise-hrms` (Ubuntu / Debian).

Set `server_name` to match your exact domain type:

- **Subdomain:** `server_name hrms.example.com;`
- **Nested Subdomain:** `server_name hrms.app.example.com;`
- **Root Domain:** `server_name hrms.com www.hrms.com;` _(include `www.hrms.com` only if its DNS record resolves to this server)_

> **IPv4-Only GCP VPC Note:** Default GCP VPC subnets are IPv4-only, so `listen [::]:80;` is commented out below. Only uncomment it if you explicitly enabled IPv6 on your server/VPC, otherwise `nginx -t` fails with `Address family not supported by protocol`.

```nginx
server {
    listen 80;
    # listen [::]:80;  # Uncomment ONLY if IPv6 is enabled on your VM/VPC

    # Replace with your exact domain(s):
    server_name hrms.example.com;

    root /var/www/enterprise-hrms/public;
    index index.php index.html;

    client_max_body_size 70M;

    # Gzip compression (cuts cloud egress bandwidth & accelerates Inertia/Vue JSON/JS payloads)
    gzip on;
    gzip_comp_level 5;
    gzip_min_length 1024;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml;

    # Security Headers
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    # Long-term immutable browser caching for hashed Vite build assets
    location ^~ /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
    }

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

### 11.3 Enable Virtual Host, Open OS Firewall Ports & Reload Nginx

> **GCP Rocky Linux Note:** GCP's Rocky Linux 9 image often ships with `firewalld` disabled because GCP VPC Firewall controls ingress. The `if` check safely adds rules only if `firewalld` is running.

```bash
# Ubuntu / Debian only: symlink sites-available -> sites-enabled and remove default
# sudo ln -sf /etc/nginx/sites-available/enterprise-hrms /etc/nginx/sites-enabled/enterprise-hrms
# sudo rm -f /etc/nginx/sites-enabled/default

# Open HTTP & HTTPS in OS Firewall (only if firewalld is active)
# AlmaLinux 9 / Rocky Linux 9 / RHEL 9 (firewalld):
if systemctl is-active --quiet firewalld; then
  sudo firewall-cmd --permanent --add-service=http
  sudo firewall-cmd --permanent --add-service=https
  sudo firewall-cmd --reload
fi

# Ubuntu LTS / Debian (UFW):
# sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw --force enable

# Test Nginx syntax and reload
sudo nginx -t && sudo systemctl reload nginx
```

_(On Google Cloud, VPC ports `80` and `443` were already opened in **Section 3.3** via the `hrms-allow-web` rule and `http-server,https-server` VM tags.)_

---

## 12. Issue Production SSL/TLS Certificate & Force HTTPS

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

#### Root Domain Canonical `www` Redirect (When Using Both `hrms.com` and `www.hrms.com`)

Because `APP_URL` and SSO callback URIs match one exact origin (e.g., `https://hrms.com`), redirect `https://www.hrms.com` to `https://hrms.com` so users and `window.location.origin` in **Site Settings -> Google & Microsoft SSO** never hit the wrong host.

After Certbot writes the `443 ssl` block into `/etc/nginx/conf.d/enterprise-hrms.conf`, keep `server_name hrms.com;` on your main Laravel `443 ssl` block and add this redirect block referencing the same certificate paths Certbot created:

```nginx
server {
    listen 443 ssl;
    # listen [::]:443 ssl;  # Uncomment ONLY if IPv6 is enabled
    server_name [www.hrms.com](https://www.hrms.com);

    ssl_certificate /etc/letsencrypt/live/[hrms.com/fullchain.pem](https://hrms.com/fullchain.pem);
    ssl_certificate_key /etc/letsencrypt/live/[hrms.com/privkey.pem](https://hrms.com/privkey.pem);
    include /etc/letsencrypt/options-ssl-nginx.conf;
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;

    return 301 [https://hrms.com](https://hrms.com)$request_uri;
}
```

Test and reload: `sudo nginx -t && sudo systemctl reload nginx`.

### Option B: Internal LAN / VMware Self-Signed SAN SSL (No Public Domain)

Replace `<YOUR_SERVER_IP>` with your server's IP (`hostname -I`), generate the certificate, and replace `/etc/nginx/conf.d/enterprise-hrms.conf` (or `/etc/nginx/sites-available/enterprise-hrms`) with the complete HTTPS config below:

```bash
sudo mkdir -p /etc/nginx/ssl
sudo openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
  -keyout /etc/nginx/ssl/enterprise_hrms.key \
  -out /etc/nginx/ssl/enterprise_hrms.crt \
  -subj "/CN=enterprise-hrms-server" \
  -addext "subjectAltName=IP:<YOUR_SERVER_IP>"
sudo chmod 600 /etc/nginx/ssl/enterprise_hrms.key
```

Complete self-signed Nginx configuration (uncomment `[::]` lines only if IPv6 is enabled):

```nginx
server {
    listen 80 default_server;
    # listen [::]:80 default_server;
    server_name _;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl default_server;
    # listen [::]:443 ssl default_server;
    server_name _;
    root /var/www/enterprise-hrms/public;
    index index.php index.html;

    ssl_certificate /etc/nginx/ssl/enterprise_hrms.crt;
    ssl_certificate_key /etc/nginx/ssl/enterprise_hrms.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;

    client_max_body_size 70M;

    gzip on;
    gzip_comp_level 5;
    gzip_min_length 1024;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml image/svg+xml;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location ^~ /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
        access_log off;
    }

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

## 13. Domain Sync in Laravel `.env`, Google/Microsoft SSO & Proxy Trust

### 13.1 Ensure `APP_URL` Matches Your Live HTTPS Domain

Run Artisan commands **as the web server user** (`nginx` on RHEL/Rocky/AlmaLinux; `www-data` on Ubuntu/Debian) so generated cache and log files keep proper ownership:

```bash
cd /var/www/enterprise-hrms

# Update APP_URL to your exact live HTTPS domain (replace hrms.example.com as needed)
grep -q '^APP_URL=' .env \
  && sudo sed -i 's|^APP_URL=.*|APP_URL=[https://hrms.example.com](https://hrms.example.com)|' .env \
  || echo 'APP_URL=[https://hrms.example.com](https://hrms.example.com)' | sudo tee -a .env > /dev/null

sudo chown nginx:nginx .env
sudo chmod 640 .env

sudo grep -E '^(APP_URL|SESSION_SECURE_COOKIE)=' .env

sudo -u nginx php artisan optimize:clear
sudo -u nginx php artisan config:cache
sudo -u nginx php artisan route:cache
sudo -u nginx php artisan view:cache
sudo systemctl reload php-fpm
```

_(On Ubuntu/Debian, replace `nginx` with `www-data` and `php-fpm` with `php8.3-fpm`.)_

### 13.2 Configure Google Workspace & Microsoft Entra ID Redirect URIs

Your exact OAuth2/OIDC callback URLs are:

- **Google Cloud Authorized Redirect URI:** `https://hrms.example.com/auth/sso/google/callback`
- **Microsoft Entra ID Redirect URI (Web):** `https://hrms.example.com/auth/sso/microsoft/callback`

_(Replace `hrms.example.com` with `hrms.com` or `hrms.app.example.com` as appropriate.)_

1. **Google Workspace (Google Cloud Console):**
    - Go to **APIs & Services -> OAuth consent screen**, choose **Internal** (restricts login strictly to active accounts in your Google Workspace Admin Console).
    - Go to **Credentials -> Create Credentials -> OAuth client ID -> Web application**.
    - Under **Authorized redirect URIs**, paste `https://<your-domain>/auth/sso/google/callback`.
    - Copy **Client ID** and **Client Secret**.
2. **Microsoft 365 (Microsoft Entra Admin Center):**
    - Go to **Identity -> Applications -> App registrations -> New registration**.
    - Select **Accounts in this organizational directory only (Single tenant)**.
    - Under **Redirect URI (Web)**, paste `https://<your-domain>/auth/sso/microsoft/callback`.
    - Copy **Application (client) ID** and **Directory (tenant) ID**, and generate a client secret under **Certificates & secrets**.
3. **Save in HRMS Admin Panel:**
    - Open `https://<your-domain>/administration/settings?tab=sso`.
    - Confirm the copyable callback URIs match your exact domain.
    - Enter **Client ID**, **Client Secret**, and **Allowed Google Workspace Domain(s)** (comma-separated; the field accepts a long list stored as TEXT) or **Microsoft Entra Tenant ID (Directory ID)**.
    - Configure **Auto-Provisioning** and **Default Role** (`Employee (ESS)` recommended), then click **Save SSO Provider & Policy**.
    - For Google-only (or SSO-only) production, set `AUTH_PASSWORD_LOGIN_ENABLED=false` in `.env`, then rebuild the config cache. The login page will show only the SSO buttons, and password authentication is rejected by the application even if a client posts credentials directly.

> **Critical Microsoft Entra Security Note:** The **Microsoft Entra Tenant ID (Directory ID)** field is **mandatory** for single-tenant M365 lockdown. Leaving `issuer_or_tenant_url` blank causes `EnterpriseSsoService::resolveMicrosoftTenant()` to fall back to `organizations`, allowing accounts from other M365 tenants to attempt sign-in unless restricted.

### 13.3 _(Only If Using Cloudflare Proxy or a GCP HTTPS Load Balancer)_ Configure Trusted Proxies

If TLS terminates upstream (Cloudflare **Orange Cloud** or a **Google Cloud HTTPS Load Balancer** forwarding HTTP to your VM), Laravel may see incoming requests as `http://` and generate `http://.../auth/sso/.../callback` redirect URIs (triggering `redirect_uri_mismatch`).

Configure `trustProxies()` inside `bootstrap/app.php` within `->withMiddleware(...)`:

```php
$middleware->trustProxies(at: [
    // Preferred in production: list your exact Load Balancer / proxy CIDR ranges
    // (or Cloudflare IP ranges). Use '*' only if the VM firewall strictly blocks
    // direct public access to ports 80/443 outside your proxy/load balancer.
]);
```

After updating `bootstrap/app.php`, rebuild config/route caches as `nginx` (`www-data`) and reload `php-fpm`.

---

## 14. Queue Worker (`systemd`), Scheduler (`cron`) & Nightly GCS Backups

### 14.1 Configure Laravel Queue Worker Service (`/etc/systemd/system/hrms-worker.service`)

Create `/etc/systemd/system/hrms-worker.service` (`User=www-data` and `Group=www-data` on Ubuntu/Debian; verify PHP path with `command -v php`):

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

### 14.2 Configure Laravel Task Scheduler (`cron`)

Create `/etc/cron.d/enterprise-hrms` (`www-data` instead of `nginx` on Ubuntu/Debian):

```bash
echo "* * * * * nginx cd /var/www/enterprise-hrms && /usr/bin/php artisan schedule:run >> /dev/null 2>&1" | sudo tee /etc/cron.d/enterprise-hrms > /dev/null
sudo chmod 644 /etc/cron.d/enterprise-hrms
```

### 14.3 _(GCP)_ Automated Nightly `mysqldump` & Uploaded Files -> Cloud Storage Backup Cron

Store DB credentials in `/root/.my.cnf` (mode `600`) so passwords never appear inside cron definitions or process lists. This script backs up **both** a transaction-consistent `mysqldump` AND your uploaded branding/avatars/documents (`storage/app`) to your private GCS bucket.

```bash
# 1. Create restricted MySQL option file for backups (replace CHANGE_THIS_STRONG_PASSWORD)
sudo tee /root/.my.cnf > /dev/null <<'EOF'
[client]
host=127.0.0.1
user=hrms_app
password='CHANGE_THIS_STRONG_PASSWORD'
EOF
sudo chmod 600 /root/.my.cnf

# 2. Verify gcloud CLI exists on the VM
command -v gcloud || echo "Install google-cloud-cli before enabling GCS upload."

# 3. Create nightly backup script (replace your-company-hrms-db-backups-2026 with your bucket from Section 3.5)
sudo tee /usr/local/sbin/hrms-db-backup.sh > /dev/null <<'EOF'
#!/usr/bin/env bash
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/snap/bin"

BUCKET_NAME="your-company-hrms-db-backups-2026"
DB_NAME="enterprise_hrms"
TIMESTAMP="$(date -u +%F_%H%M)"
TMP_DB="$(mktemp /tmp/${DB_NAME}_${TIMESTAMP}_XXXXXX.sql.gz)"
TMP_FILES="$(mktemp /tmp/hrms_storage_${TIMESTAMP}_XXXXXX.tar.gz)"

trap 'rm -f "$TMP_DB" "$TMP_FILES"' EXIT

mysqldump --defaults-extra-file=/root/.my.cnf \
  --single-transaction --quick --routines --triggers "$DB_NAME" \
  | gzip -9 > "$TMP_DB"

tar -czf "$TMP_FILES" -C /var/www/enterprise-hrms/storage app

test -s "$TMP_DB"
test -s "$TMP_FILES"

gcloud storage cp "$TMP_DB" "gs://${BUCKET_NAME}/db/${DB_NAME}_${TIMESTAMP}.sql.gz"
gcloud storage cp "$TMP_FILES" "gs://${BUCKET_NAME}/files/hrms_storage_${TIMESTAMP}.tar.gz"
EOF
sudo chmod 700 /usr/local/sbin/hrms-db-backup.sh

# 4. Run once manually to prove dump + files + IAM + storage-rw scope work end-to-end
sudo /usr/local/sbin/hrms-db-backup.sh

# 5. Schedule nightly at 04:30 UTC (30 minutes before the 05:00 UTC disk snapshot)
echo "30 4 * * * root /usr/local/sbin/hrms-db-backup.sh >> /var/log/hrms-db-backup.log 2>&1" | sudo tee /etc/cron.d/hrms-db-backup > /dev/null
sudo chmod 644 /etc/cron.d/hrms-db-backup
```

---

## 15. End-to-End Verification & GCP Pre-Launch Checklist

### 15.1 CLI, TLS & Log Health Checks

```bash
cd /var/www/enterprise-hrms

# 1. Verify Laravel environment & migrations as the web user
sudo -u nginx php artisan about
sudo -u nginx php artisan migrate:status

# 2. Verify HTTP -> HTTPS 301 redirect and valid TLS certificate (NO -k flag for Let's Encrypt!)
curl -I [http://hrms.example.com](http://hrms.example.com)
curl -I [https://hrms.example.com/login](https://hrms.example.com/login)
# (For Section 12 Option B self-signed LAN SSL only, use: curl -Ik https://<YOUR_SERVER_IP>/login)

# 3. Verify memory, swap, services & latest Laravel logs for any errors
free -h
sudo systemctl is-active mariadb php-fpm nginx hrms-worker.service
sudo tail -n 30 /var/www/enterprise-hrms/storage/logs/laravel.log
```

> **Testing Note:** Do **not** run `php artisan test --filter=EnterpriseSsoTest` on the production server. `composer install --no-dev` removes PHPUnit, `pdo_sqlite` is not installed by default, and running `RefreshDatabase` without strict SQLite isolation in `phpunit.xml` risks wiping a MySQL database. Run `EnterpriseSsoTest` locally (XAMPP) or in CI/staging.

### 15.2 Browser & Security Checks

1. Open `https://<your-domain>/login` in your browser and confirm the padlock icon shows a valid certificate.
2. If `AUTH_PASSWORD_LOGIN_ENABLED` is still `true`, sign in with `admin@noorstaffing.com` / `Admin@12345!`, **immediately change the default password**, and enroll TOTP MFA at `/auth/mfa/setup`. If password login is disabled, sign in with the configured Google or Microsoft SSO account instead.
3. Verify **Site Settings** (`/administration/settings`), **Organization & Entities** (`/organization`), and **Employees, Docs & Banking** (`/employees`).
4. If migrating existing company data, restore your full `.zip` backup (with attachments) under **Site Settings -> Backup & Restore** and verify branding logos and avatars render cleanly.
5. Test **SSO Save & Login** (or verify dummy save/refresh/remove in **Site Settings -> Google & Microsoft SSO** before entering live credentials).

### 15.3 GCP Monitoring, Billing Guardrails, CUD Savings & Restore Test

- **Billing Budget Alert:** In Google Cloud Console -> **Billing -> Cost management -> Budgets & alerts**, create a monthly budget (**`$40`** for Phase 1A Lean `e2-medium`, or **`$100`** for Phase 1B `e2-standard-2`) with email thresholds at `50%`, `80%`, and `100%` to catch unexpected egress spikes early.
- **1-Year Committed Use Discount (CUD):** After 2 weeks of live operation confirming CPU and RAM headroom, purchase a **1-Year Resource-based CUD** (up to 37% off compute) to reduce `e2-medium` total cost from `~$33.41/mo` to **`~$24.36/mo`**.
- **Uptime Check & Alert:** In **Monitoring -> Uptime checks**, click **Create Uptime Check**, target `https://<your-domain>/login`, attach an email/Slack alerting policy, click **Test**, and click **Create**.
- **One-Time Snapshot & DB Restore Test (Run in Cloud Shell before onboarding users):**

```bash
gcloud compute snapshots create hrms-test-snap \
  --source-disk=hrms-prod-vm \
  --source-disk-zone=us-east1-b \
  --storage-location=us-east1

gcloud storage ls "gs://your-company-hrms-db-backups-2026/db/"
gcloud storage ls "gs://your-company-hrms-db-backups-2026/files/"
```

Download one `.sql.gz` file and test restoring it into a temporary database (`enterprise_hrms_restore_test`), verify row counts, then drop the temporary database.

### 15.4 _(Optional)_ Wiping Transactional Data Safely

Confirm `hrms:wipe-data` exists in your repo version and take a backup first:

```bash
cd /var/www/enterprise-hrms
sudo -u nginx php artisan list | grep hrms:
# Run ONLY on staging or initial empty launch after backup:
# sudo -u nginx php artisan hrms:wipe-data --force
```

---

## 16. Continuous Git Updates, Scaling Path & Troubleshooting

### 16.1 Standard Low-Downtime Update Procedure (AlmaLinux / Rocky Linux 9 / RHEL 9)

> **Notes:** Rebuilding `public/build/` in place can briefly 404 older hashed JS/CSS chunks during the build window. If pulling a private repo over SSH with `sudo`, configure a read-only deploy key in `/root/.ssh/` or pass `GIT_SSH_COMMAND="ssh -i /home/YOUR_DEPLOY_USER/.ssh/id_ed25519"`.

```bash
# 1. Pre-deploy database backup (uses /root/.my.cnf from Section 14.3, or pass -u hrms_app -p'...')
sudo mkdir -p /root/backups
sudo chmod 700 /root/backups
sudo mysqldump --defaults-extra-file=/root/.my.cnf --single-transaction enterprise_hrms \
  | gzip | sudo tee "/root/backups/enterprise_hrms_$(date +%F_%H%M).sql.gz" > /dev/null
sudo chmod 600 /root/backups/enterprise_hrms_*.sql.gz

# 2. Pull latest code
cd /var/www/enterprise-hrms
sudo git pull origin main

# 3. Install dependencies and build frontend bundle
COMPOSER_ALLOW_SUPERUSER=1 sudo composer install --no-dev --optimize-autoloader --no-interaction
COMPOSER_ALLOW_SUPERUSER=1 sudo composer dump-autoload -o
if [ -f package-lock.json ]; then sudo npm ci; else sudo npm install; fi
sudo npm run build

# 4. Restore ownership, safe modes & execute bits (before running artisan as nginx)
sudo chown -R nginx:nginx /var/www/enterprise-hrms
[ -L /var/www/enterprise-hrms/public/storage ] && sudo chown -h nginx:nginx /var/www/enterprise-hrms/public/storage
sudo find /var/www/enterprise-hrms -type d -exec chmod 755 {} +
sudo find /var/www/enterprise-hrms -type f -exec chmod 644 {} +
sudo chmod +x /var/www/enterprise-hrms/artisan
for d in /var/www/enterprise-hrms/vendor/bin /var/www/enterprise-hrms/node_modules/.bin; do
  [ -d "$d" ] && sudo find "$d" -type f -exec chmod +x {} +
done
sudo chmod 640 /var/www/enterprise-hrms/.env
sudo chmod -R 775 /var/www/enterprise-hrms/storage /var/www/enterprise-hrms/bootstrap/cache
sudo restorecon -Rv /var/www/enterprise-hrms

# 5. Run migrations & rebuild caches as the nginx user, then restart/reload services (flushes OPcache)
[ -L /var/www/enterprise-hrms/public/storage ] || sudo -u nginx php artisan storage:link
sudo -u nginx php artisan migrate --force
sudo -u nginx php artisan optimize:clear
sudo -u nginx php artisan config:cache
sudo -u nginx php artisan route:cache
sudo -u nginx php artisan view:cache
sudo systemctl restart php-fpm hrms-worker.service
sudo systemctl reload nginx
```

_(On Ubuntu/Debian, replace `nginx` with `www-data`, omit `restorecon`, and restart `php8.3-fpm` instead of `php-fpm`.)_

### 16.2 Scaling Path (200 -> 1,000 Users)

When sustained CPU exceeds 70% or RAM approaches 80%, scale in this order:

1. **Vertical Resize:** Stop the VM in GCP, change machine type (`e2-medium` -> `e2-standard-2` -> `e2-standard-4`, keeping the same static IP and boot disk), raise `innodb_buffer_pool_size` and `pm.max_children` to match, and start it back up.
2. **Offload Employee Documents:** Move `storage/app/private/documents` to a dedicated private Google Cloud Storage bucket (reduces boot disk pressure and backup size).
3. **Managed Database:** Migrate MariaDB to **Cloud SQL for MySQL** with automated daily backups and point-in-time recovery.
4. **Optional Edge CDN:** Place Cloudflare in front of your domain to absorb static asset egress across Colombia, Peru, India, Bangladesh, and the Philippines (remember **Section 13.3** trusted proxies).

### 16.3 Quick Troubleshooting Reference

- **Certbot fails with `Timeout during connect (likely firewall problem)`:** Confirm TCP ports `80` and `443` are open in BOTH the OS firewall (`firewalld`/`ufw`, if active) AND Google Cloud VPC firewall (`hrms-allow-web` + VM tags `http-server,https-server`). Verify `dig +short <domain> A` matches your `$STATIC_IP` and `dig +short <domain> AAAA` is empty if not serving IPv6.
- **Certbot fails behind Cloudflare:** Temporarily switch the DNS record in Cloudflare from **Proxied (Orange Cloud)** to **DNS only (Gray Cloud)**, re-run `sudo certbot --nginx ...`, then switch back to **Proxied** with SSL/TLS mode set to **Full (strict)** and configure trusted proxies (**Section 13.3**).
- **Switching Domains Later (e.g., `hrms.example.com` -> `hrms.com`):**
    1. Point the new domain's DNS `A` record to `$STATIC_IP` (and remove stale `AAAA` records).
    2. Update `server_name` in `/etc/nginx/conf.d/enterprise-hrms.conf` (and configure the canonical `www` -> apex redirect if using a root domain).
    3. Run `sudo certbot --nginx -d hrms.com -d www.hrms.com --redirect` (include `www` only if its DNS resolves to this server).
    4. Update `APP_URL=https://hrms.com` in `.env`, preserve `640` permissions and `nginx` ownership, then run `sudo -u nginx php artisan optimize:clear && sudo -u nginx php artisan config:cache`.
    5. Restart `php-fpm` and `hrms-worker.service`, and reload `nginx`.
    6. Update redirect URIs in Google Cloud Console and Microsoft Entra Admin Center; clear browser cookies if users hit `419 Page Expired`.
- **Updated PHP code not appearing after `git pull`:** Because `opcache.validate_timestamps = 0` is enabled for production performance, always run `sudo systemctl reload php-fpm` (or `restart php-fpm`) after deploying code updates.
- **GCS backup script fails with `Insufficient Permission` / `403`:** Confirm the VM includes the `storage-rw` OAuth scope (or `cloud-platform`) and its attached service account holds `roles/storage.objectAdmin` on `gs://${BUCKET_NAME}` (**Section 3.5**).
- **Locked out of SSH after deleting `default-allow-ssh`:** Verify your Google account has `roles/iap.tunnelResourceAccessor`, the VM carries tag `hrms-iap-ssh`, and connect with `gcloud compute ssh hrms-prod-vm --zone=us-east1-b --tunnel-through-iap`.
- **`502 Bad Gateway` from Nginx:** Check `sudo systemctl status php-fpm` and verify `listen.acl_users` includes `nginx` in `/etc/php-fpm.d/www.conf` on RHEL/Rocky 9, or verify `/run/php/php8.3-fpm.sock` matches your installed PHP version on Ubuntu/Debian.
- **`Address family not supported by protocol` during `nginx -t`:** IPv6 is disabled on the VM kernel—remove `listen [::]:80;` and `listen [::]:443 ssl;` from your Nginx config.
- **`Permission denied` on `storage/logs/laravel.log`, `artisan`, or `vite`:** Re-apply ownership (`chown -R nginx:nginx` / `www-data:www-data`), restore `+x` on `artisan`, `vendor/bin/*`, and `node_modules/.bin/*`, and run `restorecon -Rv /var/www/enterprise-hrms` on RHEL/Rocky 9.
- **HTTP 500 on First Load (`No application encryption key has been specified`):** Ensure `APP_KEY=` exists in `.env`, run `sudo -u nginx php artisan key:generate --force`, rebuild `sudo -u nginx php artisan config:cache`, and reload `php-fpm`.
- **HTTP 500 on Session Initialization (`SessionManager->createDatabaseDriver()`):** Confirm `sudo setsebool -P httpd_can_network_connect_db 1` is active on RHEL/Rocky Linux and the `sessions` table exists in `enterprise_hrms`.
- **Migration Error `1067 Invalid default value` on MariaDB 10.5:** Confirm `explicit_defaults_for_timestamp = 1` is set under `[mysqld]` in `/etc/my.cnf.d/99-hrms-tuning.cnf` and restart `mariadb`. **WARNING:** Run `php artisan migrate:fresh --seed --force` **ONLY on a brand-new, empty database with NO real data**—`migrate:fresh` drops every table and permanently destroys all data.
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
