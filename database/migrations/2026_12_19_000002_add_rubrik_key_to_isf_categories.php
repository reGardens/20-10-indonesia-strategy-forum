<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('isf_categories') && ! Schema::hasColumn('isf_categories', 'rubrik_key')) {
            Schema::table('isf_categories', function (Blueprint $table) {
                $table->string('rubrik_key', 40)->nullable()->index()->after('slug');
            });
        }

        if (Schema::hasTable('isf_categories') && Schema::hasColumn('isf_categories', 'rubrik_key')) {
            $map = [
                'politik' => ['politik'],
                'hukum' => ['hukum', 'ruu'],
                'kebijakan' => ['kebijakan', 'kebijakan-publik', 'ekonomi'],
                'opini' => ['opini', 'opini-publik'],
                'survei' => ['survei'],
            ];
            foreach ($map as $key => $slugs) {
                DB::table('isf_categories')
                    ->whereNull('parent_id')
                    ->whereIn('slug', $slugs)
                    ->whereNull('rubrik_key')
                    ->update(['rubrik_key' => $key]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_categories') && Schema::hasColumn('isf_categories', 'rubrik_key')) {
            Schema::table('isf_categories', function (Blueprint $table) {
                $table->dropIndex(['rubrik_key']);
                $table->dropColumn('rubrik_key');
            });
        }
    }
};
