<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_tokohs') && ! Schema::hasColumn('isf_tokohs', 'politik_order')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->unsignedTinyInteger('politik_order')->nullable()->after('show_in_politik');
            });

            // Beri urutan awal 1..4 bagi sosok yang sudah aktif di Profil Sosok Politik
            $activeIds = DB::table('isf_tokohs')
                ->where('show_in_politik', true)
                ->orderByDesc('updated_at')
                ->orderBy('id')
                ->pluck('id');

            $order = 1;
            foreach ($activeIds as $id) {
                if ($order > 4) {
                    DB::table('isf_tokohs')->where('id', $id)->update([
                        'show_in_politik' => false,
                        'politik_order' => null,
                    ]);
                } else {
                    DB::table('isf_tokohs')->where('id', $id)->update([
                        'politik_order' => $order,
                    ]);
                    $order++;
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_tokohs') && Schema::hasColumn('isf_tokohs', 'politik_order')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->dropColumn('politik_order');
            });
        }
    }
};
