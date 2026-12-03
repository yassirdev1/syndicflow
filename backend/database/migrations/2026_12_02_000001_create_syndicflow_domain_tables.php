<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('billing_email')->nullable();
            $t->char('currency', 3)->default('MAD');
            $t->timestamps();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('tenant_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });
        Schema::create('residences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('address')->nullable();
            $t->string('city', 80);
            $t->unsignedInteger('total_tantiemes');
            $t->timestamps();
            $t->index(['tenant_id', 'city']);
        });
        Schema::create('lots', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('residence_id')->constrained()->cascadeOnDelete();
            $t->string('reference', 40);
            $t->unsignedInteger('tantiemes');
            $t->timestamps();
            $t->unique(['residence_id', 'reference']);
            $t->index(['tenant_id', 'residence_id']);
        });
        Schema::create('owners', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('full_name');
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'full_name']);
        });
        Schema::create('lot_owner', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lot_id')->constrained()->cascadeOnDelete();
            $t->foreignId('owner_id')->constrained()->cascadeOnDelete();
            $t->boolean('is_primary')->default(false);
            $t->timestamps();
            $t->unique(['lot_id', 'owner_id']);
        });
        Schema::create('charge_calls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('residence_id')->constrained()->restrictOnDelete();
            $t->string('reference', 50);
            $t->string('period', 30);
            $t->date('due_date');
            $t->unsignedBigInteger('total_amount_centimes');
            $t->string('status', 20)->default('draft');
            $t->timestamp('issued_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'reference']);
        });
        Schema::create('charge_call_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('charge_call_id')->constrained()->cascadeOnDelete();
            $t->foreignId('lot_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('tantiemes_snapshot');
            $t->unsignedBigInteger('amount_centimes');
            $t->unsignedBigInteger('paid_centimes')->default(0);
            $t->timestamps();
            $t->unique(['charge_call_id', 'lot_id']);
            $t->index(['tenant_id', 'lot_id']);
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('owner_id')->constrained()->restrictOnDelete();
            $t->string('reference', 60);
            $t->date('paid_at');
            $t->unsignedBigInteger('amount_centimes');
            $t->string('method', 30)->default('bank_transfer');
            $t->string('status', 20)->default('recorded');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'reference']);
        });
        Schema::create('payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('payment_id')->constrained()->restrictOnDelete();
            $t->foreignId('charge_call_item_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('amount_centimes');
            $t->timestamps();
            $t->unique(['payment_id', 'charge_call_item_id']);
            $t->index(['tenant_id', 'charge_call_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('charge_call_items');
        Schema::dropIfExists('charge_calls');
        Schema::dropIfExists('lot_owner');
        Schema::dropIfExists('owners');
        Schema::dropIfExists('lots');
        Schema::dropIfExists('residences');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tenant_id');
        });
        Schema::dropIfExists('tenants');
    }
};
