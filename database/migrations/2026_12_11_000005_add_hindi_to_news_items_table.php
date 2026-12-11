<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_items', function (Blueprint $table) {
            $table->string('title_hindi', 700)->nullable()->after('title_hinglish');
            $table->string('summary_hindi', 600)->nullable()->after('summary_hinglish');
        });
    }

    public function down(): void
    {
        Schema::table('news_items', function (Blueprint $table) {
            $table->dropColumn(['title_hindi', 'summary_hindi']);
        });
    }
};
