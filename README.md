# Sellbees Portal

**Employee Attendance, HR & Payroll.** A Laravel 13 monolith for office-network-verified attendance, employee management, leave,
a configurable application/approval workflow, payroll with PDF payslips, notices,
notifications, reports and audit logs. Mobile-first employee portal, responsive admin.

> Status: feature-complete for local evaluation. See **Known limitations** and
> `docs/IMPLEMENTATION_PROGRESS.md` before any production use. Automated tests pass on
> SQLite; MySQL compatibility has **not** been verified by running the suite against MySQL.

---

## 1. Overview

| Area | Highlights |
|---|---|
| Attendance | Sign in/out only from an authorized office public IP (IPv4/IPv6, CIDR); server timestamps; overnight shifts; lateness/grace, early departure, overtime eligibility; corrections with preserved originals; remote/field exceptions |
| Employees | Auto employee IDs, profiles, private documents, transfers/promotions/status history, salary revisions, ID card |
| Leave | Configurable types, balances with carry-forward/expiry, holiday/weekend-aware day counting, half days, cancellation requests |
| Applications | 17 default types + custom types with structured fields; multi-step approval (department manager → role → final role); timeline, comments, attachments; confidential grievances |
| Payroll | Effective-dated structures, proration, unpaid leave/absence/late deductions, approved overtime, advances/loans, adjustments with reasons, immutable approved snapshots, partial payments, PDF payslips |
| Platform | Database RBAC (multi-role), department-scoped access, DB notifications with polling, 19 reports (CSV/PDF/print), audit trail, light/dark theme |

Tech: Laravel 13, PHP 8.3+ (developed on 8.5), Blade, Tailwind CSS 4, Alpine.js, Vite,
`barryvdh/laravel-dompdf`, Pest. No Redis, WebSockets, SPA or mandatory queue worker.

## 2. Requirements

- PHP 8.3+ with `pdo_mysql` (or `pdo_sqlite`), `mbstring`, `bcmath`, `intl`, `gd`, `dom`, `zip`
- Composer 2, Node.js 20+ and npm
- MySQL 8 (production target) or SQLite (development/testing)

## 3. Local installation

```bash
git clone <repo> hr && cd hr
composer install
cp .env.example .env
php artisan key:generate

# SQLite (quick start)
touch database/database.sqlite
# …or set DB_CONNECTION=mysql and DB_* in .env

php artisan migrate --seed          # roles, permissions, settings, leave/application types, components, default shift
php artisan storage:link            # public company logo only; all private files stay in storage/app/private
npm install && npm run build        # or: npm run dev
php artisan app:create-super-admin  # first admin (see §6)
php artisan serve
```

Optional demo data (local only, refuses to run in production):

```bash
DEMO_PASSWORD='ChooseOne123' php artisan db:seed --class=DemoSeeder
# accounts: admin@demo.test, hr@demo.test, accounts@demo.test, manager@demo.test, employee@demo.test
```

The demo office authorizes `127.0.0.1` and `::1` so attendance works on localhost. Remove
those networks before using the database for anything real.

## 4. Environment configuration

Key settings in `.env` (see `.env.example`):

| Variable | Purpose |
|---|---|
| *(timezone)* | The app clock is UTC (`config/app.php`; keep it). The **company** timezone (default `Asia/Dhaka`) is configured in Settings and used for work dates and display. |
| `DB_*` | MySQL in production. |
| `SESSION_DRIVER=database` | Required for instant session termination when an account is deactivated. |
| `SESSION_SECURE_COOKIE=true` | Set when served over HTTPS. |
| `TRUSTED_PROXIES` | See §8. Empty by default (forwarded headers ignored). |
| `HR_UPLOAD_MAX_KB` | Upload limit for documents/attachments (default 5120). |
| `QUEUE_CONNECTION=sync` | Notifications are sent synchronously; no worker needed. |

Business rules (currency BDT, date format DD-MM-YYYY, office hours, grace, weekly holidays,
attendance windows, payroll proration, deduction policies, ID prefix, etc.) live in the
database and are edited in **Configuration → Settings**. Defaults come from `config/hr.php`.

## 5. Database setup, migrations and seeding

```bash
php artisan migrate            # create schema
php artisan db:seed            # idempotent production-safe defaults (no users/employees/payroll/networks)
php artisan migrate:fresh --seed   # rebuild (destroys data — local only)
```

Monetary columns are **integer minor units** (paisa); percentages are **basis points**.
Historical data is protected by restrict-on-delete foreign keys and application rules.

## 6. Initial Super Admin

```bash
php artisan app:create-super-admin                       # prompts for name, email, password
php artisan app:create-super-admin --name="Owner" --email=owner@company.com --generate
```

`--generate` (or non-interactive runs) prints a one-time temporary password and forces a
change at first login. No password is hardcoded anywhere.

Then, as Super Admin: Settings → Offices & Networks → Departments → Designations → Shifts →
Holidays → Leave Types → Employees (each new employee gets a temporary password, shown once).

## 7. Office IP configuration

1. **Configuration → Offices & Networks**, open the office.
2. While physically connected to that office network, click **Use Current Public IP**. The
   page shows the IP the *server* sees; confirm, name it and save.
3. Alternatively enter a single IP (`203.0.113.10`) or a range (`203.0.113.0/28`,
   `2001:db8:abcd::/48`). Ranges broader than /8 (IPv4) or /16 (IPv6) are rejected.
4. Add several networks per office (backup ISP, IPv6). Deactivate instead of deleting when an
   ISP changes temporarily. Every change is audited (shown on the office page).

Attendance **fails closed**: no office, inactive office or no active network ⇒ “Unable to
Verify Network” and sign-in is blocked. All other portal features keep working anywhere.

### What IP verification does and does not prove

- It proves the request reached the server **from an authorized public IP address**.
- It does **not** prove physical presence and **cannot** read the Wi-Fi name (SSID) or the
  local router IP — a cloud-hosted app only sees the public egress IP.
- **Shared IPs / CGNAT:** many ISPs (especially mobile carriers) put many customers behind one
  public IP. Authorizing such an IP lets anyone on that carrier sign in. Use a static business
  IP where possible.
- **VPNs:** an employee tunnelling through a VPN that egresses from the office would appear
  authorized; employees in the office using a personal VPN will appear unauthorized.
- **Dynamic IPs:** if the ISP changes the office IP, attendance stops until an admin updates
  it (Use Current Public IP). Watch the attempt log for spikes of `network_unauthorized`.
- **Reverse proxies:** see §8; misconfiguration can make every request look like the proxy IP.
- **Office routing:** split tunnels or multiple uplinks may need multiple networks.

## 8. Trusted proxy configuration

`$request->ip()` is the only IP source. Client-supplied IP fields are never read.

- **Direct access (default):** leave `TRUSTED_PROXIES` empty. `X-Forwarded-For` is ignored,
  so spoofed headers have no effect (covered by tests).
- **Behind Nginx/Apache on the same host, a load balancer or Cloudflare:** set
  `TRUSTED_PROXIES` to the proxy's IPs/CIDRs (e.g. `127.0.0.1` or your LB subnet; for
  Cloudflare, its published ranges). Only then is the forwarded client IP used.
- Verify with **Use Current Public IP**: if it shows a private address (10.x, 172.16–31.x,
  192.168.x, 127.0.0.1) in production, the proxy is not trusted correctly.
- Avoid `*` unless all traffic is guaranteed to pass through your proxy.

## 9. Attendance rules

- One session per employee per work date (DB unique constraint + row lock + cache lock).
- Work date/shift resolved at sign-in; overnight shifts (end ≤ start) belong to their start
  date, including late sign-ins after midnight.
- Sign-in window: from `early_sign_in_minutes` before shift start until shift end.
- Late = sign-in **strictly after** start + grace; late minutes counted from shift start.
- On sign-out: worked minutes (optionally minus break), early departure, overtime
  **eligibility** (worked > expected + threshold). Payable overtime only after an approved
  Overtime application (capped at eligible minutes).
- Status: Present/Late; worked < full-day minimum ⇒ Half Day (or Absent below the half-day
  threshold if configured); holiday/weekly-off work counts entirely as overtime-eligible.
- Missing sign-out after `sign_out_window_hours` ⇒ **Incomplete**; no sign-out time is ever
  invented. The employee requests a correction.
- Absence is recorded only after shift end + `absence_cutoff_minutes` (scheduler).
- Approved leave overrides absence; overriding recorded presence is optional.
- Corrections/manual adjustments keep original values on the correction record and audit log;
  attendance inside an approved payroll period is locked.

## 10. Shift configuration

Shift fields: start/end, grace, expected minutes, break, full-day minimum, half-day threshold,
overtime threshold, weekly off days, overnight flag. Resolution order per date:
temporary employee assignment → employee assignment → department assignment → default shift.
Assignments are effective-dated and kept as history. Each attendance stores a **snapshot** of
the shift rules used, so editing a shift never rewrites history.

## 11. Payroll workflow

1. **Payroll → New Period** (month) — `Draft`.
2. **Calculate** (all eligible employees or selected departments) — `Calculated`. Uses the
   salary structure effective at period end, employment-window proration, attendance summary,
   approved leave, approved overtime, advance installments, and current rules (snapshotted).
3. Review, add **adjustments** (mandatory reason, audited), recalculate as needed.
4. **Submit for review** — `Under Review`.
5. **Approve** by someone other than the preparer (configurable) — `Approved`; figures lock,
   advance recoveries are recorded.
6. **Record payments** (cash/bank/MFS/other; partial if allowed; overpayment and duplicate
   transaction references are rejected) — period becomes `Paid` when fully paid.
7. **Publish payslips** — employees are notified and can view/print/download PDFs.
8. **Close** the period.

Corrections after approval: **Reopen** (reason required) is allowed only before any payment
or publication; otherwise use an adjustment in a later period. Approving a promotion or
increment application never changes salary — record a salary revision on the employee.

Formulas: Gross = Σ earnings; Net = Gross − Σ deductions. Daily rate = monthly base ÷ basis
days (calendar / working / fixed 30). Overtime = basic ÷ (basis days × standard hours) × rate%.
All arithmetic is integer with half-up rounding. **No tax rate or labour-law rule is
assumed**; configure Tax and other deductions as salary components per employee.

## 12. Application approval workflow

- Each type defines: optional department-manager step → approver role → optional final role.
  The flow is snapshotted per application; changing a type never affects existing ones.
- A department-manager step with no manager assigned is skipped and recorded.
- Approvers need the type's permission (`leave.approve`, `attendance.approve` or
  `applications.approve`), access to the employee's department and, for confidential types,
  `applications.view_confidential`. Nobody can act on their own application.
- Statuses: Submitted → Under Review → Pending Approval → Approved/Rejected (reason required)
  / Returned for Revision (resubmission starts a new cycle) / Cancelled / Completed.
- Handlers on final approval: Leave (balance + attendance), Attendance Correction, Remote
  Work / Outside Duty (attendance exception), Overtime (payable minutes), Salary Advance.
  Promotion/Increment/Shift Change/Resignation require a separate execution on the employee
  profile, which then completes the application.

## 13. Scheduler requirements

Add one cron entry on the server (not configured by this project):

```cron
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

| Command | Schedule | Purpose |
|---|---|---|
| `attendance:reconcile` | hourly | Absence/holiday/leave rows after the cutoff |
| `attendance:flag-missing-sign-outs` | hourly | Mark open sessions past the window Incomplete |
| `attendance:send-reminders` | every 15 min | Optional sign-in reminders (off by default) |
| `attendance:prune-attempts` | daily 02:30 | Privacy retention of attempt logs |
| `leave:allocate` | daily 00:15 | Yearly balances, carry-forward, expiry |
| `holidays:notify-upcoming` | daily 09:00 | Holiday notifications (once each) |
| `notices:process` | every 5 min | Notify scheduled notices, expire old ones |

All commands are idempotent and can be run manually. Nothing auto-approves.

## 14. Testing

```bash
php artisan test --compact            # full suite (SQLite in-memory, see phpunit.xml)
php artisan test --compact --filter=Attendance
vendor/bin/pint --format agent        # code style
```

To run against MySQL, create an empty test database and run
`DB_CONNECTION=mysql DB_DATABASE=hr_test DB_USERNAME=… DB_PASSWORD=… php artisan test`.
This has not been executed during development (no MySQL credentials were available).

## 15. Security considerations

- Session auth with login rate limiting, session regeneration, CSRF on every form/AJAX call,
  bcrypt hashing, password policy, forced change of temporary passwords, immediate session
  termination on deactivation, no public registration.
- RBAC via Gate abilities + policies on every record (department scoping, ownership); IDOR
  covered by tests. Frontend permission checks are cosmetic only.
- Private files on the `local` disk (`storage/app/private`) served only through authorized
  routes; type/size validation on uploads.
- Bank account and wallet numbers encrypted at rest (`APP_KEY` — back it up; losing it makes
  them unreadable) and masked in the UI and audit log.
- Output escaped by Blade; CSV exports neutralise formula injection; security headers set.
- Mass assignment restricted via `#[Fillable]`; strict model mode in non-production.
- Audit log is append-only (model-level guards, no edit/delete routes). Passwords and secrets
  are never logged.

### Privacy and retention

Only what attendance needs is stored: server-detected IP, matched network, timestamps.
No location tracking, camera, device fingerprinting or Wi-Fi scanning. Attempt logs are
pruned after `attendance.attempt_retention_days` (default 180). Employee documents and
payslips are private. Define a retention policy for audit logs and former employees' records
that matches local law; the system does not delete them automatically.

## 16. Shared hosting compatibility

- Works on shared hosting with PHP 8.3+, MySQL and cron: point the web root to `public/`,
  run `npm run build` locally and upload `public/build`, run migrations via SSH or a one-off
  command, and add the cron entry above.
- No queue worker, Redis or WebSockets are required (notifications are synchronous; the bell
  polls every 60 s).
- If the host cannot symlink, copy the logo manually or skip `storage:link` (only the logo is
  public).
- Shared hosts often sit behind a proxy/CDN — configure `TRUSTED_PROXIES` (§8) and verify
  with **Use Current Public IP**.

## 17. Known limitations

- MySQL compatibility not verified by executing the suite (developed and tested on SQLite).
- Payroll uses the salary structure effective at period end; mid-month revisions are not
  split pro rata within a month.
- Leave spanning two calendar years is charged entirely to the start year's balance; yearly
  allocation grants the full entitlement (no joining-date proration).
- Excel export is CSV (UTF-8 with BOM, opens in Excel); no native `.xlsx`.
- Real-time updates use polling, not WebSockets. Email notifications are not sent (in-app only).
- UI strings are translation-ready (`__()`), with a partial Bangla sample in `lang/bn.json`;
  a full Bangla translation and locale switcher are not included.
- Browser-level (JS) behaviour was not exercised by an automated browser; it was checked via
  server-rendered page tests and HTTP smoke tests only.
- IP verification limits described in §7 apply.
# sEp
