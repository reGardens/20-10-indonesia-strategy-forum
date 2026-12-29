<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'is_premium')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_premium')->default(false)->after('age_verified');
            });
        }

        if (! Schema::hasTable('isf_tokoh_surveys')) {
            Schema::create('isf_tokoh_surveys', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tokoh_id')
                    ->nullable()
                    ->constrained('isf_tokohs')
                    ->nullOnDelete();
                $table->string('slug')->unique();
                $table->string('name');
                $table->string('role_label', 120)->default('Tokoh Publik');
                $table->text('bio')->nullable();
                $table->string('code_id', 40)->nullable();
                $table->string('survey_status', 20)->default('open')->index(); // open | closed | hidden
                $table->string('period_label', 100)->default('Desember 2026');
                $table->date('period_start')->nullable();
                $table->date('period_end')->nullable();
                $table->unsignedInteger('min_respondents_threshold')->default(0);
                $table->string('ai_status', 30)->default('editor_checked'); // auto_draft | editor_checked | published
                $table->json('ai_scores')->nullable();
                $table->json('ai_citations')->nullable();
                $table->decimal('ai_confidence', 4, 2)->nullable();
                $table->json('seed_member_scores')->nullable();
                $table->unsignedInteger('seed_member_count')->default(0);
                $table->json('history_records')->nullable();
                $table->unsignedInteger('order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('isf_tokoh_survey_votes')) {
            Schema::create('isf_tokoh_survey_votes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tokoh_survey_id')
                    ->constrained('isf_tokoh_surveys')
                    ->cascadeOnDelete();
                $table->foreignId('user_id')
                    ->constrained('users')
                    ->cascadeOnDelete();
                $table->string('period_label', 100);
                $table->json('scores');
                $table->timestamps();

                $table->unique(['tokoh_survey_id', 'user_id', 'period_label'], 'isf_tokoh_survey_votes_unique_per_period');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('isf_tokoh_survey_votes');
        Schema::dropIfExists('isf_tokoh_surveys');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'is_premium')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_premium');
            });
        }
    }
};
