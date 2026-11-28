<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_shifts', function (Blueprint $table) {
            $table->id();
            $table->date('shift_date')->index();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('planned_hours', 4, 1)->default(5.0);
            $table->string('shift_type', 32)->default('regular'); // regular, logistics, trainee
            $table->boolean('is_primary')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['shift_date', 'user_id']);
        });

        Schema::table('daily_reports', function (Blueprint $table) {
            $table->decimal('carrot_pulp_kg', 8, 2)->default(0)->after('carrot_kg');
        });
    }

    public function down(): void
    {
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->dropColumn('carrot_pulp_kg');
        });

        Schema::dropIfExists('work_shifts');
    }
};
