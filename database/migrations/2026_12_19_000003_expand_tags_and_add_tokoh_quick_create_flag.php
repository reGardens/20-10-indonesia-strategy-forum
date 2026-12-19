<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_tags')) {
            Schema::table('isf_tags', function (Blueprint $table) {
                $table->string('name', 500)->change();
                $table->string('slug', 500)->change();
            });
        }

        if (Schema::hasTable('isf_tokohs') && ! Schema::hasColumn('isf_tokohs', 'is_quick_created')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->boolean('is_quick_created')->default(false)->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_tokohs') && Schema::hasColumn('isf_tokohs', 'is_quick_created')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->dropColumn('is_quick_created');
            });
        }

        if (Schema::hasTable('isf_tags')) {
            Schema::table('isf_tags', function (Blueprint $table) {
                $table->string('name', 100)->change();
                $table->string('slug', 100)->change();
            });
        }
    }
};
