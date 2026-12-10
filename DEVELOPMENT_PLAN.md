# SPTS/PLD — Development Plan

**Source:** *Laporan Seni Bina & Keperluan Pelayan Sistem SPTS/PLD* v1.0 (24 Nov 2026). Both PDFs in this folder contain the same report.
**Status of repo:** Phase 0 done. Phase 1 in progress: M2 Directory tables and importers done; M1 scoping, M12 Audit and M9 Documents still to do. See docs/reports/ for progress reports.
**Plan date:** 10 Dec 2026

---

## 1. What we are building

One Laravel web application that replaces the manual process for BSKK sports coaches (jurulatih) at PLD base schools. It covers everything from training records to allowance payment.

**Approval workflow:**
`Jurulatih submits → Guru Besar/Pengetua sahkan → Penyelaras JPN peraku → Kewangan JPN/PPD bayar`, with BSKK monitoring every stage.

| Role | Count | Data scope |
|---|---|---|
| Jurulatih | >1,000 | Own records and own athletes |
| Guru Besar / Pengetua | ~619 | Coaches at their own school |
| Penyelaras JPN | 16 | Own state |
| Kewangan JPN/PPD | 16+ | Own pay centre |
| Admin BSKK | 1+ | National |

**Allowance rule:** a fixed rate by certificate match (RM255 / RM300 / RM375). To qualify, a coach needs **3 sessions a week**, each of **at least 120 minutes**.

**Load profile:** about 1,700 users and a sharp end-of-month peak, when claims are submitted and payment packs are printed at the same time. The hard problems are document security and that peak, not data volume.

---

## 2. Tech stack (fixed by the report)

| Layer | Choice |
|---|---|
| Framework | **Laravel 13** (PHP 8.3+) + **Livewire 4 / Flux UI / Blade** (official Livewire starter kit) |
| Database | **PostgreSQL 16** (local on the VPS) |
| Queue | **Database queue** (no Redis) |
| Files | Laravel Filesystem: **S3 driver → Cloudflare R2** (Option B), or a `local` private disk (Option A). Switching is configuration only. |
| PDF | **dompdf** (forms, EJS) + **FPDI / qpdf** (merging attachments into payment packs) |
| Images | Compress and convert to PDF on upload (Intervention Image) |
| Dashboard | ApexCharts or Chart.js + **Leaflet** (school map) |
| Notifications | In-app (database notifications) + email over the existing SMTP |
| Virus scan | **ClamAV** (clamd socket) |
| Edge | Cloudflare Free (SSL, DDoS) |
| OS | Ubuntu 24.04 LTS, Nginx + PHP-FPM |

**Installed now:** `laravel/fortify` (auth + TOTP 2FA), `spatie/laravel-permission` (roles), `league/flysystem-aws-s3-v3` (R2), PHPUnit, Pint, Larastan.

**Add when the module needs it:** `barryvdh/laravel-dompdf`, `setasign/fpdi` (M8), `maatwebsite/excel` (M2 imports), and an append-only audit table (M12).

**Local dev (Laragon):** PHP 8.3 (8.4 is blocked by Windows Application Control on this machine), PostgreSQL 16, Nginx, Mailpit (email), Node 26. Use MinIO, or a local disk with the same interface, to emulate R2 in development.

---

## 3. The 12 modules

| # | Module | Key contents |
|---|---|---|
| M1 | Users & Access | Login, roles, scope (school/state/pay centre), MFA for JPN/Kewangan/BSKK, password reset |
| M2 | Directory | JPN, PPD, 10,259 schools, sports, PLD (619 base schools), school coordinates for the map |
| M3 | Coaches (Jurulatih) | Profile, IC, bank account, certificates, sports, assigned PLD, required documents (~7 files) |
| M4 | Athletes & Achievements | Student athletes (IC under 18, masked), coach in charge, achievements + evidence (certificates) |
| M5 | Training & Attendance | Sessions (date, start/end, duration), athlete attendance, weekly compliance (3×120 min) |
| M6 | School Verification | Guru Besar approves or rejects a coach's monthly sessions |
| M7 | Claims (Tuntutan) | Monthly claim built from verified sessions; rate from certificate match; state machine |
| M8 | Finance (Kewangan) | Payment batches, payment status, payment-pack PDF (EJS + attachments) generated on demand |
| M9 | Documents | Direct-to-R2 upload with signed URLs, ClamAV scan, type and size checks, versioning, retention |
| M10 | Dashboard | BSKK/JPN/school KPIs, spending per JPN, coaches/athletes per sport, Leaflet map |
| M11 | Notifications | In-app + email at each workflow transition, deadline reminders |
| M12 | Audit | Append-only log of every action, view, download and print |

---

## 4. Core data model (first draft)

The report refers to a **"model data pelan v0.2"** that is not in this folder. **Get it and reconcile it with this draft before writing migrations.**

```
states(jpn) ─< districts(ppd) ─< schools ─< pld_bases (school_id, sport_id)
sports
users (role, scope: school_id | state_id | pay_centre_id, mfa)
coaches (user_id, ic, bank_name, bank_account, cert_level, rate_tier)
coach_certificates, coach_sports, coach_pld (assignment, active_from/to)
athletes (ic_encrypted, ic_last4, dob, school_id, coach_id)
achievements (athlete_id, level, event, date, document_id)
training_sessions (coach_id, pld_id, date, start, end, minutes, status)
session_attendance (session_id, athlete_id)
claims (coach_id, month, sessions_count, eligible, rate, amount, status)
claim_transitions (claim_id, from, to, actor_id, remark, at)
payment_batches (pay_centre_id, month, status) ─< claims
documents (owner_type, owner_id, kind, disk, path, mime, size, sha256, scan_status)
audit_logs (actor_id, action, subject_type, subject_id, ip, meta, at)
allowance_rates (tier, amount, effective_from)   -- rates must not be hard-coded
```

**Claim states:** `draft → submitted → school_verified → jpn_recommended → approved_for_payment → paid`, with `returned` (back to the coach with a remark) allowed at every review stage. Each transition is recorded in `claim_transitions` and `audit_logs`.

---

## 5. Cross-cutting rules (build into the foundation, not later)

1. **Scoped access everywhere.** Use global query scopes and Policies per role. A coach sees only their own records, a Guru Besar only their school, JPN only their state. Write a test per role for each resource.
2. **Encrypt sensitive fields.** Use Laravel `encrypted` casts for IC numbers and bank accounts. Store `ic_last4` (or a hash) separately so records stay searchable.
3. **Mask student ICs** (`0904**-**-1234`) in every list and dashboard. Only the coach in charge and the admin see the full IC, and each full view is audited.
4. **Files are always private.** Upload: the browser gets a presigned PUT URL and uploads straight to R2, then the server confirms the upload and queues a ClamAV scan job. The file is unusable until it is clean. Download: presigned GET URLs valid for a few minutes, issued only after a policy check, and audited. Accept PDF, JPG and PNG only, max 5–10 MB. Re-encode images and validate PDFs with `qpdf --check`.
5. **Audit log** is append-only. The database user cannot UPDATE or DELETE that table.
6. **MFA** (TOTP) is mandatory for JPN, Kewangan and BSKK.
7. **Rates and rules are data, not code** (rate tiers, the 3-session / 120-minute threshold, claim deadlines).
8. **Bahasa Melayu UI** using Laravel's localisation files from day one.

---

## 6. Phased roadmap

Estimates assume 2–3 developers. Adjust after the client decisions in §8.

### Phase 0 — Setup & discovery (Week 1–2)
- Get the **v0.2 data model**, sample real forms (EJS, payment pack, current claim forms) and sample data (school list, PLD list, coach list).
- Confirm the decisions in §8, especially **Option A vs B** (data residency).
- ✅ Repo (git), Laravel skeleton, PostgreSQL config, roles, PHPUnit, Pint/Larastan, CI on PostgreSQL 16 (GitHub Actions: lint, static analysis, tests).
- Environments: local (Laragon) → staging (the client's existing 2 GB server) → production.
- **Deliverable:** running skeleton, agreed ERD, UI wireframes for the 5 role home pages.

### Phase 1 — Foundation (Week 3–5)
- M1 Users & Access: auth ✅, roles ✅, scopes, policies, MFA enforcement for privileged roles, BM translations.
- ✅ M2 Directory: tables, 16 JPN seeded, and `directory:import` for PPD/schools/sports/PLD (CSV/Excel, dry run by default, idempotent, all-or-nothing, error report by row). Templates in docs/import-templates/. Still to do: an admin screen for imports and directory browsing.
- M12 Audit: middleware and model observers from the start.
- M9 Documents core: storage abstraction (R2/local), presigned uploads, scan pipeline, signed downloads.
- **Deliverable:** admin can import the directory, create users, and assign roles and scopes; scope tests pass.

### Phase 2 — Core domain (Week 6–9)
- M3 Coaches: profile, documents, certificates, PLD assignment, rate-tier derivation.
- M4 Athletes & Achievements: registration, masked IC, evidence uploads.
- M5 Training & Attendance: fast mobile-friendly session entry (coaches will use phones), attendance, weekly compliance indicator.
- **Deliverable:** a coach can complete a full month of records end to end.

### Phase 3 — Workflow & money (Week 10–13)
- M6 School Verification and M7 Claims: monthly claim generation, eligibility engine (3×120 min/week rule, rate by certificate), state machine, returns with remarks.
- M8 Finance: payment batches, **EJS generated by the system** (dompdf), payment-pack PDF built **on demand** in a queue job (EJS + coach documents merged with FPDI/qpdf), marking claims paid.
- M11 Notifications at each transition, plus deadline reminders.
- **Deliverable:** the full flow Jurulatih → Guru Besar → JPN → Kewangan works on test data. Get Kewangan's sign-off on the EJS layout.

### Phase 4 — Dashboard & hardening (Week 14–16)
- M10 Dashboard: KPIs per role, spending per JPN, Leaflet school map. Use pre-aggregated or materialised views where queries are heavy.
- Security review: OWASP checklist, authorization tests for every route, rate limiting, CSP headers, upload fuzzing.
- **Load test the month-end peak** (k6): hundreds of concurrent claim submissions and dozens of payment-pack generations at once.
- **Deliverable:** release candidate.

### Phase 5 — Pilot (Week 17–20) — report Phase 1
- Deploy to the existing 2 GB server with **1–2 states** of real data.
- Run one or two full monthly cycles. Collect feedback and fix.
- Write user guides per role (BM) and train the pilot users.

### Phase 6 — Production upgrade (Week 21–22) — report Phase 2
- Move to a VPS with 4 vCPU / 8 GB RAM in Malaysia (80 GB NVMe for Option B, 200 GB for Option A).
- Activate R2 (private bucket) or the local private disk. Install ClamAV, Cloudflare and the firewall.
- Backups: daily `pg_dump`, encrypted, copied off-site with `rclone`, plus a periodic copy of the R2 bucket. **Run a restore test before launch.**
- Monitoring: uptime, disk, queue depth, failed jobs, error tracking.

### Phase 7 — National rollout (Week 23+) — report Phase 3
- Import all 619 PLD and over 1,000 coaches, with **deduplication** (by IC).
- Roll out state by state, run a load test on production hardware, and set up a support desk.
- Later (report Phase 4): add queue workers, or move PostgreSQL to its own server, if load requires. No rewrite is needed.

---

## 7. Infrastructure checklist

| Item | Pilot | Production (Option B, recommended) |
|---|---|---|
| VPS | 2 vCPU / 4 GB / 40 GB (current server: 2 GB / 25 GB, enough for the pilot only) | 4 vCPU / 8 GB / 80 GB NVMe, Malaysia |
| Files | VPS disk | Cloudflare R2 private bucket (free up to 10 GB) |
| Queue workers | 1 | 3 (Supervisor) |
| ClamAV | optional | required (~1.5 GB RAM) |
| Backups | 50 GB off-site | DB daily + periodic R2 copy, restore tested |
| Cron | `schedule:run` | `schedule:run`, backups, reminder jobs, cleanup of temporary PDFs |

---

## 8. Open decisions (blocking items in bold)

1. **Is personal data (IC, bank accounts) required to stay in Malaysia?** This decides Option A vs B, and must be settled before Phase 1 storage work.
2. **Will Kewangan JPN/PPD accept a system-generated EJS without a wet stamp?** This affects the M8 design and whether a print-sign-scan step is needed.
3. **How long must claim documents be kept** under financial records rules? This sets the retention and deletion policy.
4. How many vCPUs does the current server have, and where is it hosted?
5. Does the VPS provider offer 4 vCPU / 8 GB RAM in a Malaysian data centre?
6. Is the budget for the 4 vCPU / 8 GB VPS approved?
7. *(Added by this plan)* Exact certificate-to-rate mapping (which certificate matches RM255, RM300 or RM375), and how partial months, public holidays and school holidays are handled.
8. *(Added by this plan)* How are payments made: does the system only produce the pack, or must it export a bank or e-payment file?
9. *(Added by this plan)* Can one coach serve more than one PLD or sport? Is a Guru Besar ever also a coach?
10. *(Added by this plan)* Get the **"pelan v0.2" data model document** referenced in the report.

---

## 9. Key risks

| Risk | Mitigation |
|---|---|
| Month-end peak overloads the server | Direct-to-R2 uploads, queued PDF generation, load test in Phase 4 |
| A data leak of student ICs or bank details | Encryption, masking, scoped policies, signed URLs, audit, MFA, authorization tests |
| Unclear allowance rules lead to wrong payments | Rules stored as data, an eligibility engine with unit tests, Kewangan sign-off before the pilot |
| Dirty or duplicate import data (schools, coaches) | Idempotent importers, dedup by IC, review reports before commit |
| Data residency decided late | The storage abstraction makes A ↔ B a config switch, but decide before production |
| Backups never tested | Restore drill is a launch gate |

---

## 10. Immediate next steps

1. Initialise a git repo and the Laravel skeleton in this folder (Laragon PHP 8.4 + PostgreSQL 16).
2. Ask the client for the v0.2 data model, the sample forms and the decisions in §8.
3. Turn §4 into migrations and seeders after the v0.2 model is reconciled.
