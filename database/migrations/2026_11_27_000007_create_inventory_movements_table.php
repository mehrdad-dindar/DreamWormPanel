<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->string('item', 32)->index(); // bran, carrot, etc.
            $table->string('movement_type', 16); // in, out, adjustment
            $table->decimal('quantity_kg', 10, 2);
            $table->decimal('signed_quantity_kg', 10, 2);
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('movement_date')->index();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['item', 'movement_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
