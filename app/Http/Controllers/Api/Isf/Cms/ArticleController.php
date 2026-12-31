<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\ArticleRequest;
use App\Models\Isf\Article;
use App\Models\Isf\Letter;
use App\Models\Isf\Tag;
use App\Models\Isf\Tokoh;
use Illuminate\Support\Str;
use App\Services\Isf\ActivityLogService;
use App\Services\Isf\ArticleTokohSyncService;
use App\Services\Isf\IsfCacheService;
use App\Support\IsfOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * CMS API — Artikel (feature: artikel).
 */
class ArticleController extends CmsResourceController
{
    protected string $model = Article::class;

    protected array $listColumns = [
        'id', 'user_id', 'slug', 'title', 'category', 'subcategory', 'image_url', 'published_at',
        'is_hero', 'hero_order', 'show_in_terkini', 'show_in_running_text', 'running_text_order',
        'show_in_top_rank', 'top_rank_order', 'is_popular', 'status', 'is_by_member', 'is_hidden', 'updated_at',
    ];

    protected array $searchColumns = ['title', 'slug'];

    /** Filter daftar CMS: ?category=politik|hukum|kebijakan & ?subcategory=... & ?is_by_member=1 */
    protected array $filterColumns = ['category', 'subcategory', 'is_by_member'];

    private function isOnlyMember(?\App\Models\User $user): bool
    {
        return $user && $user->hasRole('member') && ! $user->hasAnyRole(['admin', 'editor', 'super-admin']);
    }

    private function syncRejectedLetters(): void
    {
        ActivityLogService::withoutLogging(function () {
            $rejectedLetters = Letter::where('moderation_status', 'ditolak')->get();
            foreach ($rejectedLetters as $letter) {
                $slug = $letter->slug ?: \Illuminate\Support\Str::slug($letter->title);
                if (! $slug) {
                    $slug = 'artikel-member-'.$letter->id;
                }
                $exists = Article::where('slug', $slug)->orWhere('title', $letter->title)->first();
                if ($exists) {
                    if ($exists->status !== 'ditolak') {
                        $exists->update([
                            'status' => 'ditolak',
                            'is_by_member' => true,
                        ]);
                    }
                } else {
                    Article::create([
                        'user_id' => $letter->user_id,
                        'slug' => $slug,
                        'title' => $letter->title,
                        'category' => $letter->category ?: 'opini',
                        'subcategory' => $letter->subcategory ?: 'surat-pembaca',
                        'published_at' => $letter->published_at ?? now(),
                        'summary' => $letter->summary ?: \Illuminate\Support\Str::limit(strip_tags($letter->body), 200),
                        'body' => $letter->body,
                        'author_name' => $letter->author_name ?: $letter->sender_name,
                        'author_role' => $letter->author_role,
                        'author_avatar' => $letter->author_avatar,
                        'reading_minutes' => $letter->reading_minutes ?: 5,
                        'image_url' => $letter->image_url,
                        'image_alt' => $letter->image_alt,
                        'link_url' => $letter->link_url ?: ('/artikel/' . ($letter->category ?: 'opini') . '/' . $slug),
                        'fact_blocks' => $letter->fact_blocks,
                        'status' => 'ditolak',
                        'is_by_member' => true,
                    ]);
                }
            }
        });
    }

    public function index(\Illuminate\Http\Request $request): JsonResponse
    {
        $this->syncRejectedLetters();
        $this->resequenceTopNews();
        $this->resequenceRunningTexts();
        $this->resequenceTopRanks();

        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', array_merge(\App\Support\IsfOptions::STATUSES, ['hide']))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'category' => ['nullable', 'string', 'max:100'],
            'subcategory' => ['nullable', 'string', 'max:100'],
            'tag' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'is_by_member' => ['nullable'],
        ]);

        /** @var \Illuminate\Database\Eloquent\Builder $query */
        $query = $this->model::query()
            ->select($this->listColumns)
            ->with(['tags' => function ($q) {
                $q->select('isf_tags.id', 'name', 'slug');
            }]);

        // RBAC: Member hanya melihat artikel miliknya sendiri
        if ($this->isOnlyMember($request->user())) {
            $query->where('user_id', $request->user()->id);
        } else {
            if ($request->has('is_by_member')) {
                $val = $request->input('is_by_member');
                if ($val === '1' || $val === 1 || $val === 'true' || $val === true) {
                    $query->where('is_by_member', true);
                } elseif ($val === '0' || $val === 0 || $val === 'false' || $val === false) {
                    $query->where(function ($q) {
                        $q->where('is_by_member', false)->orWhereNull('is_by_member');
                    });
                }
            }
        }

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%'.addcslashes($keyword, '\\%_').'%';
            $query->where(function ($q) use ($like) {
                foreach ($this->searchColumns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
                $q->orWhereHas('tags', function ($tq) use ($like) {
                    $tq->where('name', 'like', $like)->orWhere('slug', 'like', $like);
                });
            });
        }

        if ($tagFilter = trim((string) $request->query('tag', ''))) {
            $tagLike = '%'.addcslashes($tagFilter, '\\%_').'%';
            $query->whereHas('tags', function ($tq) use ($tagFilter, $tagLike) {
                $tq->where('slug', strtolower($tagFilter))
                    ->orWhere('name', 'like', $tagLike);
            });
        }

        if ($status = $request->query('status')) {
            if ($status === 'hide') {
                $query->where('is_hidden', true);
            } elseif ($status === 'terbit') {
                $query->where('status', 'terbit')->where(function ($q) {
                    $q->where('is_hidden', false)->orWhereNull('is_hidden');
                });
            } else {
                $query->where('status', $status);
            }
        }

        if ($category = $request->query('category')) {
            if ($category === 'kebijakan') {
                $query->whereIn('category', ['kebijakan', 'ekonomi']);
            } else {
                $query->where('category', $category);
            }
        }

        if ($subcategory = trim((string) $request->query('subcategory', ''))) {
            $query->whereIn('subcategory', IsfOptions::expandSubcategoryFilterCandidates($subcategory));
        }

        if ($date = $request->query('date')) {
            $query->whereDate('published_at', $date);
        }

        $liveId = $this->liveId();
        if (! $this->isOnlyMember($request->user())) {
            // Prioritaskan artikel dengan priority (Top News 1-3, Running Text, Top Artikel) di baris teratas tabel
            $query->orderByRaw("
                CASE
                    WHEN is_hero = 1 THEN 0
                    WHEN show_in_running_text = 1 THEN 1
                    WHEN show_in_top_rank = 1 THEN 2
                    ELSE 3
                END ASC
            ")->orderByRaw("
                CASE
                    WHEN is_hero = 1 THEN COALESCE(hero_order, 99)
                    WHEN show_in_running_text = 1 THEN COALESCE(running_text_order, 999)
                    WHEN show_in_top_rank = 1 THEN COALESCE(top_rank_order, 999)
                    ELSE 999
                END ASC
            ");
        }

        foreach ($this->order as $column => $direction) {
            $query->orderBy($column, $direction);
        }

        $perPage = (int) $request->query('per_page', 20);
        if ($perPage < 1 || $perPage > 500) {
            $perPage = 20;
        }

        return response()->json(array_merge(
            $query->paginate($perPage)->withQueryString()->toArray(),
            [
                'live_id' => $liveId,
                'top_news_count' => Article::where('is_hero', true)->count(),
                'running_text_count' => Article::where('show_in_running_text', true)->count(),
                'top_rank_count' => Article::where('show_in_top_rank', true)->count(),
            ],
        ));
    }

    /** Hero yang sedang tayang selalu paling atas. */
    protected bool $liveFirst = true;

    /** Terbaru di atas: waktu dibuat terbaru, lalu ID terbesar. */
    protected array $order = ['created_at' => 'desc', 'id' => 'desc'];

    /** Beranda hero currently shown on the public page. */
    protected function liveId(): ?int
    {
        return Article::currentHero()?->id;
    }

    public function show(\Illuminate\Http\Request $request, Article $article): JsonResponse
    {
        if ($this->isOnlyMember($request->user()) && $article->user_id !== $request->user()->id) {
            abort(403, 'Anda tidak memiliki hak untuk melihat artikel ini.');
        }

        $article->load([
            'relatedTokohs' => function ($q) {
                $q->select('isf_tokohs.id', 'slug', 'name', 'position', 'role_category', 'photo_url', 'status', 'is_quick_created');
            },
            'tags' => function ($q) {
                $q->select('isf_tags.id', 'name', 'slug', 'status');
            },
        ]);

        $payload = $article->toArray();
        $payload['related_tokoh_ids'] = $article->relatedTokohs->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $payload['tag_ids'] = $article->tags->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $payload['tags'] = $article->tags->map(fn ($tag) => [
            'id' => (int) $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
            'status' => $tag->status,
        ])->values()->all();
        $payload['related_tokohs'] = $article->relatedTokohs->map(fn (Tokoh $t) => [
            'id' => (int) $t->id,
            'slug' => $t->slug,
            'name' => $t->name,
            'position' => $t->position,
            'role_category' => $t->role_category,
            'photo_url' => $t->photo_url,
            'status' => $t->status,
            'is_quick_created' => (bool) $t->is_quick_created,
        ])->values()->all();

        $bacaJugaIds = collect(is_array($article->baca_juga_article_ids) ? $article->baca_juga_article_ids : [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        $bacaJugaArticlesMap = ! empty($bacaJugaIds)
            ? Article::query()
                ->whereIn('id', $bacaJugaIds)
                ->get(['id', 'title', 'slug', 'category', 'published_at', 'link_url'])
                ->keyBy('id')
            : collect();
        $payload['baca_juga_article_ids'] = $bacaJugaIds;
        $payload['baca_juga_articles'] = collect($bacaJugaIds)
            ->map(function (int $id) use ($bacaJugaArticlesMap) {
                $ref = $bacaJugaArticlesMap->get($id);
                if (! $ref) {
                    return null;
                }

                return [
                    'id' => (int) $ref->id,
                    'title' => $ref->title,
                    'to' => $ref->publicUrl(),
                    'publishedAt' => $ref->published_at?->format('Y-m-d') ?? '',
                ];
            })
            ->filter()
            ->values()
            ->all();

        return response()->json(['data' => $payload]);
    }

    /**
     * Daftar master Sosok berpaginasi + pencarian untuk komponen multi-select Sosok Terkait di Form Artikel.
     */
    public function tokohOptions(\Illuminate\Http\Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'ids' => ['nullable', 'string', 'max:500'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Tokoh::query()
            ->select(['id', 'slug', 'name', 'position', 'role_category', 'photo_url', 'status', 'is_quick_created']);

        if ($idsParam = trim((string) $request->query('ids', ''))) {
            $ids = array_values(array_filter(array_map('intval', explode(',', $idsParam)), fn ($v) => $v > 0));
            if (empty($ids)) {
                return response()->json(['data' => [], 'total' => 0, 'last_page' => 1, 'current_page' => 1]);
            }
            $rows = $query->whereIn('id', $ids)->orderBy('name')->get();

            return response()->json([
                'data' => $rows,
                'total' => $rows->count(),
                'current_page' => 1,
                'last_page' => 1,
            ]);
        }

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%' . addcslashes($keyword, '\\%_') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('position', 'like', $like)
                    ->orWhere('slug', 'like', $like);
            });
        }

        $perPage = (int) $request->query('per_page', 10);
        if ($perPage < 1 || $perPage > 100) {
            $perPage = 10;
        }

        $query->orderByRaw("CASE WHEN status = 'terbit' THEN 0 ELSE 1 END")
            ->orderBy('name');

        return response()->json($query->paginate($perPage)->withQueryString());
    }

    /**
     * Buat sosok cepat dari form artikel (hanya nama & kategori sosok).
     */
    public function quickTokohStore(\Illuminate\Http\Request $request): JsonResponse
    {
        if ($this->isOnlyMember($request->user())) {
            abort(403, 'Hanya admin atau super-admin yang dapat menambahkan sosok baru dari form artikel.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'role_category' => ['required', 'string', 'max:100'],
        ]);

        $cat = strtolower(trim((string) $validated['role_category']));
        $baseSlug = \Illuminate\Support\Str::slug((string) $validated['name']) ?: 'sosok';
        if (in_array($baseSlug, Tokoh::RESERVED_CATEGORIES, true)) {
            $baseSlug .= '-tokoh';
        }
        $candidate = $baseSlug;
        $suffix = 2;
        while (Tokoh::query()->where('slug', $candidate)->exists()) {
            $candidate = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        $tokoh = Tokoh::create([
            'slug' => $candidate,
            'name' => trim((string) $validated['name']),
            'position' => '-',
            'role_category' => $cat,
            'role_categories' => [$cat],
            'status' => 'terbit',
            'is_quick_created' => true,
            'matrix_columns' => ['Inisiasi', 'Pembahasan', 'Implementasi'],
            'matrix_rows' => [],
            'related_articles' => [],
            'stats' => [],
            'calendar_year' => (int) date('Y'),
            'calendar_month' => (int) date('n'),
            'calendar_events' => [],
            'skor_value' => 75,
            'skor_period' => 'Pekan Ini',
            'skor_explanation' => '-',
        ]);

        IsfCacheService::clearAll();

        return response()->json(['data' => $tokoh], 201);
    }

    /**
     * Ubah sosok cepat yang dibuat dari form artikel (ditolak bila sosok bukan hasil quick-create).
     */
    public function quickTokohUpdate(\Illuminate\Http\Request $request, Tokoh $tokoh): JsonResponse
    {
        if ($this->isOnlyMember($request->user())) {
            abort(403, 'Hanya admin atau super-admin yang dapat mengubah sosok ini.');
        }

        if (! $tokoh->is_quick_created) {
            abort(403, 'Hanya sosok yang dibuat dari form artikel yang dapat diubah langsung di sini.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'role_category' => ['required', 'string', 'max:100'],
        ]);

        $cat = strtolower(trim((string) $validated['role_category']));
        $existingCats = is_array($tokoh->role_categories) ? $tokoh->role_categories : [];
        $secondary = collect($existingCats)
            ->map(fn ($v) => strtolower(trim((string) $v)))
            ->first(fn ($v) => $v !== '' && $v !== $cat);
        $nextCats = $secondary ? [$cat, $secondary] : [$cat];

        $tokoh->update([
            'name' => trim((string) $validated['name']),
            'role_category' => $cat,
            'role_categories' => $nextCats,
        ]);

        IsfCacheService::clearAll();

        return response()->json(['data' => $tokoh->fresh()]);
    }

    /**
     * Hapus sosok cepat yang dibuat dari form artikel (ditolak bila sosok berasal dari modul Sosok).
     */
    public function quickTokohDestroy(\Illuminate\Http\Request $request, Tokoh $tokoh): Response
    {
        if ($this->isOnlyMember($request->user())) {
            abort(403, 'Hanya admin atau super-admin yang dapat menghapus sosok ini.');
        }

        if (! $tokoh->is_quick_created) {
            abort(403, 'Hanya sosok yang dibuat dari form artikel yang dapat dihapus langsung di sini.');
        }

        $tokoh->linkedArticles()->detach();
        $tokoh->delete();
        IsfCacheService::clearAll();

        return response()->noContent();
    }

    /**
     * Gabungkan ID tag yang sudah ada dan buat tag baru secara otomatis di isf_tags bila belum tersedia.
     *
     * @param  array<int, int>  $tagIds
     * @param  array<int, string>  $newTags
     * @return array<int, int>
     */
    private function resolveTagIdsWithNew(array $tagIds, array $newTags): array
    {
        $resolved = array_values(array_unique(array_filter(array_map('intval', $tagIds), fn ($id) => $id > 0)));

        foreach ($newTags as $rawName) {
            $name = trim((string) $rawName);
            if ($name === '') {
                continue;
            }

            $baseSlug = Str::slug($name);
            if ($baseSlug === '') {
                continue;
            }

            $existing = Tag::query()
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orWhere('slug', $baseSlug)
                ->first();

            if ($existing) {
                if ($existing->status !== 'terbit') {
                    $existing->update(['status' => 'terbit']);
                }
                $resolved[] = (int) $existing->id;
                continue;
            }

            $candidateSlug = $baseSlug;
            $suffix = 2;
            while (Tag::query()->where('slug', $candidateSlug)->exists()) {
                $candidateSlug = "{$baseSlug}-{$suffix}";
                $suffix++;
            }

            $created = Tag::create([
                'name' => Str::limit($name, 500, ''),
                'slug' => Str::limit($candidateSlug, 500, ''),
                'order' => 0,
                'status' => 'terbit',
            ]);
            $resolved[] = (int) $created->id;
        }

        return array_values(array_unique($resolved));
    }

    public function store(ArticleRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (empty($data['link_url']) && ! empty($data['slug'])) {
            $cat = $data['category'] ?? 'kebijakan';
            $data['link_url'] = '/artikel/' . $cat . '/' . $data['slug'];
        }

        $user = $request->user();
        $isOnlyMember = $this->isOnlyMember($user);

        if ($isOnlyMember) {
            $data['user_id'] = $user->id;
            $data['is_by_member'] = true;
            $data['status'] = 'draf';
            $data['is_hero'] = false;
            $data['hero_order'] = null;
            $data['show_in_terkini'] = false;
            $data['show_in_running_text'] = false;
            $data['running_text_order'] = null;
            $data['show_in_top_rank'] = false;
            $data['top_rank_order'] = null;
            $data['is_popular'] = false;
            $data['popular_rank'] = null;
            $data['is_expert_opinion'] = false;
            $data['author_name'] = $user->name;
            $data['author_role'] = $user->author_role ?? $data['author_role'] ?? 'Member ISF';
            $data['author_avatar'] = $user->avatar_url ?? $user->author_avatar ?? $user->avatar ?? null;
        } else {
            // Admin, editor, dan super-admin diperlakukan sama: artikel reguler (bukan by member).
            $data['user_id'] = $data['user_id'] ?? $user?->id;
            $data['is_by_member'] = false;
        }

        $isPublished = ($data['status'] ?? null) === 'terbit';
        $isStaff = ! $isOnlyMember;
        $shouldPush = $request->has('send_push_notification')
            ? ($request->boolean('send_push_notification') && $isPublished)
            : ($isPublished && $isStaff);
        $hasRelatedTokohs = array_key_exists('related_tokoh_ids', $data);
        $tokohIds = $hasRelatedTokohs ? (array) ($data['related_tokoh_ids'] ?? []) : [];
        $hasTags = array_key_exists('tag_ids', $data) || array_key_exists('new_tags', $data);
        $tagIds = $hasTags
            ? $this->resolveTagIdsWithNew((array) ($data['tag_ids'] ?? []), (array) ($data['new_tags'] ?? []))
            : [];
        unset($data['send_push_notification'], $data['related_tokoh_ids'], $data['tag_ids'], $data['new_tags']);

        $res = $this->storeModel($data);
        $createdArticle = Article::where('slug', $data['slug'])->first();

        if ($createdArticle) {
            ArticleTokohSyncService::syncFromArticle($createdArticle, $tokohIds);
            if ($hasTags) {
                $createdArticle->tags()->sync($tagIds);
            }
            IsfCacheService::clearAll();
        }

        if ($shouldPush && $createdArticle) {
            $this->dispatchArticlePush($createdArticle);
        } elseif ($isStaff && $createdArticle && $user && ! $user->hasRole('super-admin')) {
            try {
                $pushService = app(\App\Services\IsfPushNotificationService::class);
                $pushService->sendToRoles(
                    ['super-admin'],
                    'Artikel Baru oleh ' . ($user->name ?: 'Admin'),
                    'Artikel "' . \Illuminate\Support\Str::limit($createdArticle->title, 45) . '" berstatus ' . ($createdArticle->status ?: 'draf') . '.',
                    url('/cms/artikel/' . $createdArticle->id . '/edit'),
                    ['type' => 'article', 'id' => $createdArticle->id, 'slug' => $createdArticle->slug]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal kirim push artikel admin ke super-admin: ' . $e->getMessage());
            }
        }

        // Jika dibuat oleh member, sinkronkan ke antrean moderasi Artikel by Member (isf_letters) dan kirim notifikasi ke tim redaksi
        if ($isOnlyMember) {
            try {
                $letter = ActivityLogService::withoutLogging(fn () => Letter::updateOrCreate(
                    ['slug' => $data['slug']],
                    [
                        'user_id' => $user?->id ?? $data['user_id'] ?? null,
                        'sender_name' => \Illuminate\Support\Str::limit((string) ($data['author_name'] ?? $user?->name ?? 'Member ISF'), 150, ''),
                        'sender_email' => \Illuminate\Support\Str::limit((string) ($user?->email ?: 'member@indonesiastrategyforum.org'), 150, ''),
                        'title' => \Illuminate\Support\Str::limit((string) $data['title'], 300, ''),
                        'category' => $data['category'] ?? 'kebijakan',
                        'subcategory' => $data['subcategory'] ?? null,
                        'summary' => $data['summary'] ?? null,
                        'body' => $data['body'] ?? '',
                        'author_role' => $data['author_role'] ?? null,
                        'author_avatar' => isset($data['author_avatar']) ? \Illuminate\Support\Str::limit((string) $data['author_avatar'], 500, '') : null,
                        'reading_minutes' => $data['reading_minutes'] ?? 5,
                        'image_url' => isset($data['image_url']) ? \Illuminate\Support\Str::limit((string) $data['image_url'], 500, '') : null,
                        'image_alt' => isset($data['image_alt']) ? \Illuminate\Support\Str::limit((string) $data['image_alt'], 255, '') : null,
                        'link_url' => isset($data['link_url']) ? \Illuminate\Support\Str::limit((string) $data['link_url'], 500, '') : null,
                        'fact_blocks' => $data['fact_blocks'] ?? null,
                        'moderation_status' => 'pending',
                        'status' => 'draft',
                    ]
                ));

                $pushService = app(\App\Services\IsfPushNotificationService::class);
                $pushService->sendToRoles(
                    ['super-admin', 'admin', 'editor'],
                    'Naskah Member Baru Masuk',
                    'Naskah "' . \Illuminate\Support\Str::limit($data['title'], 40) . '" oleh ' . ($user?->name ?? 'Member') . ' menunggu moderasi.',
                    url('/cms/surat-pembaca/' . $letter->id),
                    ['type' => 'moderation', 'slug' => $data['slug'], 'letter_id' => $letter->id]
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal sinkron letter/kirim push naskah member ke admin: ' . $e->getMessage());
            }
        }

        $this->resequenceTopNews();
        $this->resequenceRunningTexts();
        $this->resequenceTopRanks();

        if ($createdArticle) {
            return response()->json([
                'data' => $createdArticle->fresh(['tags' => fn ($q) => $q->select('isf_tags.id', 'name', 'slug')]),
            ], 201);
        }

        return $res;
    }

    public function update(ArticleRequest $request, Article $article): JsonResponse
    {
        // Member tidak bisa mengedit artikel setelah diajukan; admin dan super-admin bisa mengedit semua artikel
        if ($this->isOnlyMember($request->user())) {
            abort(403, 'Artikel yang dibuat member tidak dapat diedit setelah diajukan.');
        }

        $data = $request->validated();
        if (empty($data['link_url']) && ! empty($article->slug)) {
            $cat = $data['category'] ?? $article->category ?? 'kebijakan';
            $data['link_url'] = '/artikel/' . $cat . '/' . ($data['slug'] ?? $article->slug);
        }

        $wasPublished = $article->status === 'terbit';
        $isAdminOrSuperAdmin = $request->user()?->hasAnyRole(['admin', 'super-admin']) ?? false;

        // Issue #125: Artikel "by member" berstatus ditolak yang diedit admin/super-admin dikonversi ke artikel reguler.
        if ($isAdminOrSuperAdmin && $article->is_by_member && $article->status === 'ditolak') {
            $data['is_by_member'] = false;
            if (($data['status'] ?? $article->status) === 'ditolak') {
                $data['status'] = 'draf';
            }
        }

        $newStatus = $data['status'] ?? $article->status;
        $isPublishing = $newStatus === 'terbit' && ! $wasPublished;
        $shouldPush = $request->has('send_push_notification')
            ? ($request->boolean('send_push_notification') && $newStatus === 'terbit')
            : $isPublishing;
        $hasRelatedTokohs = array_key_exists('related_tokoh_ids', $data);
        $tokohIds = $hasRelatedTokohs ? (array) ($data['related_tokoh_ids'] ?? []) : null;
        $hasTags = array_key_exists('tag_ids', $data) || array_key_exists('new_tags', $data);
        $tagIds = $hasTags
            ? $this->resolveTagIdsWithNew((array) ($data['tag_ids'] ?? []), (array) ($data['new_tags'] ?? []))
            : null;
        unset($data['send_push_notification'], $data['related_tokoh_ids'], $data['tag_ids'], $data['new_tags']);

        if ($newStatus !== 'terbit') {
            $data['is_hero'] = false;
            $data['hero_order'] = null;
            $data['show_in_running_text'] = false;
            $data['running_text_order'] = null;
            $data['show_in_top_rank'] = false;
            $data['top_rank_order'] = null;
        }

        // Tangkap slug & judul sebelum updateModel() memanggil update()/syncOriginal() agar
        // sinkronisasi ke isf_letters tidak gagal mencari record lama dan tidak menduplikasi artikel saat slug diubah.
        $oldSlug = $article->slug;
        $res = $this->updateModel($article, $data);
        $articleWasChanged = $article->wasChanged();
        $this->resequenceTopNews();
        $this->resequenceRunningTexts();
        $this->resequenceTopRanks();

        $article->refresh();

        ArticleTokohSyncService::syncFromArticle($article, $tokohIds);
        if ($hasTags && $tagIds !== null) {
            $article->tags()->sync($tagIds);
        }
        IsfCacheService::clearAll();

        if (! $articleWasChanged && $hasRelatedTokohs) {
            ActivityLogService::recordCustom(
                'artikel',
                'Artikel',
                'updated',
                'memperbarui artikel',
                $article,
                $article->title,
                $article->category,
                'Kategori: '.($article->category ?: 'Kebijakan').' · Diubah: sosok terkait',
                $article->status,
                $article->status === 'terbit' ? $article->publicUrl() : '/cms/artikel/'.$article->id.'/edit',
            );
        }

        // Sinkronkan perubahan status/konten artikel member ke tabel isf_letters jika ada
        if ($article->is_by_member || ! empty($oldSlug)) {
            $matchingLetter = Letter::where('slug', $oldSlug ?: $article->slug)->first();
            if ($matchingLetter) {
                $modStatus = $article->status === 'terbit'
                    ? 'disetujui'
                    : ($article->status === 'ditolak' ? 'ditolak' : 'pending');
                ActivityLogService::withoutLogging(fn () => $matchingLetter->update([
                    'slug' => $article->slug,
                    'title' => \Illuminate\Support\Str::limit((string) $article->title, 300, ''),
                    'category' => $article->category ?? $matchingLetter->category,
                    'subcategory' => $article->subcategory,
                    'summary' => $article->summary,
                    'body' => $article->body ?? $matchingLetter->body,
                    'is_hidden' => (bool) $article->is_hidden,
                    'status' => $article->status === 'terbit' ? 'terbit' : 'draft',
                    'moderation_status' => $modStatus,
                    'published_at' => $article->status === 'terbit' ? ($article->published_at ?? now()) : $matchingLetter->published_at,
                    'moderated_at' => in_array($modStatus, ['disetujui', 'ditolak'], true) ? ($matchingLetter->moderated_at ?? now()) : $matchingLetter->moderated_at,
                    'moderated_by' => in_array($modStatus, ['disetujui', 'ditolak'], true) ? ($matchingLetter->moderated_by ?? $request->user()?->id) : $matchingLetter->moderated_by,
                ]));
            }
        }

        if ($shouldPush) {
            $this->dispatchArticlePush($article);
        }

        // Jika artikel member baru saja diterbitkan (sebelumnya belum terbit)
        if ($article->is_by_member && $article->user_id && $article->status === 'terbit' && ! $wasPublished) {
            $author = \App\Models\User::find($article->user_id);
            if ($author) {
                app(\App\Services\IsfPushNotificationService::class)->sendToUser(
                    $author,
                    'Naskah Anda Telah Terbit!',
                    'Naskah "' . $article->title . '" telah disetujui dewan redaksi dan terbit di Indonesia Strategy Forum.',
                    url($article->link_url ?? ('/artikel/' . ($article->category ?? 'kebijakan') . '/' . $article->slug))
                );
            }
        }

        return response()->json([
            'data' => $article->fresh(['tags' => fn ($q) => $q->select('isf_tags.id', 'name', 'slug')]),
        ]);
    }

    public function setHero(\Illuminate\Http\Request $request, Article $article): JsonResponse
    {
        if ($this->isOnlyMember($request->user())) {
            abort(403, 'Hanya tim redaksi yang berwenang menetapkan artikel Top News.');
        }

        $action = $request->input('action');
        $order = $request->input('order');

        if ($action !== 'off') {
            if ($rejected = $this->ensureArticleCanBeFeatured($article, 'Top News Beranda')) {
                return $rejected;
            }
        }

        if ($action === 'off') {
            $article->update([
                'is_hero' => false,
                'hero_order' => null,
            ]);
            $this->resequenceTopNews();
            IsfCacheService::clearBeranda();

            return response()->json([
                'success' => true,
                'message' => 'Artikel berhasil dilepas dari Top News Beranda.',
                'live_id' => $this->liveId(),
                'top_news_count' => Article::where('is_hero', true)->count(),
                'data' => $article->fresh(),
            ]);
        }

        if ($order !== null) {
            if (! $article->is_hero && Article::where('is_hero', true)->count() >= 3) {
                return response()->json([
                    'success' => false,
                    'message' => 'Maksimal 3 Top News. Harap nonaktifkan salah satu yang dipilih terlebih dahulu.',
                ], 422);
            }

            $targetOrder = max(1, min(3, (int) $order));
            $oldOrder = $article->hero_order;

            if ($oldOrder && $oldOrder !== $targetOrder) {
                if ($targetOrder < $oldOrder) {
                    Article::where('id', '!=', $article->id)
                        ->where('is_hero', true)
                        ->whereBetween('hero_order', [$targetOrder, $oldOrder - 1])
                        ->increment('hero_order');
                } else {
                    Article::where('id', '!=', $article->id)
                        ->where('is_hero', true)
                        ->whereBetween('hero_order', [$oldOrder + 1, $targetOrder])
                        ->decrement('hero_order');
                }
            } elseif (! $article->is_hero) {
                Article::where('id', '!=', $article->id)
                    ->where('is_hero', true)
                    ->where('hero_order', '>=', $targetOrder)
                    ->increment('hero_order');
            }

            $article->update([
                'is_hero' => true,
                'hero_order' => $targetOrder,
                'status' => 'terbit',
                'published_at' => $article->published_at ?? now()->format('Y-m-d'),
            ]);
            $this->resequenceTopNews();
            IsfCacheService::clearBeranda();

            $fresh = $article->fresh();

            return response()->json([
                'success' => true,
                'message' => "Urutan Top News berhasil diubah ke Top News {$fresh->hero_order}.",
                'live_id' => $this->liveId(),
                'top_news_count' => Article::where('is_hero', true)->count(),
                'data' => $fresh,
            ]);
        }

        if ($article->is_hero) {
            $article->update([
                'is_hero' => false,
                'hero_order' => null,
            ]);
            $this->resequenceTopNews();
            IsfCacheService::clearBeranda();

            return response()->json([
                'success' => true,
                'message' => 'Artikel berhasil dilepas dari Top News Beranda.',
                'live_id' => $this->liveId(),
                'top_news_count' => Article::where('is_hero', true)->count(),
                'data' => $article->fresh(),
            ]);
        }

        $currentCount = Article::where('is_hero', true)->count();
        if ($currentCount >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 3 Top News. Harap nonaktifkan salah satu yang dipilih terlebih dahulu.',
            ], 422);
        }

        $article->update([
            'is_hero' => true,
            'hero_order' => $currentCount + 1,
            'status' => 'terbit',
            'published_at' => $article->published_at ?? now()->format('Y-m-d'),
        ]);
        $this->resequenceTopNews();
        IsfCacheService::clearBeranda();

        $fresh = $article->fresh();

        return response()->json([
            'success' => true,
            'message' => "Artikel berhasil ditambahkan ke Top News {$fresh->hero_order}.",
            'live_id' => $this->liveId(),
            'top_news_count' => Article::where('is_hero', true)->count(),
            'data' => $fresh,
        ]);
    }

    /**
     * Tolak penayangan Top News / Running Text / Top Artikel untuk artikel berstatus hide, draf/draft, atau ditolak.
     */
    protected function ensureArticleCanBeFeatured(Article $article, string $featureLabel): ?JsonResponse
    {
        if ($article->is_hidden || $article->status !== 'terbit') {
            return response()->json([
                'success' => false,
                'message' => "Artikel yang berstatus draft, ditolak, atau disembunyikan (hide) tidak dapat ditayangkan pada {$featureLabel}.",
            ], 422);
        }

        return null;
    }

    /**
     * Resequence Top News order sequentially (1..N, max 3) without any gaps.
     */
    protected function resequenceTopNews(): void
    {
        ActivityLogService::withoutLogging(function () {
            $articles = Article::where('is_hero', true)
                ->orderByRaw('CASE WHEN hero_order IS NULL THEN 99 ELSE hero_order END ASC')
                ->orderByDesc('updated_at')
                ->orderByDesc('created_at')
                ->orderBy('id', 'asc')
                ->get();

            $index = 1;
            foreach ($articles as $art) {
                if ($index > 3) {
                    $art->update([
                        'is_hero' => false,
                        'hero_order' => null,
                    ]);
                } else {
                    if ($art->hero_order !== $index) {
                        $art->update(['hero_order' => $index]);
                    }
                    $index++;
                }
            }
        });
    }

    /**
     * Resequence running text order sequentially (1..N, max 5) without any gaps.
     */
    protected function resequenceRunningTexts(): void
    {
        ActivityLogService::withoutLogging(function () {
            $articles = Article::where('show_in_running_text', true)
                ->orderByRaw('CASE WHEN running_text_order IS NULL THEN 999 ELSE running_text_order END ASC')
                ->orderBy('id', 'asc')
                ->get();

            $index = 1;
            foreach ($articles as $art) {
                if ($index > 5) {
                    $art->update([
                        'show_in_running_text' => false,
                        'running_text_order' => null,
                    ]);
                } else {
                    if ($art->running_text_order !== $index) {
                        $art->update(['running_text_order' => $index]);
                    }
                    $index++;
                }
            }
        });
    }

    /**
     * Resequence top rank order sequentially (1..N, max 3) without any gaps.
     */
    protected function resequenceTopRanks(): void
    {
        ActivityLogService::withoutLogging(function () {
            $articles = Article::where('show_in_top_rank', true)
                ->orderByRaw('CASE WHEN top_rank_order IS NULL THEN 999 ELSE top_rank_order END ASC')
                ->orderBy('id', 'asc')
                ->get();

            $index = 1;
            foreach ($articles as $art) {
                if ($index > 3) {
                    $art->update([
                        'show_in_top_rank' => false,
                        'top_rank_order' => null,
                    ]);
                } else {
                    if ($art->top_rank_order !== $index) {
                        $art->update(['top_rank_order' => $index]);
                    }
                    $index++;
                }
            }
        });
    }

    /**
     * Toggle / Atur Urutan Teks Berjalan (Running Text) — maksimal 5 artikel aktif.
     */
    public function toggleRunningText(\Illuminate\Http\Request $request, Article $article): JsonResponse
    {
        if ($this->isOnlyMember($request->user())) {
            abort(403, 'Hanya tim redaksi yang berwenang mengatur running text.');
        }

        $action = $request->input('action');
        $order = $request->input('order');

        if ($action !== 'off') {
            if ($rejected = $this->ensureArticleCanBeFeatured($article, 'Running Text')) {
                return $rejected;
            }
        }

        if ($action === 'off') {
            $article->update([
                'show_in_running_text' => false,
                'running_text_order' => null,
            ]);
            $this->resequenceRunningTexts();
            IsfCacheService::clearBeranda();

            return response()->json([
                'success' => true,
                'message' => 'Artikel berhasil dilepas dari Running Text.',
                'data' => $article->fresh(),
                'running_text_count' => Article::where('show_in_running_text', true)->count(),
            ]);
        }

        if ($order !== null) {
            $targetOrder = max(1, min(5, (int) $order));
            $oldOrder = $article->running_text_order;

            if ($oldOrder && $oldOrder !== $targetOrder) {
                if ($targetOrder < $oldOrder) {
                    Article::where('id', '!=', $article->id)
                        ->where('show_in_running_text', true)
                        ->whereBetween('running_text_order', [$targetOrder, $oldOrder - 1])
                        ->increment('running_text_order');
                } else {
                    Article::where('id', '!=', $article->id)
                        ->where('show_in_running_text', true)
                        ->whereBetween('running_text_order', [$oldOrder + 1, $targetOrder])
                        ->decrement('running_text_order');
                }
            }

            $article->update([
                'show_in_running_text' => true,
                'running_text_order' => $targetOrder,
            ]);
            $this->resequenceRunningTexts();
            IsfCacheService::clearBeranda();

            return response()->json([
                'success' => true,
                'message' => "Urutan Running Text berhasil diubah ke Running Text {$article->fresh()->running_text_order}.",
                'data' => $article->fresh(),
                'running_text_count' => Article::where('show_in_running_text', true)->count(),
            ]);
        }

        // Toggle biasa (jika sudah aktif -> nonaktifkan; jika belum -> aktifkan ke slot kosong)
        if ($article->show_in_running_text) {
            $article->update([
                'show_in_running_text' => false,
                'running_text_order' => null,
            ]);
            $this->resequenceRunningTexts();
            IsfCacheService::clearBeranda();

            return response()->json([
                'success' => true,
                'message' => 'Artikel berhasil dilepas dari Running Text.',
                'data' => $article->fresh(),
                'running_text_count' => Article::where('show_in_running_text', true)->count(),
            ]);
        }

        $currentCount = Article::where('show_in_running_text', true)->count();
        if ($currentCount >= 5) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 5 running text. Harap nonaktifkan salah satu yang dipilih terlebih dahulu.',
            ], 422);
        }

        $nextOrder = $currentCount + 1;

        $article->update([
            'show_in_running_text' => true,
            'running_text_order' => $nextOrder,
        ]);
        $this->resequenceRunningTexts();
        IsfCacheService::clearBeranda();

        return response()->json([
            'success' => true,
            'message' => "Artikel berhasil ditambahkan ke Running Text {$article->fresh()->running_text_order}.",
            'data' => $article->fresh(),
            'running_text_count' => Article::where('show_in_running_text', true)->count(),
        ]);
    }

    /**
     * Toggle / Atur Urutan Top Artikel (Top Rank) — maksimal 3 artikel aktif.
     */
    public function toggleTopRank(\Illuminate\Http\Request $request, Article $article): JsonResponse
    {
        if ($this->isOnlyMember($request->user())) {
            abort(403, 'Hanya tim redaksi yang berwenang mengatur Top Artikel.');
        }

        $action = $request->input('action');
        $order = $request->input('order');

        if ($action !== 'off') {
            if ($rejected = $this->ensureArticleCanBeFeatured($article, 'Top Artikel')) {
                return $rejected;
            }
        }

        if ($action === 'off') {
            $article->update([
                'show_in_top_rank' => false,
                'top_rank_order' => null,
            ]);
            $this->resequenceTopRanks();
            IsfCacheService::clearBeranda();

            return response()->json([
                'success' => true,
                'message' => 'Artikel berhasil dilepas dari Top Artikel.',
                'data' => $article->fresh(),
                'top_rank_count' => Article::where('show_in_top_rank', true)->count(),
            ]);
        }

        if ($order !== null) {
            $targetOrder = max(1, min(3, (int) $order));
            $oldOrder = $article->top_rank_order;

            if ($oldOrder && $oldOrder !== $targetOrder) {
                if ($targetOrder < $oldOrder) {
                    Article::where('id', '!=', $article->id)
                        ->where('show_in_top_rank', true)
                        ->whereBetween('top_rank_order', [$targetOrder, $oldOrder - 1])
                        ->increment('top_rank_order');
                } else {
                    Article::where('id', '!=', $article->id)
                        ->where('show_in_top_rank', true)
                        ->whereBetween('top_rank_order', [$oldOrder + 1, $targetOrder])
                        ->decrement('top_rank_order');
                }
            }

            $article->update([
                'show_in_top_rank' => true,
                'top_rank_order' => $targetOrder,
            ]);
            $this->resequenceTopRanks();
            IsfCacheService::clearBeranda();

            return response()->json([
                'success' => true,
                'message' => "Peringkat Top Artikel berhasil diubah ke Top Artikel {$article->fresh()->top_rank_order}.",
                'data' => $article->fresh(),
                'top_rank_count' => Article::where('show_in_top_rank', true)->count(),
            ]);
        }

        if ($article->show_in_top_rank) {
            $article->update([
                'show_in_top_rank' => false,
                'top_rank_order' => null,
            ]);
            $this->resequenceTopRanks();
            IsfCacheService::clearBeranda();

            return response()->json([
                'success' => true,
                'message' => 'Artikel berhasil dilepas dari Top Artikel.',
                'data' => $article->fresh(),
                'top_rank_count' => Article::where('show_in_top_rank', true)->count(),
            ]);
        }

        $currentCount = Article::where('show_in_top_rank', true)->count();
        if ($currentCount >= 3) {
            return response()->json([
                'success' => false,
                'message' => 'Maksimal 3 Top Artikel. Harap nonaktifkan salah satu yang dipilih terlebih dahulu.',
            ], 422);
        }

        $nextOrder = $currentCount + 1;

        $article->update([
            'show_in_top_rank' => true,
            'top_rank_order' => $nextOrder,
        ]);
        $this->resequenceTopRanks();
        IsfCacheService::clearBeranda();

        return response()->json([
            'success' => true,
            'message' => "Artikel berhasil ditambahkan ke Top Artikel {$article->fresh()->top_rank_order}.",
            'data' => $article->fresh(),
            'top_rank_count' => Article::where('show_in_top_rank', true)->count(),
        ]);
    }

    public function destroy(\Illuminate\Http\Request $request, Article $article): Response
    {
        // Member tidak bisa menghapus artikel; admin dan super-admin bisa
        if ($this->isOnlyMember($request->user())) {
            abort(403, 'Anda tidak memiliki hak untuk menghapus artikel ini.');
        }

        $wasHero = (bool) $article->is_hero;
        $wasRunningText = (bool) $article->show_in_running_text;
        $wasTopRank = (bool) $article->show_in_top_rank;
        $slug = $article->slug;
        $isByMember = (bool) $article->is_by_member;

        ArticleTokohSyncService::detachArticleFromAllTokohs($article);

        $res = $this->destroyModel($article);

        if ($isByMember && $slug) {
            ActivityLogService::withoutLogging(fn () => Letter::where('slug', $slug)->delete());
        }

        if ($wasHero) {
            $this->resequenceTopNews();
        }
        if ($wasRunningText) {
            $this->resequenceRunningTexts();
        }
        if ($wasTopRank) {
            $this->resequenceTopRanks();
        }

        return $res;
    }

    public function batch(\Illuminate\Http\Request $request): JsonResponse
    {
        $user = $request->user();
        $isOnlyMember = $this->isOnlyMember($user);

        $validated = $request->validate([
            'action' => ['required', 'string', 'in:delete,move_category'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:isf_articles,id'],
            'category' => ['required_if:action,move_category', 'nullable', 'string', 'max:100'],
            'subcategory' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validated['action'] === 'delete' && $isOnlyMember) {
            abort(403, 'Anda tidak memiliki hak untuk menghapus artikel ini.');
        }

        $query = Article::query()->whereIn('id', $validated['ids']);
        if ($isOnlyMember) {
            $query->where('user_id', $user->id);
        }

        $items = $query->get();
        if ($items->isEmpty()) {
            return response()->json(['message' => 'Tidak ada artikel yang dipilih.'], 422);
        }

        if ($validated['action'] === 'delete') {
            $wasHero = false;
            $wasRunningText = false;
            $wasTopRank = false;
            foreach ($items as $article) {
                if ($article->is_hero) {
                    $wasHero = true;
                }
                if ($article->show_in_running_text) {
                    $wasRunningText = true;
                }
                if ($article->show_in_top_rank) {
                    $wasTopRank = true;
                }
                $slug = $article->slug;
                $isByMember = (bool) $article->is_by_member;
                ArticleTokohSyncService::detachArticleFromAllTokohs($article);
                $article->delete();
                if ($isByMember && $slug) {
                    Letter::where('slug', $slug)->delete();
                }
            }
            if ($wasHero) {
                $this->resequenceTopNews();
            }
            if ($wasRunningText) {
                $this->resequenceRunningTexts();
            }
            if ($wasTopRank) {
                $this->resequenceTopRanks();
            }
            IsfCacheService::clearAll();

            return response()->json([
                'message' => "{$items->count()} artikel berhasil dihapus.",
                'affected' => $items->count(),
            ]);
        }

        $newCategory = strtolower(trim((string) $validated['category']));
        $newSubcategory = isset($validated['subcategory']) && trim((string) $validated['subcategory']) !== ''
            ? strtolower(trim((string) $validated['subcategory']))
            : null;

        foreach ($items as $article) {
            $article->update([
                'category' => $newCategory,
                'subcategory' => $newSubcategory,
            ]);
            if ($article->is_by_member && $article->slug) {
                Letter::where('slug', $article->slug)->update([
                    'category' => $newCategory,
                    'subcategory' => $newSubcategory,
                ]);
            }
        }

        IsfCacheService::clearAll();

        return response()->json([
            'message' => "Kategori untuk {$items->count()} artikel berhasil diperbarui.",
            'affected' => $items->count(),
        ]);
    }

    protected function dispatchArticlePush(Article $article): void
    {
        try {
            $pushService = app(\App\Services\IsfPushNotificationService::class);
            $url = url($article->link_url ?? ('/artikel/' . ($article->category ?? 'kebijakan') . '/' . $article->slug));
            $pushService->broadcast(
                title: 'Warta Baru: ' . $article->title,
                body: $article->summary ?: 'Analisis kebijakan strategis terbaru telah terbit di Indonesia Strategy Forum.',
                url: $url,
                data: [
                    'type' => 'article',
                    'id' => $article->id,
                    'slug' => $article->slug,
                    'category' => $article->category,
                ]
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal mengirim push notifikasi artikel: ' . $e->getMessage());
        }
    }
}
