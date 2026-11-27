<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('bale_id')->nullable()->unique()->after('telegram_username');
            $table->string('bale_username')->nullable()->after('bale_id');
        });

        Schema::table('telegram_updates', function (Blueprint $table) {
            $table->string('platform', 16)->default('telegram')->index()->after('id');
            $table->dropUnique(['update_id']);
            $table->unique(['platform', 'update_id']);
        });

        Schema::table('chat_memories', function (Blueprint $table) {
            $table->string('platform', 16)->default('telegram')->index()->after('user_id');
            $table->index(['user_id', 'id']);
        });

        foreach (['daily_reports', 'transactions', 'tasks', 'batches'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('platform', 16)->default('telegram')->index()->after('telegram_message_id');
                $table->dropUnique(['telegram_message_id']);
                $table->unique(['platform', 'telegram_message_id']);
            });
        }
    }

    public function down(): void
    {
        foreach (['daily_reports', 'transactions', 'tasks', 'batches'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropUnique(['platform', 'telegram_message_id']);
                $table->dropColumn('platform');
                $table->unique('telegram_message_id');
            });
        }

        Schema::table('chat_memories', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'id']);
            $table->dropColumn('platform');
        });

        Schema::table('telegram_updates', function (Blueprint $table) {
            $table->dropUnique(['platform', 'update_id']);
            $table->dropColumn('platform');
            $table->unique('update_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['bale_id']);
            $table->dropColumn(['bale_id', 'bale_username']);
        });
    }
};
