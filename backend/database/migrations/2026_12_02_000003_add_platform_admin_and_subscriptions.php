<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('billing_email');
            $table->string('subscription_status', 20)->default('trial')->after('currency')->index();
            $table->unsignedBigInteger('monthly_fee_centimes')->default(29900)->after('subscription_status');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('email');
            $table->boolean('is_super_admin')->default(false)->after('role')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'is_super_admin']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['phone', 'subscription_status', 'monthly_fee_centimes']);
        });
    }
};
