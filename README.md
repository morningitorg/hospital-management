# Hospital & Diagnostic Center Management — Full Database Version
# হাসপাতাল ও ডায়াগনস্টিক সেন্টার ম্যানেজমেন্ট

Live: https://hospital.morningit.org/ · Repo: https://github.com/morningitorg/hospital-management

Manual code only — **no WordPress, no CMS, no CDN, no build step.**
Frontend: HTML/CSS/JS. Backend: plain **PHP + MySQL (PDO prepared statements)**,
VS Code editable, upload the folder as-is to Hostinger.

> GitHub Pages can only show the frontend shell; PHP/MySQL runs on Hostinger
> (hospital.morningit.org). On GitHub Pages the login screen will show
> "Database/API not ready" — that is expected.

## Deploy on Hostinger (exact steps)

1. hPanel → **Databases → MySQL Databases** → create a database + user,
   e.g. database `uXXXX_hospital`, user `uXXXX_hospital`, strong password.
   Add the user to the database with **All Privileges**.
2. Upload this whole folder to `public_html/hospital/` (subdomain root),
   extract zip there. Do NOT upload `config/config.php` from git/zip —
   it is excluded on purpose.
3. In File Manager, copy `config/config.example.php` → `config/config.php`
   and fill: `db_name`, `db_user`, `db_pass`, a long random `install_key`,
   and OAuth keys if used (below).
4. Open `https://hospital.morningit.org/install.php?key=YOUR_INSTALL_KEY`
   once. It creates all tables and seeds demo users/tests/patients.
5. **Delete `install.php`** (or rename it) immediately after success.
6. Open https://hospital.morningit.org/ and login `admin / admin123`,
   then change demo passwords (Admin → users) before real use.

Values the deployer must create in hPanel: **DB name, DB user, DB password**
(step 1) — put them only in server `config/config.php`, never in GitHub.

## Google / Facebook login (real OAuth)

Code is complete (`api/oauth.php`); only provider app keys are needed.

**Google:** console.cloud.google.com → create project → APIs & Services →
OAuth consent screen (External, app name, support email) → Credentials →
Create OAuth client ID → Web application → Authorized redirect URI exactly:
`https://hospital.morningit.org/api/oauth.php?provider=google`
Copy Client ID + Secret into `config/config.php`
(`google_client_id`, `google_client_secret`).

**Facebook:** developers.facebook.com → Create App (Consumer) → add
**Facebook Login** product → Settings → Valid OAuth Redirect URIs exactly:
`https://hospital.morningit.org/api/oauth.php?provider=facebook`
Copy App ID + App Secret into `config/config.php`
(`facebook_app_id`, `facebook_app_secret`). Switch app to **Live** mode;
email permission may need App Review for public users.

First OAuth login creates a patient account + patient record automatically;
if the email matches an existing user, accounts are linked.

## Demo logins (change after install)

| Role | User ID | Password |
|---|---|---|
| Admin | admin | admin123 |
| Doctor | doctor | doctor123 |
| Nurse | nurse | nurse123 |
| Reception | reception | reception123 |
| Lab | lab | lab123 |
| Partner/Shareholder | partner | partner123 |
| Patient | patient | patient123 |
| Manager | manager | manager123 |

## VS Code structure — which file for what

| Path | Purpose |
|---|---|
| `index.html` | Page shell, CSP/meta, CSS/JS links |
| `assets/css/style.css` | All design, print A5/report/bill, mobile bottom nav |
| `assets/js/app.js` | All screens/logic; data layer = `fetch` to `api/` |
| `assets/js/data.js` | Fallback seed shape + test catalog reference |
| `config/config.example.php` | Copy to `config/config.php` on server (gitignored) |
| `api/bootstrap.php` | PDO, session, CSRF, captcha, role rules, sync helpers |
| `api/auth.php` | login / signup / logout / me / captcha |
| `api/password.php` | forgot password (email reset link) / reset / admin reset |
| `api/state.php` | Load/save app state with server-side role filtering |
| `api/resource.php` | Generic CRUD per collection (`?collection=patients`) |
| `api/dashboard.php` | Date-wise income/expense/profit stats |
| `api/backup.php` | Admin backup export/import JSON |
| `api/oauth.php` | Google/Facebook OAuth start + callback |
| `database/schema.sql` | All MySQL tables |
| `install.php` | One-time installer + seed (delete after use) |
| `SECURITY.md` | Security audit + production checklist |

## Database tables

users, doctors, partners, patients, appointments (unique serial per doctor
per date), visits/prescriptions, tests (available flag), lab_reports,
hard_copy_requests, beds, admissions, nurse_updates, tickets, invoices,
invoice_items, payments (advance), expenses, referrals (partner
commission/discount), settings, login_attempts, password_resets.

## Features (all v2 features preserved, now shared live data)

Role dashboards (admin/manager/partner/doctor/nurse/reception/lab/patient),
reception per-doctor daily serial + A5 token print, doctor visits/
prescription/test order/follow-up, nurse bed/cabin + phone daily update,
pathology test selection (admin ticks available tests), report soft copy to
patient portal + hard-copy ready/receive flow, patient emergency ticket to
doctor, complaint tickets to admin/partner/manager, partner commission/
referred discount, billing full-details receipt (test, medicine/injection,
bed, bua/aya, nurse/doctor cost, advance amount/method/when), date-wise
dashboard costing, backup export/import, user suspend/remove, bot captcha,
login lockout, session timeout, forgot/reset password by email + admin password reset.

## Forgot / reset password

Login screen → **Forgot password?** → User ID or email + bot check →
if the account exists, is active and has an email address, a reset link
(`https://hospital.morningit.org/?reset=TOKEN`, valid **1 hour**, single use)
is sent to that email via PHP `mail()`. The page always shows the same
message whether or not the account exists (no user enumeration).
Only the token's SHA-256 hash is stored (`password_resets` table);
a successful reset signs out all existing sessions of that user.

Requirements:
- The user account must have an **email** (patient signup asks for it;
  Admin → User management sets it when creating a user). Accounts without
  email cannot self-reset — Admin can use **Reset password** next to any
  user in Admin → User management instead.
- Set `mail_from` in server `config/config.php` to a real mailbox on your
  domain (hPanel → Emails) so reset mail is not treated as spam; check the
  spam folder when testing.
- **Existing live DB** (installed before this feature): run
  `database/migration-password-reset.sql` once in phpMyAdmin
  (creates `password_resets`, adds `users.auth_version` for session
  invalidation). `api/password.php` also auto-creates the table if missing,
  but the `auth_version` column needs the migration (or re-running
  `install.php?key=...` before deleting it, which applies both).
  After the migration, already-logged-in users are signed out once.

## SaaS multi-clinic + Super Admin (Josim control)

This software runs as a **SaaS product for multiple clinics/diagnostic
centers**. Josim is **Super Admin** (global, `clinic_id = NULL`, can never
be paused). Each clinic gets its own **Admin** access and its own isolated
data (patients, visits, reports, bills, tickets, tests, settings...).

| Role | User ID | Password |
|---|---|---|
| **Super Admin (SaaS owner)** | superadmin | super123 |
| Clinic 1 Admin | admin | admin123 |
| Demo Paused Clinic 2 Admin (blocked test) | clinic2admin | clinic2admin123 |

Change all demo passwords immediately after install.

### Billing model
- **Monthly plan:** clinic pays a monthly fee. Super Admin → **SaaS Super
  Admin** → *Record payment* extends `paid_until` by 1 month and activates
  the clinic. If `paid_until` passes, the clinic is **expired** automatically.
- **Pause:** Super Admin can *Pause* any clinic any time (e.g. bill not
  paid). Paused/expired clinic users (admin/doctor/nurse/reception/lab/
  partner/patient/manager) are **blocked at login and on every API call**
  with: "Subscription paused/expired · সাবস্ক্রিপশন বন্ধ/মেয়াদ শেষ, Super
  Admin-এর সঙ্গে যোগাযোগ করুন।" *Activate* / recording a payment restores it.
- **Permanent plan:** one-time payment (`one_time_fee`) → *Make permanent*
  or create clinic with Permanent plan. Permanent clinics **never expire**
  (can still be paused manually by Super Admin if needed).
- **Trial:** 14-day paid-until, then behaves like monthly.

### Super Admin dashboard (`api/saas.php`, UI: 👑 SaaS Super Admin)
Clinics list (plan/status/fee/due/users/total paid), create clinic + its
Admin user (test catalog + center settings auto-seeded), edit plan/fees/due
date, record payment, make permanent, pause/activate, delete clinic
(slug confirmation, deletes that clinic's data), switch/view any clinic,
SaaS income this month, due/overdue list, permanent clinic count, recent
`clinic_payments`.

### Clinic Admin / users
Clinic Admin sees own subscription status, monthly fee and due date on the
dashboard, but **cannot** change plan, pause, or see other clinics. Patient
signup selects a clinic (only active clinics listed); Google/Facebook
signup uses the selected clinic, otherwise clinic 1. User IDs are unique
across all clinics. Data isolation is server-side: state/resource/dashboard/
backup all filter by the session clinic; Super Admin views one clinic at a
time via *View* (switch).

### Migration on existing live DB
1. Upload new files to `public_html/hospital/` (keep server `config/config.php`).
2. Re-open `install.php?key=YOUR_INSTALL_KEY` once — it idempotently creates
   `clinics`/`clinic_payments`, adds `clinic_id` to all data tables
   (existing data → clinic 1), widens the role enum, seeds
   `superadmin/super123` + paused demo clinic 2. **Delete `install.php` after.**
   (Or run `database/migration-saas-superadmin.sql` in phpMyAdmin once, then
   still run install.php once to seed Super Admin.)
3. Login as Super Admin, change password, set Clinic 1 real monthly fee /
   paid-until, record its payment.
