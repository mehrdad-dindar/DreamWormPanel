<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('task_type', 24)->default('daily')->index()->after('code'); // periodic, daily, project
            $table->foreignId('accountable_id')->nullable()->after('assigned_by')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['accountable_id']);
            $table->dropColumn(['task_type', 'accountable_id']);
        });
    }
};
