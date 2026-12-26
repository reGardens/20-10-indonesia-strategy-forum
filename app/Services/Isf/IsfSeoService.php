<?php

namespace App\Services\Isf;

use App\Models\Isf\Article;
use App\Models\Isf\Infographic;
use App\Models\Isf\Survey;
use App\Models\Isf\Tokoh;
use App\Support\IsfRubrik;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

/**
 * Resolves server-side SEO metadata, Schema.org JSON-LD, dynamic robots.txt,
 * and sitemap entries for Indonesia Strategy Forum (ISF) public routes.
 */
class IsfSeoService
{
    public const SITE_NAME = 'Indonesia Strategy Forum (ISF)';

    public const DEFAULT_TITLE = 'Indonesia Strategy Forum (ISF) | Analisis Kebijakan, Regulasi & Isu Strategis';

    public const DEFAULT_DESCRIPTION = 'Portal analisis kebijakan publik, regulasi hukum, dinamika politik, profil tokoh, survei opini publik, dan intelijen strategis Indonesia.';

    public const DEFAULT_KEYWORDS = 'Indonesia Strategy Forum, ISF, analisis kebijakan publik, analisis regulasi, dinamika politik Indonesia, hukum, survei opini publik, ekonomi politik';

    private const RUBRIK_META = [
        'isf.beranda' => [
            'title' => self::DEFAULT_TITLE,
            'description' => self::DEFAULT_DESCRIPTION,
        ],
        'isf.politik' => [
            'title' => 'Politik & Dinamika Parlemen | Indonesia Strategy Forum',
            'description' => 'Analisis politik nasional, peta kursi parlemen, partai politik, pemilu, dan dinamika pemerintahan di Indonesia.',
        ],
        'isf.politik.subkategori' => [
            'title' => 'Rubrik Politik | Indonesia Strategy Forum',
            'description' => 'Liputan analitis pemilu, parlemen, pemerintahan, dan dinamika partai politik oleh Indonesia Strategy Forum.',
        ],
        'isf.hukum' => [
            'title' => 'Hukum, Regulasi & Glosarium | Indonesia Strategy Forum',
            'description' => 'Analisis yuridis, regulasi, putusan pengadilan, timeline kasus hukum strategis, dan glosarium istilah hukum Indonesia.',
        ],
        'isf.hukum.subkategori' => [
            'title' => 'Rubrik Hukum | Indonesia Strategy Forum',
            'description' => 'Kajian regulasi, putusan hukum, kronologi kasus besar, dan kamus istilah hukum Indonesia Strategy Forum.',
        ],
        'isf.kebijakan-publik' => [
            'title' => 'Kebijakan Publik & Policy Brief | Indonesia Strategy Forum',
            'description' => 'Policy brief, monitoring program pemerintah, database peraturan, dan statistik kebijakan ekonomi serta sektor publik.',
        ],
        'isf.kebijakan-publik.subkategori' => [
            'title' => 'Rubrik Kebijakan Publik | Indonesia Strategy Forum',
            'description' => 'Evaluasi kebijakan ekonomi, kesehatan, pendidikan, pertahanan, dan lingkungan di Indonesia Strategy Forum.',
        ],
        'isf.sosok' => [
            'title' => 'Sosok & Tokoh Strategis | Indonesia Strategy Forum',
            'description' => 'Direktori tokoh nasional, profil eksekutif, legislatif, yudikatif, pakar, skor sorotan, dan peta jejaring pengaruh.',
        ],
        'isf.sosok.kategori' => [
            'title' => 'Direktori Sosok Strategis | Indonesia Strategy Forum',
            'description' => 'Profil tokoh berpengaruh di Indonesia beserta rekam jejak, analisis, dan jejaring relasi.',
        ],
        'isf.opini-publik' => [
            'title' => 'Opini Publik, Kolom & Jajak Pendapat | Indonesia Strategy Forum',
            'description' => 'Op-ed pakar, pandangan editorial, artikel kiriman member, reader poll, dan kutipan publik terkait isu strategis nasional.',
        ],
        'isf.opini-publik.subkategori' => [
            'title' => 'Rubrik Opini Publik | Indonesia Strategy Forum',
            'description' => 'Kolom opini, editorial redaksi, jajak pendapat pembaca, dan suara publik Indonesia Strategy Forum.',
        ],
        'isf.survei' => [
            'title' => 'Survei Opini Publik & Riset | Indonesia Strategy Forum',
            'description' => 'Dashboard temuan survei opini publik nasional dan regional beserta metodologi dan analisis ahli.',
        ],
        'isf.infografik' => [
            'title' => 'Infografik Kebijakan & Regulasi | Indonesia Strategy Forum',
            'description' => 'Visualisasi data kebijakan publik, regulasi, dan indikator strategis nasional oleh Indonesia Strategy Forum.',
        ],
    ];

    /**
     * Build complete SEO & Open Graph / JSON-LD payload for the incoming request.
     *
     * @return array<string, mixed>
     */
    public function forRequest(Request $request): array
    {
        $route = $request->route();
        $routeName = (string) ($route?->getName() ?? '');
        $path = '/' . ltrim($request->getPathInfo(), '/');
        $canonical = $this->canonicalUrl($path);
        $defaultImage = $this->absoluteImageUrl(null);

        $meta = [
            'title' => self::DEFAULT_TITLE,
            'description' => self::DEFAULT_DESCRIPTION,
            'keywords' => self::DEFAULT_KEYWORDS,
            'robots' => $this->resolveRobotsDirective($routeName, $path, $request),
            'canonical' => $canonical,
            'ogType' => 'website',
            'siteName' => self::SITE_NAME,
            'image' => $defaultImage,
            'article' => null,
        ];

        $meta = $this->applyRouteMetadata($meta, $routeName, $route?->parameters() ?? []);
        $meta['jsonLd'] = $this->buildJsonLd($meta);

        return $meta;
    }

    /**
     * Allow search indexing only in production on a non-staging/non-local host.
     */
    public function isIndexingAllowed(?Request $request = null): bool
    {
        if (! app()->environment('production')) {
            return false;
        }

        $requestHost = $request?->getHost();
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: null;

        if ($this->isNonProductionHost($requestHost) || $this->isNonProductionHost($appHost)) {
            return false;
        }

        return true;
    }

    /**
     * Generate environment-aware robots.txt rules (noindex/disallow on non-production).
     */
    public function robotsTxt(?Request $request = null): string
    {
        if (! $this->isIndexingAllowed($request)) {
            return "User-agent: *\nDisallow: /\n";
        }

        $sitemapUrl = rtrim((string) config('app.url'), '/') . '/sitemap.xml';

        return implode("\n", [
            'User-agent: *',
            'Allow: /',
            'Disallow: /cms/',
            'Disallow: /api/',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /member/',
            '',
            "Sitemap: {$sitemapUrl}",
            '',
        ]);
    }

    /**
     * Build sitemap containing canonical public routes and published ISF content.
     */
    public function buildSitemap(): Sitemap
    {
        $sitemap = Sitemap::create();

        $staticRoutes = [
            ['/beranda', 1.0, Url::CHANGE_FREQUENCY_DAILY],
            ['/politik', 0.9, Url::CHANGE_FREQUENCY_DAILY],
            ['/hukum', 0.9, Url::CHANGE_FREQUENCY_DAILY],
            ['/kebijakan-publik', 0.9, Url::CHANGE_FREQUENCY_DAILY],
            ['/sosok', 0.9, Url::CHANGE_FREQUENCY_DAILY],
            ['/opini-publik', 0.9, Url::CHANGE_FREQUENCY_DAILY],
            ['/survei', 0.8, Url::CHANGE_FREQUENCY_WEEKLY],
            ['/infografik', 0.8, Url::CHANGE_FREQUENCY_WEEKLY],
        ];

        foreach ($staticRoutes as [$path, $priority, $frequency]) {
            $sitemap->add(
                Url::create($path)
                    ->setPriority($priority)
                    ->setChangeFrequency($frequency)
            );
        }

        try {
            foreach (Article::query()->terbit()->visiblePublic()->orderByDesc('updated_at')->get(['slug', 'category', 'updated_at']) as $article) {
                $detailPath = $article->detailPath();
                if ($detailPath === '/beranda') {
                    continue;
                }

                $entry = Url::create($detailPath)
                    ->setPriority(0.8)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY);
                if ($article->updated_at) {
                    $entry->setLastModificationDate($article->updated_at);
                }
                $sitemap->add($entry);
            }

            foreach (Tokoh::query()->terbit()->whereNotNull('slug')->orderByDesc('updated_at')->get(['slug', 'updated_at']) as $tokoh) {
                if (! $tokoh->slug) {
                    continue;
                }

                $entry = Url::create("/sosok/{$tokoh->slug}")
                    ->setPriority(0.7)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY);
                if ($tokoh->updated_at) {
                    $entry->setLastModificationDate($tokoh->updated_at);
                }
                $sitemap->add($entry);
            }

            foreach (Infographic::query()->terbit()->whereNotNull('slug')->orderByDesc('updated_at')->get(['slug', 'updated_at']) as $infographic) {
                if (! $infographic->slug) {
                    continue;
                }

                $entry = Url::create("/infografik/{$infographic->slug}")
                    ->setPriority(0.7)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY);
                if ($infographic->updated_at) {
                    $entry->setLastModificationDate($infographic->updated_at);
                }
                $sitemap->add($entry);
            }

            foreach (Survey::query()->terbit()->whereNotNull('slug')->orderByDesc('updated_at')->get(['slug', 'updated_at']) as $survey) {
                if (! $survey->slug) {
                    continue;
                }

                $entry = Url::create("/survei/{$survey->slug}")
                    ->setPriority(0.7)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY);
                if ($survey->updated_at) {
                    $entry->setLastModificationDate($survey->updated_at);
                }
                $sitemap->add($entry);
            }
        } catch (\Throwable) {
            // Static public routes remain available if database tables are unavailable during build/boot.
        }

        return $sitemap;
    }

    /**
     * @param array<string, mixed> $meta
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function applyRouteMetadata(array $meta, string $routeName, array $params): array
    {
        if (isset(self::RUBRIK_META[$routeName])) {
            $meta['title'] = self::RUBRIK_META[$routeName]['title'];
            $meta['description'] = self::RUBRIK_META[$routeName]['description'];

            return $meta;
        }

        if ($routeName === 'isf.kategori' && ! empty($params['kategori'])) {
            $summary = IsfRubrik::summary((string) $params['kategori']);
            if ($summary) {
                $meta['title'] = "{$summary['title']} | Indonesia Strategy Forum";
                $meta['description'] = $summary['description'];
            }

            return $meta;
        }

        if (in_array($routeName, ['isf.artikel.show', 'isf.artikel.plain'], true) && ! empty($params['slug'])) {
            return $this->applyArticleMetadata($meta, (string) $params['slug']);
        }

        if (in_array($routeName, ['isf.sosok.show', 'isf.sosok.tab'], true) && ! empty($params['slug'])) {
            return $this->applyTokohMetadata($meta, (string) $params['slug']);
        }

        if ($routeName === 'isf.infografik.show' && ! empty($params['slug'])) {
            return $this->applyInfographicMetadata($meta, (string) $params['slug']);
        }

        if ($routeName === 'isf.survei.show' && ! empty($params['slug'])) {
            return $this->applySurveyMetadata($meta, (string) $params['slug']);
        }

        if ($routeName === 'isf.register') {
            $meta['title'] = 'Pendaftaran Anggota | Indonesia Strategy Forum';
        } elseif ($routeName === 'isf.pencarian' || $routeName === 'isf.search') {
            $meta['title'] = 'Pencarian Terpadu | Indonesia Strategy Forum';
        } elseif ($routeName === 'isf.anggota.dashboard' || str_starts_with($routeName, 'isf.member')) {
            $meta['title'] = 'Portal Anggota | Indonesia Strategy Forum';
        }

        return $meta;
    }

    /**
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function applyArticleMetadata(array $meta, string $slug): array
    {
        try {
            $article = Article::query()->terbit()->visiblePublic()->where('slug', $slug)->first();
        } catch (\Throwable) {
            return $meta;
        }

        if (! $article) {
            return $meta;
        }

        $article->loadMissing('tags:id,name');
        $tagNames = $article->tags->pluck('name')->map(fn ($n) => trim((string) $n))->filter()->implode(', ');

        $meta['title'] = trim((string) ($article->meta_title ?? '')) !== ''
            ? trim((string) $article->meta_title)
            : "{$article->title} | Indonesia Strategy Forum";
        $meta['description'] = trim((string) ($article->meta_description ?? '')) !== ''
            ? $this->cleanDescription((string) $article->meta_description)
            : ($this->cleanDescription($article->summary ?: $article->body) ?: $meta['description']);
        $meta['image'] = $this->absoluteImageUrl($article->image_url);
        $meta['canonical'] = $this->canonicalUrl($article->detailPath());
        $meta['ogType'] = 'article';
        $meta['keywords'] = $tagNames !== ''
            ? $tagNames
            : trim("{$article->title}, {$article->categoryLabel()}, " . self::DEFAULT_KEYWORDS, ', ');
        $meta['article'] = [
            'headline' => $article->title,
            'author' => $article->author_name ?: 'Redaksi Indonesia Strategy Forum',
            'publishedAt' => $article->published_at?->toIso8601String() ?? $article->created_at?->toIso8601String(),
            'updatedAt' => $article->updated_at?->toIso8601String(),
        ];

        return $meta;
    }

    /**
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function applyTokohMetadata(array $meta, string $slug): array
    {
        try {
            $tokoh = Tokoh::query()->terbit()->where('slug', $slug)->first();
        } catch (\Throwable) {
            return $meta;
        }

        if (! $tokoh) {
            return $meta;
        }

        $position = $tokoh->position ? " — {$tokoh->position}" : '';
        $meta['title'] = "{$tokoh->name}{$position} | Indonesia Strategy Forum";
        $meta['description'] = $this->cleanDescription($tokoh->summary_analysis ?: $tokoh->bio ?: $tokoh->teaser) ?: $meta['description'];
        $meta['image'] = $this->absoluteImageUrl($tokoh->photo_url);
        $meta['canonical'] = $this->canonicalUrl("/sosok/{$tokoh->slug}");
        $meta['ogType'] = 'profile';
        $meta['keywords'] = trim("{$tokoh->name}, {$tokoh->position}, Profil Tokoh ISF, " . self::DEFAULT_KEYWORDS, ', ');

        return $meta;
    }

    /**
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function applyInfographicMetadata(array $meta, string $slug): array
    {
        try {
            $infographic = Infographic::query()->terbit()->where('slug', $slug)->first();
        } catch (\Throwable) {
            return $meta;
        }

        if (! $infographic) {
            return $meta;
        }

        $meta['title'] = "{$infographic->title} | Infografik ISF";
        $meta['description'] = $this->cleanDescription($infographic->image_alt ?: "Infografik {$infographic->title} oleh Indonesia Strategy Forum.") ?: $meta['description'];
        $meta['image'] = $this->absoluteImageUrl($infographic->image_url);
        $meta['canonical'] = $this->canonicalUrl($infographic->publicUrl());
        $meta['ogType'] = 'article';

        return $meta;
    }

    /**
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function applySurveyMetadata(array $meta, string $slug): array
    {
        try {
            $survey = Survey::query()->terbit()->where('slug', $slug)->first();
        } catch (\Throwable) {
            return $meta;
        }

        if (! $survey) {
            return $meta;
        }

        $meta['title'] = "{$survey->title} | Survei Opini Publik ISF";
        $meta['description'] = $this->cleanDescription($survey->summary ?: $survey->editorial_intro) ?: $meta['description'];
        $meta['canonical'] = $this->canonicalUrl("/survei/{$survey->slug}");
        $meta['ogType'] = 'article';

        return $meta;
    }

    private function resolveRobotsDirective(string $routeName, string $path, ?Request $request = null): string
    {
        // Staging, local, dan testing tidak boleh terindeks mesin pencari.
        if (! $this->isIndexingAllowed($request)) {
            return 'noindex, nofollow';
        }

        if (
            in_array($routeName, ['isf.register', 'isf.anggota.dashboard'], true)
            || str_starts_with($routeName, 'isf.member')
            || str_starts_with($path, '/member')
        ) {
            return 'noindex, nofollow';
        }

        if (in_array($routeName, ['isf.pencarian', 'isf.search'], true)) {
            return 'noindex, follow';
        }

        return 'index, follow, max-image-preview:large';
    }

    private function isNonProductionHost(?string $host): bool
    {
        $normalized = strtolower(trim((string) $host));
        if ($normalized === '') {
            return false;
        }

        if (in_array($normalized, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        return str_starts_with($normalized, 'staging.')
            || str_contains($normalized, '.staging.')
            || str_starts_with($normalized, 'dev.')
            || str_ends_with($normalized, '.test')
            || str_ends_with($normalized, '.local');
    }

    private function canonicalUrl(string $path): string
    {
        $cleanPath = $path === '/' ? '/beranda' : '/' . ltrim($path, '/');

        return url($cleanPath);
    }

    private function absoluteImageUrl(?string $raw): string
    {
        $path = trim((string) $raw);
        if ($path === '') {
            return url('/images/isf/ISF-Logo-2.png');
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        return url('/' . ltrim($path, '/'));
    }

    private function cleanDescription(?string $raw): string
    {
        $plain = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $raw), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        return $plain !== '' ? Str::limit($plain, 160) : '';
    }

    /**
     * @param array<string, mixed> $meta
     * @return list<array<string, mixed>>
     */
    private function buildJsonLd(array $meta): array
    {
        $baseUrl = rtrim((string) config('app.url'), '/') ?: url('/');
        $logoUrl = url('/images/isf/ISF-Logo-2.png');

        $schemas = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => 'Indonesia Strategy Forum',
                'alternateName' => 'ISF',
                'url' => $baseUrl,
                'logo' => $logoUrl,
                'description' => self::DEFAULT_DESCRIPTION,
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => 'Indonesia Strategy Forum',
                'alternateName' => 'ISF',
                'url' => $baseUrl,
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => $baseUrl . '/pencarian?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ];

        if (! empty($meta['article']) && is_array($meta['article'])) {
            $article = [
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => $meta['article']['headline'],
                'description' => $meta['description'],
                'mainEntityOfPage' => $meta['canonical'],
                'image' => [$meta['image']],
                'author' => [
                    '@type' => 'Person',
                    'name' => $meta['article']['author'],
                ],
                'publisher' => [
                    '@type' => 'Organization',
                    'name' => 'Indonesia Strategy Forum',
                    'logo' => [
                        '@type' => 'ImageObject',
                        'url' => $logoUrl,
                    ],
                ],
            ];

            if (! empty($meta['article']['publishedAt'])) {
                $article['datePublished'] = $meta['article']['publishedAt'];
            }
            if (! empty($meta['article']['updatedAt'])) {
                $article['dateModified'] = $meta['article']['updatedAt'];
            }

            $schemas[] = $article;
        }

        return $schemas;
    }
}
