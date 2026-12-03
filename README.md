# SyndicFlow

**Multi-tenant Copropriété SaaS for Moroccan property managers (syndics).**

SyndicFlow is a web platform for Moroccan syndic offices to manage residences, lots, copropriétaires, charge calls and payments in one tenant-isolated workspace. It addresses a familiar operational problem: residence information, Excel files, payment follow-up and owner communication are often scattered across spreadsheets and manual processes. SyndicFlow brings those workflows together while preserving a separate data boundary for each syndic.

> **Project status:** Working local MVP with desktop web and installable PWA experiences. Pilot-market context: Salé, Rabat, Témara and Casablanca. Complete security, legal, privacy and operational reviews before handling real customer data or deploying to production.

## Product Screenshots

### Desktop Web

| Workspace | Preview |
|---|---|
| **Super Admin — tenant inspection** | ![Super Admin tenant inspection](docs/screenshots/web-super-admin-inspection.jpg) |
| **Syndic dashboard** | ![Syndic dashboard](docs/screenshots/web-dashboard.jpg) |
| **Super Admin — platform overview** | ![Super Admin overview](docs/screenshots/web-super-admin-overview.jpg) |
| **Plan management modal** | ![Plan management modal](docs/screenshots/web-plan-modal.jpg) |
| **Copropriétaires directory** | ![Copropriétaires directory](docs/screenshots/web-coproprietaires.jpg) |
| **Appels de fonds and payments** | ![Charge calls and payments](docs/screenshots/web-appels-paiements.jpg) |
| **Platform audit logs** | ![Audit logs](docs/screenshots/web-audit-logs.jpg) |

### Mobile PWA — iPhone / Android

The mobile screenshots show the responsive interface at phone-sized viewports. SyndicFlow includes PWA install metadata and a service worker; API and Sanctum requests remain network-only.

| Mobile experience | Preview |
|---|---|
| **Sign-in screen** | ![Mobile login](docs/screenshots/mobile-login.jpg) |
| **Super Admin workspace** | ![Mobile Super Admin](docs/screenshots/mobile-super-admin.jpg) |
| **Residence ledger** | ![Mobile residence ledger](docs/screenshots/mobile-residence-ledger.jpg) |
| **Mobile filters** | ![Mobile filters](docs/screenshots/mobile-filters.jpg) |
| **Navigation drawer** | ![Mobile navigation drawer](docs/screenshots/mobile-navigation-drawer.jpg) |
| **Syndic dashboard** | ![Mobile dashboard](docs/screenshots/mobile-dashboard.jpg) |

## Core Features

- **Multi-tenancy:** isolated syndic workspaces, tenant-scoped records, tenant-aware policies and cross-tenant access tests.
- **Residence and lot management:** residences, lots, owners, occupancy details and tantièmes, with CSV/XLSX import workflows.
- **Centimes ledger:** MAD amounts stored as integer centimes; payment allocations and outstanding balances are calculated without floating-point persistence.
- **Appels de fonds:** charge-call creation and deterministic distribution by lot tantièmes, including largest-remainder handling.
- **Payments and PDF receipts:** payment recording, allocation history, numbered references and downloadable receipt PDFs.
- **Owner follow-up:** WhatsApp and email reminder links, with prepared reminders logged by the application.
- **Suivi par Résidence:** residence-level view of lots, owners/occupants, payment status, due amounts and receipts.
- **Super Admin:** platform-wide tenant overview, trial/subscription and plan management, tenant inspection and audit logs.
- **Team access:** tenant team roles for syndic administration, accounting and copropriétaire access.
- **Installable PWA:** responsive phone layouts, app manifest, branded icons and offline fallback; API/auth endpoints are not cached.

## Tech Stack

| Layer | Technologies |
|---|---|
| Backend | PHP 8.2+, Laravel 12, Sanctum 4 |
| Frontend | React, TypeScript, Vite, Tailwind CSS |
| Data | MySQL 8, Eloquent ORM |
| Authentication | Sanctum SPA cookie authentication |
| UI data/forms | TanStack Query, React Hook Form, Zod |
| Documents/import | Dompdf, browser-side XLSX parsing |
| Quality | Pest, PHPUnit, Larastan/PHPStan, Laravel Pint |
| Delivery | GitHub Actions; Docker Compose, Nginx, PHP-FPM, MySQL and Redis infrastructure |

## Architecture Overview

SyndicFlow uses a single relational database with tenant ownership enforced at multiple layers. Tenant-owned rows carry `tenant_id`; the authenticated membership determines tenant context, and policies/service boundaries validate referenced records. The browser must never be trusted to choose its own tenant.

Financial records use integer MAD centimes. Payments and allocations are append-only; corrections should be represented as compensating movements rather than rewriting financial history.

The backend exposes a Laravel API consumed by the React SPA. Sanctum cookie authentication is configured for same-origin API access, including HTTPS tunnel deployments. The PWA service worker uses network-only handling for `/api/**` and `/sanctum/**`.

### Architecture Decision Records

- [ADR 0001 — Single database with tenant_id isolation](docs/adr/0001-multi-tenancy.md)
- [ADR 0002 — Integer-centime financial amounts and append-only movements](docs/adr/0002-financial-precision.md)
- [ADR 0003 — Validate the thin slice before expanding scope](docs/adr/0003-thin-slice.md)
- [ADR 0004 — Laravel version and dependency security](docs/adr/0004-laravel-security.md)

## Local Development Setup

### Prerequisites

- PHP 8.2 or newer with the Laravel-required extensions
- Composer 2
- Node.js 22 and npm
- MySQL 8
- Git

### 1. Backend

Open PowerShell from the repository root:

```powershell
cd backend
Copy-Item .env.example .env
composer install
php artisan key:generate
```

Create a MySQL database named `syndicflow`, then configure `backend/.env` with the local database credentials. Set the required local `SUPER_ADMIN_PASSWORD` before seeding; do not commit `.env` or real credentials.

```powershell
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8000
```

The API health endpoint is available at `http://127.0.0.1:8000/api/v1/health`.

### 2. Frontend

In a second terminal:

```powershell
cd frontend
npm ci
npm run dev
```

Open [http://localhost:5173](http://localhost:5173). Keep `VITE_API_URL` empty for same-origin relative API paths through the Vite proxy during local development. Do not replace the working proxy configuration with a phone-localhost URL.

### 3. Tests and quality checks

Backend feature tests use an isolated SQLite test database:

```powershell
cd backend
php artisan test
composer audit
composer lint
composer analyse
```

Frontend checks:

```powershell
cd frontend
npm ci
npm run lint
npm run build
```

**Verified project snapshot:** 21 Pest tests passed (119 assertions) in the latest recorded local run; the frontend production build completed successfully. Larastan is included as a development dependency and can be run with `composer analyse`. GitHub Actions workflows separately run backend tests/security audit and frontend install/audit/build on relevant changes.

## Docker Compose (Backend Infrastructure)

The supplied Compose stack runs PHP-FPM, Nginx, MySQL 8.4 and Redis. It serves the Laravel backend/API through Nginx on port 8080; the Vite frontend is still started separately using the frontend instructions above.

1. Create `backend/.env` from `.env.example` and set the database host to `mysql`, database name `syndicflow`, user `syndicflow`, and the same password supplied as `DB_PASSWORD` to Compose.
2. From the repository root, start the services:

```powershell
docker compose -f infra/docker-compose.yml up -d --build
docker compose -f infra/docker-compose.yml exec app composer install
docker compose -f infra/docker-compose.yml exec app php artisan key:generate
docker compose -f infra/docker-compose.yml exec app php artisan migrate --seed
```

3. Check the Laravel API through [http://localhost:8080](http://localhost:8080) and run the Vite frontend separately.

Compose defaults are for local development only. Replace all default credentials, configure HTTPS, trusted proxy/session/CORS settings, backups, monitoring and a production frontend hosting strategy before deployment.

## Local Demo Accounts

| Tenant | Email | Password |
|---|---|---|
| Atlas Syndic (Salé) | `admin@atlas-syndic.test` | `SyndicFlow!2026` |
| Rabat Gestion (Rabat) | `admin@rabat-gestion.test` | `SyndicFlow!2026` |

These are local seeded demo accounts only. They belong to separate tenants and are intended to demonstrate tenant isolation. Never reuse these credentials in a shared or production environment. The Super Admin password is supplied locally through `SUPER_ADMIN_PASSWORD` and is intentionally not documented here.

## Data and Financial Invariants

- Persist monetary values as integer MAD centimes; do not persist floats.
- Allocate charge calls using integer arithmetic and deterministic remainder distribution.
- Payments and payment allocations are append-only; correct mistakes with compensating entries.
- Every tenant-owned record must be scoped by the authenticated tenant.
- Derive tenant identity from authenticated membership, never from a client-supplied `tenant_id`.
- Validate tenant ownership for every referenced record and every read/write boundary.

## Current Scope and Roadmap Boundaries

The current MVP focuses on residence/lot management, calls for funds, payment recording, receipt generation, reminders and platform administration. Online payment processing, AG voting and full accounting are intentionally deferred until paid-pilot validation and the required legal/operational review.

## Repository Layout

```text
backend/             Laravel API, models, policies, migrations and Pest tests
frontend/            React SPA, PWA assets and responsive UI
docs/adr/            Architecture Decision Records
docs/screenshots/    Optimized desktop and mobile product screenshots
infra/               Docker Compose, Nginx and PHP-FPM configuration
.github/workflows/   Backend and frontend CI workflows
```

---

Built as a Moroccan B2B SaaS MVP focused on secure syndic operations, financial traceability and a practical mobile experience.
