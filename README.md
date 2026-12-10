# SPTS/PLD

Web system for BSKK sports coaches (jurulatih) at PLD base schools. It covers training records, school verification, JPN recommendation, and allowance claims and payment.

Workflow: **Jurulatih → Guru Besar sahkan → Penyelaras JPN peraku → Kewangan bayar**, with BSKK monitoring every stage.

See [DEVELOPMENT_PLAN.md](DEVELOPMENT_PLAN.md) for scope, modules, roadmap and open decisions.

## Stack

- Laravel 13, PHP 8.3+, Livewire 4 + Flux UI (Livewire starter kit)
- Laravel Fortify: login, password reset, two-factor authentication (TOTP), password confirmation. No self-registration: accounts are created by admins or imports.
- PostgreSQL 16, database queue
- spatie/laravel-permission for roles (`App\Enums\Role`)
- Documents stored on the `documents` disk: `documents_local` (Option A, VPS disk) or `r2` (Option B, Cloudflare R2), selected with `DOCUMENTS_DISK`

## Local setup (Laragon, Windows)

1. Use Laragon's **PHP 8.3** and enable `pdo_pgsql` and `pgsql` in its `php.ini`.
2. Start **PostgreSQL 16** from Laragon and create a database named `spts_pld`.
3. Install and set up:

   ```powershell
   composer install
   copy .env.example .env
   php artisan key:generate
   php artisan migrate --seed
   npm install
   npm run build
   ```

4. Run `composer dev` for the server, queue, logs and Vite. Laragon also serves the app at `http://kpmbskk.test`.

Local email goes to **Mailpit**: set `MAIL_MAILER=smtp` and use port 1025.

## Directory data (JPN, PPD, schools, sports, PLD)

The 16 JPN are seeded by `php artisan db:seed`. Everything else is imported from Excel or CSV. Each import is a dry run unless you add `--commit`:

```powershell
php artisan directory:import schools path\to\sekolah.xlsx
php artisan directory:import schools path\to\sekolah.xlsx --commit
```

The templates and import rules are in [docs/import-templates](docs/import-templates/README.md).

## Checks

```powershell
composer test
```

This runs Pint (code style), Larastan (static analysis, level 7) and PHPUnit. Locally, tests use in-memory SQLite. CI runs them against PostgreSQL 16 (see `.github/workflows/tests.yml`).

## Confidential files

The client architecture reports (`*.pdf` in the project root) are marked **SULIT** and are git-ignored. Never commit IC numbers, bank details or real personal data.
