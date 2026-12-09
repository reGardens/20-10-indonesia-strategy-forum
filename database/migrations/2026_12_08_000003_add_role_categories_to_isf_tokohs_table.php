<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_tokohs')) {
            return;
        }

        if (! Schema::hasColumn('isf_tokohs', 'role_categories')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->json('role_categories')->nullable()->after('role_category');
            });
        }

        $rows = DB::table('isf_tokohs')->get(['id', 'role_category', 'role_categories']);
        foreach ($rows as $row) {
            if (! empty($row->role_categories)) {
                continue;
            }
            $primary = trim((string) ($row->role_category ?? ''));
            $categories = $primary !== '' ? [$primary] : ['politisi'];
            DB::table('isf_tokohs')
                ->where('id', $row->id)
                ->update(['role_categories' => json_encode($categories)]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('isf_tokohs') && Schema::hasColumn('isf_tokohs', 'role_categories')) {
            Schema::table('isf_tokohs', function (Blueprint $table) {
                $table->dropColumn('role_categories');
            });
        }
    }
};
