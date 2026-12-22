<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_tokohs') && ! Schema::hasColumn('isf_tokohs', 'photo_focal')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->json('photo_focal')->nullable()->after('photo_url');
            });
        }

        if (Schema::hasTable('isf_infographics') && ! Schema::hasColumn('isf_infographics', 'mockup_data')) {
            Schema::table('isf_infographics', function (Blueprint $table) {
                $table->json('mockup_data')->nullable()->after('meta_description');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_infographics') && Schema::hasColumn('isf_infographics', 'mockup_data')) {
            Schema::table('isf_infographics', function (Blueprint $table) {
                $table->dropColumn('mockup_data');
            });
        }

        if (Schema::hasTable('isf_tokohs') && Schema::hasColumn('isf_tokohs', 'photo_focal')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->dropColumn('photo_focal');
            });
        }
    }
};
