# Complete Global Admin & System Administrator Guide

## 1. Role & Portal Architecture

As a **Global Admin** (or System Administrator), you hold platform-wide administrative authority across all enabled modules, countries, legal entities, branches, workflows, RBAC permissions, security/audit logs, and system settings.

- **Portal Switcher Modes:**
    - **Global HR (`Global Administration Portal`):** Full platform administration and configuration.
    - **Manager (`Manager Portal`):** Team approvals, team directory, attendance/leave oversight, hiring pipeline, KPIs/expenses, and team reports.
    - **My ESS (`Employee Self-Service Portal`):** Employee self-service view (persisted across navigation via `sessionStorage` and automatically active on `/ess`).
- **Top Utility Header:** Provides direct shortcuts to **Site Settings** (`/administration/settings?tab=branding`) and **Approvals Inbox** (`/approvals`), alongside live readouts for **TZ** (active timezone) and **Prefix** (organization code prefix).
- **Sidebar Footer:** Shows your active user name and email, **Global Scope / Entity Scoped** badge, **MFA Active / MFA Off** badge, and **Sign Out** (`POST /logout`).

---

## 2. Initial Setup Sequence (Recommended Order for Admins)

1. Configure platform branding, timezone, currency, pagination, and modules in **Site Settings** (`/administration/settings`).
2. Create organization groups, countries, legal entities, branches, departments, job positions, teams, and cost centres in **Organization & Entities** (`/organization`).
3. Provision user accounts, roles, permissions, and entity scopes in **Users, Roles & Entity Scopes** (`/administration/users`), and configure workflows, delegations, and custom fields in **Workflows, Delegations & Fields** (`/administration/config`).
4. Set up leave policies, individual/bulk leave quotas, shifts, and 3-tier paid holidays (Company-Wide, Country/Entity, and Branch-Only) in **Leave & Attendance** (`/leave-attendance`).
5. Onboard employees individually (with profile photo and Resume/CV/ID/compliance documents) or via bulk CSV in **Employees, Docs & Banking** (`/employees` and `/employees/create`), then complete 360° profiles (`/employees/{uuid}`).
6. Configure compensation and run payroll in **Compensation & Payroll** (`/payroll`), manage recruitment, performance, training, and expenses, and monitor **Immutable Security & Audit** (`/administration/audit`).

---

## 3. Complete Page-by-Page Step-by-Step Guide

### Page 1: Command Dashboard (`/dashboard`)

1. Select **Global HR** in the sidebar and click **Command Dashboard** (`/dashboard`).
2. Review cross-module operational metrics, entity coverage, pending actions, and module shortcuts.
3. Click a module link or sidebar item to open the target workspace.

### Page 2: Employee Self-Service Hub (`/ess`)

1. Click **Employee Self-Service (ESS)** in the sidebar or click **My ESS** in the portal switcher (`/ess`).
2. Verify any active ESS announcement banner (`ess_banner_text`), personal summary cards, and self-service links.
3. Use `My ESS` to test or inspect the employee self-service view.

### Page 3: Unified Approvals Inbox & Alerts (`/approvals`)

1. Click **Unified Approvals Inbox** in the sidebar or **Approvals Inbox** in the top header (`/approvals`).
2. **Workflow Approval Queue:**
    - Inspect queued `workflow_instances` (`in_progress`, `approved`, `rejected`), including workflow name, subject type and ID, initiator name, and active step name.
    - For any `in_progress` instance, enter optional decision comments/delegation notes in the text input and click **Approve** or **Reject** (`POST /approvals/{uuid}/act`).
3. **Pending Leave Requests:**
    - Review pending leave items (`leave_requests` with `status = pending`) showing employee name, employee number, leave type, date range, and working days.
    - Click **Approve Leave** (`POST /leave-attendance/requests/{uuid}/decide`) to approve directly or manage them on `/leave-attendance`.
4. **Pending Expense Claims:**
    - Review submitted expense claims (`expense_claims` with `status = submitted`) showing claim number, employee, and claimed amount (`total_claimed_amount`), then click **Review Claim** to open `/talent-expenses`.
5. **In-App Notifications:**
    - Review recent entries in the **In-App Notifications** card on the right column.

### Page 4: Organization & Entities (`/organization`)

1. Open **Organization & Entities** from the sidebar (`/organization`).
2. **Countries & Legal Entities:** Create or maintain legal entities with code, legal name, country, base currency, and timezone.
3. **Branches:** Create branches under each legal entity (branch code, branch name, timezone, active status) so employees and branch-scoped holiday calendars can reference them.
4. **Departments & Job Positions:** Create departments under branches/entities and define job positions (code, title, department, headcount limit).
5. **Teams & Cost Centres:** Create cross-functional teams and cost centres for org hierarchy and financial allocation.

### Page 5: Employee Directory & Bulk Onboarding (`/employees`)

1. Open **Employees, Docs & Banking** from the sidebar (`/employees`).
2. **Bulk CSV Import:**
    - Click **Download CSV Template** (`/employees/bulk-template`) to download `employee-bulk-import-template.csv`.
    - Populate required and optional columns (`employee_number`, `first_name`, `last_name`, `preferred_name`, `gender_code`, `marital_status`, `blood_group`, `work_email`, `personal_phone`, `legal_entity_code`, `branch_code`, `department_code`, `position_code`, `hire_date`, `basic_salary`, `gross_salary`, `address_line_1`, `emergency_name`, `emergency_phone`, `dependent_name`).
    - Drop or choose the `.csv` file in the **Bulk Employee Import** dropzone and click **Import Employees in Bulk** (`POST /employees/bulk-import`).
3. **Search & Pagination Controls:**
    - Type a name or employee number in the search box.
    - Choose page size (`10 rows`, `15 rows`, `25 rows`, `50 rows`, `100 rows`) from the **Show** dropdown and submit search to reload paginated results (`/employees?search=...&per_page=...`).
    - Use the pagination buttons below the table to move across pages.
4. **Directory Table Columns & Actions:**
    - **Employee & Photo:** Shows profile photograph (when uploaded) or initials avatar, full name, and hire date.
    - **Emp # / Legal Entity / Role:** Shows employee number, legal entity & country, position title, branch, and department.
    - **Documents Badge (`X Docs`):** Shows count of active uploaded documents; click it to open `/employees/{uuid}?tab=documents` directly on the **Documents** tab.
    - **360° View / Edit & Delete:** Click **360° View / Edit** to open `/employees/{uuid}`, or click the delete button and confirm to archive/delete the employment (`DELETE /employees/{uuid}`).

### Page 6: Hire / Onboard Employee — Full 360° Record (`/employees/create`)

1. Click **Onboard / Hire Employee** on `/employees` to open `/employees/create`.
2. **Card 1 — Global Person Identity, Photo & Bio:**
    - Optionally pick an existing person from **Link to Existing Person** for intercompany mobility/rehire, or enter **First Name**, **Last Name**, and **Preferred Name**.
    - Fill **Date of Birth**, **Gender**, **Marital Status**, **Blood Group**, **Work Email**, **Mobile Phone**, and **Gov ID (Encrypted)**.
    - Drop or select a **Profile Photograph** (`PNG`, `JPG`, `WebP`) in the photo dropzone (`photo`).
3. **Card 2 — Legal Entity Employment & Assignment:**
    - Select **Legal Entity**, enter **Employee Number**, and select **Branch**, **Department**, **Job Position**, and **Employment Type**.
    - Set **Hire Date**, **Probation (Days)**, and optional **Reporting Manager**.
4. **Card 3 — Residential Address (Optional):**
    - Choose **Country**, enter **Postal / ZIP Code**, and enter **Street Address**.
5. **Card 4 — Emergency Contact & Dependent (Optional):**
    - Enter **Emergency Contact** name, **Relationship**, and **Emergency Phone**.
    - Enter **Dependent Name** and **Dependent Relation**.
6. **Card 5 — Resume / CV & Onboarding Documents (Encrypted Vault Upload):**
    - Use the pre-loaded slots (such as **Curriculum Vitae / Resume** and **National ID / Passport**) or click **Add Another Document** to add more slots (and **Remove** to remove an extra slot).
    - For each document: select **Document Category** (`document_types`), enter **Document Title**, optional **Document / ID Number**, and optional **Expiry Date**, then drop/attach the file (`.pdf`, `.doc`, `.docx`, `.png`, `.jpg`, `.jpeg`).
    - Uploaded files are stored via `DocumentManagementService` in private storage with SHA-256 checksums and initial version `1`.
7. Click **Complete Full 360° Onboarding** (`POST /employees`) to create the record and redirect to `/employees/{uuid}`.

### Page 7: Employee 360° Profile & Records (`/employees/{uuid}`)

1. Open an employee's 360° profile from `/employees` (`/employees/{uuid}`).
2. Work across the profile sections and tabs (`overview`, `personal`, `documents`, `contracts`, `banking`, `custom`):
    - **Profile Photo & Personal Bio:** Upload/replace profile photo (`POST /employees/{uuid}/photo`), view photo via `/employees/{uuid}/photo`, and update personal details (`POST /employees/{uuid}/personal`).
    - **Contacts, Addresses, Emergency Contacts & Dependents:** Add contacts (`POST /employees/{uuid}/contacts`), addresses (`POST /employees/{uuid}/addresses`), emergency contacts (`POST /employees/{uuid}/emergency-contacts`), and dependents (`POST /employees/{uuid}/dependents`), or remove sub-records (`DELETE /employees/{uuid}/sub-records/{type}/{id}`).
    - **Assignment History, Probation, Status & Termination:** Change primary assignment with effective date and reason (`POST /employees/{uuid}/assignment`), assign reporting managers (`POST /employees/{uuid}/managers`), confirm probation (`POST /employees/{uuid}/probation`), update employment status (`POST /employees/{uuid}/status`), or process termination (`POST /employees/{uuid}/terminate`).
    - **Documents Vault (`?tab=documents`):** View uploaded documents, verification status, expiry warnings, and version history; upload new documents or upload a new version of an existing document.
    - **Contracts & Banking:** Add employment contracts (`POST /employees/{uuid}/contracts`), view bank accounts (masked unless `banking.view.unmasked` is granted), and configure split payroll payment instructions (`POST /employees/{uuid}/split-payments`).
    - **Dynamic Custom Fields:** Fill in configured custom fields for the employment and click save (`POST /employees/{uuid}/custom-fields`).

### Page 8: Leave, Attendance, Shifts & Multi-Country Holidays (`/leave-attendance`)

1. Open **Leave & Attendance** from the sidebar (`/leave-attendance`).
2. **Clock In / Clock Out:** Select an employee and click **Clock In (UTC + Local)** or **Clock Out** (`POST /leave-attendance/clock`).
3. **Tab/Section 1 — Leave Requests & Team Calendar (`leave_requests`):**
    - Select **Employee**, **Leave Type**, **Start Date**, and **End Date**, then click **Submit Leave** (`POST /leave-attendance/requests`).
    - Working days are calculated by excluding weekends and all applicable Company-Wide, Country/Entity, and Branch-specific holidays.
    - Approve pending leave requests (`POST /leave-attendance/requests/{uuid}/decide`), browse paginated requests, and check approved team availability.
4. **Tab/Section 2 — Leave Quotas, Bulk Upload & Policies (`balances`):**
    - **1. Configure Individual Employee Leave:** Choose **Employee**, **Leave Type**, **Year**, **Entitled Days**, and **Carried Forward** days, then click **Save Employee Leave Quota** (`POST /leave-attendance/quotas/individual`).
    - **2. Bulk Upload Leave Quotas (CSV):** Click **CSV Template** (`/leave-attendance/quotas/template`) to download `employee-leave-quotas-template.csv` (`employee_number,leave_type_code,leave_year,entitled_days,carried_forward_days`), upload your CSV via the dropzone, and click **Upload & Apply Leave Quotas** (`POST /leave-attendance/quotas/bulk-import`).
    - **3. Country Policy Auto-Allocate:** Choose **Country / Legal Entity**, **Leave Type**, **Days / Year**, policy **Code**, and **Leave Year**, then click **Publish & Allocate to All Entity Staff** (`POST /leave-attendance/policies`).
    - **Employee Leave Entitlements & Balances Table:** Review `Entitled`, `Carry-Fwd`, `Used`, `Encashed`, and `Available` balances per employee, leave type, and year.
5. **Tab/Section 3 — Paid Holidays (`holidays`):**
    - **Add Paid Holiday:**
        - Choose **Applicability Scope**: `company` (Company-Wide across all countries & branches), `country` (Country / Legal Entity Only), or `branch` (Specific Branch Only).
        - Select **Country / Legal Entity** (for `country` or `branch`) and **Target Branch** (for `branch`).
        - Enter **Holiday Date**, **Holiday Name**, **Category** (`national`, `religious`, `company`), and **Weekend Days** (e.g., `saturday,sunday` or `friday,saturday`).
        - Click **Save Paid Holiday** (`POST /leave-attendance/holidays`).
    - **1-Click Country Holiday Pack:** Select **Country / Legal Entity** and **Calendar Year** and click **Load Statutory Country Holidays** (`POST /leave-attendance/holidays/preset-pack`).
    - **Bulk Upload Multi-Country Holidays CSV:** Click **CSV Template** (`/leave-attendance/holidays/template`), prepare rows (`scope_level,legal_entity_code,branch_code,holiday_date,name,holiday_type,weekend_days`), upload the CSV via the dropzone, and click **Import Holidays CSV** (`POST /leave-attendance/holidays/bulk-import`).
    - **Holiday Register & Scope Filters:** Filter rows by **All**, **Company-Wide**, **Country / Entity**, or **Branch-Only**, inspect dates/scopes/categories/weekend rules, and click **Delete** (`DELETE /leave-attendance/holidays/{id}`) to remove a holiday.
6. **Tab/Section 4 — Timesheets & Overtime (`timesheets`):**
    - Submit timesheets (`POST /leave-attendance/timesheets`), approve submitted timesheets (`POST /leave-attendance/timesheets/{uuid}/approve`), and submit or decide overtime requests (`POST /leave-attendance/overtime`, `POST /leave-attendance/overtime/{uuid}/decide`).
7. **Tab/Section 5 — Shifts, Rosters & Attendance Corrections (`shifts`):**
    - Create shifts (`POST /leave-attendance/shifts`), delete shifts (`DELETE /leave-attendance/shifts/{id}`), assign shift rosters (`POST /leave-attendance/shift-assignments`), and submit or decide attendance corrections (`POST /leave-attendance/corrections`, `POST /leave-attendance/corrections/{uuid}/decide`).

### Page 9: Compensation & Payroll (`/payroll`)

1. Open **Compensation & Payroll** from the sidebar (`/payroll`).
2. Create or update salary structures, assign employee compensation records, create and run payroll batches for a legal entity/period, apply adjustments, and publish/view payslips.

### Page 10: Recruitment & Lifecycle (`/recruitment`)

1. Open **Recruitment & Lifecycle** from the sidebar (`/recruitment`).
2. Create job requisitions, add candidates, schedule/record interviews, issue job offers, and manage onboarding and offboarding checklists/settlements.

### Page 11: Performance, Training & Expenses (`/talent-expenses`)

1. Open **Performance, Training & Expenses** from the sidebar (`/talent-expenses`).
2. Create and track KPIs/goals and appraisal cycles, manage training courses and employee certifications, and submit or approve multi-item expense claims and reimbursements.

### Page 12: Reports & Analytics (`/reports`)

1. Open **Reports & Analytics** from the sidebar (`/reports`).
2. View workforce/HR analytics, configure custom report fields/columns, and export CSV reports.

### Page 13: Users, Roles & Entity Scopes (`/administration/users`)

1. Open **Users, Roles & Entity Scopes** from the sidebar (`/administration/users`).
2. Provision new user accounts, assign roles/permissions, and attach legal entity scope assignments so entity-scoped users only access authorized entities.

### Page 14: Workflows, Delegations & Fields (`/administration/config`)

1. Open **Workflows, Delegations & Fields** from the sidebar (`/administration/config`).
2. **Workflows:** Create multi-step approval workflows (module, entity, conditions, sequential steps, approver roles/users).
3. **Delegations:** Configure out-of-office approval delegations for approvers.
4. **Custom Fields:** Create dynamic custom field definitions (`person`, `employment`, `job_position`, `expense_claim`) with data types, options, required/confidential flags, and country/entity scope.

### Page 15: Site Settings (`/administration/settings`)

1. Open **Site Settings** from the sidebar or top header (`/administration/settings`) and switch across all 8 tabs:
    - **Branding & Theme (`?tab=branding`):** Configure site title, subtitle, primary/accent/sidebar/text colors, logo upload/URL, show/hide logo, max width/height, and ESS banner text.
    - **Date & Timezone (`?tab=datetime`):** Configure default timezone and date format.
    - **Currency & Rates (`?tab=currency`):** Configure base currency and currency exchange rates.
    - **Pages & Pagination (`?tab=pages`):** Configure default `per_page` row count and module enable flags.
    - **Outgoing SMTP Mail (`?tab=smtp`):** Configure SMTP host, port, encryption, username, password, and sender details.
    - **Google & Microsoft SSO (`?tab=sso`):** Configure OAuth/SSO provider credentials and toggles.
    - **API Keys & RBAC (`?tab=api`):** Configure API tokens/keys and RBAC settings.
    - **Backup & Recovery (`?tab=backup`):** Trigger backups or restore from backups.

### Page 16: Immutable Security & Audit (`/administration/audit`)

1. Open **Immutable Security & Audit** from the sidebar (`/administration/audit`).
2. Inspect audit logs and sensitive data access logs (recording actor, legal entity, target table/record, action, and timestamp).

### Page 17: TOTP MFA Setup (`/auth/mfa/setup`) & Sign Out (`POST /logout`)

1. Open **TOTP MFA Setup** (`/auth/mfa/setup`) to enroll or manage authenticator app TOTP two-factor authentication.
2. Click **Sign Out** in the sidebar footer (`POST /logout`) to log out cleanly.

---

## 4. CLI Maintenance: Wiping Transactional Data (`hrms:wipe-data`)

To clear transactional and company records while keeping `system_settings`, user accounts/passwords, RBAC tables, and core reference lookup tables intact, run from the project root:

```bash
php artisan hrms:wipe-data --force
```
