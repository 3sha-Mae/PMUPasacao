<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $type = Schema::getColumnType('inventory_items', 'status', true);
        if (str_contains($type, "'low_stock'") && str_contains($type, "'out_of_stock'")) {
            return;
        }

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->enum('status', ['available', 'inactive', 'damaged', 'low_stock', 'out_of_stock'])
                ->default('available')->change();
        });
    }

    public function down(): void
    {
        // Keep the expanded values. Older application versions already use them,
        // and narrowing the column would invalidate existing inventory records.
    }
};
