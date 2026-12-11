# Complete Employee Self-Service (ESS) Guide

## 1. Role, Scope & Portal Overview

As an **Employee**, you interact with the HRMS primarily through **My ESS** (`Employee Self-Service Portal`) to read company announcements, submit HR service requests, clock attendance in and out, apply for leave, verify leave balances and holidays, view and print itemized payslips, submit expense claims and performance goals, inspect your profile and uploaded documents, track approval notifications, and manage TOTP two-factor authentication.

- **Portal Switcher (`AppLayout.vue`):**
    - Click **My ESS** in the sidebar portal switcher to stay inside the focused self-service workspace (**My Self-Service Hub**, **Leave & Attendance**, **Payslips & Compensation**, **Goals & Expense Claims**, **My Approvals & Alerts**, and **Two-Factor Security**).
    - Your active portal mode is persisted across navigation via `sessionStorage` (`hrms_active_portal`) and activates automatically whenever you visit `/ess`.
- **Top Header & Sidebar Footer:**
    - Displays your active portal mode (`Employee Self-Service Portal`), shortcut to **Approvals Inbox** (`/approvals`), live readouts for **TZ** (active timezone) and **Prefix** (organization code prefix, e.g., `NSG`), your **MFA Active / MFA Off** security badge, and **Sign Out** (`POST /logout`).

---

## 2. Complete Page-by-Page Step-by-Step Guide

### Page 1: My Self-Service Hub (`/ess`)

1. Sign in with your employee credentials (`/login` — plus 6-digit TOTP authenticator verification at `/auth/mfa/challenge` if MFA is enabled on your account) and select **My ESS** (or open `/ess`).
2. **Global Banner & Company Announcements:**
    - Read any global top announcement banner (`ess_banner_text`) and active company or legal-entity notices (`ess_announcements`).
3. **Personal Employment & Quick Actions:**
    - Review your employment summary (employee number, legal entity, branch, department, position, work timezone) and use quick links to jump to leave, attendance, payslips, goals, or expense claims.
4. **Self-Service HR Requests & Contact Updates:**
    - Submit HR helpdesk, employment verification letter, or document requests (`POST /ess/requests`) and track resolution status.
    - Update your self-service personal contact details (`POST /ess/profile`).

---

### Page 2: Command Dashboard (`/dashboard`)

1. If your role permits viewing `/dashboard`, open **Command Dashboard** (`/dashboard`) to review summary cards and quick shortcuts scoped to your account.

---

### Page 3: Leave, Attendance, Shifts & Multi-Country Holidays (`/leave-attendance`)

1. Open **Leave & Attendance** from the sidebar (`/leave-attendance`).
2. **Real-Time Clock In / Clock Out:**
    - Click **Clock In (UTC + Local)** at the start of your shift and **Clock Out** when finishing work (`POST /leave-attendance/clock`). Punches are recorded in `UTC` and mapped to your assigned `work_timezone`.
3. **Leave Requests & Team Calendar (`leave_requests`):**
    - Select your **Leave Type**, **Start Date**, **End Date**, and **Day Portion** (`full_day`, `first_half`, `second_half`), enter an optional reason, and click **Submit Leave** (`POST /leave-attendance/requests`).
    - Billable working days are calculated automatically by excluding your entity's configured weekend days and all applicable **Company-Wide**, **Country / Legal Entity**, and **Branch-Specific** paid holidays.
    - Track your request status (`pending`, `approved`, `rejected`) and view approved team availability.
4. **Leave Quotas & Balances (`balances`):**
    - Check your current-year leave entitlements table (`Entitled`, `Carry-Fwd`, `Used`, `Encashed`, and `Available` days) across each leave type.
5. **Paid Holidays & Weekends (`holidays`):**
    - Review configured paid holidays and weekend schedules across **Company-Wide**, **Country / Entity**, and **Branch-Only** calendars.
6. **Timesheets & Overtime (`timesheets`):**
    - Submit work timesheets (`POST /leave-attendance/timesheets`) specifying `period_start_date`, `period_end_date`, `total_regular_hours`, and `total_overtime_hours`.
    - Submit overtime requests (`POST /leave-attendance/overtime`) with `overtime_date`, `requested_hours`, and reason when working approved extra hours.
7. **Shifts, Rosters & Attendance Corrections (`shifts`):**
    - View your assigned work shift start/end times and grace periods.
    - If a clock punch was missed or needs adjustment, submit an **Attendance Correction** (`POST /leave-attendance/corrections`) with `work_date`, `requested_clock_in_utc`, `requested_clock_out_utc`, and `reason`.

---

### Page 4: Payslips & Compensation (`/payroll` & `/payroll/payslips/{uuid}`)

1. Open **Payslips & Compensation** from the sidebar (`/payroll`).
2. Review your active compensation structure (basic salary, allowances, currency, and pay frequency) and published payroll runs for your legal entity.
3. Click any published payslip to open `/payroll/payslips/{uuid}` (`PayslipShow.vue`) to inspect itemized earnings, statutory deductions, and net pay, or print/save a copy.

---

### Page 5: Goals, Training & Expense Claims (`/talent-expenses`)

1. Open **Goals & Expense Claims** from the sidebar (`/talent-expenses`).
2. **Performance Goals, Reviews & Development:**
    - Review your assigned KPI goals (`performance_goals`), appraisal review cycles (`performance_reviews`), development plans, and verified skills matrix entries.
3. **Training & Certifications:**
    - View active training courses/sessions and inspect your recorded professional certifications and expiry dates (`employee_certifications`).
4. **Expense Claims & Reimbursements:**
    - Submit single- or multi-item expense claims (`POST /talent-expenses/claims`) with title, expense category, date, description, claimed amount, and supporting receipt attachment (`receipt`), and track approval and payroll reimbursement status (`submitted`, `manager_approved`, `approved`, `rejected`).

---

### Page 6: My Approvals & Alerts (`/approvals`)

1. Open **My Approvals & Alerts** from the sidebar or top header (`/approvals`).
2. Review any workflow approval instances, pending leave requests, or expense claims visible to your account, and check the **In-App Notifications** panel on the right column for status updates.

---

### Page 7: Employee Directory & 360° Profile / Documents (`/employees` & `/employees/{uuid}`)

1. If your role includes `employee.view` access to `/employees` or your 360° profile `/employees/{uuid}`:
    - Use search and row pagination (`10`, `15`, `25`, `50`, `100` rows) on `/employees` to locate your record.
    - Click **`X Docs`** (`/employees/{uuid}?tab=documents`) or **360° View / Edit** (`/employees/{uuid}`) to inspect your personal details, assignment history, reporting managers, contracts, bank account details (masked for privacy), and uploaded documents (Resume/CV, National ID/Passport, certificates) along with document verification status and expiry dates.

---

### Page 8: Restricted Administrative & Management Pages (`/organization`, `/recruitment`, `/reports`, `/administration/*`)

1. Standard employee roles do not hold administrative permissions for `/organization`, `/recruitment`, `/reports`, `/administration/users`, `/administration/config`, `/administration/settings`, or `/administration/audit`.
2. Attempting to navigate directly to unauthorized administrative routes is blocked automatically by `ScopeAuthorizationService` and logged in `security_events`.

---

### Page 9: Two-Factor Security (`/auth/mfa/setup`) & Sign Out (`POST /logout`)

1. Open **Two-Factor Security** (`/auth/mfa/setup`) from the sidebar to enroll or manage TOTP Multi-Factor Authentication (MFA):
    - Scan the generated QR code using Google Authenticator, Microsoft Authenticator, or 1Password, enter the 6-digit verification code, and confirm setup so your sidebar badge updates to **MFA Active**.
2. Click **Sign Out** in the sidebar footer (`POST /logout`) when finished to terminate your session cleanly.
