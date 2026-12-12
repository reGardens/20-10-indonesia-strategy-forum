<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_banners') && ! Schema::hasColumn('isf_banners', 'desktop_image_url')) {
            Schema::table('isf_banners', function (Blueprint $table) {
                $table->string('desktop_image_url', 500)->nullable()->after('image_url');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_banners') && Schema::hasColumn('isf_banners', 'desktop_image_url')) {
            Schema::table('isf_banners', function (Blueprint $table) {
                $table->dropColumn('desktop_image_url');
            });
        }
    }
};
