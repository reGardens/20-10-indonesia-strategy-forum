<?php

namespace App\Http\Controllers\Api\Isf;

use App\Http\Controllers\AclController;
use App\Http\Controllers\Api\Isf\Cms\FooterSettingController;
use App\Http\Controllers\Controller;
use App\Http\Resources\Isf\AlertResource;
use App\Http\Resources\Isf\ArticleResource;
use App\Http\Resources\Isf\ChartResource;
use App\Http\Resources\Isf\InfographicResource;
use App\Http\Resources\Isf\TokohResource;
use App\Models\Isf\Alert;
use App\Models\Isf\Article;
use App\Models\Isf\Banner;
use App\Models\Isf\Briefing;
use App\Models\Isf\CaseEvent;
use App\Models\Isf\CaseTimeline;
use App\Models\Isf\Category;
use App\Models\Isf\Chart;
use App\Models\Isf\DatabasePeraturan;
use App\Models\Isf\Infographic;
use App\Models\Isf\LegalGlossary;
use App\Models\Isf\ParliamentSeat;
use App\Models\Isf\PolicyBrief;
use App\Models\Isf\PolicySector;
use App\Models\Isf\PolicyTracker;
use App\Models\Isf\ReaderPoll;
use App\Models\Isf\ReaderPollVote;
use App\Models\Isf\PublicQuote;
use App\Models\Isf\Letter;
use App\Models\Isf\Survey;
use App\Http\Requests\Isf\LetterSubmissionRequest;
use App\Models\Isf\TokohReview;
use App\Support\IsfRubrik;
use App\Models\Isf\Setting;
use App\Models\Isf\SosokIssue;
use App\Models\Isf\SosokPolicy;
use App\Models\Isf\Tokoh;
use App\Services\Isf\IsfCacheService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public, read-only ISF content API (GET only). Serves ONLY published
 * ("terbit") content, in the shape used by the public Vue pages.
 * Dilengkapi caching server-side otomatis & diagnostic HTTP headers.
 */
class PublicContentController extends Controller
{
    /**
     * Escape SQL LIKE wildcard characters (%, _, \) and cap query length.
     */
    protected function escapeLike(string $value, int $maxLength = 120): string
    {
        return addcslashes(mb_substr(trim($value), 0, $maxLength), '%_\\');
    }

    /**
     * Helper untuk membungkus respons dengan diagnostic cache headers.
     */
    protected function cachedResponse(array $result): JsonResponse
    {
        $response = response()->json($result['data'])
            ->header('X-Cache-Status', $result['status'])
            ->header('X-Cache-Driver', $result['driver']);

        if (!empty($result['error'])) {
            $response->header('X-Cache-Error', substr($result['error'], 0, 100));
        }

        return $response;
    }

    /**
     * GET /api/isf/beranda
     */
    public function beranda(Request $request): JsonResponse
    {
        $result = IsfCacheService::rememberWithStatus(IsfCacheService::KEY_BERANDA, function () use ($request) {
            $settings = Setting::get('beranda', [
                'topBar' => ['badge' => '', 'announcement' => '', 'info' => ''],
                'pekanIni' => ['dateStart' => null, 'dateEnd' => null],
            ]);
            $topBar = $settings['topBar'] ?? ['badge' => 'Sorotan', 'announcement' => '', 'info' => ''];
            
            $runningArticles = Article::query()->terbit()->visiblePublic()
                ->where('show_in_running_text', true)
                ->orderByRaw('CASE WHEN running_text_order IS NULL THEN 99 ELSE running_text_order END ASC')
                ->orderByDesc('created_at')
                ->limit(5)
                ->get();

            if ($runningArticles->isNotEmpty()) {
                $activeTopBars = $runningArticles->values()->map(function (Article $a, int $idx) {
                    $pubDate = $a->published_at ? $a->published_at->format('d M Y') : 'Edisi Pekan Ini';
                    $url = $a->publicUrl();
                    return [
                        'id' => (string) $a->id,
                        'badge' => $a->categoryLabel(),
                        'announcement' => $a->title,
                        'info' => $pubDate,
                        'url' => $url,
                        'to' => $url,
                        'status' => 'terbit',
                        'order' => $a->running_text_order ?? ($idx + 1),
                    ];
                })->all();
            } else {
                $topBars = $settings['topBars'] ?? null;
                if ($topBars === null) {
                    $topBars = [
                        [
                            'badge' => !empty($topBar['badge']) ? $topBar['badge'] : 'Sorotan',
                            'announcement' => !empty($topBar['announcement']) ? $topBar['announcement'] : 'KUHP baru resmi berlaku sejak 2 Januari 2026 — simak dampaknya bagi dunia usaha.',
                            'info' => !empty($topBar['info']) ? $topBar['info'] : 'Edisi Pekan Ini',
                            'status' => 'terbit',
                        ],
                        [
                            'badge' => 'Regulasi',
                            'announcement' => 'DPR jadwalkan rapat kerja lanjutan pembahasan RUU Perampasan Aset bersama pemerintah.',
                            'info' => 'Pembaruan Terkini',
                            'status' => 'terbit',
                        ],
                        [
                            'badge' => 'Kebijakan',
                            'announcement' => 'Pedoman tata kelola dan kepatuhan ESG korporasi mulai diimplementasikan bertahap.',
                            'info' => 'Sorotan Industri',
                            'status' => 'terbit',
                        ],
                    ];
                }
                $activeTopBars = array_values(array_filter($topBars, fn($item) => ($item['status'] ?? 'terbit') === 'terbit'));
                if (empty($activeTopBars) && !empty($topBar['announcement'])) {
                    $activeTopBars = [$topBar];
                }
                $activeTopBars = array_map(function ($it) {
                    $targetUrl = $it['url'] ?? ($it['link'] ?? '');
                    $it['url'] = $targetUrl;
                    $it['to'] = $targetUrl;
                    return $it;
                }, $activeTopBars);
            }

            $banners = Banner::query()->terbit()
                ->orderBy('order', 'asc')
                ->orderByDesc('id')
                ->get()
                ->map(fn(Banner $b) => [
                    'id' => (string) $b->id,
                    'kicker' => $b->kicker,
                    'title' => $b->title,
                    'deck' => $b->deck,
                    'to' => $b->to ?: '#',
                    'imageUrl' => $b->image_url,
                    'desktopImageUrl' => $b->desktop_image_url ?: $b->image_url,
                    'mobileImageUrl' => $b->image_url ?: $b->desktop_image_url,
                    'imageLabel' => $b->image_label ?: $b->title,
                ]);

            $topNewsCollection = Article::currentTopNews(3);
            if ($topNewsCollection->isNotEmpty()) {
                $topNewsCollection->load(['relatedTokohs' => fn ($q) => $q->terbit()->select('isf_tokohs.id', 'slug', 'name', 'position', 'photo_url', 'status')]);
            }
            $hero = $topNewsCollection->first();
            $topNewsItems = $topNewsCollection->values()->map(
                fn (Article $a) => (new ArticleResource($a))->hero()
            )->all();

            $terkini = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()->where('show_in_terkini', true)
                ->orderByDesc('created_at')->orderByDesc('id')->limit(6)->get();

            $selectedInfografik = Infographic::query()->terbit()
                ->where('show_in_beranda', true)
                ->orderByRaw('CASE WHEN beranda_order IS NULL THEN 99 ELSE beranda_order END ASC')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(6)
                ->get();

            $infografik = $selectedInfografik->isNotEmpty()
                ? $selectedInfografik
                : Infographic::query()->terbit()
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(6)
                    ->get();

            $charts = Chart::query()
                ->with(['article', 'sosoks'])
                ->terbit()
                ->where('is_sample', false)
                ->where('is_beranda', true)
                ->orderBy('order')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit(3)
                ->get();
            $chart = $charts->first();

            $roleCategoryMap = $this->lembagaLabelMap();
            $pekanIniItems = Tokoh::query()
                ->terbit()
                ->orderByDesc('id')
                ->get()
                ->map(fn (Tokoh $tokoh) => (new TokohResource($tokoh))->pekanIniItem($roleCategoryMap))
                ->all();

            $mediaSorotan = $settings['mediaSorotan'] ?? [];
            $activeMedia = array_values(array_filter($mediaSorotan, fn($item) => ($item['status'] ?? 'terbit') === 'terbit'));
            if (empty($activeMedia)) {
                $activeMedia = $this->defaultMediaItems();
            }
            usort($activeMedia, function ($a, $b) {
                $pubA = strtotime($a['publishedAt'] ?? ($a['published_at'] ?? '1970-01-01'));
                $pubB = strtotime($b['publishedAt'] ?? ($b['published_at'] ?? '1970-01-01'));
                if ($pubA !== $pubB) {
                    return $pubB <=> $pubA;
                }
                $timeA = strtotime($a['created_at'] ?? ($a['createdAt'] ?? '1970-01-01'));
                $timeB = strtotime($b['created_at'] ?? ($b['createdAt'] ?? '1970-01-01'));
                if ($timeA !== $timeB) {
                    return $timeB <=> $timeA;
                }
                return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
            });
            $activeMedia = array_map(function ($it) {
                $pub = $it['publishedAt'] ?? ($it['published_at'] ?? date('Y-m-d'));
                $it['publishedAt'] = $pub;
                $it['published_at'] = $pub;
                $it['to'] = '/media/' . ($it['id'] ?? 1);
                return $it;
            }, $activeMedia);

            $hotNews = $settings['hotNews'] ?? null;
            $activeHotNews = is_array($hotNews)
                ? array_values(array_filter($hotNews, fn($item) => ($item['status'] ?? 'terbit') === 'terbit'))
                : [];

            $categoryMap = [
                'hukum & regulasi' => 'Hukum',
                'kebijakan publik' => 'Kebijakan Publik',
                // RUU & Ekonomi digabung ke Hukum & Kebijakan (migration 2026_11_14_000003).
                'ekonomi & pasar' => 'Kebijakan Publik',
                'ruu' => 'Hukum',
                'kebijakan' => 'Kebijakan Publik',
                'ekonomi' => 'Kebijakan Publik',
                'politik & parlemen' => 'Politik',
                'kebijakan publik & fiskal' => 'Kebijakan Publik',
                'politik' => 'Politik',
                'hukum' => 'Hukum',
            ];

            $activeHotNews = array_map(function ($it) use ($categoryMap) {
                $cat = $it['category'] ?? '';
                $key = strtolower(trim((string) $cat));
                if (isset($categoryMap[$key])) {
                    $it['category'] = $categoryMap[$key];
                }
                return $it;
            }, $activeHotNews);

            if (empty($activeHotNews)) {
                $categoriesBySlug = Category::query()->terbit()->pluck('name', 'slug')->all();
                $activeHotNews = Article::query()->terbit()->visiblePublic()
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                    ->map(function (Article $a) use ($categoriesBySlug) {
                        $catSlug = strtolower(trim((string) $a->category));
                        // Label pendek kategori (Politik / Hukum / Kebijakan) agar ticker tetap ringkas.
                $catLabel = $a->categoryKey() ? \App\Support\IsfRubrik::label($a->categoryKey()) : ($categoriesBySlug[$catSlug] ?? ($a->category ? ucfirst($a->category) : 'Berita Utama'));
                        return [
                            'id' => (string) $a->id,
                            'title' => $a->title,
                            'category' => $catLabel,
                            'to' => $a->publicUrl(),
                            'url' => $a->publicUrl(),
                            'published_at' => $a->published_at ? $a->published_at->format('d M Y') : date('d M Y'),
                            'status' => 'terbit',
                        ];
                    })
                    ->all();
            }

            if (empty($activeHotNews)) {
                $activeHotNews = [
                    [
                        'id' => 1,
                        'title' => 'RUU Perampasan Aset Masuk Pembahasan Tingkat I di DPR Pekan Ini',
                        'to' => '/beranda',
                        'url' => '/beranda',
                        'category' => 'Hukum',
                        'published_at' => date('d M Y'),
                        'status' => 'terbit',
                    ],
                    [
                        'id' => 2,
                        'title' => 'Kemenkeu Rilis Panduan Insentif Fiskal Transisi Energi Terbarukan 2026',
                        'to' => '/beranda',
                        'url' => '/beranda',
                        'category' => 'Kebijakan',
                        'published_at' => date('d M Y'),
                        'status' => 'terbit',
                    ],
                ];
            }

            $topRankArticles = Article::query()->terbit()->visiblePublic()
                ->where('show_in_top_rank', true)
                ->orderByRaw('CASE WHEN top_rank_order IS NULL THEN 99 ELSE top_rank_order END ASC')
                ->orderByDesc('created_at')
                ->limit(3)
                ->get();

            if ($topRankArticles->isNotEmpty()) {
                $activeTopRank = $topRankArticles->values()->map(function (Article $a, int $idx) {
                    return [
                        'id' => (string) $a->id,
                        'rank' => (int) ($a->top_rank_order ?? ($idx + 1)),
                        'title' => $a->title,
                        'summary' => $a->summary ?: Str::limit(strip_tags((string) $a->body), 120),
                        'author' => $a->author_name ?: 'Redaksi ISF',
                        'image_url' => $a->image_url,
                        'to' => $a->publicUrl(),
                        'url' => $a->publicUrl(),
                        'published_at' => $a->published_at ? $a->published_at->format('d M Y') : date('d M Y'),
                        'status' => 'terbit',
                    ];
                })->all();
            } else {
                $topRankItems = $settings['topRank'] ?? [];
                $activeTopRank = is_array($topRankItems)
                    ? array_values(array_filter($topRankItems, fn($it) => ($it['status'] ?? 'terbit') === 'terbit'))
                    : [];

                if (empty($activeTopRank)) {
                    $activeTopRank = Article::query()->terbit()->visiblePublic()
                        ->orderByDesc('created_at')
                        ->orderByDesc('id')
                        ->limit(3)
                        ->get()
                        ->values()
                        ->map(function (Article $a, int $idx) {
                            return [
                                'id' => (string) $a->id,
                                'rank' => $idx + 1,
                                'title' => $a->title,
                                'summary' => $a->summary ?: Str::limit(strip_tags((string) $a->body), 120),
                                'author' => $a->author_name ?: 'Redaksi ISF',
                                'image_url' => $a->image_url,
                                'to' => $a->publicUrl(),
                                'url' => $a->publicUrl(),
                                'published_at' => $a->published_at ? $a->published_at->format('d M Y') : date('d M Y'),
                                'status' => 'terbit',
                            ];
                        })
                        ->all();
                } else {
                    usort($activeTopRank, fn($a, $b) => ((int) ($a['rank'] ?? 0)) <=> ((int) ($b['rank'] ?? 0)));
                    $activeTopRank = array_map(function ($it, $idx) {
                        $it['rank'] = (int) ($it['rank'] ?? ($idx + 1));
                        $it['to'] = $it['url'] ?? '/beranda';
                        return $it;
                    }, $activeTopRank, array_keys($activeTopRank));
                }
            }

            return [
                'topBar' => $settings['topBar'] ?? null,
                'topBars' => $activeTopBars,
                'banners' => $banners,
                'hotNews' => $activeHotNews,
                'topRank' => $activeTopRank,
                'hero' => $hero ? (new ArticleResource($hero))->hero() : null,
                'topNews' => $topNewsItems,
                'factBlocks' => $hero?->fact_blocks ?? [],
                'chart' => $chart ? (new ChartResource($chart))->resolve($request) : null,
                'charts' => ChartResource::collection($charts)->resolve($request),
                'mediaSorotan' => $activeMedia,
                'terkini' => ArticleResource::collection($terkini)->resolve($request),
                'infografik' => InfographicResource::collection($infografik)->resolve($request),
                'pekanIni' => [
                    'dateStart' => null,
                    'dateEnd' => null,
                    'items' => $pekanIniItems,
                ],
                'sections' => $this->getBerandaSections($request, $activeMedia),
                'contentVisibility' => AclController::landingContentVisibility(),
            ];
        });

        $direktoriPool = $result['data']['pekanIni']['items'] ?? [];
        if (is_array($direktoriPool) && count($direktoriPool) > 0) {
            $result['data']['pekanIni']['items'] = $this->randomizeDirektoriSosokItems($direktoriPool, 12);
        }

        return $this->cachedResponse($result);
    }

    /**
     * GET /api/isf/infografik
     */
    public function infografik(Request $request): JsonResponse
    {
        $result = IsfCacheService::rememberWithStatus(IsfCacheService::KEY_INFOGRAFIK, function () use ($request) {
            $infografik = Infographic::query()->terbit()
                ->orderByDesc('created_at')->orderByDesc('id')->get();

            $issueMap = Schema::hasTable('isf_sosok_issues')
                ? SosokIssue::query()->orderBy('nama')->pluck('nama', 'slug')->all()
                : [];

            $resolved = collect(InfographicResource::collection($infografik)->resolve($request))
                ->map(function (array $row) use ($issueMap) {
                    $slugs = array_values(array_filter(array_map('strval', (array) ($row['issues'] ?? []))));
                    $row['issueLabels'] = array_map(
                        fn (string $s) => ['slug' => $s, 'nama' => $issueMap[$s] ?? ucwords(str_replace('-', ' ', $s))],
                        $slugs
                    );
                    return $row;
                })
                ->values()
                ->all();

            return [
                'data' => $resolved,
                'issueOptions' => collect($issueMap)->map(fn ($nama, $slug) => ['slug' => $slug, 'nama' => $nama])->values()->all(),
            ];
        });

        return $this->cachedResponse($result);
    }

    /**
     * GET /api/isf/infografik/{slug}
     *
     * Detail infografik publik (hanya status terbit) + infografik lain
     * (kategori sama didahulukan, dilengkapi yang terbaru).
     */
    public function infografikDetail(Request $request, string $slug): JsonResponse
    {
        $item = Infographic::query()->terbit()->where('slug', $slug)->first();

        if (!$item) {
            return $this->notFound('Infografik tidak ditemukan.');
        }

        $sameCategory = $item->category
            ? Infographic::query()->terbit()
                ->where('category', $item->category)
                ->whereKeyNot($item->getKey())
                ->orderByDesc('created_at')->orderByDesc('id')
                ->take(4)->get()
            : collect();

        $others = $sameCategory;
        if ($others->count() < 4) {
            $fill = Infographic::query()->terbit()
                ->whereKeyNot($item->getKey())
                ->whereNotIn('id', $sameCategory->modelKeys())
                ->orderByDesc('created_at')->orderByDesc('id')
                ->take(4 - $others->count())->get();
            $others = $others->concat($fill);
        }

        $detailData = (new InfographicResource($item))->resolve($request);

        $relatedArticleIds = array_values(array_filter(array_map('intval', (array) ($item->related_article_ids ?? []))));
        $detailData['relatedArticles'] = ! empty($relatedArticleIds)
            ? Article::query()
                ->terbit()
                ->withPublicRelatedTokohs()
                ->whereIn('id', $relatedArticleIds)
                ->get()
                ->map($this->articleCardMapper($this->categoryLabeler()))
                ->values()
                ->all()
            : [];

        $relatedTokohIds = array_values(array_filter(array_map('intval', (array) ($item->related_tokoh_ids ?? []))));
        $detailData['relatedTokohs'] = ! empty($relatedTokohIds)
            ? Tokoh::query()
                ->terbit()
                ->withAvg('reviews as rating_average', 'rating')
                ->withCount('reviews as rating_count')
                ->whereIn('id', $relatedTokohIds)
                ->get()
                ->map($this->sosokCardMapper())
                ->values()
                ->all()
            : [];

        $issueSlugs = array_values(array_filter(array_map('strval', (array) ($item->issues ?? []))));
        $issueMap = ! empty($issueSlugs) && Schema::hasTable('isf_sosok_issues')
            ? SosokIssue::query()->whereIn('slug', $issueSlugs)->pluck('nama', 'slug')->all()
            : [];
        $detailData['issueLabels'] = array_map(
            fn (string $s) => ['slug' => $s, 'nama' => $issueMap[$s] ?? ucwords(str_replace('-', ' ', $s))],
            $issueSlugs
        );

        return response()->json([
            'data' => $detailData,
            'related' => InfographicResource::collection($others->values())->resolve($request),
        ]);
    }

    /**
     * GET /api/isf/tokoh/{slug}
     */
    public function tokoh(Request $request, string $slug): JsonResponse
    {
        $tokoh = Tokoh::query()->terbit()->where('slug', $slug)->first();

        if (!$tokoh) {
            return $this->notFound('Tokoh tidak ditemukan.');
        }

        $result = IsfCacheService::rememberWithStatus(IsfCacheService::PREFIX_TOKOH . $slug, function () use ($request, $tokoh) {
            return (new TokohResource($tokoh))->resolve($request);
        });

        return $this->cachedResponse($result);
    }

    /**
     * GET /api/isf/anggota
     */
    public function anggota(Request $request): JsonResponse
    {
        $result = IsfCacheService::rememberWithStatus(IsfCacheService::KEY_ANGGOTA, function () use ($request) {
            $alerts = Alert::query()->terbit()->orderByDesc('date')->orderByDesc('id')->get();

            // "Tautan Langsung" is navigation: computed from the current weekly content.
            // The public briefing preview 404s without a published briefing, so link it only when one exists.
            $tautan = [];
            if (Briefing::query()->terbit()->exists()) {
                $tautan[] = ['label' => 'Pratinjau Email Briefing', 'href' => '/anggota/briefing/preview', 'type' => 'external'];
            }
            $tautan[] = ['label' => 'Beranda ISF', 'to' => '/beranda'];

            return [
                'user' => Setting::get('anggota', [
                    'name' => '',
                    'role' => '',
                    'organization' => '',
                    'plan' => '',
                    'sektor' => [],
                ]),
                'alerts' => AlertResource::collection($alerts)->resolve($request),
                'tautanLangsung' => $tautan,
            ];
        });

        return $this->cachedResponse($result);
    }


    /**
     * Endpoint diagnostik & auto-heal: membersihkan cache Laravel & auto-heal Redis.
     * Dapat diakses langsung via browser tanpa terminal.
     */
    public function cacheHeal(): JsonResponse
    {
        $artisanCleared = false;
        $artisanOutput = '';
        try {
            \Illuminate\Support\Facades\Artisan::call('optimize:clear');
            $artisanCleared = true;
            $artisanOutput = trim(\Illuminate\Support\Facades\Artisan::output());
        } catch (\Throwable $e) {
            $artisanOutput = $e->getMessage();
        }

        $driver = (string) config('cache.default', 'file');
        $healed = IsfCacheService::healRedisMisconf();

        $testResult = 'skipped';
        if ($driver === 'redis' || $healed) {
            try {
                \Illuminate\Support\Facades\Cache::put('isf:test:ping', 'pong', 60);
                $testVal = \Illuminate\Support\Facades\Cache::get('isf:test:ping');
                $testResult = $testVal === 'pong' ? 'SUCCESS (WRITE & READ OK)' : 'FAILED_READ';
            } catch (\Throwable $e) {
                $testResult = 'FAILED: ' . $e->getMessage();
            }
        }

        return response()->json([
            'success' => true,
            'optimize_clear' => $artisanCleared,
            'optimize_output' => $artisanOutput,
            'driver' => $driver,
            'auto_heal_executed' => $healed,
            'cache_write_test' => $testResult,
            'message' => 'Cache aplikasi, config, route, dan view berhasil dibersihkan.',
        ]);
    }

    /**
     * Detail media sorotan publik dengan embed video & artikel ulasan pendamping.
     */
    public function mediaDetail(Request $request, string $id): JsonResponse
    {
        $settings = Setting::get('beranda', []);
        $mediaSorotan = $settings['mediaSorotan'] ?? [];
        $activeMedia = array_values(array_filter($mediaSorotan, fn($item) => ($item['status'] ?? 'terbit') === 'terbit'));

        if (empty($activeMedia)) {
            $activeMedia = $this->defaultMediaItems();
        }

        $item = collect($activeMedia)->first(function ($it) use ($id) {
            return (string) ($it['id'] ?? '') === (string) $id
                || (string) ($it['slug'] ?? '') === (string) $id;
        });

        if (!$item) {
            return $this->notFound('Media sorotan tidak ditemukan.');
        }

        // Normalisasi URL YouTube dummy agar player embed video selalu memuat video valid
        if (empty($item['mediaUrl']) || $item['mediaUrl'] === 'https://www.youtube.com' || $item['mediaUrl'] === 'https://www.youtube.com/') {
            $item['mediaUrl'] = 'https://www.youtube.com/watch?v=aBxlmrCPjBA';
        }

        if (empty($item['content'])) {
            $item['content'] = $this->generateDefaultCompanionArticle($item);
        }
        if (empty($item['summary'])) {
            $item['summary'] = $item['title'] . ' — Diskusi dan ulasan strategis dari Dewan Pakar Indonesia Strategy Forum.';
        }
        if (empty($item['author'])) {
            $item['author'] = 'Tim Redaksi ISF';
        }

        $related = array_values(array_filter($activeMedia, fn($it) => (string) ($it['id'] ?? '') !== (string) ($item['id'] ?? '')));
        $related = array_slice($related, 0, 4);

        $recentArticles = Article::query()->terbit()->visiblePublic()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(4)
            ->get();
        $recentArticlesFormatted = ArticleResource::collection($recentArticles)->resolve($request);

        return response()->json([
            'data' => $item,
            'related' => $related,
            'recentArticles' => $recentArticlesFormatted,
        ]);
    }

    /**
     * GET /api/isf/media-sorotan
     * Menyajikan daftar item sorotan terurut berdasarkan unggahan terbaru (created_at desc) dengan status terbit.
     */
    public function mediaSorotan(Request $request): JsonResponse
    {
        $settings = Setting::get('beranda', []);
        $mediaSorotan = $settings['mediaSorotan'] ?? [];
        $activeMedia = array_values(array_filter($mediaSorotan, fn($item) => ($item['status'] ?? 'terbit') === 'terbit'));

        if (empty($activeMedia)) {
            $activeMedia = $this->defaultMediaItems();
        }

        usort($activeMedia, function ($a, $b) {
            $pubA = strtotime($a['publishedAt'] ?? ($a['published_at'] ?? '1970-01-01'));
            $pubB = strtotime($b['publishedAt'] ?? ($b['published_at'] ?? '1970-01-01'));
            if ($pubA !== $pubB) {
                return $pubB <=> $pubA;
            }
            $timeA = strtotime($a['created_at'] ?? ($a['createdAt'] ?? '1970-01-01'));
            $timeB = strtotime($b['created_at'] ?? ($b['createdAt'] ?? '1970-01-01'));
            if ($timeA !== $timeB) {
                return $timeB <=> $timeA;
            }
            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });

        $activeMedia = array_map(function ($it, $idx) {
            $pub = $it['publishedAt'] ?? ($it['published_at'] ?? date('Y-m-d'));
            $it['publishedAt'] = $pub;
            $it['published_at'] = $pub;
            $it['imageUrl'] = $this->resolveMediaThumbnailUrl($it, $idx);
            $it['to'] = '/media/' . ($it['id'] ?? 1);
            return $it;
        }, $activeMedia, array_keys($activeMedia));

        $platform = strtolower(trim((string) $request->query('platform', '')));
        if ($platform !== '' && $platform !== 'semua') {
            $activeMedia = array_values(array_filter($activeMedia, function ($it) use ($platform) {
                return strtolower(trim((string) ($it['category'] ?? ''))) === $platform;
            }));
        }

        $q = strtolower(trim((string) $request->query('q', '')));
        if ($q !== '') {
            $activeMedia = array_values(array_filter($activeMedia, function ($it) use ($q) {
                return str_contains(strtolower((string) ($it['title'] ?? '')), $q)
                    || str_contains(strtolower((string) ($it['summary'] ?? '')), $q)
                    || str_contains(strtolower((string) ($it['author'] ?? '')), $q)
                    || str_contains(strtolower((string) ($it['label'] ?? '')), $q);
            }));
        }

        return response()->json([
            'data' => $activeMedia,
            'total' => count($activeMedia),
        ]);
    }

    /**
     * GET /api/isf/insight
     * Arsip publik ISF Insight (non-sample, status terbit) dengan filter topik/sektor, tipe sumber, pencarian, dan paginasi.
     */
    public function insight(Request $request): JsonResponse
    {
        $query = Chart::query()
            ->with(['article', 'sosoks'])
            ->terbit()
            ->where('is_sample', false);

        $sector = strtolower(trim((string) $request->query('sector', '')));
        if ($sector !== '' && $sector !== 'semua') {
            $query->where('sector', $sector);
        }

        $aspek = trim((string) $request->query('aspek', ''));
        if ($aspek !== '' && strtolower($aspek) !== 'semua') {
            $query->where('aspek_evaluasi', 'like', '%' . $this->escapeLike($aspek) . '%');
        }

        $sourceType = strtolower(trim((string) $request->query('source_type', '')));
        if (in_array($sourceType, ['internal', 'eksternal'], true)) {
            $query->where('source_type', $sourceType);
        }

        $keyword = trim((string) $request->query('q', ''));
        if ($keyword !== '') {
            $like = '%' . addcslashes($keyword, '\\%_') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('aspek_evaluasi', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('author_name', 'like', $like);
            });
        }

        $date = trim((string) $request->query('date', ''));
        if ($date !== '') {
            $query->whereDate('created_at', $date);
        }

        $perPage = max(3, min(24, (int) $request->query('per_page', 9)));
        $paginator = $query
            ->orderByDesc('is_beranda')
            ->orderBy('order')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $sectors = Chart::query()
            ->terbit()
            ->where('is_sample', false)
            ->whereNotNull('sector')
            ->where('sector', '!=', '')
            ->distinct()
            ->orderBy('sector')
            ->pluck('sector')
            ->values()
            ->all();

        $dbAspek = Chart::query()
            ->terbit()
            ->where('is_sample', false)
            ->whereNotNull('aspek_evaluasi')
            ->where('aspek_evaluasi', '!=', '')
            ->distinct()
            ->pluck('aspek_evaluasi')
            ->values()
            ->all();

        $aspekOptions = collect(Chart::OFFICIAL_ASPEK_OPTIONS)
            ->merge($dbAspek)
            ->map(fn ($v) => trim((string) $v))
            ->filter(fn ($v) => $v !== '')
            ->unique()
            ->values()
            ->all();

        return response()->json([
            'data' => ChartResource::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'sectors' => $sectors,
            'aspekOptions' => $aspekOptions,
        ]);
    }

    /**
     * GET /api/isf/artikel/{slug}
     *
     * Detail artikel publik (hanya status terbit) beserta artikel terkait
     * (kategori sama) dan artikel terbaru untuk sidebar.
     */
    public function artikel(Request $request, string $slug): JsonResponse
    {
        $article = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()->withPublicTags()->where('slug', $slug)->first();

        if (!$article) {
            return $this->notFound('Artikel tidak ditemukan.');
        }

        $categoryLabel = $this->categoryLabeler();
        $card = $this->articleCardMapper($categoryLabel);

        // Terkait: artikel lain dalam kategori yang sama.
        $categoryKey = $article->categoryKey();
        $relatedCategories = $categoryKey ? IsfRubrik::categories($categoryKey) : array_filter([$article->category]);

        $related = $relatedCategories
            ? Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()
                ->whereIn('category', $relatedCategories)
                ->whereKeyNot($article->getKey())
                ->orderByDesc('created_at')->orderByDesc('id')
                ->take(3)->get()
            : collect();

        $recent = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()
            ->whereKeyNot($article->getKey())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->take(5)->get();

        $factBlocks = collect(is_array($article->fact_blocks) ? $article->fact_blocks : [])
            ->filter(fn($b) => is_array($b) && trim((string) ($b['claim'] ?? '')) !== '')
            ->map(fn($b) => [
                'claim' => (string) $b['claim'],
                'sourceUrl' => (string) ($b['sourceUrl'] ?? ''),
                'sourceTitle' => (string) ($b['sourceTitle'] ?? ''),
                'sourceDate' => (string) ($b['sourceDate'] ?? ''),
            ])
            ->values()
            ->all();

        $customParentCat = null;
        if (!$categoryKey && $article->category) {
            $customParentCat = Category::query()
                ->whereNull('parent_id')
                ->where('slug', strtolower(trim((string) $article->category)))
                ->first(['slug', 'name', 'description']);
        }

        $resolvedKategori = $categoryKey
            ? array_merge(IsfRubrik::summary($categoryKey) ?? [], [
                'rubrikTo' => IsfRubrik::rubrikPath($categoryKey),
            ])
            : ($customParentCat ? [
                'key' => $customParentCat->slug,
                'title' => $customParentCat->name,
                'label' => $customParentCat->name,
                'description' => $customParentCat->description ?? '',
                'to' => '/artikel/' . $customParentCat->slug,
                'rubrikTo' => '/' . $customParentCat->slug,
            ] : null);

        $matchedInsight = Chart::query()
            ->with(['article', 'sosoks'])
            ->terbit()
            ->where('is_sample', false)
            ->where('article_id', $article->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'data' => [
                'id' => $article->id,
                'slug' => $article->slug,
                'title' => $article->title,
                'category' => $categoryKey ? IsfRubrik::label($categoryKey) : ($customParentCat?->name ?? $categoryLabel($article->category)),
                'categorySlug' => $categoryKey ?? $article->category,
                // URL kanonis /artikel/{kategori}/{slug} + kategori untuk breadcrumb (→ /artikel/{kategori}).
                'path' => $article->detailPath(),
                'kategori' => $resolvedKategori,
                'summary' => $article->summary ?? '',
                'body' => $article->body ?? '',
                'publishedAt' => $article->published_at?->format('Y-m-d'),
                'readingMinutes' => $article->reading_minutes,
                'imageUrl' => $article->image_url,
                'imageAlt' => $article->image_alt ?: $article->title,
                'author' => [
                    'name' => $article->author_name ?: 'Tim Riset ISF',
                    'role' => $article->author_role ?? '',
                ],
                'factBlocks' => $factBlocks,
                'bacaJuga' => $article->publicBacaJugaPayload(),
                'relatedTokoh' => $article->publicRelatedTokohsPayload(),
                'tags' => $article->publicTagsPayload(),
                'insight' => $matchedInsight ? (new ChartResource($matchedInsight))->resolve($request) : null,
            ],
            'related' => $related->map($card)->values()->all(),
            'recentArticles' => $recent->map($card)->values()->all(),
        ]);
    }

    /**
     * GET /api/isf/kategori/{kategori}?offset=N&limit=N
     *
     * Daftar artikel terbit satu kategori (terbaru dulu) untuk halaman /artikel/{kategori}.
     * Default 7 = 1 Sorotan Utama + 6 Artikel Terbaru; "Lihat lainnya" memuat 6 berikutnya (offset).
     */
    public function kategori(Request $request, string $kategori): JsonResponse
    {
        $slug = strtolower(trim($kategori));
        $subkategori = $request->query('subkategori') ? strtolower(trim((string) $request->query('subkategori'))) : null;

        $cmsCategory = Category::query()
            ->whereNull('parent_id')
            ->where('slug', $slug)
            ->first(['id', 'slug', 'name', 'description']);

        $customCategory = null;
        if (!IsfRubrik::exists($kategori)) {
            $customCategory = $cmsCategory;
            if (!$customCategory) {
                return $this->notFound('Kategori tidak ditemukan.');
            }
        }

        $offset = max(0, (int) $request->input('offset', 0));
        $limit = min(24, max(1, (int) $request->input('limit', 7)));

        $matchSlugs = $customCategory ? [$customCategory->slug] : IsfRubrik::categories($kategori);
        $query = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()->whereIn('category', $matchSlugs);
        if ($subkategori && !in_array($subkategori, ['all', 'semua'], true)) {
            $strippedSub = $this->normalizeCardSubcategory($subkategori) ?? $subkategori;
            $subCandidates = array_values(array_unique([$subkategori, $strippedSub, "{$slug}-{$strippedSub}"]));
            $query->whereIn('subcategory', $subCandidates);
        }

        $total = (clone $query)->count();
        $items = $query->orderByDesc('created_at')->orderByDesc('id')
            ->skip($offset)->take($limit)->get();

        $card = $this->articleCardMapper($this->categoryLabeler());
        $next = $offset + $items->count();

        $parentForSubs = $cmsCategory ?: IsfRubrik::cmsCategory($kategori);
        $landingVisibility = AclController::landingContentVisibility();
        $subcategories = $parentForSubs
            ? Category::query()
                ->terbit()
                ->where('parent_id', $parentForSubs->id)
                ->orderBy('order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'name', 'slug', 'description', 'color'])
                ->filter(fn (Category $c) => ($landingVisibility["subkategori_{$c->id}"] ?? true) !== false)
                ->map(fn (Category $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'slug' => strtolower(trim((string) $c->slug)),
                    'description' => $c->description ?? '',
                    'color' => $c->color,
                ])
                ->values()
                ->all()
            : [];

        $kategoriSummary = $customCategory ? [
            'key' => $customCategory->slug,
            'title' => $customCategory->name,
            'label' => $customCategory->name,
            'description' => $customCategory->description ?? '',
            'to' => '/artikel/' . $customCategory->slug,
            'rubrikTo' => '/' . $customCategory->slug,
            'subkategori' => $subcategories,
            'activeSubkategori' => $subkategori,
        ] : array_merge(IsfRubrik::summary($kategori) ?? [], [
            'rubrikTo' => IsfRubrik::rubrikPath($kategori),
            'subkategori' => $subcategories,
            'activeSubkategori' => $subkategori,
        ]);

        return response()->json([
            'kategori' => $kategoriSummary,
            'data' => $items->map($card)->values()->all(),
            'meta' => [
                'offset' => $offset,
                'total' => $total,
                'nextOffset' => $next < $total ? $next : null,
            ],
        ]);
    }

    /**
     * Label kategori artikel (nama Kategori CMS bila ada).
     */
    private function categoryLabeler(): \Closure
    {
        $categoriesBySlug = Category::query()->terbit()->pluck('name', 'slug')->all();

        return function (?string $category) use ($categoriesBySlug): string {
            $key = strtolower(trim((string) $category));
            if ($key === '') {
                return 'Analisis';
            }

            return $categoriesBySlug[$key] ?? ucfirst($key);
        };
    }

    /**
     * Expand subkategori slug (mendukung bentuk tanpa prefiks maupun berprefiks)
     * serta memastikan subkategori yang valid di halaman rubrik selalu memfilter query.
     *
     * @return string[]|null  null jika tidak ada filter aktif; [] jika slug di luar daftar yang diizinkan
     */
    private function expandSubcategoryFilter(?string $subkategori, string $prefix, array $allowedSubcategories = []): ?array
    {
        if ($subkategori === null) {
            return null;
        }
        $clean = strtolower(trim($subkategori));
        if ($clean === '' || in_array($clean, ['all', 'semua'], true)) {
            return null;
        }
        $stripped = $this->normalizeCardSubcategory($clean) ?? $clean;

        if (! empty($allowedSubcategories)) {
            $allowedSet = array_flip(array_map('strtolower', $allowedSubcategories));
            if (
                ! isset($allowedSet[$clean]) &&
                ! isset($allowedSet[$stripped]) &&
                ! isset($allowedSet["{$prefix}-{$stripped}"])
            ) {
                return [];
            }
        }

        return array_values(array_unique([$clean, $stripped, "{$prefix}-{$stripped}"]));
    }

    /**
     * Normalisasi tampilan slug subkategori pada kartu publik
     * (menghapus prefiks rubrik seperti kebijakan- / opini- agar konsisten).
     */
    private function normalizeCardSubcategory(?string $subcategory): ?string
    {
        if ($subcategory === null) {
            return null;
        }

        $trimmed = trim($subcategory);
        if ($trimmed === '') {
            return null;
        }

        foreach (['politik-', 'hukum-', 'kebijakan-', 'opini-'] as $prefix) {
            if (str_starts_with($trimmed, $prefix)) {
                return substr($trimmed, strlen($prefix));
            }
        }

        return $trimmed;
    }

    /**
     * Bentuk kartu artikel publik (detail terkait, sidebar, rubrik).
     */
    private function articleCardMapper(\Closure $categoryLabel): \Closure
    {
        return fn(Article $a) => [
            'id' => $a->id,
            'slug' => $a->slug,
            'title' => $a->title,
            'category' => $a->categoryKey() ? IsfRubrik::label($a->categoryKey()) : $categoryLabel($a->category),
            'subcategory' => $this->normalizeCardSubcategory($a->subcategory),
            'summary' => $a->summary ?? '',
            'publishedAt' => $a->published_at?->format('Y-m-d'),
            'readingMinutes' => $a->reading_minutes,
            'imageUrl' => $a->image_url,
            'imageAlt' => $a->image_alt ?: $a->title,
            'author' => $a->author_name ?: 'Tim Riset ISF',
            'is_by_member' => (bool) $a->is_by_member,
            'to' => $a->publicUrl(),
            'relatedTokoh' => $a->publicRelatedTokohsPayload(),
        ];
    }

    /**
     * GET /api/isf/politik
     *
     * Halaman Rubrik Politik:
     * - Daftar artikel politik terbit dengan headline utama
     * - Sub-kategori: Pemilu & Pilkada, DPR/DPD/MPR, Eksekutif, Dinamika Partai
     * - Pagination: page, limit, total, lastPage
     * - Infografis interaktif: Peta Kursi Parlemen
     * - Profil Tokoh Politik: kartu biodata tokoh terpilih (show_in_politik = true)
     */
    public function politik(Request $request): JsonResponse
    {
        $subkategori = $request->query('subkategori') ? strtolower(trim((string) $request->query('subkategori'))) : null;
        $requestedKategori = $request->query('kategori') ? strtolower(trim((string) $request->query('kategori'))) : null;
        $search = $request->query('q') ? trim((string) $request->query('q')) : null;
        $date = $request->query('date') ? trim((string) $request->query('date')) : null;
        $page = max(1, (int) $request->input('page', 1));
        $limit = min(48, max(1, (int) $request->input('limit', 12)));

        $isCustomKategori = $requestedKategori !== null && $requestedKategori !== '' && $requestedKategori !== 'politik';
        $politikCat = $isCustomKategori
            ? Category::query()
                ->whereNull('parent_id')
                ->where('slug', $requestedKategori)
                ->first(['id', 'name', 'slug', 'rubrik_key', 'description', 'color'])
            : $this->resolveMainCategory('politik', ['politik']);

        $isTruePolitik = ! $isCustomKategori || ($politikCat?->rubrik_key === 'politik');
        $politikSlugs = $isTruePolitik
            ? array_values(array_unique(array_filter(['politik', $politikCat?->slug])))
            : array_values(array_unique(array_filter([$requestedKategori, $politikCat?->slug])));

        $defaultPolitikSubcategories = $isTruePolitik ? [
            ['name' => 'Sorotan', 'slug' => 'sorotan', 'description' => 'Isu dan laporan khusus sorotan politik nasional.'],
            ['name' => 'Eksekutif', 'slug' => 'eksekutif', 'description' => 'Kebijakan kementerian, kabinet, dan lembaga eksekutif.'],
            ['name' => 'Legislatif', 'slug' => 'legislatif', 'description' => 'Kinerja legislasi, rapat komisi, dan dinamika parlemen DPR RI.'],
            ['name' => 'Dinamika Partai', 'slug' => 'dinamika-partai', 'description' => 'Perkembangan internal, suksesi, dan peta koalisi partai politik.'],
            ['name' => 'Pemilu Pilkada', 'slug' => 'pemilu-pilkada', 'description' => 'Isu dinamika Pemilu, Pilpres, Pilkada, dan kepemiluan.'],
            ['name' => 'Kegiatan Istana', 'slug' => 'kegiatan-istana', 'description' => 'Agenda, arahan strategis, dan kegiatan kepresidenan.'],
        ] : [];

        $landingVisibility = AclController::landingContentVisibility();
        $subcategories = [];
        $hasDbSubs = false;
        if ($politikCat) {
            $dbPolitikSubs = Category::query()
                ->terbit()
                ->where('parent_id', $politikCat->id)
                ->orderBy('order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'name', 'slug', 'description', 'color']);
            $hasDbSubs = $dbPolitikSubs->isNotEmpty();
            foreach ($dbPolitikSubs as $c) {
                if (($landingVisibility["subkategori_{$c->id}"] ?? true) === false) {
                    continue;
                }
                $rawSlug = strtolower(trim((string) $c->slug));
                $subcategories[] = [
                    'id' => $c->id,
                    'name' => $c->name,
                    'slug' => $rawSlug,
                    'description' => $c->description ?: '',
                    'color' => $c->color,
                ];
            }
        }
        if (empty($subcategories) && ! $hasDbSubs && $isTruePolitik) {
            $subcategories = $defaultPolitikSubcategories;
        }

        // Query artikel politik / kategori kustom
        $query = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()->where(function ($q) use ($politikSlugs, $isTruePolitik) {
            $q->whereIn('category', $politikSlugs);
            if ($isTruePolitik) {
                $q->orWhere('category', 'like', 'politik%');
            }
        });

        if ($subkategori && !in_array($subkategori, ['all', 'semua'])) {
            $subMatch = $this->normalizeCardSubcategory($subkategori) ?? $subkategori;
            $subCandidates = array_values(array_unique([$subkategori, $subMatch, "politik-{$subMatch}"]));
            $query->where(function ($q) use ($subCandidates, $subMatch) {
                if ($subMatch === 'sorotan') {
                    $q->where('is_hero', true)
                        ->orWhereIn('subcategory', array_values(array_unique(array_merge($subCandidates, ['sorotan', 'politik-sorotan']))))
                        ->orWhere('subcategory', 'like', '%sorotan%');
                } elseif ($subMatch === 'eksekutif' || $subMatch === 'pemerintahan') {
                    $q->whereIn('subcategory', array_values(array_unique(array_merge($subCandidates, ['eksekutif', 'pemerintahan', 'politik-eksekutif', 'politik-pemerintahan']))))
                        ->orWhere('category', 'eksekutif');
                } elseif ($subMatch === 'legislatif' || $subMatch === 'parlemen') {
                    $q->whereIn('subcategory', array_values(array_unique(array_merge($subCandidates, ['legislatif', 'parlemen', 'politik-legislatif', 'politik-parlemen', 'dpr', 'dpd', 'mpr']))))
                        ->orWhere('category', 'legislatif');
                } elseif ($subMatch === 'dinamika-partai' || $subMatch === 'partai') {
                    $q->whereIn('subcategory', array_values(array_unique(array_merge($subCandidates, ['dinamika-partai', 'partai', 'politik-dinamika-partai', 'politik-partai']))))
                        ->orWhere('subcategory', 'like', '%partai%');
                } elseif ($subMatch === 'pemilu-pilkada' || $subMatch === 'pemilu') {
                    $q->whereIn('subcategory', array_values(array_unique(array_merge($subCandidates, ['pemilu-pilkada', 'pemilu', 'politik-pemilu-pilkada', 'politik-pemilu']))))
                        ->orWhere('subcategory', 'like', '%pemilu%');
                } elseif ($subMatch === 'kegiatan-istana' || $subMatch === 'istana') {
                    $q->whereIn('subcategory', array_values(array_unique(array_merge($subCandidates, ['kegiatan-istana', 'istana', 'politik-kegiatan-istana', 'politik-istana']))))
                        ->orWhere('subcategory', 'like', '%istana%');
                } else {
                    $placeholders = implode(',', array_fill(0, count($subCandidates), '?'));
                    $q->whereRaw("LOWER(TRIM(COALESCE(subcategory, ''))) IN ({$placeholders})", $subCandidates)
                        ->orWhere('category', $subMatch);
                }
            });
        }

        // Filter full date (YYYY-MM-DD)
        if ($date) {
            $query->whereDate('published_at', $date);
        }

        // Filter search pencarian
        if ($search) {
            $escaped = $this->escapeLike((string) $search);
            $query->where(function ($q) use ($escaped) {
                $q->where('title', 'like', "%{$escaped}%")
                    ->orWhere('summary', 'like', "%{$escaped}%")
                    ->orWhere('author_name', 'like', "%{$escaped}%");
            });
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $limit));
        $articles = $query->orderByDesc('created_at')->orderByDesc('id')
            ->forPage($page, $limit)
            ->get();

        $categoryLabel = $this->categoryLabeler();
        $cardMapper = $this->articleCardMapper($categoryLabel);
        $mappedArticles = $articles->map($cardMapper)->values()->all();

        // Headline: pada halaman 1, artikel pertama dijadikan headline
        $headline = null;
        if ($page === 1 && count($mappedArticles) > 0) {
            $headline = $mappedArticles[0];
        }
        $listArticles = $mappedArticles;

        // Peta Kursi Parlemen default (DPR 2024-2029)
        $seatRows = ParliamentSeat::query()
            ->terbit()
            ->where('periode', '2024-2029')
            ->where('lembaga', 'DPR')
            ->orderBy('urutan', 'asc')
            ->orderByDesc('jumlah_kursi')
            ->get();

        $totalKursi = (int) $seatRows->sum('jumlah_kursi');
        $seatItems = $seatRows->map(function (ParliamentSeat $s) use ($totalKursi) {
            $pct = $totalKursi > 0 ? round(($s->jumlah_kursi / $totalKursi) * 100, 2) : 0;
            return [
                'id' => $s->id,
                'partai' => $s->partai,
                'singkatan' => $s->singkatan ?: $s->partai,
                'jumlah_kursi' => (int) $s->jumlah_kursi,
                'persentase' => $pct,
                'warna_partai' => $s->warna_partai,
                'urutan' => $s->urutan,
            ];
        })->values()->all();

        // Profil Sosok Politik: Tampilkan sosok yang diaktifkan show_in_politik sesuai urutan 1..4 (hingga 4 kartu profil)
        $cardMapper = $this->sosokCardMapper();
        $tokohPolitik = Tokoh::query()
            ->terbit()
            ->orderByDesc('show_in_politik')
            ->orderByRaw('CASE WHEN politik_order IS NULL THEN 99 ELSE politik_order END ASC')
            ->orderByDesc('updated_at')
            ->take(4)
            ->get()
            ->map(function (Tokoh $t) use ($cardMapper) {
                $card = $cardMapper($t);
                $card['photoUrl'] = $t->photo_url;
                $card['photoAlt'] = $t->photo_alt ?: $t->name;
                $card['teaser'] = $t->teaser ?: ($t->summary_analysis ?: "Profil dan rekam jejak kepemimpinan serta analisis kebijakan {$t->name}.");
                $card['stats'] = $t->stats ?: [];
                return $card;
            })
            ->values()
            ->all();

        $politikTitle = $politikCat?->name ?: ($isTruePolitik ? IsfRubrik::label('politik') : ucwords(str_replace('-', ' ', (string) $requestedKategori)));
        $politikKey = $politikCat?->rubrik_key ?: ($isTruePolitik ? 'politik' : (string) $requestedKategori);
        $politikTo = $politikCat ? '/' . ltrim((string) $politikCat->slug, '/') : ($isTruePolitik ? IsfRubrik::rubrikPath('politik') : '/' . ltrim((string) $requestedKategori, '/'));

        return response()->json([
            'rubrik' => [
                'id' => $politikCat?->id,
                'key' => $politikKey,
                'title' => $politikTitle,
                'label' => $politikTitle,
                'to' => $politikTo,
                'description' => $politikCat?->description ?: ($isTruePolitik ? 'Dinamika politik nasional, parlemen, partai, pemilu, dan lembaga negara.' : ''),
                'subkategori' => $subcategories,
                'activeSubkategori' => $subkategori,
            ],
            'headline' => $headline,
            'articles' => $listArticles,
            'meta' => [
                'currentPage' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
                'perPage' => $limit,
            ],
            'petaKursi' => [
                'periode' => '2024-2029',
                'lembaga' => 'DPR',
                'totalKursi' => $totalKursi,
                'items' => $seatItems,
            ],
            'tokohPolitik' => $tokohPolitik,
            'surveiTerkait' => $this->channelSurveys('politik', $request->user()),
            'surveiSosok' => $this->sosokSurveyDiscovery(4),
        ]);
    }

    /**
     * GET /api/isf/peta-kursi
     *
     * Data interaktif komposisi kursi parlemen (DPR / DPD / MPR) per periode.
     */
    public function petaKursi(Request $request): JsonResponse
    {
        $lembaga = strtoupper(trim((string) $request->input('lembaga', 'DPR')));
        if (!in_array($lembaga, ['DPR', 'DPD', 'MPR'])) {
            $lembaga = 'DPR';
        }
        $periode = trim((string) $request->input('periode', '2024-2029'));

        $seats = ParliamentSeat::query()
            ->terbit()
            ->where('lembaga', $lembaga)
            ->where('periode', $periode)
            ->orderBy('urutan', 'asc')
            ->orderByDesc('jumlah_kursi')
            ->get();

        $totalKursi = (int) $seats->sum('jumlah_kursi');
        $items = $seats->map(function (ParliamentSeat $s) use ($totalKursi) {
            $pct = $totalKursi > 0 ? round(($s->jumlah_kursi / $totalKursi) * 100, 2) : 0;
            return [
                'id' => $s->id,
                'partai' => $s->partai,
                'singkatan' => $s->singkatan ?: $s->partai,
                'jumlah_kursi' => (int) $s->jumlah_kursi,
                'persentase' => $pct,
                'warna_partai' => $s->warna_partai,
                'urutan' => $s->urutan,
            ];
        })->values()->all();

        return response()->json([
            'lembaga' => $lembaga,
            'periode' => $periode,
            'totalKursi' => $totalKursi,
            'items' => $items,
        ]);
    }

    /**
     * GET /api/isf/hukum
     *
     * Halaman Rubrik Hukum:
     * - Kategori induk Hukum & sub-kategori (/hukum/regulasi, /hukum/putusan, /hukum/kasus)
     * - Headline utama hukum (artikel hero hukum atau artikel terbaru)
     * - Opini Pakar Hukum (artikel hukum dengan is_expert_opinion = true)
     * - Timeline Kasus Hukum Besar (alur waktu visual beserta peristiwanya)
     * - Glosarium Hukum (kamus istilah interaktif A-Z)
     * - Arsip artikel hukum terpaginasi (mendukung filter subkategori)
     */
    public function hukum(Request $request): JsonResponse
    {
        $subkategori = $request->query('subkategori') ? strtolower(trim((string) $request->query('subkategori'))) : null;
        $date = $request->query('date') ? trim((string) $request->query('date')) : null;
        $search = $request->query('q') ? trim((string) $request->query('q')) : null;
        $page = max(1, (int) $request->input('page', 1));
        $limit = min(48, max(1, (int) $request->input('limit', 12)));

        // Kategori induk Hukum (mendukung slug hasil edit CMS via rubrik_key)
        $hukumCat = $this->resolveMainCategory('hukum', ['hukum', 'ruu']);
        $hukumSlugs = array_values(array_unique(array_filter(['hukum', 'ruu', $hukumCat?->slug])));
        $landingVisibility = AclController::landingContentVisibility();
        $subcategories = [];
        $hasDbSubs = false;
        if ($hukumCat) {
            $dbHukumSubs = Category::query()
                ->terbit()
                ->where('parent_id', $hukumCat->id)
                ->orderBy('order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'name', 'slug', 'description', 'color']);
            $hasDbSubs = $dbHukumSubs->isNotEmpty();
            $subcategories = $dbHukumSubs
                ->filter(fn (Category $c) => ($landingVisibility["subkategori_{$c->id}"] ?? true) !== false)
                ->map(fn (Category $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'slug' => $c->slug,
                    'description' => $c->description,
                    'color' => $c->color,
                ])
                ->values()
                ->all();
        }

        if (empty($subcategories) && ! $hasDbSubs) {
            $subcategories = [
                ['name' => 'Perundang-undangan', 'slug' => 'regulasi', 'description' => 'UU, Perpres, Perda baru, dan analisis kepatuhan regulasi.'],
                ['name' => 'Putusan Peradilan', 'slug' => 'putusan', 'description' => 'Analisis Putusan MK, MA, dan peradilan umum.'],
                ['name' => 'Kasus Hukum', 'slug' => 'kasus', 'description' => 'Kasus hukum besar, tipikor, dan proses peradilan.'],
                ['name' => 'Penegakkan Hukum', 'slug' => 'penegakkan-hukum', 'description' => 'Penegakan hukum nasional, aparat penegak hukum, dan proses keadilan pidana maupun perdata.'],
            ];
        }

        // Query artikel kategori hukum (termasuk legacy 'ruu' dan slug hasil edit CMS)
        $query = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()->whereIn('category', $hukumSlugs);

        if ($subkategori && $subkategori !== 'semua' && $subkategori !== 'glosarium') {
            $strippedSub = $this->normalizeCardSubcategory($subkategori) ?? $subkategori;
            $subCandidates = $this->expandSubcategoryFilter($subkategori, 'hukum');
            if (is_array($subCandidates) && count($subCandidates) > 0) {
                $placeholders = implode(',', array_fill(0, count($subCandidates), '?'));
                $query->where(function ($q) use ($subCandidates, $placeholders, $strippedSub) {
                    $q->whereRaw("LOWER(TRIM(COALESCE(subcategory, ''))) IN ({$placeholders})", $subCandidates)
                        ->orWhere('category', $strippedSub);
                });
            }
        }

        $this->applyArticleDateAndSearchFilters($query, $date, $search);

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $limit));
        $articles = $query->orderByDesc('created_at')->orderByDesc('id')
            ->forPage($page, $limit)
            ->get();

        $categoryLabel = $this->categoryLabeler();
        $cardMapper = $this->articleCardMapper($categoryLabel);
        $mappedArticles = $articles->map($cardMapper)->values()->all();

        // Headline: pada halaman 1, artikel pertama dijadikan headline
        $headline = null;
        if ($page === 1 && count($mappedArticles) > 0) {
            $headline = $mappedArticles[0];
        }
        $listArticles = $mappedArticles;

        // Opini Pakar Hukum
        $opiniPakar = Article::query()
            ->terbit()
            ->visiblePublic()
            ->whereIn('category', ['hukum', 'ruu'])
            ->where('is_expert_opinion', true)
            ->orderByDesc('created_at')
            ->take(4)
            ->get()
            ->map(function (Article $a) {
                return [
                    'id' => $a->id,
                    'slug' => $a->slug,
                    'title' => $a->title,
                    'summary' => $a->summary,
                    'expert_name' => $a->expert_name ?: ($a->author_name ?: 'Pakar Hukum'),
                    'expert_title' => $a->expert_title ?: ($a->author_role ?: 'Akademisi & Praktisi Hukum'),
                    'expert_avatar' => $a->expert_avatar ?: $a->image_url,
                    'publishedAt' => $a->published_at?->format('Y-m-d'),
                    'readingMinutes' => $a->reading_minutes,
                    'to' => $a->publicUrl(),
                ];
            })->values()->all();

        // Timeline Kasus Hukum
        $timelines = CaseTimeline::query()
            ->terbit()
            ->with(['events' => function ($q) {
                $q->terbit()->orderBy('tanggal_peristiwa', 'asc')->orderBy('urutan', 'asc');
            }])
            ->orderBy('urutan', 'asc')
            ->orderByDesc('id')
            ->take(5)
            ->get()
            ->map(function (CaseTimeline $t) {
                return [
                    'id' => $t->id,
                    'judul_kasus' => $t->judul_kasus,
                    'slug' => $t->slug,
                    'kategori_kasus' => $t->kategori_kasus,
                    'deskripsi' => $t->deskripsi,
                    'status_kasus' => $t->status_kasus,
                    'gambar' => $t->gambar,
                    'events' => $t->events->map(fn (CaseEvent $e) => [
                        'id' => $e->id,
                        'tanggal' => $e->tanggal_peristiwa?->format('Y-m-d'),
                        'tanggal_formatted' => $e->tanggal_peristiwa ? \Carbon\Carbon::parse($e->tanggal_peristiwa)->locale('id')->isoFormat('D MMMM Y') : '',
                        'tahap' => $e->tahap,
                        'judul' => $e->judul,
                        'deskripsi' => $e->deskripsi,
                        'sumber_tautan' => $e->sumber_tautan,
                    ])->values()->all(),
                ];
            })->values()->all();

        // Glosarium Hukum istilah terbit
        $glossaryQuery = LegalGlossary::query()->terbit()->orderBy('abjad', 'asc')->orderBy('istilah', 'asc');
        $glossaryTerms = $glossaryQuery->get()->map(fn (LegalGlossary $g) => [
            'id' => $g->id,
            'istilah' => $g->istilah,
            'slug' => $g->slug,
            'abjad' => $g->abjad,
            'definisi' => $g->definisi,
            'dasar_hukum' => $g->dasar_hukum,
            'istilah_terkait' => $g->istilah_terkait ?: [],
        ])->values()->all();

        $hukumTitle = $hukumCat?->name ?: IsfRubrik::label('hukum');

        return response()->json([
            'rubrik' => [
                'key' => 'hukum',
                'title' => $hukumTitle,
                'label' => $hukumTitle,
                'to' => IsfRubrik::rubrikPath('hukum'),
                'description' => $hukumCat?->description ?: 'Analisis yuridis, RUU, putusan peradilan, penegakan hukum, dan kepatuhan regulasi.',
                'subkategori' => $subcategories,
                'activeSubkategori' => $subkategori,
            ],
            'headline' => $headline,
            'articles' => $listArticles,
            'meta' => [
                'currentPage' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
                'perPage' => $limit,
            ],
            'opiniPakar' => $opiniPakar,
            'timelineKasus' => $timelines,
            'glosarium' => $glossaryTerms,
            'surveiTerkait' => $this->channelSurveys('hukum', $request->user()),
        ]);
    }

    /**
     * GET /api/isf/glosarium-hukum
     *
     * Kamus istilah hukum interaktif dengan pencarian dan filter huruf A-Z.
     */
    public function glosariumHukum(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $letter = strtoupper(trim((string) $request->input('letter', '')));

        $query = LegalGlossary::query()->terbit();

        if ($letter !== '' && strlen($letter) === 1) {
            $query->where('abjad', $letter);
        }

        if ($q !== '') {
            $escaped = $this->escapeLike($q);
            $query->where(function ($sub) use ($escaped) {
                $sub->where('istilah', 'like', "%{$escaped}%")
                    ->orWhere('definisi', 'like', "%{$escaped}%")
                    ->orWhere('dasar_hukum', 'like', "%{$escaped}%");
            });
            $query->orderByRaw("CASE WHEN istilah LIKE ? THEN 0 ELSE 1 END", ["%{$escaped}%"]);
        }

        $items = $query->orderBy('abjad', 'asc')
            ->orderBy('istilah', 'asc')
            ->get()
            ->map(fn (LegalGlossary $g) => [
                'id' => $g->id,
                'istilah' => $g->istilah,
                'slug' => $g->slug,
                'abjad' => $g->abjad,
                'definisi' => $g->definisi,
                'dasar_hukum' => $g->dasar_hukum,
                'istilah_terkait' => $g->istilah_terkait ?: [],
            ])->values()->all();

        // Hitung ketersediaan istilah per abjad A-Z
        $allCounts = LegalGlossary::query()->terbit()
            ->selectRaw('abjad, count(*) as total')
            ->groupBy('abjad')
            ->pluck('total', 'abjad')
            ->all();

        return response()->json([
            'query' => $q,
            'letter' => $letter,
            'total' => count($items),
            'availableLetters' => $allCounts,
            'items' => $items,
        ]);
    }

    /**
     * GET /api/isf/timeline-kasus
     *
     * Alur kronologis kasus hukum besar & peristiwa.
     */
    public function timelineKasus(Request $request): JsonResponse
    {
        $slug = trim((string) $request->input('slug', ''));

        $query = CaseTimeline::query()->terbit()
            ->with(['events' => function ($q) {
                $q->terbit()->orderBy('tanggal_peristiwa', 'asc')->orderBy('urutan', 'asc');
            }]);

        if ($slug !== '') {
            $query->where('slug', $slug);
        }

        $timelines = $query->orderBy('urutan', 'asc')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CaseTimeline $t) => [
                'id' => $t->id,
                'judul_kasus' => $t->judul_kasus,
                'slug' => $t->slug,
                'kategori_kasus' => $t->kategori_kasus,
                'deskripsi' => $t->deskripsi,
                'status_kasus' => $t->status_kasus,
                'gambar' => $t->gambar,
                'events' => $t->events->map(fn (CaseEvent $e) => [
                    'id' => $e->id,
                    'tanggal' => $e->tanggal_peristiwa?->format('Y-m-d'),
                    'tanggal_formatted' => $e->tanggal_peristiwa ? \Carbon\Carbon::parse($e->tanggal_peristiwa)->locale('id')->isoFormat('D MMMM Y') : '',
                    'tahap' => $e->tahap,
                    'judul' => $e->judul,
                    'deskripsi' => $e->deskripsi,
                    'sumber_tautan' => $e->sumber_tautan,
                ])->values()->all(),
            ])->values()->all();

        return response()->json([
            'data' => $timelines,
        ]);
    }

    /**
     * Selesaikan daftar subkategori topik terkurasi dari tabel isf_categories
     * dengan mengabaikan slug lama yang dipensiunkan dan memprioritaskan
     * entri berprefiks rubrik bila ada duplikat legacy.
     *
     * @param  string[]  $parentSlugs
     * @param  array<string, array{slug: string, name: string, description: string}>  $defaults
     * @param  string[]  $retiredSlugs
     * @return array{parent: Category|null, subcategories: array<int, array<string, mixed>>}
     */
    private function resolveTopicSubcategories(
        array $parentSlugs,
        string $prefix,
        array $defaults,
        array $retiredSlugs = [],
    ): array {
        $landingVisibility = AclController::landingContentVisibility();
        $subcategoriesMap = [];
        $prefixedWinners = [];
        $hasDbSubs = false;

        $parent = $this->resolveMainCategory($prefix, $parentSlugs);
        if ($parent) {
            $dbSubs = Category::query()
                ->terbit()
                ->where('parent_id', $parent->id)
                ->orderBy('order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'name', 'slug', 'description']);
            $hasDbSubs = $dbSubs->isNotEmpty();

            foreach ($dbSubs as $c) {
                if (($landingVisibility["subkategori_{$c->id}"] ?? true) === false) {
                    continue;
                }
                $rawSlug = strtolower(trim((string) $c->slug));
                $cleanSlug = $this->normalizeCardSubcategory($rawSlug) ?? $rawSlug;
                if (in_array($rawSlug, $retiredSlugs, true) || in_array($cleanSlug, $retiredSlugs, true)) {
                    continue;
                }

                $isPrefixed = str_starts_with($rawSlug, "{$prefix}-");
                if (isset($prefixedWinners[$cleanSlug]) && ! $isPrefixed) {
                    continue;
                }
                if ($isPrefixed) {
                    $prefixedWinners[$cleanSlug] = true;
                    // Hapus kandidat legacy unprefixed bila entri berprefiks CMS hadir
                    unset($subcategoriesMap[$cleanSlug]);
                }

                $subcategoriesMap[$rawSlug] = [
                    'id' => $c->id,
                    'name' => $c->name,
                    'slug' => $rawSlug,
                    'description' => $c->description ?: ($defaults[$cleanSlug]['description'] ?? ''),
                ];
            }
        }

        if (empty($subcategoriesMap) && ! $hasDbSubs) {
            $subcategoriesMap = $defaults;
        } else {
            $ordered = [];
            foreach (array_keys($defaults) as $defaultSlug) {
                foreach ($subcategoriesMap as $slugKey => $subItem) {
                    $cleanKey = $this->normalizeCardSubcategory($slugKey) ?? $slugKey;
                    if ($cleanKey === $defaultSlug && ! isset($ordered[$slugKey])) {
                        $ordered[$slugKey] = $subItem;
                    }
                }
            }
            foreach ($subcategoriesMap as $slugKey => $subItem) {
                if (! isset($ordered[$slugKey])) {
                    $ordered[$slugKey] = $subItem;
                }
            }
            $subcategoriesMap = $ordered;
        }

        return [
            'parent' => $parent,
            'subcategories' => array_values($subcategoriesMap),
        ];
    }

    /**
     * GET /api/isf/kebijakan-publik
     *
     * Halaman Rubrik Kebijakan Publik:
     * - Kategori induk Kebijakan Publik & sub-kategori sektoral (politik, hukum, korupsi, ekonomi, pemilu, pendidikan)
     * - Headline utama kebijakan publik & arsip artikel terpaginasi
     * - Policy Brief (ringkasan eksekutif riset & dokumen PDF yang bisa diunduh)
     * - Data & Statistik (grafik interaktif APBN, BPS, dll.)
     * - Monitoring Kebijakan (pelacakan program pemerintah: Janji vs Realisasi)
     */
    public function kebijakanPublik(Request $request): JsonResponse
    {
        $subkategori = $request->query('subkategori') ? strtolower(trim((string) $request->query('subkategori'))) : null;
        $date = $request->query('date') ? trim((string) $request->query('date')) : null;
        $search = $request->query('q') ? trim((string) $request->query('q')) : null;
        $page = max(1, (int) $request->input('page', 1));
        $limit = min(48, max(1, (int) $request->input('limit', 12)));

        $defaultKebijakanSubcategories = [
            'politik' => ['slug' => 'politik', 'name' => 'Politik', 'description' => 'Kebijakan politik nasional, tata kelola pemerintahan, dan kelembagaan negara.'],
            'hukum' => ['slug' => 'hukum', 'name' => 'Hukum', 'description' => 'Regulasi publik, penegakan hukum, dan reformasi sistem peradilan.'],
            'korupsi' => ['slug' => 'korupsi', 'name' => 'Korupsi', 'description' => 'Pemberantasan korupsi, integritas sektor publik, dan transparansi anggaran.'],
            'ekonomi' => ['slug' => 'ekonomi', 'name' => 'Ekonomi', 'description' => 'Kebijakan fiskal, APBN, moneter, inflasi, dan stabilitas makroekonomi.'],
            'pemilu' => ['slug' => 'pemilu', 'name' => 'Pemilu', 'description' => 'Tata kelola pemilu, regulasi kepemiluan, dan partisipasi demokrasi.'],
            'pendidikan' => ['slug' => 'pendidikan', 'name' => 'Pendidikan', 'description' => 'Kurikulum, alokasi anggaran pendidikan, riset teknologi, dan pengembangan SDM.'],
        ];
        ['parent' => $kebijakanCat, 'subcategories' => $subcategories] = $this->resolveTopicSubcategories(
            ['kebijakan', 'kebijakan-publik'],
            'kebijakan',
            $defaultKebijakanSubcategories,
            ['kesehatan', 'pertahanan', 'lingkungan'],
        );

        $allowedSubcategories = array_values(array_unique(array_merge(
            ['politik', 'hukum', 'korupsi', 'ekonomi', 'pemilu', 'pendidikan'],
            array_column($subcategories, 'slug'),
            array_map(fn ($s) => $this->normalizeCardSubcategory($s) ?? $s, array_column($subcategories, 'slug'))
        )));
        $strippedSub = $subkategori ? ($this->normalizeCardSubcategory($subkategori) ?? $subkategori) : null;
        $subMatchCandidates = $this->expandSubcategoryFilter($subkategori, 'kebijakan', $allowedSubcategories);

        $kebijakanSlugs = array_values(array_unique(array_filter(['kebijakan', 'ekonomi', 'kebijakan-publik', $kebijakanCat?->slug])));
        // Query artikel kategori kebijakan (termasuk legacy 'ekonomi' dan slug hasil edit CMS)
        $query = Article::query()
            ->terbit()
            ->visiblePublic()
            ->withPublicRelatedTokohs()
            ->whereIn('category', $kebijakanSlugs)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($subMatchCandidates !== null) {
            if (empty($subMatchCandidates)) {
                $query->whereRaw('1 = 0');
            } else {
                $placeholders = implode(',', array_fill(0, count($subMatchCandidates), '?'));
                $query->where(function ($q) use ($subMatchCandidates, $placeholders, $strippedSub) {
                    $q->whereRaw("LOWER(TRIM(COALESCE(subcategory, ''))) IN ({$placeholders})", $subMatchCandidates)
                        ->orWhere('category', $strippedSub);
                });
            }
        }

        $this->applyArticleDateAndSearchFilters($query, $date, $search);

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $limit));
        $articles = $query->skip(($page - 1) * $limit)
            ->take($limit)
            ->get();

        $categoryLabel = $this->categoryLabeler();
        $cardMapper = $this->articleCardMapper($categoryLabel);
        $mappedArticles = $articles->map($cardMapper)->values()->all();

        // Headline
        $headline = null;
        if ($page === 1 && count($mappedArticles) > 0) {
            $headline = $mappedArticles[0];
        }
        $listArticles = $mappedArticles;

        // Policy Briefs
        $briefQuery = PolicyBrief::query()->terbit();
        if (! empty($subMatchCandidates)) {
            $briefQuery->whereIn('sector', $subMatchCandidates);
        } elseif ($subMatchCandidates !== null) {
            $briefQuery->whereRaw('1 = 0');
        }
        $policyBriefs = $briefQuery->orderBy('order', 'asc')
            ->orderByDesc('created_at')
            ->take(6)
            ->get()
            ->map(fn (PolicyBrief $b) => [
                'id' => $b->id,
                'title' => $b->title,
                'slug' => $b->slug,
                'sector' => $b->sector,
                'author' => $b->author,
                'institution' => $b->institution,
                'executive_summary' => $b->executive_summary,
                'key_recommendations' => $b->key_recommendations ?: [],
                'pdf_path' => $b->pdf_path,
                'pdf_size' => $b->pdf_size,
                'published_at' => $b->published_at?->format('Y-m-d'),
                'published_at_formatted' => $b->published_at ? \Carbon\Carbon::parse($b->published_at)->locale('id')->isoFormat('D MMMM Y') : '',
            ])->values()->all();

        // Data & Statistik (Charts)
        $chartQuery = Chart::query()
            ->with(['article', 'sosoks'])
            ->terbit()
            ->where('is_sample', false);
        if (! empty($subMatchCandidates)) {
            $chartQuery->where(function ($q) use ($subMatchCandidates) {
                $q->whereIn('sector', $subMatchCandidates)->orWhereNull('sector');
            });
        }
        $dataGrafik = $chartQuery->orderBy('order', 'asc')
            ->orderByDesc('id')
            ->take(5)
            ->get()
            ->map(fn (Chart $c) => (new ChartResource($c))->resolve($request))
            ->values()
            ->all();

        // Monitoring Kebijakan (Policy Trackers)
        $trackerQuery = PolicyTracker::query()->terbit();
        if (! empty($subMatchCandidates)) {
            $trackerQuery->whereIn('sector', $subMatchCandidates);
        } elseif ($subMatchCandidates !== null) {
            $trackerQuery->whereRaw('1 = 0');
        }
        $monitoringKebijakan = $trackerQuery->orderBy('order', 'asc')
            ->orderByDesc('last_updated_date')
            ->take(8)
            ->get()
            ->map(fn (PolicyTracker $t) => [
                'id' => $t->id,
                'program_name' => $t->program_name,
                'slug' => $t->slug,
                'sector' => $t->sector,
                'promise' => $t->promise,
                'realization' => $t->realization,
                'progress_percent' => $t->progress_percent,
                'status_label' => $t->status_label,
                'source_title' => $t->source_title,
                'source_url' => $t->source_url,
                'last_updated_date' => $t->last_updated_date?->format('Y-m-d'),
                'last_updated_formatted' => $t->last_updated_date ? \Carbon\Carbon::parse($t->last_updated_date)->locale('id')->isoFormat('D MMMM Y') : '',
            ])->values()->all();

        // Database Peraturan & Rekomendasi Kebijakan Dinamis
        $databasePeraturans = DatabasePeraturan::query()->terbit()
            ->orderBy('urutan', 'asc')
            ->orderByDesc('id')
            ->take(12)
            ->get()
            ->map(fn (DatabasePeraturan $dp) => [
                'id' => $dp->id,
                'judul' => $dp->judul,
                'nomor' => $dp->nomor,
                'tahun' => $dp->tahun,
                'kategori' => $dp->kategori,
                'tentang' => $dp->tentang,
                'url_dokumen' => $dp->url_dokumen,
                'lembaga' => $dp->lembaga,
            ])->values()->all();

        $kebijakanTitle = $kebijakanCat?->name ?: IsfRubrik::label('kebijakan');

        return response()->json([
            'rubrik' => [
                'key' => 'kebijakan',
                'title' => $kebijakanTitle,
                'label' => $kebijakanTitle,
                'to' => IsfRubrik::rubrikPath('kebijakan'),
                'description' => $kebijakanCat?->description ?: 'Kebijakan publik, ekonomi, fiskal, moneter, dan regulasi sektoral.',
                'subkategori' => $subcategories,
                'activeSubkategori' => $subkategori,
            ],
            'headline' => $headline,
            'articles' => $listArticles,
            'meta' => [
                'currentPage' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
                'perPage' => $limit,
            ],
            'policyBriefs' => $policyBriefs,
            'dataGrafik' => $dataGrafik,
            'monitoringKebijakan' => $monitoringKebijakan,
            'databasePeraturans' => $databasePeraturans,
            'surveiTerkait' => $this->channelSurveys('kebijakan', $request->user()),
        ]);
    }

    /**
     * GET /api/isf/policy-brief
     *
     * Daftar ringkasan eksekutif policy brief dengan tautan unduh PDF.
     */
    public function policyBrief(Request $request): JsonResponse
    {
        $sector = $request->query('sector') ? strtolower(trim((string) $request->query('sector'))) : null;
        $q = trim((string) $request->input('q', ''));

        $query = PolicyBrief::query()->terbit();

        if ($sector) {
            $query->where('sector', $sector);
        }

        if ($q !== '') {
            $escaped = $this->escapeLike($q);
            $query->where(function ($sub) use ($escaped) {
                $sub->where('title', 'like', "%{$escaped}%")
                    ->orWhere('author', 'like', "%{$escaped}%")
                    ->orWhere('executive_summary', 'like', "%{$escaped}%");
            });
        }

        $briefs = $query->orderBy('order', 'asc')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PolicyBrief $b) => [
                'id' => $b->id,
                'title' => $b->title,
                'slug' => $b->slug,
                'sector' => $b->sector,
                'author' => $b->author,
                'institution' => $b->institution,
                'executive_summary' => $b->executive_summary,
                'key_recommendations' => $b->key_recommendations ?: [],
                'pdf_path' => $b->pdf_path,
                'pdf_size' => $b->pdf_size,
                'published_at' => $b->published_at?->format('Y-m-d'),
                'published_at_formatted' => $b->published_at ? \Carbon\Carbon::parse($b->published_at)->locale('id')->isoFormat('D MMMM Y') : '',
            ])->values()->all();

        return response()->json([
            'data' => $briefs,
        ]);
    }

    /**
     * GET /api/isf/monitoring-kebijakan
     *
     * Pelacakan program pemerintah: Janji vs Realisasi.
     */
    public function monitoringKebijakan(Request $request): JsonResponse
    {
        $sector = $request->query('sector') ? strtolower(trim((string) $request->query('sector'))) : null;
        $statusLabel = $request->query('status_label') ? strtolower(trim((string) $request->query('status_label'))) : null;
        $q = trim((string) $request->input('q', ''));

        $query = PolicyTracker::query()->terbit();

        if ($sector) {
            $query->where('sector', $sector);
        }

        if ($statusLabel) {
            $query->where('status_label', $statusLabel);
        }

        if ($q !== '') {
            $escaped = $this->escapeLike($q);
            $query->where(function ($sub) use ($escaped) {
                $sub->where('program_name', 'like', "%{$escaped}%")
                    ->orWhere('promise', 'like', "%{$escaped}%")
                    ->orWhere('realization', 'like', "%{$escaped}%");
            });
        }

        $trackers = $query->orderBy('order', 'asc')
            ->orderByDesc('last_updated_date')
            ->get()
            ->map(fn (PolicyTracker $t) => [
                'id' => $t->id,
                'program_name' => $t->program_name,
                'slug' => $t->slug,
                'sector' => $t->sector,
                'promise' => $t->promise,
                'realization' => $t->realization,
                'progress_percent' => $t->progress_percent,
                'status_label' => $t->status_label,
                'source_title' => $t->source_title,
                'source_url' => $t->source_url,
                'last_updated_date' => $t->last_updated_date?->format('Y-m-d'),
                'last_updated_formatted' => $t->last_updated_date ? \Carbon\Carbon::parse($t->last_updated_date)->locale('id')->isoFormat('D MMMM Y') : '',
            ])->values()->all();

        return response()->json([
            'data' => $trackers,
        ]);
    }

    /**
     * Helper voter hash untuk Reader Poll (tanpa bergantung User-Agent atau cookie bebas klien).
     */
    protected function getVoterHash(Request $request): string
    {
        $key = (string) config('app.key');
        if ($userId = $request->user()?->id) {
            return hash_hmac('sha256', 'usr:' . $userId, $key);
        }

        // Validasi signed cookie jika ada (abaikan cookie palsu/unsigned & abaikan User-Agent)
        $signedCookie = (string) $request->cookie('isf_voter_token', '');
        if ($signedCookie !== '' && str_contains($signedCookie, '.')) {
            [$tokenId, $sig] = explode('.', $signedCookie, 2);
            if ($tokenId !== '' && hash_equals(hash_hmac('sha256', 'vtr:' . $tokenId, $key), $sig)) {
                return hash_hmac('sha256', 'vtr:' . $tokenId, $key);
            }
        }

        $ip = $request->ip() ?? '127.0.0.1';

        return hash_hmac('sha256', 'ip:' . $ip, $key);
    }

    /**
     * Format reader poll response dengan persentase dan status voting.
     */
    protected function formatPollResponse(ReaderPoll $poll, ?string $voterHash = null): array
    {
        $options = is_array($poll->options) ? $poll->options : [];
        $total = (int) $poll->total_votes;
        if ($total <= 0) {
            $total = array_sum(array_map(fn ($o) => (int) ($o['votes'] ?? 0), $options));
        }

        $votedOptionId = null;
        $hasVoted = false;
        if ($voterHash) {
            $vote = ReaderPollVote::where('poll_id', $poll->id)->where('voter_hash', $voterHash)->first();
            if ($vote) {
                $hasVoted = true;
                $votedOptionId = $vote->option_id;
            }
        }

        $formattedOptions = array_map(function ($opt) use ($total) {
            $votes = (int) ($opt['votes'] ?? 0);
            $pct = $total > 0 ? round(($votes / $total) * 100, 1) : 0;
            $optId = (string) ($opt['id'] ?? $opt['key'] ?? '');
            return [
                'id' => $optId,
                'key' => $optId,
                'label' => $opt['label'] ?? '',
                'votes' => $votes,
                'percentage' => $pct,
            ];
        }, $options);

        return [
            'id' => $poll->id,
            'question' => $poll->question,
            'slug' => $poll->slug,
            'description' => $poll->description,
            'options' => $formattedOptions,
            'total_votes' => $total,
            'status' => $poll->status,
            'is_featured' => (bool) $poll->is_featured,
            'is_closed' => $poll->status !== 'aktif',
            'has_voted' => $hasVoted,
            'voted_option_id' => $votedOptionId,
            'is_scientific' => false,
            'disclaimer' => 'Jajak Pendapat / Polling Persepsi Publik Non-Ilmiah',
        ];
    }

    /**
     * GET /api/isf/opini-publik
     *
     * Halaman landing rubrik Opini Publik (Op-Ed, Editorial, Surat Pembaca, Reader Poll & Kutipan).
     */
    public function opiniPublik(Request $request): JsonResponse
    {
        $subkategori = $request->query('subkategori') ? strtolower(trim((string) $request->query('subkategori'))) : null;
        $date = $request->query('date') ? trim((string) $request->query('date')) : null;
        $search = $request->query('q') ? trim((string) $request->query('q')) : null;
        $page = max(1, (int) $request->input('page', 1));
        $limit = min(48, max(1, (int) $request->input('limit', 12)));

        // Subkategori Opini Publik diselaraskan dengan 6 topik Kebijakan Publik
        $defaultOpiniSubcategories = [
            'politik' => ['slug' => 'politik', 'name' => 'Politik', 'description' => 'Opini dan diskursus dinamika politik nasional serta tata kelola pemerintahan.'],
            'hukum' => ['slug' => 'hukum', 'name' => 'Hukum', 'description' => 'Analisis opini terkait regulasi, penegakan hukum, dan peradilan.'],
            'korupsi' => ['slug' => 'korupsi', 'name' => 'Korupsi', 'description' => 'Opini publik mengenai pemberantasan korupsi dan integritas tata kelola.'],
            'ekonomi' => ['slug' => 'ekonomi', 'name' => 'Ekonomi', 'description' => 'Gagasan kebijakan ekonomi, APBN, pasar, dan kesejahteraan rakyat.'],
            'pemilu' => ['slug' => 'pemilu', 'name' => 'Pemilu', 'description' => 'Pandangan kritis seputar pemilu, pilkada, dan demokrasi elektoral.'],
            'pendidikan' => ['slug' => 'pendidikan', 'name' => 'Pendidikan', 'description' => 'Pemikiran strategis tentang kurikulum, riset, dan kualitas SDM nasional.'],
        ];
        ['parent' => $parent, 'subcategories' => $subcategories] = $this->resolveTopicSubcategories(
            ['opini', 'opini-publik'],
            'opini',
            $defaultOpiniSubcategories,
            ['op-ed', 'editorial', 'surat-pembaca'],
        );

        $allowedOpiniSubcategories = array_values(array_unique(array_merge(
            ['op-ed', 'editorial', 'surat-pembaca', 'politik', 'hukum', 'korupsi', 'ekonomi', 'pemilu', 'pendidikan'],
            array_column($subcategories, 'slug'),
            array_map(fn ($s) => $this->normalizeCardSubcategory($s) ?? $s, array_column($subcategories, 'slug'))
        )));
        $strippedOpiniSub = $subkategori ? ($this->normalizeCardSubcategory($subkategori) ?? $subkategori) : null;
        $opiniSubCandidates = $this->expandSubcategoryFilter($subkategori, 'opini', $allowedOpiniSubcategories);

        $opiniSlugs = array_values(array_unique(array_filter(['opini', 'opini-publik', $parent?->slug])));
        // Query artikel opini (termasuk slug hasil edit CMS)
        $query = Article::query()
            ->terbit()
            ->visiblePublic()
            ->withPublicRelatedTokohs()
            ->whereIn('category', $opiniSlugs)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($opiniSubCandidates !== null) {
            if (empty($opiniSubCandidates)) {
                $query->whereRaw('1 = 0');
            } else {
                $placeholders = implode(',', array_fill(0, count($opiniSubCandidates), '?'));
                $query->where(function ($q) use ($opiniSubCandidates, $placeholders, $strippedOpiniSub) {
                    $q->whereRaw("LOWER(TRIM(COALESCE(subcategory, ''))) IN ({$placeholders})", $opiniSubCandidates)
                        ->orWhere('category', $strippedOpiniSub);
                });
            }
        }

        $this->applyArticleDateAndSearchFilters($query, $date, $search);

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $limit));
        $articles = $query->skip(($page - 1) * $limit)
            ->take($limit)
            ->get();

        $categoryLabel = $this->categoryLabeler();
        $cardMapper = $this->articleCardMapper($categoryLabel);
        $mappedArticles = $articles->map(function ($art) use ($cardMapper) {
            $card = $cardMapper($art);
            $card['is_editorial'] = $art->subcategory === 'editorial';
            $card['excerpt'] = $art->summary ?? '';
            $card['author_name'] = $art->author_name ?: 'Tim Riset ISF';
            $card['author_affiliation'] = $art->author_role ?? '';
            return $card;
        })->values()->all();

        // Headline
        $headline = null;
        if ($page === 1 && count($mappedArticles) > 0) {
            $headline = $mappedArticles[0];
        }
        $listArticles = $mappedArticles;

        // Reader Poll (Aktif & Featured)
        $voterHash = $this->getVoterHash($request);
        $activePolls = ReaderPoll::query()->aktif()
            ->orderByDesc('is_featured')
            ->orderBy('order', 'asc')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ReaderPoll $p) => $this->formatPollResponse($p, $voterHash))
            ->values()
            ->all();
        $formattedPoll = count($activePolls) > 0 ? $activePolls[0] : null;

        // Kutipan Publik (max 6)
        $quotes = PublicQuote::query()->terbit()
            ->with('tokoh:id,name,slug,position,photo_url')
            ->orderBy('order', 'asc')
            ->orderByDesc('quote_date')
            ->orderByDesc('id')
            ->take(6)
            ->get()
            ->map(fn (PublicQuote $q) => [
                'id' => $q->id,
                'quote' => $q->quote,
                'kutipan' => $q->quote,
                'author_name' => $q->author_name,
                'tokoh_nama' => $q->author_name ?: ($q->tokoh?->name ?? 'Anonim'),
                'author_title' => $q->author_title,
                'tokoh_jabatan' => $q->author_title ?: ($q->tokoh?->position ?? ''),
                'author_type' => $q->author_type,
                'tokoh_tipe' => $q->author_type ?: ($q->tokoh_id ? 'tokoh' : 'netizen'),
                'topic' => $q->topic,
                'isu_terkait' => $q->topic,
                'source_title' => $q->source_title,
                'sumber_nama' => $q->source_title,
                'source_url' => $q->source_url,
                'sumber_url' => $q->source_url,
                'quote_date' => $q->quote_date?->format('Y-m-d'),
                'tanggal_kutipan' => $q->quote_date?->format('Y-m-d'),
                'quote_date_formatted' => $q->quote_date ? \Carbon\Carbon::parse($q->quote_date)->locale('id')->isoFormat('D MMMM Y') : '',
                'tokoh_id' => $q->tokoh_id,
                'tokoh' => $q->tokoh ? [
                    'id' => $q->tokoh->id,
                    'name' => $q->tokoh->name,
                    'slug' => $q->tokoh->slug,
                    'position' => $q->tokoh->position,
                    'photo_url' => $q->tokoh->photo_url,
                    'foto_url' => $q->tokoh->photo_url,
                    'to' => '/sosok/' . $q->tokoh->slug,
                ] : null,
            ])->values()->all();

        // Surat Pembaca / Artikel by Member yang disetujui KHUSUS kategori Opini Publik (max 6)
        $lettersQuery = Letter::query()->disetujui()->terbit()->visiblePublic()
            ->where(function ($q) use ($opiniSlugs) {
                $q->whereIn('category', $opiniSlugs)
                    ->orWhereNull('category')
                    ->orWhere('category', '');
            })
            ->whereNotExists(function ($artSub) use ($opiniSlugs) {
                $artSub->selectRaw('1')
                    ->from('isf_articles')
                    ->whereColumn('isf_articles.slug', 'isf_letters.slug')
                    ->where(function ($w) use ($opiniSlugs) {
                        $w->whereNotIn('isf_articles.category', $opiniSlugs)
                            ->orWhere('isf_articles.is_hidden', true)
                            ->orWhere('isf_articles.status', '!=', 'terbit');
                    });
            });
        if (! empty($opiniSubCandidates)) {
            $placeholders = implode(',', array_fill(0, count($opiniSubCandidates), '?'));
            $lettersQuery->whereRaw("LOWER(TRIM(COALESCE(subcategory, ''))) IN ({$placeholders})", $opiniSubCandidates);
        } elseif ($opiniSubCandidates !== null) {
            $lettersQuery->whereRaw('1 = 0');
        }
        $letters = $lettersQuery
            ->orderBy('order', 'asc')
            ->orderByDesc('created_at')
            ->take(6)
            ->get()
            ->map(fn (Letter $l) => [
                'id' => $l->id,
                'title' => $l->title,
                'slug' => $l->slug,
                'body' => $l->body,
                'summary' => $l->summary,
                'category' => $l->category ?? 'Opini',
                'subcategory' => $l->subcategory,
                'sender_name' => $l->sender_name,
                'author_role' => $l->author_role,
                'author_avatar' => $l->author_avatar,
                'image_url' => $l->image_url,
                'sender_city' => $l->sender_city,
                'published_at' => $l->published_at?->format('Y-m-d'),
                'published_at_formatted' => $l->published_at ? \Carbon\Carbon::parse($l->published_at)->locale('id')->isoFormat('D MMMM Y') : '',
            ])->values()->all();

        // Artikel Sorotan Member (KHUSUS kategori Opini Publik + subkategori CTA yang dipilih)
        $memberArticlesQuery = Article::query()
            ->terbit()
            ->visiblePublic()
            ->withPublicRelatedTokohs()
            ->where('is_by_member', true)
            ->whereIn('category', $opiniSlugs);
        if (! empty($opiniSubCandidates)) {
            $placeholders = implode(',', array_fill(0, count($opiniSubCandidates), '?'));
            $memberArticlesQuery->whereRaw("LOWER(TRIM(COALESCE(subcategory, ''))) IN ({$placeholders})", $opiniSubCandidates);
        } elseif ($opiniSubCandidates !== null) {
            $memberArticlesQuery->whereRaw('1 = 0');
        }
        $this->applyArticleDateAndSearchFilters($memberArticlesQuery, $date, $search);
        $memberArticles = $memberArticlesQuery
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(48)
            ->get();
        $sorotanMember = $memberArticles->map(function ($art) use ($cardMapper) {
            $card = $cardMapper($art);
            $card['is_by_member'] = true;
            $card['author_avatar'] = $art->author_avatar;
            $card['author_name'] = $art->author_name ?: 'Member Terverifikasi ISF';
            $card['author_affiliation'] = $art->author_role ?: 'Member ISF';
            $card['author_slug'] = Str::slug($card['author_name'] ?: 'penulis');
            $card['summary'] = $art->summary ?? '';
            return $card;
        })->values()->all();

        $existingSlugs = collect($sorotanMember)->pluck('slug')->all();
        $extraLettersQuery = Letter::query()->disetujui()->terbit()->visiblePublic()
            ->where(function ($q) use ($opiniSlugs) {
                $q->whereIn('category', $opiniSlugs)
                    ->orWhereNull('category')
                    ->orWhere('category', '');
            })
            ->whereNotExists(function ($artSub) use ($opiniSlugs) {
                $artSub->selectRaw('1')
                    ->from('isf_articles')
                    ->whereColumn('isf_articles.slug', 'isf_letters.slug')
                    ->where(function ($w) use ($opiniSlugs) {
                        $w->whereNotIn('isf_articles.category', $opiniSlugs)
                            ->orWhere('isf_articles.is_hidden', true)
                            ->orWhere('isf_articles.status', '!=', 'terbit');
                    });
            })
            ->whereNotIn('slug', $existingSlugs);
        if (! empty($opiniSubCandidates)) {
            $placeholders = implode(',', array_fill(0, count($opiniSubCandidates), '?'));
            $extraLettersQuery->whereRaw("LOWER(TRIM(COALESCE(subcategory, ''))) IN ({$placeholders})", $opiniSubCandidates);
        } elseif ($opiniSubCandidates !== null) {
            $extraLettersQuery->whereRaw('1 = 0');
        }
        if ($date) {
            $extraLettersQuery->whereDate('published_at', $date);
        }
        if ($search) {
            $escaped = $this->escapeLike((string) $search);
            $extraLettersQuery->where(function ($q) use ($escaped) {
                $q->where('title', 'like', "%{$escaped}%")
                    ->orWhere('summary', 'like', "%{$escaped}%")
                    ->orWhere('sender_name', 'like', "%{$escaped}%");
            });
        }
        $extraLetters = $extraLettersQuery
            ->orderBy('order', 'asc')
            ->orderByDesc('created_at')
            ->take(48)
            ->get();
        foreach ($extraLetters as $l) {
            $sorotanMember[] = [
                'slug' => $l->slug,
                'title' => $l->title,
                'category' => $l->category ?? 'Opini',
                'subcategory' => $this->normalizeCardSubcategory($l->subcategory),
                'summary' => $l->summary ?? Str::limit(strip_tags($l->body), 150),
                'publishedAt' => $l->published_at?->format('Y-m-d'),
                'readingMinutes' => $l->reading_minutes ?? 5,
                'imageUrl' => $l->image_url,
                'imageAlt' => $l->image_alt ?: $l->title,
                'author' => $l->sender_name,
                'author_name' => $l->sender_name,
                'author_slug' => Str::slug($l->sender_name ?: 'penulis'),
                'author_affiliation' => $l->author_role ?: ($l->sender_city ?: 'Member ISF'),
                'author_avatar' => $l->author_avatar,
                'is_by_member' => true,
                'to' => '/artikel/' . $l->slug,
            ];
        }

        $opiniTitle = $parent?->name ?: IsfRubrik::label('opini');

        return response()->json([
            'rubrik' => [
                'key' => 'opini',
                'title' => $opiniTitle,
                'label' => $opiniTitle,
                'to' => IsfRubrik::rubrikPath('opini'),
                'description' => $parent?->description ?: 'Wadah pemikiran kritis, pandangan resmi redaksi, dan suara kontribusi publik.',
                'subkategori' => $subcategories,
                'activeSubkategori' => $subkategori,
            ],
            'headline' => $headline,
            'articles' => $listArticles,
            'sorotanMember' => $sorotanMember,
            'meta' => [
                'currentPage' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
                'perPage' => $limit,
            ],
            'readerPoll' => $formattedPoll,
            'readerPolls' => $activePolls,
            'kutipanPublik' => $quotes,
            'suratPembaca' => $letters,
        ]);
    }

    /**
     * GET /api/isf/penulis/{slug}
     *
     * Detail profil penulis / kontributor opini publik beserta daftar karya artikelnya.
     */
    public function penulis(Request $request, string $slug): JsonResponse
    {
        $normalizedSlug = Str::slug($slug);

        // Cari di Letter (artikel by member)
        $letters = Letter::query()->disetujui()->terbit()->visiblePublic()->get();
        $matchingLetters = $letters->filter(function (Letter $l) use ($normalizedSlug) {
            $authorSlug = Str::slug($l->sender_name ?: '');
            return $authorSlug === $normalizedSlug || Str::contains($authorSlug, $normalizedSlug) || Str::contains($normalizedSlug, $authorSlug);
        });

        // Cari di Article (artikel umum / by member)
        $articles = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()->get();
        $matchingArticles = $articles->filter(function (Article $a) use ($normalizedSlug) {
            $authorSlug = Str::slug($a->author_name ?: '');
            return $authorSlug === $normalizedSlug || Str::contains($authorSlug, $normalizedSlug) || Str::contains($normalizedSlug, $authorSlug);
        });

        // Cari di User
        $escapedSlug = $this->escapeLike((string) $slug);
        $user = \App\Models\User::where('name', 'like', "%{$escapedSlug}%")
            ->orWhereRaw("LOWER(REPLACE(name, ' ', '-')) = ?", [$normalizedSlug])
            ->first();

        if ($matchingLetters->isEmpty() && $matchingArticles->isEmpty() && ! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Profil penulis tidak ditemukan.',
            ], 404);
        }

        // Tentukan data identitas penulis
        $sampleLetter = $matchingLetters->first();
        $sampleArticle = $matchingArticles->first();

        $authorName = $sampleLetter?->sender_name
            ?: ($sampleArticle?->author_name
            ?: ($user?->name ?: ucwords(str_replace('-', ' ', $slug))));

        $authorRole = $sampleLetter?->author_role
            ?: ($sampleArticle?->author_role
            ?: ($sampleLetter?->sender_city ? 'Member ISF · ' . $sampleLetter->sender_city : 'Member Terverifikasi ISF'));

        $authorAvatar = $sampleLetter?->author_avatar
            ?: ($sampleArticle?->author_avatar ?: null);

        $authorCity = $sampleLetter?->sender_city ?: null;

        // Kumpulkan daftar artikel unik karya penulis
        $categoryLabel = $this->categoryLabeler();
        $cardMapper = $this->articleCardMapper($categoryLabel);

        $combinedArticles = collect();

        foreach ($matchingArticles as $art) {
            $card = $cardMapper($art);
            $card['is_by_member'] = (bool) $art->is_by_member;
            $card['author_avatar'] = $art->author_avatar ?: $authorAvatar;
            $card['author_name'] = $art->author_name ?: $authorName;
            $card['author_affiliation'] = $art->author_role ?: $authorRole;
            $card['summary'] = $art->summary ?? '';
            $combinedArticles->push($card);
        }

        $existingSlugs = $combinedArticles->pluck('slug')->all();

        foreach ($matchingLetters as $l) {
            if (! in_array($l->slug, $existingSlugs, true)) {
                $combinedArticles->push([
                    'slug' => $l->slug,
                    'title' => $l->title,
                    'category' => $l->category ?? 'Opini',
                    'subcategory' => $l->subcategory ?? 'Artikel Member',
                    'summary' => $l->summary ?? Str::limit(strip_tags($l->body), 160),
                    'publishedAt' => $l->published_at?->format('Y-m-d'),
                    'readingMinutes' => $l->reading_minutes ?? 5,
                    'imageUrl' => $l->image_url,
                    'imageAlt' => $l->image_alt ?: $l->title,
                    'author' => $l->sender_name,
                    'author_name' => $l->sender_name,
                    'author_affiliation' => $l->author_role ?: ($l->sender_city ?: 'Member ISF'),
                    'author_avatar' => $l->author_avatar ?: $authorAvatar,
                    'is_by_member' => true,
                    'to' => '/artikel/' . $l->slug,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'name' => $authorName,
                'slug' => $normalizedSlug,
                'role' => $authorRole,
                'city' => $authorCity,
                'avatar' => $authorAvatar,
                'bio' => 'Kontributor aktif kanal Opini Publik Indonesia Strategy Forum (ISF). Berkomitmen menyajikan ulasan kritis, bernas, dan berorientasi pada kemajuan kebijakan bangsa.',
                'total_articles' => $combinedArticles->count(),
                'articles' => $combinedArticles->values()->all(),
            ],
        ]);
    }

    /**
     * GET /api/isf/reader-poll
     *
     * Data polling aktif untuk pembaca.
     */
    public function readerPoll(Request $request): JsonResponse
    {
        $voterHash = $this->getVoterHash($request);
        $polls = ReaderPoll::query()
            ->whereIn('status', ['aktif', 'selesai'])
            ->orderByDesc('is_featured')
            ->orderBy('order', 'asc')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ReaderPoll $p) => $this->formatPollResponse($p, $voterHash));

        return response()->json([
            'data' => $polls,
        ]);
    }

    /**
     * POST /api/isf/reader-poll/{id}/vote
     *
     * Berikan suara pada reader poll (1 suara per perangkat / voter hash).
     */
    public function voteReaderPoll(Request $request, int $id): JsonResponse
    {
        $optionId = (string) ($request->input('option_id') ?? $request->input('option_key') ?? '');
        if ($optionId === '') {
            return response()->json([
                'message' => 'The option id field is required.',
                'errors' => ['option_id' => ['The option id field is required.']],
            ], 422);
        }

        $poll = ReaderPoll::find($id);
        if (! $poll) {
            return response()->json(['message' => 'Polling tidak ditemukan.'], 404);
        }

        if ($poll->status !== 'aktif') {
            return response()->json(['message' => 'Polling ini sudah ditutup atau tidak aktif.'], 422);
        }

        $voterHash = $this->getVoterHash($request);

        try {
            $txResult = DB::transaction(function () use ($id, $optionId, $voterHash, $request) {
                $poll = ReaderPoll::where('id', $id)->lockForUpdate()->first();
                if (! $poll) {
                    return ['status' => 404, 'payload' => ['message' => 'Polling tidak ditemukan.']];
                }

                if ($poll->status !== 'aktif') {
                    return ['status' => 422, 'payload' => ['message' => 'Polling ini sudah ditutup atau tidak aktif.']];
                }

                $existing = ReaderPollVote::where('poll_id', $poll->id)
                    ->where('voter_hash', $voterHash)
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return [
                        'status' => 422,
                        'payload' => [
                            'message' => 'Anda sudah memberikan suara pada jajak pendapat ini.',
                            'voted_option_id' => $existing->option_id,
                            'poll' => $this->formatPollResponse($poll, $voterHash),
                        ],
                    ];
                }

                $options = is_array($poll->options) ? $poll->options : [];
                $found = false;

                foreach ($options as &$opt) {
                    $currKey = (string) ($opt['id'] ?? $opt['key'] ?? '');
                    if ($currKey === $optionId) {
                        $opt['votes'] = ((int) ($opt['votes'] ?? 0)) + 1;
                        $found = true;
                        break;
                    }
                }
                unset($opt);

                if (! $found) {
                    return ['status' => 422, 'payload' => ['message' => 'Opsi pilihan tidak valid.']];
                }

                ReaderPollVote::create([
                    'poll_id' => $poll->id,
                    'option_id' => $optionId,
                    'voter_hash' => $voterHash,
                    'ip_address' => $request->ip(),
                    'user_id' => $request->user()?->id,
                ]);

                $poll->options = $options;
                $poll->total_votes = ((int) $poll->total_votes) + 1;
                $poll->save();

                return [
                    'status' => 200,
                    'payload' => [
                        'success' => true,
                        'message' => 'Suara Anda berhasil dicatat. Terima kasih telah berpartisipasi!',
                        'data' => [
                            'id' => $poll->id,
                            'total_votes' => $poll->total_votes,
                            'voted_option_id' => $optionId,
                        ],
                        'voted_option_id' => $optionId,
                        'poll' => $this->formatPollResponse($poll, $voterHash),
                    ],
                ];
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23000') {
                return response()->json([
                    'message' => 'Anda sudah memberikan suara pada jajak pendapat ini.',
                    'poll' => $this->formatPollResponse($poll, $voterHash),
                ], 422);
            }
            throw $e;
        }

        return response()->json($txResult['payload'], $txResult['status']);
    }

    /**
     * GET /api/isf/kutipan-publik
     *
     * Kumpulan kutipan tajam tokoh & netizen.
     */
    public function kutipanPublik(Request $request): JsonResponse
    {
        $authorType = $request->query('author_type') ? strtolower(trim((string) $request->query('author_type'))) : null;
        $q = trim((string) $request->input('q', ''));

        $query = PublicQuote::query()->terbit()
            ->with('tokoh:id,name,slug,position,photo_url');

        if ($authorType && in_array($authorType, ['tokoh', 'netizen'], true)) {
            $query->where('author_type', $authorType);
        }

        if ($q !== '') {
            $escaped = $this->escapeLike($q);
            $query->where(function ($sub) use ($escaped) {
                $sub->where('quote', 'like', "%{$escaped}%")
                    ->orWhere('author_name', 'like', "%{$escaped}%")
                    ->orWhere('topic', 'like', "%{$escaped}%");
            });
        }

        $quotes = $query->orderBy('order', 'asc')
            ->orderByDesc('quote_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (PublicQuote $q) => [
                'id' => $q->id,
                'quote' => $q->quote,
                'author_name' => $q->author_name,
                'author_title' => $q->author_title,
                'author_type' => $q->author_type,
                'topic' => $q->topic,
                'source_title' => $q->source_title,
                'source_url' => $q->source_url,
                'quote_date' => $q->quote_date?->format('Y-m-d'),
                'quote_date_formatted' => $q->quote_date ? \Carbon\Carbon::parse($q->quote_date)->locale('id')->isoFormat('D MMMM Y') : '',
                'tokoh' => $q->tokoh ? [
                    'id' => $q->tokoh->id,
                    'name' => $q->tokoh->name,
                    'slug' => $q->tokoh->slug,
                    'position' => $q->tokoh->position,
                    'to' => '/sosok/' . $q->tokoh->slug,
                ] : null,
            ])->values()->all();

        return response()->json(['data' => $quotes]);
    }

    /**
     * GET /api/isf/surat-pembaca
     *
     * Daftar surat pembaca yang telah disetujui redaksi.
     */
    public function suratPembaca(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->input('page', 1));
        $limit = min(20, max(1, (int) $request->input('limit', 10)));
        $q = trim((string) $request->input('q', ''));

        $query = Letter::query()->disetujui()->terbit()->visiblePublic();

        if ($q !== '') {
            $escaped = $this->escapeLike($q);
            $query->where(function ($sub) use ($escaped) {
                $sub->where('title', 'like', "%{$escaped}%")
                    ->orWhere('body', 'like', "%{$escaped}%")
                    ->orWhere('sender_name', 'like', "%{$escaped}%")
                    ->orWhere('sender_city', 'like', "%{$escaped}%");
            });
        }

        $total = (clone $query)->count();
        $letters = $query->orderBy('order', 'asc')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip(($page - 1) * $limit)
            ->take($limit)
            ->get()
            ->map(fn (Letter $l) => [
                'id' => $l->id,
                'title' => $l->title,
                'slug' => $l->slug,
                'body' => $l->body,
                'sender_name' => $l->sender_name,
                'sender_city' => $l->sender_city,
                'published_at' => $l->published_at?->format('Y-m-d'),
                'published_at_formatted' => $l->published_at ? \Carbon\Carbon::parse($l->published_at)->locale('id')->isoFormat('D MMMM Y') : '',
            ]);

        return response()->json([
            'data' => $letters,
            'meta' => [
                'currentPage' => $page,
                'lastPage' => max(1, (int) ceil($total / $limit)),
                'total' => $total,
                'perPage' => $limit,
            ],
        ]);
    }

    /**
     * POST /api/isf/surat-pembaca
     *
     * Kirim surat pembaca publik dengan validasi captcha.
     */
    public function submitSuratPembaca(LetterSubmissionRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $slug = Str::slug($validated['title']) . '-' . Str::lower(Str::random(5));

        $letter = Letter::create([
            'user_id' => $request->user()?->id,
            'sender_name' => $validated['sender_name'],
            'sender_email' => $validated['sender_email'],
            'sender_city' => $validated['sender_city'] ?? null,
            'author_role' => $validated['author_role'] ?? null,
            'author_avatar' => $validated['author_avatar'] ?? null,
            'title' => $validated['title'],
            'slug' => $slug,
            'category' => $validated['category'] ?? 'kebijakan',
            'subcategory' => $validated['subcategory'] ?? null,
            'summary' => $validated['summary'] ?? null,
            'body' => $validated['body'],
            'reading_minutes' => $validated['reading_minutes'] ?? 5,
            'image_url' => $validated['image_url'] ?? null,
            'image_alt' => $validated['image_alt'] ?? null,
            'link_url' => $validated['link_url'] ?? null,
            'fact_blocks' => $validated['fact_blocks'] ?? null,
            'moderation_status' => 'pending',
            'status' => 'terbit',
        ]);

        try {
            $pushService = app(\App\Services\IsfPushNotificationService::class);
            $pushService->sendToRoles(
                ['super-admin', 'admin', 'editor'],
                'Review Naskah Member',
                'Naskah "' . Str::limit($letter->title, 40) . '" oleh ' . ($letter->sender_name ?: 'Member') . ' menunggu moderasi.',
                url('/cms/surat-pembaca/' . $letter->id),
                ['type' => 'moderation', 'slug' => $letter->slug, 'letter_id' => $letter->id]
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal kirim push naskah member ke admin (public submit): ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Artikel Anda berhasil dikirim dan masuk antrean moderasi redaksi. Artikel akan ditayangkan setelah disetujui.',
            'data' => [
                'id' => $letter->id,
                'title' => $letter->title,
                'moderation_status' => $letter->moderation_status,
            ],
        ], 201);
    }

    /**
     * GET /api/isf/search
     *
     * Mesin pencarian terpadu lintas modul konten ISF:
     * - Artikel (Beranda, Isu, Kebijakan, Politik, Hukum)
     * - Profil Tokoh (Tokoh Publik & Tokoh Pekan Ini)
     * - Infografik (Data visual regulasi & kebijakan)
     * - Briefing (Executive email briefing)
     * - Video (Media Sorotan & Video Analisis)
     */
    public function search(Request $request): JsonResponse
    {
        // Batasi panjang kata kunci untuk pencarian aman lintas tabel.
        $query = mb_substr(trim((string) $request->input('q', '')), 0, 100);
        $tokens = $this->tokenizeSearchQuery($query);
        $type = strtolower(trim((string) $request->input('type', 'semua')));

        ['suggestions' => $suggestions, 'popularKeywords' => $popularKeywords] = $this->buildDynamicSearchMetadata();

        // 1. Artikel (termasuk pencarian berdasarkan nama/slug Tags)
        $articleQuery = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()->withPublicTags();
        $tagFilter = mb_substr(trim((string) $request->input('tag', '')), 0, 100);
        if ($tagFilter !== '') {
            $tagLike = '%' . $this->escapeLike($tagFilter) . '%';
            $articleQuery->whereHas('tags', function ($tq) use ($tagFilter, $tagLike) {
                $tq->terbit()->where(function ($sub) use ($tagFilter, $tagLike) {
                    $sub->where('slug', strtolower($tagFilter))
                        ->orWhere('name', 'like', $tagLike);
                });
            });
        }
        if (! empty($tokens)) {
            $articleQuery->where(function ($outer) use ($tokens) {
                $outer->where(function ($textQ) use ($tokens) {
                    $this->applyTokenSearch($textQ, [
                        'title',
                        'summary',
                        'body',
                        'category',
                        'subcategory',
                        'author_name',
                        'author_role',
                        'expert_name',
                    ], $tokens);
                })->orWhereHas('tags', function ($tq) use ($tokens) {
                    $tq->terbit();
                    foreach ($tokens as $token) {
                        $like = '%' . $this->escapeLike($token) . '%';
                        $tq->where(function ($sub) use ($like) {
                            $sub->where('name', 'like', $like)->orWhere('slug', 'like', $like);
                        });
                    }
                });
            });
        }
        $articles = $articleQuery->orderByDesc('created_at')->orderByDesc('id')->take(100)->get()->map(function (Article $a) use ($query) {
            $summary = $a->summary ?: 'Analisis mendalam kebijakan dan regulasi strategis nasional.';
            // Cuplikan diambil dari bagian yang memuat kata kunci: ringkasan dulu, lalu isi artikel.
            $snippetSource = $summary;
            if ($query !== '' && mb_stripos($summary, $query) === false && $a->body
                && mb_stripos(strip_tags((string) $a->body), $query) !== false) {
                $snippetSource = (string) $a->body;
            }
            return [
                'id' => (string) $a->id,
                'type' => 'artikel',
                'typeLabel' => 'Artikel',
                'title' => $a->title,
                'kicker' => $a->category ? strtoupper($a->category) : 'ANALISIS',
                'category' => $a->category ?: 'Artikel',
                'summary' => $summary,
                'snippet' => $this->buildSnippet($snippetSource, $query),
                'publishedAt' => $a->published_at ? $a->published_at->format('Y-m-d') : null,
                'author' => $a->author_name ?: 'Tim Riset ISF',
                'imageUrl' => $a->image_url ?: 'https://images.unsplash.com/photo-1541872703-74c5e44368f9?q=80&w=800&auto=format&fit=crop',
                'to' => $a->publicUrl(),
                'readingMinutes' => $a->reading_minutes ?: 5,
                'relatedTokoh' => $a->publicRelatedTokohsPayload(),
                'tags' => $a->publicTagsPayload(),
            ];
        });

        // 2. Profil Tokoh
        $tokohQuery = Tokoh::query()->terbit();
        if (! empty($tokens)) {
            $this->applyTokenSearch($tokohQuery, [
                'name',
                'position',
                'teaser',
                'summary_analysis',
                'bio',
                'skor_explanation',
                'role_category',
                'issues',
                'aliases',
                'affiliations',
            ], $tokens);
        }
        $tokohs = $tokohQuery->orderByDesc('updated_at')->take(60)->get()->map(function (Tokoh $t) use ($query) {
            $summary = $t->teaser ?: ($t->summary_analysis ?: ($t->skor_explanation ?: ($t->position ?: 'Profil tokoh publik dan pembuat kebijakan strategis.')));
            return [
                'id' => (string) $t->id,
                'type' => 'tokoh',
                'typeLabel' => 'Profil Tokoh',
                'title' => $t->name,
                'kicker' => $t->position ? strtoupper($t->position) : 'TOKOH PUBLIK',
                'category' => 'Tokoh',
                'summary' => $summary,
                'snippet' => $this->buildSnippet($summary, $query),
                'publishedAt' => null,
                'author' => 'Redaksi ISF',
                'imageUrl' => $t->photo_url ?: 'https://images.unsplash.com/photo-1507679799987-c73779587ccf?q=80&w=800&auto=format&fit=crop',
                'to' => '/sosok/' . $t->slug,
                'readingMinutes' => null,
            ];
        });

        // 3. Infografik
        $infographicQuery = Infographic::query()->terbit();
        if (! empty($tokens)) {
            $this->applyTokenSearch($infographicQuery, [
                'title',
                'category',
                'image_alt',
            ], $tokens);
        }
        $infographics = $infographicQuery->orderByDesc('created_at')->take(60)->get()->map(function (Infographic $inf) use ($query) {
            $summary = 'Infografik dan visualisasi data: ' . $inf->title;
            return [
                'id' => (string) $inf->id,
                'type' => 'infografik',
                'typeLabel' => 'Infografik',
                'title' => $inf->title,
                'kicker' => $inf->category ? strtoupper($inf->category) : 'INFOGRAFIK',
                'category' => $inf->category ?: 'Infografik',
                'summary' => $summary,
                'snippet' => $this->buildSnippet($summary, $query),
                'publishedAt' => $inf->published_at ? $inf->published_at->format('Y-m-d') : null,
                'author' => 'Tim Data & Riset ISF',
                'imageUrl' => $inf->image_url ?: 'https://images.unsplash.com/photo-1551288049-bebda4e38f71?q=80&w=800&auto=format&fit=crop',
                'to' => $inf->publicUrl(),
                'readingMinutes' => null,
            ];
        });

        // 4. Briefing
        $briefingQuery = Briefing::query()->terbit();
        if (! empty($tokens)) {
            $this->applyTokenSearch($briefingQuery, [
                'ringkasan_judul',
                'ringkasan_catatan',
                'pembuka',
                'penutup',
                'penerima',
                'organisasi',
            ], $tokens);
        }
        $briefings = $briefingQuery->orderByDesc('tanggal')->take(60)->get()->map(function (Briefing $b) use ($query) {
            $summary = $b->ringkasan_catatan ?: ($b->pembuka ?: 'Briefing intelijen kebijakan dan regulasi strategis.');
            return [
                'id' => (string) $b->id,
                'type' => 'briefing',
                'typeLabel' => 'Briefing',
                'title' => $b->ringkasan_judul ?: 'Email Briefing Eksekutif',
                'kicker' => 'EXECUTIVE BRIEFING',
                'category' => 'Briefing',
                'summary' => $summary,
                'snippet' => $this->buildSnippet($summary, $query),
                'publishedAt' => $b->tanggal ? $b->tanggal->format('Y-m-d') : null,
                'author' => 'Dewan Pakar ISF',
                'imageUrl' => 'https://images.unsplash.com/photo-1450133064473-71024230f91b?q=80&w=800&auto=format&fit=crop',
                'to' => '/anggota/briefing/preview',
                'readingMinutes' => 4,
            ];
        });

        // 5. Video (Media Sorotan)
        $settings = Setting::get('beranda', []);
        $mediaSorotan = $settings['mediaSorotan'] ?? [];
        $activeMedia = array_values(array_filter($mediaSorotan, fn($item) => ($item['status'] ?? 'terbit') === 'terbit'));
        if (empty($activeMedia)) {
            $activeMedia = $this->defaultMediaItems();
        }

        $videos = collect($activeMedia);
        if (! empty($tokens)) {
            $videos = $videos->filter(function ($item) use ($tokens) {
                $haystack = mb_strtolower(implode(' ', [
                    $item['title'] ?? '',
                    $item['summary'] ?? '',
                    $item['content'] ?? '',
                    $item['category'] ?? '',
                    $item['author'] ?? '',
                ]));
                foreach ($tokens as $token) {
                    if (! str_contains($haystack, mb_strtolower($token))) {
                        return false;
                    }
                }
                return true;
            });
        }
        $videos = $videos->take(60)->map(function ($item) use ($query) {
            $summary = $item['summary'] ?? ($item['title'] . ' — Diskusi dan ulasan strategis dari Dewan Pakar Indonesia Strategy Forum.');
            return [
                'id' => (string) ($item['id'] ?? '1'),
                'type' => 'video',
                'typeLabel' => 'Video',
                'title' => $item['title'] ?? 'Video Analisis',
                'kicker' => strtoupper($item['category'] ?? 'VIDEO ANALISIS'),
                'category' => $item['category'] ?? 'Video',
                'summary' => $summary,
                'snippet' => $this->buildSnippet($summary, $query),
                'publishedAt' => $item['publishedAt'] ?? date('Y-m-d'),
                'author' => $item['author'] ?? 'Tim Redaksi ISF',
                'imageUrl' => !empty($item['imageUrl']) ? $item['imageUrl'] : 'https://images.unsplash.com/photo-1517048676732-d65bc937f952?q=80&w=800&auto=format&fit=crop',
                'to' => '/media/' . ($item['id'] ?? '1'),
                'readingMinutes' => null,
                'duration' => $item['duration'] ?? '15:20',
            ];
        });

        // 6. Survei Opini Publik
        $surveyQuery = Survey::query()->terbit();
        if (! empty($tokens)) {
            $this->applyTokenSearch($surveyQuery, [
                'title',
                'institution',
                'topic',
                'region',
                'editorial_intro',
                'summary',
                'expert_analysis',
            ], $tokens);
        }
        $surveys = $surveyQuery->orderByDesc('release_date')->orderByDesc('id')->take(30)->get()->map(function (Survey $s) use ($query) {
            $summary = $s->editorial_intro ?: ($s->summary ?: 'Dashboard hasil survei opini publik nasional dan regional.');
            return [
                'id' => 'survei-' . $s->id,
                'type' => 'survei',
                'typeLabel' => 'Survei',
                'title' => $s->title,
                'kicker' => strtoupper($s->topic ?: 'SURVEI OPINI PUBLIK'),
                'category' => 'Survei',
                'summary' => $summary,
                'snippet' => $this->buildSnippet($summary, $query),
                'publishedAt' => $s->release_date ? $s->release_date->format('Y-m-d') : null,
                'author' => $s->institution ?: 'Tim Survei ISF',
                'imageUrl' => $s->thumbnail_url ?: 'https://images.unsplash.com/photo-1551288049-bebda4e38f71?q=80&w=800&auto=format&fit=crop',
                'to' => '/survei/' . $s->slug,
                'readingMinutes' => null,
            ];
        });

        // Curated strategic topic fallbacks: if query matches specific strategic topics and DB has few matches
        if ($query !== '') {
            $curated = $this->getCuratedStrategicMatches($query);
            if (!empty($curated['articles']) && $articles->count() < 3) {
                $articles = $articles->concat($curated['articles'])->unique('title');
            }
            if (!empty($curated['tokohs']) && $tokohs->count() < 2) {
                $tokohs = $tokohs->concat($curated['tokohs'])->unique('title');
            }
            if (!empty($curated['infographics']) && $infographics->count() < 2) {
                $infographics = $infographics->concat($curated['infographics'])->unique('title');
            }
            if (!empty($curated['briefings']) && $briefings->count() < 2) {
                $briefings = $briefings->concat($curated['briefings'])->unique('title');
            }
            if (!empty($curated['videos']) && $videos->count() < 2) {
                $videos = $videos->concat($curated['videos'])->unique('title');
            }
        }

        $counts = [
            'semua' => $articles->count() + $tokohs->count() + $infographics->count() + $briefings->count() + $videos->count() + $surveys->count(),
            'artikel' => $articles->count(),
            'tokoh' => $tokohs->count(),
            'infografik' => $infographics->count(),
            'briefing' => $briefings->count(),
            'video' => $videos->count(),
            'survei' => $surveys->count(),
        ];

        $results = collect();
        if ($type === 'semua' || $type === '') {
            $results = $results->concat($articles)
                ->concat($tokohs)
                ->concat($surveys)
                ->concat($infographics)
                ->concat($briefings)
                ->concat($videos);
        } elseif ($type === 'artikel') {
            $results = $articles;
        } elseif ($type === 'tokoh') {
            $results = $tokohs;
        } elseif ($type === 'infografik') {
            $results = $infographics;
        } elseif ($type === 'briefing') {
            $results = $briefings;
        } elseif ($type === 'video') {
            $results = $videos;
        } elseif ($type === 'survei') {
            $results = $surveys;
        }

        return response()->json([
            'query' => $query,
            'type' => $type,
            'total' => $results->count(),
            'counts' => $counts,
            'data' => $results->values(),
            'suggestions' => $suggestions,
            'popularKeywords' => $popularKeywords,
        ]);
    }

    /**
     * Pecah kueri pencarian menjadi token kata unik yang aman.
     *
     * @return string[]
     */
    private function tokenizeSearchQuery(string $query): array
    {
        if ($query === '') {
            return [];
        }

        $parts = preg_split('/\s+/u', trim($query)) ?: [];

        return array_values(array_filter(array_unique($parts), fn (string $t) => $t !== ''));
    }

    /**
     * Terapkan pencarian case-insensitive berbasis token ke banyak kolom (setiap token wajib cocok minimal 1 kolom).
     * Memakai ESCAPE '!' agar konsisten di MySQL, SQLite, dan PostgreSQL.
     *
     * @param \Illuminate\Database\Eloquent\Builder $builder
     * @param string[] $columns
     * @param string[] $tokens
     */
    private function applyTokenSearch($builder, array $columns, array $tokens): void
    {
        $builder->where(function ($outer) use ($columns, $tokens) {
            foreach ($tokens as $token) {
                $likeToken = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($token)) . '%';
                $outer->where(function ($inner) use ($columns, $likeToken) {
                    foreach ($columns as $idx => $col) {
                        $expr = "LOWER(COALESCE({$col}, '')) LIKE ? ESCAPE '!'";
                        if ($idx === 0) {
                            $inner->whereRaw($expr, [$likeToken]);
                        } else {
                            $inner->orWhereRaw($expr, [$likeToken]);
                        }
                    }
                });
            }
        });
    }

    /**
     * Bangun rekomendasi kata kunci & topik populer secara dinamis dari konten terbit di database.
     *
     * @return array{suggestions: array<string, string[]>, popularKeywords: string[]}
     */
    private function buildDynamicSearchMetadata(): array
    {
        $extractKeywordsForCategories = function (array $categories, int $limit = 6): array {
            $items = Article::query()->terbit()->visiblePublic()
                ->whereIn('category', $categories)
                ->orderByDesc('is_popular')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->take($limit * 2)
                ->get(['title', 'subcategory']);

            $keywords = [];
            foreach ($items as $art) {
                $cand = $this->extractSearchablePhrase((string) $art->title);
                if ($cand !== '' && ! in_array($cand, $keywords, true)) {
                    $keywords[] = $cand;
                }
                if (count($keywords) >= $limit) {
                    break;
                }
            }

            return $keywords;
        };

        $politikKeywords = $extractKeywordsForCategories(IsfRubrik::categories('politik'));
        $hukumKeywords = $extractKeywordsForCategories(IsfRubrik::categories('hukum'));
        $kebijakanKeywords = $extractKeywordsForCategories(IsfRubrik::categories('kebijakan'));
        $opiniKeywords = $extractKeywordsForCategories(IsfRubrik::categories('opini'));

        // Tokoh terbit di database (dibersihkan dari gelar agar ringkas dan cocok saat diklik)
        $tokohKeywords = Tokoh::query()->terbit()
            ->orderByDesc('influence_score')
            ->orderByDesc('id')
            ->take(10)
            ->pluck('name')
            ->map(fn ($name) => $this->extractTokohKeyword((string) $name))
            ->filter(fn ($k) => $k !== '')
            ->unique()
            ->take(6)
            ->values()
            ->all();

        $suggestions = [
            'Politik' => $politikKeywords,
            'Hukum' => $hukumKeywords,
            'Kebijakan' => $kebijakanKeywords,
            'Opini Publik' => $opiniKeywords,
            'Tokoh' => $tokohKeywords,
        ];

        $popularPool = [];
        // Prioritaskan artikel populer & terbaru, lalu tokoh & survei & infografik aktif
        $popularArticles = Article::query()->terbit()->visiblePublic()
            ->orderByDesc('is_popular')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(6)
            ->pluck('title');
        foreach ($popularArticles as $title) {
            $phrase = $this->extractSearchablePhrase((string) $title);
            if ($phrase !== '') {
                $popularPool[] = $phrase;
            }
        }
        foreach ($tokohKeywords as $tk) {
            $popularPool[] = $tk;
        }
        $latestSurveys = Survey::query()->terbit()->orderByDesc('release_date')->take(3)->pluck('title');
        foreach ($latestSurveys as $st) {
            $phrase = $this->extractSearchablePhrase((string) $st);
            if ($phrase !== '') {
                $popularPool[] = $phrase;
            }
        }
        $latestInfographics = Infographic::query()->terbit()->orderByDesc('created_at')->take(3)->pluck('title');
        foreach ($latestInfographics as $it) {
            $phrase = $this->extractSearchablePhrase((string) $it);
            if ($phrase !== '') {
                $popularPool[] = $phrase;
            }
        }

        $popularKeywords = array_values(array_slice(array_values(array_unique(array_filter($popularPool))), 0, 8));

        return [
            'suggestions' => $suggestions,
            'popularKeywords' => $popularKeywords,
        ];
    }

    /**
     * Ringkas judul menjadi frasa pencarian pendek yang tetap cocok dengan judul aslinya saat dicari per token.
     */
    private function extractSearchablePhrase(string $title): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        if ($clean === '') {
            return '';
        }

        // Ambil bagian sebelum tanda pemisah utama jika cukup deskriptif
        $parts = preg_split('/\s*[:|–—]\s*/u', $clean);
        $head = trim((string) ($parts[0] ?? $clean));
        $candidate = mb_strlen($head) >= 6 ? $head : $clean;

        $words = preg_split('/\s+/u', $candidate) ?: [];
        if (count($words) > 4) {
            $candidate = implode(' ', array_slice($words, 0, 4));
        }

        return trim($candidate, " \t\n\r\0\x0B.,;:-");
    }

    /**
     * Ambil nama inti tokoh tanpa gelar akademik/kehormatan agar rapi sebagai kata kunci pencarian.
     */
    private function extractTokohKeyword(string $name): string
    {
        $clean = preg_replace('/\(\s*H\.?\s*C\.?\s*\)/iu', '', $name) ?? $name;
        $clean = preg_replace('/\(\s*Purn\.?\s*\)/iu', '', $clean) ?? $clean;
        $clean = preg_replace('/\b(Dr\.|Prof\.|Ir\.|Hj\.|H\.|KH\.|K\.H\.|Letjen|Jend\.|TNI|M\.Si\.|M\.Hum\.|M\.H\.|M\.Ec\.|S\.H\.|S\.Sos\.|S\.E\.|S\.T\.|S\.IP\.|Ph\.D\.|M\.Sc\.|M\.M\.|M\.B\.A\.)/iu', '', $clean) ?? $clean;
        $clean = trim(preg_replace('/[\s,]+/u', ' ', $clean) ?? '');

        return $clean !== '' ? $clean : trim($name);
    }

    /**
     * Helper untuk mengekstrak cuplikan kalimat relevan berbasis kata kunci pencarian.
     */
    private function buildSnippet(string $text, string $query): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($text)));
        if ($query === '' || mb_strlen($clean) <= 160) {
            return Str::limit($clean, 160);
        }

        $pos = mb_stripos($clean, $query);
        if ($pos === false) {
            return Str::limit($clean, 160);
        }

        $start = max(0, $pos - 50);
        $snippet = mb_substr($clean, $start, 150);

        if ($start > 0) {
            $snippet = '...' . $snippet;
        }
        if ($start + 150 < mb_strlen($clean)) {
            $snippet .= '...';
        }

        return $snippet;
    }

    /**
     * Konten kurasi strategis untuk kata kunci AI Suggestions jika belum terisi di database.
     */
    private function getCuratedStrategicMatches(string $query): array
    {
        $q = mb_strtolower($query);
        $catalog = [
            'nikel' => [
                'articles' => [
                    [
                        'id' => 'cur-nikel-1',
                        'type' => 'artikel',
                        'typeLabel' => 'Artikel',
                        'title' => 'Evaluasi Hilirisasi Nikel: Keseimbangan Nilai Tambah dan Kepatuhan ESG Industri',
                        'kicker' => 'KEBIJAKAN INDUSTRI',
                        'category' => 'Kebijakan',
                        'summary' => 'Pemerintah merumuskan peta jalan hilirisasi nikel generasi lanjutan dengan memperketat audit lingkungan serta standarisasi dekarbonisasi smelter.',
                        'snippet' => '...evaluasi hilirisasi nikel nasional berfokus pada kepatuhan ESG industri dan nilai tambah ekonomi berkelanjutan...',
                        'publishedAt' => '2026-11-08',
                        'author' => 'Tim Riset Industri & Energi ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1518709268805-4e9042af9f23?q=80&w=800&auto=format&fit=crop',
                        'to' => '/beranda',
                        'readingMinutes' => 6,
                    ],
                ],
                'infographics' => [
                    [
                        'id' => 'cur-nikel-info',
                        'type' => 'infografik',
                        'typeLabel' => 'Infografik',
                        'title' => 'Peta Smelter & Rantai Pasok Ekosistem Baterai Listrik Nasional',
                        'kicker' => 'DATA INDUSTRI',
                        'category' => 'Infografik',
                        'summary' => 'Sebaran kapasitas produksi smelter nikel dan rantai pasok hilirisasi bahan baku baterai kendaraan listrik.',
                        'snippet' => '...visualisasi sebaran hilirisasi nikel dan proyeksi kebutuhan energi smelter terbarukan...',
                        'publishedAt' => '2026-11-01',
                        'author' => 'Tim Data ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1581091226825-a6a2a5aee158?q=80&w=800&auto=format&fit=crop',
                        'to' => '/infografik',
                        'readingMinutes' => null,
                    ],
                ],
            ],
            'energi' => [
                'articles' => [
                    [
                        'id' => 'cur-ebt-1',
                        'type' => 'artikel',
                        'typeLabel' => 'Artikel',
                        'title' => 'Transisi Energi Hijau: Harmonisasi Insentif Pajak Karbon & Investasi EBT',
                        'kicker' => 'TRANSISI ENERGI',
                        'category' => 'Kebijakan',
                        'summary' => 'Kajian peta jalan transisi energi bersih dengan skema percepatan bauran EBT dan kesiapan mekanisme perdagangan karbon nasional.',
                        'snippet' => '...akselerasi transisi energi hijau memerlukan kepastian regulasi insentif fiskal dan penyelarasan tarif listrik...',
                        'publishedAt' => '2026-11-06',
                        'author' => 'Dewan Pakar Fiskal & Energi ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1497435334941-8c899ee9e8e9?q=80&w=800&auto=format&fit=crop',
                        'to' => '/beranda',
                        'readingMinutes' => 5,
                    ],
                ],
            ],
            'ikn' => [
                'articles' => [
                    [
                        'id' => 'cur-ikn-1',
                        'type' => 'artikel',
                        'typeLabel' => 'Artikel',
                        'title' => 'Pembangunan IKN Nusantara: Tinjauan Realisasi Investasi & Skema KPBU 2026',
                        'kicker' => 'INFRASTRUKTUR',
                        'category' => 'Kebijakan',
                        'summary' => 'Evaluasi skema kerja sama pemerintah dan badan usaha (KPBU) dalam akselerasi infrastruktur pusat pemerintahan di IKN Nusantara.',
                        'snippet' => '...kelanjutan pembangunan IKN Nusantara menuntut tata kelola perizinan terpadu dan mitigasi risiko fiskal jangka panjang...',
                        'publishedAt' => '2026-11-05',
                        'author' => 'Tim Analis Kebijakan Publik ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?q=80&w=800&auto=format&fit=crop',
                        'to' => '/beranda',
                        'readingMinutes' => 6,
                    ],
                ],
            ],
            'pajak' => [
                'articles' => [
                    [
                        'id' => 'cur-pajak-1',
                        'type' => 'artikel',
                        'typeLabel' => 'Artikel',
                        'title' => 'Pemberlakuan Tarif Pajak PPN 12%: Dampak Daya Beli dan Penyesuaian Strategi Pelaku Usaha',
                        'kicker' => 'FISKAL & MONETER',
                        'category' => 'Kebijakan',
                        'summary' => 'Simulasi dampak penyesuaian tarif PPN 12% terhadap inflasi barang konsumsi dan rekomendasi mitigasi bagi sektor manufaktur dan ritel.',
                        'snippet' => '...kebijakan tarif pajak PPN 12% perlu diimbangi dengan bantalan perlindungan sosial dan relaksasi administrasi perpajakan...',
                        'publishedAt' => '2026-11-03',
                        'author' => 'Dewan Pakar Ekonomi Makro ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1554224155-6726b3ff858f?q=80&w=800&auto=format&fit=crop',
                        'to' => '/beranda',
                        'readingMinutes' => 5,
                    ],
                ],
            ],
            'prabowo' => [
                'tokohs' => [
                    [
                        'id' => 'cur-tokoh-prabowo',
                        'type' => 'tokoh',
                        'typeLabel' => 'Profil Tokoh',
                        'title' => 'Prabowo Subianto',
                        'kicker' => 'PRESIDEN REPUBLIK INDONESIA',
                        'category' => 'Tokoh',
                        'summary' => 'Kepala Negara yang memimpin implementasi program Asta Cita, penguatan kedaulatan pangan, ketahanan energi, dan modernisasi pertahanan.',
                        'snippet' => '...kebijakan strategis Presiden Prabowo Subianto dalam memantapkan stabilitas geopolitik dan diplomasi ekonomi internasional...',
                        'publishedAt' => null,
                        'author' => 'Redaksi ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1507679799987-c73779587ccf?q=80&w=800&auto=format&fit=crop',
                        'to' => '/sosok/budi-santoso',
                        'readingMinutes' => null,
                    ],
                ],
            ],
            'gibran' => [
                'tokohs' => [
                    [
                        'id' => 'cur-tokoh-gibran',
                        'type' => 'tokoh',
                        'typeLabel' => 'Profil Tokoh',
                        'title' => 'Gibran Rakabuming Raka',
                        'kicker' => 'WAKIL PRESIDEN REPUBLIK INDONESIA',
                        'category' => 'Tokoh',
                        'summary' => 'Wakil Presiden RI yang berfokus pada akselerasi hilirisasi digital, penguatan talenta muda, dan pengawasan proyek strategis nasional.',
                        'snippet' => '...agenda prioritas Wakil Presiden Gibran Rakabuming dalam transformasi digital birokrasi dan ekosistem kewirausahaan muda...',
                        'publishedAt' => null,
                        'author' => 'Redaksi ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?q=80&w=800&auto=format&fit=crop',
                        'to' => '/sosok/budi-santoso',
                        'readingMinutes' => null,
                    ],
                ],
            ],
            'sri mulyani' => [
                'tokohs' => [
                    [
                        'id' => 'cur-tokoh-sm',
                        'type' => 'tokoh',
                        'typeLabel' => 'Profil Tokoh',
                        'title' => 'Sri Mulyani Indrawati',
                        'kicker' => 'MENTERI KEUANGAN RI',
                        'category' => 'Tokoh',
                        'summary' => 'Arsitek kebijakan fiskal nasional yang menjaga disiplin APBN, kredibilitas penerimaan negara, dan stabilitas makroekonomi.',
                        'snippet' => '...arah kebijakan fiskal Sri Mulyani dalam mengendalikan defisit anggaran dan menjaga rasio utang pemerintah...',
                        'publishedAt' => null,
                        'author' => 'Redaksi ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?q=80&w=800&auto=format&fit=crop',
                        'to' => '/sosok/budi-santoso',
                        'readingMinutes' => null,
                    ],
                ],
            ],
            'mahkamah konstitusi' => [
                'articles' => [
                    [
                        'id' => 'cur-mk-1',
                        'type' => 'artikel',
                        'typeLabel' => 'Artikel',
                        'title' => 'Yurisprudensi Mahkamah Konstitusi: Arah Baru Pengujian Formil Undang-Undang',
                        'kicker' => 'HUKUM TATA NEGARA',
                        'category' => 'Hukum',
                        'summary' => 'Kajian putusan mutakhir Mahkamah Konstitusi tentang asas meaningful participation dalam pembentukan perundang-undangan nasional.',
                        'snippet' => '...Mahkamah Konstitusi mempertegas kewajiban pembentuk undang-undang untuk menyerap partisipasi publik secara substantif...',
                        'publishedAt' => '2026-11-07',
                        'author' => 'Tim Riset Hukum Tata Negara ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?q=80&w=800&auto=format&fit=crop',
                        'to' => '/beranda',
                        'readingMinutes' => 5,
                    ],
                ],
            ],
            'brics' => [
                'articles' => [
                    [
                        'id' => 'cur-brics-1',
                        'type' => 'artikel',
                        'typeLabel' => 'Artikel',
                        'title' => 'Aksesi Keanggotaan BRICS & OECD: Implikasi Strategis bagi Arsitektur Perdagangan Nasional',
                        'kicker' => 'GEOPOLITIK & EKONOMI GLOBAL',
                        'category' => 'Politik',
                        'summary' => 'Analisis politik luar negeri bebas aktif Indonesia dalam menyeimbangkan kemitraan multilateral antara blok ekonomi barat dan selatan global.',
                        'snippet' => '...diplomasi multilateral dalam aksesi BRICS dan OECD membuka peluang diversifikasi pasar ekspor komoditas strategis...',
                        'publishedAt' => '2026-11-04',
                        'author' => 'Pusat Kajian Geopolitik ISF',
                        'imageUrl' => 'https://images.unsplash.com/photo-1451187580459-43490279c0fa?q=80&w=800&auto=format&fit=crop',
                        'to' => '/beranda',
                        'readingMinutes' => 7,
                    ],
                ],
            ],
        ];

        $matchedArticles = [];
        $matchedTokohs = [];
        $matchedInfographics = [];
        $matchedBriefings = [];
        $matchedVideos = [];

        foreach ($catalog as $key => $items) {
            if (str_contains($q, $key) || str_contains($key, $q)) {
                if (!empty($items['articles']))
                    $matchedArticles = array_merge($matchedArticles, $items['articles']);
                if (!empty($items['tokohs']))
                    $matchedTokohs = array_merge($matchedTokohs, $items['tokohs']);
                if (!empty($items['infographics']))
                    $matchedInfographics = array_merge($matchedInfographics, $items['infographics']);
                if (!empty($items['briefings']))
                    $matchedBriefings = array_merge($matchedBriefings, $items['briefings']);
                if (!empty($items['videos']))
                    $matchedVideos = array_merge($matchedVideos, $items['videos']);
            }
        }

        return [
            'articles' => collect($matchedArticles),
            'tokohs' => collect($matchedTokohs),
            'infographics' => collect($matchedInfographics),
            'briefings' => collect($matchedBriefings),
            'videos' => collect($matchedVideos),
        ];
    }

    /**
     * Default fallback media items untuk YouTube & TikTok.
     */
    private function defaultMediaItems(): array
    {
        return [
            [
                'id' => 1,
                'title' => 'Diskusi Panel: Transformasi Digital dan Kepatuhan Regulasi Perbankan',
                'imageUrl' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-20',
                'order' => 1,
                'status' => 'terbit',
                'is_popular' => true,
                'author' => 'Dewan Pakar Ekonomi & Regulasi ISF',
                'summary' => 'Kajian mendalam regulator dan praktisi perbankan terkait kepatuhan tata kelola AI, perlindungan privasi data nasabah, dan kesiapan sistem pembayaran nasional.',
                'content' => '',
            ],
            [
                'id' => 2,
                'title' => 'Sorotan Kilat: Implikasi Regulasi Transisi Energi Terbarukan bagi Industri',
                'imageUrl' => 'https://images.unsplash.com/photo-1466611653911-95081537e5b7?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000000',
                'category' => 'TikTok',
                'publishedAt' => '2026-10-18',
                'order' => 2,
                'status' => 'terbit',
                'is_popular' => false,
                'author' => 'Divisi Riset ISF',
                'summary' => 'Ringkasan visual 60 detik mengenai dampak pengenaan standar emisi baru bagi manufaktur dan skema insentif fiskal hijau.',
                'content' => '',
            ],
            [
                'id' => 3,
                'title' => 'Kupas Tuntas: RUU Perampasan Aset dan Efek Jeranya bagi Koruptor',
                'imageUrl' => 'https://i.ytimg.com/vi/ScMzIvxBSi4/hqdefault.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=ScMzIvxBSi4',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-16',
                'order' => 3,
                'status' => 'terbit',
                'is_popular' => false,
                'author' => 'Dewan Pakar Hukum ISF',
                'summary' => 'Telaah kritis terhadap instrumen perampasan aset non-conviction based forfeiture dan penguatan transparansi sistem peradilan.',
                'content' => '',
            ],
            [
                'id' => 4,
                'title' => 'Penjelasan Singkat: Dinamika Anggaran Pendidikan dan Gaji Pendidik 2026',
                'imageUrl' => 'https://images.unsplash.com/photo-1524178232363-1fb2b075b655?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000001',
                'category' => 'TikTok',
                'publishedAt' => '2026-10-15',
                'order' => 4,
                'status' => 'terbit',
                'is_popular' => true,
                'author' => 'Dewan Pakar Kebijakan Publik ISF',
                'summary' => 'Sorotan visual cepat mengenai alokasi mandatori 20% APBN dan efektivitas belanja transfer daerah di sektor pendidikan.',
                'content' => '',
            ],
            [
                'id' => 5,
                'title' => 'Bedah Kebijakan: Strategi Ketahanan Pangan dan Stabilitas Harga Komoditas',
                'imageUrl' => 'https://i.ytimg.com/vi/M7lc1UVf-VE/hqdefault.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=M7lc1UVf-VE',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-14',
                'order' => 5,
                'status' => 'terbit',
                'is_popular' => false,
                'author' => 'Dewan Pakar Ekonomi ISF',
                'summary' => 'Analisis rantai pasok pangan nasional dan instrumen stabilisasi harga bahan pokok jelang akhir tahun.',
                'content' => '',
            ],
            [
                'id' => 6,
                'title' => 'Briefing Cepat: Reformasi Perizinan Berusaha Berbasis Risiko di Daerah',
                'imageUrl' => 'https://images.unsplash.com/photo-1488590528505-98d2b5aba04b?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.instagram.com/indonesiastrategyforum/',
                'category' => 'Instagram',
                'publishedAt' => '2026-10-12',
                'order' => 6,
                'status' => 'terbit',
                'is_popular' => false,
                'author' => 'Divisi Kebijakan Daerah ISF',
                'summary' => 'Evaluasi sinkronisasi OSS-RBA dan peraturan daerah dalam percepatan iklim investasi sektor riil.',
                'content' => '',
            ],
            [
                'id' => 7,
                'title' => 'Forum Strategis: Tata Kelola Mineral Kritis dan Hilirisasi Industri 2026',
                'imageUrl' => 'https://i.ytimg.com/vi/aqz-KE-bpKQ/hqdefault.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-10',
                'order' => 7,
                'status' => 'terbit',
                'is_popular' => false,
                'author' => 'Tim Riset Industri & Energi ISF',
                'summary' => 'Pemetaan nilai tambah hilirisasi nikel, bauksit, dan tantangan transisi teknologi smelter ramah lingkungan.',
                'content' => '',
            ],
            [
                'id' => 8,
                'title' => 'Catatan Hukum: Evaluasi Penerapan KUHP Nasional di Tahun Pertama',
                'imageUrl' => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000002',
                'category' => 'TikTok',
                'publishedAt' => '2026-10-08',
                'order' => 8,
                'status' => 'terbit',
                'is_popular' => false,
                'author' => 'Divisi Hukum & Regulasi ISF',
                'summary' => 'Sorotan implementasi aturan pidana korporasi dan mekanisme penegakan hukum di pengadilan negeri.',
                'content' => '',
            ],
            [
                'id' => 9,
                'title' => 'Wawancara Khusus: Arah Kebijakan Suku Bunga dan Stabilitas Rupiah',
                'imageUrl' => 'https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.youtube.com/watch?v=aBxlmrCPjBA',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-06',
                'order' => 9,
                'status' => 'terbit',
                'is_popular' => false,
                'author' => 'Dewan Pakar Moneter ISF',
                'summary' => 'Tinjauan suku bunga acuan dan ketahanan nilai tukar rupiah di tengah volatilitas pasar global.',
                'content' => '',
            ],
            [
                'id' => 10,
                'title' => 'Sorotan Parlemen: Konsolidasi Pembahasan RUU Prioritas Prolegnas 2026',
                'imageUrl' => 'https://images.unsplash.com/photo-1517048676732-d65bc937f952?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.instagram.com/indonesiastrategyforum/',
                'category' => 'Instagram',
                'publishedAt' => '2026-10-04',
                'order' => 10,
                'status' => 'terbit',
                'is_popular' => false,
                'author' => 'Divisi Riset Legislasi ISF',
                'summary' => 'Pemetaan jadwal legislasi prioritas dan poin krusial pembahasan komisi DPR RI.',
                'content' => '',
            ],
        ];
    }

    private function resolveMediaThumbnailUrl(array $item, int $fallbackIndex = 0): string
    {
        $rawImage = trim((string) ($item['imageUrl'] ?? ''));
        if ($rawImage !== '' && ! preg_match('#^/images/isf/ruu-[^/]+\.jpe?g$#i', $rawImage)) {
            return $rawImage;
        }

        $mediaUrl = trim((string) ($item['mediaUrl'] ?? ''));
        if ($mediaUrl !== '' && preg_match('/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|shorts\/|live\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/', $mediaUrl, $m)) {
            return "https://i.ytimg.com/vi/{$m[1]}/hqdefault.jpg";
        }

        $fallbacks = [
            'https://images.unsplash.com/photo-1517048676732-d65bc937f952?q=80&w=1200&auto=format&fit=crop',
            'https://images.unsplash.com/photo-1526374965328-7f61d4dc18c5?q=80&w=800&auto=format&fit=crop',
            'https://images.unsplash.com/photo-1497435334941-8c899ee9e8e9?q=80&w=800&auto=format&fit=crop',
            'https://images.unsplash.com/photo-1451187580459-43490279c0fa?q=80&w=800&auto=format&fit=crop',
            'https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?q=80&w=800&auto=format&fit=crop',
            'https://images.unsplash.com/photo-1466611653911-95081537e5b7?q=80&w=800&auto=format&fit=crop',
            'https://images.unsplash.com/photo-1524178232363-1fb2b075b655?q=80&w=800&auto=format&fit=crop',
        ];

        return $fallbacks[$fallbackIndex % count($fallbacks)];
    }

    /**
     * Menghasilkan naskah artikel pendamping standar dengan format ala EU Reporter Roundtable.
     */
    private function generateDefaultCompanionArticle(array $item): string
    {
        $title = htmlspecialchars($item['title'] ?? 'Diskusi Meja Bundar');

        return <<<HTML
<div class="space-y-6 text-neutral-800 leading-relaxed font-serif text-[17px]">
    <p class="text-[18px] sm:text-[19px] font-semibold italic text-neutral-900 border-l-4 border-isf-red pl-4 py-1.5 bg-neutral-50/80">
        Menjelang akhir tahun dan di tengah dinamika kebijakan strategis yang berkembang pesat, diskursus kepatuhan dan tata kelola regulasi kembali menjadi sorotan utama. Forum meja bundar (roundtable) ini mempertemukan para regulator, pembuat kebijakan, analis independen, dan pimpinan industri untuk membedah tantangan nyata implementasi di lapangan. Simak pandangan kritis para pakar, akademisi, dan pemangku kebijakan berikut:
    </p>

    <div class="space-y-2 pt-2">
        <p class="font-sans font-bold text-neutral-900 text-base">
            Dr. Hendrik Setiawan — Peneliti Senior Hukum & Tata Kelola Kebijakan
        </p>
        <p>
            "Regulasi yang efektif bermula dari kepastian prinsip hukum yang mendasarinya. Penghindaran atau kompromi berlebihan terhadap transparansi hanya akan menciptakan celah ketidakpastian bagi iklim investasi jangka panjang."
        </p>
    </div>

    <div class="space-y-2 pt-2">
        <p class="font-sans font-bold text-neutral-900 text-base">
            Prof. Diana Kusuma — Pakar Ekonomi Terapan & Hubungan Kelembagaan
        </p>
        <p>
            "Tidak ada pembuat kebijakan yang boleh mengabaikan preseden sejarah dan dampak sistemik regulasi. Sebaliknya, reformasi tata kelola harus menjadi momentum penguatan daya saing dan kepatuhan yang berkeadilan."
        </p>
    </div>

    <blockquote class="my-6 border-l-4 border-isf-red pl-5 py-2.5 italic text-neutral-800 bg-neutral-50/60 font-serif text-[18px]">
        "Kepatuhan regulasi tidak boleh dipandang sekadar beban kepatuhan administratif di hilir, melainkan pilar utama ketahanan strategis dan nilai reputasi institusi di hadapan publik dan pemangku kepentingan internasional."
    </blockquote>

    <div class="space-y-2 pt-2">
        <p class="font-sans font-bold text-neutral-900 text-base">
            Ahmad Fauzi, M.Sc. — Pengamat Regulasi Strategis & Advokasi Industri
        </p>
        <p>
            "Refleksi mendalam terhadap dinamika sektoral membuktikan bahwa dialog terbuka dan kolaborasi lintas sektor adalah satu-satunya jalan untuk memastikan kepatuhan industri serta keberlanjutan roda perekonomian nasional."
        </p>
    </div>

    <p class="pt-4 text-neutral-700">
        Indonesia Strategy Forum memandang pentingnya pembentukan forum dialog berkala antara regulator dan perwakilan industri agar interpretasi klausul aturan tidak menimbulkan multi-tafsir penegakan di lapangan. Liputan lengkap dan tayangan video analisis di atas disajikan sebagai bahan rujukan strategis bagi penyusunan arah kebijakan kelembagaan Anda.
    </p>
</div>
HTML;
    }


    /**
     * Data struktur Full-Layer Sections (Politik, Hukum, Kebijakan, Video) ala EU Reporter.
     */
    private function getBerandaSections(Request $request, array $activeMedia): array
    {
        // 1. Politik
        $politikArticles = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()
            ->whereIn('category', IsfRubrik::categories('politik'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(5)
            ->get();

        $politikLead = null;
        $politikItems = [];

        if ($politikArticles->isNotEmpty()) {
            $first = $politikArticles->shift();
            $politikLead = [
                'id' => (string) $first->id,
                'title' => $first->title,
                // Label = kategori CMS artikel (bukan teks tetap), sama dengan breadcrumb /artikel/{kategori}.
                'kicker' => $first->categoryLabel(),
                'category' => 'Politik',
                'summary' => $first->summary ?: 'Telaah peta koalisi parlemen dan dinamika lobi antar-fraksi terkait prioritas legislasi nasional.',
                'publishedAt' => $first->published_at ? $first->published_at->format('Y-m-d') : date('Y-m-d'),
                'author' => [
                    'name' => $first->author_name ?: 'Tim Riset Politik ISF',
                    'role' => $first->author_role ?: 'Analis Parlemen',
                ],
                'readingMinutes' => $first->reading_minutes ?: 5,
                'imageUrl' => $first->image_url ?: 'https://images.unsplash.com/photo-1541872703-74c5e44368f9?q=80&w=1200&auto=format&fit=crop',
                'to' => $first->publicUrl(),
                'relatedTokoh' => $first->publicRelatedTokohsPayload(),
            ];

            foreach ($politikArticles as $art) {
                $politikItems[] = [
                    'id' => (string) $art->id,
                    'title' => $art->title,
                    'kicker' => $art->categoryLabel(),
                    'publishedAt' => $art->published_at ? $art->published_at->format('Y-m-d') : date('Y-m-d'),
                    'summary' => $art->summary ?: '',
                    'imageUrl' => $art->image_url ?: '',
                    'to' => $art->publicUrl(),
                    'relatedTokoh' => $art->publicRelatedTokohsPayload(),
                ];
            }
        }

        if (!$politikLead) {
            $politikLead = [
                'id' => 'pol-1',
                'title' => 'Konsolidasi Parlemen: Peta Koalisi Pembahasan Agenda Legislasi Prioritas 2026',
                'kicker' => 'ANALISIS POLITIK',
                'category' => 'Politik',
                'summary' => 'Dinamika lobi antar-fraksi di Senayan mengindikasikan pergeseran prioritas regulasi strategis. Simak telaah peta kekuatan koalisi dan implikasinya terhadap stabilitas kebijakan nasional.',
                'publishedAt' => date('Y-m-d'),
                'author' => [
                    'name' => 'Tim Riset Politik ISF',
                    'role' => 'Analis Parlemen & Tata Kelola',
                ],
                'readingMinutes' => 5,
                'imageUrl' => 'https://images.unsplash.com/photo-1541872703-74c5e44368f9?q=80&w=1200&auto=format&fit=crop',
                'to' => '/beranda',
            ];
        }

        if (count($politikItems) < 3) {
            $defaultPolitik = [
                [
                    'id' => 'pol-sub-1',
                    'title' => 'Penyusunan RUU Prioritas Komisi II: Uji Publik & Evaluasi Sistem Pemilu',
                    'kicker' => 'KOMISI II DPR',
                    'publishedAt' => date('Y-m-d', strtotime('-1 day')),
                    'summary' => 'Harmonisasi draf revisi regulasi kepemiluan mulai memasuki tahap dengar pendapat bersama pakar tata negara.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1529107386315-e1a2ed48a620?q=80&w=400&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'pol-sub-2',
                    'title' => 'Dinamika Badan Anggaran: Harmonisasi Alokasi Dana Alokasi Khusus (DAK)',
                    'kicker' => 'BADAN ANGGARAN',
                    'publishedAt' => date('Y-m-d', strtotime('-2 days')),
                    'summary' => 'Pemerintah dan Banggar sepakati formula pengawasan realisasi belanja transfer ke daerah berbasis kinerja.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1450133064473-71024230f91b?q=80&w=400&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'pol-sub-3',
                    'title' => 'Studi Komparatif Tata Kelola Parlemen Regional: Catatan untuk Reformasi Birokrasi',
                    'kicker' => 'KAJIAN REGIONAL',
                    'publishedAt' => date('Y-m-d', strtotime('-3 days')),
                    'summary' => 'Benchmarking efektivitas fungsi pengawasan legislatif di tingkat regional untuk meningkatkan akuntabilitas publik.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1434030216411-0b793f4b4173?q=80&w=400&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
            ];
            foreach ($defaultPolitik as $def) {
                if (count($politikItems) < 3) {
                    $politikItems[] = $def;
                }
            }
        }

        // 2. Hukum (3 kolom, maks. 8 artikel): semua artikel Hukum terbit, urut terbaru,
        // diisi kiri (2) → tengah (1) → kanan (maks. 5). Artikel Top News (hero) tidak boleh di tengah:
        // bila jatuh di slot tengah, ditukar dengan artikel berikutnya.
        $heroId = Article::currentHero()?->id;
        $hukumArticles = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()
            ->whereIn('category', IsfRubrik::categories('hukum'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(8)
            ->get()
            ->values();
        $centerIndex = 2;
        if ($heroId && $hukumArticles->count() > $centerIndex && $hukumArticles[$centerIndex]->id === $heroId) {
            $swapIndex = $hukumArticles->count() > $centerIndex + 1 ? $centerIndex + 1 : $centerIndex - 1;
            $all = $hukumArticles->all();
            [$all[$centerIndex], $all[$swapIndex]] = [$all[$swapIndex], $all[$centerIndex]];
            $hukumArticles = collect($all);
        }

        $hukumItems = [];
        foreach ($hukumArticles as $art) {
            $hukumItems[] = [
                'id' => (string) $art->id,
                'title' => $art->title,
                'kicker' => $art->categoryLabel(),
                'publishedAt' => $art->published_at ? $art->published_at->format('Y-m-d') : date('Y-m-d'),
                'summary' => $art->summary ?: 'Ulasan mendalam aspek yuridis, kepatuhan tata kelola, dan konsekuensi hukum bagi pemangku kepentingan.',
                'imageUrl' => $art->image_url ?: '',
                'to' => $art->publicUrl(),
                'relatedTokoh' => $art->publicRelatedTokohsPayload(),
            ];
        }

        if (count($hukumItems) < 8) {
            $defaultHukum = [
                [
                    'id' => 'huk-1',
                    'title' => 'Pembaruan KUHP Nasional: Standardisasi Penilaian Risiko Pidana Korporasi',
                    'kicker' => 'PIDANA KORPORASI',
                    'publishedAt' => date('Y-m-d'),
                    'summary' => 'Pedoman operasional kepatuhan bagi organ perseroan guna memitigasi risiko delik korporasi pasca berlakunya KUHP baru.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?q=80&w=800&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'huk-2',
                    'title' => 'Yurisprudensi Mahkamah Agung tentang Batasan Tanggung Jawab Direksi',
                    'kicker' => 'YURISPRUDENSI',
                    'publishedAt' => date('Y-m-d', strtotime('-1 day')),
                    'summary' => 'Analisis doktrin Business Judgment Rule dalam putusan perdata mutakhir yang memperkuat perlindungan itikad baik direksi.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1505664194779-8beaceb93744?q=80&w=800&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'huk-3',
                    'title' => 'Pelacakan RUU Perampasan Aset: Harmonisasi Mekanisme Non-Conviction',
                    'kicker' => 'LEGISLASI TRACKER',
                    'publishedAt' => date('Y-m-d', strtotime('-2 days')),
                    'summary' => 'Mekanisme non-conviction based asset forfeiture ditinjau dari prinsip perlindungan hak kepemilikan dan hukum acara peradilan.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1453728013993-6d66e9c9123a?q=80&w=800&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'huk-4',
                    'title' => 'Kepatuhan Regulasi ESG & Audit Lingkungan: Kewajiban Pelaporan Emiten 2026',
                    'kicker' => 'KEPATUHAN TATA KELOLA',
                    'publishedAt' => date('Y-m-d', strtotime('-3 days')),
                    'summary' => 'Regulator pertegas sanksi administratif bagi keterlambatan pengungkapan jejak karbon dan dampak sosial operasional industri.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1497366216548-37526070297c?q=80&w=800&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'huk-5',
                    'title' => 'Evaluasi Reformasi Peradilan Niaga dalam Penyelesaian Sengketa Investasi',
                    'kicker' => 'PERADILAN NIAGA',
                    'publishedAt' => date('Y-m-d', strtotime('-4 days')),
                    'summary' => 'Modernisasi mekanisme eksekusi putusan niaga untuk memperkuat kepastian hukum iklim investasi nasional.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1589391886645-d51941baf7fb?q=80&w=800&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'huk-6',
                    'title' => 'Harmonisasi Sanksi Administratif dan Pidana Sektor Sumber Daya Alam',
                    'kicker' => 'PENEGAKAN HUKUM',
                    'publishedAt' => date('Y-m-d', strtotime('-5 days')),
                    'summary' => 'Sinkronisasi kewenangan penindakan lintas kementerian guna mempercepat pemulihan kerugian negara dan lingkungan.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1479142506502-19b3a3b7ff33?q=80&w=800&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'huk-7',
                    'title' => 'Digitalisasi Berkas Perkara dan Transparansi Akses Putusan Pengadilan',
                    'kicker' => 'PUTUSAN PERADILAN',
                    'publishedAt' => date('Y-m-d', strtotime('-6 days')),
                    'summary' => 'Standarisasi keterbukaan dokumen peradilan mendorong akuntabilitas hakim dan kemudahan riset praktisi hukum.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1521587760476-6c12a4b040da?q=80&w=800&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'huk-8',
                    'title' => 'Kepatuhan Perlindungan Data Pribadi bagi Penyelenggara Sistem Elektronik',
                    'kicker' => 'REGULASI DIGITAL',
                    'publishedAt' => date('Y-m-d', strtotime('-7 days')),
                    'summary' => 'Tantangan kesiapan tata kelola keamanan siber serta penunjukan pejabat pelindung data menjelang penerapan penuh aturan UU PDP.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1563986768494-4dee2763ff3f?q=80&w=800&auto=format&fit=crop',
                    'to' => '/beranda',
                ],
            ];
            foreach ($defaultHukum as $def) {
                if (count($hukumItems) < 8) {
                    $hukumItems[] = $def;
                }
            }
        }

        // 3. Kebijakan (4 Cards Layout)
        $kebijakanArticles = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs()
            ->whereIn('category', IsfRubrik::categories('kebijakan'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(4)
            ->get()
            ->values();

        $kebijakanItems = [];
        foreach ($kebijakanArticles as $art) {
            $kebijakanItems[] = [
                'id' => (string) $art->id,
                'title' => $art->title,
                'kicker' => $art->categoryLabel() ?: 'KEBIJAKAN',
                'category' => 'Kebijakan',
                'summary' => $art->summary ?: '',
                'imageUrl' => $art->image_url ?: '',
                'publishedAt' => $art->published_at ? $art->published_at->format('Y-m-d') : date('Y-m-d'),
                'author' => trim(($art->author_name ?: 'Tim Riset Kebijakan ISF') . ($art->author_role ? ', ' . $art->author_role : '')),
                'to' => $art->publicUrl(),
                'relatedTokoh' => $art->publicRelatedTokohsPayload(),
            ];
        }

        if (count($kebijakanItems) < 4) {
            $defaultKebijakan = [
                [
                    'id' => 'kbj-1',
                    'title' => 'Kebijakan Fiskal Hijau: Skema Insentif Pajak & Transisi Energi Bersih 2026',
                    'kicker' => 'ANALISIS FISKAL',
                    'category' => 'Kebijakan',
                    'summary' => 'Pemerintah mematangkan peta jalan insentif perpajakan bagi industri pelopor energi baru terbarukan sembari mempersiapkan pemberlakuan tarif pajak karbon secara bertahap.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1473341304170-971dccb5ac1e?q=80&w=600&auto=format&fit=crop',
                    'publishedAt' => date('Y-m-d'),
                    'author' => 'Dr. Hendra Wijaya, Dewan Pakar Fiskal ISF',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'kbj-2',
                    'title' => 'Pemetaan Dampak Regulasi Moneter & Suku Bunga Sektoral',
                    'kicker' => 'DAMPAK REGULASI',
                    'category' => 'Kebijakan',
                    'summary' => 'Likuiditas Perbankan, Sektor Riil & Manufaktur, serta iklim investasi menghadapi tren penyesuaian suku bunga acuan.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?q=80&w=600&auto=format&fit=crop',
                    'publishedAt' => date('Y-m-d', strtotime('-1 day')),
                    'author' => 'Tim Riset Kebijakan ISF',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'kbj-3',
                    'title' => 'Rekomendasi Kebijakan: Akselerasi Deregulasi Perizinan Berbasis Risiko',
                    'kicker' => 'POLICY BRIEF',
                    'category' => 'Kebijakan',
                    'summary' => 'Kepastian regulasi dan simplifikasi birokrasi digital adalah pilar fundamental untuk mendongkrak daya saing investasi Indonesia.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1451187580459-43490279c0fa?q=80&w=600&auto=format&fit=crop',
                    'publishedAt' => date('Y-m-d', strtotime('-2 days')),
                    'author' => 'Prof. Siti Rahmawati, Ketua Tim Kajian Deregulasi ISF',
                    'to' => '/beranda',
                ],
                [
                    'id' => 'kbj-4',
                    'title' => 'Harmonisasi Belanja Pusat & Transfer Daerah: Penguatan Fiskal 2026',
                    'kicker' => 'KEBIJAKAN FISKAL',
                    'category' => 'Kebijakan',
                    'summary' => 'Pemerintah mempercepat konsolidasi transfer ke daerah guna menjaga sinkronisasi target pembangunan nasional dan stabilitas moneter.',
                    'imageUrl' => 'https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?q=80&w=600&auto=format&fit=crop',
                    'publishedAt' => date('Y-m-d', strtotime('-3 days')),
                    'author' => 'Analis Kebijakan Publik, Dewan Riset ISF',
                    'to' => '/beranda',
                ],
            ];
            foreach ($defaultKebijakan as $def) {
                if (count($kebijakanItems) < 4) {
                    $kebijakanItems[] = $def;
                }
            }
        }

        $kebijakanLead = [
            'id' => 'kbj-lead-1',
            'title' => 'Kebijakan Fiskal Hijau: Skema Insentif Pajak & Transisi Energi Bersih 2026',
            'kicker' => 'ANALISIS FISKAL',
            'category' => 'Kebijakan',
            'summary' => 'Pemerintah mematangkan peta jalan insentif perpajakan bagi industri pelopor energi baru terbarukan sembari mempersiapkan pemberlakuan tarif pajak karbon secara bertahap.',
            'imageUrl' => 'https://images.unsplash.com/photo-1473341304170-971dccb5ac1e?q=80&w=1000&auto=format&fit=crop',
            'publishedAt' => date('Y-m-d'),
            'author' => 'Dr. Hendra Wijaya, Dewan Pakar Fiskal ISF',
            'to' => '/beranda',
        ];

        $kebijakanImpact = [
            'title' => 'Pemetaan Dampak Regulasi Moneter & Suku Bunga Sektoral',
            'kicker' => 'DAMPAK REGULASI',
            'publishedAt' => date('Y-m-d', strtotime('-1 day')),
            'keyPoints' => [
                'Likuiditas Perbankan: Ketahanan rasio kecukupan modal menghadapi volatilitas pasar global.',
                'Sektor Riil & Manufaktur: Efisiensi beban pinjaman modal kerja industri berorientasi ekspor.',
                'Iklim Investasi Domestik: Dampak stabilisasi nilai tukar terhadap arus penanaman modal asing.',
            ],
            'to' => '/beranda',
        ];

        $kebijakanBrief = [
            'title' => 'Rekomendasi Kebijakan: Akselerasi Deregulasi Perizinan Berbasis Risiko',
            'kicker' => 'POLICY BRIEF',
            'publishedAt' => date('Y-m-d', strtotime('-2 days')),
            'author' => 'Prof. Siti Rahmawati',
            'authorRole' => 'Ketua Tim Kajian Deregulasi ISF',
            'quote' => 'Kepastian regulasi dan simplifikasi birokrasi digital adalah pilar fundamental untuk mendongkrak daya saing investasi Indonesia.',
            'to' => '/beranda',
        ];

        if ($lead = $kebijakanArticles->get(0)) {
            $kebijakanLead = [
                'id' => (string) $lead->id,
                'title' => $lead->title,
                'kicker' => $lead->categoryLabel(),
                'category' => 'Kebijakan',
                // Tanpa ringkasan → kosong (jangan campur teks contoh dengan judul artikel asli).
                'summary' => $lead->summary ?: '',
                'imageUrl' => $lead->image_url ?: $kebijakanLead['imageUrl'],
                'publishedAt' => $lead->published_at ? $lead->published_at->format('Y-m-d') : date('Y-m-d'),
                'author' => trim(($lead->author_name ?: 'Tim Riset Kebijakan ISF') . ($lead->author_role ? ', ' . $lead->author_role : '')),
                'to' => $lead->publicUrl(),
            ];
        }

        if ($impact = $kebijakanArticles->get(1)) {
            // Poin = klaim Fact Block artikel (maks. 3); tanpa Fact Block → ringkasan sebagai satu poin.
            $points = collect($impact->fact_blocks ?? [])
                ->pluck('claim')
                ->filter(fn ($claim) => is_string($claim) && trim($claim) !== '')
                ->take(3)
                ->values()
                ->all();
            if (empty($points) && $impact->summary) {
                $points = [$impact->summary];
            }

            $kebijakanImpact = [
                'id' => (string) $impact->id,
                'title' => $impact->title,
                'kicker' => $impact->categoryLabel(),
                'publishedAt' => $impact->published_at ? $impact->published_at->format('Y-m-d') : date('Y-m-d'),
                'keyPoints' => $points,
                'imageUrl' => $impact->image_url ?: '',
                'to' => $impact->publicUrl(),
            ];
        }

        if ($brief = $kebijakanArticles->get(2)) {
            $kebijakanBrief = [
                'id' => (string) $brief->id,
                'title' => $brief->title,
                'kicker' => $brief->categoryLabel(),
                'publishedAt' => $brief->published_at ? $brief->published_at->format('Y-m-d') : date('Y-m-d'),
                'author' => $brief->author_name ?: 'Tim Riset Kebijakan ISF',
                'authorRole' => $brief->author_role ?: '',
                // Artikel belum punya field kutipan: ringkasan dipakai sebagai kutipan Policy Brief.
                'quote' => $brief->summary ?: '',
                'imageUrl' => $brief->image_url ?: '',
                'to' => $brief->publicUrl(),
            ];
        }

        // 4. Video (Multimedia Hub)
        $videoFeatured = null;
        $videoPlaylist = [];

        if (!empty($activeMedia)) {
            $firstMedia = $activeMedia[0];
            $videoFeatured = [
                'id' => $firstMedia['id'] ?? 1,
                'title' => $firstMedia['title'] ?? 'Diskusi Panel: Transformasi Digital dan Kepatuhan Regulasi',
                'summary' => $firstMedia['summary'] ?? 'Kajian mendalam pakar regulator dan praktisi terkait kepatuhan tata kelola digital.',
                // Gunakan kategori platform dari CMS Media Sorotan.
                'category' => ! empty($firstMedia['category']) ? $firstMedia['category'] : 'YouTube',
                'duration' => ! empty($firstMedia['duration']) ? $firstMedia['duration'] : '18:45',
                'author' => $firstMedia['author'] ?? 'Dewan Pakar ISF',
                'publishedAt' => $firstMedia['publishedAt'] ?? date('Y-m-d'),
                'mediaUrl' => $firstMedia['mediaUrl'] ?? '',
                'imageUrl' => $this->resolveMediaThumbnailUrl($firstMedia, 0),
                'to' => '/media/' . ($firstMedia['id'] ?? 1),
            ];

            $otherMedia = array_slice($activeMedia, 1, 6);
            foreach ($otherMedia as $idx => $m) {
                $videoPlaylist[] = [
                    'id' => $m['id'] ?? ($idx + 2),
                    'title' => $m['title'] ?? 'Sorotan Kilat Media Analisis',
                    // Gunakan kategori platform dari CMS Media Sorotan.
                    'category' => ! empty($m['category']) ? $m['category'] : 'YouTube',
                    'duration' => ! empty($m['duration']) ? $m['duration'] : ($idx === 0 ? '08:20' : ($idx === 1 ? '12:15' : '05:40')),
                    'author' => $m['author'] ?? 'Redaksi ISF',
                    'publishedAt' => $m['publishedAt'] ?? date('Y-m-d'),
                    'imageUrl' => $this->resolveMediaThumbnailUrl($m, $idx + 1),
                    'to' => '/media/' . ($m['id'] ?? ($idx + 2)),
                ];
            }
        }

        if (!$videoFeatured) {
            $videoFeatured = [
                'id' => 1,
                'title' => 'Diskusi Panel: Transformasi Digital dan Kepatuhan Regulasi Perbankan',
                'summary' => 'Kajian mendalam regulator dan praktisi perbankan terkait kepatuhan tata kelola AI, perlindungan privasi data nasabah, dan kesiapan sistem pembayaran nasional.',
                'category' => 'Diskusi Strategis',
                'duration' => '18:45',
                'author' => 'Dewan Pakar Ekonomi & Regulasi ISF',
                'publishedAt' => date('Y-m-d'),
                'mediaUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'imageUrl' => 'https://images.unsplash.com/photo-1517048676732-d65bc937f952?q=80&w=1200&auto=format&fit=crop',
                'to' => '/media/1',
            ];
        }

        if (empty($videoPlaylist)) {
            $videoPlaylist = [
                [
                    'id' => 2,
                    'title' => 'Sorotan Kilat: Implikasi Regulasi Transisi Energi Terbarukan bagi Industri',
                    'category' => 'Video Analisis',
                    'duration' => '08:20',
                    'author' => 'Divisi Riset ISF',
                    'publishedAt' => date('Y-m-d', strtotime('-2 days')),
                    'imageUrl' => 'https://images.unsplash.com/photo-1497435334941-8c899ee9e8e9?q=80&w=600&auto=format&fit=crop',
                    'to' => '/media/2',
                ],
                [
                    'id' => 3,
                    'title' => 'Kupas Tuntas: RUU Perampasan Aset dan Efek Jeranya bagi Koruptor',
                    'category' => 'Wawancara Eksklusif',
                    'duration' => '14:10',
                    'author' => 'Dewan Pakar Hukum ISF',
                    'publishedAt' => date('Y-m-d', strtotime('-4 days')),
                    'imageUrl' => 'https://images.unsplash.com/photo-1451187580459-43490279c0fa?q=80&w=600&auto=format&fit=crop',
                    'to' => '/media/3',
                ],
                [
                    'id' => 4,
                    'title' => 'Briefing Redaksi: Tinjauan Ketahanan Moneter & Kebijakan Likuiditas',
                    'category' => 'Editorial Briefing',
                    'duration' => '06:45',
                    'author' => 'Redaksi ISF',
                    'publishedAt' => date('Y-m-d', strtotime('-5 days')),
                    'imageUrl' => 'https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?q=80&w=600&auto=format&fit=crop',
                    'to' => '/media/4',
                ],
            ];
        }

        return [
            'politik' => [
                'title' => IsfRubrik::label('politik'),
                'to' => IsfRubrik::rubrikPath('politik'),
                'lead' => $politikLead,
                'items' => $politikItems,
            ],
            'hukum' => [
                'title' => IsfRubrik::label('hukum'),
                'to' => IsfRubrik::rubrikPath('hukum'),
                'items' => $hukumItems,
            ],
            'kebijakan' => [
                'title' => IsfRubrik::label('kebijakan'),
                'to' => IsfRubrik::rubrikPath('kebijakan'),
                'items' => $kebijakanItems,
                'lead' => $kebijakanLead,
                'impact' => $kebijakanImpact,
                'brief' => $kebijakanBrief,
            ],
            'video' => [
                'featured' => $videoFeatured,
                'playlist' => $videoPlaylist,
            ],
        ];
    }

    public function survei(Request $request): JsonResponse
    {
        $kategori = strtolower(trim((string) ($request->query('kategori') ?? '')));
        $topic = $request->query('isu') ?? $request->query('topic');
        $region = $request->query('wilayah') ?? $request->query('region');
        $q = $request->query('q');
        $page = max(1, (int) $request->query('page', 1));
        $limit = max(1, min(50, (int) $request->query('limit', 9)));

        $query = Survey::terbit();

        if ($kategori !== '' && ! in_array($kategori, ['semua', 'sosok'], true)) {
            $resolved = IsfRubrik::resolve($kategori) ?? $kategori;
            if ($resolved === 'politik') {
                $query->where('topic', 'politik');
            } elseif ($resolved === 'hukum') {
                $query->where('topic', 'hukum');
            } elseif ($resolved === 'kebijakan') {
                $query->whereIn('topic', ['ekonomi', 'sosial']);
            } elseif ($resolved === 'opini') {
                $query->where(function ($sub) {
                    $sub->where('is_closed', true)
                        ->orWhere('mode_survei', 'research_archive');
                });
            } else {
                $query->where('topic', $kategori);
            }
        }

        if ($topic && $topic !== 'semua') {
            $query->where('topic', strtolower($topic));
        }

        if ($region && $region !== 'semua') {
            $query->where('region', strtolower($region));
        }

        if ($q && trim($q) !== '') {
            $term = '%' . $this->escapeLike((string) $q) . '%';
            $query->where(function ($sub) use ($term) {
                $sub->where('title', 'like', $term)
                    ->orWhere('institution', 'like', $term)
                    ->orWhere('summary', 'like', $term)
                    ->orWhere('headline_stat_label', 'like', $term);
            });
        }

        $user = $request->user();
        $statusFilter = strtolower(trim((string) ($request->query('status') ?? 'semua')));
        $completedSurveyIds = $user
            ? \App\Models\Isf\SurveyResponse::where('user_id', $user->id)
                ->where('status', 'completed')
                ->pluck('survey_id')
                ->all()
            : [];

        // Survei yang sudah diselesaikan member dipindah ke tab "Selesai" di widget Status Pengisian Anda,
        // sehingga tidak ditampilkan lagi di katalog utama Data Survei.
        if (! empty($completedSurveyIds) && $statusFilter !== 'selesai') {
            $query->whereNotIn('id', $completedSurveyIds);
        }

        // Survei terbaru otomatis menjadi sorotan utama (tanpa flag featured manual)
        $featuredSurvey = Survey::terbit()
            ->where(fn ($q) => $q->where('is_closed', false)->orWhereNull('is_closed'))
            ->when(! empty($completedSurveyIds), fn ($q) => $q->whereNotIn('id', $completedSurveyIds))
            ->orderBy('release_date', 'desc')
            ->orderByDesc('id')
            ->first();

        $total = (clone $query)->count();
        $surveys = $query->orderBy('is_closed', 'asc')
            ->orderBy('release_date', 'desc')
            ->orderBy('id', 'desc')
            ->forPage($page, $limit)
            ->get();

        // Status partisipasi member jika user login
        $allSurveyIds = $surveys->pluck('id')->all();
        if ($featuredSurvey) {
            $allSurveyIds[] = $featuredSurvey->id;
        }

        $responsesByUser = $user
            ? \App\Models\Isf\SurveyResponse::where('user_id', $user->id)
                ->whereIn('survey_id', array_unique($allSurveyIds))
                ->get()
                ->keyBy('survey_id')
            : collect();

        $decorateSurvey = static function (Survey $item) use ($responsesByUser): Survey {
            $isPoll = $item->isMemberPollMode() || (bool) $item->is_member_active;
            if ($isPoll) {
                $resp = $responsesByUser->get($item->id);
                $item->member_status = $resp ? ($resp->status === 'completed' ? 'selesai' : 'draft') : 'belum_diisi';
            } else {
                $item->member_status = null;
            }
            $canView = $item->canViewResults();
            $item->setAttribute('can_view_results', $canView);
            if (! $canView) {
                $item->setAttribute('headline_stat_value', null);
                $item->setAttribute('headline_stat_label', null);
                $item->setAttribute('headline_stat_comparison', null);
                $item->setAttribute('sample_size', null);
                $item->setAttribute('margin_of_error', null);
                $item->setAttribute('confidence_level', null);
            }
            return $item;
        };

        if ($featuredSurvey) {
            $decorateSurvey($featuredSurvey);
        }

        foreach ($surveys as $s) {
            $decorateSurvey($s);
        }

        $lastPage = max(1, (int) ceil($total / $limit));

        $surveiTitle = IsfRubrik::label('survei');
        $surveiCategories = $this->buildSurveiCategories();

        return response()->json([
            'rubrik' => [
                'key' => 'survei',
                'title' => $surveiTitle,
                'label' => $surveiTitle,
                'description' => 'Dashboard rilis survei opini publik, metodologi riset terpercaya, agregasi persepsi nasional, dan visualisasi data interaktif.',
                'categories' => $surveiCategories,
                'topics' => [
                    ['slug' => 'semua', 'name' => 'Semua Isu'],
                    ['slug' => 'politik', 'name' => 'Politik'],
                    ['slug' => 'ekonomi', 'name' => 'Ekonomi'],
                    ['slug' => 'sosial', 'name' => 'Sosial'],
                    ['slug' => 'hukum', 'name' => 'Hukum'],
                ],
                'regions' => [
                    ['slug' => 'semua', 'name' => 'Semua Wilayah'],
                    ['slug' => 'nasional', 'name' => 'Nasional'],
                    ['slug' => 'jawa', 'name' => 'Pulau Jawa'],
                    ['slug' => 'sumatera', 'name' => 'Sumatera'],
                    ['slug' => 'kalimantan', 'name' => 'Kalimantan'],
                    ['slug' => 'sulawesi', 'name' => 'Sulawesi'],
                    ['slug' => 'bali_nusra', 'name' => 'Bali & Nusa Tenggara'],
                    ['slug' => 'maluku_papua', 'name' => 'Maluku & Papua'],
                ],
                'activeCategory' => $kategori !== '' ? $kategori : 'sosok',
                'activeTopic' => $topic ?: 'semua',
                'activeRegion' => $region ?: 'semua',
            ],
            'featuredSurvey' => $featuredSurvey,
            'surveys' => $surveys,
            'meta' => [
                'currentPage' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
                'perPage' => $limit,
            ],
        ]);
    }

    /**
     * Daftar CTA kategori halaman /survei:
     * "Sosok" di paling kiri, diikuti seluruh kategori artikel aktif di landing page.
     *
     * @return array<int, array{slug: string, name: string, type: string}>
     */
    private function buildSurveiCategories(): array
    {
        $categories = [
            ['slug' => 'sosok', 'name' => 'Sosok', 'type' => 'sosok'],
        ];

        $landingVisibility = AclController::landingContentVisibility();
        $parents = Category::query()
            ->terbit()
            ->whereNull('parent_id')
            ->orderBy('order', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'name', 'slug', 'rubrik_key', 'show_in_menu']);

        $seen = [];
        foreach ($parents as $cat) {
            $slug = strtolower(trim((string) $cat->slug));
            if ($slug === '' || $slug === 'survei' || $slug === 'sosok') {
                continue;
            }
            if (! $cat->show_in_menu || ($landingVisibility["kategori_{$cat->id}"] ?? true) === false) {
                continue;
            }
            $canonical = $cat->rubrik_key ?: $slug;
            if (isset($seen[$canonical])) {
                continue;
            }
            $seen[$canonical] = true;
            $categories[] = [
                'slug' => $canonical,
                'name' => $cat->name,
                'type' => 'artikel',
            ];
        }

        if (empty($seen)) {
            foreach (['politik', 'hukum', 'kebijakan', 'opini'] as $key) {
                $categories[] = [
                    'slug' => $key,
                    'name' => IsfRubrik::label($key),
                    'type' => 'artikel',
                ];
            }
        }

        return $categories;
    }

    public function surveiDetail(string $slug): JsonResponse
    {
        $survey = Survey::terbit()->where('slug', $slug)->first();
        if (! $survey) {
            return response()->json(['message' => 'Laporan survei tidak ditemukan.'], 404);
        }

        $relatedSurveys = Survey::terbit()
            ->where('id', '!=', $survey->id)
            ->where(function ($q) use ($survey) {
                $q->where('topic', $survey->topic)
                  ->orWhere('region', $survey->region);
            })
            ->orderBy('release_date', 'desc')
            ->limit(3)
            ->get();

        if ($relatedSurveys->isEmpty()) {
            $relatedSurveys = Survey::terbit()
                ->where('id', '!=', $survey->id)
                ->orderBy('release_date', 'desc')
                ->limit(3)
                ->get();
        }

        $user = request()->user();
        $userResponse = null;
        $isCompleted = false;
        $isDraft = false;

        if ($user && ($survey->is_member_active || $survey->isMemberPollMode())) {
            $userResponse = \App\Models\Isf\SurveyResponse::where('survey_id', $survey->id)
                ->where('user_id', $user->id)
                ->first();
            $isCompleted = $userResponse?->status === 'completed';
            $isDraft = $userResponse?->status === 'draft';
        }

        $totalMemberRespondents = \App\Models\Isf\SurveyResponse::where('survey_id', $survey->id)
            ->where('status', 'completed')
            ->count();

        $canViewResults = $survey->canViewResults();
        $survey->setAttribute('can_view_results', $canViewResults);

        if ($canViewResults) {
            $survey->setAttribute('chart_data', $survey->resolvedChartData());
        } else {
            $survey->setAttribute('chart_data', ['segments' => []]);
            $survey->setAttribute('headline_stat_value', null);
            $survey->setAttribute('headline_stat_label', null);
            $survey->setAttribute('headline_stat_comparison', null);
            $survey->setAttribute('sample_size', null);
            $survey->setAttribute('margin_of_error', null);
            $survey->setAttribute('confidence_level', null);
        }

        return response()->json([
            'survey' => $survey,
            'relatedSurveys' => $relatedSurveys,
            'can_view_results' => $canViewResults,
            'is_closed' => (bool) $survey->is_closed,
            'user_response' => $userResponse ? [
                'id' => $userResponse->id,
                'status' => $userResponse->status,
                'answers' => $userResponse->answers ?? (object)[],
                'demographics' => $userResponse->demographics ?? [
                    'age' => '',
                    'domicile' => '',
                    'profession' => '',
                ],
                'current_step' => $userResponse->current_step ?? 1,
                'completed_at' => $userResponse->completed_at?->format('d M Y H:i'),
            ] : null,
            'is_completed' => $isCompleted,
            'is_draft' => $isDraft,
            'stats' => [
                'total_member_respondents' => $totalMemberRespondents,
            ],
        ]);
    }

    /**
     * Terapkan filter tanggal publikasi & kata kunci pencarian pada query artikel rubrik.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     */
    private function applyArticleDateAndSearchFilters($query, ?string $date, ?string $search): void
    {
        if ($date) {
            $query->whereDate('published_at', $date);
        }

        if ($search) {
            $escaped = $this->escapeLike($search);
            $query->where(function ($q) use ($escaped) {
                $q->where('title', 'like', "%{$escaped}%")
                    ->orWhere('summary', 'like', "%{$escaped}%")
                    ->orWhere('author_name', 'like', "%{$escaped}%");
            });
        }
    }

    /**
     * Daftar ringkas Survei Sosok Politik terbuka untuk discovery strip di bagian bawah halaman Politik & Sosok.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sosokSurveyDiscovery(int $limit = 4): array
    {
        if (! Schema::hasTable('isf_tokoh_surveys')) {
            return [];
        }

        \App\Models\Isf\TokohSurvey::ensureDefaultRecords();
        \App\Models\Isf\TokohSurvey::syncFromTokohs();

        $items = \App\Models\Isf\TokohSurvey::query()
            ->where('survey_status', 'open')
            ->with(['tokoh:id,slug,name,position,role_category,photo_url,photo_focal,status', 'votes'])
            ->withCount('votes')
            ->orderByDesc('votes_count')
            ->orderBy('order')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $roleCategoryMap = $this->lembagaLabelMap();

        return $items->map(function (\App\Models\Isf\TokohSurvey $item) use ($roleCategoryMap) {
            $member = $item->computedMemberBreakdown();
            $tokohSlug = $item->tokoh?->slug ?: $item->slug;
            $avg100 = $member['average'] !== null ? round($member['average'] * 10, 1) : null;
            $roleCategory = $item->tokoh?->role_category ?: 'tokoh';
            $categoryLabel = $roleCategoryMap[$roleCategory]
                ?? (Tokoh::ROLE_CATEGORIES[$roleCategory] ?? ucwords(str_replace('-', ' ', (string) $roleCategory)));

            return [
                'id' => $item->id,
                'slug' => $item->slug,
                'tokoh_slug' => $tokohSlug,
                'name' => $item->tokoh?->name ?: $item->name,
                'category_label' => $categoryLabel,
                'role_label' => $item->tokoh?->position ?: $item->role_label,
                'photo_url' => $item->tokoh?->photo_url,
                'photo_focal' => $item->tokoh?->photo_focal,
                'photo_focal_x' => $item->tokoh?->photo_focal_x,
                'photo_focal_y' => $item->tokoh?->photo_focal_y,
                'period_label' => $item->period_label,
                'member_count' => (int) ($member['count'] ?? 0),
                'member_average_100' => $avg100,
                'tokoh_url' => '/sosok/' . $tokohSlug,
                'survey_url' => '/survei?kategori=sosok&sosok=' . urlencode($item->slug),
            ];
        })->values()->all();
    }

    /**
     * Kanalisasi 4 pilar ISF untuk survei aktif (tanpa field ganda di CMS).
     *
     * @return array<int, array<string, mixed>>
     */
    private function channelSurveys(string $channel, $user = null): array
    {
        $items = Survey::query()
            ->terbit()
            ->forChannel($channel)
            ->where(fn ($q) => $q->where('is_closed', false)->orWhereNull('is_closed'))
            ->orderByDesc('release_date')
            ->orderByDesc('id')
            ->limit(4)
            ->get();

        if ($items->isEmpty()) {
            return [];
        }

        $responsesByUser = $user
            ? \App\Models\Isf\SurveyResponse::where('user_id', $user->id)
                ->whereIn('survey_id', $items->pluck('id'))
                ->get()
                ->keyBy('survey_id')
            : collect();

        return $items->map(function (Survey $s) use ($responsesByUser) {
            $resp = $responsesByUser->get($s->id);
            $memberStatus = $resp
                ? ($resp->status === 'completed' ? 'selesai' : 'draft')
                : 'belum_diisi';

            return [
                'id' => $s->id,
                'title' => $s->title,
                'slug' => $s->slug,
                'topic' => $s->topic,
                'topic_label' => $s->topicShortLabel(),
                'channel_key' => $s->channelKey(),
                'channel_label' => $s->channelLabel(),
                'region' => $s->region,
                'region_label' => $s->regionLabel(),
                'estimated_minutes' => $s->estimated_minutes ?: 5,
                'is_closed' => (bool) $s->is_closed,
                'member_status' => $memberStatus,
                'to' => '/survei/' . $s->slug . ($memberStatus === 'selesai' ? '/selesai' : ''),
            ];
        })->values()->all();
    }

    /**
     * Unduh laporan PDF survei. Mendukung file lokal di storage/public, redirect tautan eksternal,
     * serta fallback PDF ringkasan otomatis jika path dummy seeded belum memiliki berkas fisik.
     */
    public function surveiPdf(string $slug): \Symfony\Component\HttpFoundation\Response
    {
        $survey = Survey::terbit()->where('slug', $slug)->first();
        if (! $survey || empty($survey->pdf_path)) {
            abort(404, 'Dokumen laporan survei tidak tersedia.');
        }

        $pdfPath = trim((string) $survey->pdf_path);
        if (preg_match('/^https?:\/\//i', $pdfPath)) {
            return redirect()->away($pdfPath);
        }

        $relative = ltrim(preg_replace('/^\/?storage\//i', '', $pdfPath), '/');
        $candidates = [
            \Illuminate\Support\Facades\Storage::disk('public')->path($relative),
            public_path(ltrim($pdfPath, '/')),
        ];

        foreach ($candidates as $filePath) {
            if ($filePath && is_file($filePath) && is_readable($filePath)) {
                return response()->download($filePath, basename($filePath), [
                    'Content-Type' => 'application/pdf',
                ]);
            }
        }

        $filename = ($survey->slug ?: 'laporan-survei') . '.pdf';
        $pdfBinary = $this->buildSimpleSurveyPdf($survey);

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Content-Length' => (string) strlen($pdfBinary),
        ]);
    }

    private function buildSimpleSurveyPdf(Survey $survey): string
    {
        $sanitize = static function (?string $text): string {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $text);
            $clean = preg_replace('/[^\x20-\x7E]/', ' ', $ascii !== false ? $ascii : (string) $text);
            $clean = trim((string) preg_replace('/\s+/', ' ', (string) $clean));
            return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
        };

        $lines = [
            'INDONESIA STRATEGY FORUM - LAPORAN SURVEI OPINI PUBLIK',
            str_repeat('-', 70),
            'Judul: ' . $sanitize($survey->title),
            'Lembaga: ' . $sanitize($survey->institution ?: 'ISF Riset'),
            'Periode Lapangan: ' . $sanitize($survey->survey_period ?: '-'),
            'Responden / Sampel: ' . number_format((int) ($survey->sample_size ?: 0), 0, ',', '.'),
            'Margin of Error: ' . $sanitize($survey->margin_of_error ?: '-'),
            '',
            'Ringkasan Hasil:',
        ];

        $summaryLines = explode("\n", wordwrap($sanitize($survey->summary ?: $survey->editorial_intro ?: 'Laporan ringkas survei opini publik ISF.'), 85, "\n"));
        foreach (array_slice($summaryLines, 0, 12) as $sl) {
            $lines[] = $sl;
        }

        if ($survey->expert_analysis) {
            $lines[] = '';
            $lines[] = 'Analisis Pakar:';
            $analysisLines = explode("\n", wordwrap($sanitize($survey->expert_analysis), 85, "\n"));
            foreach (array_slice($analysisLines, 0, 10) as $al) {
                $lines[] = $al;
            }
        }

        $stream = "BT\n/F1 11 Tf\n50 770 Td\n15 TL\n";
        foreach ($lines as $idx => $line) {
            $stream .= ($idx === 0 ? '' : "T*\n") . '(' . $line . ") Tj\n";
        }
        $stream .= "ET\n";

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n",
            "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}endstream\nendobj\n",
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    /**
     * Peta label kategori lembaga [slug => nama] dari database (fallback Tokoh::ROLE_CATEGORIES).
     *
     * @return array<string, string>
     */
    /**
     * Pilih & acak urutan kartu Direktori Sosok di Beranda berdasarkan kategori sosok secara acak.
     *
     * @param  array<int, array<string, mixed>>  $pool
     * @return array<int, array<string, mixed>>
     */
    private function randomizeDirektoriSosokItems(array $pool, int $limit = 12): array
    {
        if (count($pool) <= 1) {
            return array_slice($pool, 0, $limit);
        }

        $buckets = [];
        foreach ($pool as $item) {
            $category = (string) ($item['role_category'] ?? 'umum');
            $buckets[$category][] = $item;
        }

        $categoryKeys = array_keys($buckets);
        shuffle($categoryKeys);
        foreach ($categoryKeys as $key) {
            shuffle($buckets[$key]);
        }

        $selected = [];
        while (count($selected) < $limit) {
            $pickedInPass = false;
            foreach ($categoryKeys as $key) {
                if (!empty($buckets[$key])) {
                    $selected[] = array_shift($buckets[$key]);
                    $pickedInPass = true;
                    if (count($selected) >= $limit) {
                        break 2;
                    }
                }
            }
            if (!$pickedInPass) {
                break;
            }
        }

        return $selected;
    }

    private function lembagaLabelMap(): array
    {
        $map = Tokoh::ROLE_CATEGORIES;
        if (Schema::hasTable('isf_kategori_lembagas')) {
            $dbLabels = DB::table('isf_kategori_lembagas')
                ->whereNotNull('slug')
                ->pluck('nama', 'slug')
                ->all();
            foreach ($dbLabels as $slug => $label) {
                $key = strtolower(trim((string) $slug));
                if ($key !== '' && trim((string) $label) !== '') {
                    $map[$key] = (string) $label;
                }
            }
        }

        return $map;
    }

    /**
     * Map model Tokoh ke kartu representasi Sosok publik.
     */
    private function sosokCardMapper(): \Closure
    {
        $labelMap = $this->lembagaLabelMap();

        return function (Tokoh $t) use ($labelMap) {
            $categories = array_slice($t->resolvedRoleCategories(), 0, 2);
            $labels = array_slice($t->roleCategoryLabels($labelMap), 0, 2);
            $primaryCategory = $categories[0] ?? 'legislatif-politisi';
            $primaryLabel = $labels[0] ?? ($labelMap[$primaryCategory] ?? ucfirst($primaryCategory));

            return [
                'id' => $t->id,
                'slug' => $t->slug,
                'name' => $t->name,
                'position' => $t->position,
                'role_category' => $primaryCategory,
                'role_category_label' => $primaryLabel,
                'role_categories' => $categories,
                'role_category_labels' => $labels,
                'issues' => $t->issues ?? [],
                'summary_analysis' => $t->summary_analysis ?? $t->teaser ?? '',
                'bio' => $t->bio ?? $t->teaser ?? '',
                'photo_url' => $t->photo_url,
                'photo_focal' => $t->photo_focal,
                'photo_alt' => $t->photo_alt ?: "Foto profil {$t->name}",
                'influence_score' => $t->influence_score ?? $t->skor_value ?? 75,
                'skor_value' => $t->skor_value ?? 75,
                'rating_average' => $t->rating_average !== null ? round((float) $t->rating_average, 1) : null,
                'rating_count' => (int) ($t->rating_count ?? 0),
                'to' => "/sosok/{$t->slug}",
            ];
        };
    }

    /**
     * GET /api/isf/sosok
     *
     * Halaman Indeks & Subkategori Rubrik Sosok (/sosok dan /sosok/[kategori]):
     * - Hero: Tokoh Paling Berpengaruh Minggu Ini
     * - Filter: Kategori (eksekutif, legislatif, dll.), Isu, dan Alfabet A-Z
     * - Grid profil tokoh publik
     */
    public function sosok(Request $request): JsonResponse
    {
        $kategori = $request->query('kategori') ?? $request->query('category');
        $isu = $request->query('isu') ?? $request->query('issue');
        $abjad = $request->query('abjad') ?? $request->query('alphabet');
        $q = $request->query('q');
        $page = max(1, (int) $request->query('page', 1));
        $limit = max(1, min(50, (int) $request->query('limit', 12)));

        $query = Tokoh::query()->terbit();

        if ($kategori && $kategori !== 'semua') {
            $query->roleCategory($kategori);
        }

        if ($isu && $isu !== 'semua') {
            $query->issue($isu);
        }

        if ($abjad && $abjad !== 'semua') {
            $query->alphabet($abjad);
        }

        if ($q && trim($q) !== '') {
            $term = '%' . $this->escapeLike((string) $q) . '%';
            $query->where(function ($sub) use ($term) {
                $sub->where('name', 'like', $term)
                    ->orWhere('position', 'like', $term)
                    ->orWhere('summary_analysis', 'like', $term)
                    ->orWhere('bio', 'like', $term);
            });
        }

        // Hero: Tokoh Paling Berpengaruh Minggu Ini
        $featuredHero = Tokoh::currentFeatured();
        if ($featuredHero) {
            $featuredHero->loadAvg('reviews as rating_average', 'rating');
            $featuredHero->loadCount('reviews as rating_count');
        }

        $total = (clone $query)->count();
        $items = $query->withAvg('reviews as rating_average', 'rating')
            ->withCount('reviews as rating_count')
            ->orderBy('name', 'asc')
            ->forPage($page, $limit)
            ->get();

        $lastPage = max(1, (int) ceil($total / $limit));
        $cardMapper = $this->sosokCardMapper();

        $kategoriOptions = [['slug' => 'semua', 'name' => 'Semua Tokoh']];
        $dynamicLembaga = [];
        if (Schema::hasTable('isf_kategori_lembagas')) {
            $dynamicLembaga = DB::table('isf_kategori_lembagas')
                ->where('status', 'terbit')
                ->orderBy('urutan', 'asc')
                ->orderBy('id', 'asc')
                ->get(['slug', 'nama'])
                ->map(fn ($row) => ['slug' => $row->slug, 'name' => $row->nama])
                ->all();
        }
        if (empty($dynamicLembaga)) {
            $dynamicLembaga = [];
            foreach (Tokoh::ROLE_CATEGORIES as $slug => $name) {
                $dynamicLembaga[] = ['slug' => $slug, 'name' => $name];
            }
        }
        $kategoriOptions = array_merge($kategoriOptions, $dynamicLembaga);

        return response()->json([
            'rubrik' => [
                'key' => 'sosok',
                'title' => 'Sosok',
                'label' => 'Sosok',
                'description' => 'Direktori komprehensif profil tokoh nasional, rekam jejak, skor pengaruh, dan pemetaan jejaring strategis.',
                'kategoriOptions' => $kategoriOptions,
                'activeKategori' => $kategori ?: 'semua',
                'isuOptions' => [
                    ['slug' => 'semua', 'name' => 'Semua Isu'],
                    ['slug' => 'politik', 'name' => 'Politik'],
                    ['slug' => 'hukum', 'name' => 'Hukum'],
                    ['slug' => 'ekonomi', 'name' => 'Ekonomi'],
                    ['slug' => 'pertahanan', 'name' => 'Pertahanan'],
                    ['slug' => 'kebijakan', 'name' => 'Kebijakan'],
                ],
                'activeIsu' => $isu ?: 'semua',
                'activeAbjad' => $abjad ?: 'semua',
            ],
            'hero' => $featuredHero ? $cardMapper($featuredHero) : null,
            'items' => $items->map($cardMapper)->values()->all(),
            'surveiSosok' => $this->sosokSurveyDiscovery(4),
            'meta' => [
                'currentPage' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
                'perPage' => $limit,
            ],
        ]);
    }

    /**
     * GET /api/isf/sosok/{slug}
     *
     * Halaman Detail Tokoh dengan 5 Tab:
     * - Tab 1: Profil & Rekam Jejak (/profil)
     * - Tab 2: Analisis ISF (/analisis): skor pengaruh, policy brief, rating & ulasan (#41), jejak kebijakan
     * - Tab 3: Jejaring & Afiliasi (/jejaring): visualisasi relasi, partai/organisasi, sekutu & oposan
     * - Tab 4: Berita & Aktivitas (/berita): feed otomatis artikel yang menyebut tokoh/alias
     * - Tab 5: Kutipan & Kontroversi (/kontroversi): kumpulan kutipan penting & timeline kontroversi
     */
    public function sosokDetail(Request $request, string $slug): JsonResponse
    {
        $tokoh = Tokoh::query()->terbit()->where('slug', $slug)->first();
        if (! $tokoh) {
            return $this->notFound('Tokoh tidak ditemukan.');
        }

        $cardMapper = $this->sosokCardMapper();

        // 1. Tab Profil
        $profil = [
            'bio' => $tokoh->bio ?: $tokoh->teaser ?: '',
            'career_timeline' => $tokoh->career_timeline ?? [],
            'education' => $tokoh->education ?? [],
            'positions_history' => $tokoh->positions_history ?? [],
            'stats' => $tokoh->stats ?? [],
            'affiliations' => $tokoh->affiliations ?? [],
        ];

        // 2. Tab Analisis ISF
        $issues = (array) ($tokoh->issues ?? []);
        $policyBriefs = PolicyBrief::query()->terbit()
            ->where(function ($q) use ($issues) {
                if (!empty($issues)) {
                    $q->whereIn('sector', $issues);
                }
            })
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();

        // Review summary (#41)
        $reviewQuery = TokohReview::query()->where('tokoh_id', $tokoh->id);
        $reviewCount = (clone $reviewQuery)->count();
        $reviewAvg = $reviewCount > 0 ? round((clone $reviewQuery)->avg('rating'), 1) : 0.0;

        $selectedPolicies = Schema::hasTable('isf_sosok_policies')
            ? $tokoh->relatedPolicies()
                ->where('isf_sosok_policies.status', 'terbit')
                ->orderBy('urutan')
                ->orderBy('nama')
                ->get(['isf_sosok_policies.id', 'nama', 'slug', 'deskripsi'])
                ->values()
                ->all()
            : [];

        $analisis = [
            'influence_score' => $tokoh->influence_score ?? $tokoh->skor_value ?? 75,
            'skorSorotan' => [
                'value' => $tokoh->skor_value,
                'period' => $tokoh->skor_period,
                'explanation' => $tokoh->skor_explanation,
            ],
            'policies' => $selectedPolicies,
            'policyMatrix' => [
                'columns' => $tokoh->matrix_columns ?? [],
                'rows' => $tokoh->matrix_rows ?? [],
            ],
            'policyBriefs' => $policyBriefs,
            'ratingSummary' => [
                'average' => $reviewAvg,
                'total' => $reviewCount,
            ],
        ];

        // 3. Tab Jejaring & Afiliasi
        $jejaring = [
            'affiliations' => $tokoh->affiliations ?? [],
            'allies' => $tokoh->allies ?? [],
            'critics' => $tokoh->critics ?? [],
        ];

        // 4. Tab Berita & Aktivitas (otomatis dari tautan dua arah isf_article_tokoh, kurasi related_articles, dan penyebutan nama/alias)
        $aliases = array_filter(array_merge([$tokoh->name], (array) ($tokoh->aliases ?? [])));
        $articleQuery = Article::query()->terbit()->visiblePublic()->withPublicRelatedTokohs();
        $articleQuery->where(function ($q) use ($aliases, $tokoh) {
            $q->whereHas('relatedTokohs', fn ($tq) => $tq->where('isf_tokohs.id', $tokoh->id));

            foreach ($aliases as $alias) {
                if (trim((string) $alias) !== '') {
                    $term = '%' . $this->escapeLike((string) $alias) . '%';
                    $q->orWhere('title', 'like', $term)
                      ->orWhere('summary', 'like', $term)
                      ->orWhere('body', 'like', $term);
                }
            }
            if (!empty($tokoh->related_articles)) {
                foreach ($tokoh->related_articles as $ra) {
                    $raTo = trim((string) ($ra['to'] ?? ''));
                    $raPath = $raTo !== '' ? trim((string) (parse_url($raTo, PHP_URL_PATH) ?: $raTo), '/') : '';
                    $raParts = $raPath !== '' ? explode('/', $raPath) : [];
                    $raSlug = $raParts ? strtolower(trim((string) end($raParts))) : '';
                    if ($raSlug !== '') {
                        $q->orWhere('slug', $raSlug);
                    }
                    if (!empty($ra['title'])) {
                        $q->orWhere('title', 'like', '%' . $this->escapeLike((string) $ra['title']) . '%');
                    }
                }
            }
        });
        $feedArticles = $articleQuery->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();
        $articleCard = $this->articleCardMapper($this->categoryLabeler());

        $berita = [
            'articles' => $feedArticles->map($articleCard)->values()->all(),
        ];

        // 5. Tab Kutipan & Kontroversi
        $quotes = $tokoh->quotes ?? [];
        $controversies = $tokoh->controversies ?? [];
        $escapedName = $this->escapeLike((string) $tokoh->name);
        $publicQuotes = PublicQuote::query()->terbit()
            ->where('author_name', 'like', "%{$escapedName}%")
            ->limit(5)
            ->get();

        $kontroversi = [
            'quotes' => $quotes,
            'controversies' => $controversies,
            'publicQuotes' => $publicQuotes,
        ];

        // Related Tokoh: serumpun (mendukung multi role_categories) & terbagi menjadi Tokoh Eksekutif dan Tokoh Legislatif
        $tokohCategories = $tokoh->resolvedRoleCategories();
        $related = Tokoh::query()->terbit()
            ->withAvg('reviews as rating_average', 'rating')
            ->withCount('reviews as rating_count')
            ->where('id', '!=', $tokoh->id)
            ->where(function ($q) use ($tokohCategories) {
                foreach ($tokohCategories as $cat) {
                    $q->orWhere(fn ($sub) => $sub->roleCategory($cat));
                }
            })
            ->limit(4)
            ->get();

        if ($related->isEmpty()) {
            $related = Tokoh::query()->terbit()
                ->withAvg('reviews as rating_average', 'rating')
                ->withCount('reviews as rating_count')
                ->where('id', '!=', $tokoh->id)
                ->limit(4)
                ->get();
        }

        // Tokoh Eksekutif (Pemerintahan / Kementerian / Presiden)
        $tokohEksekutif = Tokoh::query()->terbit()
            ->withAvg('reviews as rating_average', 'rating')
            ->withCount('reviews as rating_count')
            ->where('id', '!=', $tokoh->id)
            ->where(function ($q) {
                $q->whereIn('role_category', ['eksekutif-birokrat', 'eksekutif'])
                  ->orWhereJsonContains('role_categories', 'eksekutif-birokrat')
                  ->orWhere('position', 'like', '%menteri%')
                  ->orWhere('position', 'like', '%presiden%')
                  ->orWhere('position', 'like', '%gubernur%');
            })
            ->limit(4)
            ->get();

        if ($tokohEksekutif->isEmpty()) {
            $tokohEksekutif = Tokoh::query()->terbit()
                ->withAvg('reviews as rating_average', 'rating')
                ->withCount('reviews as rating_count')
                ->where('id', '!=', $tokoh->id)
                ->limit(4)
                ->get();
        }

        // Tokoh Legislatif (Parlemen DPR / DPD / MPR)
        $tokohLegislatif = Tokoh::query()->terbit()
            ->withAvg('reviews as rating_average', 'rating')
            ->withCount('reviews as rating_count')
            ->where('id', '!=', $tokoh->id)
            ->where(function ($q) {
                $q->whereIn('role_category', ['legislatif-politisi', 'legislatif', 'politisi'])
                  ->orWhereJsonContains('role_categories', 'legislatif-politisi')
                  ->orWhere('position', 'like', '%dpr%')
                  ->orWhere('position', 'like', '%dpd%')
                  ->orWhere('position', 'like', '%mpr%')
                  ->orWhere('position', 'like', '%komisi%');
            })
            ->limit(4)
            ->get();

        if ($tokohLegislatif->isEmpty()) {
            $tokohLegislatif = Tokoh::query()->terbit()
                ->withAvg('reviews as rating_average', 'rating')
                ->withCount('reviews as rating_count')
                ->where('id', '!=', $tokoh->id)
                ->whereNotIn('id', $tokohEksekutif->pluck('id')->all())
                ->limit(4)
                ->get();

            if ($tokohLegislatif->isEmpty()) {
                $tokohLegislatif = $tokohEksekutif;
            }
        }

        $tokohData = $cardMapper($tokoh);
        $tokohData['rating_average'] = $reviewAvg;
        $tokohData['rating_count'] = $reviewCount;
        $tokohIssues = array_values(array_filter(array_map('strval', (array) ($tokoh->issues ?? []))));
        $tokohIssueMap = ! empty($tokohIssues) && Schema::hasTable('isf_sosok_issues')
            ? SosokIssue::query()->whereIn('slug', $tokohIssues)->pluck('nama', 'slug')->all()
            : [];
        $tokohData['issue_labels'] = array_map(
            fn (string $s) => $tokohIssueMap[$s] ?? ucwords(str_replace('-', ' ', $s)),
            $tokohIssues
        );

        return response()->json([
            'tokoh' => $tokohData,
            'tabs' => [
                'profil' => $profil,
                'analisis' => $analisis,
                'jejaring' => $jejaring,
                'berita' => $berita,
                'kontroversi' => $kontroversi,
            ],
            'calendar' => [
                'year' => $tokoh->calendar_year,
                'month' => $tokoh->calendar_month,
                'events' => $tokoh->calendar_events ?? [],
            ],
            'relatedTokoh' => $related->map($cardMapper)->values()->all(),
            'tokohEksekutif' => $tokohEksekutif->map($cardMapper)->values()->all(),
            'tokohLegislatif' => $tokohLegislatif->map($cardMapper)->values()->all(),
        ]);
    }

    /**
     * Konten dinamis Footer untuk landing page dan situs publik (Issue #99).
     */
    public function footer(): JsonResponse
    {
        return response()->json([
            'data' => FooterSettingController::resolveMerged(),
        ]);
    }

    /**
     * GET /api/isf/landing-visibility
     * Visibilitas (show/hide) setiap blok konten Landing Page & rubrik publik dari CMS ACL.
     */
    public function landingVisibility(): JsonResponse
    {
        return response()->json([
            'data' => AclController::landingContentVisibility(),
        ]);
    }

    /**
     * GET /api/isf/ihsg
     * Data IHSG real dari Sectors Financial API (https://sectors.app/api-for-idx).
     */
    public function ihsg(): JsonResponse
    {
        return response()->json([
            'data' => app(\App\Services\Isf\SectorsIhsgService::class)->getLatest(),
        ]);
    }

    /**
     * GET /api/isf/navigation
     * Struktur menu & submenu header landing page disinkronkan dari CMS Kategori & Kategori Lembaga.
     */
    public function navigation(): JsonResponse
    {
        return $this->cachedResponse($this->navigationResult());
    }

    private function resolveMainCategory(string $rubrikKey, array $fallbackSlugs): ?Category
    {
        return Category::query()
            ->terbit()
            ->whereNull('parent_id')
            ->where(function ($q) use ($rubrikKey, $fallbackSlugs) {
                $q->where('rubrik_key', $rubrikKey)
                    ->orWhereIn('slug', $fallbackSlugs);
            })
            ->orderByRaw('CASE WHEN rubrik_key = ? THEN 0 ELSE 1 END ASC', [$rubrikKey])
            ->first();
    }

    /**
     * Data menu header (cache KEY_NAVIGATION). Dipakai GET /api/isf/navigation dan
     * resources/views/spa.blade.php (window.__ISF_NAVIGATION__ + menu header saat loading),
     * sehingga kategori baru dari CMS langsung tampil saat halaman di-refresh.
     *
     * @return array{data: array{data: array<int, array<string, mixed>>}, status: string, driver: string, error: ?string}
     */
    public function navigationResult(): array
    {
        return IsfCacheService::rememberWithStatus(IsfCacheService::KEY_NAVIGATION, function () {
            $allParents = Category::query()
                ->whereNull('parent_id')
                ->orderBy('order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'name', 'slug', 'rubrik_key', 'description', 'status', 'show_in_menu']);
            $parents = $allParents->filter(fn (Category $c) => $c->status === 'terbit')->values();
            $childrenByParent = Category::query()
                ->whereNotNull('parent_id')
                ->orderBy('order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['id', 'parent_id', 'name', 'slug', 'status', 'show_in_menu'])
                ->groupBy('parent_id');

            $rubrikMeta = [
                'politik' => [
                    'to' => '/politik',
                    'allLabel' => 'Semua Artikel Politik',
                    'allAcl' => 'politik_artikel',
                    'prefix' => 'politik',
                    'modules' => [],
                    'retired' => [],
                ],
                'hukum' => [
                    'to' => '/hukum',
                    'allLabel' => 'Semua Artikel Hukum',
                    'allAcl' => 'hukum_artikel',
                    'prefix' => 'hukum',
                    'modules' => [
                        ['label' => 'Glosarium A–Z', 'to' => '/hukum/glosarium', 'acl' => 'hukum_glosarium'],
                    ],
                    'retired' => [],
                ],
                'kebijakan' => [
                    'to' => '/kebijakan-publik',
                    'allLabel' => 'Semua Kebijakan',
                    'allAcl' => 'kebijakan_artikel',
                    'prefix' => 'kebijakan',
                    'modules' => [
                        ['label' => 'Policy Brief', 'to' => '/kebijakan-publik/policy-brief', 'acl' => 'kebijakan_policy_brief'],
                        ['label' => 'Monitoring Kebijakan', 'to' => '/kebijakan-publik/monitoring'],
                        ['label' => 'ISF Insight', 'to' => '/kebijakan-publik/isf-insight', 'acl' => 'kebijakan_insight'],
                        ['label' => 'Database Peraturan', 'to' => '/kebijakan-publik/database-peraturan', 'acl' => 'kebijakan_database_peraturan'],
                    ],
                    'retired' => ['kesehatan', 'pertahanan', 'lingkungan'],
                ],
                'kebijakan-publik' => [
                    'aliasOf' => 'kebijakan',
                ],
                'opini' => [
                    'to' => '/opini-publik',
                    'allLabel' => 'Semua Opini',
                    'allAcl' => 'opini_sorotan',
                    'prefix' => 'opini',
                    'modules' => [
                        ['label' => 'Jajak Pendapat', 'to' => '/opini-publik/polling', 'acl' => 'opini_reader_poll'],
                        ['label' => 'Kutipan Publik', 'to' => '/opini-publik/kutipan', 'acl' => 'opini_kutipan_publik'],
                    ],
                    'retired' => ['op-ed', 'editorial', 'surat-pembaca'],
                ],
                'opini-publik' => [
                    'aliasOf' => 'opini',
                ],
            ];

            $defaultRubrikSubs = [
                'politik' => [
                    ['label' => 'Sorotan', 'slug' => 'sorotan'],
                    ['label' => 'Eksekutif', 'slug' => 'eksekutif'],
                    ['label' => 'Legislatif', 'slug' => 'legislatif'],
                    ['label' => 'Dinamika Partai', 'slug' => 'dinamika-partai'],
                    ['label' => 'Pemilu Pilkada', 'slug' => 'pemilu-pilkada'],
                    ['label' => 'Kegiatan Istana', 'slug' => 'kegiatan-istana'],
                ],
                'hukum' => [
                    ['label' => 'Perundang-undangan', 'slug' => 'regulasi'],
                    ['label' => 'Putusan Peradilan', 'slug' => 'putusan'],
                    ['label' => 'Kasus Hukum', 'slug' => 'kasus'],
                    ['label' => 'Penegakkan Hukum', 'slug' => 'penegakkan-hukum'],
                ],
                'kebijakan' => [
                    ['label' => 'Politik', 'slug' => 'politik'],
                    ['label' => 'Hukum', 'slug' => 'hukum'],
                    ['label' => 'Korupsi', 'slug' => 'korupsi'],
                    ['label' => 'Ekonomi', 'slug' => 'ekonomi'],
                    ['label' => 'Pemilu', 'slug' => 'pemilu'],
                    ['label' => 'Pendidikan', 'slug' => 'pendidikan'],
                ],
                'opini' => [
                    ['label' => 'Politik', 'slug' => 'politik'],
                    ['label' => 'Hukum', 'slug' => 'hukum'],
                    ['label' => 'Korupsi', 'slug' => 'korupsi'],
                    ['label' => 'Ekonomi', 'slug' => 'ekonomi'],
                    ['label' => 'Pemilu', 'slug' => 'pemilu'],
                    ['label' => 'Pendidikan', 'slug' => 'pendidikan'],
                ],
            ];

            $nav = [
                ['label' => 'Beranda', 'to' => '/beranda', 'group' => 'rubrik'],
            ];

            $landingVisibility = AclController::landingContentVisibility();
            $seenKeys = [];
            foreach ($parents as $cat) {
                $slug = strtolower(trim((string) $cat->slug));
                if ($slug === '' || $slug === 'survei') {
                    continue;
                }
                // Checkbox CMS Kategori "Tampilkan di menu" tidak dicentang atau dinonaktifkan di ACL → tidak tampil di menu.
                if (! $cat->show_in_menu || ($landingVisibility["kategori_{$cat->id}"] ?? true) === false) {
                    continue;
                }
                $canonicalKey = $cat->rubrik_key ?: ($rubrikMeta[$slug]['aliasOf'] ?? $slug);
                if (isset($seenKeys[$canonicalKey])) {
                    continue;
                }
                $seenKeys[$canonicalKey] = true;

                $meta = $rubrikMeta[$canonicalKey] ?? null;
                $baseTo = "/{$slug}";
                $allLabel = $meta['allLabel'] ?? "Semua {$cat->name}";
                $allAclKey = $meta['allAcl'] ?? null;
                $children = [];
                if (! $allAclKey || ($landingVisibility[$allAclKey] ?? true) !== false) {
                    $children[] = ['label' => $allLabel, 'to' => $baseTo];
                }

                $dbSubs = $childrenByParent->get($cat->id, collect());
                $subItems = [];
                $prefixedWinners = [];
                $hasHiddenSub = false;
                $hiddenSubSlugs = [];
                foreach ($dbSubs as $sub) {
                    $rawSub = strtolower(trim((string) $sub->slug));
                    $cleanSub = $this->normalizeCardSubcategory($rawSub) ?? $rawSub;
                    if ($sub->status !== 'terbit' || ! $sub->show_in_menu || ($landingVisibility["subkategori_{$sub->id}"] ?? true) === false) {
                        $hasHiddenSub = true;
                        $hiddenSubSlugs[$rawSub] = true;
                        $hiddenSubSlugs[$cleanSub] = true;
                        continue;
                    }
                    if ($meta && (in_array($rawSub, $meta['retired'] ?? [], true) || in_array($cleanSub, $meta['retired'] ?? [], true))) {
                        continue;
                    }
                    $prefix = $meta['prefix'] ?? $slug;
                    $isPrefixed = str_starts_with($rawSub, "{$prefix}-");
                    if (isset($prefixedWinners[$cleanSub]) && ! $isPrefixed) {
                        continue;
                    }
                    if ($isPrefixed) {
                        $prefixedWinners[$cleanSub] = true;
                        unset($subItems[$cleanSub]);
                    }
                    $subItems[$rawSub] = [
                        'label' => $sub->name,
                        'to' => "{$baseTo}/{$rawSub}",
                    ];
                }

                // Sub-kategori bawaan tidak dipakai bila admin sengaja menyembunyikan sub-kategori dari menu.
                if (empty($subItems) && ! $hasHiddenSub && isset($defaultRubrikSubs[$canonicalKey])) {
                    foreach ($defaultRubrikSubs[$canonicalKey] as $dSub) {
                        $subItems[$dSub['slug']] = [
                            'label' => $dSub['label'],
                            'to' => "{$baseTo}/{$dSub['slug']}",
                        ];
                    }
                }

                foreach ($subItems as $item) {
                    $children[] = $item;
                }
                if ($meta && ! empty($meta['modules'])) {
                    foreach ($meta['modules'] as $mod) {
                        $modSlug = basename((string) ($mod['to'] ?? ''));
                        $modAclKey = $mod['acl'] ?? null;
                        if ($modAclKey && ($landingVisibility[$modAclKey] ?? true) === false) {
                            continue;
                        }
                        if ($modSlug !== '' && isset($hiddenSubSlugs[$modSlug])) {
                            continue;
                        }
                        $children[] = [
                            'label' => $mod['label'],
                            'to' => $modSlug !== '' ? "{$baseTo}/{$modSlug}" : $mod['to'],
                        ];
                    }
                }

                $nav[] = [
                    'id' => $cat->id,
                    'label' => $cat->name,
                    'description' => $cat->description ?: '',
                    'to' => $baseTo,
                    'group' => 'rubrik',
                    'rubrikKey' => $cat->rubrik_key ?: $canonicalKey,
                    'children' => $children,
                ];
            }

            // Fallback jika database kategori belum memiliki rubrik utama (bukan karena semua
            // kategori utama disembunyikan lewat checkbox "Tampilkan di menu", status draf, atau ACL).
            $hasRubrikCategory = $allParents->contains(fn ($c) => ! in_array(strtolower(trim((string) $c->slug)), ["", "survei"], true));
            if (! $hasRubrikCategory) {
                foreach (['politik' => 'Politik', 'hukum' => 'Hukum', 'kebijakan' => 'Kebijakan Publik', 'opini' => 'Opini Publik'] as $key => $title) {
                    $meta = $rubrikMeta[$key];
                    $allAclKey = $meta['allAcl'] ?? null;
                    $children = [];
                    if (! $allAclKey || ($landingVisibility[$allAclKey] ?? true) !== false) {
                        $children[] = ['label' => $meta['allLabel'], 'to' => $meta['to']];
                    }
                    foreach ($defaultRubrikSubs[$key] as $dSub) {
                        $children[] = ['label' => $dSub['label'], 'to' => "{$meta['to']}/{$dSub['slug']}"];
                    }
                    foreach ($meta['modules'] as $mod) {
                        $modAclKey = $mod['acl'] ?? null;
                        if ($modAclKey && ($landingVisibility[$modAclKey] ?? true) === false) {
                            continue;
                        }
                        $children[] = ['label' => $mod['label'], 'to' => $mod['to']];
                    }
                    $nav[] = [
                        'label' => $title,
                        'to' => $meta['to'],
                        'group' => 'rubrik',
                        'children' => $children,
                    ];
                }
            }

            // Sosok: sinkron dengan Kategori Sosok aktif dari CMS & ACL sosok_direktori
            if (($landingVisibility['sosok_direktori'] ?? true) !== false) {
                $lembagaChildren = [['label' => 'Semua Tokoh', 'to' => '/sosok']];
                $lembagas = Schema::hasTable('isf_kategori_lembagas')
                    ? DB::table('isf_kategori_lembagas')
                        ->where('status', 'terbit')
                        ->orderBy('urutan', 'asc')
                        ->orderBy('id', 'asc')
                        ->get(['nama', 'slug'])
                    : collect();

                $canonicalSosokSlugs = array_keys(Tokoh::ROLE_CATEGORIES);
                if ($lembagas->isNotEmpty()) {
                    foreach ($lembagas as $l) {
                        $lSlug = strtolower(trim((string) $l->slug));
                        $lembagaChildren[] = [
                            'label' => $l->nama,
                            'to' => in_array($lSlug, $canonicalSosokSlugs, true)
                                ? "/sosok/{$lSlug}"
                                : '/sosok?kategori=' . $lSlug,
                        ];
                    }
                } else {
                    foreach (Tokoh::ROLE_CATEGORIES as $slug => $label) {
                        $lembagaChildren[] = [
                            'label' => $label,
                            'to' => "/sosok/{$slug}",
                        ];
                    }
                }

                $nav[] = [
                    'label' => 'Sosok',
                    'to' => '/sosok',
                    'group' => 'rubrik',
                    'children' => $lembagaChildren,
                ];
            }
            if (($landingVisibility['halaman_media'] ?? true) !== false) {
                $nav[] = [
                    'label' => 'Media',
                    'to' => '/media',
                    'group' => 'rubrik',
                    'children' => [
                        ['label' => 'YouTube', 'to' => '/media?platform=youtube'],
                        ['label' => 'Instagram', 'to' => '/media?platform=instagram'],
                        ['label' => 'TikTok', 'to' => '/media?platform=tiktok'],
                    ],
                ];
            }
            if (($landingVisibility['halaman_survei'] ?? true) !== false) {
                $nav[] = ['label' => 'Survei', 'to' => '/survei', 'group' => 'rubrik'];
            }
            $nav[] = ['label' => 'Member', 'to' => '/anggota', 'group' => 'fitur'];

            return ['data' => $nav];
        });
    }

    private function notFound(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 404);
    }
}
