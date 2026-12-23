<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('isf_charts', function (Blueprint $table) {
            if (! Schema::hasColumn('isf_charts', 'source_type')) {
                $table->string('source_type', 20)->default('internal')->after('description')->index();
            }
            if (! Schema::hasColumn('isf_charts', 'article_id')) {
                $table->foreignId('article_id')
                    ->nullable()
                    ->after('source_type')
                    ->constrained('isf_articles')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('isf_charts', 'is_sample')) {
                $table->boolean('is_sample')->default(false)->after('is_beranda')->index();
            }
        });

        // Pastikan baris lama yang masih order <= 0 memakai penomoran 1-based (#1, #2, ...)
        $charts = DB::table('isf_charts')->orderBy('order')->orderBy('id')->get(['id', 'order']);
        foreach ($charts as $idx => $row) {
            if ((int) $row->order < 1) {
                DB::table('isf_charts')->where('id', $row->id)->update(['order' => $idx + 1]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('isf_charts', function (Blueprint $table) {
            if (Schema::hasColumn('isf_charts', 'article_id')) {
                $table->dropConstrainedForeignId('article_id');
            }
            foreach (['source_type', 'is_sample'] as $col) {
                if (Schema::hasColumn('isf_charts', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
