<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_collection_summaries', function (Blueprint $table) {
            $table->date('collection_date')->primary();
            $table->decimal('amount', 12, 2);
            $table->string('source');
            $table->unsignedSmallInteger('worksheet_row');
        });
        Schema::create('daily_collection_fees', function (Blueprint $table) {
            $table->date('collection_date');
            $table->string('fee_source', 80);
            $table->decimal('amount', 12, 2);
            $table->primary(['collection_date', 'fee_source']);
            $table->foreign('collection_date')->references('collection_date')
                ->on('daily_collection_summaries')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_collection_fees');
        Schema::dropIfExists('daily_collection_summaries');
    }
};
