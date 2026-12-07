<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_categories')) {
            return;
        }

        $hukum = DB::table('isf_categories')->where('slug', 'hukum')->first();
        if (! $hukum) {
            return;
        }

        $now = now();
        $exists = DB::table('isf_categories')
            ->where('slug', 'penegakkan-hukum')
            ->first();

        if (! $exists) {
            DB::table('isf_categories')->insert([
                'parent_id' => $hukum->id,
                'name' => 'Penegakkan Hukum',
                'slug' => 'penegakkan-hukum',
                'description' => 'Penegakan hukum nasional, aparat penegak hukum, dan proses keadilan pidana maupun perdata.',
                'color' => '#B91C1C',
                'order' => 4,
                'status' => 'terbit',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('isf_categories')
                ->where('id', $exists->id)
                ->update([
                    'parent_id' => $hukum->id,
                    'name' => 'Penegakkan Hukum',
                    'order' => $exists->order ?: 4,
                    'status' => 'terbit',
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('isf_categories')) {
            return;
        }

        $hukumId = DB::table('isf_categories')->where('slug', 'hukum')->value('id');
        if ($hukumId) {
            DB::table('isf_categories')
                ->where('parent_id', $hukumId)
                ->where('slug', 'penegakkan-hukum')
                ->delete();
        }
    }
};
