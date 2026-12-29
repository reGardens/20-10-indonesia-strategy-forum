<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            if (Schema::hasColumn('users', 'is_premium') && ! Schema::hasColumn('users', 'is_member')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->renameColumn('is_premium', 'is_member');
                });
            } elseif (! Schema::hasColumn('users', 'is_member')) {
                Schema::table('users', function (Blueprint $table) {
                    $table->boolean('is_member')->default(false)->after('age_verified');
                });
            }
        }

        // Bersihkan angka dummy/seed lama pada isf_tokoh_surveys agar suara member 100% dari data riil
        if (Schema::hasTable('isf_tokoh_surveys')) {
            DB::table('isf_tokoh_surveys')
                ->whereNull('tokoh_id')
                ->delete();

            DB::table('isf_tokoh_surveys')->update([
                'seed_member_count' => 0,
                'seed_member_scores' => null,
                'history_records' => null,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_member') && ! Schema::hasColumn('users', 'is_premium')) {
            Schema::table('users', function (Blueprint $table) {
                $table->renameColumn('is_member', 'is_premium');
            });
        }
    }
};
