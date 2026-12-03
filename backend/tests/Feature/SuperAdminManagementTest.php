<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('returns forbidden for every super admin route to a normal syndic account', function () {
    $tenant = Tenant::create(['name' => 'Cabinet Test', 'slug' => 'cabinet-test']);
    $admin = User::create(['tenant_id' => $tenant->id, 'name' => 'Admin', 'email' => ' ADMIN@TEST.LOCAL ', 'password' => Hash::make('long-password'), 'role' => 'admin']);
    expect($admin->fresh()->email)->toBe('admin@test.local');
    $this->actingAs($admin)->getJson('/api/v1/super-admin/overview')->assertForbidden();
    $this->getJson('/api/v1/super-admin/audit-logs')->assertForbidden();
    $this->postJson('/api/v1/super-admin/tenants', [])->assertForbidden();
    $this->getJson('/api/v1/super-admin/tenants/1')->assertForbidden();
    $this->getJson('/api/v1/super-admin/tenants/1/workspace')->assertForbidden();
    $this->patchJson('/api/v1/super-admin/tenants/1/subscription', ['status' => 'active'])->assertForbidden();
    $this->patchJson('/api/v1/super-admin/tenants/1/plan', [])->assertForbidden();
    $this->deleteJson('/api/v1/super-admin/tenants/1', ['confirmation' => 'ARCHIVER'])->assertForbidden();
});

it('creates normalized syndic accounts with trial dates and an editable plan', function () {
    $platform = User::create(['name' => 'Platform', 'email' => 'platform@test.local', 'password' => Hash::make('long-password'), 'role' => 'super_admin', 'is_super_admin' => true]);
    $response = $this->actingAs($platform)->postJson('/api/v1/super-admin/tenants', [
        'syndic_name' => 'Cabinet Neuf', 'owner_name' => 'Admin Cabinet', 'email' => '  ADMIN@EXAMPLE.TEST ',
        'phone' => '0612345678', 'password' => 'temporary-pass-123', 'plan' => 'pro', 'monthly_price_mad' => 399, 'trial_ends_at' => '2026-12-20',
    ])->assertCreated();
    $tenantId = $response->json('tenant.id');
    expect(User::where('email', 'admin@example.test')->exists())->toBeTrue();
    $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'billing_email' => 'admin@example.test', 'plan' => 'pro', 'monthly_fee_centimes' => 39900]);
    $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenantId, 'action' => 'tenant.created']);
    $this->patchJson('/api/v1/super-admin/tenants/'.$tenantId.'/plan', ['plan' => 'business', 'monthly_price_mad' => 599, 'trial_ends_at' => '2026-12-31'])
        ->assertOk()->assertJsonPath('tenant.plan', 'business');
});

it('audits tenant inspection and archives tenants with soft deletes', function () {
    $platform = User::create(['name' => 'Platform', 'email' => 'platform2@test.local', 'password' => Hash::make('long-password'), 'role' => 'super_admin', 'is_super_admin' => true]);
    $tenant = Tenant::create(['name' => 'Cabinet Demo', 'slug' => 'cabinet-demo']);
    $this->actingAs($platform)->getJson('/api/v1/super-admin/tenants/'.$tenant->id)->assertOk()->assertJsonPath('tenant.id', $tenant->id);
    $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'action' => 'tenant.inspected']);
    $this->getJson('/api/v1/super-admin/overview')->assertOk()->assertJsonCount(1, 'tenants');
    $this->getJson('/api/v1/super-admin/audit-logs')->assertOk()->assertJsonCount(1, 'logs')->assertJsonPath('logs.0.action', 'tenant.inspected');
    $this->deleteJson('/api/v1/super-admin/tenants/'.$tenant->id, ['confirmation' => 'ARCHIVER'])->assertOk();
    expect(Tenant::withTrashed()->find($tenant->id)?->trashed())->toBeTrue();
    $this->getJson('/api/v1/super-admin/overview')->assertJsonCount(0, 'tenants');
});
