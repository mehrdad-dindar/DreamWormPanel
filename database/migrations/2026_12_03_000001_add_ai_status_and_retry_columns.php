<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_updates', function (Blueprint $table) {
            $table->unsignedBigInteger('bot_reply_message_id')->nullable()->after('message_id');
            $table->longText('payload')->nullable()->after('hashtag');
            $table->string('attachment_path')->nullable()->after('payload');
            $table->unsignedTinyInteger('retry_count')->default(0)->after('status');
            $table->timestamp('next_retry_at')->nullable()->index()->after('retry_count');
        });

        foreach (['daily_reports', 'transactions', 'tasks'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('ai_status', 24)->default('completed')->index()->after('platform');
            });
        }
    }

    public function down(): void
    {
        foreach (['daily_reports', 'transactions', 'tasks'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropIndex([$tableName . '_ai_status_index']);
                $table->dropColumn('ai_status');
            });
        }

        Schema::table('telegram_updates', function (Blueprint $table) {
            $table->dropIndex(['next_retry_at']);
            $table->dropColumn([
                'bot_reply_message_id',
                'payload',
                'attachment_path',
                'retry_count',
                'next_retry_at',
            ]);
        });
    }
};
