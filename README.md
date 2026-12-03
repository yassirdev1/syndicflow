# SyndicFlow

[![CI](https://github.com/yassirdev1/syndicflow/actions/workflows/ci.yml/badge.svg)](https://github.com/yassirdev1/syndicflow/actions/workflows/ci.yml) [![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)](https://laravel.com/) [![React](https://img.shields.io/badge/React-19-149ECA?logo=react&logoColor=white)](https://react.dev/) [![TypeScript](https://img.shields.io/badge/TypeScript-7-3178C6?logo=typescript&logoColor=white)](https://www.typescriptlang.org/) [![PWA](https://img.shields.io/badge/PWA-installable-5A0FC8)](https://web.dev/explore/progressive-web-apps)

**A multi-tenant property-management workspace for Moroccan syndic offices.** SyndicFlow brings residence and lot records, charge calls, payments and owner follow-up into one tenant-scoped web application with an installable mobile PWA.

> **Project status:** Portfolio / MVP project. The repository includes local development and test infrastructure; it is not presented as a security-audited or production-operated SaaS. Complete deployment, privacy, backup, monitoring and security reviews before processing real customer data.

## Screenshots

### Desktop

| Syndic dashboard | Super Admin overview |
|---|---|
| ![Syndic dashboard](docs/screenshots/web-dashboard.jpg) | ![Super Admin overview](docs/screenshots/web-super-admin-overview.jpg) |

| Residence and payments | Tenant inspection |
|---|---|
| ![Appels and payments](docs/screenshots/web-appels-paiements.jpg) | ![Tenant inspection](docs/screenshots/web-super-admin-inspection.jpg) |

### Mobile PWA

| Mobile dashboard | Residence ledger | Super Admin |
|---|---|---|
| ![Mobile dashboard](docs/screenshots/mobile-dashboard.jpg) | ![Mobile residence ledger](docs/screenshots/mobile-residence-ledger.jpg) | ![Mobile Super Admin](docs/screenshots/mobile-super-admin.jpg) |

Additional captures are available in [`docs/screenshots/`](docs/screenshots/).

## Implemented capabilities

The following capabilities are represented by the current API routes, controllers, models, migrations, frontend and feature tests:

- **Tenant workspaces:** tenant-linked records, tenant-aware access controls and cross-tenant isolation tests.
- **Residence and lot operations:** create residences and lots, manage occupancy, and import residence data from CSV/XLSX.
- **Charge calls:** generate calls and allocate charges across lots using tanti?mes.
- **Payments and receipts:** record payments, allocate them to charge-call items, and render receipt PDFs.
- **Residence ledger:** view residence-level lot, occupancy and payment information.
- **Owner follow-up:** prepare WhatsApp/email reminders and track application notifications.
- **Team access:** authenticated team-member management within a tenant workspace.
- **Platform administration:** Super Admin overview, tenant creation and inspection, subscription/plan changes, archiving and audit logs.
- **Installable PWA:** manifest, branded app icons, service worker and offline fallback. API and Sanctum routes are excluded from service-worker caching.

## Technology

| Area | Implementation |
|---|---|
| API | PHP 8.2+, Laravel 12, Laravel Sanctum |
| Web client | React 19, TypeScript, Vite 8, Tailwind CSS 4 |
| Client data / UI | TanStack Query, Lucide React, Recharts |
| Import | `read-excel-file` |
| Persistence | MySQL (development/test configuration also supports SQLite) |
| PDF | Dompdf |
| Quality | Pest 3, PHPUnit 11, Laravel Pint, Larastan / PHPStan, Oxlint, TypeScript |
| Local infrastructure | Docker Compose, Nginx, PHP-FPM, MySQL 8.4 and Redis |
| CI | GitHub Actions; Dependabot configuration |

## Architecture at a glance

- `backend/` is a Laravel JSON API. Authenticated browser sessions use Sanctum; tenant-only routes are grouped behind tenant subscription middleware, while platform routes require Super Admin authorization.
- `frontend/` is a React SPA. Its Vite development and preview servers proxy `/api` and `/sanctum` to the local Laravel server; same-origin relative API paths also support tunnel and reverse-proxy deployments.
- Tenant ownership is represented through `tenant_id` relationships and enforced by application authorization/scoping. Financial amounts are persisted as integer centimes.
- The PWA service worker uses network-only handling for `/api/**` and `/sanctum/**`; application API responses and authentication endpoints are not treated as offline cache data.

### Repository layout

```text
backend/
  app/                 Controllers, middleware, models, policies and services
  database/            Migrations, factories and seeders
  routes/              API and web routes
  tests/               Pest feature and unit tests
frontend/
  src/                 React application, API client and UI components
  public/              PWA icons and offline fallback
  vite.config.ts       Vite, PWA plugin and local API proxies
docs/
  adr/                 Architecture decision records
  screenshots/         Desktop and mobile product captures
infra/
  docker-compose.yml   Local PHP-FPM, Nginx, MySQL and Redis stack
  nginx/               Nginx virtual-host configuration
  php/                 PHP-FPM image definition
.github/
  workflows/           Continuous integration
```

Architecture decisions: [multi-tenancy](docs/adr/0001-multi-tenancy.md) ? [financial precision](docs/adr/0002-financial-precision.md) ? [thin-slice delivery](docs/adr/0003-thin-slice.md) ? [Laravel security](docs/adr/0004-laravel-security.md).

## Requirements

- PHP 8.2+ with Laravel-required extensions (including PDO SQLite for tests and PDO MySQL for MySQL)
- Composer 2
- Node.js 22 and npm
- MySQL 8 for the standard local backend setup
- Git
- Docker Desktop / Docker Engine only if using the optional Compose stack

## Local development

Commands below use PowerShell from the repository root.

### 1. Configure the backend

```powershell
Set-Location backend
Copy-Item .env.example .env
composer install
php artisan key:generate
```

Edit `backend/.env` and set your local database connection plus strong, unique `SUPER_ADMIN_PASSWORD` and `DEMO_USER_PASSWORD` values. Create the configured MySQL database before migrating. Keep `.env` private; never commit it or paste real credentials into issue reports.

```powershell
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

The API health check is `http://127.0.0.1:8000/api/v1/health`.

### 2. Configure and run the frontend

In a second terminal:

```powershell
Set-Location frontend
Copy-Item .env.example .env
npm ci
npm run dev
```

Open `http://127.0.0.1:5173`. For the local Vite proxy, leave `VITE_API_URL` empty. Do not set it to `127.0.0.1` when opening the site from a phone; the browser should use same-origin `/api` and `/sanctum` paths.

### 3. Quality checks

Backend, from `backend/`:

```powershell
composer lint       # Laravel Pint, check-only
composer analyse    # Larastan / PHPStan
composer test       # Pest / PHPUnit
composer audit      # Composer dependency advisories
```

Frontend, from `frontend/`:

```powershell
npm ci
npm run lint        # Oxlint
npm run typecheck   # TypeScript project build check
npm run build       # Typecheck + Vite production build
npm audit --audit-level=high
```

The CI workflow runs the same lint, static-analysis, test, dependency-audit and production-build stages on pushes and pull requests.

## Docker Compose (optional backend stack)

The supplied Compose file starts the Laravel PHP-FPM container, Nginx, MySQL 8.4 and Redis. The React/Vite frontend is run separately with the frontend instructions above.

1. Copy the root Compose variables template and set unique local-only passwords:

```powershell
Copy-Item .env.example .env
```

2. Create/configure `backend/.env` from `backend/.env.example`. Set `DB_HOST=mysql`, `DB_DATABASE=syndicflow`, `DB_USERNAME=syndicflow` and `DB_PASSWORD` to the same value as the root Compose `DB_PASSWORD`. Set a unique `DB_ROOT_PASSWORD` in the root `.env`. Set both backend seeder passwords in `backend/.env` before running `db:seed`.
3. Start the backend infrastructure from the repository root:

```powershell
docker compose -f infra/docker-compose.yml up -d --build
docker compose -f infra/docker-compose.yml exec app composer install
docker compose -f infra/docker-compose.yml exec app php artisan key:generate
docker compose -f infra/docker-compose.yml exec app php artisan migrate --seed
```

Nginx exposes the API on `http://localhost:8080`; MySQL and Redis are published on local ports `3307` and `6380`. This Compose setup is for local development, not a complete production deployment. Production requires hardened secrets, HTTPS, secure proxy/session configuration, persistent storage, backups, monitoring and a frontend hosting/reverse-proxy plan.

## Configuration and secrets

- `backend/.env.example` documents Laravel, database, session, mail, Sanctum and Super Admin configuration keys with local placeholders.
- `frontend/.env.example` documents the optional `VITE_API_URL`; keep it empty for same-origin Vite proxy usage.
- Root `.env.example` contains only local Docker Compose database password variables.
- `.env` files, dependency directories, caches, logs and build outputs are ignored by Git. Never store production secrets in Vite `VITE_*` variables because they are exposed to the browser bundle.

## Security and financial invariants

- Resolve tenant context from the authenticated user/session, not from a client-supplied tenant identifier.
- Keep tenant-owned reads and writes tenant-scoped and validate referenced records at authorization boundaries.
- Persist MAD values as integer centimes; avoid floating-point persistence for money.
- Treat payment allocations as auditable financial records; use corrective entries rather than silently rewriting historical movements.
- Keep API and Sanctum traffic network-only in the service worker.

## Scope

This repository is an MVP/portfolio implementation. Features such as online payment processing, electronic voting, full statutory accounting, production-grade observability and managed backup/restore are not claimed as implemented here. Review the current routes, tests and ADRs when assessing scope.

## License

The backend Composer project declares the MIT license. A repository-wide license file should be added before treating the entire multi-language repository as formally licensed.
