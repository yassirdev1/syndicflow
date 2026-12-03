<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);
it('records a payment allocation, prevents overpayment and renders a PDF receipt', function () {
    $tenant = Tenant::create(['name' => 'Atlas Test', 'slug' => 'atlas-test']);
    $user = User::create(['tenant_id' => $tenant->id, 'name' => 'Admin', 'email' => 'admin-pay@example.test', 'password' => bcrypt('secure-password'), 'role' => 'admin']);
    $res = DB::table('residences')->insertGetId(['tenant_id' => $tenant->id, 'name' => 'Résidence Test', 'city' => 'Salé', 'total_tantiemes' => 10000, 'created_at' => now(), 'updated_at' => now()]);
    $owner = DB::table('owners')->insertGetId(['tenant_id' => $tenant->id, 'full_name' => 'Owner Test', 'email' => 'owner-pay@example.test', 'phone' => '0612345678', 'created_at' => now(), 'updated_at' => now()]);
    $lot = DB::table('lots')->insertGetId(['tenant_id' => $tenant->id, 'residence_id' => $res, 'reference' => 'A-01', 'tantiemes' => 10000, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('lot_owner')->insert(['tenant_id' => $tenant->id, 'lot_id' => $lot, 'owner_id' => $owner, 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
    $call = DB::table('charge_calls')->insertGetId(['tenant_id' => $tenant->id, 'residence_id' => $res, 'reference' => 'CALL-PAY-TEST', 'period' => 'Décembre 2026', 'due_date' => '2026-12-31', 'total_amount_centimes' => 100000, 'status' => 'issued', 'issued_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $item = DB::table('charge_call_items')->insertGetId(['tenant_id' => $tenant->id, 'charge_call_id' => $call, 'lot_id' => $lot, 'tantiemes_snapshot' => 10000, 'amount_centimes' => 100000, 'paid_centimes' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $response = $this->actingAs($user)->postJson('/api/v1/payments', ['charge_call_item_id' => $item, 'amount_centimes' => 30000, 'method' => 'bank_transfer', 'paid_at' => now()->toDateString()]);
    $response->assertCreated();
    $paymentId = $response->json('payment.id');
    expect(DB::table('payments')->where('id', $paymentId)->value('amount_centimes'))->toBe(30000)
        ->and(DB::table('payment_allocations')->where('payment_id', $paymentId)->sum('amount_centimes'))->toBe(30000)
        ->and((int) DB::table('charge_call_items')->where('id', $item)->value('paid_centimes'))->toBe(30000);
    $this->actingAs($user)->postJson('/api/v1/payments', ['charge_call_item_id' => $item, 'amount_centimes' => 80000, 'method' => 'bank_transfer', 'paid_at' => now()->toDateString()])->assertUnprocessable();
    $this->actingAs($user)->get('/api/v1/payments/'.$paymentId.'/receipt')->assertOk()->assertHeader('content-type', 'application/pdf');
});
