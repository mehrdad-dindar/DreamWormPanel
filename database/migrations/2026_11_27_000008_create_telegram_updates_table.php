<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_updates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('update_id')->unique();
            $table->unsignedBigInteger('message_id')->nullable()->index();
            $table->bigInteger('chat_id')->nullable();
            $table->unsignedBigInteger('telegram_user_id')->nullable();
            $table->string('hashtag', 32)->nullable();
            $table->string('status', 24)->default('queued')->index(); // queued, processing, processed, ignored, failed
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_updates');
    }
};
