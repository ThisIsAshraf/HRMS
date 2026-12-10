# Complete Employee Self-Service (ESS) Guide

## 1. Role & Portal Overview

As an **Employee**, you use the HRMS primarily through **My ESS** (`Employee Self-Service Portal`) to check announcements, clock attendance in/out, request leave, check leave balances and holidays, view payslips, submit expense claims and goals, inspect your profile and uploaded documents, track approvals, and manage two-factor authentication.

- **Portal Switcher:** Click **My ESS** in the sidebar to stay in the self-service experience (`My Self-Service Hub`, `Leave & Attendance`, `Payslips & Compensation`, `Goals & Expense Claims`, `My Approvals & Alerts`, `Two-Factor Security`).
- **Top Header & Sidebar Footer:** Shows your active portal, timezone/prefix info, **MFA Active / MFA Off** badge, and **Sign Out** (`POST /logout`).

---

## 2. Complete Page-by-Page Step-by-Step Guide

### Page 1: My Self-Service Hub (`/ess`)

1. Sign in with your employee credentials and select **My ESS** (or go to `/ess`).
2. Read any ESS banner notices at the top of the page and review your personal self-service cards and quick actions.

### Page 2: Command Dashboard (`/dashboard`)

1. If accessible on your role, open **Command Dashboard** (`/dashboard`) to view summary information available to your account.

### Page 3: Leave, Attendance, Shifts & Multi-Country Holidays (`/leave-attendance`)

1. Open **Leave & Attendance** from the sidebar (`/leave-attendance`).
2. **Clock In / Clock Out:**
    - Click **Clock In (UTC + Local)** when starting work and **Clock Out** when finishing work (`POST /leave-attendance/clock`).
3. **Leave Requests & Team Calendar (`leave_requests`):**
    - Choose your **Leave Type**, **Start Date**, and **End Date**, then click **Submit Leave** (`POST /leave-attendance/requests`).
    - Billable working days automatically skip weekends and applicable Company-Wide, Country/Entity, and Branch-specific paid holidays.
    - Track your leave request status (`pending`, `approved`, `rejected`) and view approved team availability.
4. **Leave Quotas & Balances (`balances`):**
    - Check your leave entitlements table (`Entitled`, `Carry-Fwd`, `Used`, `Encashed`, `Available`) for the active leave year.
5. **Paid Holidays & Weekends (`holidays`):**
    - Filter holidays using **All**, **Company-Wide**, **Country / Entity**, or **Branch-Only** to check upcoming paid holidays and weekend days.
6. **Timesheets & Overtime (`timesheets`):**
    - Submit timesheets (`POST /leave-attendance/timesheets`) with period dates, regular hours, and overtime hours, or submit an overtime request (`POST /leave-attendance/overtime`) when applicable.
7. **Shifts, Rosters & Attendance Corrections (`shifts`):**
    - View your assigned shift details and submit an **Attendance Correction** (`POST /leave-attendance/corrections`) with your reason and requested clock-in/out times if an attendance punch needs correction.

### Page 4: Payslips & Compensation (`/payroll`)

1. Open **Payslips & Compensation** from the sidebar (`/payroll`).
2. Review your compensation information and published payslips.

### Page 5: Goals & Expense Claims (`/talent-expenses`)

1. Open **Goals & Expense Claims** from the sidebar (`/talent-expenses`).
2. Review your performance goals/KPIs or training records.
3. Submit expense claims for reimbursable work expenses and track approval or reimbursement status.

### Page 6: My Approvals & Alerts (`/approvals`)

1. Open **My Approvals & Alerts** from the sidebar or top header (`/approvals`).
2. Check workflow items, pending leave/expense records visible to you, and **In-App Notifications** for status updates.

### Page 7: Employee Directory & Profile / Documents (`/employees` & `/employees/{uuid}`)

1. If your role permits viewing `/employees` or your 360° profile `/employees/{uuid}`:
    - Use search and row pagination (`10`, `15`, `25`, `50`, `100` rows) on `/employees` to locate your record.
    - Click **`X Docs`** (`/employees/{uuid}?tab=documents`) or **360° View / Edit** (`/employees/{uuid}`) to inspect your profile details, employment/assignment history, contracts, and uploaded documents (such as Resume/CV, ID/Passport, or certificates) and expiry dates.

### Page 8: Organization, Recruitment, Reports & Administration Pages (`/organization`, `/recruitment`, `/reports`, `/administration/*`)

1. Standard employee roles do not have administrative permissions for `/organization`, `/recruitment`, `/reports`, `/administration/users`, `/administration/config`, `/administration/settings`, or `/administration/audit`; attempting to access restricted pages without permission is blocked by authorization checks.

### Page 9: Two-Factor Security (`/auth/mfa/setup`) & Sign Out (`POST /logout`)

1. Open **Two-Factor Security** (`/auth/mfa/setup`) to set up or manage TOTP Multi-Factor Authentication (MFA) on your account.
2. Click **Sign Out** in the sidebar footer (`POST /logout`) when finished.
