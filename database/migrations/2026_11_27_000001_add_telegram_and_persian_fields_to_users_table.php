<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('persian_name')->nullable()->after('name');
            $table->string('phone')->nullable()->change();
            $table->unsignedBigInteger('telegram_id')->nullable()->unique()->after('woo_id');
            $table->string('telegram_username')->nullable()->after('telegram_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['telegram_id']);
            $table->dropColumn(['persian_name', 'telegram_id', 'telegram_username']);
        });
    }
};
