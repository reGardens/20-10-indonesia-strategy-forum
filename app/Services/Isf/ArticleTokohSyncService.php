<?php

namespace App\Services\Isf;

use App\Models\Isf\Article;
use App\Models\Isf\Tokoh;
use Illuminate\Support\Facades\DB;

/**
 * Sinkronisasi dua arah antara Artikel (isf_articles) dan Profil Sosok (isf_tokohs)
 * melalui tabel pivot `isf_article_tokoh` serta kolom legacy `isf_tokohs.related_articles`.
 */
class ArticleTokohSyncService
{
    /**
     * Sinkronisasi dari Form Artikel:
     * - Bila $tokohIds !== null, perbarui pivot `isf_article_tokoh` untuk artikel ini.
     * - Untuk semua tokoh terdampak, selaraskan `related_articles` hanya jika artikel berstatus 'terbit'
     *   (atau hapus jika artikel draf/arsip/dilepas).
     *
     * @param  int[]|null  $tokohIds
     */
    public static function syncFromArticle(Article $article, ?array $tokohIds = null): void
    {
        $prevIds = $article->relatedTokohs()->pluck('isf_tokohs.id')->map(fn ($v) => (int) $v)->all();

        if ($tokohIds !== null) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $tokohIds), fn ($id) => $id > 0)));
            $article->relatedTokohs()->sync($cleanIds);
        } else {
            $cleanIds = $prevIds;
        }

        $affectedIds = array_values(array_unique(array_merge($prevIds, $cleanIds)));
        if (empty($affectedIds)) {
            return;
        }

        $activeLookup = array_flip($cleanIds);
        $isPublished = $article->status === 'terbit';
        $payload = self::articleSummaryPayload($article);

        Tokoh::query()->whereIn('id', $affectedIds)->get()->each(function (Tokoh $tokoh) use ($article, $activeLookup, $isPublished, $payload) {
            $shouldInclude = $isPublished && isset($activeLookup[(int) $tokoh->id]);
            $nextList = self::upsertOrRemoveArticleEntry(
                is_array($tokoh->related_articles) ? $tokoh->related_articles : [],
                $article,
                $shouldInclude ? $payload : null
            );
            $tokoh->forceFill(['related_articles' => $nextList])->saveQuietly();
        });
    }

    /**
     * Bersihkan referensi artikel dari semua tokoh terkait sebelum artikel dihapus.
     */
    public static function detachArticleFromAllTokohs(Article $article): void
    {
        $tokohs = $article->relatedTokohs()->get();
        foreach ($tokohs as $tokoh) {
            $nextList = self::upsertOrRemoveArticleEntry(
                is_array($tokoh->related_articles) ? $tokoh->related_articles : [],
                $article,
                null
            );
            $tokoh->forceFill(['related_articles' => $nextList])->saveQuietly();
        }
        $article->relatedTokohs()->detach();
    }

    /**
     * Sinkronisasi dari Form Tokoh (Tab Berita & Aktivitas / related_articles) ke pivot `isf_article_tokoh`.
     */
    public static function syncFromTokoh(Tokoh $tokoh): void
    {
        $items = is_array($tokoh->related_articles) ? $tokoh->related_articles : [];
        if (empty($items)) {
            $tokoh->linkedArticles()->detach();

            return;
        }

        $slugs = [];
        $links = [];
        $titles = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $to = trim((string) ($item['to'] ?? ''));
            if ($to !== '') {
                $links[] = $to;
                $path = trim((string) (parse_url($to, PHP_URL_PATH) ?: $to), '/');
                $parts = $path !== '' ? explode('/', $path) : [];
                $last = $parts ? strtolower(trim((string) end($parts))) : '';
                if ($last !== '') {
                    $slugs[] = $last;
                }
            }
            $title = trim((string) ($item['title'] ?? ''));
            if ($title !== '') {
                $titles[] = $title;
            }
        }

        $matchedIds = Article::query()
            ->where(function ($q) use ($slugs, $links, $titles) {
                if (! empty($slugs)) {
                    $q->orWhereIn('slug', array_values(array_unique($slugs)));
                }
                if (! empty($links)) {
                    $q->orWhereIn('link_url', array_values(array_unique($links)));
                }
                if (! empty($titles)) {
                    $q->orWhereIn('title', array_values(array_unique($titles)));
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $tokoh->linkedArticles()->sync($matchedIds);
    }

    /**
     * Gabungkan `related_articles` dengan artikel terbit yang tertaut lewat pivot agar CMS Tokoh selalu sinkron.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function mergeLinkedArticlesForCmsShow(Tokoh $tokoh): array
    {
        $existing = is_array($tokoh->related_articles) ? array_values($tokoh->related_articles) : [];
        $seen = [];
        foreach ($existing as $item) {
            if (! is_array($item)) {
                continue;
            }
            $slug = self::extractSlugFromPath((string) ($item['to'] ?? ''));
            if ($slug !== '') {
                $seen[$slug] = true;
            }
            $titleKey = mb_strtolower(trim((string) ($item['title'] ?? '')));
            if ($titleKey !== '') {
                $seen['title:' . $titleKey] = true;
            }
        }

        $linked = $tokoh->linkedArticles()
            ->terbit()
            ->orderByDesc('isf_articles.created_at')
            ->get(['isf_articles.id', 'slug', 'title', 'category', 'link_url', 'published_at']);

        foreach ($linked as $article) {
            $slugKey = strtolower(trim((string) $article->slug));
            $titleKey = 'title:' . mb_strtolower(trim((string) $article->title));
            if (($slugKey !== '' && isset($seen[$slugKey])) || isset($seen[$titleKey])) {
                continue;
            }
            $existing[] = self::articleSummaryPayload($article);
        }

        return $existing;
    }

    /**
     * @return array{title: string, to: string, publishedAt: string, relativeLabel: string}
     */
    private static function articleSummaryPayload(Article $article): array
    {
        return [
            'title' => (string) $article->title,
            'to' => $article->publicUrl(),
            'publishedAt' => $article->published_at?->format('Y-m-d') ?: date('Y-m-d'),
            'relativeLabel' => '',
        ];
    }

    /**
     * @param  array<int, mixed>  $list
     * @param  array<string, mixed>|null  $replacement
     * @return array<int, array<string, mixed>>
     */
    private static function upsertOrRemoveArticleEntry(array $list, Article $article, ?array $replacement): array
    {
        $targetSlug = strtolower(trim((string) $article->slug));
        $targetUrl = strtolower(trim($article->publicUrl()));
        $detailPath = strtolower(trim($article->detailPath()));
        $targetTitle = mb_strtolower(trim((string) $article->title));

        $updated = false;
        $next = [];

        foreach ($list as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $entryTo = strtolower(trim((string) ($entry['to'] ?? '')));
            $entrySlug = self::extractSlugFromPath($entryTo);
            $entryTitle = mb_strtolower(trim((string) ($entry['title'] ?? '')));

            $matches = ($targetSlug !== '' && $entrySlug === $targetSlug)
                || ($targetUrl !== '' && $entryTo === $targetUrl)
                || ($detailPath !== '' && $entryTo === $detailPath)
                || ($targetTitle !== '' && $entryTitle === $targetTitle);

            if ($matches) {
                if ($replacement !== null && ! $updated) {
                    $next[] = $replacement;
                    $updated = true;
                }
                continue;
            }

            $next[] = $entry;
        }

        if ($replacement !== null && ! $updated) {
            array_unshift($next, $replacement);
        }

        return array_values($next);
    }

    private static function extractSlugFromPath(string $url): string
    {
        $path = trim((string) (parse_url($url, PHP_URL_PATH) ?: $url), '/');
        if ($path === '') {
            return '';
        }
        $parts = explode('/', $path);

        return strtolower(trim((string) end($parts)));
    }
}
