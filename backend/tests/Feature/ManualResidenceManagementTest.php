<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('allows a syndic admin to create a residence and manually add a lot with its owner', function () {
    $tenant = Tenant::create(['name' => 'ERRAHMA', 'slug' => 'errahma']);
    $admin = User::create(['tenant_id' => $tenant->id, 'name' => 'Syndic Admin', 'email' => 'errahma-admin@test.local', 'password' => Hash::make('long-password'), 'role' => 'admin']);

    $residence = $this->actingAs($admin)->postJson('/api/v1/residences', [
        'name' => 'Résidence Al Amal', 'city' => 'Salé', 'address' => 'Hay Rahma',
    ])->assertCreated()->assertJsonPath('residence.name', 'Résidence Al Amal');

    $residenceId = $residence->json('residence.id');
    $this->postJson('/api/v1/lots', [
        'residence_id' => $residenceId, 'reference' => 'A-01', 'tantiemes' => 850,
        'owner_name' => 'Amina El Amrani', 'owner_email' => ' AMINA@EXAMPLE.TEST ', 'owner_phone' => '0612345678',
    ])->assertCreated()->assertJsonPath('lot.reference', 'A-01');

    expect(DB::table('residences')->where('id', $residenceId)->value('total_tantiemes'))->toBe(850);
    $ownerId = DB::table('owners')->where('tenant_id', $tenant->id)->where('email', 'amina@example.test')->value('id');
    expect($ownerId)->not->toBeNull();
    $this->assertDatabaseHas('lot_owner', ['tenant_id' => $tenant->id, 'owner_id' => $ownerId]);
    $this->actingAs($admin)->getJson('/api/v1/residences/'.$residenceId.'/ledger')
        ->assertOk()->assertJsonPath('stats.total_lots', 1)->assertJsonPath('lots.0.owner_name', 'Amina El Amrani');
});

it('prevents a syndic from creating lots in another tenant residence', function () {
    $tenantA = Tenant::create(['name' => 'A', 'slug' => 'manual-a']);
    $tenantB = Tenant::create(['name' => 'B', 'slug' => 'manual-b']);
    $adminA = User::create(['tenant_id' => $tenantA->id, 'name' => 'Admin A', 'email' => 'manual-a@test.local', 'password' => Hash::make('long-password'), 'role' => 'admin']);
    $residenceB = DB::table('residences')->insertGetId([
        'tenant_id' => $tenantB->id, 'name' => 'Private Residence', 'city' => 'Rabat',
        'total_tantiemes' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($adminA)->postJson('/api/v1/lots', [
        'residence_id' => $residenceB, 'reference' => 'X-01', 'tantiemes' => 100,
        'owner_name' => 'Someone',
    ])->assertNotFound();
});

