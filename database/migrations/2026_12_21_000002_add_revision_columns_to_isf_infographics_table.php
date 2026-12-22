<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_infographics')) {
            return;
        }

        Schema::table('isf_infographics', function (Blueprint $table) {
            if (! Schema::hasColumn('isf_infographics', 'thumbnail_url')) {
                $table->string('thumbnail_url', 500)->nullable()->after('image_url');
            }
            if (! Schema::hasColumn('isf_infographics', 'caption')) {
                $table->string('caption', 500)->nullable()->after('image_alt');
            }
            if (! Schema::hasColumn('isf_infographics', 'summary_body')) {
                $table->text('summary_body')->nullable()->after('caption');
            }
            if (! Schema::hasColumn('isf_infographics', 'source_name')) {
                $table->string('source_name', 500)->nullable()->after('summary_body');
            }
            if (! Schema::hasColumn('isf_infographics', 'data_period')) {
                $table->string('data_period', 150)->nullable()->after('source_name');
            }
            if (! Schema::hasColumn('isf_infographics', 'methodology_note')) {
                $table->text('methodology_note')->nullable()->after('data_period');
            }
            if (! Schema::hasColumn('isf_infographics', 'credit_team')) {
                $table->string('credit_team', 255)->nullable()->after('methodology_note');
            }
            if (! Schema::hasColumn('isf_infographics', 'visual_type')) {
                $table->string('visual_type', 60)->nullable()->after('credit_team');
            }
            if (! Schema::hasColumn('isf_infographics', 'issues')) {
                $table->json('issues')->nullable()->after('visual_type');
            }
            if (! Schema::hasColumn('isf_infographics', 'related_article_ids')) {
                $table->json('related_article_ids')->nullable()->after('issues');
            }
            if (! Schema::hasColumn('isf_infographics', 'related_tokoh_ids')) {
                $table->json('related_tokoh_ids')->nullable()->after('related_article_ids');
            }
            if (! Schema::hasColumn('isf_infographics', 'meta_title')) {
                $table->string('meta_title', 255)->nullable()->after('related_tokoh_ids');
            }
            if (! Schema::hasColumn('isf_infographics', 'meta_description')) {
                $table->text('meta_description')->nullable()->after('meta_title');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('isf_infographics')) {
            return;
        }

        $columns = [
            'thumbnail_url',
            'caption',
            'summary_body',
            'source_name',
            'data_period',
            'methodology_note',
            'credit_team',
            'visual_type',
            'issues',
            'related_article_ids',
            'related_tokoh_ids',
            'meta_title',
            'meta_description',
        ];

        Schema::table('isf_infographics', function (Blueprint $table) use ($columns) {
            $existing = array_values(array_filter(
                $columns,
                fn (string $col) => Schema::hasColumn('isf_infographics', $col)
            ));
            if (! empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};
