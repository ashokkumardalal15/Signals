<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trade_journal', function (Blueprint $table) {
            $table->id();
            $table->date('entry_date');
            $table->text('decision_note');
            $table->json('signals')->nullable();
            $table->dateTime('signals_as_of')->nullable();
            $table->text('next_day_result')->nullable();
            $table->timestamps();

            $table->index('entry_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trade_journal');
    }
};
