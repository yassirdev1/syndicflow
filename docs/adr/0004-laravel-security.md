# ADR 0004: Laravel version and dependency security

- Status: Accepted
- Context: The initial Laravel 11 constraint was blocked by Composer security advisories. PHP 8.2.12 is the installed local runtime.
- Decision: Upgrade to Laravel 12 with the current compatible patched release selected by Composer. Keep Composer's insecure-package blocking enabled. Sanctum 4 handles SPA cookie authentication; Socialite is included for a later configured Google OAuth flow.
- Verification: Composer resolved Laravel 12.75.0 and Sanctum 4.5.0; composer audit reported no security vulnerability advisories.
- Consequences: Laravel 12 is the supported baseline for this repository; keep composer.lock committed and run Composer audit in CI.
