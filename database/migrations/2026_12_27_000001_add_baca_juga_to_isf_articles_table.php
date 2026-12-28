<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_articles') && ! Schema::hasColumn('isf_articles', 'baca_juga_article_ids')) {
            Schema::table('isf_articles', function (Blueprint $table) {
                $table->json('baca_juga_article_ids')->nullable()->after('link_url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_articles') && Schema::hasColumn('isf_articles', 'baca_juga_article_ids')) {
            Schema::table('isf_articles', function (Blueprint $table) {
                $table->dropColumn('baca_juga_article_ids');
            });
        }
    }
};
