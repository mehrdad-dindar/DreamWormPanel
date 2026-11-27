<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->string('stage', 32)->default('egg_micro')->index()->after('batch_number');
            $table->string('status', 32)->default('active')->index()->after('stage');
            $table->date('stage_started_at')->nullable()->index()->after('egg_date');
            $table->foreignId('parent_batch_id')->nullable()->after('id')->constrained('batches')->nullOnDelete();
            $table->foreignId('source_batch_id')->nullable()->after('parent_batch_id')->constrained('batches')->nullOnDelete();

            // Breeder 50-box fleet & egg-laying cycle tracking
            $table->unsignedTinyInteger('egg_harvest_count')->default(0)->after('actual_boxes');
            $table->date('last_egg_harvest_at')->nullable()->after('egg_harvest_count');
            $table->date('next_egg_harvest_at')->nullable()->index()->after('last_egg_harvest_at');
            $table->unsignedSmallInteger('grams_per_box')->nullable()->after('next_egg_harvest_at');

            // Pupation quality/volume & harvest metrics
            $table->unsignedInteger('pupa_weight_grams')->nullable()->after('grams_per_box');
            $table->string('pupa_quality', 16)->nullable()->after('pupa_weight_grams');
            $table->decimal('harvested_larvae_kg', 8, 2)->nullable()->after('pupa_quality');
            $table->decimal('frass_kg', 8, 2)->nullable()->after('harvested_larvae_kg');

            $table->text('notes')->nullable()->after('expected_harvest_date');
            $table->unsignedBigInteger('telegram_message_id')->nullable()->unique()->after('notes');
            $table->foreignId('created_by')->nullable()->after('telegram_message_id')->constrained('users')->nullOnDelete();
        });

        DB::table('batches')
            ->whereNull('stage_started_at')
            ->update([
                'stage_started_at' => DB::raw('egg_date'),
            ]);
    }

    public function down(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->dropForeign(['parent_batch_id']);
            $table->dropForeign(['source_batch_id']);
            $table->dropForeign(['created_by']);
            $table->dropUnique(['telegram_message_id']);
            $table->dropColumn([
                'stage',
                'status',
                'stage_started_at',
                'parent_batch_id',
                'source_batch_id',
                'egg_harvest_count',
                'last_egg_harvest_at',
                'next_egg_harvest_at',
                'grams_per_box',
                'pupa_weight_grams',
                'pupa_quality',
                'harvested_larvae_kg',
                'frass_kg',
                'notes',
                'telegram_message_id',
                'created_by',
            ]);
        });
    }
};
