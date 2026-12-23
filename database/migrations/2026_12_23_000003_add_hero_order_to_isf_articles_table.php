<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_articles') && ! Schema::hasColumn('isf_articles', 'hero_order')) {
            Schema::table('isf_articles', function (Blueprint $table) {
                $table->unsignedTinyInteger('hero_order')->nullable()->after('is_hero');
            });

            // Beri nomor urut 1..3 untuk artikel Top News (is_hero = true) yang sudah ada,
            // memprioritaskan artikel berstatus terbit terbaru.
            $heroes = DB::table('isf_articles')
                ->where('is_hero', true)
                ->orderByRaw("CASE WHEN status = 'terbit' THEN 0 ELSE 1 END ASC")
                ->orderByDesc('updated_at')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['id']);

            $order = 1;
            foreach ($heroes as $row) {
                if ($order <= 3) {
                    DB::table('isf_articles')
                        ->where('id', $row->id)
                        ->update(['hero_order' => $order]);
                    $order++;
                } else {
                    DB::table('isf_articles')
                        ->where('id', $row->id)
                        ->update(['is_hero' => false, 'hero_order' => null]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_articles') && Schema::hasColumn('isf_articles', 'hero_order')) {
            Schema::table('isf_articles', function (Blueprint $table) {
                $table->dropColumn('hero_order');
            });
        }
    }
};
