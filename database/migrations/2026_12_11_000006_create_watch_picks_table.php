<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_picks', function (Blueprint $table) {
            $table->id();
            $table->date('pick_date');
            $table->string('kind', 16);           // stock_up, stock_down, index_range
            $table->string('symbol', 40);
            $table->decimal('ref_price', 14, 2)->nullable();
            $table->json('meta')->nullable();
            $table->date('next_date')->nullable();
            $table->decimal('next_price', 14, 2)->nullable();
            $table->decimal('next_change_pct', 8, 3)->nullable();
            $table->string('outcome', 8)->nullable(); // hit, miss
            $table->timestamps();
            $table->unique(['pick_date', 'kind', 'symbol']);
            $table->index(['kind', 'outcome']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_picks');
    }
};
