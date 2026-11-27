<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('type', 32)->default('expense')->change();
            $table->unsignedBigInteger('amount')->change();
            $table->date('transaction_date')->nullable()->index()->after('category');
            $table->string('source', 32)->default('panel')->index()->after('attachment');
            $table->unsignedBigInteger('telegram_message_id')->nullable()->unique()->after('source');
        });

        DB::table('transactions')
            ->where('type', '1')
            ->update(['type' => 'income']);

        DB::table('transactions')
            ->where('type', '0')
            ->update(['type' => 'expense']);

        DB::table('transactions')
            ->whereNull('transaction_date')
            ->whereNotNull('created_at')
            ->update([
                'transaction_date' => DB::raw('DATE(created_at)'),
            ]);
    }

    public function down(): void
    {
        DB::table('transactions')
            ->where('type', 'income')
            ->update(['type' => '1']);

        DB::table('transactions')
            ->whereIn('type', ['expense', 'capital_injection'])
            ->update(['type' => '0']);

        Schema::table('transactions', function (Blueprint $table) {
            $table->dropUnique(['telegram_message_id']);
            $table->dropColumn([
                'transaction_date',
                'source',
                'telegram_message_id',
            ]);
        });
    }
};
