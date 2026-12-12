# Enterprise HRMS (`enterprise_hrms`) — Complete MySQL Database Design & Relational Learning Guide

**Target RDBMS:** MySQL 8.0+ / MariaDB 10.11+ (InnoDB Storage Engine, `utf8mb4_unicode_ci` Collation)  
**Domain Context:** Noor Staffing Group (NSG) Multi-Country Enterprise HRMS (`workforce-management/`)  
**Purpose:** Complete relational schema reference and practical MySQL database engineering textbook grounded directly in this application's live tables, columns, primary keys, foreign keys, data types, normalization forms, indexing strategies, SQL views, transactions, and query optimization patterns.

---

## Table of Contents

1. [Core Relational Database Concepts Explained via Enterprise HRMS](#1-core-relational-database-concepts-explained-via-enterprise-hrms)
    - [1.1 Storage Engine (InnoDB), Character Set & Collation](#11-storage-engine-innodb-character-set--collation)
    - [1.2 MySQL Data Types & Column Modifiers Used in This System](#12-mysql-data-types--column-modifiers-used-in-this-system)
    - [1.3 Primary Keys (`id` vs `uuid`) & Surrogate vs Natural Keys](#13-primary-keys-id-vs-uuid--surrogate-vs-natural-keys)
    - [1.4 Foreign Keys & Referential Integrity Actions (`CASCADE`, `RESTRICT`, `SET NULL`)](#14-foreign-keys--referential-integrity-actions-cascade-restrict-set-null)
    - [1.5 Cardinality & Entity-Relationship Patterns (`1:1`, `1:N`, `M:N`, Self-Referencing, Polymorphic)](#15-cardinality--entity-relationship-patterns-11-1n-mn-self-referencing-polymorphic)
2. [Database Normalization (`1NF` → `2NF` → `3NF` → `BCNF`) & Strategic Denormalization](#2-database-normalization-1nf--2nf--3nf--bcnf--strategic-denormalization)
3. [Complete Domain-by-Domain Schema Blueprint & DDL Reference](#3-complete-domain-by-domain-schema-blueprint--ddl-reference)
    - [3.1 Module A: Master Reference & Multi-Country Geo/Currency Tables](#31-module-a-master-reference--multi-country-geocurrency-tables)
    - [3.2 Module B: Corporate Hierarchy & Legal Entities](#32-module-b-corporate-hierarchy--legal-entities)
    - [3.3 Module C: Global Person Identity, Contacts, Addresses & Dependents](#33-module-c-global-person-identity-contacts-addresses--dependents)
    - [3.4 Module D: Users, RBAC Permissions, Hierarchical Scopes, MFA & SSO](#34-module-d-users-rbac-permissions-hierarchical-scopes-mfa--sso)
    - [3.5 Module E: Employment Core, Effective-Dated Assignments & Reporting Managers](#35-module-e-employment-core-effective-dated-assignments--reporting-managers)
    - [3.6 Module F: Encrypted Document Vault & International Banking](#36-module-f-encrypted-document-vault--international-banking)
    - [3.7 Module G: Compensation, Multi-Country Statutory Payroll & Payslips](#37-module-g-compensation-multi-country-statutory-payroll--payslips)
    - [3.8 Module H: Leave Double-Entry Ledger, 3-Tier Paid Holidays & Attendance](#38-module-h-leave-double-entry-ledger-3-tier-paid-holidays--attendance)
    - [3.9 Module I: Recruitment (ATS), Onboarding & Offboarding Lifecycle](#39-module-i-recruitment-ats-onboarding--offboarding-lifecycle)
    - [3.10 Module J: Performance, Training & Multi-Receipt Expense Claims](#310-module-j-performance-training--multi-receipt-expense-claims)
    - [3.11 Module K: Dynamic Workflows, Out-of-Office Delegations & Custom Fields](#311-module-k-dynamic-workflows-out-of-office-delegations--custom-fields)
    - [3.12 Module L: Immutable Audit Logs, REST API v1 & Webhooks](#312-module-l-immutable-audit-logs-rest-api-v1--webhooks)
4. [Indexing Architecture & Query Optimization (`EXPLAIN`)](#4-indexing-architecture--query-optimization-explain)
5. [Production MySQL Views (`CREATE VIEW`) for Reporting & Security](#5-production-mysql-views-create-view-for-reporting--security)
6. [ACID Transactions, Locking, MySQL Variables & Practical SQL Cookbook](#6-acid-transactions-locking-mysql-variables--practical-sql-cookbook)

---

## 1. Core Relational Database Concepts Explained via Enterprise HRMS

### 1.1 Storage Engine (InnoDB), Character Set & Collation

Every table in `enterprise_hrms` runs on **InnoDB** with `utf8mb4` encoding:

```sql
ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
```

- **Why InnoDB?** Unlike MyISAM, InnoDB supports **ACID transactions** (`BEGIN`, `COMMIT`, `ROLLBACK`), **row-level locking** (so two HR managers approving different leave requests never block each other), **foreign key constraints**, and **crash recovery** via redo/undo logs.
- **Why `utf8mb4` + `utf8mb4_unicode_ci`?** Standard `utf8` in MySQL only stores up to 3 bytes per character and breaks on multi-byte scripts (Bengali `বাংলা`, Devanagari `हिन्दी`, emojis, and mathematical symbols). `utf8mb4` stores full 4-byte Unicode, and `unicode_ci` performs case-insensitive, accent-aware sorting across international employee names.

---

### 1.2 MySQL Data Types & Column Modifiers Used in This System

Choosing the exact right MySQL data type minimizes disk footprint, speeds up B-Tree index scans, and prevents silent rounding or overflow bugs.

| Category                   | MySQL Data Type                                    | Size                   | Where Used in `enterprise_hrms`                                             | Engineering Reason                                                                                                                                                                                    |
| :------------------------- | :------------------------------------------------- | :--------------------- | :-------------------------------------------------------------------------- | :---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Primary / Foreign Keys** | `BIGINT UNSIGNED AUTO_INCREMENT`                   | 8 bytes                | `id`, `person_id`, `employment_id`, `legal_entity_id`                       | Supports up to $1.84 \times 10^{19}$ rows; `UNSIGNED` doubles positive range and prevents negative IDs.                                                                                               |
| **Small Lookup / Counts**  | `SMALLINT UNSIGNED` / `TINYINT UNSIGNED`           | 2 bytes / 1 byte       | `step_order`, `leave_year`, `proficiency_level`                             | Saves 6–7 bytes per row compared to `BIGINT` on high-volume ledger tables.                                                                                                                            |
| **Boolean Flags**          | `TINYINT(1)`                                       | 1 byte                 | `is_active`, `is_primary`, `is_paid`, `mfa_enabled`                         | MySQL maps `BOOLEAN` to `TINYINT(1)` (`0` = false, `1` = true).                                                                                                                                       |
| **Public Identifiers**     | `CHAR(36)`                                         | 36 bytes fixed         | `uuid` on `persons`, `employments`, `payslips`, `leave_requests`            | Fixed-length `CHAR(36)` avoids length-prefix overhead of `VARCHAR` for RFC 4122 UUIDs.                                                                                                                |
| **ISO Codes & Hashes**     | `CHAR(2)`, `CHAR(3)`, `CHAR(64)`                   | 2 / 3 / 64 bytes       | `iso2` (`US`, `BD`), `currency_code` (`USD`, `BDT`), `key_hash` (`SHA-256`) | Fixed-width codes and SHA-256 hex digests never vary in length, making index lookups ultra-fast.                                                                                                      |
| **Variable Strings**       | `VARCHAR(n)`                                       | 1–2 bytes + length     | `email` (`191`), `employee_number` (`64`), `first_name` (`100`)             | `VARCHAR(191)` fits safely inside MySQL's 767-byte InnoDB index key prefix limit ($191 \times 4 = 764$ bytes).                                                                                        |
| **Exact Money & Balances** | `DECIMAL(18,4)` / `DECIMAL(12,2)` / `DECIMAL(8,4)` | Variable packed binary | `basic_salary_amount`, `net_pay_amount`, `available_balance_days`           | **Never use `FLOAT` or `DOUBLE` for money or leave days**—floating-point binary representation introduces rounding errors (`0.1 + 0.2 = 0.30000000000000004`). `DECIMAL` stores exact base-10 digits. |
| **Dates & UTC Timestamps** | `DATE`, `TIME`, `TIMESTAMP`, `DATETIME(6)`         | 3 / 3 / 4 / 8 bytes    | `hire_date`, `work_date`, `created_at`, `occurred_at`                       | `DATE` stores calendar dates without timezone drift; `DATETIME(6)` stores microsecond precision (`6` fractional digits) for immutable security audit trails.                                          |
| **Structured Payloads**    | `JSON` / `LONGTEXT`                                | Variable               | `calculation_trace`, `country_routing_details`, `webhook_events`            | Stores flexible per-country statutory breakdowns or custom field arrays while keeping relational columns strongly typed.                                                                              |
| **Soft Deletes**           | `TIMESTAMP NULL`                                   | 4 bytes                | `deleted_at` on `persons`, `employments`, `employee_documents`              | Preserves historical payroll, tax, and audit referential integrity when records are archived in the UI.                                                                                               |

---

### 1.3 Primary Keys (`id` vs `uuid`) & Surrogate vs Natural Keys

Every core entity table in `enterprise_hrms` uses a **Dual-Key Pattern**:

1. **Internal Clustered Primary Key (`id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`):**
    - InnoDB stores table rows physically sorted on disk by the **Primary Key** (a Clustered Index).
    - Sequential integers (`1, 2, 3...`) append new rows strictly at the end of the B-Tree leaf pages, preventing page splits and fragmentation, and keep foreign keys compact (8 bytes instead of 36 bytes).
2. **External Public Candidate Key (`uuid CHAR(36) NOT NULL UNIQUE`):**
    - Exposed in URLs (`/employees/{uuid}`, `/payroll/payslips/{uuid}`) and REST API v1 responses (`/api/v1/employees/{uuid}`).
    - Prevents **Insecure Direct Object Reference (IDOR)** enumeration attacks where an attacker guesses `/employees/101`, `/employees/102`, `/employees/103`.
3. **Natural Business Keys (`UNIQUE` constraints):**
    - Examples: `users.email`, `employments.employee_number`, `legal_entities.code`, `countries.iso2`.
    - Enforced via `UNIQUE` indexes rather than used as primary keys, so if an employee's email or employee number ever changes, child foreign keys do not need cascading updates.

---

### 1.4 Foreign Keys & Referential Integrity Actions (`CASCADE`, `RESTRICT`, `SET NULL`)

A **Foreign Key (FK)** enforces referential integrity at the database engine level so an orphan child record can never point to a non-existent parent row. `enterprise_hrms` uses three specific `ON DELETE` strategies based on business rules:

| Referential Action       | SQL Syntax                                                                         | Where Used in `enterprise_hrms`                                                                                                | Business Logic Rationale                                                                                                                                                                 |
| :----------------------- | :--------------------------------------------------------------------------------- | :----------------------------------------------------------------------------------------------------------------------------- | :--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **`ON DELETE RESTRICT`** | `FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE RESTRICT`                | `employments.person_id`, `leave_requests.employment_id`, `payroll_items.payroll_run_employee_id`                               | **Protects financial & legal history.** MySQL blocks deleting a `Person` or `Employment` if payroll runs, payslips, or leave ledgers exist.                                              |
| **`ON DELETE CASCADE`**  | `FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE`                 | `person_addresses.person_id`, `emergency_contacts.person_id`, `role_permissions.role_id`, `workflow_steps.workflow_version_id` | **Dependent child records.** If a parent `WorkflowVersion` or `Role` is deleted, its child steps or permission mappings have no standalone meaning and are cleaned up automatically.     |
| **`ON DELETE SET NULL`** | `FOREIGN KEY (parent_department_id) REFERENCES departments(id) ON DELETE SET NULL` | `departments.parent_department_id`, `users.person_id`, `hr_service_requests.resolved_by_user_id`                               | **Optional / historical references.** If a parent department or resolving admin is removed, the child department or resolved ticket remains intact with `NULL` in that reference column. |

---

### 1.5 Cardinality & Entity-Relationship Patterns (`1:1`, `1:N`, `M:N`, Self-Referencing, Polymorphic)

1. **One-to-One (`1:1`) — `users` ↔ `persons`:**
    - `users.person_id` is `NULL` for standalone system administrators (`admin@noorstaffing.com`) and populated with a `UNIQUE` FK to `persons.id` for employees and managers who log in.
2. **One-to-Many (`1:N`) — `persons` → `employments` → `employee_assignments`:**
    - One `Person` can have multiple `Employments` over time (e.g., rehires or cross-country intercompany transfers between `LE-NSG-US` and `LE-NSG-BD`), and each `Employment` has many effective-dated `EmployeeAssignments` (promotions, department transfers).
3. **Many-to-Many (`M:N` via Junction/Pivot Tables) — `users` ↔ `roles` & `roles` ↔ `permissions`:**
    - Resolved using normalized pivot tables (`user_roles` with composite PK `(user_id, role_id)` and `role_permissions` with composite PK `(role_id, permission_id)`).
4. **Self-Referencing Hierarchical Tree — `departments.parent_department_id` & `companies.parent_company_id`:**
    - A table references its own `id` to model arbitrary-depth org charts (Holding Group → Subsidiary → Division → Department → Sub-Team).
5. **Polymorphic / Dynamic Association — `user_scope_assignments` & `workflow_instances`:**
    - Uses a `(scope_type, scope_id)` or `(subject_type, subject_id)` pair so a single approval engine or scope authorization service can govern leaves, expenses, bank changes, and salary revisions without creating separate workflow tables per module.

---

## 2. Database Normalization (`1NF` → `2NF` → `3NF` → `BCNF`) & Strategic Denormalization

### Step-by-Step Normalization Applied in `enterprise_hrms`

1. **First Normal Form (`1NF` — Atomic Values & No Repeating Groups):**
    - _Anti-pattern avoided:_ Storing `phone_1, phone_2, phone_3` or comma-separated emergency contacts inside `persons`.
    - _Design in `enterprise_hrms`:_ Every cell holds a single atomic value, and repeating attributes are extracted into `person_contact_details` (one row per contact type: `work_email`, `personal_email`, `mobile`) and `emergency_contacts`.
2. **Second Normal Form (`2NF` — No Partial Dependencies on Composite Keys):**
    - _Anti-pattern avoided:_ Storing `role_name` or `permission_description` inside the `role_permissions (role_id, permission_id)` junction table.
    - _Design in `enterprise_hrms`:_ `role_permissions` contains only `(role_id, permission_id, created_at, updated_at)`—attributes that depend on the _entire_ composite key—while role metadata lives in `roles` and permission metadata lives in `permissions`.
3. **Third Normal Form (`3NF` — No Transitive Dependencies):**
    - _Anti-pattern avoided:_ Storing `country_name`, `currency_code`, and `department_name` directly on `employments`. If a department is renamed, thousands of employee rows would become inconsistent.
    - _Design in `enterprise_hrms`:_ `employments` stores `legal_entity_id` → `legal_entities` stores `country_id` and `base_currency_id` → `countries` and `currencies` hold the canonical names and ISO codes.
4. **Boyce-Codd Normal Form (`BCNF` — Every Determinant Is a Candidate Key):**
    - _Design in `enterprise_hrms`:_ Master lookup tables (`address_types`, `contact_types`, `relationships`, `leave_types`, `document_types`) enforce `UNIQUE(code)` so `code` and `id` are both candidate keys with zero overlapping functional dependencies.
5. **Intentional, Controlled Denormalization (Performance & Audit Snapshots):**
    - **Snapshot Integrity:** `payroll_items` stores `exchange_rate_snapshot`, `basic_amount`, and `net_pay_amount` as point-in-time values so future salary revisions or FX rate updates never retroactively alter historical payslips.
    - **Materialized Ledger Balance:** `leave_entitlements` maintains `available_balance_days` alongside `entitled_days`, `used_days`, and `pending_days` (updated atomically inside DB transactions alongside `leave_transactions`) so dashboard/API balance checks run in $O(1)$ without summing millions of ledger rows.

---

## 3. Complete Domain-by-Domain Schema Blueprint & DDL Reference

### 3.1 Module A: Master Reference & Multi-Country Geo/Currency Tables

```sql
CREATE TABLE countries (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    iso2 CHAR(2) NOT NULL UNIQUE,
    iso3 CHAR(3) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    phone_code VARCHAR(10) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE currencies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code CHAR(3) NOT NULL UNIQUE,
    name VARCHAR(100) NOT NULL,
    symbol VARCHAR(10) NOT NULL,
    decimal_places TINYINT UNSIGNED NOT NULL DEFAULT 2,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lookup dictionary tables (1NF/3NF normalized)
-- address_types (id, code UNIQUE, name)
-- contact_types (id, code UNIQUE, name)
-- relationships (id, code UNIQUE, name)
-- employment_types (id, code UNIQUE, name)
-- employment_statuses (id, code UNIQUE, name)
-- document_types (id, code UNIQUE, name)
-- bank_account_types (id, code UNIQUE, name)
-- expense_categories (id, code UNIQUE, name)
```

---

### 3.2 Module B: Corporate Hierarchy & Legal Entities

Models the multi-country corporate tree: **Organization Group → Companies/Subsidiaries → Legal Entities → Branches → Departments → Teams & Cost Centres**.

```sql
CREATE TABLE organization_groups (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    code VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE companies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_group_id BIGINT UNSIGNED NOT NULL,
    parent_company_id BIGINT UNSIGNED NULL,
    uuid CHAR(36) NOT NULL UNIQUE,
    code VARCHAR(40) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    company_type VARCHAR(40) NOT NULL DEFAULT 'subsidiary',
    status VARCHAR(30) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    CONSTRAINT fk_companies_org_group FOREIGN KEY (organization_group_id) REFERENCES organization_groups(id) ON DELETE RESTRICT,
    CONSTRAINT fk_companies_parent FOREIGN KEY (parent_company_id) REFERENCES companies(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE legal_entities (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    organization_group_id BIGINT UNSIGNED NOT NULL,
    company_id BIGINT UNSIGNED NULL,
    uuid CHAR(36) NOT NULL UNIQUE,
    code VARCHAR(40) NOT NULL UNIQUE,
    legal_name VARCHAR(200) NOT NULL,
    country_id BIGINT UNSIGNED NOT NULL,
    base_currency_id BIGINT UNSIGNED NOT NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    tax_registration_number VARCHAR(100) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    CONSTRAINT fk_le_org_group FOREIGN KEY (organization_group_id) REFERENCES organization_groups(id) ON DELETE RESTRICT,
    CONSTRAINT fk_le_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL,
    CONSTRAINT fk_le_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE RESTRICT,
    CONSTRAINT fk_le_currency FOREIGN KEY (base_currency_id) REFERENCES currencies(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE branches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    legal_entity_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(150) NOT NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    is_headquarters TINYINT(1) NOT NULL DEFAULT 0,
    status VARCHAR(30) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    UNIQUE KEY uq_branch_entity_code (legal_entity_id, code),
    CONSTRAINT fk_branches_le FOREIGN KEY (legal_entity_id) REFERENCES legal_entities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    legal_entity_id BIGINT UNSIGNED NOT NULL,
    branch_id BIGINT UNSIGNED NULL,
    parent_department_id BIGINT UNSIGNED NULL,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(150) NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    UNIQUE KEY uq_dept_entity_code (legal_entity_id, code),
    CONSTRAINT fk_dept_le FOREIGN KEY (legal_entity_id) REFERENCES legal_entities(id) ON DELETE CASCADE,
    CONSTRAINT fk_dept_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL,
    CONSTRAINT fk_dept_parent FOREIGN KEY (parent_department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 3.3 Module C: Global Person Identity, Contacts, Addresses & Dependents

Separates **Human Identity (`persons`)** from **Employment Contracts (`employments`)** so an individual transferring across subsidiaries or rehired years later retains a single global identity.

```sql
CREATE TABLE persons (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) NULL,
    last_name VARCHAR(100) NULL,
    preferred_name VARCHAR(100) NULL,
    date_of_birth DATE NULL,
    gender_code VARCHAR(30) NULL,
    marital_status VARCHAR(30) NULL,
    nationality_country_id BIGINT UNSIGNED NULL,
    blood_group VARCHAR(15) NULL,
    profile_photo_path VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    CONSTRAINT fk_persons_nationality FOREIGN KEY (nationality_country_id) REFERENCES countries(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE person_contact_details (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id BIGINT UNSIGNED NOT NULL,
    contact_type_id BIGINT UNSIGNED NOT NULL,
    value VARCHAR(255) NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    is_verified TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_person_contact_type (person_id, contact_type_id),
    CONSTRAINT fk_pcd_person FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE,
    CONSTRAINT fk_pcd_type FOREIGN KEY (contact_type_id) REFERENCES contact_types(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE person_addresses (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id BIGINT UNSIGNED NOT NULL,
    address_type_id BIGINT UNSIGNED NOT NULL,
    country_id BIGINT UNSIGNED NOT NULL,
    state_province_id BIGINT UNSIGNED NULL,
    city_id BIGINT UNSIGNED NULL,
    address_line_1 VARCHAR(255) NOT NULL,
    address_line_2 VARCHAR(255) NULL,
    postal_code VARCHAR(30) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_person_address_type (person_id, address_type_id),
    CONSTRAINT fk_pa_person FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE,
    CONSTRAINT fk_pa_type FOREIGN KEY (address_type_id) REFERENCES address_types(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pa_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE emergency_contacts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    relationship_id BIGINT UNSIGNED NOT NULL,
    phone VARCHAR(40) NOT NULL,
    alternate_phone VARCHAR(40) NULL,
    email VARCHAR(191) NULL,
    address VARCHAR(255) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_ec_person FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE,
    CONSTRAINT fk_ec_rel FOREIGN KEY (relationship_id) REFERENCES relationships(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dependents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    person_id BIGINT UNSIGNED NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    relationship_id BIGINT UNSIGNED NOT NULL,
    date_of_birth DATE NULL,
    gender_code VARCHAR(30) NULL,
    is_tax_dependent TINYINT(1) NOT NULL DEFAULT 0,
    is_insurance_beneficiary TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_dep_person FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE CASCADE,
    CONSTRAINT fk_dep_rel FOREIGN KEY (relationship_id) REFERENCES relationships(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 3.4 Module D: Users, RBAC Permissions, Hierarchical Scopes, MFA & SSO

```sql
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    person_id BIGINT UNSIGNED NULL UNIQUE, -- NULL for standalone system operators; UNIQUE 1:1 for employees
    name VARCHAR(150) NOT NULL,
    email VARCHAR(191) NOT NULL UNIQUE,
    email_verified_at TIMESTAMP NULL,
    password VARCHAR(255) NOT NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    mfa_enabled TINYINT(1) NOT NULL DEFAULT 0,
    last_login_at TIMESTAMP NULL,
    remember_token VARCHAR(100) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    CONSTRAINT fk_users_person FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    code VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE permissions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(100) NOT NULL UNIQUE,
    module VARCHAR(64) NOT NULL,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE role_permissions (
    role_id BIGINT UNSIGNED NOT NULL,
    permission_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_roles (
    user_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_scope_assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    role_id BIGINT UNSIGNED NOT NULL,
    scope_type ENUM('global','organization_group','company','legal_entity','branch','department') NOT NULL,
    scope_id BIGINT UNSIGNED NULL,
    include_children TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_usa_user_scope (user_id, scope_type, scope_id),
    CONSTRAINT fk_usa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_usa_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 3.5 Module E: Employment Core, Effective-Dated Assignments & Reporting Managers

Models **Slowly Changing Dimensions (Type 2)** via `effective_from` and `effective_to` (`NULL` = currently active row).

```sql
CREATE TABLE employments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    person_id BIGINT UNSIGNED NOT NULL,
    legal_entity_id BIGINT UNSIGNED NOT NULL,
    employee_number VARCHAR(64) NOT NULL UNIQUE,
    employment_type_id BIGINT UNSIGNED NOT NULL,
    employment_status_id BIGINT UNSIGNED NOT NULL,
    hire_date DATE NOT NULL,
    probation_end_date DATE NULL,
    termination_date DATE NULL,
    work_timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    INDEX idx_emp_entity_status (legal_entity_id, employment_status_id),
    CONSTRAINT fk_emp_person FOREIGN KEY (person_id) REFERENCES persons(id) ON DELETE RESTRICT,
    CONSTRAINT fk_emp_le FOREIGN KEY (legal_entity_id) REFERENCES legal_entities(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employee_assignments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employment_id BIGINT UNSIGNED NOT NULL,
    branch_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NULL,
    team_id BIGINT UNSIGNED NULL,
    job_position_id BIGINT UNSIGNED NULL,
    cost_centre_id BIGINT UNSIGNED NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 1,
    effective_from DATE NOT NULL,
    effective_to DATE NULL, -- NULL indicates active current assignment
    change_reason VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_ea_active (employment_id, is_primary, effective_to),
    CONSTRAINT fk_ea_emp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE CASCADE,
    CONSTRAINT fk_ea_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ea_dept FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE assignment_managers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employee_assignment_id BIGINT UNSIGNED NOT NULL,
    manager_employment_id BIGINT UNSIGNED NOT NULL,
    reporting_type ENUM('primary','dotted_line','functional') NOT NULL DEFAULT 'primary',
    effective_from DATE NOT NULL,
    effective_to DATE NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_am_manager_active (manager_employment_id, effective_to),
    CONSTRAINT fk_am_assignment FOREIGN KEY (employee_assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    CONSTRAINT fk_am_manager FOREIGN KEY (manager_employment_id) REFERENCES employments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 3.6 Module F: Encrypted Document Vault & International Banking

```sql
CREATE TABLE employee_documents (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    employment_id BIGINT UNSIGNED NOT NULL,
    document_type_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    document_number VARCHAR(100) NULL,
    expiry_date DATE NULL,
    verification_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    verified_by_user_id BIGINT UNSIGNED NULL,
    verified_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    CONSTRAINT fk_ed_emp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE CASCADE,
    CONSTRAINT fk_ed_type FOREIGN KEY (document_type_id) REFERENCES document_types(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_versions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    employee_document_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL DEFAULT 1,
    disk VARCHAR(40) NOT NULL DEFAULT 'local',
    storage_key VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    file_size_bytes BIGINT UNSIGNED NOT NULL,
    sha256_checksum CHAR(64) NOT NULL,
    uploaded_by_user_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_doc_version (employee_document_id, version_number),
    CONSTRAINT fk_dv_doc FOREIGN KEY (employee_document_id) REFERENCES employee_documents(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE banks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(150) NOT NULL,
    swift_bic VARCHAR(30) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_banks_country FOREIGN KEY (country_id) REFERENCES countries(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE employee_bank_accounts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    employment_id BIGINT UNSIGNED NOT NULL,
    bank_id BIGINT UNSIGNED NOT NULL,
    bank_account_type_id BIGINT UNSIGNED NOT NULL,
    currency_id BIGINT UNSIGNED NOT NULL,
    account_holder_name VARCHAR(150) NOT NULL,
    encrypted_account_number TEXT NOT NULL, -- Laravel Crypt symmetric ciphertext
    account_number_hash CHAR(64) NOT NULL, -- SHA-256 hash for duplicate detection without decrypting
    masked_account_number VARCHAR(40) NOT NULL, -- e.g. ******4821
    swift_bic VARCHAR(30) NULL,
    country_routing_details JSON NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 1,
    verification_status VARCHAR(30) NOT NULL DEFAULT 'pending',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    INDEX idx_eba_emp_primary (employment_id, is_primary),
    CONSTRAINT fk_eba_emp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE CASCADE,
    CONSTRAINT fk_eba_bank FOREIGN KEY (bank_id) REFERENCES banks(id) ON DELETE RESTRICT,
    CONSTRAINT fk_eba_currency FOREIGN KEY (currency_id) REFERENCES currencies(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 3.7 Module G: Compensation, Multi-Country Statutory Payroll & Payslips

```sql
CREATE TABLE employee_compensations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employment_id BIGINT UNSIGNED NOT NULL,
    currency_id BIGINT UNSIGNED NOT NULL,
    basic_salary_amount DECIMAL(18,4) NOT NULL,
    gross_salary_amount DECIMAL(18,4) NOT NULL,
    effective_from DATE NOT NULL,
    effective_to DATE NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_ec_emp_comp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_ec_currency FOREIGN KEY (currency_id) REFERENCES currencies(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payroll_periods (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legal_entity_id BIGINT UNSIGNED NOT NULL,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(120) NOT NULL,
    period_start_date DATE NOT NULL,
    period_end_date DATE NOT NULL,
    pay_date DATE NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_period_entity_code (legal_entity_id, code),
    CONSTRAINT fk_pp_le FOREIGN KEY (legal_entity_id) REFERENCES legal_entities(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payroll_runs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    legal_entity_id BIGINT UNSIGNED NOT NULL,
    payroll_period_id BIGINT UNSIGNED NOT NULL,
    run_number VARCHAR(64) NOT NULL UNIQUE,
    status VARCHAR(30) NOT NULL DEFAULT 'draft',
    total_gross_amount DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    total_deductions_amount DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    total_net_amount DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    approved_by_user_id BIGINT UNSIGNED NULL,
    approved_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_pr_le FOREIGN KEY (legal_entity_id) REFERENCES legal_entities(id) ON DELETE RESTRICT,
    CONSTRAINT fk_pr_period FOREIGN KEY (payroll_period_id) REFERENCES payroll_periods(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payroll_run_employees (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payroll_run_id BIGINT UNSIGNED NOT NULL,
    employment_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'included',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_pre_run_emp (payroll_run_id, employment_id),
    CONSTRAINT fk_pre_run FOREIGN KEY (payroll_run_id) REFERENCES payroll_runs(id) ON DELETE CASCADE,
    CONSTRAINT fk_pre_emp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payroll_items (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    payroll_run_employee_id BIGINT UNSIGNED NOT NULL,
    currency_id BIGINT UNSIGNED NOT NULL,
    exchange_rate_snapshot DECIMAL(18,8) NOT NULL DEFAULT 1.00000000,
    basic_amount DECIMAL(18,4) NOT NULL,
    total_earnings_amount DECIMAL(18,4) NOT NULL,
    total_deductions_amount DECIMAL(18,4) NOT NULL,
    tax_amount DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    statutory_employee_amount DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    statutory_employer_amount DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
    net_pay_amount DECIMAL(18,4) NOT NULL,
    calculation_trace JSON NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT fk_pi_pre FOREIGN KEY (payroll_run_employee_id) REFERENCES payroll_run_employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_pi_curr FOREIGN KEY (currency_id) REFERENCES currencies(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payslips (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    payroll_item_id BIGINT UNSIGNED NOT NULL,
    employment_id BIGINT UNSIGNED NOT NULL,
    payslip_number VARCHAR(64) NOT NULL UNIQUE,
    current_version INT UNSIGNED NOT NULL DEFAULT 1,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_payslips_emp (employment_id, is_published),
    CONSTRAINT fk_ps_item FOREIGN KEY (payroll_item_id) REFERENCES payroll_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_ps_emp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 3.8 Module H: Leave Double-Entry Ledger, 3-Tier Paid Holidays & Attendance

```sql
CREATE TABLE leave_types (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_id BIGINT UNSIGNED NULL,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(120) NOT NULL,
    is_paid TINYINT(1) NOT NULL DEFAULT 1,
    requires_attachment TINYINT(1) NOT NULL DEFAULT 0,
    allow_half_day TINYINT(1) NOT NULL DEFAULT 1,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leave_entitlements (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employment_id BIGINT UNSIGNED NOT NULL,
    leave_type_id BIGINT UNSIGNED NOT NULL,
    leave_policy_version_id BIGINT UNSIGNED NULL,
    leave_year SMALLINT UNSIGNED NOT NULL,
    entitled_days DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    carried_forward_days DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    accrued_days DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    used_days DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    pending_days DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    encashed_days DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    available_balance_days DECIMAL(8,4) NOT NULL DEFAULT 0.0000,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_entitlement_emp_type_year (employment_id, leave_type_id, leave_year),
    CONSTRAINT fk_le_ent_emp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE CASCADE,
    CONSTRAINT fk_le_ent_type FOREIGN KEY (leave_type_id) REFERENCES leave_types(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leave_requests (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL UNIQUE,
    employment_id BIGINT UNSIGNED NOT NULL,
    leave_type_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    day_portion ENUM('full_day','first_half','second_half') NOT NULL DEFAULT 'full_day',
    total_days DECIMAL(8,4) NOT NULL,
    reason TEXT NULL,
    status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    decided_by_user_id BIGINT UNSIGNED NULL,
    decided_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX idx_lr_emp_status (employment_id, status),
    CONSTRAINT fk_lr_emp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE RESTRICT,
    CONSTRAINT fk_lr_type FOREIGN KEY (leave_type_id) REFERENCES leave_types(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance_records (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    employment_id BIGINT UNSIGNED NOT NULL,
    attendance_source_id BIGINT UNSIGNED NULL,
    attendance_device_id BIGINT UNSIGNED NULL,
    work_date DATE NOT NULL,
    clock_in_at_utc DATETIME NULL,
    clock_out_at_utc DATETIME NULL,
    work_timezone VARCHAR(64) NOT NULL DEFAULT 'UTC',
    worked_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    late_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    early_departure_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    overtime_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(30) NOT NULL DEFAULT 'present',
    clock_in_latitude DECIMAL(10,7) NULL,
    clock_in_longitude DECIMAL(10,7) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_att_emp_date (employment_id, work_date),
    CONSTRAINT fk_att_emp FOREIGN KEY (employment_id) REFERENCES employments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

### 3.9 Module I: Recruitment (ATS), Onboarding & Offboarding Lifecycle

- **`job_requisitions` & `job_openings`:** Tracks approved headcount requisitions linked to `legal_entity_id`, `branch_id`, `department_id`, and `job_position_id`.
- **`candidates` & `applications`:** Stores applicant profiles, CV storage keys, and current pipeline stage (`applied`, `screening`, `interview`, `offer`, `hired`, `rejected`).
- **`interviews` & `job_offers`:** Tracks interview rounds and formal offers; accepting an offer (`POST /recruitment/offers/{uuid}/hire`) atomically inserts into `persons`, `employments`, `employee_assignments`, and `onboarding_task_assignments`.
- **`employee_offboarding`, `exit_clearances` & `final_settlements`:** Tracks resignations/terminations, department sign-offs (`IT`, `Finance`, `HR`), and final settlement payouts.

---

### 3.10 Module J: Performance, Training & Multi-Receipt Expense Claims

- **`review_cycles`, `performance_reviews`, `performance_goals`, `performance_improvement_plans`, `employee_development_plans`, `employee_skills`:** Tracks annual/quarterly evaluations (`self_rating`, `manager_rating`, `final_rating`), weighted KPI goals, PIPs, and competency levels (`1–5`).
- **`training_courses`, `training_sessions`, `training_enrollments`, `employee_certifications`:** Tracks mandatory/optional courses, scheduled sessions, multi-employee enrollments, and expiring compliance certificates.
- **`expense_claims`, `expense_items`, `expense_receipts`, `reimbursements`:** One header `expense_claims` row (`claim_number`, `total_claimed_amount`, `status`: `submitted` → `manager_approved` → `approved` → `reimbursed`) with `1:N` itemized `expense_items` and receipt files.

---

### 3.11 Module K: Dynamic Workflows, Out-of-Office Delegations & Custom Fields

- **`workflows` → `workflow_versions` → `workflow_steps` → `workflow_step_assignees` & `workflow_conditions`:** Versioned multi-step approval state machine (`reporting_manager`, `department_manager`, `role`, `specific_user`) with conditional thresholds (e.g., `total_days > 3`).
- **`workflow_instances` & `workflow_instance_steps`:** Runtime execution state tracking every approval step and actor decision.
- **`approval_delegations`:** Date-bounded (`start_date`..`end_date`) delegation from `delegator_user_id` to `delegatee_user_id` automatically honored by `WorkflowEngineService` and `WorkflowAndConfigController::approvalsInbox`.
- **`custom_field_definitions`, `custom_field_options` & `custom_field_values`:** Entity-Attribute-Value (EAV) extension engine allowing admins to add typed fields (`text`, `number`, `decimal`, `date`, `boolean`, `select`, `multi_select`) to `person`, `employment`, `job_position`, or `expense_claim` without altering table schemas.

---

### 3.12 Module L: Immutable Audit Logs, REST API v1 & Webhooks

- **`audit_logs`, `sensitive_data_access_logs`, `security_events`:** Append-only compliance logs recording actor user ID, IP address, user agent, old/new JSON diffs, and unmasked PII/bank access events.
- **`api_clients` & `api_idempotency_keys`:** Stores SHA-256 hashed REST API v1 tokens (`key_hash`), `legal_entity_ids` JSON scope arrays, `ip_allowlist`, `rate_limit_per_min`, `webhook_url`, `webhook_secret` (`HMAC-SHA256`), and 24-hour idempotency response caches.

---

## 4. Indexing Architecture & Query Optimization (`EXPLAIN`)

### 4.1 Types of Indexes Used in `enterprise_hrms`

1. **Clustered Primary Key Index (`PRIMARY KEY (id)`):** Physically orders table rows on disk; fastest possible lookup (`const` in `EXPLAIN`).
2. **Unique Secondary Indexes (`UNIQUE KEY`):** Enforces business uniqueness (`users.email`, `employments.employee_number`, `uuid`) while doubling as $O(\log N)$ B-Tree search indexes.
3. **Composite (Multi-Column) Indexes:** Follow the **Leftmost Prefix Rule**:
    - Example: `INDEX idx_ea_active (employment_id, is_primary, effective_to)` on `employee_assignments`.
    - This single composite index accelerates queries filtering on `(employment_id)`, `(employment_id, is_primary)`, **and** `(employment_id, is_primary, effective_to)`, whereas a query filtering _only_ on `effective_to` cannot use this index.
4. **Foreign Key Indexes:** Every `FOREIGN KEY` column in InnoDB automatically receives a B-Tree index so `JOIN` operations and parent-row `ON DELETE` checks never trigger full table scans.

### 4.2 Verifying Query Execution Plans with `EXPLAIN`

Run `EXPLAIN` in MySQL CLI / phpMyAdmin to verify index usage on any query:

```sql
EXPLAIN
SELECT e.employee_number, p.first_name, p.last_name, d.name AS department_name
FROM employments e
INNER JOIN persons p ON p.id = e.person_id
LEFT JOIN employee_assignments ea
    ON ea.employment_id = e.id AND ea.is_primary = 1 AND ea.effective_to IS NULL
LEFT JOIN departments d ON d.id = ea.department_id
WHERE e.legal_entity_id = 1
  AND e.deleted_at IS NULL;
```

- **Healthy `EXPLAIN` indicators:** `type` = `const`, `eq_ref`, or `ref`; `key` shows `idx_emp_entity_status` and `idx_ea_active`; `Extra` avoids `Using filesort` or `Using temporary` on large tables.

---

## 5. Production MySQL Views (`CREATE VIEW`) for Reporting & Security

A **MySQL View** is a stored virtual table defined by a `SELECT` query. Views encapsulate complex multi-table joins (e.g., active employee directory with current department, branch, position, and manager) and enforce column-level security (hiding `encrypted_account_number` and `password` hashes).

### 5.1 Active Employee 360° Directory View (`vw_active_employee_directory`)

```sql
CREATE OR REPLACE VIEW vw_active_employee_directory AS
SELECT
    e.id AS employment_id,
    e.uuid AS employment_uuid,
    e.employee_number,
    p.uuid AS person_uuid,
    p.first_name,
    p.last_name,
    CONCAT(p.first_name, ' ', COALESCE(p.last_name, '')) AS full_name,
    p.gender_code,
    p.marital_status,
    p.blood_group,
    e.hire_date,
    e.work_timezone,
    le.id AS legal_entity_id,
    le.code AS legal_entity_code,
    le.legal_name AS legal_entity_name,
    c.iso2 AS country_iso2,
    c.name AS country_name,
    cur.code AS currency_code,
    b.name AS branch_name,
    d.name AS department_name,
    jp.title AS position_title,
    mgr_emp.employee_number AS manager_employee_number,
    CONCAT(mgr_p.first_name, ' ', COALESCE(mgr_p.last_name, '')) AS manager_full_name
FROM employments e
INNER JOIN persons p ON p.id = e.person_id AND p.deleted_at IS NULL
INNER JOIN legal_entities le ON le.id = e.legal_entity_id
INNER JOIN countries c ON c.id = le.country_id
INNER JOIN currencies cur ON cur.id = le.base_currency_id
LEFT JOIN employee_assignments ea
    ON ea.employment_id = e.id AND ea.is_primary = 1 AND ea.effective_to IS NULL
LEFT JOIN branches b ON b.id = ea.branch_id
LEFT JOIN departments d ON d.id = ea.department_id
LEFT JOIN job_positions jp ON jp.id = ea.job_position_id
LEFT JOIN assignment_managers am
    ON am.employee_assignment_id = ea.id AND am.reporting_type = 'primary' AND am.effective_to IS NULL
LEFT JOIN employments mgr_emp ON mgr_emp.id = am.manager_employment_id
LEFT JOIN persons mgr_p ON mgr_p.id = mgr_emp.person_id
WHERE e.deleted_at IS NULL
  AND e.termination_date IS NULL;
```

### 5.2 Masked Payroll & Banking Compliance View (`vw_employee_banking_masked`)

Exposes only masked account digits (`masked_account_number`) to reporting tools while completely hiding `encrypted_account_number` and `account_number_hash`:

```sql
CREATE OR REPLACE VIEW vw_employee_banking_masked AS
SELECT
    eba.uuid AS bank_account_uuid,
    e.employee_number,
    CONCAT(p.first_name, ' ', COALESCE(p.last_name, '')) AS account_holder,
    le.code AS legal_entity_code,
    bk.name AS bank_name,
    eba.masked_account_number,
    eba.swift_bic,
    cur.code AS currency_code,
    eba.verification_status,
    eba.is_primary
FROM employee_bank_accounts eba
INNER JOIN employments e ON e.id = eba.employment_id
INNER JOIN persons p ON p.id = e.person_id
INNER JOIN legal_entities le ON le.id = e.legal_entity_id
INNER JOIN banks bk ON bk.id = eba.bank_id
INNER JOIN currencies cur ON cur.id = eba.currency_id
WHERE eba.deleted_at IS NULL
  AND eba.is_active = 1;
```

---

## 6. ACID Transactions, Locking, MySQL Variables & Practical SQL Cookbook

### 6.1 ACID Transaction & Row-Level Locking (`SELECT ... FOR UPDATE`)

When approving a leave request or processing payroll, two concurrent requests must never deduct the same leave balance twice (a **Race Condition / Lost Update**). InnoDB solves this with pessimistic row locking inside a transaction:

```sql
START TRANSACTION;

-- Lock the exact leave_entitlements row until COMMIT or ROLLBACK
SELECT id, available_balance_days, used_days
FROM leave_entitlements
WHERE employment_id = 42
  AND leave_type_id = 1
  AND leave_year = 2026
FOR UPDATE;

-- Deduct 2.0000 approved days atomically
UPDATE leave_entitlements
SET used_days = used_days + 2.0000,
    available_balance_days = available_balance_days - 2.0000,
    updated_at = UTC_TIMESTAMP()
WHERE employment_id = 42
  AND leave_type_id = 1
  AND leave_year = 2026
  AND available_balance_days >= 2.0000;

UPDATE leave_requests
SET status = 'approved',
    decided_by_user_id = 1,
    decided_at = UTC_TIMESTAMP()
WHERE uuid = '550e8400-e29b-41d4-a716-446655440000'
  AND status = 'pending';

COMMIT;
```

---

### 6.2 Essential MySQL System & Session Variables (`@@variables` vs `@user_variables`)

MySQL distinguishes between **System Variables** (`@@GLOBAL` / `@@SESSION`) that govern server behavior and **User-Defined Session Variables** (`@var`) used inside SQL scripts:

| Variable Syntax                                                                                            | Scope            | Purpose & Production Value in `enterprise_hrms`                                                                                                                                                            |
| :--------------------------------------------------------------------------------------------------------- | :--------------- | :--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `SET time_zone = '+00:00';`                                                                                | Session          | Forces all `TIMESTAMP` and `UTC_TIMESTAMP()` operations in Laravel to execute strictly in **UTC**, preventing daylight-saving drift across US, Bangladesh, Philippines, India, Peru, and Colombia offices. |
| `SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,ONLY_FULL_GROUP_BY';` | Session / Global | Prevents silent truncation of strings or invalid `0000-00-00` dates, ensuring data integrity on every `INSERT`/`UPDATE`.                                                                                   |
| `SHOW VARIABLES LIKE 'innodb_buffer_pool_size';`                                                           | Global           | Controls how much RAM InnoDB caches table & index B-Trees in memory (recommended: `50%–70%` of dedicated DB server RAM).                                                                                   |
| `SHOW VARIABLES LIKE 'transaction_isolation';`                                                             | Global / Session | Defaults to `REPEATABLE-READ` in InnoDB, guaranteeing consistent point-in-time reads within a transaction while avoiding phantom rows via next-key locks.                                                  |
| `SET @org_prefix := 'NSG';`                                                                                | User Session     | User-defined session variable (`@name`) useful for ad-hoc administrative queries and reporting scripts.                                                                                                    |

---

### 6.3 Practical Analytical SQL Queries (`GROUP BY`, `HAVING`, Window Functions `RANK()`)

#### Query 1: Headcount & Payroll Cost Summary by Country Legal Entity (`GROUP BY` + `ROLLUP`)

```sql
SELECT
    COALESCE(le.code, 'ALL_ENTITIES_TOTAL') AS entity_code,
    COUNT(DISTINCT e.id) AS active_headcount,
    ROUND(SUM(COALESCE(ec.gross_salary_amount, 0)), 2) AS total_monthly_gross
FROM employments e
INNER JOIN legal_entities le ON le.id = e.legal_entity_id
LEFT JOIN employee_compensations ec
    ON ec.employment_id = e.id AND ec.status = 'active' AND ec.effective_to IS NULL
WHERE e.deleted_at IS NULL
  AND e.termination_date IS NULL
GROUP BY le.code WITH ROLLUP;
```

#### Query 2: Top Earners per Department Using MySQL 8.0 Window Functions (`DENSE_RANK()`)

Unlike `GROUP BY`, **Window Functions (`OVER (PARTITION BY ... ORDER BY ...)`)** compute rankings or running totals across partitions _without collapsing individual employee rows_:

```sql
SELECT
    department_name,
    employee_number,
    full_name,
    gross_salary_amount,
    DENSE_RANK() OVER (
        PARTITION BY department_name
        ORDER BY gross_salary_amount DESC
    ) AS dept_salary_rank
FROM (
    SELECT
        COALESCE(d.name, 'Unassigned') AS department_name,
        e.employee_number,
        CONCAT(p.first_name, ' ', COALESCE(p.last_name, '')) AS full_name,
        ec.gross_salary_amount
    FROM employments e
    INNER JOIN persons p ON p.id = e.person_id
    INNER JOIN employee_compensations ec
        ON ec.employment_id = e.id AND ec.status = 'active'
    LEFT JOIN employee_assignments ea
        ON ea.employment_id = e.id AND ea.is_primary = 1 AND ea.effective_to IS NULL
    LEFT JOIN departments d ON d.id = ea.department_id
    WHERE e.deleted_at IS NULL
) ranked_staff
WHERE dept_salary_rank <= 3;
```

#### Query 3: Detecting Managers & Direct-Report Span of Control (`SELF-JOIN`)

```sql
SELECT
    mgr_emp.employee_number AS manager_emp_no,
    CONCAT(mgr_p.first_name, ' ', COALESCE(mgr_p.last_name, '')) AS manager_name,
    COUNT(DISTINCT ea.employment_id) AS direct_reports_count
FROM assignment_managers am
INNER JOIN employee_assignments ea
    ON ea.id = am.employee_assignment_id AND ea.effective_to IS NULL
INNER JOIN employments mgr_emp
    ON mgr_emp.id = am.manager_employment_id AND mgr_emp.deleted_at IS NULL
INNER JOIN persons mgr_p
    ON mgr_p.id = mgr_emp.person_id
WHERE am.effective_to IS NULL
GROUP BY mgr_emp.id, mgr_emp.employee_number, mgr_p.first_name, mgr_p.last_name
HAVING COUNT(DISTINCT ea.employment_id) >= 1
ORDER BY direct_reports_count DESC;
```
