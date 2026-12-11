<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_snapshots', function (Blueprint $table) {
            $table->id();
            $table->dateTime('captured_at');
            $table->string('source', 32);
            $table->string('key', 64);
            $table->json('payload');
            $table->timestamp('created_at')->nullable();

            $table->index(['key', 'captured_at']);
            $table->index('captured_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_snapshots');
    }
};
