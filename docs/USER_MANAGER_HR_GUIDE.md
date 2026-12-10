# Complete User Guide (HR Operators, Department Leads & Scoped Managers)

## 1. Role, Scope & Portal Overview

As a **User** (such as an HR operator, department lead, or manager), your access is governed by your assigned **Role Permissions** and **Legal Entity Scopes**. You can view and act on records within the legal entities and permissions assigned to your account.

- **Portal Switcher Modes:**
    - **Global HR (`Global Administration Portal`):** Shows modules permitted to your account.
    - **Manager (`Manager Portal`):** Focuses on **Unified Approvals Inbox**, **Team Directory**, **Leave & Attendance**, **Hiring Pipeline**, **KPIs & Expenses**, and **Team Reports**.
    - **My ESS (`Employee Self-Service Portal`):** Focuses on personal self-service tasks (persisted across navigation via `sessionStorage` and automatically active on `/ess`).
- **Sidebar Footer:** Displays your name, email, **Global Scope / Entity Scoped** badge, **MFA Active / MFA Off** badge, and **Sign Out** (`POST /logout`).

---

## 2. Complete Page-by-Page Step-by-Step Guide

### Page 1: Command Dashboard (`/dashboard`)

1. Open **Command Dashboard** (`/dashboard`) to view operational metrics and module entry points available to your permissions and scope.
2. Use the sidebar to move to your assigned work areas.

### Page 2: Employee Self-Service Hub (`/ess`)

1. Click **My ESS** in the portal switcher or **Employee Self-Service (ESS)** in the sidebar (`/ess`).
2. Review any ESS banner notices, your personal profile/employment summary, and quick links for leave, attendance, payslips, goals, and expenses.

### Page 3: Unified Approvals Inbox & Alerts (`/approvals`)

1. Open **Unified Approvals Inbox** from the sidebar or top header (`/approvals`).
2. **Workflow Approval Queue:**
    - Inspect queued workflow instances in your authorized entity scope.
    - Enter optional decision notes/comments if desired and click **Approve** or **Reject** (`POST /approvals/{uuid}/act`) on active steps you are authorized to decide.
3. **Pending Leave Requests & Pending Expense Claims:**
    - Review pending leave requests in your scope and click **Approve Leave** (`POST /leave-attendance/requests/{uuid}/decide`) if permitted, or review pending expense claims via **Review Claim** (`/talent-expenses`).
4. **In-App Notifications:**
    - Check recent notifications in the right-hand card.

### Page 4: Organization & Entities (`/organization`)

1. Open **Organization & Entities** (`/organization`) if your role includes organization view/management permissions.
2. View or create/update legal entities, branches, departments, job positions, teams, and cost centres within your authorized scope.

### Page 5: Employee Directory & Bulk Onboarding (`/employees`)

1. Open **Team Directory** (in `Manager` mode) or **Employees, Docs & Banking** (in `Global HR` mode) at `/employees`.
2. **Search & Pagination:**
    - Search by name or employee number and select page size (`10 rows`, `15 rows`, `25 rows`, `50 rows`, `100 rows`), then submit search.
    - Use the pagination controls to step through pages.
3. **Bulk CSV Import (if `employee.create` is granted):**
    - Click **Download CSV Template** (`/employees/bulk-template`), complete employee rows for your authorized entity/branch/department/position codes, upload the `.csv` file in the dropzone, and click **Import Employees in Bulk** (`POST /employees/bulk-import`).
4. **Row Actions:**
    - Click an employee name or avatar to open `/employees/{uuid}`.
    - Click **`X Docs`** to open `/employees/{uuid}?tab=documents` directly on the **Documents** tab.
    - Click **360° View / Edit** to open `/employees/{uuid}`.
    - Click the delete button (`DELETE /employees/{uuid}`) only if granted `employee.terminate` for that entity and authorized to archive/delete the record.

### Page 6: Hire / Onboard Employee — Full 360° Record (`/employees/create`)

1. Click **Onboard / Hire Employee** on `/employees` (`/employees/create`, requires `employee.create`).
2. Fill **Card 1 (Global Person Identity, Photo & Bio)**, including optional **Profile Photograph** upload.
3. Fill **Card 2 (Legal Entity Employment & Assignment)** for an entity within your scope (`legal_entity_id`, `employee_number`, `branch_id`, `department_id`, `job_position_id`, `employment_type_id`, `hire_date`, `probation_days`, optional `manager_employment_id`).
4. Optionally fill **Card 3 (Residential Address)** and **Card 4 (Emergency Contact & Dependent)**.
5. In **Card 5 (Resume / CV & Onboarding Documents)**, choose document categories, enter document titles/numbers/expiry dates, attach files (Resume/CV, ID/Passport, Offer Letter, etc.) via the dropzones, add more document slots with **Add Another Document** if needed, and click **Complete Full 360° Onboarding** (`POST /employees`).

### Page 7: Employee 360° Profile & Records (`/employees/{uuid}`)

1. Open an employee's 360° profile (`/employees/{uuid}`) from `/employees`.
2. Use the available tabs (`overview`, `personal`, `documents`, `contracts`, `banking`, `custom`) based on your permissions:
    - Update personal details or upload a profile photo (`employee.update`).
    - Add/remove contacts, addresses, emergency contacts, and dependents (`employee.update`).
    - View or upload encrypted documents and versions under **Documents** (`?tab=documents`).
    - View or add contracts, assign reporting managers, configure split bank instructions (`banking.manage`), or update custom fields (`employee.update`).
    - Change assignments, confirm probation, update status, or process termination where permitted.

### Page 8: Leave, Attendance, Shifts & Multi-Country Holidays (`/leave-attendance`)

1. Open **Leave & Attendance** (`/leave-attendance`).
2. **Clock In / Clock Out:** Click **Clock In (UTC + Local)** or **Clock Out** (`POST /leave-attendance/clock`).
3. **Leave Requests & Team Calendar (`leave_requests`):** Submit leave requests (`POST /leave-attendance/requests`) or approve pending leave requests (`POST /leave-attendance/requests/{uuid}/decide`). Working days exclude weekends and applicable Company-Wide, Country/Entity, and Branch holidays.
4. **Leave Quotas, Bulk Upload & Policies (`balances`):** View employee leave balances (`Entitled`, `Carry-Fwd`, `Used`, `Encashed`, `Available`). If granted `leave.policy.manage`, configure individual employee quotas, upload bulk leave quota CSVs, or publish/allocate entity leave policies.
5. **Paid Holidays (`holidays`):** Filter holidays by **All**, **Company-Wide**, **Country / Entity**, or **Branch-Only**. If granted `leave.policy.manage`, add holidays, load statutory country holiday packs, import holiday CSVs, or delete holidays.
6. **Timesheets & Overtime (`timesheets`):** Submit or approve timesheets (`POST /leave-attendance/timesheets`, `POST /leave-attendance/timesheets/{uuid}/approve`) and submit or decide overtime requests (`POST /leave-attendance/overtime`, `POST /leave-attendance/overtime/{uuid}/decide`).
7. **Shifts, Rosters & Attendance Corrections (`shifts`):** Create/delete shifts (`leave.policy.manage`), assign shift rosters (`POST /leave-attendance/shift-assignments`), and submit or approve attendance corrections (`POST /leave-attendance/corrections`, `POST /leave-attendance/corrections/{uuid}/decide`).

### Page 9: Compensation & Payroll (`/payroll`)

1. Open **Compensation & Payroll** (`/payroll`) to view or manage salary structures, employee compensation, payroll runs, adjustments, and payslips within your permitted scope.

### Page 10: Recruitment & Lifecycle (`/recruitment`)

1. Open **Recruitment & Lifecycle** (`/recruitment`) to manage job requisitions, candidates, interviews, offers, and onboarding/offboarding tasks within your scope.

### Page 11: Performance, Training & Expenses (`/talent-expenses`)

1. Open **Performance, Training & Expenses** (`/talent-expenses`) to manage KPIs/appraisals, training courses/certifications, and review/approve employee expense claims.

### Page 12: Reports & Analytics (`/reports`)

1. Open **Reports & Analytics** (`/reports`) to run reports and export CSV/custom column data within your authorized scope.

### Page 13: Users, Roles & Entity Scopes (`/administration/users`)

1. Open `/administration/users` if granted user/RBAC permissions to inspect or manage scoped users, roles, and entity assignments.

### Page 14: Workflows, Delegations & Fields (`/administration/config`)

1. Open `/administration/config` if granted workflow/form configuration permissions to manage workflows, out-of-office delegations, and custom fields.

### Page 15: Site Settings (`/administration/settings`)

1. Open `/administration/settings` if granted settings permissions to view or update platform settings across the settings tabs (`branding`, `datetime`, `currency`, `pages`, `smtp`, `sso`, `api`, `backup`).

### Page 16: Immutable Security & Audit (`/administration/audit`)

1. Open `/administration/audit` if granted audit log permissions to inspect audit logs and sensitive data access logs.

### Page 17: TOTP MFA Setup (`/auth/mfa/setup`) & Sign Out (`POST /logout`)

1. Open **TOTP MFA Setup** (`/auth/mfa/setup`) to enroll or manage TOTP multi-factor authentication.
2. Click **Sign Out** in the sidebar footer (`POST /logout`) to sign out.
