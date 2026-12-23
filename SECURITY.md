# Security — full database version

Implemented:
- Passwords: `password_hash()` / `password_verify()` (never plain text in DB).
- PDO prepared statements everywhere (`EMULATE_PREPARES=false`).
- Session cookie: HttpOnly, SameSite=Lax, Secure on HTTPS; session ID
  regenerated on login/OAuth; 30-minute inactivity timeout.
- CSRF token required on every POST API call (`X-CSRF-Token` header).
- Server-side role authorization: `api/state.php` filters what each role can
  read (patient = own records only) and ignores writes to collections the
  role may not write; patient ticket/report writes are ownership-checked.
- Bot check: server-side math captcha (answer in session) + honeypot on
  login/signup/forgot-password; login lockout via `login_attempts` table
  (5 fails / 5 min).
- Forgot password (`api/password.php`): 256-bit random token, only its
  SHA-256 hash stored (`password_resets`), 1-hour expiry, single-use,
  previous tokens invalidated on new request/reset, rate limit 5/hour per
  IP + 3/hour per user, identical response for existing/non-existing
  accounts (no enumeration), reset link sent only to the account's email
  via `mail()`. Successful reset (or Admin → Reset password) bumps
  `users.auth_version`, invalidating all existing sessions of that user,
  and clears their login lockout. Admin reset requires an admin session
  + CSRF.
- OAuth: state parameter verified, secrets only in server `config/config.php`.
- `config/config.php` gitignored + excluded from zip; `config/.htaccess`
  denies web access; root `.htaccess`: no directory listing, security
  headers, blocks direct download of config/sql/md/json/zip.
- Frontend: CSP meta, output escaping (`esc()`), no inline handlers/eval.
- Installer protected by `install_key`; delete `install.php` after install.
- `noindex, nofollow` while demo accounts exist.

Production checklist before real patient data:
1. Change/remove all demo passwords; delete `install.php`.
2. Fill OAuth keys only on server; set Facebook app Live + App Review if needed.
3. Force HTTPS (Hostinger SSL), keep PHP updated (8.1+ recommended).
4. Daily MySQL backup in hPanel + Admin → Export backup before big changes.
5. Remove demo-account buttons from login screen (`assets/js/app.js`)
   and the `noindex` meta only when ready for public indexing.

## SaaS multi-clinic security
- Super Admin (`role='superadmin'`, `clinic_id=NULL`) is global and exempt
  from clinic pause; only Super Admin can call `api/saas.php` write actions
  (create/update/pay/pause/activate/delete/switch), all CSRF-protected.
- Clinic pause/expiry is enforced **server-side** at login, OAuth callback
  and every authenticated API call (`hm_require_login` →
  `hm_assert_clinic_access`), not just hidden in the UI. Permanent plan
  never expires; monthly expiry is computed from `paid_until`.
- Tenant isolation: every data table carries `clinic_id`; state sync
  deletes/inserts only the session clinic's rows; users list/delete, center
  settings, dashboard, resource CRUD and backup export/import are all
  clinic-scoped. Clinic Admin cannot create a Super Admin, reset another
  clinic's (or Super Admin's) password, or touch other clinics' users.
- Public clinic list for signup exposes only id/name/slug of active clinics.
- Before selling: change `superadmin` + all demo passwords, delete the
  paused demo clinic or keep it paused, delete `install.php`.
