<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('bank_name')->default('بانک قرض‌الحسنه مهر ایران');
            $table->string('sender_name', 64)->index();
            $table->string('account_number', 64)->unique();
            $table->string('currency_unit', 16)->default('rial'); // rial | toman
            $table->foreignId('default_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('last_balance_toman')->nullable();
            $table->timestamp('last_sms_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
