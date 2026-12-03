<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tenants')->whereNull('trial_ends_at')->orderBy('id')->chunkById(200, function ($tenants): void {
            foreach ($tenants as $tenant) {
                DB::table('tenants')->where('id', $tenant->id)->update([
                    'trial_ends_at' => Carbon::parse($tenant->created_at)->addDays(14),
                ]);
            }
        });

        foreach (['users', 'owners'] as $table) {
            DB::table($table)->whereNotNull('email')->update([
                'email' => DB::raw('LOWER(TRIM(email))'),
            ]);
        }
    }

    public function down(): void
    {
        // Data normalization and trial-date backfills are intentionally irreversible.
    }
};
