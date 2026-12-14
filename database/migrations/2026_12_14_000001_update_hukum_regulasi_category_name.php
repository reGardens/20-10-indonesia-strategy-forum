<?php

use App\Services\Isf\IsfCacheService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('isf_categories')
            ->where('slug', 'regulasi')
            ->where('name', 'Regulasi & Perundang-undangan')
            ->update([
                'name' => 'Perundang-undangan',
                'updated_at' => now(),
            ]);

        if (class_exists(IsfCacheService::class)) {
            try {
                IsfCacheService::clearAll();
            } catch (\Throwable) {
                // ignore cache clear issues during migration
            }
        }
    }

    public function down(): void
    {
        DB::table('isf_categories')
            ->where('slug', 'regulasi')
            ->where('name', 'Perundang-undangan')
            ->update([
                'name' => 'Regulasi & Perundang-undangan',
                'updated_at' => now(),
            ]);
    }
};
