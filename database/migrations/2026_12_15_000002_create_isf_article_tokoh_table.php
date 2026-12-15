<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('isf_article_tokoh')) {
            Schema::create('isf_article_tokoh', function (Blueprint $table) {
                $table->id();
                $table->foreignId('article_id')->constrained('isf_articles')->cascadeOnDelete();
                $table->foreignId('tokoh_id')->constrained('isf_tokohs')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['article_id', 'tokoh_id']);
                $table->index(['tokoh_id', 'article_id']);
            });
        }

        // Backfill relasi dua arah dari curated isf_tokohs.related_articles yang sudah ada
        if (Schema::hasTable('isf_tokohs') && Schema::hasTable('isf_articles')) {
            $articlesBySlug = DB::table('isf_articles')->pluck('id', 'slug')->all();
            $articlesByLink = [];
            foreach (DB::table('isf_articles')->select('id', 'link_url')->whereNotNull('link_url')->get() as $row) {
                $link = strtolower(trim((string) $row->link_url));
                if ($link !== '') {
                    $articlesByLink[$link] = $row->id;
                }
            }

            $now = now();
            foreach (DB::table('isf_tokohs')->select('id', 'related_articles')->whereNotNull('related_articles')->get() as $tokoh) {
                $items = json_decode((string) $tokoh->related_articles, true);
                if (! is_array($items)) {
                    continue;
                }

                foreach ($items as $item) {
                    $to = strtolower(trim((string) ($item['to'] ?? '')));
                    if ($to === '') {
                        continue;
                    }

                    $path = trim(parse_url($to, PHP_URL_PATH) ?: $to, '/');
                    $segments = $path !== '' ? explode('/', $path) : [];
                    $slugCandidate = $segments ? end($segments) : '';

                    $articleId = $articlesByLink[$to]
                        ?? ($slugCandidate !== '' ? ($articlesBySlug[$slugCandidate] ?? null) : null);

                    if ($articleId) {
                        DB::table('isf_article_tokoh')->insertOrIgnore([
                            'article_id' => $articleId,
                            'tokoh_id' => $tokoh->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('isf_article_tokoh');
    }
};
