<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('isf_infographics', function (Blueprint $table) {
            if (! Schema::hasColumn('isf_infographics', 'curator_name')) {
                $table->string('curator_name')->nullable()->after('credit_team');
            }
            if (! Schema::hasColumn('isf_infographics', 'show_in_beranda')) {
                $table->boolean('show_in_beranda')->default(false)->after('status')->index();
            }
            if (! Schema::hasColumn('isf_infographics', 'beranda_order')) {
                $table->unsignedTinyInteger('beranda_order')->nullable()->after('show_in_beranda');
            }
        });
    }

    public function down(): void
    {
        Schema::table('isf_infographics', function (Blueprint $table) {
            foreach (['curator_name', 'show_in_beranda', 'beranda_order'] as $col) {
                if (Schema::hasColumn('isf_infographics', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
