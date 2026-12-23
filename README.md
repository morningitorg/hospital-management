# Hospital & Diagnostic Center Management Software
# হাসপাতাল ও ডায়াগনস্টিক সেন্টার ম্যানেজমেন্ট সফটওয়্যার

Live check: https://hospital.morningit.org/ · https://morningitorg.github.io/hospital-management/
Repo: https://github.com/morningitorg/hospital-management

Manual code only — **no WordPress, no CMS, no CDN, no build step.**
Plain HTML + CSS + JavaScript, made to open and edit in **VS Code** and deploy
by uploading the folder as-is. Relative paths (`assets/...`) work both on the
subdomain root and on the GitHub Pages subpath.

## VS Code edit guide — which file for what

| File | Edit here |
|---|---|
| `index.html` | Page shell only: title, meta/CSP, CSS/JS links. Rarely touched. |
| `assets/css/style.css` | All design: colors (`:root` variables), layout, cards, tables, A5 token / report / bill print styles, mobile bottom navigation. |
| `assets/js/data.js` | **Data you will change most:** `TESTS` catalog (name, price, reference range) and `seed()` demo data — center name/address/phone, doctors, partners, patients, **demo users/passwords**, visits, reports, bills, tickets. |
| `assets/js/app.js` | All screens and logic: login/signup + bot check, role dashboards, reception token, doctor, nurse, lab, billing, patients, partner, patient portal, tickets, admin, print, backup export/import, event delegation. |
| `hospital-backup-seed.json` | Seed data in backup format (Admin → Import backup). Regenerate after editing `seed()` if needed. |
| `SECURITY.md` | Security/bot-check audit, what was fixed, production checklist. |

Local check in VS Code: use the *Live Server* extension on `index.html`, or run
`python3 -m http.server 8000` in this folder and open `http://localhost:8000`.
Note: data is stored per browser in localStorage (`hm_v2`). After editing
`seed()` in `data.js`, click **Admin → Reset demo data** (or clear site data)
to see the new seed; otherwise the old saved data keeps showing.

## Demo logins (click on login screen to fill; bot-check math still required)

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

New patients can sign up from the login screen. Sign in with Google/Facebook
buttons are UI only; production use needs OAuth client configuration + backend.

## Features

- **Accounts & roles:** separate ID/password per user, role-based dashboards
  (each role sees only its section; Admin sees everything), patient signup,
  Google/Facebook UI, honeypot + math bot check, login lockout, session timeout.
- **Admin:** create users, change role, suspend/activate, remove users (frequent
  staff change), center settings, backup export/import, and **tick/select which
  pathology tests are available** at this clinic (machine availability) — only
  ticked tests appear in any selection list.
- **Doctor:** own patients checked at clinic/chamber, diagnosis,
  prescription/medicine, follow-up date/result, current status, emergency
  tickets from his patients, reply/close.
- **Patient portal:** all test reports (soft copy auto), doctor diagnosis +
  prescribed medicine, hard-copy-ready notification, receive request,
  emergency ticket to doctor.
- **Nurse:** bed/cabin patient list and count, treatment condition, which
  doctor's patient, medicine/saline/care details, daily phone update
  (shift, vitals, task, note).
- **Partner/Shareholder:** daily income/expense/profit, own commission,
  referred patients and discount amount, live by date.
- **Tickets/complaints:** patient/nurse/doctor/staff create tickets; visible to
  Admin, Partner/Shareholder, Manager and Management; emergency tickets reach
  the doctor.
- **Reception:** patient registration, per-doctor daily serial token,
  **A5 token print**, hard-copy ready/delivered handling.
- **Pathology/Lab:** 26 tests (blood, urine, stool, ECG, X-ray, USG, Echo and
  more), selection dropdown only (no typing), result/remark,
  pending/ready/delivered, hard-copy status, printable report. Soft copy
  auto-appears in patient portal.
- **Billing & costing receipt:** test cost, nurse medicine/injection pushed,
  medicine bought separately, bed/cabin, bua/aya bill/bakshish, separate nurse
  cost, doctor cost, other, discount, and advance amount/how/when — full
  details on printed receipt.
- **Date-wise data:** date filter/search across dashboard, serial, reports,
  bills, expenses and updates; daily serial restart per doctor.
- WhatsApp patient contact, expense entry, daily closing.

## Deploy (upload the whole folder, keep structure)

- Hostinger: upload `index.html` + `assets/` (+ docs) to the
  `hospital.morningit.org` document root (`public_html/hospital/`), keep SSL
  forced. Do not upload only `index.html` — it now links `assets/css/style.css`,
  `assets/js/data.js`, `assets/js/app.js`.
- GitHub: commit the whole folder to `morningitorg/hospital-management`
  (Pages from `main` root). Relative asset paths work under the
  `/hospital-management/` subpath.
- Backup: Admin → Export backup JSON; restore with Import backup.

## Production note

This is a deployable front-end prototype. Real passwords, Google/Facebook
OAuth and multi-device shared data need a real backend (Laravel + MySQL
recommended) with hashed passwords, server-side role authorization, audit logs
and automated backups before real patient data is stored. See `SECURITY.md`.
Do not use demo passwords in production.
