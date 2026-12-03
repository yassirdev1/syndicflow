<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 30)->default('admin')->after('tenant_id');
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 50);
            $t->string('title');
            $t->text('message')->nullable();
            $t->json('data')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'read_at']);
        });
        Schema::create('reminder_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('owner_id')->constrained()->restrictOnDelete();
            $t->foreignId('charge_call_item_id')->nullable()->constrained()->nullOnDelete();
            $t->string('channel', 20);
            $t->text('message');
            $t->string('status', 20)->default('prepared');
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_logs');
        Schema::dropIfExists('notifications');
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('role');
        });
    }
};
