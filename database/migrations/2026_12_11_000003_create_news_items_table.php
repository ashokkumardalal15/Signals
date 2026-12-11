<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_items', function (Blueprint $table) {
            $table->id();
            $table->char('link_hash', 40)->unique();
            $table->char('title_hash', 40)->index();
            $table->string('title', 500);
            $table->text('link');
            $table->string('source', 120)->nullable();
            $table->string('feed', 120);
            $table->string('region', 16);
            $table->string('summary', 400)->nullable();
            $table->json('keywords')->nullable();
            $table->dateTime('published_at')->index();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_items');
    }
};
