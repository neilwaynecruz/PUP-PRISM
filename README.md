<p align="center">
  <img src="public/Icons/prism-icon-192x192.png" width="120" height="120" alt="PRISM logo">
</p>

<h1 align="center">PRISM</h1>

<p align="center">
  <strong>Property, Resource, Inventory, and Supply Management</strong><br>
  A web-based inventory, procurement, and accountable property management system for PUP San Juan Campus — Property &amp; Supply Office.
</p>

<p align="center">
  <img alt="PHP 8.4" src="https://img.shields.io/badge/PHP-8.4-777BB4?style=flat-square&logo=php&logoColor=white">
  <img alt="Laravel 13" src="https://img.shields.io/badge/Laravel-13-FF2D20?style=flat-square&logo=laravel&logoColor=white">
  <img alt="Vue 3" src="https://img.shields.io/badge/Vue-3-42B883?style=flat-square&logo=vuedotjs&logoColor=white">
  <img alt="PostgreSQL" src="https://img.shields.io/badge/PostgreSQL-14%2B-4169E1?style=flat-square&logo=postgresql&logoColor=white">
  <img alt="Pest 4" src="https://img.shields.io/badge/Tests-Pest_4-F97316?style=flat-square">
</p>

---

## About PRISM

PRISM helps campus staff track consumable supplies and accountable university equipment from the moment items are ordered until they are issued, borrowed, returned, or retired. Everything—receiving, supply requests, purchase orders, physical counts, equipment bookings, handovers, restocking forecasts, plain-English PDF/CSV reports, and activity history—lives in one workspace.

PRISM is built around three core goals:

- **Accuracy** — stock levels, batch expirations, asset custody, and purchase orders stay in sync through database transactions and row locking.
- **Accountability** — approvals, handovers, returns, adjustments, and disposals record who acted, when, and why.
- **Clarity** — everyday language across dashboards, reports, emails, and settings makes the system easy to use for both office staff and faculty.

> [!IMPORTANT]
> Review the [operations runbooks](docs/operations/README.md) and [Windows single-laptop guide](docs/operations/WINDOWS_LOCAL_INSTALLATION.md) before running PRISM in a live campus or production environment.

## Contents

- [What PRISM can do](#what-prism-can-do)
- [Roles and access](#roles-and-access)
- [Technology stack](#technology-stack)
- [System architecture](#system-architecture)
- [Quick start (local setup)](#quick-start-local-setup)
- [Sharing locally via VS Code Ports](#sharing-locally-via-vs-code-ports)
- [Demo and UAT accounts](#demo-and-uat-accounts)
- [Development workflow](#development-workflow)
- [Testing and quality checks](#testing-and-quality-checks)
- [Automation and scheduled tasks](#automation-and-scheduled-tasks)
- [Production deployment](#production-deployment)
- [Project structure](#project-structure)
- [Documentation](#documentation)
- [Troubleshooting](#troubleshooting)

## What PRISM can do

| Module | What you can do | Why it helps |
| --- | --- | --- |
| **Inventory & Receiving** | Manage supplies and serialized equipment, record deliveries (single or batch), track stock history, print QR labels, and recover deleted items from Trash | Keeps stock counts accurate and traceable at every step |
| **Two-Mode Handover & 1-Click Return** | **Direct Handover (default)** for instant desk handovers to PRISM accounts or manually entered borrowers (with auto-suggestions, on-screen signature / signed paper form / quick record, optional read-only email receipt), **Email Approval (remote)** for off-site staff, **1-click Mark Returned** (Good vs. Unusable), and printable Accountability Receipt PDFs | Makes borrowing and returning campus equipment fast while preserving full custody records |
| **Supply Requests (Requisitions)** | Submit requests, save reusable templates, approve/decline, release partial or full quantities, and track backorders | Gives departments a clear, paperless request and release trail |
| **Suppliers & Purchase Orders** | Manage suppliers, create numbered purchase orders, send orders, receive deliveries directly into stock, and prefill draft orders from restocking suggestions | Connects low-stock alerts directly to purchasing without auto-approving orders |
| **Physical Counts** | Create count sessions, freeze expected quantities, record counted quantities, review variances, and post approved adjustments | Keeps official stock separate from draft counts until reviewed and approved |
| **Equipment Bookings** | Reserve campus equipment on a calendar, check conflicts automatically, and approve or decline requests | Prevents double-booking of shared projectors, laptops, and rooms' gear |
| **Asset Lifecycle & OCR** | Track locations, transfers, maintenance logs, private attachments, retirement/disposal, QR scanning, and label/PDF OCR lookup | Preserves complete equipment history from acquisition to disposal |
| **Smart Forecasting & Expiry Control** | Demand forecasting, priority grouping (ABC), buffer stock, suggested order size (EOQ), near-expiry alerts, and earliest-expiry-first (FEFO) issuing | Turns past usage into clear restocking recommendations while leaving final decisions to staff |
| **Plain-English Reports & Exports** | 10 live reports exported as fast vector PDFs or CSVs with standardized `PUP-PRISM_*` filenames, everyday column labels, Philippine Peso (`₱`) formatting, and `no-store` security headers; exports over 5,000 rows automatically run in the background | Produces clean, formal reports in under a second without memory crashes or technical jargon |
| **Notifications & Branded Emails** | Live in-app bell alerts over WebSockets (Reverb), daily email digests, per-event notification preferences, test notifications, and PRISM-branded emails with embedded emblem | Keeps staff informed without cluttering inboxes |
| **Account Settings & API Access** | Account overview card, safe self-deletion guard, active signed-in devices ("Sign out all other devices"), optional opt-in Two-Factor Authentication, Sanctum API tokens with expiration & usage guide, and visual Light/Dark/System previews with Compact table density and Reduce animations | Gives staff full control over security, comfort, and optional external integrations |
| **Administration & Monitoring** | Manage users, roles, departments, positions, categories, sources, locations, system alerts, audit logs, and operations health | Centralizes campus configuration and system oversight |

## Roles and access

| Role | Typical responsibilities |
| --- | --- |
| **Admin** | User accounts, roles, master data (departments, positions, categories, sources, locations), audit logs, operations health, API tokens, and full inventory oversight |
| **Supply Head** | Supply requests, purchase orders, suppliers, receiving, restocking forecasts, reports, API tokens, and low-stock/expiry alerts |
| **Property Custodian** | Equipment records, bookings, handovers and returns, physical counts, maintenance, transfers, and lifecycle tracking |

Laravel policies, route middleware, and role checks remain the authoritative enforcement layer for every action.

## Technology stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.4, Laravel 13, Eloquent ORM |
| Frontend | Vue 3, TypeScript, Inertia.js 3, Tailwind CSS 4, Lucide icons |
| Database | PostgreSQL 14+ (SQLite used only for isolated test/E2E runs) |
| Authentication & API | Laravel Fortify (optional 2FA), Laravel Sanctum personal access tokens |
| Authorization | Spatie Laravel Permission, Laravel policies, and middleware |
| Real-time updates | Laravel Reverb, Laravel Echo, queued broadcasts |
| Typed routing | Laravel Wayfinder (`resources/js/actions` and `resources/js/routes`) |
| Documents & OCR | Direct `Dompdf\Cpdf` vector PDF exporter, DomPDF receipts, `pdfjs-dist`, `tesseract.js`, `jsqr` |
| Testing & quality | Pest 4, PHPUnit 12, Playwright, PHPStan (Larastan), Laravel Pint, ESLint 9, Prettier 3 |
| Observability | Operations Health UI (`/admin/operations/health`), Health JSON (`/admin/health`), optional Sentry |

## System architecture

```mermaid
flowchart LR
    User[Campus Staff & Faculty] --> UI[Vue 3 + Inertia.js UI]
    UI --> Web[Laravel Routes & Controllers]
    Web --> Guard[Auth, Policies, Form Requests, RBAC]
    Guard --> Services[Domain, Inventory, Forecasting & Report Services]
    Services --> DB[(PostgreSQL)]
    Services --> Files[Private Storage & Vector PDF/CSV Exporters]
    Services --> Queue[Queue Workers]
    Queue --> Mail[PRISM Branded Emails]
    Queue --> Notify[In-App & Live Notifications]
    Reverb[Laravel Reverb] <--> UI
    Notify --> Reverb
    Scheduler[Laravel Scheduler] --> Commands[Forecasts, Alerts, Digests, Cleanup]
    Commands --> Services
```

All stock, handover, procurement, and reconciliation changes run inside backend service transactions with row locking. The Vue frontend communicates exclusively through Inertia controllers and Wayfinder-generated typed routes.

## Quick start (local setup)

> For a **single-laptop professor installation on Windows**, follow the dedicated [Windows Single-Laptop Installation Guide](docs/operations/WINDOWS_LOCAL_INSTALLATION.md) instead of the developer workflow below.

### Prerequisites

- **PHP 8.4+** with PostgreSQL extensions (`pdo_pgsql`, `pgsql`) and standard Laravel extensions
- **Composer 2.x**
- **Node.js 20.19+** or **22.12+** and npm
- **PostgreSQL 14+**
- **Git**

### 1. Clone and install dependencies

```bash
git clone https://github.com/neilwaynecruz/PUP-PRISM.git
cd PUP-PRISM
composer install
npm install
```

### 2. Create `.env` and generate the app key

Windows (PowerShell):

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

macOS / Linux:

```bash
cp .env.example .env
php artisan key:generate
```

### 3. Configure PostgreSQL

Create an empty local database (for example, `pup_prism_uat`) and set your connection values in `.env`:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=pup_prism_uat
DB_USERNAME=postgres
DB_PASSWORD=your_local_password
```

Never commit real passwords, API keys, or `.env` files.

### 4. Migrate, seed demo data, and build assets

```bash
php artisan migrate --seed
npm run build
```

> Run `migrate --seed` only on a fresh local or demo database. Never run `migrate:fresh` or demo seeders against live campus data.

### 5. Start the development stack

```bash
composer run dev
```

This starts four processes together:

1. **Laravel web server** (`php artisan serve --no-reload`) on `http://127.0.0.1:8000`
2. **Queue listener** (`php artisan queue:listen --queue=security,mail,reports,default,notifications,broadcast --tries=3 --timeout=180 --memory=512`)
3. **Laravel Reverb** (`php artisan reverb:start --host=0.0.0.0 --port=8080`) for live notifications
4. **Vite dev server** (`npm run dev`) for hot module reload

To run scheduled tasks locally in a second terminal:

```bash
php artisan schedule:work
```

## Sharing locally via VS Code Ports

If you want to preview PRISM on another device or share it temporarily using **VS Code Port Forwarding (`https://...devtunnels.ms`)**, **stop `composer run dev`** first and run:

```bash
composer run share
```

Why? Normal `composer run dev` starts Vite (`npm run dev`) and writes `public/hot` pointing to `http://localhost:5173`, which browsers block on HTTPS Dev Tunnel URLs. `composer run share`:

1. Removes any stale `public/hot` file and runs `npm run build` so port `8000` serves all JS/CSS/fonts directly.
2. Enables `TRUSTED_PROXIES=*` so Laravel recognizes the tunnel's HTTPS headers.
3. Starts Laravel (`0.0.0.0:8000`), the queue listener, and Reverb.

Once port `8000` shows an active dot in the VS Code **Ports** panel, open the forwarded `https://` address.

## Demo and UAT accounts

The legacy `@local.test` demo emails were retired.

- **Local / demo databases:** Accounts are defined in [`database/seeders/UserSeeder.php`](database/seeders/UserSeeder.php) (default local password: `password`). Newly seeded accounts are verified automatically; rerunning the seeder preserves any existing passwords, verification timestamps, 2FA settings, and roles.
- **Two-Factor Authentication (2FA):** Optional by default (`PRISM_REQUIRE_PRIVILEGED_2FA=false`) so Admin, Supply Head, and Property Custodian accounts sign straight in to the Dashboard and can opt into 2FA anytime under **Settings → Security**. Set `PRISM_REQUIRE_PRIVILEGED_2FA=true` in `.env` if your institution requires mandatory 2FA for Admin and Supply Head roles.
- **Admin-created accounts:** Accounts created from **Administration → Users** are email-verified automatically so staff can sign in and start working immediately.

## Development workflow

### Common commands

| Task | Command |
| --- | --- |
| Start local dev stack (with Vite HMR) | `composer run dev` |
| Start shareable build (for VS Code Ports / tunnels) | `composer run share` |
| Build production frontend bundle | `npm run build` |
| Regenerate Wayfinder routes manually | `php artisan wayfinder:generate --no-interaction` |
| Run queue listener manually (local/Windows) | `php artisan queue:listen --queue=security,mail,reports,default,notifications,broadcast --tries=3 --timeout=180 --memory=512` |
| Run scheduled tasks locally | `php artisan schedule:work` |
| Clear all Laravel caches | `php artisan optimize:clear` |
| List application routes | `php artisan route:list --except-vendor` |
| List scheduled commands | `php artisan schedule:list` |

### Coding conventions

- Keep controllers thin and place transactional business logic in `app/Services/`.
- Use Form Requests and Policies for validation and authorization on every write path.
- Wrap stock, receiving, handover, return, and reconciliation updates in database transactions with row locks (`lockForUpdate()`).
- Use Wayfinder typed functions from `@/actions` and `@/routes` instead of hardcoded frontend URLs—never hand-edit generated files under `resources/js/actions/`, `resources/js/routes/`, or `resources/js/wayfinder/`.
- Required form inputs automatically display a red `*` via `<Label required>` or HTML `required` rules in `resources/css/app.css`.

## Testing and quality checks

### Full local CI check

```bash
composer ci:check
```

### Individual checks

| Check | Command |
| --- | --- |
| Pest unit & feature tests | `php artisan test --compact` |
| PHP static analysis (PHPStan) | `composer phpstan` |
| PHP code style (Pint) | `vendor/bin/pint --dirty --format agent` (or `composer lint:check`) |
| TypeScript check | `npm run types:check` |
| ESLint check | `npm run lint:check` |
| Prettier check | `npm run format:check` |
| Secret hygiene check | `npm run test:secrets` |
| Production asset build | `npm run build` |
| Dependency security audits | `composer audit` and `npm audit --audit-level=high` |

The default Pest suite runs on in-memory SQLite with array mail/cache and sync queue. PostgreSQL-specific tests use an isolated `pgsql_testing` database configured via `DB_TEST_*` (database name must end in `_test`).

### Browser testing (Playwright)

```bash
npx playwright install
npm run e2e:setup
npm run e2e:test
```

Playwright runs against a dedicated `.env.e2e` config and `database/e2e.sqlite`, starting an isolated server automatically. Useful helpers: `npm run e2e:ui` and `npm run e2e:report`.

### GitHub Actions CI

- [`.github/workflows/tests.yml`](.github/workflows/tests.yml) — PHPStan, Pest test suite (including PostgreSQL), and dependency audits.
- [`.github/workflows/lint.yml`](.github/workflows/lint.yml) — Pint, Prettier, ESLint, and TypeScript checks.
- [`.github/workflows/e2e.yml`](.github/workflows/e2e.yml) — Production build and Chromium Playwright end-to-end tests.

## Automation and scheduled tasks

Registered in [`routes/console.php`](routes/console.php). Destructive retention tasks only run when `RETENTION_SCHEDULING_ENABLED=true`:

| Schedule | Command | Purpose |
| --- | --- | --- |
| Daily 01:30 | `app:generate-demand-forecasts` | Refresh product demand forecasts and restocking suggestions |
| Daily 02:00 | `app:inventory-generate-alerts` | Detect low-stock and expiring-lot conditions |
| Daily 08:00 | `app:send-notification-digests` | Send daily notification email summaries |
| Daily 00:00 *(opt-in)* | `trash:cleanup --days=30` | Permanently remove soft-deleted records past the recovery window |
| Sunday 03:30 *(opt-in)* | `app:prune-operational-data` | Prune aged audit logs, snapshots, notifications, and failed jobs |

## Production deployment

See the full [Production Deployment Runbook](docs/operations/PRODUCTION_DEPLOYMENT_RUNBOOK.md) before going live. Minimum checklist:

1. Set `APP_ENV=production`, `APP_DEBUG=false`, HTTPS `APP_URL`, `TRUSTED_PROXIES`, and secure PostgreSQL credentials.
2. Decide whether to enforce `PRISM_REQUIRE_PRIVILEGED_2FA=true` for Admin and Supply Head accounts.
3. Configure encrypted sessions (`SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`), production mail (Resend or SMTP), Reverb, cache, and optional Sentry (`SENTRY_LARAVEL_DSN`).
4. Run `composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader`, `npm ci`, and `npm run build`.
5. Run `php artisan app:production-readiness`, `php artisan migrate --force`, and `php artisan optimize`.
6. Supervise a persistent worker processing all 6 queues:

   ```bash
   php artisan queue:work --queue=security,mail,reports,default,notifications,broadcast --sleep=3 --tries=3 --timeout=180 --max-time=3600
   ```

7. Schedule Laravel's cron entry every minute:

   ```cron
   * * * * * cd /path/to/pup-prism && php artisan schedule:run >> /dev/null 2>&1
   ```

8. Supervise `php artisan reverb:start` behind TLS if live notifications are enabled.
9. Complete backup and restore drills using the [Backup & Disaster Recovery Runbook](docs/operations/BACKUP_DISASTER_RECOVERY_RUNBOOK.md).

## Project structure

| Path | Purpose |
| --- | --- |
| `app/Http/Controllers` | Web, API, Admin, Inventory, and Settings controllers |
| `app/Http/Requests` | Validation and request-level authorization |
| `app/Jobs` | Queued background jobs (such as large PDF report generation) |
| `app/Models` | Eloquent models and relationships |
| `app/Notifications` | Queued workflow, alert, digest, handover, and test notifications |
| `app/Policies` | Record-level authorization policies |
| `app/Services` | Inventory, forecasting, procurement, reporting (`PdfTableExporter`, `CsvTableExporter`), and audit services |
| `app/Support` | Shared helpers such as `ExportFilename` |
| `database/migrations` | PostgreSQL- and SQLite-compatible schema migrations |
| `database/seeders` | Roles, UAT organization, inventory, and workflow seeders |
| `resources/js/pages` | Inertia Vue 3 pages |
| `resources/js/components` | Reusable UI and domain Vue components |
| `resources/js/lib` | Shared frontend utilities (`echo.ts` singleton, formatters, labels) |
| `resources/views/mail` | Branded PRISM HTML and plain-text email templates |
| `routes` | `web.php`, `api.php`, `settings.php`, `channels.php`, and `console.php` |
| `tests/Feature`, `tests/Unit`, `tests/e2e` | Pest backend tests and Playwright browser tests |
| `docs` | Operations runbooks, installation guides, and improvement reports |

## Documentation

| Guide | What it covers |
| --- | --- |
| [Operations Runbooks](docs/operations/README.md) | Index of deployment, backup/recovery, queues, Redis, logging, and Windows setup |
| [Windows Single-Laptop Installation](docs/operations/WINDOWS_LOCAL_INSTALLATION.md) | Portable professor installation, startup scripts, and controlled updates |
| [Production Deployment Runbook](docs/operations/PRODUCTION_DEPLOYMENT_RUNBOOK.md) | Environment setup, release checklist, supervision, and rollback |
| [Queue Operations](docs/operations/QUEUE_OPERATIONS.md) | Queue topology (`security`, `mail`, `reports`, `default`, `notifications`, `broadcast`), monitoring, and retries |
| [Backup & Disaster Recovery](docs/operations/BACKUP_DISASTER_RECOVERY_RUNBOOK.md) | PostgreSQL dumps, private storage backups, and restore drills |
| [Production Logging](docs/operations/PRODUCTION_LOGGING.md) | Log rotation, centralization, and incident response |
| [Redis Production Migration](docs/operations/REDIS_PRODUCTION_MIGRATION.md) | Moving cache, sessions, and queues from PostgreSQL to Redis |
| [System Improvement Docs](docs/system-improvement/README.md) | Roadmap tracking and Phase 1–7 engineering reports |
| [Enhancement Plan](ENHANCEMENT_IMPLEMENTATION_PLAN.md) | Original 12-item enhancement plan with current completion status |

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| **Blank page or missing styles on VS Code Ports (`devtunnels.ms`)** | Stop `composer run dev`, remove `public/hot`, and run `composer run share` (which builds `public/build` and sets `TRUSTED_PROXIES=*`) |
| **Notifications stuck on "Connecting..."** | Confirm Reverb is running (`php artisan reverb:start --host=0.0.0.0 --port=8080`), rebuild assets (`npm run build`), and verify `VITE_REVERB_*` matches `REVERB_*` in `.env` |
| **Frontend changes not showing up** | Run `npm run dev` during local work or rebuild with `npm run build` |
| **Vite manifest not found** | Run `npm run build` and verify `public/build/manifest.json` exists |
| **Stale config or routes** | Run `php artisan optimize:clear` |
| **Emails or large PDF reports not finishing** | Check that the queue worker includes the `mail` and `reports` queues and inspect `php artisan queue:failed` |
| **PostgreSQL connection error** | Confirm PostgreSQL is running, credentials in `.env` match, and PHP `pdo_pgsql` is enabled |

---

<p align="center">
  <strong>PRISM</strong><br>
  Clear inventory. Accountable assets. Better campus operations.
</p>
