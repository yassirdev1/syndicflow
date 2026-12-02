# SyndicFlow API

Laravel 12 REST API, Sanctum SPA cookie auth, MySQL 8 and Dompdf.

## Local setup (Windows / XAMPP)

    Copy-Item .env.example .env
    composer install
    php artisan key:generate
    # Create database syndicflow in MySQL
    php artisan migrate --seed
    php artisan test

Start API: php artisan serve --host=localhost --port=8000

## Seeded accounts
- admin@atlas-syndic.test / SyndicFlow!2026
- admin@rabat-gestion.test / SyndicFlow!2026
- compta@atlas-syndic.test / SyndicFlow!2026

## API
- POST /api/v1/login and /api/v1/register
- POST /api/v1/logout; GET /api/v1/me
- GET /api/v1/dashboard
- POST /api/v1/charge-calls
- POST /api/v1/payments; GET /api/v1/payments/{id}/receipt
- POST /api/v1/import
- POST /api/v1/reminders
- GET /api/v1/notifications; POST /api/v1/notifications/read-all
- GET /api/v1/team; POST /api/v1/team

Money is integer centimes. Payment and allocation records are append-only. Every tenant-owned endpoint derives tenant_id from the authenticated user and validates all referenced records against that tenant.
