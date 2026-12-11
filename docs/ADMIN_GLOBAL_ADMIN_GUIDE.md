# Complete Global Admin & System Administrator Guide

## 1. Role & Portal Architecture

As a **Global Admin** (or System Administrator), you hold platform-wide administrative authority across all enabled modules, countries, legal entities, branches, workflows, RBAC permissions, security/audit logs, external REST API & webhook clients, and system settings.

- **Portal Switcher Modes (`AppLayout.vue`):**
    - **Global HR (`Global Administration Portal`):** Full platform administration and configuration across all modules and countries.
    - **Manager (`Manager Portal`):** Team approvals, team directory, attendance/leave oversight, hiring pipeline, KPIs/expenses, and team reports.
    - **My ESS (`Employee Self-Service Portal`):** Employee self-service view (persisted across navigation via `sessionStorage` key `hrms_active_portal` and automatically active on `/ess`).
- **Top Utility Header:** Provides direct shortcuts to **Site Settings** (`/administration/settings?tab=branding`) and **Approvals Inbox** (`/approvals`), alongside live readouts for **TZ** (active system timezone) and **Prefix** (active organization ID & document prefix, e.g., `NSG`).
- **Sidebar Footer:** Displays your active user name and email, **Global Scope / Entity Scoped** badge, **MFA Active / MFA Off** badge, and **Sign Out** (`POST /logout`).

---

## 2. Initial Setup Sequence (Recommended Order for Admins)

1. **Global Platform Configuration:** Configure branding, organization prefix (`org_prefix`), timezones, base reporting currency & FX rates, pagination size (`per_page`), module toggles, outgoing SMTP & corporate signature, SSO providers, REST API keys/webhooks, and backup schedules in **Site Settings** (`/administration/settings`).
2. **Corporate & Multi-Country Structure:** Create organization groups, countries, legal entities, branches, departments, job grades, job positions, teams, projects, and cost centres in **Organization & Entities** (`/organization`).
3. **RBAC, Scopes & Workflows:** Provision user accounts, custom roles, permission mappings, and legal-entity scope assignments in **Users, Roles & Entity Scopes** (`/administration/users`), and configure versioned multi-step approval workflows, out-of-office delegations, and dynamic custom fields in **Workflows, Delegations & Fields** (`/administration/config`).
4. **Time, Shifts & Leave Policies:** Configure multi-tier paid holidays (Company-Wide, Country/Legal Entity, and Branch-Only), shifts, rosters, leave policies, and individual or bulk CSV leave quotas in **Leave & Attendance** (`/leave-attendance`).
5. **Workforce Onboarding:** Onboard employees individually (with profile photo and encrypted Resume/CV/ID/compliance documents) or via bulk CSV in **Employees, Docs & Banking** (`/employees` and `/employees/create`), then complete 360° profiles, contracts, split bank accounts, and custom fields (`/employees/{uuid}`).
6. **Operations, Payroll & Governance:** Configure salary structures and run multi-country payroll in **Compensation & Payroll** (`/payroll`), manage ATS requisitions/offers/onboarding/offboarding in **Recruitment & Lifecycle** (`/recruitment`), run appraisals/training/expenses in **Performance, Training & Expenses** (`/talent-expenses`), build custom exports in **Reports & Analytics** (`/reports`), and monitor **Immutable Security & Audit** (`/administration/audit`).

---

## 3. Complete Page-by-Page Step-by-Step Guide

### Page 1: Command Dashboard (`/dashboard` & `/organization/legal-entities/{uuid}`)

1. Select **Global HR** in the sidebar portal switcher and click **Command Dashboard** (`/dashboard`).
2. Review cross-module operational KPIs, headcount summaries, pending approval counts, and country/legal entity cards.
3. Click any **Legal Entity Card** to drill down into `/organization/legal-entities/{uuid}` (`LegalEntityShow.vue`) to inspect entity-specific branches, departments, active staff, base currency, and timezone.

---

### Page 2: Employee Self-Service Hub (`/ess`)

1. Click **Employee Self-Service (ESS)** in the sidebar or click **My ESS** in the top portal switcher (`/ess`).
2. **Company Announcements:** Publish new company-wide or entity announcements (`POST /ess/announcements`) and verify the global top banner (`ess_banner_text`).
3. **Self-Service Requests & Profile:** Submit HR helpdesk/document requests (`POST /ess/requests`), resolve open requests as an administrator (`POST /ess/requests/{uuid}/resolve`), and update self-service contact details (`POST /ess/profile`).

---

### Page 3: Unified Approvals Inbox & Delegations (`/approvals`)

1. Click **Unified Approvals Inbox** in the sidebar or **Approvals Inbox** in the top header (`/approvals`).
2. **Dynamic Workflow Approval Queue:**
    - Inspect queued `workflow_instances` (`in_progress`, `approved`, `rejected`), showing workflow name, module, subject type/ID, initiator name, and active step name.
    - Enter optional decision comments in the text field and click **Approve** or **Reject** (`POST /approvals/{uuid}/act`).
3. **Pending Leave Requests:**
    - Review pending leave items (`leave_requests` with `status = pending`) displaying employee name, employee number, leave type, date range, and calculated working days.
    - Click **Approve Leave** (`POST /leave-attendance/requests/{uuid}/decide`) or open `/leave-attendance` for full quota inspection.
4. **Pending Expense Claims:**
    - Review submitted expense claims (`expense_claims` with `status = submitted`) showing claim number, employee, and claimed amount (`total_claimed_amount`), then click **Review Claim** to open `/talent-expenses`.
5. **Out-of-Office Delegations & In-App Notifications:**
    - Configure temporary approval delegations (`POST /administration/delegations`) and review recent entries in the **In-App Notifications** card.

---

### Page 4: Organization & Entities (`/organization`)

1. Open **Organization & Entities** from the sidebar (`/organization`).
2. **Countries & Legal Entities:** Create (`POST /organization/legal-entities`) or update (`PATCH /organization/legal-entities/{id}`) legal entities with unique code, legal name, country, base currency, and timezone.
3. **Branches:** Create (`POST /organization/branches`), update (`PATCH /organization/branches/{id}`), or delete (`DELETE /organization/branches/{id}`) office branches under each legal entity (branch code, name, timezone) for employee assignments and branch-scoped holiday calendars.
4. **Departments & Teams:** Create (`POST /organization/departments`), update (`PATCH /organization/departments/{id}`), or remove (`DELETE /organization/departments/{id}`) departments, and organize cross-functional teams (`POST /organization/teams`, `DELETE /organization/teams/{id}`).
5. **Cost Centres & Projects:** Create financial cost centres (`POST /organization/cost-centres`, `DELETE /organization/cost-centres/{id}`), create projects (`POST /organization/projects`, `DELETE /organization/projects/{id}`), and assign employees to projects (`POST /organization/projects/assign`).
6. **Job Grades & Job Positions:** Define compensation/seniority grades (`POST /organization/job-grades`) and create/edit/delete job positions (`POST /organization/job-positions`, `PATCH /organization/job-positions/{id}`, `DELETE /organization/job-positions/{id}`).

---

### Page 5: Employee Directory & Bulk Onboarding (`/employees`)

1. Open **Employees, Docs & Banking** from the sidebar (`/employees`).
2. **Bulk CSV Import:**
    - Click **Download CSV Template** (`/employees/bulk-template`) to download `employee-bulk-import-template.csv`.
    - Populate columns (`employee_number`, `first_name`, `last_name`, `preferred_name`, `gender_code`, `marital_status`, `blood_group`, `work_email`, `personal_phone`, `legal_entity_code`, `branch_code`, `department_code`, `position_code`, `hire_date`, `basic_salary`, `gross_salary`, `address_line_1`, `emergency_name`, `emergency_phone`, `dependent_name`).
    - Drop or select the `.csv` file in the **Bulk Employee Import** dropzone and click **Import Employees in Bulk** (`POST /employees/bulk-import`).
3. **Search & Pagination Controls:**
    - Enter a name or employee number in the search box and select page size (`10`, `15`, `25`, `50`, `100` rows) from the **Show** selector (`/employees?search=...&per_page=...`).
    - Navigate pages using the pagination controls below the directory table.
4. **Directory Table Columns & Actions:**
    - **Employee & Photo:** Displays profile photograph (authenticated stream via `/employees/{uuid}/photo`) or initials badge, full name, and hire date.
    - **Emp # / Legal Entity / Role:** Displays employee number, legal entity & country, position title, branch, and department.
    - **Documents Badge (`X Docs`):** Shows count of active uploaded documents; click it to jump directly to `/employees/{uuid}?tab=documents`.
    - **360° View / Edit & Delete:** Click **360° View / Edit** to open `/employees/{uuid}`, or click delete and confirm to archive/soft-delete the employment (`DELETE /employees/{uuid}`).

---

### Page 6: Hire / Onboard Employee — Full 360° Record (`/employees/create`)

1. Click **Onboard / Hire Employee** on `/employees` to open `/employees/create`.
2. **Card 1 — Global Person Identity, Photo & Bio:**
    - Optionally link an existing person from **Link to Existing Person** for intercompany transfers/rehires, or enter **First Name**, **Last Name**, and **Preferred Name**.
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
    - Use the pre-loaded slots (**Curriculum Vitae / Resume**, **National ID / Passport**) or click **Add Another Document** to attach additional files (`.pdf`, `.doc`, `.docx`, `.png`, `.jpg`, `.jpeg`).
    - For each slot, select **Document Category**, enter **Document Title**, optional **Document / ID Number**, and optional **Expiry Date**.
    - Files are encrypted/stored privately via `DocumentManagementService` with SHA-256 checksums and version `1`.
7. Click **Complete Full 360° Onboarding** (`POST /employees`) to create the record and redirect to `/employees/{uuid}`.

---

### Page 7: Employee 360° Profile & Records (`/employees/{uuid}`)

1. Open an employee's 360° profile from `/employees` (`/employees/{uuid}`).
2. Work across all 6 profile tabs (`overview`, `personal`, `documents`, `contracts`, `banking`, `custom`):
    - **Profile Photo & Personal Bio:** Upload/replace profile photo (`POST /employees/{uuid}/photo`) and update personal fields (`POST /employees/{uuid}/personal`).
    - **Contacts, Addresses, Emergency Contacts & Dependents:** Add contacts (`POST /employees/{uuid}/contacts`), addresses (`POST /employees/{uuid}/addresses`), emergency contacts (`POST /employees/{uuid}/emergency-contacts`), and dependents (`POST /employees/{uuid}/dependents`), or remove sub-records (`DELETE /employees/{uuid}/sub/{type}/{id}`).
    - **Assignment Mobility, Managers, Probation, Status & Termination:** Record effective-dated transfers/promotions (`POST /employees/{uuid}/assignments`), assign primary/dotted-line/functional managers (`POST /employees/{uuid}/managers`), confirm probation (`POST /employees/{uuid}/probation`), update employment status (`POST /employees/{uuid}/status`), or process termination (`POST /employees/{uuid}/terminate`).
    - **Documents Vault (`?tab=documents`):** Upload new documents (`POST /employees/{uuid}/documents`), upload new versions (`POST /documents/{documentUuid}/versions`), verify documents (`POST /documents/{documentUuid}/verify`), and download files via temporary signed URLs (`GET /documents/versions/{versionUuid}/signed-url` → `/download`).
    - **Contracts & Split Banking:** Record employment contracts (`POST /employees/{uuid}/contracts`), register and verify international bank accounts (`POST /employees/{employmentUuid}/bank-accounts`, `POST /bank-accounts/{accountUuid}/verify`), and configure split payroll payment instructions (`POST /employees/{uuid}/split-payments`).
    - **Dynamic Custom Fields:** Populate country/entity-scoped custom fields and click save (`POST /employees/{uuid}/custom-fields`).

---

### Page 8: Leave, Attendance, Shifts & Multi-Country Holidays (`/leave-attendance`)

1. Open **Leave & Attendance** from the sidebar (`/leave-attendance`).
2. **Real-Time Clock In / Clock Out:** Select an employee and click **Clock In (UTC + Local)** or **Clock Out** (`POST /leave-attendance/clock`).
3. **Section 1 — Leave Requests & Team Calendar:**
    - Select **Employee**, **Leave Type**, **Start Date**, **End Date**, and **Day Portion** (`full_day`, `first_half`, `second_half`), then click **Submit Leave** (`POST /leave-attendance/requests`).
    - Working days are calculated automatically by excluding configured weekends and all applicable Company-Wide, Country/Legal Entity, and Branch-specific public holidays.
    - Approve or reject pending leave requests (`POST /leave-attendance/requests/{uuid}/decide`) and inspect approved team availability.
4. **Section 2 — Leave Policies, Carry-Forward & Encashment:**
    - Publish country/entity leave policies and allocate annual entitlements to all entity staff (`POST /leave-attendance/policies`).
    - Process year-end leave carry-forwards (`POST /leave-attendance/carry-forward`) and leave encashment payouts (`POST /leave-attendance/encashments`).
5. **Section 3 — Paid Holidays (`holiday_calendars` & `public_holidays`):**
    - Select **Legal Entity**, **Calendar Year**, **Weekend Days** (e.g., `saturday,sunday` or `friday,saturday`), **Holiday Date**, **Holiday Name**, and **Category** (`national`, `religious`, `company`), then click **Save Holiday** (`POST /leave-attendance/holidays`).
    - Delete outdated holidays via `DELETE /leave-attendance/holidays/{id}`.
6. **Section 4 — Shifts, Rosters, Corrections, Overtime & Timesheets:**
    - Create and delete work shifts (`POST /leave-attendance/shifts`, `DELETE /leave-attendance/shifts/{id}`) and assign employees to shift schedules (`POST /leave-attendance/shift-assignments`).
    - Submit and approve/reject attendance punch corrections (`POST /leave-attendance/corrections`, `POST /leave-attendance/corrections/{uuid}/decide`).
    - Submit and approve/reject overtime requests (`POST /leave-attendance/overtime`, `POST /leave-attendance/overtime/{uuid}/decide`).
    - Submit and approve employee timesheets (`POST /leave-attendance/timesheets`, `POST /leave-attendance/timesheets/{uuid}/approve`).

---

### Page 9: Compensation & Payroll (`/payroll` & `/payroll/payslips/{uuid}`)

1. Open **Compensation & Payroll** from the sidebar (`/payroll`).
2. **Salary Structures & Components:** Configure recurring earnings/deduction components (`POST /payroll/components`) and assign employee compensation packages (`POST /payroll/compensations`).
3. **Off-Cycle Adjustments:** Record bonuses, arrears, or one-time deductions (`POST /payroll/adjustments`).
4. **Payroll Periods & Multi-Country Runs:**
    - Select a legal entity and pay period, then execute a payroll calculation run (`POST /payroll/runs`) powered by `MultiCountryStatutoryEngine` (`USA`, `BGD`, `PHL`, `IND`, `PER`, `COL`).
    - Review calculated gross, statutory tax/social deductions, and net pay, then click **Approve Run** (`POST /payroll/runs/{uuid}/approve`).
    - Export bank/payroll registers as CSV (`GET /payroll/runs/{uuid}/export`) or open itemized printable payslips (`GET /payroll/payslips/{uuid}`, `PayslipShow.vue`).

---

### Page 10: Recruitment & Lifecycle (`/recruitment`)

1. Open **Recruitment & Lifecycle** from the sidebar (`/recruitment`).
2. **Job Requisitions & Openings:** Publish new job openings (`POST /recruitment/openings`) or remove closed openings (`DELETE /recruitment/openings/{id}`).
3. **Candidate Pipeline & Interviews:**
    - Add candidate applications (`POST /recruitment/applications`), upload/download candidate CVs (`POST|GET /recruitment/candidates/{candidateId}/cv`), advance pipeline stages (`POST /recruitment/applications/{uuid}/stage`), and schedule interview rounds (`POST /recruitment/interviews`).
4. **Job Offers & 1-Click Hire:**
    - Extend formal job offers (`POST /recruitment/offers`), then click **Hire from Offer** (`POST /recruitment/offers/{offerUuid}/hire`) to convert the candidate directly into an active `Employment` record and redirect to `/employees/{uuid}`.
5. **Onboarding Checklists & IT Equipment:**
    - Assign IT equipment/assets (`POST /recruitment/equipment`) and mark onboarding tasks complete (`POST /recruitment/onboarding-tasks/{taskAssignmentId}/complete`).
6. **Resignations, Terminations, Exit Clearances & Final Settlements:**
    - Record or accept employee resignations (`POST /recruitment/resignations`, `POST /recruitment/resignations/{uuid}/accept`) or initiate terminations (`POST /recruitment/terminations`).
    - Record exit interviews (`POST /recruitment/offboardings/{offboardingUuid}/exit-interview`), sign off departmental exit clearances (`POST /recruitment/exit-clearances/{clearanceId}/clear`), and calculate full & final settlements (`POST /recruitment/offboardings/{offboardingUuid}/settlement`).

---

### Page 11: Performance, Training & Expenses (`/talent-expenses`)

1. Open **Performance, Training & Expenses** from the sidebar (`/talent-expenses`).
2. **Performance Appraisals, Goals, PIPs & Development Plans:**
    - Launch review cycles (`POST /talent-expenses/review-cycles`) and submit self/manager appraisal ratings (`POST /talent-expenses/reviews/{uuid}/rate`).
    - Assign/delete KPI goals (`POST|DELETE /talent-expenses/goals`), Performance Improvement Plans (`POST|DELETE /talent-expenses/pips`), career development plans (`POST|DELETE /talent-expenses/development-plans`), and verified skills (`POST|DELETE /talent-expenses/skills`).
3. **Training Courses, Sessions & Certifications:**
    - Create/edit/archive training courses and live sessions (`POST /talent-expenses/courses`, `PATCH|DELETE /talent-expenses/courses/{id}`), enroll employees (`POST /talent-expenses/enrollments`), and record/delete compliance certifications (`POST|DELETE /talent-expenses/certifications`).
4. **Multi-Item Receipt Expense Claims:**
    - Submit single- or multi-line expense claims with receipt uploads (`POST /talent-expenses/claims`).
    - Execute two-tier approval: Line Manager approval (`POST /talent-expenses/claims/{uuid}/manager-approve`) followed by Finance approval (`POST /talent-expenses/claims/{uuid}/approve`), which queues the claim for payroll reimbursement.

---

### Page 12: Reports & Analytics (`/reports`)

1. Open **Reports & Analytics** from the sidebar (`/reports`).
2. **Saved Report Templates:** Create custom report column templates (`POST /reports/templates`) or delete existing templates (`DELETE /reports/templates/{id}`).
3. **CSV & Excel Exports:** Export filtered datasets across employees, attendance, leave, payroll, and expenses as CSV (`GET /reports/export/{dataset}`) or formatted Excel `.xlsx` workbooks (`GET /reports/export-excel/{dataset}`).

---

### Page 13: Users, Roles & Entity Scopes (`/administration/users`)

1. Open **Users, Roles & Entity Scopes** from the sidebar (`/administration/users`).
2. **User Provisioning & Access Control:**
    - Create portal users (`POST /administration/users`), update user roles/access (`PATCH /administration/users/{userId}/access`), reset passwords (`PATCH /administration/users/{userId}/password`), and activate/deactivate accounts (`POST /administration/users/{userId}/toggle`).
3. **Roles & Permission Matrix:**
    - Create custom roles (`POST /administration/roles`) and sync granular permission codes (`POST /administration/roles/{roleId}/permissions`).
4. **Hierarchical Organizational Scopes:**
    - Assign data visibility scopes (`global`, `organization_group`, `company`, `legal_entity`, `branch`, `department`) to users (`POST /administration/users/{userId}/scopes`) enforced automatically across all queries by `ScopeAuthorizationService`.

---

### Page 14: Workflows, Delegations & Fields (`/administration/config`)

1. Open **Workflows, Delegations & Fields** from the sidebar (`/administration/config`).
2. **Dynamic Approval Workflows:**
    - Publish multi-step approval workflows (`POST /administration/workflows`), update status/names (`PATCH /administration/workflows/{id}`), delete workflows (`DELETE /administration/workflows/{id}`), and append conditional sequential approval steps (`POST /administration/workflows/versions/{workflowVersionId}/steps`).
3. **Out-of-Office Delegations:**
    - Create or remove date-bounded approval delegations (`POST /administration/delegations`, `DELETE /administration/delegations/{id}`).
4. **Dynamic Custom Fields:**
    - Define custom schema fields (`POST /administration/custom-fields`, `DELETE /administration/custom-fields/{id}`) targeting `person`, `employment`, `job_position`, or `expense_claim` with data types (`text`, `number`, `decimal`, `date`, `boolean`, `select`, `multi_select`), required/confidential flags, and country/legal-entity targeting.

---

### Page 15: Site Settings (`/administration/settings` — 8 Complete Tabs)

1. Open **Site Settings** from the sidebar or top header (`/administration/settings`) and configure all 8 tabs:
    - **1. Branding & Theme (`?tab=branding` — `POST /administration/settings/branding`):**
        - Configure **Application Title**, **Subtitle**, **Global Organization ID & Document Prefix** (`org_prefix`, e.g., `NSG` → `NSG-EMP-10001`, `NSG-PAY-2026-0001`, `NSG-EXP-2026-0001`), **Login Page Headline/Subtitle/Footer**, **Show Company Logo**, **Logo Max Width/Height**, **Upload/Remove Logo**, **Sidebar Background/Text/Active Highlight Colors**, **Global Top Announcement Banner** (`ess_banner_text`), and **Footer Text**.
    - **2. Date & Multi-Timezone (`?tab=datetime` — `POST /administration/settings/datetime`):**
        - Configure **System Default Timezone**, **Date Format**, **Time Format**, plus per-**Country Legal Entity Timezones** and per-**Branch Office Timezones** with live clock preview.
    - **3. Currency & Exchange Rates (`?tab=currency` — `POST /administration/settings/currency`):**
        - Configure **Base Consolidated Reporting Currency** (e.g., `USD`) and multi-country FX exchange rates (`BDT`, `PHP`, `INR`, `PEN`, `COP`, etc.).
    - **4. Pages & Pagination Manager (`?tab=pages` — `POST /administration/settings/modules`):**
        - Configure global rows per page (`per_page`, `5–100`) across all paginated tables, toggle module visibility (`Organization`, `Employees`, `Leave & Attendance`, `Payroll`, `Recruitment`, `Talent & Expenses`, `Reports`, `ESS`), and customize sidebar navigation labels.
    - **5. Outgoing SMTP & Corporate Signature (`?tab=smtp` — `POST /administration/settings/smtp` & `/smtp/test`):**
        - Configure SMTP host, port, encryption (`tls`, `ssl`, `none`), username, encrypted password, sender email/name, and the global corporate email signature block with live preview and **Send Real Test Email**.
    - **6. Google & Microsoft SSO (`?tab=sso` — `POST|DELETE /administration/settings/sso`):**
        - Configure OAuth2 / OIDC providers (`Google Workspace`, `Microsoft Entra ID`, `Okta OIDC`) with Client ID, encrypted Client Secret, and Tenant/Issuer URL.
    - **7. API Keys & RBAC + Webhooks (`?tab=api` — `POST /administration/settings/api-clients`):**
        - Generate REST API v1 tokens with **External System Presets** (`Universal`, `ERP & Accounting`, `Mobile App`, `POS Terminal`, `Inventory / WMS`), **RBAC Role**, **Rate Limit (Req/Min)**, **Allowed Legal Entities**, **Granular Permission Scopes**, **Outbound Webhook URL & Events** (`HMAC-SHA256` signed), **IP Allowlist**, and **Expiry Date**.
        - Copy the generated token & webhook secret from the one-time banner, test webhooks via **Ping** (`POST /administration/settings/api-clients/{uuid}/test-webhook`), **Pause/Enable** (`POST .../toggle`), **Revoke** (`DELETE ...`), and inspect/export **API Request Telemetry** CSV (`GET /administration/settings/api-logs/export`).
    - **8. Backup & Recovery (`?tab=backup` — `POST|GET|DELETE /administration/settings/backups`):**
        - Create on-demand verified SHA-256 JSON snapshots (`POST /administration/settings/backups`), download archives (`GET .../download`), restore from stored or uploaded `.json` snapshots (`POST .../restore`, `POST .../upload-restore`), and configure automated backup frequency (`hourly`, `daily`, `weekly`), UTC hour, and retention days (`POST .../schedule`).

---

### Page 16: Immutable Security & Audit (`/administration/audit`)

1. Open **Immutable Security & Audit** from the sidebar (`/administration/audit`).
2. **Audit & Sensitive PII Access Logs:** Inspect chronological `audit_logs` and `sensitive_data_access_logs` recording actor user ID, legal entity, target table/record, action, IP address, and UTC timestamp.
3. **Governance Policies:** Configure data retention policies (`POST /administration/retention-policies`), GDPR/privacy controls (`POST /administration/privacy-controls`), automated notification rules (`POST /administration/notification-rules`), and manual compliance backup snapshots (`POST /administration/backups`).

---

### Page 17: TOTP MFA Setup (`/auth/mfa/setup`) & Sign Out (`POST /logout`)

1. Open **TOTP MFA Setup** (`/auth/mfa/setup`) to generate a TOTP QR code, scan it with Google Authenticator / Microsoft Authenticator / 1Password, and verify the 6-digit code to enable two-factor authentication.
2. Click **Sign Out** in the sidebar footer (`POST /logout`) to invalidate your session cleanly.

---

## 4. CLI Maintenance: Wiping Transactional Data (`hrms:wipe-data`)

To clear transactional and company records while keeping `system_settings`, user accounts/passwords, RBAC roles/permissions, and core reference lookup tables intact, run from the project root:

```bash
php artisan hrms:wipe-data --force
```
