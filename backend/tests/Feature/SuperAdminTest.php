<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('protects global platform data from normal tenant admins', function () {
    $tenant = Tenant::create(['name' => 'Cabinet Test', 'slug' => 'cabinet-test']);
    $admin = User::create(['tenant_id' => $tenant->id, 'name' => 'Admin', 'email' => 'admin@test.local', 'password' => Hash::make('long-password'), 'role' => 'admin']);

    $this->actingAs($admin)->getJson('/api/v1/super-admin/overview')->assertForbidden();
});

it('lets platform super admin inspect all tenants and change subscriptions', function () {
    $tenant = Tenant::create([
        'name' => 'Cabinet Demo', 'slug' => 'cabinet-demo', 'billing_email' => 'owner@demo.test',
        'phone' => '0611223344', 'subscription_status' => 'trial', 'monthly_fee_centimes' => 29900,
    ]);
    $tenantAdmin = User::create(['tenant_id' => $tenant->id, 'name' => 'Cabinet Owner', 'email' => 'owner@demo.test', 'password' => Hash::make('long-password'), 'role' => 'admin']);
    $platform = User::create(['tenant_id' => null, 'name' => 'Yassir Ben Yazza', 'email' => 'yassirbenyazza@gmail.com', 'password' => Hash::make('long-password'), 'role' => 'super_admin', 'is_super_admin' => true]);

    $this->actingAs($platform)->getJson('/api/v1/super-admin/overview')
        ->assertOk()
        ->assertJsonPath('stats.tenants', 1)
        ->assertJsonPath('tenants.0.owner_name', 'Cabinet Owner')
        ->assertJsonPath('tenants.0.subscription_status', 'trial');

    $this->patchJson('/api/v1/super-admin/tenants/'.$tenant->id.'/subscription', ['status' => 'active'])
        ->assertOk()->assertJsonPath('tenant.subscription_status', 'active');

    $this->getJson('/api/v1/super-admin/overview')->assertOk()->assertJsonPath('stats.monthly_revenue_centimes', 29900);

    $this->getJson('/api/v1/super-admin/tenants/'.$tenant->id.'/workspace')
        ->assertOk()->assertJsonPath('tenant.name', 'Cabinet Demo')
        ->assertJsonStructure(['users', 'owners', 'residences', 'lots', 'charge_calls', 'payments', 'stats']);

    $this->patchJson('/api/v1/super-admin/tenants/'.$tenant->id.'/subscription', ['status' => 'suspended'])
        ->assertOk()->assertJsonPath('tenant.subscription_status', 'suspended');

    $this->actingAs($tenantAdmin)->getJson('/api/v1/dashboard')->assertForbidden();
});
