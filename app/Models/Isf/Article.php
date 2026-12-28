<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use App\Support\IsfRubrik;
use Illuminate\Database\Eloquent\Model;

/**
 * Artikel — Beranda hero / Terkini, Isu Terpopuler.
 */
class Article extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /** @var string[] */
    public static array $mediaUrlFields = ['image_url', 'author_avatar', 'expert_avatar'];

    /** @var string[] */
    public static array $mediaEmbeddedFields = ['body'];

    protected $table = 'isf_articles';

    protected $fillable = [
        'user_id',
        'slug',
        'title',
        'category',
        'subcategory',
        'published_at',
        'summary',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'body',
        'author_name',
        'author_role',
        'author_avatar',
        'reading_minutes',
        'image_alt',
        'image_url',
        'link_url',
        'baca_juga_article_ids',
        'fact_blocks',
        'is_hero',
        'hero_order',
        'is_expert_opinion',
        'expert_name',
        'expert_title',
        'expert_avatar',
        'show_in_terkini',
        'show_in_running_text',
        'running_text_order',
        'show_in_top_rank',
        'top_rank_order',
        'is_popular',
        'popular_rank',
        'status',
        'is_by_member',
        'is_hidden',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'published_at' => 'date:Y-m-d',
            'reading_minutes' => 'integer',
            'baca_juga_article_ids' => 'array',
            'fact_blocks' => 'array',
            'is_hero' => 'boolean',
            'hero_order' => 'integer',
            'is_expert_opinion' => 'boolean',
            'show_in_terkini' => 'boolean',
            'show_in_running_text' => 'boolean',
            'running_text_order' => 'integer',
            'show_in_top_rank' => 'boolean',
            'top_rank_order' => 'integer',
            'is_popular' => 'boolean',
            'popular_rank' => 'integer',
            'is_by_member' => 'boolean',
            'is_hidden' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $article): void {
            if ($article->is_hidden || $article->status !== 'terbit') {
                $article->is_hero = false;
                $article->hero_order = null;
                $article->show_in_running_text = false;
                $article->running_text_order = null;
                $article->show_in_top_rank = false;
                $article->top_rank_order = null;
            }
        });
    }

    /**
     * Rapikan nomor urut 1..N pada Top News, Running Text, dan Top Artikel setelah ada pelepasan/hide/draf.
     */
    public static function resequencePrioritySlots(): void
    {
        $heroIds = static::query()
            ->where('is_hero', true)
            ->orderByRaw('CASE WHEN hero_order IS NULL THEN 99 ELSE hero_order END ASC')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->pluck('id');
        foreach ($heroIds as $idx => $id) {
            if ($idx < 3) {
                static::query()->whereKey($id)->update(['hero_order' => $idx + 1]);
            } else {
                static::query()->whereKey($id)->update(['is_hero' => false, 'hero_order' => null]);
            }
        }

        $rtIds = static::query()
            ->where('show_in_running_text', true)
            ->orderByRaw('CASE WHEN running_text_order IS NULL THEN 999 ELSE running_text_order END ASC')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->pluck('id');
        foreach ($rtIds as $idx => $id) {
            if ($idx < 5) {
                static::query()->whereKey($id)->update(['running_text_order' => $idx + 1]);
            } else {
                static::query()->whereKey($id)->update(['show_in_running_text' => false, 'running_text_order' => null]);
            }
        }

        $trIds = static::query()
            ->where('show_in_top_rank', true)
            ->orderByRaw('CASE WHEN top_rank_order IS NULL THEN 999 ELSE top_rank_order END ASC')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->pluck('id');
        foreach ($trIds as $idx => $id) {
            if ($idx < 3) {
                static::query()->whereKey($id)->update(['top_rank_order' => $idx + 1]);
            } else {
                static::query()->whereKey($id)->update(['show_in_top_rank' => false, 'top_rank_order' => null]);
            }
        }
    }

    /**
     * Penulis artikel jika dibuat oleh member teregistrasi.
     */
    public function authorUser(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function scopeVisiblePublic(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(function (\Illuminate\Database\Eloquent\Builder $q) {
            $q->where($this->qualifyColumn('is_hidden'), false)
                ->orWhereNull($this->qualifyColumn('is_hidden'));
        });
    }

    /**
     * Profil sosok terkait yang ditautkan pada artikel ini (relasi dua arah).
     */
    public function relatedTokohs(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Tokoh::class, 'isf_article_tokoh', 'article_id', 'tokoh_id')
            ->withTimestamps()
            ->orderBy('isf_article_tokoh.id');
    }

    /**
     * Tags topik artikel (relasi many-to-many isf_article_tag).
     */
    public function tags(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'isf_article_tag', 'article_id', 'tag_id')
            ->withTimestamps()
            ->orderBy('isf_tags.order')
            ->orderBy('isf_tags.name');
    }

    public function scopeWithPublicTags($query)
    {
        return $query->with(['tags' => function ($q) {
            $q->terbit()->select('isf_tags.id', 'name', 'slug', 'status');
        }]);
    }

    /**
     * @return array<int, array{id: int, name: string, slug: string}>
     */
    public function publicTagsPayload(): array
    {
        $collection = $this->relationLoaded('tags')
            ? $this->tags->filter(fn (Tag $tag) => $tag->status === 'terbit')
            : $this->tags()->terbit()->select('isf_tags.id', 'name', 'slug', 'status')->get();

        return $collection->map(fn (Tag $tag) => [
            'id' => (int) $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
        ])->values()->all();
    }

    /**
     * Eager load relasi Sosok Terkait yang berstatus terbit secara ringkas.
     */
    public function scopeWithPublicRelatedTokohs($query)
    {
        return $query->with(['relatedTokohs' => function ($q) {
            $q->terbit()->select('isf_tokohs.id', 'slug', 'name', 'position', 'photo_url', 'status');
        }]);
    }

    /**
     * Daftar ringkas Sosok Terkait yang sudah terbit untuk tampilan publik (kartu & detail artikel).
     *
     * @return array<int, array{id: int, name: string, slug: string, position: string, photoUrl: string|null, to: string}>
     */
    public function publicRelatedTokohsPayload(): array
    {
        $collection = $this->relationLoaded('relatedTokohs')
            ? $this->relatedTokohs->filter(fn (Tokoh $t) => $t->status === 'terbit')
            : $this->relatedTokohs()->terbit()->select('isf_tokohs.id', 'slug', 'name', 'position', 'photo_url', 'status')->get();

        return $collection->map(fn (Tokoh $t) => [
            'id' => (int) $t->id,
            'name' => $t->name,
            'slug' => $t->slug,
            'position' => $t->position ?? '',
            'photoUrl' => $t->photo_url ?: null,
            'to' => '/sosok/' . $t->slug,
        ])->values()->all();
    }

    /**
     * Daftar ringkas artikel "Baca Juga" (disisipkan di antara paragraf 2 dan 3 pada detail artikel).
     *
     * @return array<int, array{id: int, title: string, slug: string, category: string, to: string}>
     */
    public function publicBacaJugaPayload(): array
    {
        $ids = collect(is_array($this->baca_juga_article_ids) ? $this->baca_juga_article_ids : [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0 && $id !== (int) $this->id)
            ->unique()
            ->take(1)
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $articles = static::query()
            ->terbit()
            ->visiblePublic()
            ->whereIn('id', $ids->all())
            ->get(['id', 'slug', 'title', 'category', 'link_url'])
            ->keyBy('id');

        return $ids
            ->map(function (int $id) use ($articles) {
                /** @var Article|null $item */
                $item = $articles->get($id);
                if (! $item) {
                    return null;
                }

                return [
                    'id' => (int) $item->id,
                    'title' => $item->title,
                    'slug' => $item->slug,
                    'category' => $item->category,
                    'to' => $item->publicUrl(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Kategori publik artikel (politik | hukum | kebijakan); nilai lama ruu/ekonomi ikut dipetakan.
     */
    public function categoryKey(): ?string
    {
        return IsfRubrik::resolve($this->category);
    }

    /**
     * Label kategori untuk kicker kartu (mis. "HUKUM") = kategori yang dipilih di CMS.
     */
    public function categoryLabel(): string
    {
        $key = $this->categoryKey();

        return mb_strtoupper($key ? IsfRubrik::label($key) : ((string) $this->category ?: 'Analisis'));
    }

    /**
     * Path halaman detail artikel: /artikel/{kategori}/{slug} (mis. /artikel/hukum/{slug}).
     */
    public function detailPath(): string
    {
        if (! $this->slug) {
            return '/beranda';
        }

        $category = $this->categoryKey();
        if (! $category) {
            $raw = strtolower(trim((string) $this->category));
            if ($raw === '' || ! preg_match('/^[a-z0-9-]+$/', $raw)) {
                return '/beranda';
            }
            $category = $raw;
        }

        return IsfRubrik::path($category) . '/' . $this->slug;
    }

    /**
     * Public URL of the article.
     *
     * Uses the CMS `link_url` override when set, except legacy `/isu/...` and
     * `/artikel/...` links (those resolve to the detail page) — otherwise detailPath().
     */
    public function publicUrl(): string
    {
        $link = trim((string) $this->link_url);

        if ($link !== '' && $link !== '/isu' && ! str_starts_with($link, '/isu/') && ! str_starts_with($link, '/artikel/')) {
            return $link;
        }

        return $this->detailPath();
    }

    /**
     * Top News articles ordered for Beranda (max 3: slot 1 main + slots 2 & 3 secondary).
     */
    public static function currentTopNews(int $limit = 3): \Illuminate\Database\Eloquent\Collection
    {
        return static::query()
            ->terbit()
            ->visiblePublic()
            ->where('is_hero', true)
            ->orderByRaw('CASE WHEN hero_order IS NULL THEN 99 ELSE hero_order END ASC')
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The published Beranda hero article (Top News #1).
     */
    public static function currentHero(): ?self
    {
        return static::currentTopNews(1)->first();
    }
}
