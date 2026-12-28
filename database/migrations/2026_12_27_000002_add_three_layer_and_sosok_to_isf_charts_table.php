<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('isf_charts', function (Blueprint $table) {
            if (! Schema::hasColumn('isf_charts', 'aspek_evaluasi')) {
                $table->string('aspek_evaluasi', 120)->nullable()->after('title')->index();
            }
            if (! Schema::hasColumn('isf_charts', 'is_share_mode')) {
                $table->boolean('is_share_mode')->default(true)->after('unit');
            }
            if (! Schema::hasColumn('isf_charts', 'overall_verdict')) {
                $table->string('overall_verdict', 40)->nullable()->after('is_share_mode');
            }
            if (! Schema::hasColumn('isf_charts', 'verdict_mode')) {
                $table->string('verdict_mode', 20)->default('auto')->after('overall_verdict');
            }
            if (! Schema::hasColumn('isf_charts', 'verdict_basis')) {
                $table->text('verdict_basis')->nullable()->after('verdict_mode');
            }
        });

        if (! Schema::hasTable('insight_sosok')) {
            Schema::create('insight_sosok', function (Blueprint $table) {
                $table->id();
                $table->foreignId('insight_id')
                    ->constrained('isf_charts')
                    ->cascadeOnDelete();
                $table->foreignId('sosok_id')
                    ->constrained('isf_tokohs')
                    ->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['insight_id', 'sosok_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('insight_sosok');

        Schema::table('isf_charts', function (Blueprint $table) {
            foreach (['aspek_evaluasi', 'is_share_mode', 'overall_verdict', 'verdict_mode', 'verdict_basis'] as $col) {
                if (Schema::hasColumn('isf_charts', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
