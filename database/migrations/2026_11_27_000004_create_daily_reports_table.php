<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('report_date')->index();
            $table->decimal('bran_kg', 8, 2)->default(0);
            $table->decimal('carrot_kg', 8, 2)->default(0);
            $table->decimal('larvae_harvested_kg', 8, 2)->default(0);
            $table->decimal('frass_kg', 8, 2)->default(0);
            $table->decimal('temperature', 4, 1)->nullable();
            $table->decimal('humidity', 4, 1)->nullable();
            $table->string('mortality_status', 32)->default('normal');
            $table->text('notes')->nullable();
            $table->text('raw_message')->nullable();
            $table->unsignedBigInteger('telegram_message_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_reports');
    }
};
