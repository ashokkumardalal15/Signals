<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_picks', function (Blueprint $table) {
            $table->string('price_time', 5)->nullable()->after('next_price');   // time of next_price, e.g. 15:00
            $table->decimal('next_open', 14, 2)->nullable()->after('next_date');
            $table->decimal('next_high', 14, 2)->nullable()->after('next_open'); // up to price_time
            $table->decimal('next_low', 14, 2)->nullable()->after('next_high');
            $table->decimal('next_close', 14, 2)->nullable()->after('next_change_pct');
            $table->decimal('nifty_change_pct', 8, 3)->nullable()->after('next_close'); // NIFTY over the same window
            $table->json('why')->nullable()->after('outcome');
        });
    }

    public function down(): void
    {
        Schema::table('watch_picks', function (Blueprint $table) {
            $table->dropColumn(['price_time', 'next_open', 'next_high', 'next_low', 'next_close', 'nifty_change_pct', 'why']);
        });
    }
};
