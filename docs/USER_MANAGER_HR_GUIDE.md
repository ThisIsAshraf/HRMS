# Complete User Guide (HR Operators, Department Leads & Scoped Managers)

## 1. Role, Scope & Portal Overview

As a **User** (such as an HR operator, department lead, or scoped manager), your access and actions across the platform are governed by your assigned **Role Permissions** (`role_permissions`) and **Hierarchical Organizational Scopes** (`user_scope_assignments`). You can view and act on records within the legal entities, branches, or departments authorized for your account.

- **Portal Switcher Modes (`AppLayout.vue`):**
    - **Global HR (`Global Administration Portal`):** Displays all operational and administrative modules permitted by your assigned role permissions.
    - **Manager (`Manager Portal`):** Focuses on day-to-day team leadership across **Unified Approvals Inbox** (`/approvals`), **Team Directory** (`/employees`), **Leave & Attendance** (`/leave-attendance`), **Hiring Pipeline** (`/recruitment`), **KPIs & Expenses** (`/talent-expenses`), and **Team Reports** (`/reports`).
    - **My ESS (`Employee Self-Service Portal`):** Focuses on personal self-service tasks across **Employee Self-Service (ESS)** (`/ess`), **Leave & Attendance**, **Compensation & Payroll**, **Performance, Training & Expenses**, **Unified Approvals Inbox**, and **TOTP MFA Setup** (persisted across navigation via `sessionStorage` key `hrms_active_portal` and activated automatically on `/ess`).
- **Top Utility Header:** Displays quick-access links to **Site Settings** (`/administration/settings?tab=branding`, if permitted) and **Approvals Inbox** (`/approvals`), alongside live readouts for **TZ** (active system timezone) and **Prefix** (active organization ID & document prefix, e.g., `NSG`).
- **Sidebar Footer:** Displays your active name and email, **Global Scope / Entity Scoped** indicator badge, **MFA Active / MFA Off** security badge, and **Sign Out** (`POST /logout`).

---

## 2. Complete Page-by-Page Step-by-Step Guide

### Page 1: Command Dashboard (`/dashboard` & `/organization/legal-entities/{uuid}`)

1. Open **Command Dashboard** (`/dashboard`) to review operational headcount metrics, pending approval counters, and legal entity cards filtered to your authorized entity scope (`ScopeAuthorizationService::allowedLegalEntityIds()`).
2. Click any **Legal Entity Card** to drill down into `/organization/legal-entities/{uuid}` (`LegalEntityShow.vue`) to inspect entity-specific branches, departments, active employees, base currency, and local timezone.
3. Use the sidebar navigation to jump directly to your assigned operational workspaces.

---

### Page 2: Employee Self-Service Hub (`/ess`)

1. Click **My ESS** in the portal switcher or **Employee Self-Service (ESS)** in the sidebar (`/ess`).
2. **Company Announcements:** Review active company-wide or entity announcements (`ess_announcements`) and any global top announcement banner (`ess_banner_text`). If permitted, publish a new announcement via `POST /ess/announcements`.
3. **Self-Service HR Requests & Profile:**
    - Submit HR helpdesk, certificate, or document requests (`POST /ess/requests`).
    - If you hold HR resolution permissions, resolve open requests (`POST /ess/requests/{uuid}/resolve`).
    - Update your personal contact details (`POST /ess/profile`) and use quick shortcuts to check leave balances, clock in/out, view payslips, or submit expense claims.

---

### Page 3: Unified Approvals Inbox & Delegations (`/approvals`)

1. Open **Unified Approvals Inbox** from the sidebar or top header (`/approvals`).
2. **Dynamic Workflow Approval Queue:**
    - Inspect queued `workflow_instances` (`in_progress`, `approved`, `rejected`) within your authorized legal entity scope, displaying workflow name, module, subject type/ID, initiator name, and active step name.
    - Enter optional decision comments in the text box and click **Approve** or **Reject** (`POST /approvals/{uuid}/act`) on active steps assigned to you or delegated to you via out-of-office delegation.
3. **Pending Leave Requests:**
    - Review pending leave items (`leave_requests` with `status = pending`) in your scope showing employee name, employee number, leave type, date range, and net working days.
    - Click **Approve Leave** (`POST /leave-attendance/requests/{uuid}/decide`) if granted `leave.approve`, or open `/leave-attendance` for full leave balance inspection.
4. **Pending Expense Claims:**
    - Review submitted expense claims (`expense_claims` with `status = submitted`) displaying claim number, employee, and claimed amount (`total_claimed_amount`), then click **Review Claim** to open `/talent-expenses` for manager or finance sign-off.
5. **Out-of-Office Delegations & In-App Notifications:**
    - Configure a temporary out-of-office approval delegation (`POST /administration/delegations`) when going on leave, and review recent alerts in the **In-App Notifications** panel on the right column.

---

### Page 4: Organization & Entities (`/organization`)

1. Open **Organization & Entities** (`/organization`) if your role includes `org.manage` or organization view permissions.
2. **Legal Entities & Branches:** Inspect or create/update legal entities (`POST|PATCH /organization/legal-entities`) and office branches (`POST|PATCH|DELETE /organization/branches`) within your scope.
3. **Departments, Teams & Cost Centres:** View or manage departments (`POST|PATCH|DELETE /organization/departments`), cross-functional teams (`POST|DELETE /organization/teams`), and financial cost centres (`POST|DELETE /organization/cost-centres`).
4. **Projects, Job Grades & Job Positions:** Create projects (`POST|DELETE /organization/projects`), assign team members to projects (`POST /organization/projects/assign`), and maintain job grades (`POST /organization/job-grades`) and job positions (`POST|PATCH|DELETE /organization/job-positions`).

---

### Page 5: Employee Directory & Bulk Onboarding (`/employees`)

1. Open **Team Directory** (in `Manager` mode) or **Employees, Docs & Banking** (in `Global HR` mode) at `/employees` (requires `employee.view`).
2. **Search & Pagination Controls:**
    - Search by employee name or employee number in the search input, choose page size (`10 rows`, `15 rows`, `25 rows`, `50 rows`, `100 rows`) from the **Show** dropdown, and submit search (`/employees?search=...&per_page=...`).
    - Use the pagination controls below the directory table to step across pages.
3. **Bulk CSV Import (requires `employee.create`):**
    - Click **Download CSV Template** (`/employees/bulk-template`) to download `employee-bulk-import-template.csv`.
    - Complete rows using entity, branch, department, and position codes within your authorized legal entities, drop the `.csv` file in the **Bulk Employee Import** dropzone, and click **Import Employees in Bulk** (`POST /employees/bulk-import`).
4. **Directory Row Actions:**
    - Click an employee name or avatar to open their 360° profile (`/employees/{uuid}`).
    - Click the **`X Docs`** badge to open `/employees/{uuid}?tab=documents` directly on the **Documents** tab.
    - Click **360° View / Edit** to open `/employees/{uuid}`.
    - Click the delete button (`DELETE /employees/{uuid}`) only if granted `employee.terminate` for that legal entity and authorized to archive/soft-delete the record.

---

### Page 6: Hire / Onboard Employee — Full 360° Record (`/employees/create`)

1. Click **Onboard / Hire Employee** on `/employees` to open `/employees/create` (requires `employee.create`).
2. **Card 1 — Global Person Identity, Photo & Bio:**
    - Link an existing person from **Link to Existing Person** (for intercompany transfers/rehires) or enter **First Name**, **Last Name**, and **Preferred Name**.
    - Enter **Date of Birth**, **Gender**, **Marital Status**, **Blood Group**, **Work Email**, **Mobile Phone**, and **Gov ID (Encrypted)**, plus an optional **Profile Photograph** (`PNG`, `JPG`, `WebP`) via the photo dropzone.
3. **Card 2 — Legal Entity Employment & Assignment:**
    - Select an authorized **Legal Entity**, enter **Employee Number**, and select **Branch**, **Department**, **Job Position**, and **Employment Type**.
    - Set **Hire Date**, **Probation (Days)**, and optional **Reporting Manager**.
4. **Card 3 & Card 4 — Residential Address, Emergency Contact & Dependent (Optional):**
    - Enter residential address (`Country`, `Postal / ZIP Code`, `Street Address`), emergency contact (`Name`, `Relationship`, `Phone`), and dependent details (`Name`, `Relationship`).
5. **Card 5 — Resume / CV & Onboarding Documents (Encrypted Vault Upload):**
    - Select document categories, enter document titles, optional document/ID numbers, and optional expiry dates, attach files (Resume/CV, National ID/Passport, Offer Letter, etc.) via the dropzones, add extra slots with **Add Another Document** if needed, and click **Complete Full 360° Onboarding** (`POST /employees`).

---

### Page 7: Employee 360° Profile & Records (`/employees/{uuid}`)

1. Open an employee's 360° profile (`/employees/{uuid}`) from `/employees` (requires `employee.view` in that employee's legal entity).
2. Work across the 6 profile tabs (`overview`, `personal`, `documents`, `contracts`, `banking`, `custom`) based on your granted permissions:
    - **Personal & Photo (`employee.update`):** Upload/replace profile photo (`POST /employees/{uuid}/photo`), update personal bio (`POST /employees/{uuid}/personal`), and add/remove contacts, addresses, emergency contacts, and dependents (`POST /employees/{uuid}/contacts`, `/addresses`, `/emergency-contacts`, `/dependents`, `DELETE /employees/{uuid}/sub/{type}/{id}`).
    - **Documents Vault (`?tab=documents`):** View uploaded documents, verification status, expiry countdown badges, and version history; upload new documents (`POST /employees/{uuid}/documents`), upload new versions (`POST /documents/{documentUuid}/versions`), verify documents (`POST /documents/{documentUuid}/verify`), or download via temporary signed URLs (`GET /documents/versions/{versionUuid}/signed-url` → `/download`).
    - **Contracts, Mobility & Lifecycle (`employee.update` / `employee.terminate`):** Add contracts (`POST /employees/{uuid}/contracts`), assign primary/dotted-line/functional managers (`POST /employees/{uuid}/managers`), record effective-dated assignment transfers (`POST /employees/{uuid}/assignments`), confirm probation (`POST /employees/{uuid}/probation`), update status (`POST /employees/{uuid}/status`), or process termination (`POST /employees/{uuid}/terminate`).
    - **Banking & Split Payments (`banking.manage` / `banking.view.unmasked`):** Add/verify international bank accounts (`POST /employees/{employmentUuid}/bank-accounts`, `POST /bank-accounts/{accountUuid}/verify`) and configure split payroll payment instructions (`POST /employees/{uuid}/split-payments`). Note that unmasked PII and bank numbers are only shown if explicitly granted `employee.pii.unmasked` or `banking.view.unmasked`, and every unmasked view is logged in `sensitive_data_access_logs`.
    - **Dynamic Custom Fields (`employee.update`):** Populate configured custom fields and click save (`POST /employees/{uuid}/custom-fields`).

---

### Page 8: Leave, Attendance, Shifts & Multi-Country Holidays (`/leave-attendance`)

1. Open **Leave & Attendance** (`/leave-attendance`).
2. **Clock In / Clock Out:** Select an employee in your scope and click **Clock In (UTC + Local)** or **Clock Out** (`POST /leave-attendance/clock`).
3. **Leave Requests & Team Calendar:**
    - Submit leave requests (`POST /leave-attendance/requests`) with `full_day`, `first_half`, or `second_half` day portion; working days automatically exclude configured weekends and applicable Company-Wide, Country/Legal Entity, and Branch holidays.
    - Approve or reject pending leave requests (`POST /leave-attendance/requests/{uuid}/decide`) if granted `leave.approve`, and check approved team availability.
4. **Leave Policies, Carry-Forward & Encashment (requires `leave.policy.manage`):**
    - Publish entity leave policies and allocate annual quotas (`POST /leave-attendance/policies`), process year-end carry-forwards (`POST /leave-attendance/carry-forward`), and process leave encashments (`POST /leave-attendance/encashments`).
5. **Paid Holidays:**
    - Inspect configured holiday calendars and weekend rules; if granted `leave.policy.manage`, add (`POST /leave-attendance/holidays`) or remove (`DELETE /leave-attendance/holidays/{id}`) public holidays.
6. **Shifts, Rosters, Corrections, Overtime & Timesheets:**
    - Create/delete shifts (`POST|DELETE /leave-attendance/shifts`, requires `leave.policy.manage`) and assign shift schedules (`POST /leave-attendance/shift-assignments`).
    - Submit and decide attendance punch corrections (`POST /leave-attendance/corrections`, `POST /leave-attendance/corrections/{uuid}/decide` with `attendance.approve`).
    - Submit and decide overtime requests (`POST /leave-attendance/overtime`, `POST /leave-attendance/overtime/{uuid}/decide` with `attendance.approve`).
    - Submit and approve employee timesheets (`POST /leave-attendance/timesheets`, `POST /leave-attendance/timesheets/{uuid}/approve` with `attendance.approve`).

---

### Page 9: Compensation & Payroll (`/payroll` & `/payroll/payslips/{uuid}`)

1. Open **Compensation & Payroll** (`/payroll`) to view or manage compensation packages (`POST /payroll/compensations`), salary components (`POST /payroll/components`), off-cycle adjustments (`POST /payroll/adjustments`), and payroll calculation runs (`POST /payroll/runs`, requires `payroll.process`) within your authorized legal entities.
2. Approve completed payroll runs (`POST /payroll/runs/{uuid}/approve`, requires `payroll.approve`), export bank/payroll CSV files (`GET /payroll/runs/{uuid}/export`), and view or print itemized employee payslips (`GET /payroll/payslips/{uuid}`).

---

### Page 10: Recruitment & Lifecycle (`/recruitment`)

1. Open **Recruitment & Lifecycle** (`/recruitment`, requires `recruitment.manage`).
2. **Job Openings & Candidates:** Create/remove job openings (`POST|DELETE /recruitment/openings`), add candidate applications (`POST /recruitment/applications`), upload/download candidate CVs (`POST|GET /recruitment/candidates/{candidateId}/cv`), advance pipeline stages (`POST /recruitment/applications/{uuid}/stage`), and schedule interviews (`POST /recruitment/interviews`).
3. **Offers, Onboarding & Offboarding:** Extend job offers (`POST /recruitment/offers`), convert accepted offers into employees (`POST /recruitment/offers/{offerUuid}/hire`, requires `employee.create`), assign IT equipment (`POST /recruitment/equipment`), complete onboarding tasks (`POST /recruitment/onboarding-tasks/{taskAssignmentId}/complete`), and process resignations, terminations, exit interviews, exit clearances, and final settlements where permitted.

---

### Page 11: Performance, Training & Expenses (`/talent-expenses`)

1. Open **Performance, Training & Expenses** (`/talent-expenses`).
2. **Performance & Goals (`performance.manage`):** Launch review cycles (`POST /talent-expenses/review-cycles`), submit self/manager review ratings (`POST /talent-expenses/reviews/{uuid}/rate`), and manage KPI goals, PIPs, and employee development plans.
3. **Training & Certifications (`training.manage`):** Create/update/archive training courses and live sessions (`POST /talent-expenses/courses`, `PATCH|DELETE /talent-expenses/courses/{id}`), enroll employees (`POST /talent-expenses/enrollments`), and record certifications and verified skills.
4. **Multi-Item Receipt Expense Claims:** Submit single- or multi-line expense claims with receipt uploads (`POST /talent-expenses/claims`), perform line-manager approval (`POST /talent-expenses/claims/{uuid}/manager-approve`), and—if granted `expenses.approve.finance`—perform final finance approval (`POST /talent-expenses/claims/{uuid}/approve`) to queue payroll reimbursement.

---

### Page 12: Reports & Analytics (`/reports`)

1. Open **Reports & Analytics** (`/reports`, requires `reports.view`).
2. Build or delete custom report templates (`POST|DELETE /reports/templates`) and export entity-scoped datasets as CSV (`GET /reports/export/{dataset}`) or Excel `.xlsx` workbooks (`GET /reports/export-excel/{dataset}`).

---

### Page 13: Users, Roles & Entity Scopes (`/administration/users`)

1. Open `/administration/users` if granted `users.manage` / `roles.manage` to inspect or manage scoped users, role permission assignments, password resets, and legal-entity scope assignments.

---

### Page 14: Workflows, Delegations & Fields (`/administration/config`)

1. Open `/administration/config` if granted `workflows.manage` / `forms.manage` to manage multi-step approval workflows, out-of-office delegations, and dynamic custom field definitions.

---

### Page 15: Site Settings (`/administration/settings`)

1. Open `/administration/settings` if granted `audit.view` to view or update global configuration across all 8 tabs (`branding`, `datetime`, `currency`, `pages`, `smtp`, `sso`, `api`, `backup`).

---

### Page 16: Immutable Security & Audit (`/administration/audit`)

1. Open `/administration/audit` if granted `audit.view` to inspect immutable audit logs, sensitive PII/banking access logs, retention policies, privacy controls, and notification rules.

---

### Page 17: TOTP MFA Setup (`/auth/mfa/setup`) & Sign Out (`POST /logout`)

1. Open **TOTP MFA Setup** (`/auth/mfa/setup`) to enroll or manage authenticator app TOTP multi-factor authentication.
2. Click **Sign Out** in the sidebar footer (`POST /logout`) to end your session cleanly.
