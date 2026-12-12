# Complete Global Admin & System Administrator Guide

## 1. Role & Portal Architecture

As a **Global Admin** (or System Administrator), you hold platform-wide administrative authority across all enabled modules, countries, legal entities, branches, workflows, RBAC permissions, security/audit logs, external REST API & webhook clients, and system settings.

- **Portal Switcher Modes (`AppLayout.vue`):**
    - **Global HR (`Global Administration Portal`):** Full platform administration and configuration across all modules and countries.
    - **Manager (`Manager Portal`):** Team approvals, team directory, attendance/leave oversight, hiring pipeline, KPIs/expenses, and team reports.
    - **My ESS (`Employee Self-Service Portal`):** Self-service workspace (persisted across navigation via `sessionStorage` key `hrms_active_portal` and automatically active on `/ess`).
- **Top Utility Header:** Provides direct shortcuts to **Site Settings** (`/administration/settings?tab=branding`) and **Approvals Inbox** (`/approvals`), alongside live readouts for **TZ** (active system timezone) and **Prefix** (active organization ID & document prefix, e.g., `NSG`).
- **Sidebar Footer:** Displays your active user name and email, **Global Scope / Entity Scoped** badge, **MFA Active / MFA Off** badge, and **Sign Out** (`POST /logout`).
- **Global UI Controls (`SearchableSelect.vue` & Module Switchers):**
    - Large employee, candidate, role, user, and workflow dropdowns across the system use **`SearchableSelect`** (instant type-to-search with single-select or multi-select chips + **Select All** / **Clear**).
    - Multi-section modules use **`ModuleSectionSwitcher`** (`Payroll`, `Recruitment`, `Leave & Attendance`, `Talent & Expenses`, `Workflows & Fields`) with live search/filter inputs and server-side pagination (`per_page`).

---

## 2. Initial Setup Sequence (Recommended Order for Admins)

1. **Global Platform Configuration:** Configure branding, organization prefix (`org_prefix`), timezones, base reporting currency & FX rates, pagination size (`per_page`), module toggles, outgoing SMTP & corporate signature, **Forms & Certificates** (Payslip & 4-Page Offer Letter PDF/Email templates), SSO providers, REST API keys/webhooks, and backup schedules in **Site Settings** (`/administration/settings`).
2. **Corporate & Multi-Country Structure:** Create organization groups, countries/currencies, companies/subsidiaries, legal entities, branches, departments, job grades, job positions, teams, projects, and cost centres in **Organization & Entities** (`/organization`).
3. **RBAC, Scopes & Workflows:** Provision user accounts, custom roles, permission mappings, and legal-entity scope assignments in **Users, Roles & Entity Scopes** (`/administration/users`), and configure versioned multi-step approval workflows, out-of-office delegations, and dynamic custom fields in **Workflows, Delegations & Fields** (`/administration/config`).
4. **Time, Shifts & Leave Policies:** Configure multi-tier paid holidays (Company-Wide, Country/Legal Entity, and Branch-Only, 1-click statutory packs, or bulk CSV), shifts, rosters, leave policies, and single/multi-employee or bulk CSV leave quotas in **Leave & Attendance** (`/leave-attendance`).
5. **Workforce Onboarding:** Onboard employees/managers individually (with profile photo, auto-generated employee IDs, auto-provisioned login accounts, and encrypted Resume/CV/ID/compliance documents) or via bulk CSV in **Employees, Docs & Banking** (`/employees` and `/employees/create`), then complete 360° profiles, contracts, split bank accounts, and custom fields (`/employees/{uuid}`).
6. **Operations, Payroll & Governance:** Configure salary structures and generate monthly payslips/multi-country payroll runs in **Compensation & Payroll** (`/payroll`), generate 4-page Offer Letters with live E-Signatures and manage ATS requisitions/onboarding/offboarding in **Recruitment & Lifecycle** (`/recruitment`), run appraisals/training/expenses in **Performance, Training & Expenses** (`/talent-expenses`), build custom exports in **Reports & Analytics** (`/reports`), and monitor **Immutable Security & Audit** (`/administration/audit`).

---

## 3. Complete Page-by-Page Step-by-Step Guide

### Page 1: Command Dashboard (`/dashboard` & `/organization/legal-entities/{uuid}`)

1. Select **Global HR** in the sidebar portal switcher and click **Command Dashboard** (`/dashboard`).
2. Review cross-module operational KPIs, headcount summaries, pending approval counts, and country/legal entity cards.
3. Click any **Legal Entity Card** to drill down into `/organization/legal-entities/{uuid}` (`LegalEntityShow.vue`) to inspect entity-specific branches, departments, active staff, base currency, and timezone.

---

### Page 2: Employee Self-Service Hub (`/ess`)

1. Click **Employee Self-Service (ESS)** in the sidebar or click **My ESS** in the top portal switcher (`/ess`).
2. **Strict Personal Record Isolation (`person_id` Bound):**
    - **Standalone Operator / Admin Accounts (`person_id = null`):** Displays your **Standalone Operator Account** card showing your own login name and email, allowing you to update your own operator avatar (`POST /ess/profile/avatar`) and login password (`POST /ess/profile/password`) without ever exposing or modifying any employee's personal record.
    - **Employee / Manager Linked Accounts (`person_id != null`):** Displays `MyProfileEditor.vue` strictly scoped to your own linked employment record across 5 self-service tabs:
        - **Personal & Address:** Update preferred display name, marital status, blood group, personal email, personal mobile, Present Address, and Permanent Address (`POST /ess/profile`).
        - **Bank Details:** Add/update primary payroll bank account details (`account_holder_name`, `bank_name`, `account_number` encrypted & masked, `swift_bic`, `routing_code`, `branch_address`) queued for HR/Payroll verification (`POST /ess/profile/bank`).
        - **My Documents:** Upload personal documents (`POST /ess/profile/documents`) into encrypted `document_versions` storage and download your own documents (`GET /ess/profile/documents/{uuid}/download`).
        - **Emergency & Family:** Add or remove emergency contacts and insurance dependents (`POST /ess/profile/family`, `DELETE /ess/profile/family/{type}/{id}`).
        - **Photo & Password:** Upload profile photo (`POST /ess/profile/avatar`) and change login password (`POST /ess/profile/password`).
3. **Company Announcements:** Publish new global or legal-entity announcements (`POST /ess/announcements`) with priority levels (`normal`, `important`, `urgent`) and verify the global top banner (`ess_banner_text`).
4. **HR Service Requests Queue:** Linked employees can submit HR requests (`POST /ess/requests`); HR/Admins review entity-scoped employee requests and click **Approve** (`POST /ess/requests/{uuid}/resolve`).

---

### Page 3: Unified Approvals Inbox & Delegations (`/approvals`)

1. Click **Unified Approvals Inbox** in the sidebar or **Approvals Inbox** in the top header (`/approvals`).
2. **Role & Direct-Report Scope Isolation:**
    - **Global / Entity HR Approvers:** View all pending items across authorized legal entities.
    - **Line / Department Managers:** Restricted strictly to requests initiated by their assigned direct reports (`assignment_managers` where `effective_to IS NULL`) plus active out-of-office delegations (`approval_delegations`).
    - **Unprivileged ESS Users:** Blocked (`403`) from accessing `/approvals`.
3. **Paginated Approval Queues (`Approvals/Inbox.vue`):**
    - **Workflow Approval Queue (`instances`):** Inspect queued `workflow_instances`, enter optional decision notes, and click **Approve** or **Reject** (`POST /approvals/{uuid}/act`).
    - **Pending Leave Requests (`pendingLeaves`):** Review employee leave applications and click **Approve** or **Reject** (`POST /leave-attendance/requests/{uuid}/decide`).
    - **Pending Expense Claims (`pendingExpenses`):** Review submitted claims and click **Review Claim** to open `/talent-expenses`.
    - **In-App Notifications (`notifications`):** Review paginated system and approval alerts.

---

### Page 4: Organization & Entities (`/organization`)

1. Open **Organization & Entities** from the sidebar (`/organization`).
2. **Countries, Currencies & Legal Entities (`CountriesCurrenciesSection.vue`):** Create (`POST /organization/legal-entities`) or update (`PATCH /organization/legal-entities/{id}`) legal entities with unique code, legal name, country, base currency, and timezone.
3. **Companies & Subsidiaries (`CompaniesSubsidiariesSection.vue`):** Manage parent organization groups and multi-company corporate hierarchy (`POST /organization/companies`, `PATCH /organization/companies/{id}`).
4. **Branches:** Create (`POST /organization/branches`), update (`PATCH /organization/branches/{id}`), or delete (`DELETE /organization/branches/{id}`) office branches under each legal entity (branch code, name, timezone) for employee assignments and branch-scoped holiday calendars.
5. **Departments & Teams:** Create (`POST /organization/departments`), update (`PATCH /organization/departments/{id}`), or remove (`DELETE /organization/departments/{id}`) departments, and organize cross-functional teams (`POST /organization/teams`, `DELETE /organization/teams/{id}`).
6. **Cost Centres & Projects (`CostCentresProjectsSection.vue`):** Create financial cost centres (`POST /organization/cost-centres`, `DELETE /organization/cost-centres/{id}`), create projects (`POST /organization/projects`, `DELETE /organization/projects/{id}`), and assign employees to projects (`POST /organization/projects/assign`).
7. **Job Grades & Job Positions:** Define compensation/seniority grades (`POST /organization/job-grades`) and create/edit/delete job positions (`POST /organization/job-positions`, `PATCH /organization/job-positions/{id}`, `DELETE /organization/job-positions/{id}`).

---

### Page 5: Employee Directory & Bulk Onboarding (`/employees`)

1. Open **Employees, Docs & Banking** from the sidebar (`/employees`).
2. **Bulk Employee & Manager CSV Import:**
    - Click **Download CSV Template** (`/employees/bulk-template`) to download the updated bulk import template (`company_code`, `country_iso2`, `department_name`, `is_manager`, `work_email`, `reporting_manager_emp_no`, `employee_number`, `first_name`, `last_name`, `preferred_name`, `gender_code`, `marital_status`, `blood_group`, `personal_phone`, `legal_entity_code`, `branch_code`, `position_code`, `hire_date`, `basic_salary`, `gross_salary`, `address_line_1`, `emergency_name`, `emergency_phone`, `dependent_name`).
    - Employee IDs auto-generate by Subsidiary/Entity sequence if left blank, and dashboard logins are auto-provisioned (`123456` for staff, `654321` when `is_manager=yes`).
    - Drop or select the `.xlsx`, `.xls`, or `.csv` file in the **Bulk Employee & Manager Import** dropzone and click **Import Employees in Bulk** (`POST /employees/bulk-import`).
3. **Search & Pagination Controls:**
    - Enter a name, company, or employee number in the search box and select page size (`10`, `15`, `25`, `50`, `100` rows) from the **Show** selector (`/employees?search=...&per_page=...`).
    - Navigate pages using the pagination controls below the directory table.
4. **Directory Table Columns & Actions:**
    - **Employee & Photo:** Displays profile photograph (authenticated stream via `/employees/{uuid}/photo`) or initials badge, full name, and hire date.
    - **Emp # / Company & Country Entity / Branch, Dept & Role:** Displays employee number, legal entity & country, position title, branch, and department.
    - **Documents Badge (`X Docs`):** Shows count of active uploaded documents; click it to jump directly to `/employees/{uuid}?tab=documents`.
    - **360° View / Edit & Delete:** Click **360° View / Edit** to open `/employees/{uuid}`, or click delete and confirm to archive/soft-delete the employment (`DELETE /employees/{uuid}`).

---

### Page 6: Hire / Onboard Employee — Full 360° Record (`/employees/create`)

1. Click **Onboard Employee / Manager** on `/employees` to open `/employees/create`.
2. **Card 1 — Global Person Identity, Photo & Bio:**
    - Optionally link an existing person from **Link to Existing Person** for intercompany transfers/rehires, or enter **First Name**, **Last Name**, and **Preferred Name**.
    - Fill **Date of Birth**, **Gender**, **Marital Status**, **Blood Group**, **Work Email**, **Mobile Phone**, and **Gov ID (Encrypted)**.
    - Drop or select a **Profile Photograph** (`PNG`, `JPG`, `WebP`) in the photo dropzone (`photo`).
3. **Card 2 — Legal Entity Employment & Assignment:**
    - Select **Legal Entity**, enter **Employee Number** (or auto-generate), and select **Branch**, **Department**, **Job Position**, and **Employment Type**.
    - Set **Hire Date**, **Probation (Days)**, and optional **Reporting Manager** (creates active `assignment_managers` record for Manager Portal approval routing).
4. **Card 3 — Residential Address (Optional):**
    - Choose **Country**, enter **Postal / ZIP Code**, and enter **Street Address**.
5. **Card 4 — Emergency Contact & Dependent (Optional):**
    - Enter **Emergency Contact** name, **Relationship**, and **Emergency Phone**.
    - Enter **Dependent Name** and **Dependent Relation**.
6. **Card 5 — Resume / CV & Onboarding Documents (Encrypted Vault Upload):**
    - Use the pre-loaded slots (**Curriculum Vitae / Resume**, **National ID / Passport**) or click **Add Another Document** to attach additional files (`.pdf`, `.doc`, `.docx`, `.png`, `.jpg`, `.jpeg`).
    - For each slot, select **Document Category**, enter **Document Title**, optional **Document / ID Number**, and optional **Expiry Date**.
    - Files are encrypted/stored privately via `DocumentManagementService` with SHA-256 checksums and version `1`.
7. Click **Complete Full 360° Onboarding** (`POST /employees`) to create the record, provision the login account, and redirect to `/employees/{uuid}`.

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
2. **Real-Time Clock In / Clock Out:** Click **Clock In (UTC + Local)** or **Clock Out** (`POST /leave-attendance/clock`).
3. **Section 1 — Leave Requests & Team Calendar:**
    - Search and select **Employee** via `SearchableSelect`, choose **Leave Type**, **Start Date**, **End Date**, and click **Submit** (`POST /leave-attendance/requests`).
    - Working days are calculated automatically by excluding configured weekends and all applicable Company-Wide, Country/Legal Entity, and Branch-specific public holidays.
    - Filter leave requests by employee/type or status (`pending`, `approved`, `rejected`) and click **Approve** (`POST /leave-attendance/requests/{uuid}/decide`).
4. **Section 2 — Leave Quotas, Bulk Upload & Policies:**
    - **1. Configure Employee Leave (Single or Multi-Select):** Use `SearchableSelect` (`multiple`) to search and select one or multiple employees at once, enter **Leave Type**, **Year**, **Entitled Days**, and **Carried Forward**, and click **Save Quota** (`POST /leave-attendance/quotas/individual`).
    - **2. Bulk Upload Leave Quotas (CSV):** Download the CSV template (`GET /leave-attendance/quotas/template`) and upload multi-country leave balances (`POST /leave-attendance/quotas/bulk-import`).
    - **3. Country Policy Auto-Allocate:** Publish statutory policies and allocate days to every employee in a legal entity (`POST /leave-attendance/policies`).
    - Search the **Employee Leave Entitlements & Balances** ledger by employee or leave type.
5. **Section 3 — Paid Holidays (Company / Country / Branch):**
    - Select **Applicability Scope** (`Company-Wide`, `Country / Legal Entity Only`, or `Specific Branch Only`), **Legal Entity**, **Branch** (if branch-scoped), **Holiday Date**, **Holiday Name**, **Category**, and **Weekend Days**, then click **Save Paid Holiday** (`POST /leave-attendance/holidays`).
    - Use **1-Click Country Statutory Holiday Pack** (`POST /leave-attendance/holidays/preset-pack`) or **Bulk Upload Multi-Country Holidays CSV** (`GET /leave-attendance/holidays/template`, `POST /leave-attendance/holidays/bulk-import`).
    - Filter holidays by search query or scope pills (`All`, `Company-Wide`, `Country / Entity`, `Branch-Only`) and delete via `DELETE /leave-attendance/holidays/{id}`.
6. **Section 4 — Timesheets & Overtime:**
    - Search employee via `SearchableSelect` to submit weekly/monthly timesheets (`POST /leave-attendance/timesheets`) or overtime requests (`POST /leave-attendance/overtime`).
7. **Section 5 — Shifts, Rosters & Attendance Corrections:**
    - Create work shifts (`POST /leave-attendance/shifts`), search employee via `SearchableSelect` to assign shift rosters (`POST /leave-attendance/shift-assignments`), and submit attendance corrections (`POST /leave-attendance/corrections`).

---

### Page 9: Compensation & Payroll (`/payroll` & `/payroll/payslips/{uuid}`)

1. Open **Compensation & Payroll** from the sidebar (`/payroll`).
2. **Section 1 — Monthly Payslips (Generate, PDF & Email Dispatch):**
    - Generate statements for **All Registered Employees** or a **Single Selected Employee** (via `SearchableSelect`) with custom **Payment Month Label**, **Check / Pay Date**, **Rate Label**, **Hours Worked**, optional **Check No#**, **Total Pay Override**, and **Deductions**, with optional immediate SMTP PDF email dispatch (`POST /payroll/payslips/generate`).
    - Run **Bulk Monthly Payslip Email Dispatch** (`POST /payroll/payslips/bulk-email`) for any month label.
    - Search generated payslips by payslip number or employee, click **Preview** (`GET /payroll/payslips/{uuid}`, `PayslipShow.vue`), **Download PDF** (`GET /payroll/payslips/{uuid}/pdf`), or **Send Email** (`POST /payroll/payslips/{uuid}/email`).
3. **Section 2 — Payroll Runs, CSV Exports & Payment Batches:**
    - Select a legal entity and pay period, execute a statutory payroll run (`POST /payroll/runs`) powered by `MultiCountryStatutoryEngine`, finalize/publish (`POST /payroll/runs/{uuid}/approve`), export CSV registers (`GET /payroll/runs/{uuid}/export`), and review bank disbursement batches.
4. **Section 3 — Salary Packages & Revision History:**
    - Search employee via `SearchableSelect` to save salary revisions (`POST /payroll/compensations`) and search compensation history.
5. **Section 4 — Recurring Allowances, Deductions & Bonuses (Multi-Select):**
    - Use `SearchableSelect` (`multiple`) to attach recurring allowances/deductions (`POST /payroll/components`) or ad-hoc bonuses/incentives (`POST /payroll/adjustments`) to one or multiple employees simultaneously.

---

### Page 10: Recruitment & Lifecycle (`/recruitment`)

1. Open **Recruitment & Lifecycle** from the sidebar (`/recruitment`).
2. **Section 1 — Job Requisitions & Openings:** Search job positions via `SearchableSelect`, publish openings (`POST /recruitment/openings`), search requisitions, or delete closed openings (`DELETE /recruitment/openings/{id}`).
3. **Section 2 — Candidate Pipeline & CV Vault:** Select job opening via `SearchableSelect`, add candidate applications (`POST /recruitment/applications`), search pipeline applications, advance stages (`POST /recruitment/applications/{uuid}/stage`), and upload/download candidate CVs (`POST|GET /recruitment/candidates/{candidateId}/cv`).
4. **Section 3 — Offer Letters (4-Page PDF + E-Sign), Interviews & Offers (`OfferLetterGeneratorSection.vue`):**
    - Generate 4-page Offer Letters with live candidate E-Signature links, CC/BCC recipients, and custom attachments, download PDFs, and send via SMTP.
    - Select candidates via `SearchableSelect` to schedule interview rounds (`POST /recruitment/interviews`) or extend pipeline job offers (`POST /recruitment/offers`), and click **Accept & Hire** (`POST /recruitment/offers/{offerUuid}/hire`) to convert candidates directly into active employees.
5. **Section 4 — Onboarding Checklists & IT Assets:** Search employee via `SearchableSelect` to assign IT equipment/assets (`POST /recruitment/equipment`) and mark onboarding tasks complete (`POST /recruitment/onboarding-tasks/{taskAssignmentId}/complete`).
6. **Section 5 — Resignations, Terminations & Settlements:**
    - Search employee via `SearchableSelect` to submit/accept resignations (`POST /recruitment/resignations`, `POST /recruitment/resignations/{uuid}/accept`) or initiate terminations (`POST /recruitment/terminations`).
    - Sign off departmental exit clearances (`POST /recruitment/exit-clearances/{clearanceId}/clear`) and calculate full & final settlements (`POST /recruitment/offboardings/{offboardingUuid}/settlement`).

---

### Page 11: Performance, Training & Expenses (`/talent-expenses`)

1. Open **Performance, Training & Expenses** from the sidebar (`/talent-expenses`).
2. **Section 1 — Training Courses & Enrolments:**
    - Publish new training courses & sessions (`POST /talent-expenses/courses`), edit/delete courses (`PATCH|DELETE /talent-expenses/courses/{id}`), and use `SearchableSelect` (`multiple`) to enroll one or multiple employees into a session simultaneously (`POST /talent-expenses/enrollments`).
3. **Section 2 — Certifications & Skills Matrix:**
    - Search employee via `SearchableSelect` to log/delete compliance certifications (`POST|DELETE /talent-expenses/certifications`) and verified skills proficiency levels 1–5 (`POST|DELETE /talent-expenses/skills`).
4. **Section 3 — Appraisal Cycles & Ratings:**
    - Launch review cycles (`POST /talent-expenses/review-cycles`) and submit self/manager appraisal ratings (`POST /talent-expenses/reviews/{uuid}/rate`).
5. **Section 4 — KPIs, PIPs & Development Plans:**
    - Search employee via `SearchableSelect` to assign/delete KPI goals (`POST|DELETE /talent-expenses/goals`), Performance Improvement Plans (`POST|DELETE /talent-expenses/pips`), and career development plans (`POST|DELETE /talent-expenses/development-plans`).
6. **Section 5 — Expense Claims & Reimbursements:**
    - Search employee via `SearchableSelect` to submit expense claims with receipt uploads (`POST /talent-expenses/claims`), search claims, and execute two-tier approval (`POST /talent-expenses/claims/{uuid}/manager-approve` followed by `POST /talent-expenses/claims/{uuid}/approve`).

---

### Page 12: Reports & Analytics (`/reports`)

1. Open **Reports & Analytics** from the sidebar (`/reports`).
2. **Saved Report Templates:** Create custom report column templates (`POST /reports/templates`) or delete existing templates (`DELETE /reports/templates/{id}`).
3. **CSV & Excel Exports:** Export filtered datasets across employees, attendance, leave, payroll, and expenses as CSV (`GET /reports/export/{dataset}`) or formatted Excel `.xlsx` workbooks (`GET /reports/export-excel/{dataset}`).

---

### Page 13: Users, Roles & Entity Scopes (`/administration/users`)

1. Open **Users, Roles & Entity Scopes** from the sidebar (`/administration/users`).
2. **User Provisioning & Searchable Profile Linking:**
    - Use `SearchableSelect` to search and link an existing Employee or Manager profile (auto-filling full name, work email, timezone, and country entity scope) or leave blank for a standalone Admin operator (`POST /administration/users`).
    - Configure **Allowed Sign-In Method** (`Password + Google / Microsoft SSO`, `Password Only`, or `Google / Microsoft SSO Only`), **Role Permission**, **Access Scope** (`Global Scope` or `Country Entity`), and **Timezone**.
3. **Search, Filter & Inline User Management:**
    - Search the paginated user directory by **Name, Email, or Employee #**, and filter by **Role** or **Status** (`Active` / `Disabled`).
    - Click **Access** (`PATCH /administration/users/{userId}/access`) to update role, entity scope, or sign-in policy inline; click **Password** (`PATCH /administration/users/{userId}/password`) to reset passwords; or click **Disable / Enable** (`POST /administration/users/{userId}/toggle`).
4. **Role Permission Matrix (RBAC):**
    - Click **+ Create New Role** (`POST /administration/roles`), switch between role tabs showing assigned permission counts, filter permissions by name/code/module, toggle checkboxes, and click **Save Permissions** (`POST /administration/roles/{roleId}/permissions`).

---

### Page 14: Workflows, Delegations & Fields (`/administration/config`)

1. Open **Workflows, Delegations & Fields** from the sidebar (`/administration/config`).
2. **Dynamic Approval Workflows:**
    - Publish multi-step approval workflows (`POST /administration/workflows`), search workflows, toggle active status (`PATCH /administration/workflows/{id}`), delete workflows (`DELETE /administration/workflows/{id}`), and select workflows via `SearchableSelect` to append conditional sequential steps (`POST /administration/workflows/versions/{workflowVersionId}/steps`).
3. **Out-of-Office Delegations:**
    - Search and select delegatee user via `SearchableSelect` and activate date-bounded approval delegations (`POST /administration/delegations`, `DELETE /administration/delegations/{id}`).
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
    - **5. Forms & Certificates (`?tab=forms` — `FormsAndCertificatesTab.vue`):**
        - Customize the **Payslip Statement PDF & Email Template** and the **4-Page Offer Letter PDF & E-Signature Template** (`OfferLetterTemplateForm.vue` + live `OfferLetterPreviewPane.vue`) with organization-prefixed document numbers.
    - **6. Outgoing SMTP & Corporate Signature (`?tab=smtp` — `POST /administration/settings/smtp` & `/smtp/test`):**
        - Configure SMTP host, port, encryption (`tls`, `ssl`, `none`), username, encrypted password, sender email/name, and the global corporate email signature block with live preview and **Send Real Test Email**.
    - **7. Google & Microsoft SSO (`?tab=sso` — `POST|DELETE /administration/settings/sso`):**
        - Configure OAuth2 / OIDC providers (`Google Workspace`, `Microsoft Entra ID`, `Okta OIDC`) with Client ID, encrypted Client Secret, and Tenant/Issuer URL.
    - **8. API Keys & RBAC + Webhooks & Backup (`?tab=api` & `?tab=backup`):**
        - **REST API v1 & Webhooks (`POST /administration/settings/api-clients`):** Generate API tokens with **External System Presets** (`Universal`, `ERP & Accounting`, `Mobile App`, `POS Terminal`, `Inventory / WMS`), **RBAC Role**, **Rate Limit (Req/Min)**, **Allowed Legal Entities**, **Granular Permission Scopes**, **Outbound Webhook URL & Events** (`HMAC-SHA256` signed), **IP Allowlist**, and **Expiry Date**. Test webhooks via **Ping** (`POST .../test-webhook`), **Pause/Enable** (`POST .../toggle`), **Revoke** (`DELETE ...`), and export **API Request Telemetry** CSV (`GET /administration/settings/api-logs/export`).
        - **Backup & Recovery (`POST|GET|DELETE /administration/settings/backups`):** Create verified SHA-256 JSON snapshots (`POST /administration/settings/backups`), download archives (`GET .../download`), restore from stored or uploaded `.json` snapshots (`POST .../restore`, `POST .../upload-restore`), and configure automated backup frequency (`hourly`, `daily`, `weekly`), UTC hour, and retention days (`POST .../schedule`).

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
