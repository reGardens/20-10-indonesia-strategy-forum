<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Checkbox "Tampilkan di menu" CMS Kategori: kategori/sub-kategori dengan show_in_menu = false
     * tidak muncul di menu header & side menu (hamburger) landing page. Halaman & kontennya tetap ada.
     * Default true → kategori yang sudah ada tetap tampil seperti sebelumnya.
     */
    public function up(): void
    {
        if (Schema::hasColumn('isf_categories', 'show_in_menu')) {
            return;
        }

        Schema::table('isf_categories', function (Blueprint $table) {
            $table->boolean('show_in_menu')->default(true)->after('status');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('isf_categories', 'show_in_menu')) {
            Schema::table('isf_categories', function (Blueprint $table) {
                $table->dropColumn('show_in_menu');
            });
        }
    }
};
