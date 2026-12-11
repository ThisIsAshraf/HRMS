# Enterprise HRMS — Multi-Country Workforce, Payroll & Governance Platform

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/Laravel-13.17-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 13.17">
  <img src="https://img.shields.io/badge/Vue.js-3.5-4FC08D?style=for-the-badge&logo=vuedotjs&logoColor=white" alt="Vue 3.5">
  <img src="https://img.shields.io/badge/Inertia.js-3.11-9553E9?style=for-the-badge" alt="Inertia.js 3.11">
  <img src="https://img.shields.io/badge/TypeScript-6.0-3178C6?style=for-the-badge&logo=typescript&logoColor=white" alt="TypeScript 6.0">
  <img src="https://img.shields.io/badge/Tailwind_CSS-4.3-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white" alt="Tailwind CSS 4.3">
  <img src="https://img.shields.io/badge/REST_API-v1_%2B_HMAC_Webhooks-0F172A?style=for-the-badge" alt="REST API v1">
</p>

**Noor Staffing Group (NSG) Enterprise HRMS** is a multi-country Human Resource Management, Payroll, Leave & Attendance, Recruitment (ATS), Onboarding & Offboarding, Performance & Training, Expense Reimbursement, Employee Self-Service (ESS), and Governance platform built on **Laravel 13**, **PHP 8.3**, **Vue 3**, **Inertia.js**, and **TypeScript**.

Designed as a **Domain-Driven Modular Monolith** across **18 bounded domains** (`app/Domains/`), the platform supports multi-country legal entities (`USA`, `Bangladesh`, `Philippines`, `India`, `Peru`, `Colombia`), localized timezones and currencies, hierarchical RBAC + legal-entity scope isolation, TOTP Multi-Factor Authentication (MFA), OAuth2/OIDC Single Sign-On (Google Workspace, Microsoft Entra ID, Okta), encrypted PII and private document vaults, dynamic multi-step approval workflows, immutable security audit trails, and a 28-endpoint **REST API v1 + Queued HMAC-SHA256 Webhook** engine for ERP, Mobile Apps, POS terminals, and Inventory/WMS integrations.

---

## Table of Contents

1. [Core Platform Capabilities](#1-core-platform-capabilities)
2. [Technology Stack](#2-technology-stack)
3. [Architecture & Repository Structure](#3-architecture--repository-structure)
4. [Quick Start — Local Development (Windows / XAMPP / macOS / Linux)](#4-quick-start--local-development-windows--xampp--macos--linux)
5. [Default Seeded Accounts & Verification](#5-default-seeded-accounts--verification)
6. [Documentation Suite (`docs/`)](#6-documentation-suite-docs)
7. [REST API v1 & Webhook Integration Quickstart](#7-rest-api-v1--webhook-integration-quickstart)
8. [Testing, Static Analysis & CLI Maintenance](#8-testing-static-analysis--cli-maintenance)
9. [Production Deployment](#9-production-deployment)
10. [License](#10-license)

---

## 1. Core Platform Capabilities

- **3-Mode Unified Portal Switcher (`AppLayout.vue`):** Instant role-aware switching between **Global HR (`Global Administration Portal`)**, **Manager (`Manager Portal`)**, and **My ESS (`Employee Self-Service Portal`)** without re-authenticating.
- **Multi-Country Organization & Legal Entity Isolation:** Hierarchical `OrganizationGroup` → `Company` → `LegalEntity` → `Branch` → `Department` → `Team` / `CostCentre` / `JobPosition` structure with strict query-level and authorization-level entity scope enforcement (`ScopeAuthorizationService`).
- **Employee 360° Lifecycle & Encrypted Vaults:** Full onboarding wizard (`/employees/create`), bulk CSV import, effective-dated transfers/promotions, reporting manager hierarchies, probation tracking, contracts, masked/encrypted international banking with split payroll payment instructions, and SHA-256 versioned private document storage (`DocumentManagementService`) served via temporary signed URLs.
- **Time, Attendance & 3-Tier Paid Holidays:** UTC + local `work_timezone` clock-in/out punches, shift rosters, attendance punch corrections, overtime requests, timesheets, leave accrual/upfront policies, carry-forward, leave encashments, and working-day calculations excluding configured weekends and **Company-Wide**, **Country / Legal Entity**, and **Branch-Specific** paid holidays.
- **Multi-Country Compensation & Payroll Engine (`MultiCountryStatutoryEngine`):** Country-specific statutory tax and social security calculators (`USA`, `BGD`, `PHL`, `IND`, `PER`, `COL`), recurring salary components, off-cycle adjustments, payroll batch runs, CSV bank exports, and printable itemized payslips.
- **ATS Recruitment, Onboarding & Offboarding:** Job requisitions & openings, candidate CV vault, pipeline stage progression, interview scheduling, job offers, 1-click offer-to-hire onboarding, IT equipment tracking, resignations, terminations, exit interviews, departmental exit clearances, and full & final settlement calculators.
- **Performance, Training & Multi-Receipt Expenses:** Appraisal review cycles, weighted self/manager ratings, KPI goals, PIPs, development plans, skills matrices, compliance training courses/sessions, certifications, and two-tier (Manager + Finance) receipt-backed expense claims queued directly into payroll reimbursement.
- **Dynamic Workflows, Delegations & Custom Fields:** Versioned multi-step conditional approval workflows (`WorkflowEngineService`), date-bounded out-of-office approval delegations, and country/entity-scoped custom schema fields (`CustomFieldService`).
- **Enterprise Security, Compliance & White-Label Settings:** TOTP 2FA (`google2fa-laravel` + QR codes), OAuth2/OIDC SSO (`laravel/socialite`), immutable audit & PII access logs, 8-tab **Site Settings** (Global ID prefix `org_prefix`, branding/colors, multi-country timezones, FX currency rates, module toggles & `per_page`, SMTP + corporate email signature, API & webhook manager, and SHA-256 JSON snapshot backups).
- **External REST API v1 & Queued Webhooks (`/api/v1`):** 28 scoped endpoints with `Bearer` / `X-API-Key` authentication, per-client rate limiting, IP allowlists, legal-entity scoping, 24-hour `Idempotency-Key` replay safety, and asynchronous `HMAC-SHA256` signed webhooks (`DeliverIntegrationWebhookJob`).

---

## 2. Technology Stack

| Layer                   | Technologies                                                                                                                                            |
| :---------------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Backend**             | PHP `^8.3` (`strict_types=1`), Laravel `^13.17`, Inertia.js Laravel `^3.8`, Tightenco Ziggy `^2.7`                                                      |
| **Frontend**            | Vue `^3.5.47`, `@inertiajs/vue3` `^3.11.0`, TypeScript `^6.0.3`, Tailwind CSS `^4.3.5`, Reka UI `^2.12.0`, `@lucide/vue`, Pinia `^4.1.0`, Vite `^8.0.0` |
| **Database & Queues**   | MySQL 8.0+ / MariaDB 10.11+ (InnoDB ACID transactions), Laravel Database Queue & Cache                                                                  |
| **Security & Auth**     | `pragmarx/google2fa-laravel` `^3.0`, `bacon/bacon-qr-code` `^3.1`, `laravel/socialite` `^5.33`, Laravel `Crypt` & `URL::temporarySignedRoute`           |
| **Documents & Exports** | `barryvdh/laravel-dompdf` `^3.1` (PDF), `maatwebsite/excel` `^4.0` (`.xlsx` & CSV)                                                                      |
| **Testing & QA**        | PHPUnit `^12.5.12` (23 Feature Test Suites), Larastan / PHPStan `^3.16`, `vue-tsc` `^3.4.1`, Laravel Pint `^1.27`                                       |

---

## 3. Architecture & Repository Structure

```text
enterprise-hrms/
├── app/
│   ├── Console/Commands/            # Custom Artisan CLI commands (hrms:wipe-data)
│   ├── Domains/                     # 18 Bounded Domain Modules (Models, Services, Calculators)
│   │   ├── Administration/          # RBAC, ScopeAuthorizationService, SystemSettingsService, CustomFields
│   │   ├── Attendance/              # Shifts, AttendanceRecord, AttendanceManagementService
│   │   ├── Banking/                 # Encrypted bank accounts & split payment instructions
│   │   ├── Compensation/            # SalaryStructure & EmployeeCompensation
│   │   ├── Documents/               # Private SHA-256 versioned document vault
│   │   ├── EmployeeCore/            # Employment, Assignments, Managers, Probation, Termination
│   │   ├── Expenses/                # Multi-item receipt expense claims & reimbursements
│   │   ├── Identity/                # Global Person, Users, MFA, SSO Identities
│   │   ├── Leave/                   # Leave policies, quotas, carry-forward, encashment, 3-tier holidays
│   │   ├── OnboardingOffboarding/   # Checklists, IT assets, exit clearances, final settlements
│   │   ├── Organization/            # Groups, Companies, LegalEntities, Branches, Departments, Teams
│   │   ├── Payroll/                 # Payroll runs, payslips & MultiCountryStatutoryEngine
│   │   ├── Performance/             # Appraisal cycles, reviews, KPIs, PIPs, development plans
│   │   ├── Recruitment/             # Requisitions, openings, candidates, interviews, offers
│   │   ├── Reporting/               # Cross-module BI analytics & export dataset builders
│   │   ├── Shared/                  # BaseDomainModel (UUID & UTC conventions)
│   │   ├── Training/                # Courses, sessions, enrollments, certifications, skills
│   │   └── Workflow/                # Conditional multi-step approval engine & delegations
│   ├── Http/
│   │   ├── Controllers/             # 15 Web Domain Controllers + Api/V1/IntegrationApiController
│   │   └── Middleware/              # HandleInertiaRequests & AuthenticateApiClient
│   ├── Jobs/                        # DeliverIntegrationWebhookJob (Queued HMAC-SHA256 webhooks)
│   └── Services/                    # IntegrationWebhookService
├── bootstrap/                       # Laravel 13 app.php & provider registration
├── database/
│   ├── migrations/                  # 20 chronological schema migrations
│   └── seeders/                     # DatabaseSeeder (countries, roles, permissions, demo org)
├── docs/                            # Complete technical, API, deployment & role user guides
├── public/                          # Front controller (index.php) & compiled Vite assets (build/)
├── resources/js/
│   ├── Layouts/AppLayout.vue        # 3-Mode Portal Switcher & dynamic branded SPA shell
│   ├── Pages/                       # 20 Vue 3 + TypeScript Inertia pages
│   └── components/                  # FileDropzone, ModuleSectionSwitcher & Reka UI primitives
├── routes/
│   ├── web.php                      # Web UI & Inertia routes
│   ├── api.php                      # External REST API v1 routes (/api/v1/*)
│   └── console.php                  # Artisan console schedule
└── tests/Feature/                   # 23 automated PHPUnit integration & security test suites
```

---

## 4. Quick Start — Local Development (Windows / XAMPP / macOS / Linux)

### Prerequisites

- **PHP 8.3+** with extensions: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`
- **Composer 2.x**
- **Node.js 20+ & NPM**
- **MySQL 8.0+ or MariaDB 10.11+**

### Installation Steps

```bash
# 1. Clone the repository
git clone [https://github.com/ThisIsAshraf/HRMS.git](https://github.com/ThisIsAshraf/HRMS.git) enterprise-hrms
cd enterprise-hrms

# 2. Install PHP & Node dependencies
composer install
npm install

# 3. Configure environment & application key
cp .env.example .env
php artisan key:generate

# 4. Configure your MySQL/MariaDB credentials in .env, then migrate & seed
php artisan migrate --seed

# 5. Create storage symlink & build frontend assets
php artisan storage:link
npm run build

# 6. Start the local server (plus queue worker in a second terminal for webhooks)
php artisan serve --port=8000
php artisan queue:work
```

Open **`http://localhost:8000/login`** in your browser.

---

## 5. Default Seeded Accounts & Verification

After running `php artisan migrate --seed`, sign in using the seeded Global Super Administrator account:

- **Login URL:** `http://localhost:8000/login`
- **Email:** `admin@noorstaffing.com`
- **Password:** `Admin@12345!` _(change immediately in production)_

---

## 6. Documentation Suite (`docs/`)

Comprehensive operational, developer, and deployment documentation is maintained in the `docs/` directory[cite: 2]:

| Guide                                         | Path                                                                                                         | Audience & Coverage                                                                                                                                               |
| :-------------------------------------------- | :----------------------------------------------------------------------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Technical & Architectural Documentation**   | [`docs/Technical & Architectural Documentation.md`](docs/Technical%20%26%20Architectural%20Documentation.md) | Complete file-by-file map, request lifecycle, 18 bounded domains, 20 migrations, and permission matrix[cite: 2].                                                  |
| **REST API v1 & Webhook Integration Guide**   | [`docs/API_GUIDE.md`](docs/API_GUIDE.md)                                                                     | All 28 `/api/v1` endpoints, system presets (`ERP`, `Mobile`, `POS`, `Inventory`), idempotency keys, HMAC-SHA256 webhook verification, and Postman setup[cite: 2]. |
| **Global Admin & System Administrator Guide** | [`docs/ADMIN_GLOBAL_ADMIN_GUIDE.md`](docs/ADMIN_GLOBAL_ADMIN_GUIDE.md)                                       | Step-by-step walkthrough of all 17 pages, 8 Site Settings tabs, RBAC/scopes, workflows, backups, and CLI tools[cite: 2].                                          |
| **HR Operators, Leads & Managers Guide**      | [`docs/USER_MANAGER_HR_GUIDE.md`](docs/USER_MANAGER_HR_GUIDE.md)                                             | Scoped operational guide for approvals, hiring/onboarding, attendance, payroll, appraisals, and expenses[cite: 2].                                                |
| **Employee Self-Service (ESS) Guide**         | [`docs/EMPLOYEE_ESS_GUIDE.md`](docs/EMPLOYEE_ESS_GUIDE.md)                                                   | Employee guide for self-service hub, attendance punches, leave requests, payslips, goals, expenses, and 2FA[cite: 2].                                             |
| **Production Deployment Guide**               | [`docs/DEPLOYMENT_GUIDE.md`](docs/DEPLOYMENT_GUIDE.md)                                                       | End-to-end production setup for AlmaLinux 9 / Rocky Linux 9 / Ubuntu LTS (Nginx, PHP-FPM, SELinux, HTTPS, systemd workers, cron)[cite: 2].                        |

---

## 7. REST API v1 & Webhook Integration Quickstart

1. Sign in as Global Admin and open **`/administration/settings?tab=api`**.
2. Choose an **External System Preset** (`Universal`, `ERP & Accounting`, `Mobile App`, `POS Terminal`, or `Inventory / WMS`), configure scopes, optional legal-entity restrictions, and an optional **Webhook URL**, then click **Generate API Key**.
3. Copy the one-time `{prefix}_live_...` token and `whsec_...` HMAC secret, then test connectivity:

```bash
TOKEN="nsg_live_YOUR_GENERATED_TOKEN"

# Verify token capabilities, granted scopes & entity scope
curl -s -H "Authorization: Bearer $TOKEN" "http://localhost:8000/api/v1/health"

# Fetch paginated employees
curl -s -H "Authorization: Bearer $TOKEN" "http://localhost:8000/api/v1/employees?per_page=25"

# Submit an idempotent POS clock-in punch
curl -s -X POST "http://localhost:8000/api/v1/attendance/clock" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: pos-dhk-01-20261211-0800" \
  -d '{"employee_number":"NSG-EMP-10001","action":"clock_in","source":"pos_terminal_01"}'
```

---

## 8. Testing, Static Analysis & CLI Maintenance

```bash
# Run all 23 PHPUnit feature & integration test suites
php artisan test

# Run TypeScript & Vue 3 type checks
npx vue-tsc --noEmit

# Run Larastan (PHPStan) static analysis
./vendor/bin/phpstan analyse

# Wipe transactional/company records while keeping settings, users & RBAC intact
php artisan hrms:wipe-data --force
```

---

## 9. Production Deployment

Full step-by-step instructions for deploying on **AlmaLinux 9 / Rocky Linux 9 / RHEL 9** and **Ubuntu 22.04/24.04 LTS**—including Nginx configuration, PHP-FPM tuning, SELinux contexts, `systemd` queue workers (`hrms-worker.service`), and scheduled cron backups—are documented in [`docs/DEPLOYMENT_GUIDE.md`](docs/DEPLOYMENT_GUIDE.md)[cite: 2].

---

## 10. License

This software is proprietary to **Noor Staffing Group** and built on the [Laravel Framework](https://laravel.com) (MIT Licensed).
