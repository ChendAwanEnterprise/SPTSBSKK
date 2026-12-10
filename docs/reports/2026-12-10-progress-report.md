# SPTS/PLD — Progress Report

**Date:** 10 December 2026
**Period:** Project start → end of Phase 0, and the first part of Phase 1
**Repository:** https://github.com/ChendAwanEnterprise/SPTSBSKK

---

## 1. Summary

- **Plan written.** The development plan (`DEVELOPMENT_PLAN.md`) is based on the architecture report v1.0 (24 Nov 2026). It sets out 12 modules, a 7-phase roadmap of about 22 weeks to national rollout, and 10 open decisions.
- **Phase 0 (setup) is done.** The Laravel application skeleton, security foundation, roles and automated checks are in place and pushed to GitHub. The first CI run passed.
- **Phase 1 has started.** The **M2 Directory** module is built:
  - Tables for JPN, PPD, schools, sports and PLD, with the 16 JPN preloaded.
  - An importer that loads the client's Excel or CSV lists with checks, duplicate detection and a safe dry run.
  - It was tested at full national size: **10,259 schools import in about 8 seconds.**
- **Nothing is blocked yet.** Two client decisions will be needed before the document-storage and finance work (section 6).

---

## 2. Work completed

### 2.1 Phase 0 — Project setup

| Item | Status | Notes |
|---|---|---|
| Development plan | ✅ | `DEVELOPMENT_PLAN.md` |
| Application skeleton | ✅ | Laravel 13, Livewire 4, Flux UI (official starter kit) |
| Login and security | ✅ | Login, password reset, two-factor authentication (TOTP), password confirmation. No self-registration: accounts are created by admins. |
| Database | ✅ | PostgreSQL 16, as recommended in the architecture report |
| Localisation | ✅ | Malaysia timezone, Bahasa Melayu as the default language (with English fallback) |
| Roles | ✅ | Jurulatih, Guru Besar, Penyelaras JPN, Kewangan, Admin BSKK. The roles that must use 2FA are marked; enforcement comes in M1. |
| Document storage switch | ✅ | One setting chooses VPS disk (Option A) or Cloudflare R2 (Option B), with no code change |
| Automated checks (CI) | ✅ | Every push runs code style, static analysis and all tests on PostgreSQL 16. The first run passed. |
| Confidential files | ✅ | The SULIT reports and `.env` secrets are excluded from the repository |

### 2.2 Phase 1 — M2 Directory (done)

**Data:**
- **JPN:** all 16 states are preloaded.
- **PPD, schools, sports and PLD:** loaded from the client's own lists.

**Importer** (`php artisan directory:import`):

| Feature | What it means for the client |
|---|---|
| Excel (.xlsx) and CSV | Lists can be used as they are. Header spelling is flexible ("Kod Sekolah" = `kod_sekolah`). |
| Dry run by default | Every file is checked and a report is shown **before** anything is saved |
| All or nothing | If any row has an error, nothing is saved, so the data is never left half-imported |
| Errors by row number | e.g. "Row 245: Unknown negeri 'Singapura'" |
| Safe to re-run | The same file imported twice creates no duplicates. Changed rows are updated. |
| Duplicate detection | Repeated school codes, PPDs, sports and PLDs in a file are reported |
| Data clean-up | Handles state spellings (WP Kuala Lumpur / W.P. KL / Kuala Lumpur / Penang), "PPD" prefixes, and postcodes that lost their leading zero in Excel (1000 → 01000) |
| Coordinate checks | School locations outside Malaysia are rejected, which catches swapped latitude and longitude |
| New PPD report | PPDs created during a school import are listed so typos can be spotted |
| Templates | `docs/import-templates/`: four ready-to-fill templates and a guide |

---

## 3. Verification

| Check | Result |
|---|---|
| Automated tests | **46 / 46 pass** (149 assertions) on SQLite and on PostgreSQL 16 |
| Code style (Pint) | Pass |
| Static analysis (Larastan level 7) | Pass, 0 errors |
| GitHub CI (Phase 0 commit) | Pass |
| Full-size import (10,259 schools, synthetic data, PostgreSQL 16) | Dry run 7.8 s · commit 8.0 s · re-run 1.9 s (10,259 unchanged, no duplicates) |

The importer tests cover: dry run vs commit, re-running, updates, rejecting a whole file when any row is bad, missing columns, Excel and semicolon-CSV files, state spellings, PPD name variants, case-insensitive sport names, and PLD links to unknown schools or sports.

---

## 4. Development environment notes

These affect development only, not the production server.

1. **Windows Application Control on the development PC** blocks PHP 8.4 and the frontend build tool's native module:
   - The project uses PHP 8.3, which Laravel 13 fully supports.
   - Screens can't be built and viewed on this PC (`npm run build` fails), but the GitHub CI builds them without problems.
   - **Action (owner):** allow these programs in Windows security settings, or develop the screens on another machine.
2. **PostgreSQL in Laragon** has not been set up yet. Verification used a temporary database server.
   - **Action:** start PostgreSQL 16 from Laragon, create a database named `spts_pld`, then run `php artisan migrate --seed`.
3. **Dependabot** has opened a pull request to update a GitHub Actions component (`actions/setup-node` 7.1 → 7.2). It is safe to review and merge.

---

## 5. Next steps (rest of Phase 1)

| # | Task | Module |
|---|---|---|
| 1 | Link users to their scope (school / PPD / state / pay centre) and enforce "see only your own data" on every screen, with tests per role | M1 |
| 2 | Require two-factor authentication for JPN, Kewangan and BSKK accounts | M1 |
| 3 | Audit log: record every action, view, download and print, and make it impossible to edit | M12 |
| 4 | Document storage core: private uploads, virus scan, short-lived download links | M9 |
| 5 | Admin screens: user management, directory browsing, and import upload in the browser | M1/M2 |
| 6 | Bahasa Melayu translations for all screens | M1 |

**Needed from the client to keep moving:**
- The real lists: **JPN/PPD, 10,259 schools, sports, and the 619 PLD**, in any Excel layout. They can be checked with a dry run straight away.
- The **"model data pelan v0.2"** document mentioned in the architecture report.
- Samples of the current forms (EJS, payment pack, claim form).

---

## 6. Open decisions (from the plan)

| # | Decision | Needed before |
|---|---|---|
| 1 | Must IC and bank data stay in Malaysia? (Option A: VPS disk, or Option B: Cloudflare R2) | Document storage (M9), Phase 1 |
| 2 | Will Kewangan JPN/PPD accept a system-generated EJS without a wet stamp? | Finance (M8), Phase 3 |
| 3 | How long must claim documents be kept? | Retention rules |
| 4 | Exact certificate → allowance rate mapping (RM255 / RM300 / RM375), and the rules for holidays and partial months | Claims (M7), Phase 3 |
| 5 | Does payment only need the PDF pack, or also a bank or e-payment file? | Finance (M8) |
| 6 | Current server size and location; a 4 vCPU / 8 GB VPS in Malaysia, and its budget | Production upgrade, Phase 6 |

---

## 7. Deliverables in the repository

| Path | Contents |
|---|---|
| `DEVELOPMENT_PLAN.md` | Scope, modules, data model, roadmap, risks, open decisions |
| `README.md` | Setup and usage |
| `docs/import-templates/` | Import templates and guide |
| `docs/reports/` | Progress reports (this file) |
| `database/migrations/` | Directory tables, roles, users |
| `app/Imports/Directory/` | The importers |
| `tests/Feature/Directory/` | Importer tests |
