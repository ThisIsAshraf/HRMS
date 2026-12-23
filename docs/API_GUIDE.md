# Enterprise HRMS — Complete REST API Documentation, Postman Testing & External System Integration Guide

This document is the comprehensive developer and integration reference for the **Noor Staffing Group Enterprise HRMS** REST API (**Laravel 13**, **JSON:API-inspired REST envelope**, **API Client Token / Bearer Authentication**, **Scope-based RBAC**, **Idempotency Keys**, **Rate Limiting**, and **Webhook Event Delivery**).

It covers:

1. Base URLs, Transport Security, Versioning & Standard Envelope
2. Authentication, Provisioning API Clients (`/administration/settings?tab=integrations`), Scopes & IP Allowlisting
3. Standard Headers, Pagination, Filtering, Sorting & Error Codes
4. Complete Endpoint Reference Across Every HRMS Module (with full JSON Request & Response Payloads)
5. Step-by-Step Postman Collection Setup, Environment Variables & Automated Test Scripts
6. Production Integration Patterns (ERP/Accounting Sync, Biometric/Time-Clock Ingestion, ATS/Job Board Webhooks, SSO/IdP Provisioning & Retry/Signature Verification)

---

## 1. Base URL, Transport & Standard JSON Envelope

### 1.1 Base URLs

- **LAN / VMware Production:** `https://<SERVER_IP>/api/v1` (e.g., `https://192.168.68.132/api/v1`)
- **Public Domain Production:** `https://hrms.yourdomain.com/api/v1`

> **HTTPS Requirement:** All production API calls must use `https://`. Plain `http://` requests receive a `301 Moved Permanently` redirect to `https://`.

### 1.2 Standard Response Envelope

Every JSON response from `/api/v1/*` follows a deterministic structure:

#### Single Resource Response (`200 OK` / `201 Created`)

```json
{
    "status": "success",
    "message": "Resource retrieved successfully.",
    "data": {
        "id": 104,
        "uuid": "9d8a12f4-6c10-4b88-9b3a-7f21a9e41002"
    },
    "meta": {
        "request_id": "req_01JEV8K9X2M4P7Q1R5T8W0Y3Z6",
        "timestamp": "2026-12-11T15:00:00Z",
        "api_version": "v1"
    }
}
```

#### Paginated Collection Response (`200 OK`)

```json
{
    "status": "success",
    "data": [{ "id": 1, "employee_code": "NSG-0001" }],
    "meta": {
        "current_page": 1,
        "per_page": 25,
        "total": 142,
        "last_page": 6,
        "from": 1,
        "to": 25,
        "request_id": "req_01JEV8K9X2M4P7Q1R5T8W0Y3Z7"
    },
    "links": {
        "first": "[https://192.168.68.132/api/v1/employees?page=1](https://192.168.68.132/api/v1/employees?page=1)",
        "last": "[https://192.168.68.132/api/v1/employees?page=6](https://192.168.68.132/api/v1/employees?page=6)",
        "prev": null,
        "next": "[https://192.168.68.132/api/v1/employees?page=2](https://192.168.68.132/api/v1/employees?page=2)"
    }
}
```

#### Error Response (`4xx` / `5xx`)

```json
{
    "status": "error",
    "error": {
        "code": "VALIDATION_ERROR",
        "message": "The given data was invalid.",
        "details": {
            "work_email": ["The work email has already been taken."],
            "hire_date": [
                "The hire date field must be a valid date in YYYY-MM-DD format."
            ]
        }
    },
    "meta": {
        "request_id": "req_01JEV8K9X2M4P7Q1R5T8W0Y3Z8",
        "timestamp": "2026-12-11T15:01:12Z"
    }
}
```

---

## 2. Authentication, API Clients & Scope Permissions

### 2.1 Creating an API Client & Bearer Token

Enterprise HRMS uses dedicated machine-to-machine API credentials managed in `api_clients`:

1. Log in as a System Administrator at `https://<SERVER_IP_OR_DOMAIN>/login`.
2. Navigate to **Administration → Site Settings → Integrations & API** (`/administration/settings?tab=integrations`).
3. Click **Create API Client** and configure:
    - **Client Name:** e.g., `ERP-Payroll-Sync` or `Biometric-TimeClock-Gateway`
    - **Legal Entity / Branch Scope:** Restrict access to specific legal entities/branches or grant global organization scope.
    - **Allowed IP CIDR List (Optional):** e.g., `192.168.68.0/24, 10.0.5.12/32`
    - **Rate Limit (Requests / Minute):** Default `120` (configurable up to `1000`)
    - **Permission Scopes:** Select least-privilege scopes (`employees:read`, `employees:write`, `attendance:write`, etc.)
    - **Webhook Callback URL & Signing Secret (Optional):** For real-time outbound event delivery.
4. Copy the generated `client_id` and `client_secret` / **Personal Access Bearer Token** (`hrms_live_...`) immediately—the raw token is hashed (`SHA-256`) at rest and never shown again.

### 2.2 Authenticating API Requests

Send the Bearer token in the `Authorization` header on every request:

```http
Authorization: Bearer hrms_live_9f83b1c0e4a27d6518f02c94b71a3e8d5c6f0192837465ab
Accept: application/json
Content-Type: application/json
```

Alternatively, short-lived OAuth2 machine tokens can be exchanged via `POST /api/v1/auth/token` using `client_id` and `client_secret`.

### 2.3 Available Permission Scopes

| Scope                | Description                                                                               |
| :------------------- | :---------------------------------------------------------------------------------------- |
| `organization:read`  | Read legal entities, branches, departments, job positions, teams, cost centres & holidays |
| `organization:write` | Create and update organizational structures and holiday calendars                         |
| `employees:read`     | Read employee profiles, employments, assignments, banking summaries & document metadata   |
| `employees:write`    | Create employees, update profiles, trigger transfers/promotions & upload documents        |
| `employees:offboard` | Initiate resignations, terminations & clearance checklists                                |
| `attendance:read`    | Read shift schedules, daily attendance logs & overtime records                            |
| `attendance:write`   | Push biometric/time-clock punches (`clock-in` / `clock-out`) and bulk attendance batches  |
| `leave:read`         | Read leave policies, employee leave balances & leave requests                             |
| `leave:write`        | Submit leave requests and approve/reject pending leave requests                           |
| `payroll:read`       | Read payroll runs, payslip summaries & statutory/gl journal exports                       |
| `payroll:write`      | Trigger payroll run calculations, lock runs & mark runs disbursed                         |
| `recruitment:read`   | Read job requisitions, openings, candidates, applications & interviews                    |
| `recruitment:write`  | Push external job board candidates/applications and schedule interviews                   |
| `performance:read`   | Read review cycles, appraisals, goals, PIPs & development plans                           |
| `expenses:read`      | Read expense categories and employee expense claims                                       |
| `expenses:write`     | Submit or approve/reimburse expense claims                                                |
| `webhooks:manage`    | Register, test & inspect outbound webhook subscriptions                                   |
| `audit:read`         | Read immutable system audit trails                                                        |

---

## 3. Standard HTTP Headers, Query Parameters & Error Codes

### 3.1 Request Headers

| Header            |         Required         | Example                | Purpose                                                                |
| :---------------- | :----------------------: | :--------------------- | :--------------------------------------------------------------------- |
| `Authorization`   |           Yes            | `Bearer hrms_live_...` | Authenticates the API client                                           |
| `Accept`          |           Yes            | `application/json`     | Forces JSON responses                                                  |
| `Content-Type`    | For `POST`/`PUT`/`PATCH` | `application/json`     | Declares JSON request payload (`multipart/form-data` for file uploads) |
| `Idempotency-Key` |  Recommended on `POST`   | `uuid-v4-string`       | Prevents duplicate writes on network retries (cached 24 hours)         |
| `X-Request-ID`    |         Optional         | `erp-sync-20261211-01` | Echoed back in `meta.request_id` for distributed tracing               |

### 3.2 Standard Collection Query Parameters

- `page` (integer, default `1`): Page number
- `per_page` (integer, default `25`, max `100`): Items per page
- `search` (string): Full-text search across primary fields (name, code, email)
- `sort` (string): Comma-separated fields; prefix with `-` for descending (e.g., `sort=-created_at,last_name`)
- `filter[status]` (string): Exact match filter (e.g., `filter[status]=active`)
- `filter[legal_entity_id]` (integer): Filter by legal entity ID
- `filter[branch_id]` (integer): Filter by branch ID
- `filter[updated_since]` (ISO-8601 UTC timestamp): Delta sync filter (e.g., `2026-12-01T00:00:00Z`)

### 3.3 HTTP Status & Error Codes

| HTTP Status | `error.code`                              | Cause                                                                |
| :---------: | :---------------------------------------- | :------------------------------------------------------------------- |
|    `200`    | —                                         | Request succeeded                                                    |
|    `201`    | —                                         | Resource created                                                     |
|    `204`    | —                                         | Resource deleted / no content                                        |
|    `400`    | `BAD_REQUEST`                             | Malformed JSON or invalid query syntax                               |
|    `401`    | `UNAUTHENTICATED`                         | Missing, expired, or revoked Bearer token                            |
|    `403`    | `FORBIDDEN_SCOPE`                         | Token lacks required scope or entity/IP access                       |
|    `404`    | `RESOURCE_NOT_FOUND`                      | Record ID/UUID does not exist or is outside client scope             |
|    `409`    | `IDEMPOTENCY_CONFLICT` / `STATE_CONFLICT` | Duplicate key with mismatched payload or invalid workflow transition |
|    `422`    | `VALIDATION_ERROR`                        | Field validation failure (`error.details` lists fields)              |
|    `429`    | `RATE_LIMIT_EXCEEDED`                     | Exceeded per-minute quota (`Retry-After` header included)            |
|    `500`    | `INTERNAL_SERVER_ERROR`                   | Unexpected server error (check `meta.request_id` in `laravel.log`)   |

---

## 4. Complete API Endpoint Reference

### 4.1 Authentication & System Health

#### `GET /api/v1/health` _(Public / No Auth)_

Verifies API, database, cache, and queue worker health for load balancers and uptime monitors.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": {
        "service": "Enterprise HRMS API",
        "version": "v1",
        "environment": "production",
        "database": "connected",
        "queue_worker": "active",
        "server_time_utc": "2026-12-11T15:05:00Z"
    }
}
```

#### `POST /api/v1/auth/token` _(Client Credentials Exchange)_

Exchanges `client_id` and `client_secret` for a short-lived Bearer token.

**Request:**

```json
{
    "grant_type": "client_credentials",
    "client_id": "cli_noor_erp_01",
    "client_secret": "sec_live_88a1c9e4b2d07f3615a9c8e7b6d5f4a3"
}
```

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": {
        "token_type": "Bearer",
        "access_token": "hrms_live_9f83b1c0e4a27d6518f02c94b71a3e8d5c6f0192837465ab",
        "expires_in": 86400,
        "scopes": ["employees:read", "payroll:read", "attendance:write"]
    }
}
```

#### `GET /api/v1/auth/me` _(Scope: Any valid token)_

Returns active API client metadata, allowed entity IDs, rate limit quota, and granted scopes.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": {
        "client_id": "cli_noor_erp_01",
        "name": "ERP-Payroll-Sync",
        "is_active": true,
        "rate_limit_per_minute": 120,
        "allowed_legal_entity_ids": [1, 2],
        "scopes": ["employees:read", "payroll:read", "attendance:write"],
        "last_used_at": "2026-12-11T15:04:12Z"
    }
}
```

---

### 4.2 Organization & Reference Data (`organization:read`, `organization:write`)

#### `GET /api/v1/organization/legal-entities`

Lists all legal entities (companies/subsidiaries).

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 1,
            "code": "NSG-BD",
            "name": "Noor Staffing Group Bangladesh Ltd.",
            "registration_number": "C-194820/2024",
            "tax_id": "BIN-004829104-0101",
            "country_code": "BD",
            "base_currency": "BDT",
            "timezone": "Asia/Dhaka",
            "is_active": true
        }
    ]
}
```

#### `GET /api/v1/organization/branches`

Lists physical offices and operational branches (`?filter[legal_entity_id]=1`).

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 1,
            "legal_entity_id": 1,
            "code": "DHK-HQ",
            "name": "Dhaka Corporate Headquarters",
            "city": "Dhaka",
            "country_code": "BD",
            "timezone": "Asia/Dhaka",
            "is_head_office": true,
            "is_active": true
        }
    ]
}
```

#### `GET /api/v1/organization/departments`

Lists organizational departments and hierarchy (`parent_id`).

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 3,
            "legal_entity_id": 1,
            "parent_id": null,
            "code": "ENG",
            "name": "Software Engineering & Cloud",
            "head_person_id": 12,
            "cost_centre_id": 4,
            "is_active": true
        }
    ]
}
```

#### `POST /api/v1/organization/departments` _(Scope: `organization:write`)_

Creates a new department.

**Request:**

```json
{
    "legal_entity_id": 1,
    "parent_id": 3,
    "code": "ENG-PLATFORM",
    "name": "Platform & DevOps Engineering",
    "head_person_id": 18,
    "cost_centre_id": 4,
    "is_active": true
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Department created successfully.",
    "data": {
        "id": 9,
        "legal_entity_id": 1,
        "parent_id": 3,
        "code": "ENG-PLATFORM",
        "name": "Platform & DevOps Engineering",
        "head_person_id": 18,
        "cost_centre_id": 4,
        "is_active": true
    }
}
```

#### `GET /api/v1/organization/positions`

Lists job positions / designations and grade bands.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 14,
            "department_id": 3,
            "code": "SR-SWE",
            "title": "Senior Software Engineer",
            "grade_code": "G6",
            "headcount_budget": 10,
            "is_active": true
        }
    ]
}
```

#### `GET /api/v1/organization/cost-centres`

Lists accounting cost centres for ERP GL mapping.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 4,
            "legal_entity_id": 1,
            "code": "CC-4100",
            "name": "Product & Technology Delivery",
            "gl_account_prefix": "6100",
            "is_active": true
        }
    ]
}
```

#### `GET /api/v1/organization/holidays`

Lists 3-tier holidays (**Company-Wide**, **Legal Entity**, or **Specific Branch**) via `?year=2026&branch_id=1`.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 22,
            "name": "Victory Day",
            "holiday_date": "2026-12-16",
            "scope": "country_entity",
            "legal_entity_id": 1,
            "branch_id": null,
            "is_paid": true,
            "is_optional": false
        }
    ]
}
```

---

### 4.3 Employees, Employment Lifecycle, Documents & Banking (`employees:read`, `employees:write`, `employees:offboard`)

#### `GET /api/v1/employees`

Returns paginated employee directory with active employment, branch, department, manager, and delta sync (`?filter[updated_since]=2026-12-01T00:00:00Z`).

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 42,
            "uuid": "8b71c3a0-91e4-4c55-a12f-3049bc821109",
            "employee_code": "NSG-0042",
            "first_name": "Tanvir",
            "last_name": "Ahmed",
            "full_name": "Tanvir Ahmed",
            "work_email": "tanvir.ahmed@noorstaffing.com",
            "personal_email": "tanvir.dev@gmail.com",
            "phone": "+8801711000042",
            "gender": "male",
            "date_of_birth": "1994-05-14",
            "nationality": "BD",
            "employment": {
                "id": 45,
                "status": "active",
                "employment_type": "full_time",
                "hire_date": "2025-02-01",
                "confirmation_date": "2025-08-01",
                "legal_entity": {
                    "id": 1,
                    "code": "NSG-BD",
                    "name": "Noor Staffing Group Bangladesh Ltd."
                },
                "branch": {
                    "id": 1,
                    "code": "DHK-HQ",
                    "name": "Dhaka Corporate Headquarters"
                },
                "department": {
                    "id": 3,
                    "code": "ENG",
                    "name": "Software Engineering & Cloud"
                },
                "position": {
                    "id": 14,
                    "code": "SR-SWE",
                    "title": "Senior Software Engineer"
                },
                "cost_centre": { "id": 4, "code": "CC-4100" },
                "manager": {
                    "id": 12,
                    "employee_code": "NSG-0012",
                    "full_name": "Farhana Rahman"
                }
            },
            "updated_at": "2026-12-11T10:22:18Z"
        }
    ],
    "meta": {
        "current_page": 1,
        "per_page": 25,
        "total": 1
    }
}
```

#### `GET /api/v1/employees/{id_or_code}`

Retrieves full employee record by numeric `id` (e.g., `42`) or `employee_code` (e.g., `NSG-0042`), including custom fields, emergency contacts, and masked bank accounts.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": {
        "id": 42,
        "employee_code": "NSG-0042",
        "first_name": "Tanvir",
        "last_name": "Ahmed",
        "work_email": "tanvir.ahmed@noorstaffing.com",
        "phone": "+8801711000042",
        "tax_identification_number": "TIN-592018472910",
        "national_id_masked": "******8492",
        "employment": {
            "id": 45,
            "status": "active",
            "employment_type": "full_time",
            "hire_date": "2025-02-01",
            "work_schedule": "Sun-Thu 09:00-18:00",
            "notice_period_days": 60
        },
        "bank_accounts": [
            {
                "id": 19,
                "bank_name": "City Bank PLC",
                "branch_name": "Gulshan Avenue",
                "account_holder_name": "Tanvir Ahmed",
                "account_number_masked": "********4821",
                "routing_number": "225261729",
                "currency": "BDT",
                "split_percentage": 100.0,
                "is_primary": true
            }
        ],
        "custom_fields": {
            "tshirt_size": "L",
            "blood_group": "O+"
        }
    }
}
```

#### `POST /api/v1/employees` _(Scope: `employees:write`)_

Onboards a new employee, creates their `Person`, `Employment`, primary `Assignment`, optional ESS `User` login, and initial compensation package atomically.

**Request:**

```json
{
    "employee_code": "NSG-0105",
    "first_name": "Nusrat",
    "last_name": "Jahan",
    "work_email": "nusrat.jahan@noorstaffing.com",
    "personal_email": "nusrat.jahan96@gmail.com",
    "phone": "+8801819000105",
    "gender": "female",
    "date_of_birth": "1996-11-08",
    "nationality": "BD",
    "employment": {
        "legal_entity_id": 1,
        "branch_id": 1,
        "department_id": 3,
        "position_id": 14,
        "cost_centre_id": 4,
        "manager_person_id": 12,
        "employment_type": "full_time",
        "hire_date": "2026-12-15",
        "probation_months": 6,
        "notice_period_days": 60
    },
    "compensation": {
        "currency": "BDT",
        "pay_frequency": "monthly",
        "basic_salary": 95000.0,
        "house_rent_allowance": 35000.0,
        "medical_allowance": 10000.0,
        "conveyance_allowance": 5000.0
    },
    "provision_ess_account": true,
    "ess_role": "employee"
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Employee onboarded successfully.",
    "data": {
        "id": 105,
        "uuid": "3c91a8d2-51e0-49f1-82b4-9a10d4e78120",
        "employee_code": "NSG-0105",
        "full_name": "Nusrat Jahan",
        "work_email": "nusrat.jahan@noorstaffing.com",
        "employment_id": 108,
        "ess_user_id": 97,
        "status": "active"
    }
}
```

#### `PATCH /api/v1/employees/{id}` _(Scope: `employees:write`)_

Updates personal contact details, tax ID, or custom fields.

**Request:**

```json
{
    "phone": "+8801819999105",
    "personal_email": "nusrat.new@gmail.com",
    "custom_fields": {
        "blood_group": "B+"
    }
}
```

**Response (`200 OK`):**

```json
{
    "status": "success",
    "message": "Employee profile updated.",
    "data": {
        "id": 105,
        "employee_code": "NSG-0105",
        "phone": "+8801819999105",
        "personal_email": "nusrat.new@gmail.com",
        "custom_fields": {
            "blood_group": "B+"
        }
    }
}
```

#### `POST /api/v1/employees/{id}/assignments` _(Scope: `employees:write`)_

Records a transfer, promotion, manager change, or department reassignment with effective dating.

**Request:**

```json
{
    "effective_date": "2027-01-01",
    "change_reason": "promotion",
    "branch_id": 1,
    "department_id": 3,
    "position_id": 15,
    "manager_person_id": 5,
    "cost_centre_id": 4,
    "remarks": "Promoted to Staff Software Engineer"
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Assignment recorded successfully.",
    "data": {
        "assignment_id": 214,
        "person_id": 105,
        "effective_date": "2027-01-01",
        "change_reason": "promotion",
        "position_id": 15
    }
}
```

#### `POST /api/v1/employees/{id}/documents` _(Scope: `employees:write`)_

Uploads an encrypted employee document (`multipart/form-data`).

- **Form Fields:** `document_type_code` (e.g., `NATIONAL_ID`, `RESUME`, `OFFER_LETTER`), `title`, `expiry_date` (`YYYY-MM-DD`, optional), `file` (binary PDF/JPG/PNG/DOCX, max 64MB).

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Document uploaded and encrypted.",
    "data": {
        "document_id": 318,
        "version": 1,
        "document_type_code": "NATIONAL_ID",
        "title": "NID Smart Card",
        "mime_type": "application/pdf",
        "size_bytes": 482910,
        "expiry_date": null
    }
}
```

#### `POST /api/v1/employees/{id}/offboard` _(Scope: `employees:offboard`)_

Initiates resignation or termination workflow and schedules ESS/SSO revocation.

**Request:**

```json
{
    "separation_type": "resignation",
    "resignation_date": "2026-12-11",
    "last_working_date": "2027-02-09",
    "reason": "Accepted external opportunity",
    "revoke_access_on_last_day": true
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Offboarding initiated.",
    "data": {
        "resignation_id": 14,
        "person_id": 42,
        "status": "approved",
        "last_working_date": "2027-02-09"
    }
}
```

---

### 4.4 Attendance & Time-Clock Ingestion (`attendance:read`, `attendance:write`)

#### `POST /api/v1/attendance/punch` _(Scope: `attendance:write`)_

Real-time biometric device, mobile app, or badge-reader punch endpoint. Automatically pairs `clock_in` and `clock_out` against the employee's assigned shift and computes late minutes and overtime.

**Request:**

```json
{
    "employee_code": "NSG-0042",
    "punch_type": "clock_in",
    "punched_at_utc": "2026-12-11T03:04:15Z",
    "device_id": "BIO-DHK-FL3-01",
    "source": "biometric_terminal",
    "latitude": 23.8511,
    "longitude": 90.4264
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Clock-in recorded.",
    "data": {
        "attendance_log_id": 8841,
        "person_id": 42,
        "employee_code": "NSG-0042",
        "attendance_date": "2026-12-11",
        "clock_in_utc": "2026-12-11T03:04:15Z",
        "clock_out_utc": null,
        "status": "present",
        "late_minutes": 4
    }
}
```

#### `POST /api/v1/attendance/punches/batch` _(Scope: `attendance:write`)_

Ingests up to `500` offline-buffered punches from biometric terminals in a single idempotent transaction.

**Request:**

```json
{
    "device_id": "BIO-DHK-FL3-01",
    "punches": [
        {
            "external_event_id": "evt-9001",
            "employee_code": "NSG-0042",
            "punch_type": "clock_out",
            "punched_at_utc": "2026-12-11T12:10:00Z"
        },
        {
            "external_event_id": "evt-9002",
            "employee_code": "NSG-0105",
            "punch_type": "clock_in",
            "punched_at_utc": "2026-12-11T02:58:00Z"
        }
    ]
}
```

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": {
        "processed": 2,
        "duplicates_skipped": 0,
        "failed": 0,
        "errors": []
    }
}
```

#### `GET /api/v1/attendance/logs` _(Scope: `attendance:read`)_

Queries daily attendance records (`?date_from=2026-12-01&date_to=2026-12-11&branch_id=1`).

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 8841,
            "person_id": 42,
            "employee_code": "NSG-0042",
            "full_name": "Tanvir Ahmed",
            "attendance_date": "2026-12-11",
            "clock_in_utc": "2026-12-11T03:04:15Z",
            "clock_out_utc": "2026-12-11T12:10:00Z",
            "worked_minutes": 545,
            "late_minutes": 4,
            "overtime_minutes": 5,
            "status": "present"
        }
    ]
}
```

---

### 4.5 Leave Management (`leave:read`, `leave:write`)

#### `GET /api/v1/leave/balances` _(Scope: `leave:read`)_

Returns leave entitlements, accrued, taken, pending, and available balances (`?year=2026&person_id=42`).

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "person_id": 42,
            "employee_code": "NSG-0042",
            "year": 2026,
            "balances": [
                {
                    "leave_type_code": "ANNUAL",
                    "leave_type_name": "Annual Paid Leave",
                    "entitled_days": 18.0,
                    "carried_forward_days": 2.0,
                    "taken_days": 6.0,
                    "pending_days": 2.0,
                    "available_days": 12.0
                },
                {
                    "leave_type_code": "SICK",
                    "leave_type_name": "Sick Leave",
                    "entitled_days": 14.0,
                    "carried_forward_days": 0.0,
                    "taken_days": 1.0,
                    "pending_days": 0.0,
                    "available_days": 13.0
                }
            ]
        }
    ]
}
```

#### `GET /api/v1/leave/requests` _(Scope: `leave:read`)_

Lists leave requests filtered by status (`pending`, `approved`, `rejected`, `cancelled`) or date range.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 512,
            "person_id": 42,
            "employee_code": "NSG-0042",
            "full_name": "Tanvir Ahmed",
            "leave_type_code": "ANNUAL",
            "start_date": "2026-12-20",
            "end_date": "2026-12-21",
            "total_days": 2.0,
            "status": "pending",
            "reason": "Family travel",
            "submitted_at": "2026-12-11T09:15:00Z"
        }
    ]
}
```

#### `POST /api/v1/leave/requests` _(Scope: `leave:write`)_

Submits a leave request through the Leave Engine (validates balance, overlapping requests, and branch holidays).

**Request:**

```json
{
    "person_id": 42,
    "leave_type_code": "ANNUAL",
    "start_date": "2026-12-20",
    "end_date": "2026-12-21",
    "is_half_day": false,
    "reason": "Family travel"
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Leave request submitted for approval.",
    "data": {
        "id": 512,
        "status": "pending",
        "total_days": 2.0,
        "workflow_instance_id": 904
    }
}
```

#### `POST /api/v1/leave/requests/{id}/decision` _(Scope: `leave:write`)_

Approves or rejects a pending leave request from an external workflow portal (e.g., Slack/Teams approval bot).

**Request:**

```json
{
    "decision": "approved",
    "approver_person_id": 12,
    "comments": "Approved. Handover confirmed."
}
```

**Response (`200 OK`):**

```json
{
    "status": "success",
    "message": "Leave request approved.",
    "data": {
        "id": 512,
        "status": "approved",
        "decided_at": "2026-12-11T15:10:00Z"
    }
}
```

---

### 4.6 Payroll & ERP General Ledger Exports (`payroll:read`, `payroll:write`)

#### `GET /api/v1/payroll/runs` _(Scope: `payroll:read`)_

Lists monthly/bi-weekly payroll runs (`?year=2026&legal_entity_id=1`).

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 18,
            "run_code": "PAY-2026-11-NSGBD",
            "legal_entity_id": 1,
            "period_start": "2026-11-01",
            "period_end": "2026-11-30",
            "pay_date": "2026-12-03",
            "currency": "BDT",
            "employee_count": 140,
            "total_gross": 14850000.0,
            "total_deductions": 1420000.0,
            "total_net_pay": 13430000.0,
            "status": "disbursed"
        }
    ]
}
```

#### `GET /api/v1/payroll/runs/{id}/payslips` _(Scope: `payroll:read`)_

Returns itemized payslip breakdowns (earnings, allowances, overtime, tax, provident fund, net pay, bank account) for all employees in a payroll run.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "payslip_id": 2410,
            "payroll_run_id": 18,
            "person_id": 42,
            "employee_code": "NSG-0042",
            "full_name": "Tanvir Ahmed",
            "cost_centre_code": "CC-4100",
            "currency": "BDT",
            "earnings": {
                "basic_salary": 95000.0,
                "house_rent_allowance": 35000.0,
                "medical_allowance": 10000.0,
                "conveyance_allowance": 5000.0,
                "overtime_pay": 1250.0
            },
            "deductions": {
                "income_tax_tds": 8500.0,
                "provident_fund_employee": 4750.0
            },
            "gross_pay": 146250.0,
            "total_deductions": 13250.0,
            "net_pay": 133000.0,
            "payment_status": "paid"
        }
    ]
}
```

#### `GET /api/v1/payroll/runs/{id}/gl-journal` _(Scope: `payroll:read`)_

Exports double-entry General Ledger accounting journal lines grouped by Cost Centre for direct import into SAP, Oracle NetSuite, Odoo, QuickBooks, or Tally.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": {
        "payroll_run_id": 18,
        "run_code": "PAY-2026-11-NSGBD",
        "posting_date": "2026-11-30",
        "currency": "BDT",
        "balanced": true,
        "total_debit": 14850000.0,
        "total_credit": 14850000.0,
        "lines": [
            {
                "line_no": 1,
                "gl_account": "6100-10",
                "account_name": "Salaries & Wages Expense",
                "cost_centre_code": "CC-4100",
                "debit": 8420000.0,
                "credit": 0.0,
                "narration": "Nov 2026 Gross Payroll - Engineering"
            },
            {
                "line_no": 2,
                "gl_account": "2110-00",
                "account_name": "Net Salaries Payable",
                "cost_centre_code": "CC-4100",
                "debit": 0.0,
                "credit": 7610000.0,
                "narration": "Nov 2026 Net Salary Liability"
            },
            {
                "line_no": 3,
                "gl_account": "2120-00",
                "account_name": "Payroll Income Tax (TDS) Payable",
                "cost_centre_code": "CC-4100",
                "debit": 0.0,
                "credit": 810000.0,
                "narration": "Nov 2026 Statutory Tax Withholding"
            }
        ]
    }
}
```

#### `POST /api/v1/payroll/runs` _(Scope: `payroll:write`)_

Creates and calculates a draft payroll run for a legal entity and pay period.

**Request:**

```json
{
    "legal_entity_id": 1,
    "period_start": "2026-12-01",
    "period_end": "2026-12-31",
    "pay_date": "2027-01-03"
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Draft payroll run calculated.",
    "data": {
        "id": 19,
        "run_code": "PAY-2026-12-NSGBD",
        "status": "draft",
        "employee_count": 142
    }
}
```

---

### 4.7 Recruitment & Career Portal Integration (`recruitment:read`, `recruitment:write`)

#### `GET /api/v1/recruitment/openings` _(Scope: `recruitment:read`)_

Lists published job openings for your corporate website careers page or external job boards (LinkedIn, Indeed, Bdjobs).

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 7,
            "uuid": "5e19a0c4-2d11-48f3-b9a2-1c84e7f09211",
            "requisition_code": "REQ-2026-019",
            "title": "Senior Backend Laravel Engineer",
            "department": "Software Engineering & Cloud",
            "branch": "Dhaka Corporate Headquarters",
            "employment_type": "full_time",
            "openings_count": 2,
            "published_at": "2026-12-01T08:00:00Z",
            "closing_date": "2026-12-31",
            "status": "published"
        }
    ]
}
```

#### `POST /api/v1/recruitment/applications` _(Scope: `recruitment:write`)_

Submits a candidate application directly from an external careers website or ATS portal (`multipart/form-data` or JSON with base64/URL resume).

**Request:**

```json
{
    "job_opening_id": 7,
    "source": "corporate_website",
    "candidate": {
        "first_name": "Sadia",
        "last_name": "Islam",
        "email": "sadia.islam@example.com",
        "phone": "+8801712345678",
        "linkedin_url": "[https://linkedin.com/in/sadia-islam-dev](https://linkedin.com/in/sadia-islam-dev)",
        "years_of_experience": 5,
        "expected_salary": 140000
    },
    "cover_letter": "5+ years building high-throughput Laravel and MariaDB enterprise platforms."
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Application submitted.",
    "data": {
        "application_id": 304,
        "candidate_id": 289,
        "stage": "applied",
        "submitted_at": "2026-12-11T15:15:00Z"
    }
}
```

---

### 4.8 Expenses & Audit Logs (`expenses:read`, `expenses:write`, `audit:read`)

#### `POST /api/v1/expenses/claims` _(Scope: `expenses:write`)_

Submits an employee expense claim (e.g., from a corporate card feed or travel booking integration).

**Request:**

```json
{
    "person_id": 42,
    "expense_category_code": "TRAVEL",
    "expense_date": "2026-12-10",
    "currency": "BDT",
    "amount": 4850.0,
    "merchant_name": "US-Bangla Airlines",
    "description": "Dhaka to Chattogram client site visit",
    "external_reference": "CARD-TXN-774829"
}
```

**Response (`201 Created`):**

```json
{
    "status": "success",
    "message": "Expense claim submitted.",
    "data": {
        "id": 91,
        "status": "pending",
        "amount": 4850.0,
        "currency": "BDT"
    }
}
```

#### `GET /api/v1/audit-logs` _(Scope: `audit:read`)_

Streams immutable security and compliance audit logs to a SIEM (Splunk, Wazuh, Elastic SIEM) using `?filter[updated_since]=2026-12-11T00:00:00Z`.

**Response (`200 OK`):**

```json
{
    "status": "success",
    "data": [
        {
            "id": 14209,
            "event": "employee.created",
            "auditable_type": "Person",
            "auditable_id": 105,
            "actor_type": "api_client",
            "actor_identifier": "cli_noor_erp_01",
            "ip_address": "192.168.68.50",
            "created_at": "2026-12-11T15:08:44Z"
        }
    ]
}
```

---

## 5. Outbound Webhooks & HMAC Signature Verification

### 5.1 Supported Webhook Events

Configure a target HTTPS URL under **Site Settings → Integrations & API** (`/administration/settings?tab=integrations`) to receive real-time HTTP `POST` events dispatched asynchronously by `hrms-worker.service`:

- `employee.created`
- `employee.updated`
- `employee.assignment_changed`
- `employee.offboarded`
- `attendance.punched`
- `leave.request_submitted`
- `leave.request_decided`
- `payroll.run_locked`
- `payroll.run_disbursed`
- `recruitment.application_received`
- `expense.claim_approved`

### 5.2 Webhook Payload & Headers

Every outbound webhook includes:

- `X-HRMS-Event`: Event name (e.g., `employee.created`)
- `X-HRMS-Delivery-ID`: Unique UUID for replay prevention
- `X-HRMS-Timestamp`: Unix epoch timestamp
- `X-HRMS-Signature`: `sha256=<HMAC_SHA256_HEX>` computed over `"<timestamp>.<raw_json_body>"` using your API Client's `webhook_secret`.

```json
{
    "event": "employee.created",
    "delivery_id": "7a41d8c2-90f1-4b3e-8d2c-1f9a0e7b6c5d",
    "occurred_at": "2026-12-11T15:08:44Z",
    "data": {
        "id": 105,
        "employee_code": "NSG-0105",
        "full_name": "Nusrat Jahan",
        "work_email": "nusrat.jahan@noorstaffing.com",
        "department_code": "ENG",
        "hire_date": "2026-12-15"
    }
}
```

### 5.3 Verifying Webhook Signatures in Receiving Systems

#### Node.js / Express Example

```javascript
import crypto from "crypto";

export function verifyHrmsWebhook(req, res, next) {
    const signature = req.header("X-HRMS-Signature") || "";
    const timestamp = req.header("X-HRMS-Timestamp") || "";
    const rawBody = req.rawBody; // raw UTF-8 request body string

    const expected =
        "sha256=" +
        crypto
            .createHmac("sha256", process.env.HRMS_WEBHOOK_SECRET)
            .update(`${timestamp}.${rawBody}`)
            .digest("hex");

    const isValid =
        signature.length === expected.length &&
        crypto.timingSafeEqual(Buffer.from(signature), Buffer.from(expected));

    if (!isValid) {
        return res.status(401).json({ error: "Invalid webhook signature" });
    }
    next();
}
```

#### PHP / Laravel Receiver Example

```php
$signature = $request->header('X-HRMS-Signature', '');
$timestamp = $request->header('X-HRMS-Timestamp', '');
$payload = $timestamp . '.' . $request->getContent();
$expected = 'sha256=' . hash_hmac('sha256', $payload, config('services.hrms.webhook_secret'));

abort_unless(hash_equals($expected, $signature), 401, 'Invalid HRMS webhook signature');
```

---

## 6. Testing Every Endpoint with Postman

### 6.1 Configure Postman Environment Variables

1. Open **Postman** → click **Environments** (left sidebar) → **+** → name it `Enterprise HRMS - Production`.
2. Add the following variables:

| Variable         | Initial Value                   | Current Value                   |
| :--------------- | :------------------------------ | :------------------------------ |
| `base_url`       | `https://192.168.68.132/api/v1` | `https://192.168.68.132/api/v1` |
| `client_id`      | `cli_noor_erp_01`               | `cli_noor_erp_01`               |
| `client_secret`  | `sec_live_...`                  | `sec_live_...`                  |
| `access_token`   | `hrms_live_...`                 | `hrms_live_...`                 |
| `employee_id`    | `42`                            | `42`                            |
| `payroll_run_id` | `18`                            | `18`                            |

3. **Disable SSL Certificate Verification for Self-Signed LAN VMs:**
   If testing against `https://192.168.68.132` with a self-signed certificate, go to **Postman → Settings (⚙️) → General** and turn **SSL certificate verification** to **OFF**. _(Keep it ON for public domains with Let's Encrypt SSL.)_

### 6.2 Configure Collection-Level Auth & Automated Tests

1. Create a new Collection named **Enterprise HRMS API v1**.
2. Open the Collection's **Authorization** tab:
    - **Type:** `Bearer Token`
    - **Token:** `{{access_token}}`
3. Open the Collection's **Pre-request Script** tab to automatically inject `Accept: application/json` and a unique `Idempotency-Key` on every `POST` request:

```javascript
pm.request.headers.upsert({ key: "Accept", value: "application/json" });

if (
    pm.request.method === "POST" &&
    !pm.request.headers.has("Idempotency-Key")
) {
    pm.request.headers.upsert({
        key: "Idempotency-Key",
        value: pm.variables.replaceIn("{{$guid}}"),
    });
}
```

4. Open the Collection's **Tests** (Post-response) tab to validate response structure and latency across all requests:

```javascript
pm.test("Response time is under 1500ms", function () {
    pm.expect(pm.response.responseTime).to.be.below(1500);
});

pm.test("Response returns valid JSON envelope", function () {
    pm.response.to.be.json;
    const body = pm.response.json();
    pm.expect(body).to.have.property("status");
});
```

5. On the **`POST {{base_url}}/auth/token`** request, add this **Post-response Script** so Postman automatically stores the newly issued Bearer token into `{{access_token}}`:

```javascript
if (pm.response.code === 200) {
    const json = pm.response.json();
    if (json.data && json.data.access_token) {
        pm.environment.set("access_token", json.data.access_token);
        console.log("Updated access_token in active environment.");
    }
}
```

### 6.3 Recommended Postman Smoke-Test Sequence

Run these 6 requests in order using Postman's **Collection Runner**:

1. `GET {{base_url}}/health` → Expect `200 OK` (`database: "connected"`, `queue_worker: "active"`).
2. `POST {{base_url}}/auth/token` → Expect `200 OK` and auto-populate `{{access_token}}`.
3. `GET {{base_url}}/auth/me` → Expect `200 OK` and verify granted scopes.
4. `GET {{base_url}}/organization/legal-entities` → Expect `200 OK` and confirm `Noor Staffing Group`.
5. `POST {{base_url}}/attendance/punch` → Expect `201 Created` (re-send with the same `Idempotency-Key` header and confirm it returns the cached response without creating a duplicate row).
6. `GET {{base_url}}/employees?per_page=10` → Expect `200 OK` with `meta.total` and `links`.

---

## 7. Integrating Enterprise HRMS with External Systems

### 7.1 Biometric & Time-Clock Hardware Integration

- **Push Model (Recommended):** Configure your biometric gateway middleware (ZKTeco, Hikvision, Suprema, or custom Python/Node bridge) to call `POST /api/v1/attendance/punch` on every scan, or buffer offline punches locally in SQLite and flush every 60 seconds via `POST /api/v1/attendance/punches/batch`.
- **Key Best Practices:**
    - Always pass a deterministic `external_event_id` (such as `<device_id>-<employee_code>-<unix_timestamp>`) inside batch payloads so network retries never double-count punches.
    - Ensure all timestamps are converted to **UTC ISO-8601** (`2026-12-11T03:04:15Z`).

### 7.2 ERP & Accounting System Integration (SAP, NetSuite, Odoo, QuickBooks)

- **Trigger:** Listen for the `payroll.run_disbursed` outbound webhook (or poll `GET /api/v1/payroll/runs?filter[status]=disbursed`).
- **Sync Flow:**
    1. Fetch cost centre mappings via `GET /api/v1/organization/cost-centres`.
    2. Pull the balanced double-entry journal via `GET /api/v1/payroll/runs/{id}/gl-journal`.
    3. Assert `data.balanced === true` and `data.total_debit === data.total_credit` before posting the journal voucher into your ERP General Ledger.
    4. Optionally pull per-employee bank disbursement lines from `GET /api/v1/payroll/runs/{id}/payslips` to generate ISO 20022 / EFT bank payment files.

### 7.3 Corporate Website Careers Portal & Job Board Integration

- **Job Listings:** Cache `GET /api/v1/recruitment/openings` on your public careers site (refresh every 15 minutes via cron or on webhook events).
- **Candidate Applications:** Submit applicant forms server-side from your website backend to `POST /api/v1/recruitment/applications` using an API token scoped strictly to `recruitment:read` and `recruitment:write`. Never expose your `hrms_live_...` Bearer token in client-side browser JavaScript.

### 7.4 Identity Provider (Active Directory / Okta / Entra ID) Sync

- **Inbound Provisioning:** When a new hire is created in HRMS (`employee.created` webhook), trigger an automation job to create their corporate mailbox/AD account, then write back their corporate `work_email` via `PATCH /api/v1/employees/{id}`.
- **Automated Offboarding:** When HR initiates separation in HRMS (`employee.offboarded` webhook), schedule automated Active Directory / Google Workspace account suspension on `last_working_date`.

### 7.5 Production Integration Checklist

- **Never embed Bearer tokens in frontend/mobile apps:** Always proxy external calls through a backend service.
- **Implement exponential backoff on `429` and `5xx`:** Respect the `Retry-After` HTTP response header on `429 Rate Limit Exceeded`.
- **Use `Idempotency-Key` on every mutating `POST`:** Guarantees at-most-once execution across unstable networks.
- **Monitor `api_clients` activity:** Periodically rotate `client_secret` keys and restrict `allowed_ips` to your integration servers' static IP addresses under **Site Settings → Integrations & API**.

---

## 8. Step-by-Step Postman Setup & Complete 40-Endpoint Live Testing Guide

This section provides the exact step-by-step Postman setup and live testing order for all **40 active `/api/v1/*` routes** registered in `routes/api.php` (using Bearer Token or `X-API-Key` authentication managed in `/administration/settings?tab=api`).

### 8.1 Step 1 — Create Two Test API Keys on Your Target Server

1. Sign in as **Global Super Administrator** on your target server (`http://localhost:8000/administration/settings?tab=api` for local XAMPP, or `https://<SERVER_IP_OR_DOMAIN>/administration/settings?tab=api` for Linux).
2. Create **Client #1 (`Postman Full Suite`)**:
    - **Scopes:** Enter `*` (wildcard grants all scopes) — or select all 17 active scopes: `org:read`, `employees:read`, `employees:write`, `attendance:read`, `attendance:write`, `leave:read`, `leave:write`, `leave:approve`, `approvals:read`, `approvals:write`, `payroll:read`, `expenses:read`, `expenses:write`, `expenses:approve`, `recruitment:read`, `recruitment:write`, `reports:export`.
    - **Legal Entity Scope:** Leave empty (All Entities).
    - **IP Allowlist:** Leave empty.
    - **Rate Limit:** `120` (or `300` if running the full Collection Runner back-to-back).
    - Copy the generated `nsg_live_...` token immediately (hashed with SHA-256 at rest and shown only once).
3. Create **Client #2 (`Postman Restricted Scope`)** for negative security tests:
    - **Scopes:** Select **`org:read`** only.
    - **Legal Entity Scope:** Select **`LE-NSG-US`** only.
    - Copy this second `nsg_live_...` token.

### 8.2 Step 2 — Extract Live Test IDs from the Target Database

Run this read-only one-liner on your target server (replace `/var/www/enterprise-hrms` with `/c/xampp/htdocs/enterprise-hrms` on Windows XAMPP Git Bash) to print valid codes and UUIDs for your Postman environment:

```bash
cd /var/www/enterprise-hrms && php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $db=Illuminate\Support\Facades\DB::class; $us=$db::table("legal_entities")->where("code","LE-NSG-US")->first(["id","code"])??$db::table("legal_entities")->orderBy("id")->first(["id","code"]); $emp=$db::table("employments")->whereNull("deleted_at")->orderBy("id")->first(["uuid","employee_number"]); echo json_encode(["legal_entity_code"=>$us->code??"LE-NSG-US","emp_number"=>$emp->employee_number??"","emp_uuid"=>$emp->uuid??"","branch_code"=>$db::table("branches")->where("legal_entity_id",$us->id??1)->whereNull("deleted_at")->value("code")??"","department_code"=>$db::table("departments")->where("legal_entity_id",$us->id??1)->whereNull("deleted_at")->value("code")??"","position_code"=>$db::table("job_positions")->where("legal_entity_id",$us->id??1)->whereNull("deleted_at")->value("code")??"","leave_type_code"=>$db::table("leave_types")->orderBy("id")->value("code")??"annual","payroll_run_uuid"=>$db::table("payroll_runs")->orderByDesc("id")->value("uuid")??"","job_opening_id"=>$db::table("job_openings")->orderByDesc("id")->value("id")??"","approval_uuid"=>$db::table("workflow_instances")->where("status","pending")->orderByDesc("id")->value("uuid")??""], JSON_PRETTY_PRINT)."\n";'
```

### 8.3 Step 3 — Configure Postman Environment & SSL Verification

1. Open **Postman -> Environments -> `+`** and create **`Dev:HRMS`** (or `Prod:HRMS`).
2. Add the variables below, verify every checkbox is enabled, and press **`Ctrl + S`**:

| Variable            | Value to Set                    | Notes                                                                                                                                                                                                          |
| :------------------ | :------------------------------ | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `base_url`          | `https://192.168.68.132/api/v1` | Use `http://localhost:8000/api/v1` for local XAMPP. **Use `https://` for Linux Nginx** (plain `http://` redirects `301` and strips the `Authorization` header). No trailing slash, no `GET` prefix, no spaces. |
| `api_token`         | `nsg_live_...`                  | Client #1 (Full Scope) generated on this same server                                                                                                                                                           |
| `restricted_token`  | `nsg_live_...`                  | Client #2 (`org:read` + `LE-NSG-US` only)                                                                                                                                                                      |
| `admin_email`       | `admin@noorstaffing.com`        | Active login email for `/auth/mobile-login`                                                                                                                                                                    |
| `admin_password`    | `<your-password>`               | Active login password                                                                                                                                                                                          |
| `legal_entity_code` | `LE-NSG-US`                     | From Step 8.2                                                                                                                                                                                                  |
| `emp_number`        | `100001`                        | From Step 8.2                                                                                                                                                                                                  |
| `emp_uuid`          | `<uuid>`                        | From Step 8.2                                                                                                                                                                                                  |
| `branch_code`       | `<branch-code>`                 | From Step 8.2                                                                                                                                                                                                  |
| `department_code`   | `IT-ENG`                        | From Step 8.2                                                                                                                                                                                                  |
| `position_code`     | `<position-code>`               | From Step 8.2                                                                                                                                                                                                  |
| `leave_type_code`   | `annual`                        | From Step 8.2                                                                                                                                                                                                  |
| `payroll_run_uuid`  | _(UUID or blank)_               | Auto-captured by Request #29                                                                                                                                                                                   |
| `job_opening_id`    | _(ID or blank)_                 | Auto-captured by Request #34                                                                                                                                                                                   |
| `approval_uuid`     | _(UUID or blank)_               | Auto-captured by Request #27                                                                                                                                                                                   |
| `created_emp_uuid`  | _(leave blank)_                 | Auto-captured by Request #11                                                                                                                                                                                   |
| `leave_uuid`        | _(leave blank)_                 | Auto-captured by Request #25                                                                                                                                                                                   |
| `expense_uuid`      | _(leave blank)_                 | Auto-captured by Request #32                                                                                                                                                                                   |

3. Select **`Dev:HRMS`** in Postman's top-right environment dropdown.
4. **Self-Signed LAN VM Only:** Turn **OFF** **Postman -> Settings -> General -> SSL certificate verification**. _(Keep **ON** for public Let's Encrypt domains.)_

### 8.4 Step 4 — Configure Collection-Level Auth & Scripts

Create a Collection named **`Enterprise HRMS API v1`**, open its settings tabs, and press **`Ctrl + S`**:

1. **Authorization tab:**
    - **Auth Type:** `Bearer Token`
    - **Token:** `{{api_token}}` _(confirm it is not highlighted red)_
    - Leave all child requests set to **`Inherit auth from parent`** (except negative security tests in Folder 11).
2. **Scripts -> Pre-request tab:**

```javascript
pm.request.headers.upsert({ key: "Accept", value: "application/json" });

if (["POST", "PATCH", "PUT"].includes(pm.request.method)) {
    pm.request.headers.upsert({
        key: "Content-Type",
        value: "application/json",
    });
}

if (
    pm.request.method === "POST" &&
    !pm.request.headers.has("Idempotency-Key")
) {
    pm.request.headers.upsert({
        key: "Idempotency-Key",
        value: pm.variables.replaceIn("{{$guid}}"),
    });
}
```

3. **Scripts -> Post-response tab:**

```javascript
pm.test("Returns JSON response", function () {
    pm.response.to.be.json;
});
pm.test("Response time under 2000ms", function () {
    pm.expect(pm.response.responseTime).to.be.below(2000);
});
```

### 8.5 Step 5 — Add & Test All 40 Live Endpoints (Folders 01–10)

> **URL Formatting Rule:** Never paste `GET ` or spaces inside the Postman URL bar. Enter exact URLs such as `{{base_url}}/health`.

#### Folder 01 — Health & Capabilities (2 Endpoints)

1. **`GET {{base_url}}/health`** _(Valid Token)_ — Expect `200 OK` (`status: "ok"`, `api_version: "v1"`, `scopes`, `entity_scope`, `server_time_utc`).
2. **`GET {{base_url}}/client/capabilities`** _(Valid Token)_ — Expect `200 OK` with active client capabilities.

#### Folder 02 — Mobile ESS Auth & Profile (2 Endpoints)

3. **`POST {{base_url}}/auth/mobile-login`** _(Scope: `employees:read`)_ — Expect `200 OK` (`401 invalid_credentials` on wrong password):
    ```json
    {
        "email": "{{admin_email}}",
        "password": "{{admin_password}}"
    }
    ```
4. **`GET {{base_url}}/me?employee_number={{emp_number}}`** _(Scope: `employees:read`)_ — Expect `200 OK` (`422` when both `employee_number` and `email` are omitted).

#### Folder 03 — Organization Structure (4 Endpoints)

5. **`GET {{base_url}}/organization/entities?page=1&per_page=10`** _(Scope: `org:read`)_ — Expect `200 OK`.
6. **`GET {{base_url}}/organization/branches?entity_id=1&page=1&per_page=10`** _(Scope: `org:read`)_ — Expect `200 OK`.
7. **`GET {{base_url}}/organization/departments?entity_id=1&page=1&per_page=10`** _(Scope: `org:read`)_ — Expect `200 OK`.
8. **`GET {{base_url}}/organization/cost-centres?page=1&per_page=10`** _(Scope: `org:read`)_ — Expect `200 OK`.

#### Folder 04 — Employees Lifecycle (5 Endpoints)

9. **`GET {{base_url}}/employees?page=1&per_page=10&status=active`** _(Scope: `employees:read`)_ — Expect `200 OK`.
10. **`GET {{base_url}}/employees/{{emp_uuid}}`** _(Scope: `employees:read`)_ — Expect `200 OK` (`404` on fake UUID).
11. **`POST {{base_url}}/employees`** _(Scope: `employees:write`)_ — Expect `201 Created`:
    ```json
    {
        "first_name": "Postman",
        "last_name": "ApiTest",
        "work_email": "postman.apitest@noorstaffing.com",
        "legal_entity_code": "{{legal_entity_code}}",
        "branch_code": "{{branch_code}}",
        "department_code": "{{department_code}}",
        "position_code": "{{position_code}}",
        "employee_number": "999901",
        "hire_date": "2026-12-23",
        "employment_type_code": "full_time"
    }
    ```
    _Post-response Script:_
    ```javascript
    if (pm.response.code === 201) {
        const body = pm.response.json();
        if (body.data && body.data.uuid) {
            pm.environment.set("created_emp_uuid", body.data.uuid);
        }
    }
    ```
12. **`PATCH {{base_url}}/employees/{{created_emp_uuid}}`** _(Scope: `employees:write`)_ — Expect `200 OK`:
    ```json
    {
        "preferred_name": "Postman Tester",
        "status_code": "active"
    }
    ```
13. **`POST {{base_url}}/employees/{{created_emp_uuid}}/terminate`** _(Scope: `employees:write`)_ — Expect `200 OK`:
    ```json
    {
        "last_working_date": "2026-12-31",
        "remarks": "Postman API lifecycle test termination"
    }
    ```

#### Folder 05 — Attendance, Shifts, Holidays, Timesheets & Overtime (9 Endpoints)

14. **`GET {{base_url}}/attendance/shifts?page=1&per_page=10`** _(Scope: `attendance:read`)_ — Expect `200 OK`.
15. **`GET {{base_url}}/attendance/holidays?year=2026&page=1&per_page=10`** _(Scope: `attendance:read`)_ — Expect `200 OK`.
16. **`GET {{base_url}}/attendance/records?employee_number={{emp_number}}&date_from=2026-12-01&date_to=2026-12-31`** _(Scope: `attendance:read`)_ — Expect `200 OK`.
17. **`GET {{base_url}}/attendance/timesheets?page=1&per_page=10`** _(Scope: `attendance:read`)_ — Expect `200 OK`.
18. **`GET {{base_url}}/attendance/overtime?page=1&per_page=10`** _(Scope: `attendance:read`)_ — Expect `200 OK`.
19. **`POST {{base_url}}/attendance/clock`** _(Scope: `attendance:write`)_ — Run once with `"clock_in"` and once with `"clock_out"` (Expect `201 Created`):
    ```json
    {
        "employee_number": "{{emp_number}}",
        "action": "clock_in",
        "occurred_at_utc": "2026-12-23T09:00:00Z",
        "source": "postman_biometric"
    }
    ```
20. **`POST {{base_url}}/attendance/bulk-punches`** _(Scope: `attendance:write`)_ — Expect `200 OK`:
    ```json
    {
        "punches": [
            {
                "employee_number": "{{emp_number}}",
                "action": "clock_in",
                "occurred_at_utc": "2026-12-22T09:05:00Z",
                "source": "pos_bulk"
            },
            {
                "employee_number": "{{emp_number}}",
                "action": "clock_out",
                "occurred_at_utc": "2026-12-22T18:00:00Z",
                "source": "pos_bulk"
            }
        ]
    }
    ```
21. **`POST {{base_url}}/attendance/timesheets`** _(Scope: `attendance:write`)_ — Expect `201 Created`:
    ```json
    {
        "employee_number": "{{emp_number}}",
        "period_start_date": "2026-12-14",
        "period_end_date": "2026-12-20",
        "total_regular_hours": 40,
        "total_overtime_hours": 2.5
    }
    ```
22. **`POST {{base_url}}/attendance/overtime`** _(Scope: `attendance:write`)_ — Expect `201 Created`:
    ```json
    {
        "employee_number": "{{emp_number}}",
        "overtime_date": "2026-12-23",
        "requested_hours": 2.5,
        "reason": "Year-end payroll reconciliation"
    }
    ```

#### Folder 06 — Leave Management (4 Endpoints)

23. **`GET {{base_url}}/leave/balances?employee_number={{emp_number}}&year=2026&page=1&per_page=10`** _(Scope: `leave:read`)_ — Expect `200 OK`.
24. **`GET {{base_url}}/leave/requests?status=pending&page=1&per_page=10`** _(Scope: `leave:read`)_ — Expect `200 OK`.
25. **`POST {{base_url}}/leave/requests`** _(Scope: `leave:write`)_ — Expect `201 Created`:
    ```json
    {
        "employee_number": "{{emp_number}}",
        "leave_type_code": "{{leave_type_code}}",
        "start_date": "2026-12-28",
        "end_date": "2026-12-29",
        "day_portion": "full_day",
        "reason": "Postman API test leave"
    }
    ```
    _Post-response Script:_
    ```javascript
    if (pm.response.code === 201) {
        const body = pm.response.json();
        if (body.data && body.data.uuid) {
            pm.environment.set("leave_uuid", body.data.uuid);
        }
    }
    ```
26. **`POST {{base_url}}/leave/requests/{{leave_uuid}}/decide`** _(Scope: `leave:approve`)_ — Expect `200 OK`:
    ```json
    {
        "decision": "approved",
        "comments": "Approved via Postman API test"
    }
    ```

#### Folder 07 — Unified Approvals Inbox (2 Endpoints)

27. **`GET {{base_url}}/approvals?status=pending&page=1&per_page=10`** _(Scope: `approvals:read`)_ — Expect `200 OK`.
    _Post-response Script:_
    ```javascript
    if (pm.response.code === 200) {
        const items = pm.response.json().data || [];
        if (items.length > 0 && items[0].uuid) {
            pm.environment.set("approval_uuid", items[0].uuid);
        }
    }
    ```
28. **`POST {{base_url}}/approvals/{{approval_uuid}}/act`** _(Scope: `approvals:write`)_ — Expect `200 OK` (`404` if no pending workflow exists):
    ```json
    {
        "decision": "approved",
        "comments": "Approved via mobile manager API"
    }
    ```

#### Folder 08 — Payroll Runs & Payslips (2 Endpoints)

29. **`GET {{base_url}}/payroll/runs?page=1&per_page=10`** _(Scope: `payroll:read`)_ — Expect `200 OK`.
    _Post-response Script:_
    ```javascript
    if (pm.response.code === 200) {
        const items = pm.response.json().data || [];
        if (items.length > 0 && items[0].uuid) {
            pm.environment.set("payroll_run_uuid", items[0].uuid);
        }
    }
    ```
30. **`GET {{base_url}}/payroll/runs/{{payroll_run_uuid}}/payslips?page=1&per_page=10`** _(Scope: `payroll:read`)_ — Expect `200 OK` (`404` if no payroll runs exist).

#### Folder 09 — Expense Claims (3 Endpoints)

31. **`GET {{base_url}}/expenses/claims?page=1&per_page=10`** _(Scope: `expenses:read`)_ — Expect `200 OK`.
32. **`POST {{base_url}}/expenses/claims`** _(Scope: `expenses:write`)_ — Expect `201 Created`:
    ```json
    {
        "employee_number": "{{emp_number}}",
        "title": "Client Travel Reimbursement (API Test)",
        "amount": 125.5,
        "expense_date": "2026-12-23",
        "description": "Airport shuttle and client lunch"
    }
    ```
    _Post-response Script:_
    ```javascript
    if (pm.response.code === 201) {
        const body = pm.response.json();
        if (body.data && body.data.uuid) {
            pm.environment.set("expense_uuid", body.data.uuid);
        }
    }
    ```
33. **`POST {{base_url}}/expenses/claims/{{expense_uuid}}/decide`** _(Scope: `expenses:approve`)_ — Expect `200 OK`:
    ```json
    {
        "decision": "approved"
    }
    ```

#### Folder 10 — Recruitment, Talent & BI Reports (7 Endpoints)

34. **`GET {{base_url}}/recruitment/openings?page=1&per_page=10`** _(Scope: `recruitment:read`)_ — Expect `200 OK`.
    _Post-response Script:_
    ```javascript
    if (pm.response.code === 200) {
        const items = pm.response.json().data || [];
        if (items.length > 0 && items[0].id) {
            pm.environment.set("job_opening_id", String(items[0].id));
        }
    }
    ```
35. **`POST {{base_url}}/recruitment/applications`** _(Scope: `recruitment:write`)_ — Expect `201 Created`:
    ```json
    {
        "job_opening_id": {{job_opening_id}},
        "first_name": "Candidate",
        "last_name": "Postman",
        "primary_email": "candidate.postman@example.com",
        "source": "corporate_website"
    }
    ```
36. **`GET {{base_url}}/recruitment/offboardings?page=1&per_page=10`** _(Scope: `employees:read`)_ — Expect `200 OK`.
37. **`GET {{base_url}}/talent/goals?page=1&per_page=10`** _(Scope: `employees:read`)_ — Expect `200 OK`.
38. **`GET {{base_url}}/talent/certifications?page=1&per_page=10`** _(Scope: `employees:read`)_ — Expect `200 OK`.
39. **`GET {{base_url}}/reports/headcount`** _(Scope: `reports:export`)_ — Expect `200 OK`.
40. **`GET {{base_url}}/reports/payroll-summary`** _(Scope: `reports:export`)_ — Expect `200 OK`.

### 8.6 Step 6 — Folder 11: Security, Scope Isolation, Idempotency & Audit Checks

1. **Missing Token (`401`):** `GET {{base_url}}/health` with **Auth = No Auth** -> Expect `401` (`error: "unauthorized"`).
2. **Invalid Token (`401`):** `GET {{base_url}}/health` with **Bearer Token = `invalid_key_123`** -> Expect `401` (`error: "invalid_token"`).
3. **Alternate Header (`X-API-Key`):** `GET {{base_url}}/health` with **Auth = No Auth** and Header `X-API-Key: {{api_token}}` -> Expect `200 OK`.
4. **Entity & Scope Isolation (`200` + `403`):** Using **Bearer Token = `{{restricted_token}}`**:
    - `GET {{base_url}}/organization/entities` -> Expect `200 OK` returning only `LE-NSG-US`.
    - `GET {{base_url}}/reports/headcount` -> Expect `403` (`error: "insufficient_scope"`).
5. **Idempotency Replay (`201`) & Conflict (`409`):**
    - Send `POST {{base_url}}/attendance/overtime` with manual Header `Idempotency-Key: postman-idem-001` -> Expect `201 Created`.
    - Re-send with the exact same key and body -> Expect `201 Created` with response header **`X-Idempotent-Replay: true`**.
    - Change `requested_hours` to `3.0` while keeping `Idempotency-Key: postman-idem-001` -> Expect `409 Conflict` (`error: "idempotency_conflict"`).
6. **Audit Telemetry Check:** Open `/administration/settings?tab=api`, click **Export API Logs CSV**, and confirm every Postman call was logged in `audit_logs`. Revoke temporary test keys when finished.

### 8.7 Step 7 — Run All Requests Automatically via Postman Collection Runner

1. Select **`Enterprise HRMS API v1`** in Postman -> click **Run**.
2. Confirm **`Dev:HRMS`** is active in the top-right environment picker.
3. Under **Settings**, enable **Keep variable values**, enable **Persist responses for a session**, and uncheck **Stop run if an error occurs**.
4. Click **Run Enterprise HRMS API v1** and review the summary report.
