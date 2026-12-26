<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_letters') && ! Schema::hasColumn('isf_letters', 'is_hidden')) {
            Schema::table('isf_letters', function (Blueprint $table) {
                $table->boolean('is_hidden')->default(false)->after('status');
            });
        }

        if (Schema::hasTable('isf_articles') && ! Schema::hasColumn('isf_articles', 'is_hidden')) {
            Schema::table('isf_articles', function (Blueprint $table) {
                $table->boolean('is_hidden')->default(false)->after('is_by_member');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_letters') && Schema::hasColumn('isf_letters', 'is_hidden')) {
            Schema::table('isf_letters', function (Blueprint $table) {
                $table->dropColumn('is_hidden');
            });
        }

        if (Schema::hasTable('isf_articles') && Schema::hasColumn('isf_articles', 'is_hidden')) {
            Schema::table('isf_articles', function (Blueprint $table) {
                $table->dropColumn('is_hidden');
            });
        }
    }
};
