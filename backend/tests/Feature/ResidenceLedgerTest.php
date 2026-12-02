<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('returns a residence ledger with renter, exact payment date, method and receipt number', function () {
    $tenant = Tenant::create(['name' => 'Atlas Ledger', 'slug' => 'atlas-ledger']);
    $admin = User::create(['tenant_id' => $tenant->id, 'name' => 'Syndic Admin', 'email' => 'ledger-admin@test.local', 'password' => Hash::make('long-password'), 'role' => 'admin']);
    $residence = DB::table('residences')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Résidence Al Waha', 'city' => 'Salé', 'total_tantiemes' => 10000, 'created_at' => now(), 'updated_at' => now()]);
    $owner = DB::table('owners')->insertGetId(['tenant_id' => $tenant->id, 'full_name' => 'Amina Owner', 'email' => 'owner-ledger@test.local', 'phone' => '0612345678', 'created_at' => now(), 'updated_at' => now()]);
    $lot = DB::table('lots')->insertGetId(['tenant_id' => $tenant->id, 'residence_id' => $residence, 'reference' => 'A-03', 'tantiemes' => 10000, 'occupancy_status' => 'rented', 'renter_name' => 'Karim Renter', 'renter_phone' => '0678123456', 'renter_email' => 'renter-ledger@test.local', 'payer_type' => 'renter', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('lot_owner')->insert(['tenant_id' => $tenant->id, 'lot_id' => $lot, 'owner_id' => $owner, 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
    $call = DB::table('charge_calls')->insertGetId(['tenant_id' => $tenant->id, 'residence_id' => $residence, 'reference' => 'CALL-LEDGER-01', 'period' => 'Novembre 2026', 'due_date' => '2026-11-30', 'total_amount_centimes' => 100000, 'status' => 'issued', 'issued_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $item = DB::table('charge_call_items')->insertGetId(['tenant_id' => $tenant->id, 'charge_call_id' => $call, 'lot_id' => $lot, 'tantiemes_snapshot' => 10000, 'amount_centimes' => 100000, 'paid_centimes' => 50000, 'created_at' => now(), 'updated_at' => now()]);
    $payment = DB::table('payments')->insertGetId(['tenant_id' => $tenant->id, 'owner_id' => $owner, 'reference' => 'PAY-LEDGER-0001', 'paid_at' => '2026-11-22', 'amount_centimes' => 50000, 'method' => 'cash', 'payer_type' => 'renter', 'paid_by_name' => 'Karim Renter', 'paid_by_phone' => '0678123456', 'status' => 'recorded', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('payment_allocations')->insert(['tenant_id' => $tenant->id, 'payment_id' => $payment, 'charge_call_item_id' => $item, 'amount_centimes' => 50000, 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($admin)->getJson('/api/v1/residences/'.$residence.'/ledger')
        ->assertOk()
        ->assertJsonPath('stats.total_lots', 1)
        ->assertJsonPath('stats.rented', 1)
        ->assertJsonPath('stats.collected_centimes', 50000)
        ->assertJsonPath('stats.remaining_centimes', 50000)
        ->assertJsonPath('lots.0.renter_name', 'Karim Renter')
        ->assertJsonPath('lots.0.payer_type', 'renter')
        ->assertJsonPath('lots.0.paid_at', '2026-11-22')
        ->assertJsonPath('lots.0.method', 'cash')
        ->assertJsonPath('lots.0.receipt_number', 'PAY-LEDGER-0001')
        ->assertJsonPath('lots.0.payer_name', 'Karim Renter');

    $reminder = $this->actingAs($admin)->postJson('/api/v1/reminders', [
        'owner_id' => $owner, 'charge_call_item_id' => $item, 'channel' => 'whatsapp',
    ])->assertOk();
    expect($reminder->json('whatsapp_url'))->toStartWith('https://wa.me/212678123456?text=');

    $this->actingAs($admin)->patchJson('/api/v1/lots/'.$lot.'/occupancy', [
        'occupancy_status' => 'rented', 'renter_name' => 'Nadia New', 'renter_phone' => '0666000000',
        'renter_email' => 'nadia@test.local', 'payer_type' => 'owner',
    ])->assertOk();

    $this->actingAs($admin)->getJson('/api/v1/residences/'.$residence.'/ledger')
        ->assertOk()->assertJsonPath('lots.0.renter_name', 'Nadia New')
        ->assertJsonPath('lots.0.payer_type', 'owner');
});

it('allows platform super admins to inspect a ledger but blocks cross-tenant syndic access', function () {
    $tenantA = Tenant::create(['name' => 'Tenant A', 'slug' => 'tenant-ledger-a']);
    $tenantB = Tenant::create(['name' => 'Tenant B', 'slug' => 'tenant-ledger-b']);
    $adminA = User::create(['tenant_id' => $tenantA->id, 'name' => 'Admin A', 'email' => 'admin-a-ledger@test.local', 'password' => Hash::make('long-password'), 'role' => 'admin']);
    $platform = User::create(['tenant_id' => null, 'name' => 'Platform', 'email' => 'platform-ledger@test.local', 'password' => Hash::make('long-password'), 'role' => 'super_admin', 'is_super_admin' => true]);
    $residence = DB::table('residences')->insertGetId(['tenant_id' => $tenantB->id, 'name' => 'Tenant B Residence', 'city' => 'Rabat', 'total_tantiemes' => 0, 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($adminA)->getJson('/api/v1/residences/'.$residence.'/ledger')->assertNotFound();
    $this->actingAs($platform)->getJson('/api/v1/residences/'.$residence.'/ledger')
        ->assertOk()->assertJsonPath('residence.name', 'Tenant B Residence');
});
