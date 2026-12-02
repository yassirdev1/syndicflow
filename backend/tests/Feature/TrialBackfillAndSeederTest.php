<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('defaults new tenants to a fourteen day trial unless a date is supplied', function () {
    Carbon::setTestNow('2026-12-02 10:00:00');

    $default = Tenant::create(['name' => 'Default Trial', 'slug' => 'default-trial']);
    $explicit = Tenant::create(['name' => 'Explicit Trial', 'slug' => 'explicit-trial', 'trial_ends_at' => '2027-01-15 00:00:00']);

    expect($default->fresh()->trial_ends_at->toDateString())->toBe('2026-12-16')
        ->and($explicit->fresh()->trial_ends_at->toDateString())->toBe('2027-01-15');

    Carbon::setTestNow();
});

it('backfills legacy trials and normalizes existing user and owner emails', function () {
    $tenantId = DB::table('tenants')->insertGetId([
        'name' => 'Legacy', 'slug' => 'legacy-backfill', 'created_at' => '2026-11-01 09:30:00',
        'updated_at' => '2026-11-01 09:30:00', 'trial_ends_at' => null,
    ]);
    $userId = DB::table('users')->insertGetId([
        'tenant_id' => $tenantId, 'name' => 'Legacy Admin', 'email' => ' LEGACY.ADMIN@EXAMPLE.TEST ',
        'password' => Hash::make('long-password'), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $ownerId = DB::table('owners')->insertGetId([
        'tenant_id' => $tenantId, 'full_name' => 'Legacy Owner', 'email' => ' OWNER@EXAMPLE.TEST ',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $migration = require database_path('migrations/2026_12_02_000006_backfill_trials_and_normalize_emails.php');
    $migration->up();

    expect(DB::table('tenants')->where('id', $tenantId)->value('trial_ends_at'))->toContain('2026-11-15')
        ->and(DB::table('users')->where('id', $userId)->value('email'))->toBe('legacy.admin@example.test')
        ->and(DB::table('owners')->where('id', $ownerId)->value('email'))->toBe('owner@example.test');
});

it('does not overwrite demo tenant subscription status when seeders run again', function () {
    putenv('SUPER_ADMIN_PASSWORD=local-test-seeder-password');
    $_ENV['SUPER_ADMIN_PASSWORD'] = 'local-test-seeder-password';
    $_SERVER['SUPER_ADMIN_PASSWORD'] = 'local-test-seeder-password';

    $this->seed(Database\Seeders\DatabaseSeeder::class);
    $tenant = Tenant::where('slug', 'atlas-syndic')->firstOrFail();
    $tenant->update(['subscription_status' => 'active']);
    $this->seed(Database\Seeders\DatabaseSeeder::class);

    expect($tenant->fresh()->subscription_status)->toBe('active');
});

