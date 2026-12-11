# Enterprise HRMS — REST API v1 & Webhook Integration Guide

**System:** Enterprise HRMS (Multi-Country Workforce, Payroll, Attendance, Recruitment, Talent & Governance Platform)  
**API Version:** `v1` (`1.0.0`)  
**Stack:** Laravel 13, Inertia.js (Vue 3 + TypeScript), MySQL 8.0+ / MariaDB 10.11+  
**Environments:** Local Development (`Windows / XAMPP / Artisan Serve`) & Production (`AlmaLinux 9 / Rocky Linux 9 / Ubuntu LTS / Nginx + PHP-FPM`)  
**Authentication:** Bearer API Token (`Authorization: Bearer <token>` or `X-API-Key: <token>`, `SHA-256` hashed, Granular Scope & Legal Entity Isolated, Sliding-Window Rate-Limited)  
**Webhooks:** Outbound Asynchronous Queued Events (`DeliverIntegrationWebhookJob`) with HMAC-SHA256 Payload Signatures (`X-HRMS-Signature-256`)  
**Data Format:** JSON (`application/json`)

---

## Table of Contents

1. [Architecture & Base URLs](#1-architecture--base-urls)
2. [Authentication, RBAC Scopes, Entity Isolation & Security Controls](#2-authentication-rbac-scopes-entity-isolation--security-controls)
3. [Standard Response Envelopes, Headers & HTTP Status Codes](#3-standard-response-envelopes-headers--http-status-codes)
4. [Pagination, Filtering, Idempotency & Date Formats](#4-pagination-filtering-idempotency--date-formats)
5. [Outbound HMAC-SHA256 Webhooks & Signature Verification](#5-outbound-hmac-sha256-webhooks--signature-verification)
6. [Postman Environment & Collection Setup](#6-postman-environment--collection-setup)
7. [Complete Endpoint Reference (`/api/v1`)](#7-complete-endpoint-reference-apiv1)
    - [7.1 System Health & Client Capabilities (`/health`, `/client/capabilities`)](#71-system-health--client-capabilities-health-clientcapabilities)
    - [7.2 Mobile ESS Authentication & Self Profile (`/auth/mobile-login`, `/me`)](#72-mobile-ess-authentication--self-profile-authmobile-login-me)
    - [7.3 Organization Hierarchy (`/organization/*`)](#73-organization-hierarchy-organization)
    - [7.4 Employees & Lifecycle Mutations (`/employees`)](#74-employees--lifecycle-mutations-employees)
    - [7.5 Attendance, Shifts, Holidays, Timesheets & Overtime (`/attendance/*`)](#75-attendance-shifts-holidays-timesheets--overtime-attendance)
    - [7.6 Leave Balances, Requests & Approvals (`/leave/*`)](#76-leave-balances-requests--approvals-leave)
    - [7.7 Unified Workflow Approvals Inbox (`/approvals`)](#77-unified-workflow-approvals-inbox-approvals)
    - [7.8 Compensation & Payroll Runs (`/payroll/*`)](#78-compensation--payroll-runs-payroll)
    - [7.9 Expense Claims & Reimbursements (`/expenses/*`)](#79-expense-claims--reimbursements-expenses)
    - [7.10 Recruitment, Applications & Offboarding Clearances (`/recruitment/*`)](#710-recruitment-applications--offboarding-clearances-recruitment)
    - [7.11 Performance Goals, Certifications & BI Analytics (`/talent/*`, `/reports/*`)](#711-performance-goals-certifications--bi-analytics-talent-reports)
8. [cURL Quick-Reference Examples (Localhost & Production)](#8-curl-quick-reference-examples-localhost--production)
9. [Server Routing, Queue Workers & Troubleshooting](#9-server-routing-queue-workers--troubleshooting)

---

## 1. Architecture & Base URLs

The REST API v1 layer is isolated inside `routes/api.php`, `app/Http/Middleware/AuthenticateApiClient.php`, `app/Http/Controllers/Api/V1/IntegrationApiController.php`, `app/Services/IntegrationWebhookService.php`, and `app/Jobs/DeliverIntegrationWebhookJob.php`. It shares the core domain services (`EmployeeLifecycleService`, `AttendanceManagementService`, `LeaveManagementService`, `ExpenseManagementService`, `RecruitmentService`, `WorkflowEngineService`, `SystemSettingsService`) with the Inertia.js web application so every API mutation executes inside ACID database transactions, enforces foreign-key integrity, respects multi-country timezone rules, generates sequential document numbers using the configured Global Prefix (`{PREFIX}-EXP-2026-0001`), enforces legal-entity isolation, and records immutable audit trail entries.

| Environment                     | Host / Stack                                    | Base API URL                                     |
| :------------------------------ | :---------------------------------------------- | :----------------------------------------------- |
| **Local Development (Artisan)** | Windows XAMPP (`php artisan serve --port=8000`) | `http://localhost:8000/api/v1`                   |
| **Local Development (Apache)**  | Windows XAMPP (`Apache / PHP`)                  | `http://localhost/enterprise-hrms/public/api/v1` |
| **Production Server**           | Linux (`Nginx / PHP-FPM` with HTTPS)            | `https://<YOUR_SERVER_IP_OR_DOMAIN>/api/v1`      |

### Required & Optional HTTP Headers

| Header            | Value                          | Required On                                                            |
| :---------------- | :----------------------------- | :--------------------------------------------------------------------- |
| `Authorization`   | `Bearer <prefix>_live_<token>` | All `/api/v1/*` endpoints (or use `X-API-Key`)                         |
| `X-API-Key`       | `<prefix>_live_<token>`        | Alternative header if `Authorization` is stripped by an upstream proxy |
| `Accept`          | `application/json`             | All endpoints                                                          |
| `Content-Type`    | `application/json`             | All `POST` and `PATCH` requests                                        |
| `Idempotency-Key` | `<unique-client-uuid-or-key>`  | Optional on `POST` write endpoints to prevent duplicate processing     |

---

## 2. Authentication, RBAC Scopes, Entity Isolation & Security Controls

### 2.1 Issuing & Managing API Keys in the Admin Panel

API integration clients are managed exclusively by authorized administrators in the Admin Panel under:

- **Local:** `http://localhost:8000/administration/settings?tab=api`
- **Production:** `https://<YOUR_SERVER_IP_OR_DOMAIN>/administration/settings?tab=api`

When an administrator generates a new API key:

1. Select an **External System Preset** (`Universal / Custom App`, `ERP & Accounting System`, `Mobile App (ESS / Field / Approvals)`, `POS Terminal / Store Shifts`, or `Inventory / Warehouse (WMS)`) to pre-select recommended permission scopes and webhook events.
2. Optionally restrict the client to specific **Allowed Legal Entities** (leave unchecked for unrestricted multi-country access).
3. A cryptographically random API token (`{org_prefix}_live_...`) and optional HMAC webhook secret (`whsec_...`) are generated and displayed **once** in the top copy banner.
4. Only the `SHA-256` hash (`key_hash`) and short prefix (`key_prefix`) are persisted in the `api_clients` table.
5. Every incoming API call is logged in `audit_logs` (`action = 'api.<METHOD> (<STATUS>)'`, `auditable_type = '<Client Name> [/<path>]'`, `ip_address`, `user_agent`, `occurred_at`) and can be inspected or exported as CSV under **API Request Telemetry**.

### 2.2 External System Presets

| System Preset (`system_type`) | Auto-Selected Scopes                                                                                               | Auto-Selected Webhook Events              | Primary Use Case                                                     |
| :---------------------------- | :----------------------------------------------------------------------------------------------------------------- | :---------------------------------------- | :------------------------------------------------------------------- |
| `universal`                   | `org:read`, `employees:read`, `attendance:read`, `attendance:write`, `leave:read`, `payroll:read`, `expenses:read` | `*`                                       | Custom middleware, iPaaS, or multi-module orchestration              |
| `erp`                         | `org:read`, `employees:read`, `payroll:read`, `expenses:read`, `expenses:write`                                    | `expense.submitted`                       | SAP, Oracle NetSuite, Odoo, Dynamics 365 GL & AP sync                |
| `mobile`                      | `employees:read`, `attendance:read`, `attendance:write`, `leave:read`, `leave:write`, `expenses:write`             | `attendance.punched`, `expense.submitted` | iOS/Android Employee Self-Service & Manager Approvals                |
| `pos`                         | `org:read`, `employees:read`, `attendance:read`, `attendance:write`                                                | `attendance.punched`                      | Retail/restaurant POS terminal shift punches & rosters               |
| `inventory`                   | `org:read`, `employees:read`, `expenses:read`, `expenses:write`                                                    | `expense.submitted`                       | WMS / IT Asset custodian lookup, offboarding checks & field expenses |

### 2.3 Granular Permission Scopes (`api_clients.scopes`)

| Scope               | Grants Access To                                                                                                                                                    |
| :------------------ | :------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `org:read`          | `GET /organization/entities`, `GET /organization/branches`, `GET /organization/departments`, `GET /organization/cost-centres`                                       |
| `employees:read`    | `GET /employees`, `GET /employees/{uuid}`, `POST /auth/mobile-login`, `GET /me`, `GET /recruitment/offboardings`, `GET /talent/goals`, `GET /talent/certifications` |
| `employees:write`   | `POST /employees`, `PATCH /employees/{uuid}`, `POST /employees/{uuid}/terminate`                                                                                    |
| `attendance:read`   | `GET /attendance/shifts`, `GET /attendance/holidays`, `GET /attendance/records`, `GET /attendance/timesheets`, `GET /attendance/overtime`                           |
| `attendance:write`  | `POST /attendance/clock`, `POST /attendance/bulk-punches`, `POST /attendance/timesheets`, `POST /attendance/overtime`                                               |
| `leave:read`        | `GET /leave/balances`, `GET /leave/requests`                                                                                                                        |
| `leave:write`       | `POST /leave/requests`                                                                                                                                              |
| `leave:approve`     | `POST /leave/requests/{uuid}/decide`                                                                                                                                |
| `approvals:read`    | `GET /approvals`                                                                                                                                                    |
| `approvals:write`   | `POST /approvals/{uuid}/act`                                                                                                                                        |
| `payroll:read`      | `GET /payroll/runs`, `GET /payroll/runs/{uuid}/payslips`                                                                                                            |
| `expenses:read`     | `GET /expenses/claims`                                                                                                                                              |
| `expenses:write`    | `POST /expenses/claims`                                                                                                                                             |
| `expenses:approve`  | `POST /expenses/claims/{uuid}/decide`                                                                                                                               |
| `recruitment:read`  | `GET /recruitment/openings`                                                                                                                                         |
| `recruitment:write` | `POST /recruitment/applications`                                                                                                                                    |
| `reports:export`    | `GET /reports/headcount`, `GET /reports/payroll-summary`                                                                                                            |
| `*` or `admin:*`    | Full unrestricted access across all `/api/v1` endpoints                                                                                                             |

### 2.4 Legal Entity Scope Isolation, IP Allowlisting, Expiration & Rate Limiting

- **Legal Entity Scope (`legal_entity_ids`):** Optional JSON array of `legal_entities.id` values. When configured, all `GET` list and detail queries automatically filter results to those legal entities, and any `POST`/`PATCH` targeting an employee or entity outside that list returns `403 entity_forbidden` or `404 not_found`.
- **IP Allowlist (`ip_allowlist`):** Optional comma-separated IPv4/IPv6 list (e.g., `192.168.1.10, 10.0.0.25`). Requests originating from unlisted IPs return `403 ip_forbidden`.
- **Token Expiration (`expires_at`):** Optional UTC expiration timestamp (`YYYY-MM-DD 23:59:59`). Expired tokens return `401 token_expired`.
- **Sliding-Window Rate Limiting (`rate_limit_per_min`):** Per-client 60-second rate limiter (default `120` requests/minute). Exceeding the threshold returns `429 rate_limited` with `Retry-After` response headers.

---

## 3. Standard Response Envelopes, Headers & HTTP Status Codes

### 3.1 Paginated List Response (`200 OK`)

All collection endpoints return a uniform `data` array and `meta` block containing pagination counters, active legal-entity scope, and server UTC timestamp:

```json
{
    "data": [
        {
            "id": 1,
            "uuid": "550e8400-e29b-41d4-a716-446655440000",
            "employee_number": "NSG-EMP-10001",
            "status": "active",
            "hire_date": "2026-01-15",
            "work_timezone": "Asia/Dhaka",
            "legal_entity_id": 1,
            "legal_entity_code": "LE-BD-01",
            "branch_id": 1,
            "branch_code": "BR-DHK-HQ",
            "branch_name": "Dhaka Headquarters",
            "department_id": 1,
            "department_code": "ENG",
            "department_name": "Engineering",
            "position_title": "Software Engineer",
            "first_name": "Amina",
            "last_name": "Rahman",
            "preferred_name": "Amina",
            "work_email": "amina.rahman@noorstaffing.com",
            "mobile_phone": "+8801711000001"
        }
    ],
    "meta": {
        "pagination": {
            "current_page": 1,
            "per_page": 25,
            "total": 142,
            "last_page": 6,
            "from": 1,
            "to": 25
        },
        "entity_scope": "all_entities",
        "server_time_utc": "2026-12-11T12:30:00+00:00"
    }
}
```

### 3.2 Single Resource or Mutation Response (`200 OK`, `201 Created`)

```json
{
    "message": "Attendance punch recorded.",
    "data": {
        "employee_number": "NSG-EMP-10001",
        "action": "clock_in",
        "occurred_at_utc": "2026-12-11 08:00:00",
        "work_timezone": "Asia/Dhaka",
        "record": {
            "id": 412,
            "employment_id": 1,
            "work_date": "2026-12-11",
            "clock_in_at_utc": "2026-12-11 08:00:00",
            "status": "present"
        }
    }
}
```

### 3.3 Error Response (`4xx` / `5xx`)

```json
{
    "error": "insufficient_scope",
    "message": "Missing required API scope: attendance:write."
}
```

### 3.4 HTTP Status & Error Code Reference

| HTTP Status | Error Code                                                                        | Cause                                                                                  |
| :---------- | :-------------------------------------------------------------------------------- | :------------------------------------------------------------------------------------- |
| `200`       | —                                                                                 | Request succeeded                                                                      |
| `201`       | —                                                                                 | Resource created (`POST` write mutations)                                              |
| `401`       | `unauthorized`                                                                    | Missing `Authorization: Bearer` or `X-API-Key` header                                  |
| `401`       | `invalid_token`                                                                   | Token hash not found in `api_clients` or client is paused (`is_active = 0`)            |
| `401`       | `token_expired`                                                                   | Token `expires_at` timestamp has passed                                                |
| `401`       | `invalid_credentials`                                                             | Invalid email or password on `POST /auth/mobile-login`                                 |
| `403`       | `ip_forbidden`                                                                    | Client IP address is not listed in `ip_allowlist`                                      |
| `403`       | `insufficient_scope`                                                              | API client lacks the required permission scope for the route                           |
| `403`       | `entity_forbidden`                                                                | Target legal entity is outside `legal_entity_ids` assigned to the client               |
| `404`       | `not_found`                                                                       | Requested UUID, employee number, or record does not exist or is out of scope           |
| `409`       | `idempotency_conflict`                                                            | `Idempotency-Key` was already used with a different HTTP method, path, or JSON payload |
| `422`       | `validation_error` / `invalid_entity` / `invalid_org_unit` / `invalid_leave_type` | Missing required fields or unknown entity/branch/department/position/leave type code   |
| `429`       | `rate_limited`                                                                    | Client exceeded `rate_limit_per_min` within 60 seconds (`Retry-After` header included) |

---

## 4. Pagination, Filtering, Idempotency & Date Formats

- **Pagination Query Parameters:**
    - `page` — `1`-indexed page number (default `1`, minimum `1`).
    - `per_page` — Items per page (`1`–`100`; defaults to the global `per_page` setting configured in **Site Settings → Pages & Pagination Manager**).
- **Idempotency Keys (`Idempotency-Key` Header):**
    - Supported on all `POST` write endpoints (`/attendance/clock`, `/attendance/bulk-punches`, `/employees`, `/leave/requests`, `/expenses/claims`, `/attendance/timesheets`, `/attendance/overtime`, `/recruitment/applications`).
    - Replaying an identical request with the same `Idempotency-Key` within 24 hours returns the cached HTTP status and JSON body with `X-Idempotent-Replay: true` without creating duplicate database records.
    - Reusing the same `Idempotency-Key` with a modified payload returns `409 idempotency_conflict`.
- **Dates, Timestamps & Global Prefix Convention (`{PREFIX}`):**
    - Date-only fields (`hire_date`, `start_date`, `end_date`, `expense_date`, `last_working_date`) use ISO `YYYY-MM-DD` (e.g., `2026-12-11`).
    - Datetime fields (`occurred_at_utc`, `created_at`) use UTC `YYYY-MM-DD HH:MM:SS` or ISO-8601 (`2026-12-11T08:00:00+00:00`).
    - Generated document identifiers follow your configured **Global Organization Prefix** (e.g., `NSG-EMP-10001`, `NSG-PAY-2026-0001`, `NSG-EXP-2026-0001`).

---

## 5. Outbound HMAC-SHA256 Webhooks & Signature Verification

When an API client is configured with a **Webhook URL** in **Site Settings → API Keys & RBAC**, the HRMS dispatches queued JSON events via `DeliverIntegrationWebhookJob` with `3` automatic retry attempts and `10`-second backoff.

### 5.1 Supported Webhook Events

| Event Name            | Triggered When                                                         | Primary Integration Consumers                               |
| :-------------------- | :--------------------------------------------------------------------- | :---------------------------------------------------------- |
| `integration.ping`    | Administrator clicks **Ping** on the API client in Settings            | Setup & endpoint connectivity verification                  |
| `employee.hired`      | `POST /api/v1/employees` creates a new employment                      | ERP master data, Active Directory, IT Asset provisioning    |
| `employee.updated`    | `PATCH /api/v1/employees/{uuid}` updates profile or status             | ERP employee sync, directory updates                        |
| `employee.terminated` | `POST /api/v1/employees/{uuid}/terminate` processes exit               | Inventory/IT Asset return clearance, access revocation, ERP |
| `attendance.punched`  | `POST /api/v1/attendance/clock` records clock-in or clock-out          | POS shift monitor, payroll timesheet sync                   |
| `leave.decided`       | `POST /api/v1/leave/requests/{uuid}/decide` approves or rejects leave  | POS roster scheduler, mobile push notifications             |
| `expense.submitted`   | `POST /api/v1/expenses/claims` submits a new expense claim             | ERP Accounts Payable, finance approval queue                |
| `expense.decided`     | `POST /api/v1/expenses/claims/{uuid}/decide` approves or rejects claim | ERP AP posting, mobile push notifications                   |

### 5.2 Outbound Webhook HTTP Headers & Payload Envelope

```http
POST [https://erp.example.com/webhooks/hrms](https://erp.example.com/webhooks/hrms) HTTP/1.1
Content-Type: application/json
X-HRMS-Event: employee.hired
X-HRMS-Timestamp: 2026-12-11T12:45:00+00:00
X-HRMS-Signature-256: sha256=9f86d081884c7d659a2feaa0c55ad015a3bf4f1b2b0b822cd15d6c15b0f00a08
```

```json
{
    "event": "employee.hired",
    "timestamp_utc": "2026-12-11T12:45:00+00:00",
    "client_uuid": "8b3c1a90-4f2d-4a8e-9c12-77a1b2c3d4e5",
    "data": {
        "uuid": "550e8400-e29b-41d4-a716-446655440000",
        "employee_number": "NSG-EMP-10042",
        "legal_entity_code": "LE-BD-01",
        "first_name": "Amina",
        "last_name": "Rahman"
    }
}
```

### 5.3 Verifying Webhook Signatures (Node.js & PHP Examples)

Compute `HMAC-SHA256` over `"{X-HRMS-Timestamp}.{raw_request_body}"` using your client's `whsec_...` secret and compare using constant-time comparison against `X-HRMS-Signature-256`:

```javascript
// Node.js / Express webhook signature verification
import crypto from "node:crypto";

function verifyHrmsWebhook(req, webhookSecret) {
    const timestamp = req.header("X-HRMS-Timestamp") || "";
    const signature = req.header("X-HRMS-Signature-256") || "";
    const expected =
        "sha256=" +
        crypto
            .createHmac("sha256", webhookSecret)
            .update(`${timestamp}.${req.rawBody}`)
            .digest("hex");

    if (signature.length !== expected.length) return false;
    return crypto.timingSafeEqual(
        Buffer.from(signature),
        Buffer.from(expected),
    );
}
```

```php
// PHP webhook signature verification
$timestamp = $_SERVER['HTTP_X_HRMS_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_X_HRMS_SIGNATURE_256'] ?? '';
$rawBody   = (string) file_get_contents('php://input');
$expected  = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $webhookSecret);

$isValid = hash_equals($expected, $signature);
```

---

## 6. Postman Environment & Collection Setup

Configure **two environments** in Postman and **one shared collection** using `{{base_url}}` and `{{api_token}}` so every endpoint works seamlessly across local and production servers.

### 6.1 Postman Global Setting

- Open **Settings** (`Ctrl + ,`) → **General** → set **SSL certificate verification** to **OFF** when testing against internal LAN IP self-signed TLS certificates (`https://<YOUR_SERVER_IP>`).

### 6.2 Environment 1: `HRMS Localhost (Windows)`

| Variable           | Type      | Initial / Current Value                |
| :----------------- | :-------- | :------------------------------------- |
| `base_url`         | `default` | `http://localhost:8000/api/v1`         |
| `api_token`        | `secret`  | `nsg_live_<your_localhost_token>`      |
| `employee_uuid`    | `default` | `550e8400-e29b-41d4-a716-446655440000` |
| `employee_number`  | `default` | `NSG-EMP-10001`                        |
| `payroll_run_uuid` | `default` | `<payroll_run_uuid>`                   |

### 6.3 Environment 2: `HRMS Production (Linux)`

| Variable           | Type      | Initial / Current Value                     |
| :----------------- | :-------- | :------------------------------------------ |
| `base_url`         | `default` | `https://<YOUR_SERVER_IP_OR_DOMAIN>/api/v1` |
| `api_token`        | `secret`  | `nsg_live_<your_production_token>`          |
| `employee_uuid`    | `default` | `550e8400-e29b-41d4-a716-446655440000`      |
| `employee_number`  | `default` | `NSG-EMP-10001`                             |
| `payroll_run_uuid` | `default` | `<payroll_run_uuid>`                        |

### 6.4 Collection-Level Inheritance

1. Create a Postman Collection named **`Enterprise HRMS API v1`**.
2. Open the Collection's **Authorization** tab → set **Auth Type** to **`Bearer Token`** and **Token** to `{{api_token}}`.
3. Leave every request's **Authorization** set to **`Inherit auth from parent`**.
4. Set `Accept: application/json` globally and `Content-Type: application/json` on all `POST` and `PATCH` requests.

---

## 7. Complete Endpoint Reference (`/api/v1`)

### 7.1 System Health & Client Capabilities (`/health`, `/client/capabilities`)

#### `GET /health` & `GET /client/capabilities` — Token & Scope Diagnostics

Verifies token authentication, active system preset (`universal`, `erp`, `mobile`, `pos`, `inventory`), granted scopes, allowed legal entities, and server UTC clock.

- **Postman URL:** `{{base_url}}/health` (or `{{base_url}}/client/capabilities`)
- **Required Scope:** Any valid active API token

**Sample Response (`200 OK`):**

```json
{
    "status": "ok",
    "api_version": "v1",
    "system_type": "erp",
    "client_name": "SAP S/4HANA ERP",
    "scopes": [
        "org:read",
        "employees:read",
        "payroll:read",
        "expenses:read",
        "expenses:write"
    ],
    "entity_scope": "all_entities",
    "server_time_utc": "2026-12-11T12:30:00+00:00"
}
```

---

### 7.2 Mobile ESS Authentication & Self Profile (`/auth/mobile-login`, `/me`)

#### 1. `POST /auth/mobile-login` — Mobile App User Credential Verification

Validates an employee's HRMS login credentials (`email` + `password`) and returns their active `user` and linked `employment` record for mobile app session binding.

- **Postman URL:** `{{base_url}}/auth/mobile-login`
- **Required Scope:** `employees:read`

**Sample Request Body:**

```json
{
    "email": "amina.rahman@noorstaffing.com",
    "password": "UserPassword123!"
}
```

**Sample Response (`200 OK`):**

```json
{
    "data": {
        "user": {
            "id": 14,
            "name": "Amina Rahman",
            "email": "amina.rahman@noorstaffing.com"
        },
        "employment": {
            "id": 1,
            "uuid": "550e8400-e29b-41d4-a716-446655440000",
            "employee_number": "NSG-EMP-10001",
            "legal_entity_id": 1,
            "legal_entity_code": "LE-BD-01",
            "first_name": "Amina",
            "last_name": "Rahman"
        }
    }
}
```

---

#### 2. `GET /me` — Mobile Employee Profile & Current-Year Leave Balances

Retrieves an employee's organizational assignment profile and active leave balances by `employee_number` or `email`.

- **Postman URL:** `{{base_url}}/me?employee_number={{employee_number}}`
- **Required Scope:** `employees:read`
- **Query Parameters:** `employee_number` (string) **or** `email` (string)

**Sample Response (`200 OK`):**

```json
{
    "data": {
        "profile": {
            "id": 1,
            "uuid": "550e8400-e29b-41d4-a716-446655440000",
            "employee_number": "NSG-EMP-10001",
            "hire_date": "2026-01-15",
            "work_timezone": "Asia/Dhaka",
            "legal_entity_code": "LE-BD-01",
            "legal_entity_name": "Noor Staffing Bangladesh Ltd.",
            "branch_name": "Dhaka Headquarters",
            "department_name": "Engineering",
            "position_title": "Software Engineer",
            "first_name": "Amina",
            "last_name": "Rahman",
            "work_email": "amina.rahman@noorstaffing.com"
        },
        "leave_balances": [
            {
                "code": "annual",
                "name": "Annual Leave",
                "entitled_days": "20.00",
                "used_days": "4.00",
                "available_balance_days": "16.00"
            }
        ]
    }
}
```

---

### 7.3 Organization Hierarchy (`/organization/*`)

All organization endpoints require scope `org:read` and respect the client's `legal_entity_ids` scope.

#### 1. `GET /organization/entities` — List Legal Entities

- **Postman URL:** `{{base_url}}/organization/entities?page=1&per_page=25`
- **Required Scope:** `org:read`

#### 2. `GET /organization/branches` — List Corporate Branches

- **Postman URL:** `{{base_url}}/organization/branches?entity_id=1&page=1&per_page=25`
- **Required Scope:** `org:read`
- **Optional Filter:** `entity_id` (int)

#### 3. `GET /organization/departments` — List Organizational Departments

- **Postman URL:** `{{base_url}}/organization/departments?entity_id=1&page=1&per_page=25`
- **Required Scope:** `org:read`
- **Optional Filter:** `entity_id` (int)

#### 4. `GET /organization/cost-centres` — List ERP Cost Centres

- **Postman URL:** `{{base_url}}/organization/cost-centres?page=1&per_page=25`
- **Required Scope:** `org:read`

---

### 7.4 Employees & Lifecycle Mutations (`/employees`)

#### 1. `GET /employees` — List & Filter Employee Directory

- **Postman URL:** `{{base_url}}/employees?page=1&per_page=25`
- **Required Scope:** `employees:read`
- **Optional Query Parameters:** `page`, `per_page`, `entity_id` (int), `branch_id` (int), `status` (`active` | `probation` | `terminated`), `search` (matches `employee_number`, `first_name`, `last_name`, `work_email`).

#### 2. `GET /employees/{uuid}` — Get Single Employee 360° Record

- **Postman URL:** `{{base_url}}/employees/{{employee_uuid}}`
- **Required Scope:** `employees:read`

#### 3. `POST /employees` — Onboard / Hire New Employee

Creates a person, active employment, and primary branch/department/position assignment inside a transaction, and queues the `employee.hired` webhook.

- **Postman URL:** `{{base_url}}/employees`
- **Required Scope:** `employees:write`
- **Headers:** `Idempotency-Key` (optional)

**Sample Request Body:**

```json
{
    "first_name": "Tariq",
    "last_name": "Hasan",
    "work_email": "tariq.hasan@noorstaffing.com",
    "legal_entity_code": "LE-BD-01",
    "branch_code": "BR-DHK-HQ",
    "department_code": "ENG",
    "position_code": "SWE",
    "employee_number": "NSG-EMP-10099",
    "hire_date": "2026-12-15",
    "employment_type_code": "full_time"
}
```

**Sample Response (`201 Created`):**

```json
{
    "message": "Employee onboarded via API.",
    "data": {
        "uuid": "9c21a4b0-7e12-4c89-b334-112233445566",
        "employee_number": "NSG-EMP-10099"
    }
}
```

---

#### 4. `PATCH /employees/{uuid}` — Update Employee Profile or Status

Partially updates `preferred_name`, `work_email`, `mobile_phone`, or `status_code` and queues the `employee.updated` webhook.

- **Postman URL:** `{{base_url}}/employees/{{employee_uuid}}`
- **Required Scope:** `employees:write`

**Sample Request Body:**

```json
{
    "preferred_name": "Tariq",
    "mobile_phone": "+8801711998877",
    "status_code": "active"
}
```

---

#### 5. `POST /employees/{uuid}/terminate` — Process Employee Termination / Offboarding

Processes employee exit with `last_working_date` and queues the `employee.terminated` webhook so Inventory/IT Asset systems can initiate hardware return clearances.

- **Postman URL:** `{{base_url}}/employees/{{employee_uuid}}/terminate`
- **Required Scope:** `employees:write`

**Sample Request Body:**

```json
{
    "last_working_date": "2026-12-31",
    "remarks": "Contract completion synced from ERP"
}
```

---

### 7.5 Attendance, Shifts, Holidays, Timesheets & Overtime (`/attendance/*`)

#### 1. `GET /attendance/shifts` — List Work Shifts

- **Postman URL:** `{{base_url}}/attendance/shifts?page=1&per_page=25`
- **Required Scope:** `attendance:read`

#### 2. `GET /attendance/holidays` — List Paid Holidays & Weekend Rules

- **Postman URL:** `{{base_url}}/attendance/holidays?year=2026&page=1&per_page=50`
- **Required Scope:** `attendance:read`
- **Optional Query Parameter:** `year` (int, e.g., `2026`)

#### 3. `GET /attendance/records` — Query Daily Attendance Records

- **Postman URL:** `{{base_url}}/attendance/records?employee_number={{employee_number}}&date_from=2026-12-01&date_to=2026-12-31`
- **Required Scope:** `attendance:read`
- **Optional Query Parameters:** `employee_number`, `date_from` (`YYYY-MM-DD`), `date_to` (`YYYY-MM-DD`), `page`, `per_page`

#### 4. `POST /attendance/clock` — Record Single Clock-In or Clock-Out Punch

Records a clock punch in UTC, maps it to the employee's `work_timezone`, and queues `attendance.punched`.

- **Postman URL:** `{{base_url}}/attendance/clock`
- **Required Scope:** `attendance:write`

**Sample Request Body:**

```json
{
    "employee_number": "NSG-EMP-10001",
    "action": "clock_in",
    "occurred_at_utc": "2026-12-11T08:00:00Z",
    "source": "pos_terminal_01"
}
```

---

#### 5. `POST /attendance/bulk-punches` — Batch Ingest POS / Biometric Terminal Punches

Ingests up to `200` clock-in/clock-out punches in a single request and returns per-item results.

- **Postman URL:** `{{base_url}}/attendance/bulk-punches`
- **Required Scope:** `attendance:write`

**Sample Request Body:**

```json
{
    "punches": [
        {
            "employee_number": "NSG-EMP-10001",
            "action": "clock_in",
            "occurred_at_utc": "2026-12-11T08:00:00Z",
            "source": "pos_store_dhk"
        },
        {
            "employee_number": "NSG-EMP-10002",
            "action": "clock_out",
            "occurred_at_utc": "2026-12-11T17:05:00Z",
            "source": "pos_store_dhk"
        }
    ]
}
```

---

#### 6. `GET /attendance/timesheets` & `POST /attendance/timesheets` — List & Submit Timesheets

- **Required Scope:** `attendance:read` (`GET`) / `attendance:write` (`POST`)

**Sample `POST /attendance/timesheets` Request Body:**

```json
{
    "employee_number": "NSG-EMP-10001",
    "period_start_date": "2026-12-01",
    "period_end_date": "2026-12-15",
    "total_regular_hours": 80,
    "total_overtime_hours": 6.5
}
```

---

#### 7. `GET /attendance/overtime` & `POST /attendance/overtime` — List & Submit Overtime Requests

- **Required Scope:** `attendance:read` (`GET`) / `attendance:write` (`POST`)

**Sample `POST /attendance/overtime` Request Body:**

```json
{
    "employee_number": "NSG-EMP-10001",
    "overtime_date": "2026-12-11",
    "requested_hours": 3.0,
    "reason": "Inventory physical audit count"
}
```

---

### 7.6 Leave Balances, Requests & Approvals (`/leave/*`)

#### 1. `GET /leave/balances` — List Leave Entitlements & Available Balances

- **Postman URL:** `{{base_url}}/leave/balances?employee_number={{employee_number}}&year=2026`
- **Required Scope:** `leave:read`

#### 2. `GET /leave/requests` — List Leave Requests

- **Postman URL:** `{{base_url}}/leave/requests?status=pending`
- **Required Scope:** `leave:read`

#### 3. `POST /leave/requests` — Submit Leave Request

Automatically calculates billable working days excluding configured weekends and Company-Wide / Entity / Branch paid holidays.

- **Postman URL:** `{{base_url}}/leave/requests`
- **Required Scope:** `leave:write`

**Sample Request Body:**

```json
{
    "employee_number": "NSG-EMP-10001",
    "leave_type_code": "annual",
    "start_date": "2026-12-20",
    "end_date": "2026-12-22",
    "day_portion": "full_day",
    "reason": "Year-end vacation via Mobile App"
}
```

#### 4. `POST /leave/requests/{uuid}/decide` — Approve or Reject Leave Request

- **Postman URL:** `{{base_url}}/leave/requests/<leave_request_uuid>/decide`
- **Required Scope:** `leave:approve` (Fires `leave.decided` webhook)

**Sample Request Body:**

```json
{
    "decision": "approved",
    "comments": "Approved via Mobile Manager App"
}
```

---

### 7.7 Unified Workflow Approvals Inbox (`/approvals`)

#### 1. `GET /approvals` — List Pending Workflow Approval Instances

- **Postman URL:** `{{base_url}}/approvals?status=in_progress`
- **Required Scope:** `approvals:read`

#### 2. `POST /approvals/{uuid}/act` — Approve or Reject Active Workflow Step

- **Postman URL:** `{{base_url}}/approvals/<workflow_instance_uuid>/act`
- **Required Scope:** `approvals:write`

**Sample Request Body:**

```json
{
    "decision": "approved",
    "comments": "Approved by department lead"
}
```

---

### 7.8 Compensation & Payroll Runs (`/payroll/*`)

#### 1. `GET /payroll/runs` — List Multi-Country Payroll Runs

- **Postman URL:** `{{base_url}}/payroll/runs?status=approved`
- **Required Scope:** `payroll:read`

#### 2. `GET /payroll/runs/{uuid}/payslips` — List Itemized Payslips in a Payroll Run

Returns employee-level gross earnings, deductions, net pay, and `employee_number` for ERP General Ledger posting.

- **Postman URL:** `{{base_url}}/payroll/runs/{{payroll_run_uuid}}/payslips`
- **Required Scope:** `payroll:read`

---

### 7.9 Expense Claims & Reimbursements (`/expenses/*`)

#### 1. `GET /expenses/claims` — List Expense Claims

- **Postman URL:** `{{base_url}}/expenses/claims?status=submitted`
- **Required Scope:** `expenses:read`

#### 2. `POST /expenses/claims` — Submit Expense Claim

Auto-generates sequential claim number `{PREFIX}-EXP-{YYYY}-0001` and queues the `expense.submitted` webhook.

- **Postman URL:** `{{base_url}}/expenses/claims`
- **Required Scope:** `expenses:write`

**Sample Request Body:**

```json
{
    "employee_number": "NSG-EMP-10001",
    "title": "Warehouse Barcode Labels & Cartons",
    "amount": 145.5,
    "expense_date": "2026-12-11",
    "description": "Purchased shipping supplies for Dhaka branch"
}
```

#### 3. `POST /expenses/claims/{uuid}/decide` — Approve or Reject Expense Claim

- **Postman URL:** `{{base_url}}/expenses/claims/<expense_claim_uuid>/decide`
- **Required Scope:** `expenses:approve` (Fires `expense.decided` webhook)

**Sample Request Body:**

```json
{
    "decision": "approved"
}
```

---

### 7.10 Recruitment, Applications & Offboarding Clearances (`/recruitment/*`)

#### 1. `GET /recruitment/openings` — List Published Job Openings

- **Postman URL:** `{{base_url}}/recruitment/openings?page=1&per_page=25`
- **Required Scope:** `recruitment:read`

#### 2. `POST /recruitment/applications` — Submit Candidate Application

- **Postman URL:** `{{base_url}}/recruitment/applications`
- **Required Scope:** `recruitment:write`

**Sample Request Body:**

```json
{
    "job_opening_id": 1,
    "first_name": "Nadia",
    "last_name": "Karim",
    "primary_email": "nadia.karim@example.com",
    "source": "corporate_careers_portal"
}
```

#### 3. `GET /recruitment/offboardings` — List Employee Offboarding Clearances

Enables **IT Asset Management & Inventory** systems to poll active offboarding workflows and enforce hardware return sign-offs before final settlement.

- **Postman URL:** `{{base_url}}/recruitment/offboardings?page=1&per_page=25`
- **Required Scope:** `employees:read`

---

### 7.11 Performance Goals, Certifications & BI Analytics (`/talent/*`, `/reports/*`)

#### 1. `GET /talent/goals` — List Employee KPIs & Performance Goals

- **Postman URL:** `{{base_url}}/talent/goals?page=1&per_page=25`
- **Required Scope:** `employees:read`

#### 2. `GET /talent/certifications` — List Employee Certifications & Expiry Dates

- **Postman URL:** `{{base_url}}/talent/certifications?page=1&per_page=25`
- **Required Scope:** `employees:read`

#### 3. `GET /reports/headcount` — Aggregated Workforce Headcount by Legal Entity & Status

- **Postman URL:** `{{base_url}}/reports/headcount`
- **Required Scope:** `reports:export`

#### 4. `GET /reports/payroll-summary` — Aggregated Payroll Run Counts by Legal Entity & Status

- **Postman URL:** `{{base_url}}/reports/payroll-summary`
- **Required Scope:** `reports:export`

---

## 8. cURL Quick-Reference Examples (Localhost & Production)

### Localhost (Windows Git Bash / XAMPP)

```bash
TOKEN="nsg_live_YOUR_LOCAL_TOKEN"
BASE="http://localhost:8000/api/v1"

# 1. Verify token capabilities & allowed legal entities
curl -s -H "Authorization: Bearer $TOKEN" "$BASE/health"

# 2. ERP: Sync paginated employees & approved payroll runs
curl -s -H "Authorization: Bearer $TOKEN" "$BASE/employees?per_page=25"
curl -s -H "Authorization: Bearer $TOKEN" "$BASE/payroll/runs?status=approved"

# 3. POS Terminal: Idempotent clock-in punch
curl -s -X POST "$BASE/attendance/clock" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: pos-dhk-01-20261211-0800" \
  -d '{"employee_number":"NSG-EMP-10001","action":"clock_in","source":"pos_dhk_01"}'

# 4. Mobile App: Check employee profile + leave balances
curl -s -H "Authorization: Bearer $TOKEN" "$BASE/me?employee_number=NSG-EMP-10001"

# 5. Inventory / Field App: Submit expense claim
curl -s -X POST "$BASE/expenses/claims" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: wms-exp-20261211-001" \
  -d '{"employee_number":"NSG-EMP-10001","title":"Warehouse Scanner Cable","amount":35.00}'
```

### Production Server (Linux HTTPS)

```bash
TOKEN="nsg_live_YOUR_PROD_TOKEN"
BASE="https://<YOUR_SERVER_IP_OR_DOMAIN>/api/v1"

# 1. Health check (-k allows self-signed LAN certificate)
curl -sk -H "Authorization: Bearer $TOKEN" "$BASE/health"

# 2. Executive headcount summary
curl -sk -H "Authorization: Bearer $TOKEN" "$BASE/reports/headcount"
```

---

## 9. Server Routing, Queue Workers & Troubleshooting

### 9.1 Nginx Clean URL Routing for `/api/v1`

Ensure your Nginx virtual host routes all non-static requests—including `/api/v1/*`—through `public/index.php`:

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

Test and reload Nginx after any configuration change:

```bash
sudo nginx -t && sudo systemctl reload nginx
```

### 9.2 Running the Queue Worker for Outbound Webhooks

Outbound webhooks are queued via `DeliverIntegrationWebhookJob`. Ensure the `systemd` queue worker (`hrms-worker.service`) is active in production (or run `php artisan queue:work` locally):

```bash
sudo systemctl status hrms-worker.service --no-pager
```

### 9.3 Common Integration Pitfalls

- **`401 invalid_token`:** Verify you copied the full `{prefix}_live_...` token displayed once upon creation in `/administration/settings?tab=api`, and confirm the client status is **Active** (not **Paused**).
- **`403 insufficient_scope`:** Open `/administration/settings?tab=api`, inspect the granted scopes on your API client, and issue a key with the required scope (or `*` for full access).
- **`403 entity_forbidden` or `404 not_found` on Scoped Client:** Check the **Allowed Legal Entities** checkboxes configured on the API client; requests targeting employees or payroll runs outside those entities are blocked by design.
- **`409 idempotency_conflict`:** Never reuse the same `Idempotency-Key` across different request payloads; generate a fresh UUID per distinct transaction.
- **Webhook signature mismatch:** Verify your receiver computes `HMAC-SHA256` over `"{X-HRMS-Timestamp}.{rawBody}"` (with the literal `.` separator and unparsed raw JSON body) and compares against `X-HRMS-Signature-256`.
