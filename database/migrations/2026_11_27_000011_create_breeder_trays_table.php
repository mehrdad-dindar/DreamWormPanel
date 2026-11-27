<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('breeder_trays', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('tray_number')->unique(); // 1..50
            $table->string('status', 24)->default('empty')->index(); // active, empty, sorting
            $table->unsignedTinyInteger('egg_harvest_count')->default(0); // 0..11
            $table->unsignedSmallInteger('grams_per_tray')->default(0); // 0, 300, 400
            $table->date('stocked_at')->nullable();
            $table->date('last_egg_harvest_at')->nullable();
            $table->date('next_egg_harvest_at')->nullable()->index();
            $table->foreignId('source_pupa_batch_id')->nullable()->constrained('batches')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('breeder_trays');
    }
};
