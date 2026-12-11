<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('isf_partnership_proposals');

        if (Schema::hasTable('isf_settings')) {
            DB::table('isf_settings')->where('key', 'media_kit')->delete();
        }
    }

    public function down(): void
    {
        // Modul Kemitraan telah dihapus permanen.
    }
};
