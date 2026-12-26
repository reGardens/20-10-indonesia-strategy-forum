<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_tokohs') && ! Schema::hasColumn('isf_tokohs', 'catatan_validasi')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->text('catatan_validasi')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_tokohs') && Schema::hasColumn('isf_tokohs', 'catatan_validasi')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->dropColumn('catatan_validasi');
            });
        }
    }
};
