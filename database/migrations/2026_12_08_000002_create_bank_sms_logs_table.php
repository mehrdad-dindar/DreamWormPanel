<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_sms_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->string('sender', 64)->index();
            $table->string('account_number', 64)->nullable()->index();
            $table->string('sms_hash', 64)->unique();
            $table->string('direction', 16)->nullable(); // credit (+) | debit (-)
            $table->unsignedBigInteger('amount_toman')->nullable();
            $table->unsignedBigInteger('balance_toman')->nullable();
            $table->string('sms_jalali_datetime', 32)->nullable();
            $table->date('transaction_date')->nullable()->index();
            $table->text('raw_body');
            $table->string('device_id', 100)->nullable();
            $table->timestamp('device_received_at')->nullable();
            $table->string('status', 32)->default('processed')->index();
            $table->string('error_message', 500)->nullable();
            $table->bigInteger('telegram_chat_id')->nullable();
            $table->unsignedBigInteger('telegram_message_id')->nullable();
            $table->bigInteger('bale_chat_id')->nullable();
            $table->unsignedBigInteger('bale_message_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_sms_logs');
    }
};
