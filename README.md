# Hospital & Diagnostic Center Management Software
# হাসপাতাল ও ডায়াগনস্টিক সেন্টার ম্যানেজমেন্ট সফটওয়্যার

A complete working prototype for a diagnostic center / clinic — from reception to doctor
visiting, nurse daily updates from phone, pathology/X-ray/USG reports, billing & costing,
and a partner/shareholder dashboard with daily accounts.

রিসেপশন থেকে ডাক্তারের ভিজিট, নার্সের ফোন থেকে দৈনিক আপডেট, প্যাথলজি/এক্স-রে/
আল্ট্রাসনোগ্রাম রিপোর্ট, বিলিং ও খরচের হিসাব, এবং partner/shareholder-দের জন্য
প্রতিদিনের আয়-ব্যয়-লাভের ড্যাশবোর্ড — সব এক সফটওয়্যারে।

## Files / ফাইলসমূহ

| File | Purpose |
|---|---|
| `index.html` | The whole software — single-page app, self-contained CSS/JS, no CDN, works offline |
| `hospital-backup-seed.json` | Seed/backup file in the exact backup format (importable from Settings) |
| `README.md` | This document — format, modules, data model, deployment, roadmap |
| `../hospital-management.zip` | Zip of this folder, ready to upload to Hostinger / GitHub |

## How to run / কীভাবে চালাবেন

- **Locally:** double-click `index.html`, or serve the folder: `python3 -m http.server`
- **Online:** upload `index.html` to any static hosting (Hostinger subdomain, GitHub Pages, Netlify).
- Data is stored in the browser `localStorage` (key: `hospitalMgmtV1`), seeded with demo
  data on first open so the dashboard looks alive immediately.
- Mobile responsive — nurses can submit daily updates from a phone browser.

## Modules / মডিউলসমূহ

### 1. Dashboard · ড্যাশবোর্ড (Partner / Shareholder)
- Today income, expense, profit, patient count, test count, doctor visits, pending reports, total due
- Last 7 days income vs expense bar chart
- Today costing breakdown by category (reagent, film/USG, salary, utility, commission…)
- Pending reports, today's doctor visits, latest nurse updates — all live

### 2. Reception · রিসেপশন
- New patient registration (name, mobile, age, gender, address, blood group, problem)
- Doctor selection, visit type (new / follow-up / report show / emergency)
- Automatic token/serial for today's queue; search by name/phone; waiting → done status

### 3. Doctor · ডাক্তার
- Visit list with diagnosis/prescription note
- Order tests by name — ordered tests automatically appear in Lab as **pending**
- Follow-up date, visit fee, contact note (e.g. inform patient on WhatsApp when report ready)

### 4. Nurse Daily Update · নার্স আপডেট (mobile-first)
- Nurse name, shift (morning/evening/night), ward/bed, patient
- Vitals: BP, temperature, pulse, SpO₂
- Task done (medicine, dressing, IV…), note — submitted from phone, visible on dashboard instantly

### 5. Pathology / Lab · প্যাথলজি
- Test catalog with prices & reference ranges (26 tests seeded):
  CBC, Hb, ESR, Blood Sugar FBS/RBS, HbA1c, Lipid Profile, LFT, RFT/Creatinine,
  Blood Grouping, Dengue NS1, Typhoid Widal, HBsAg, Anti-HCV, Electrolytes, TSH,
  Urine R/E, Stool R/E, Pregnancy Test, ECG, X-Ray Chest, X-Ray L/S Spine,
  USG Whole Abdomen, USG Pregnancy, USG KUB, Echocardiogram
- Add/delete tests, search & filter by category (Blood / Urine-Stool / Imaging / Cardiac)
- Create report: patient + test + result value + remark/impression (for X-ray/USG)
- Status flow: **pending → ready → delivered**
- Print patient report (center letterhead, patient info, result vs reference range, signature lines)

### 6. Billing & Costing · বিলিং ও হিসাব
- Invoice: description, total, discount, paid, due auto-calculated, payment method (Cash/bKash/Nagad/Bank/Card)
- Collect due in one click; print money receipt/invoice
- Expense entry by category — feeds dashboard costing & profit instantly
- Daily closing summary: billed, collected, due, expense, net profit (shareholder settlement basis)

### 7. Patients · রোগী
- Search by name/phone/ID; visit count, report count, outstanding due
- Full history per patient (visits, reports, invoices)
- Follow-up date + one-tap WhatsApp contact link (pre-filled Bengali message)

### 8. Settings & Backup · সেটিংস ও ব্যাকআপ
- Center name/phone/address (used on printed report & invoice)
- Add doctors
- **Export backup JSON** (download), **Import backup JSON**, reset demo data

## Roles / ভূমিকা
Role switcher in the top bar: Partner/Shareholder, Reception, Doctor, Nurse,
Lab Technologist, Admin — each role lands on its own working view.
(In the production Laravel version these become real login accounts with permissions.)

## Data Model / ডেটা মডেল

```json
{
  "center":  { "name": "...", "phone": "...", "address": "..." },
  "doctors": ["Dr. ...", "..."],
  "tests":   [{ "id", "name", "category", "price", "ref" }],
  "patients":[{ "id": "P-1001", "name", "phone", "age", "gender", "address", "blood", "problem", "created" }],
  "queue":   [{ "id", "patientId", "doctor", "token", "status": "waiting|done", "date", "type" }],
  "visits":  [{ "id", "patientId", "doctor", "note", "tests", "followup", "fee", "contact", "date" }],
  "nurseUpdates": [{ "id", "nurse", "shift", "ward", "patientId", "bp", "temp", "pulse", "spo2", "task", "note", "date", "time" }],
  "lab":     [{ "id", "patientId", "test", "result", "ref", "price", "status": "pending|ready|delivered", "remark", "date" }],
  "invoices":[{ "id": "INV-2001", "patientId", "desc", "total", "discount", "paid", "method", "date" }],
  "expenses":[{ "id", "category", "amount", "note", "date" }],
  "counters":{ "patient": 1007, "invoice": 2006, "token": 5 }
}
```

## Backup Format / ব্যাকআপ ফরম্যাট
The backup is one JSON file containing the full data model above
(see `hospital-backup-seed.json` for a complete example). Export from
Settings → *Export Backup JSON*; restore anywhere via *Import Backup*.
Recommended: export daily and keep copies in Google Drive.

## Deployment / ডিপ্লয়মেন্ট

### Hostinger subdomain (suggested: `hospital.morningit.org`)
1. hPanel → Domains → Subdomains → create `hospital` (document root e.g. `public_html/hospital`)
2. File Manager / FTP → upload `index.html` (and optionally this README + seed JSON) into that folder
3. Open `https://hospital.morningit.org` — enable free SSL in hPanel if not automatic
4. Each staff phone/computer browser keeps its own localStorage data in this prototype —
   use Backup export/import to move data between devices until the server version is live.

### GitHub
1. Create repo (e.g. `morningitorg/hospital-management`)
2. Push this folder; enable GitHub Pages (Settings → Pages → branch `main`, root)
3. Or connect the repo to Hostinger Git deployment pointing at the subdomain folder.

## Production Roadmap — Laravel + MySQL / ভবিষ্যৎ পরিকল্পনা
This prototype validates the workflow & screens. For multi-user real operation:

1. **Backend:** Laravel 11 + MySQL — tables mirror the data model above
   (`patients`, `appointments`, `visits`, `nurse_updates`, `tests`, `lab_reports`,
   `invoices`, `invoice_items`, `expenses`, `users` with roles).
2. **Auth & roles:** reception / doctor / nurse / lab / partner logins, permission middleware.
3. **Multi-device sync:** one central database — nurse phone update appears on partner
   dashboard in real time (polling or Laravel Reverb websockets).
4. **Report delivery:** SMS/WhatsApp API notification when report status → ready;
   patient portal link with report PDF (DomPDF) + QR code verification.
5. **Accounts:** partner share %, daily/monthly profit distribution report, doctor commission,
   reagent stock/inventory with low-stock alert, barcode sample labels.
6. **Compliance:** audit log (who changed what), daily automatic DB backup, role-based data access.

## Notes / নোট
- UI language: Bengali script + proper English (no Banglish).
- Prices in the seed catalog are demo values — edit from Pathology → Test Catalog.
- Demo patient phone numbers are placeholders.
