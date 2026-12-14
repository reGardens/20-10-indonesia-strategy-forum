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
        'body',
        'author_name',
        'author_role',
        'author_avatar',
        'reading_minutes',
        'image_alt',
        'image_url',
        'link_url',
        'fact_blocks',
        'is_hero',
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
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'published_at' => 'date:Y-m-d',
            'reading_minutes' => 'integer',
            'fact_blocks' => 'array',
            'is_hero' => 'boolean',
            'is_expert_opinion' => 'boolean',
            'show_in_terkini' => 'boolean',
            'show_in_running_text' => 'boolean',
            'running_text_order' => 'integer',
            'show_in_top_rank' => 'boolean',
            'top_rank_order' => 'integer',
            'is_popular' => 'boolean',
            'popular_rank' => 'integer',
            'is_by_member' => 'boolean',
        ];
    }

    /**
     * Penulis artikel jika dibuat oleh member teregistrasi.
     */
    public function authorUser(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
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
     * The published Beranda hero article (latest published flagged one).
     */
    public static function currentHero(): ?self
    {
        return static::query()->terbit()->where('is_hero', true)
            ->orderByDesc('updated_at')->orderByDesc('created_at')->orderByDesc('id')->first();
    }
}
