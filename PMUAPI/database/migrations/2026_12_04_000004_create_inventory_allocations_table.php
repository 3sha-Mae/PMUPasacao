<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained()->cascadeOnDelete();
            $table->date('month_start');
            $table->string('action', 12);
            $table->boolean('urgent');
            $table->unsignedInteger('quantity')->nullable();
            $table->unsignedInteger('incoming_quantity')->default(0);
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamps();
            $table->unique(['month_start', 'inventory_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_allocations');
    }
};
