# SyndicFlow

Multi-tenant B2B SaaS for Moroccan syndics de copropriété. Pilot cities: Salé, Rabat, Témara and Casablanca. This is a working local MVP; complete a security, legal and operational review before production deployment.

## Stack
- Backend: Laravel 12 (PHP 8.2+), Sanctum SPA cookie authentication, Socialite dependency ready for Google OAuth.
- Frontend: React, Vite, TypeScript, Tailwind CSS.
- Database: MySQL 8 / XAMPP locally. PHPUnit tests use isolated in-memory SQLite.
- PDF: Dompdf. Excel: browser-side XLSX parsing converted to CSV for tenant-scoped import.
- CI: GitHub Actions for backend tests and frontend build.

## Start locally (Windows / XAMPP)

Terminal 1 — backend:

    cd C:\Users\yassi\OneDrive\Desktop\syndicflow\backend
    php artisan serve --host=localhost --port=8000

Terminal 2 — frontend:

    cd C:\Users\yassi\OneDrive\Desktop\syndicflow\frontend
    npm run dev

Open http://localhost:5173. Backend API: http://localhost:8000/api/v1/health.

## Demo accounts
Both use password SyndicFlow!2026:
- Atlas Syndic (Salé): admin@atlas-syndic.test
- Rabat Gestion (Rabat): admin@rabat-gestion.test

The accounts belong to separate tenants and must never see each other's records. These are local-only demo credentials; replace them before any shared deployment.

## First-time backend setup

    cd backend
    Copy-Item .env.example .env
    composer install
    php artisan key:generate
    # Create the MySQL database "syndicflow" first
    php artisan migrate --seed
    php artisan test
    composer audit

## Implemented workflows
- Sanctum cookie-based login, logout, registration and tenant team accounts (admin, accountant, coproprietaire).
- Dashboard built from persisted charge-call items, allocations and owner/lot relationships.
- Charge calls persisted and distributed by integer tantièmes using deterministic largest remainder; the sum of lot tantièmes must equal the residence total.
- Payment recording with row locking, overpayment prevention, immutable payment/allocation rows and live outstanding balance projection.
- Numbered payment references and generated PDF receipt endpoint.
- CSV and XLSX import for residences, lots, owners and tantièmes.
- WhatsApp wa.me and email mailto reminders; every prepared reminder is logged.
- Tenant-scoped notifications with unread counter and mark-all-read.
- Tenant model scope and policy guardrails; test suite covers tenant isolation and centime allocation.

## CSV/XLSX columns
First worksheet / CSV header:
residence,city,lot_reference,tantiemes,owner_name,email,phone

All rows are imported into the authenticated tenant only. Ensure the lot tantièmes sum matches the residence's total before generating an appel de fonds.

## Financial and tenancy invariants
- All money values are integer MAD centimes. Never use floats for persisted money.
- Payments and payment_allocations are append-only. A correction is a new compensating movement.
- Every tenant-owned record carries tenant_id. Derive it from the authenticated user, never from request payload.
- Validate tenant ownership on every referenced record and scope every read/write by tenant.
- Payment allocations connect a payment to a specific charge_call_item.

## MVP boundaries
Online payments, AG voting and full accounting are deferred until paid-pilot validation. SaaS subscription billing starts with manual bank transfer in MAD.
