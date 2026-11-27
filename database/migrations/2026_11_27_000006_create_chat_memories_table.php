<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_memories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('telegram_id')->index();
            $table->string('role', 16); // user | assistant
            $table->string('hashtag', 32)->nullable();
            $table->text('content');
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['telegram_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_memories');
    }
};
