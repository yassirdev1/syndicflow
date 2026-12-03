<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);
it('never exposes another tenant dashboard records through the API', function () {
    $a = Tenant::create(['name' => 'Tenant A', 'slug' => 'tenant-a']);
    $b = Tenant::create(['name' => 'Tenant B', 'slug' => 'tenant-b']);
    $user = User::create(['tenant_id' => $a->id, 'name' => 'Admin A', 'email' => 'a@example.test', 'password' => bcrypt('secure-password'), 'role' => 'admin']);
    foreach ([[$a->id, 'Résidence A', 'Owner A', 'LOT-A'], [$b->id, 'Résidence B', 'Owner B', 'LOT-B']] as [$tenant,$resName,$ownerName,$lotRef]) {
        $res = DB::table('residences')->insertGetId(['tenant_id' => $tenant, 'name' => $resName, 'city' => 'Salé', 'total_tantiemes' => 10000, 'created_at' => now(), 'updated_at' => now()]);
        $owner = DB::table('owners')->insertGetId(['tenant_id' => $tenant, 'full_name' => $ownerName, 'email' => strtolower(str_replace(' ', '', $ownerName)).'@example.test', 'phone' => '0612345678', 'created_at' => now(), 'updated_at' => now()]);
        $lot = DB::table('lots')->insertGetId(['tenant_id' => $tenant, 'residence_id' => $res, 'reference' => $lotRef, 'tantiemes' => 10000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('lot_owner')->insert(['tenant_id' => $tenant, 'lot_id' => $lot, 'owner_id' => $owner, 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
        $call = DB::table('charge_calls')->insertGetId(['tenant_id' => $tenant, 'residence_id' => $res, 'reference' => 'CALL-'.$tenant, 'period' => 'Décembre 2026', 'due_date' => '2026-12-31', 'total_amount_centimes' => 100000, 'status' => 'issued', 'issued_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('charge_call_items')->insert(['tenant_id' => $tenant, 'charge_call_id' => $call, 'lot_id' => $lot, 'tantiemes_snapshot' => 10000, 'amount_centimes' => 100000, 'paid_centimes' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->actingAs($user)->getJson('/api/v1/dashboard')->assertOk()->assertJsonFragment(['owner' => 'Owner A'])->assertJsonMissing(['owner' => 'Owner B'])->assertJsonMissing(['name' => 'Résidence B']);
});
