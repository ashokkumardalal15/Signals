<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_items', function (Blueprint $table) {
            $table->string('title_hinglish', 700)->nullable()->after('title');
            $table->string('summary_hinglish', 600)->nullable()->after('summary');
            $table->unsignedTinyInteger('translate_tries')->default(0)->after('keywords');
        });
    }

    public function down(): void
    {
        Schema::table('news_items', function (Blueprint $table) {
            $table->dropColumn(['title_hinglish', 'summary_hinglish', 'translate_tries']);
        });
    }
};
