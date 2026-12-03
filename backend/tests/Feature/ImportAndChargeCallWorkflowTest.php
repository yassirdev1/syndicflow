<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);
it('imports CSV into its tenant, creates an apportioned call and logs a WhatsApp reminder', function () {
    $tenant = Tenant::create(['name' => 'Atlas CSV', 'slug' => 'atlas-csv']);
    $user = User::create(['tenant_id' => $tenant->id, 'name' => 'Admin CSV', 'email' => 'admin-csv@example.test', 'password' => bcrypt('secure-password'), 'role' => 'admin']);
    $csv = "residence,city,lot_reference,tantiemes,owner_name,email,phone\n".
     "Résidence CSV,Salé,A-01,4000,Amina Test,amina-csv@example.test,0612345678\n".
     "Résidence CSV,Salé,A-02,6000,Youssef Test,youssef-csv@example.test,0623456789\n";
    $this->actingAs($user)->post('/api/v1/import', ['file' => UploadedFile::fake()->createWithContent('lots.csv', $csv)])->assertCreated()->assertJsonPath('imported_rows', 2);
    $res = DB::table('residences')->where('tenant_id', $tenant->id)->first();
    expect((int) $res->total_tantiemes)->toBe(10000)->and(DB::table('lots')->where('tenant_id', $tenant->id)->count())->toBe(2);
    $call = $this->actingAs($user)->postJson('/api/v1/charge-calls', ['residence_id' => $res->id, 'period' => 'Janvier 2027', 'due_date' => '2027-01-31', 'total_amount_centimes' => 10001])->assertCreated();
    expect(array_sum($call->json('allocations')))->toBe(10001);
    $item = DB::table('charge_call_items')->where('tenant_id', $tenant->id)->first();
    $owner = DB::table('owners')->where('tenant_id', $tenant->id)->where('email', 'amina-csv@example.test')->first();
    $reminder = $this->actingAs($user)->postJson('/api/v1/reminders', ['owner_id' => $owner->id, 'charge_call_item_id' => $item->id, 'channel' => 'whatsapp'])->assertOk();
    expect($reminder->json('whatsapp_url'))->toContain('https://wa.me/212612345678')
        ->and(DB::table('reminder_logs')->where('tenant_id', $tenant->id)->count())->toBe(1);
});
