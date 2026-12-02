<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('lots', function (Blueprint $table): void {
            $table->string('occupancy_status', 24)->default('owner_occupied')->after('tantiemes');
            $table->string('renter_name')->nullable()->after('occupancy_status');
            $table->string('renter_phone', 40)->nullable()->after('renter_name');
            $table->string('renter_email')->nullable()->after('renter_phone');
            $table->string('payer_type', 16)->default('owner')->after('renter_email');
        });
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('payer_type', 16)->default('owner')->after('method');
            $table->string('paid_by_name')->nullable()->after('payer_type');
            $table->string('paid_by_phone', 40)->nullable()->after('paid_by_name');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn(['payer_type', 'paid_by_name', 'paid_by_phone']);
        });
        Schema::table('lots', function (Blueprint $table): void {
            $table->dropColumn(['occupancy_status', 'renter_name', 'renter_phone', 'renter_email', 'payer_type']);
        });
    }
};
