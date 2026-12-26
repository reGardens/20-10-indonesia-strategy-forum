<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_surveys')) {
            return;
        }

        Schema::table('isf_surveys', function (Blueprint $table) {
            if (! Schema::hasColumn('isf_surveys', 'mode_survei')) {
                $table->string('mode_survei', 40)->default('member_poll')->after('is_member_active');
            }
            if (! Schema::hasColumn('isf_surveys', 'result_visibility')) {
                $table->string('result_visibility', 40)->default('hidden_until_closed')->after('mode_survei');
            }
            if (! Schema::hasColumn('isf_surveys', 'is_closed')) {
                $table->boolean('is_closed')->default(false)->after('result_visibility');
            }
        });

        // Pertahankan arsip survei riset lama (non-member polling) agar statistik & grafiknya tetap tampil seperti sebelumnya.
        DB::table('isf_surveys')
            ->where('is_member_active', false)
            ->update([
                'mode_survei' => 'research_archive',
                'result_visibility' => 'visible',
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('isf_surveys')) {
            return;
        }

        Schema::table('isf_surveys', function (Blueprint $table) {
            if (Schema::hasColumn('isf_surveys', 'is_closed')) {
                $table->dropColumn('is_closed');
            }
            if (Schema::hasColumn('isf_surveys', 'result_visibility')) {
                $table->dropColumn('result_visibility');
            }
            if (Schema::hasColumn('isf_surveys', 'mode_survei')) {
                $table->dropColumn('mode_survei');
            }
        });
    }
};
