# Implementation progress

Last updated: 2026-12-02. Legend: ✅ done & covered by automated tests · ☑️ done, verified by
page-render/HTTP smoke tests only · ⚠️ limitation / not verified.

## Phase 1 — Foundation
- ✅ Repository inspection: fresh Laravel 13.45 skeleton, PHP 8.5, SQLite, Tailwind 4, Pest 5
- ✅ Session auth: login, logout, remember me, rate limiting, session regeneration, reset password, change password
- ✅ First-login forced password change; deactivation ends sessions immediately; no registration
- ✅ Database RBAC: 5 default roles, 39 permissions, multi-role users, department-scoped managers
- ✅ Database-backed company settings with audited changes (`config/hr.php` defaults)
- ☑️ Layout: sidebar, top bar, dark/light theme (persisted), toasts, confirm modal, skeletons, AJAX forms/tables

## Phase 2 — Employees & organisation
- ✅ Employees: auto IDs (locked sequence), profile, accounts with temporary password, history, private documents, deletion guard
- ✅ Transfers / promotions / status changes with effective-dated history; resignation deactivates login
- ✅ Encrypted, masked bank details; sensitive data permission
- ☑️ Departments (with managers), designations, offices, ID card
- ✅ Office networks: IPv4/IPv6/CIDR validation & normalisation, Use Current Public IP, audit history
- ✅ Shifts with effective-dated employee/department/temporary assignments; holiday calendar

## Phase 3 — Attendance
- ✅ Server-side IP verification, fail-closed, spoofing-resistant, trusted proxy support
- ✅ Sign in/out with transactions, row lock, cache lock, unique constraint; attempt log
- ✅ Late/grace boundaries, early departure, half day, overtime eligibility, overnight shifts
- ✅ Missing sign-out → Incomplete (no invented times); absence reconciliation after cutoff
- ✅ Remote work / outside duty exceptions (approved & audited)
- ✅ Corrections (employee request + HR manual adjustment) preserving originals; payroll lock
- ✅ Attendance reports (daily, monthly, employee, department, late, absence, missing sign-out, overtime, corrections)

## Phase 4 — Leave & applications
- ✅ Leave types/policies, balances, carry-forward & expiry (idempotent), adjustments
- ✅ Holiday/weekend-aware day counting, half days, overlap prevention, notice/document rules
- ✅ Approval/rejection via shared workflow, cancellation requests restoring balance
- ✅ 17 default application types; custom types with text/textarea/number/date/dropdown/file fields
- ✅ Multi-step approval, manager-step skipping, return/resubmit cycles, timeline, comments, attachments
- ✅ Self-approval prevention, confidential grievances, execution step for promotions/increments
- ☑️ Leave calendar

## Phase 5 — Payroll
- ✅ Salary components (fixed/percentage, recurring/one-time, prorated) and effective-dated structures
- ✅ Calculation: proration (calendar/working/30-day), unpaid leave, absence, late (optional), approved overtime, advances
- ✅ Integer minor-unit money; adjustments with reasons; duplicate prevention
- ✅ Lifecycle with separation of duties, immutable approved snapshot, reopen guard
- ✅ Payments: partial (policy), overpayment & duplicate reference prevention, auto Paid status
- ✅ Payslips: publish, owner-only access, PDF download, print view

## Phase 6 — Portal, dashboards, notices, notifications, reports
- ☑️ Employee dashboard with live clock & attendance card; admin dashboard with real-data SVG charts
- ✅ Notices with targeting, scheduling, expiry, one-time notifications
- ✅ DB notifications: bell, counter, polling, mark read / all
- ✅ 19 reports with filters; CSV (formula-safe) & PDF exports; print layout; permission/department scoping

## Phase 7 — Quality
- ✅ 154 automated tests (767 assertions) (unit + feature, incl. page rendering of every screen)
- ✅ Security review items listed in README §15; Pint formatting
- ☑️ HTTP smoke test via `artisan serve` + curl (login, CSRF, sign in/out, admin pages, headers)
- ⚠️ MySQL not executed (no credentials available); browser JS not exercised by an automated browser

## Scheduled commands
`attendance:reconcile`, `attendance:flag-missing-sign-outs`, `attendance:send-reminders`,
`attendance:prune-attempts`, `leave:allocate`, `holidays:notify-upcoming`, `notices:process`,
plus `app:create-super-admin`.
