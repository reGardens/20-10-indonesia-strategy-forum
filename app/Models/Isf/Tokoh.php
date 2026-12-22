<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tokoh — "Profil & Tokoh Pekan Ini" serta Rubrik Sosok (/sosok).
 */
class Tokoh extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /** @var string[] */
    public static array $mediaUrlFields = ['photo_url'];

    protected $table = 'isf_tokohs';

    public const ROLE_CATEGORIES = [
        'eksekutif-birokrat' => 'Eksekutif & Birokrat',
        'legislatif-politisi' => 'Legislatif & Politisi',
        'hukum-yudikatif' => 'Hukum & Yudikatif',
        'akademisi-pakar' => 'Akademisi & Pakar',
        'ekonom-pelaku-usaha' => 'Ekonom & Pelaku Usaha',
        'aktivis-masyarakat-sipil' => 'Aktivis & Masyarakat Sipil',
        'tokoh-masyarakat-agama' => 'Tokoh Masyarakat & Agama',
    ];

    public const RESERVED_CATEGORIES = [
        'eksekutif-birokrat',
        'legislatif-politisi',
        'hukum-yudikatif',
        'akademisi-pakar',
        'ekonom-pelaku-usaha',
        'aktivis-masyarakat-sipil',
        'tokoh-masyarakat-agama',
        'politisi',
        'akademisi',
        'pengamat',
        'aktivis',
        'tokoh-masyarakat',
        'eksekutif',
        'legislatif',
        'yudikatif',
        'pakar',
    ];

    public const CATEGORY_ALIASES = [
        'eksekutif' => 'eksekutif-birokrat',
        'politisi' => 'legislatif-politisi',
        'legislatif' => 'legislatif-politisi',
        'yudikatif' => 'hukum-yudikatif',
        'hukum' => 'hukum-yudikatif',
        'akademisi' => 'akademisi-pakar',
        'pakar' => 'akademisi-pakar',
        'pengamat' => 'akademisi-pakar',
        'ekonom' => 'ekonom-pelaku-usaha',
        'pengusaha' => 'ekonom-pelaku-usaha',
        'aktivis' => 'aktivis-masyarakat-sipil',
        'tokoh-masyarakat' => 'tokoh-masyarakat-agama',
    ];

    protected $fillable = [
        'slug',
        'name',
        'position',
        'role_category',
        'role_categories',
        'issues',
        'summary_analysis',
        'bio',
        'career_timeline',
        'education',
        'positions_history',
        'influence_score',
        'affiliations',
        'allies',
        'critics',
        'quotes',
        'controversies',
        'aliases',
        'photo_alt',
        'photo_url',
        'photo_focal',
        'stats',
        'skor_value',
        'skor_period',
        'skor_explanation',
        'matrix_columns',
        'matrix_rows',
        'related_articles',
        'calendar_year',
        'calendar_month',
        'calendar_events',
        'teaser',
        'is_featured',
        'is_influential_weekly',
        'show_in_politik',
        'status',
        'is_quick_created',
    ];

    protected function casts(): array
    {
        return [
            'role_categories' => 'array',
            'issues' => 'array',
            'career_timeline' => 'array',
            'education' => 'array',
            'positions_history' => 'array',
            'influence_score' => 'integer',
            'affiliations' => 'array',
            'allies' => 'array',
            'critics' => 'array',
            'quotes' => 'array',
            'controversies' => 'array',
            'aliases' => 'array',
            'photo_focal' => 'array',
            'stats' => 'array',
            'skor_value' => 'integer',
            'matrix_columns' => 'array',
            'matrix_rows' => 'array',
            'related_articles' => 'array',
            'calendar_year' => 'integer',
            'calendar_month' => 'integer',
            'calendar_events' => 'array',
            'is_featured' => 'boolean',
            'is_influential_weekly' => 'boolean',
            'show_in_politik' => 'boolean',
            'is_quick_created' => 'boolean',
        ];
    }

    public function reviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TokohReview::class, 'tokoh_id');
    }

    /**
     * Artikel yang menautkan profil tokoh ini melalui relasi dua arah `isf_article_tokoh`.
     */
    public function linkedArticles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Article::class, 'isf_article_tokoh', 'tokoh_id', 'article_id')
            ->withTimestamps();
    }

    /**
     * Relasi master Isu & Sektor Terkait (maks. 3 di form CMS Sosok).
     */
    public function relatedIssues(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(SosokIssue::class, 'isf_tokoh_issue', 'tokoh_id', 'issue_id')
            ->withTimestamps();
    }

    /**
     * Relasi master Kebijakan & Regulasi (Tab 2 Analisis ISF).
     */
    public function relatedPolicies(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(SosokPolicy::class, 'isf_tokoh_policy', 'tokoh_id', 'policy_id')
            ->withTimestamps();
    }

    /**
     * Sinkronisasi pivot `isf_tokoh_issue` berdasarkan daftar slug `issues`.
     *
     * @param  string[]  $slugs
     */
    public function syncIssuesPivot(array $slugs): void
    {
        $cleanSlugs = array_values(array_unique(array_filter(array_map(
            fn ($s) => strtolower(trim((string) $s)),
            $slugs
        ))));

        if (empty($cleanSlugs)) {
            $this->relatedIssues()->sync([]);

            return;
        }

        $ids = SosokIssue::query()->whereIn('slug', $cleanSlugs)->pluck('id')->all();
        $this->relatedIssues()->sync($ids);
    }

    /**
     * Daftar slug kategori sosok milik tokoh (maksimal 2: 1 Kategori Utama + 1 Kategori Tambahan opsional).
     *
     * @return string[]
     */
    public function resolvedRoleCategories(): array
    {
        $normalized = [];

        $primary = strtolower(trim((string) ($this->role_category ?? '')));
        if ($primary !== '') {
            $normalized[] = $primary;
        }

        $items = is_array($this->role_categories) ? $this->role_categories : [];
        foreach ($items as $item) {
            $slug = strtolower(trim((string) $item));
            if ($slug !== '' && ! in_array($slug, $normalized, true)) {
                $normalized[] = $slug;
            }
            if (count($normalized) >= 2) {
                break;
            }
        }

        return ! empty($normalized) ? array_slice($normalized, 0, 2) : ['legislatif-politisi'];
    }

    /**
     * Label manusiawi terurut untuk setiap kategori sosok tokoh (maksimal 2).
     *
     * @param  array<string, string>  $labelMap
     * @return string[]
     */
    public function roleCategoryLabels(array $labelMap = []): array
    {
        return array_map(
            fn (string $slug) => $labelMap[$slug]
                ?? self::ROLE_CATEGORIES[$slug]
                ?? ucwords(str_replace('-', ' ', $slug)),
            $this->resolvedRoleCategories()
        );
    }

    /**
     * @return string[]
     */
    public static function expandCategoryTerms(string $category): array
    {
        $term = strtolower(trim($category));
        if ($term === '') {
            return [];
        }

        $terms = [$term];
        if (isset(self::CATEGORY_ALIASES[$term])) {
            $terms[] = self::CATEGORY_ALIASES[$term];
        }
        foreach (self::CATEGORY_ALIASES as $legacy => $canonical) {
            if ($canonical === $term) {
                $terms[] = $legacy;
            }
        }

        return array_values(array_unique($terms));
    }

    /**
     * Scope to filter by role category (supports primary column & secondary role_categories JSON array).
     */
    public function scopeRoleCategory(Builder $query, ?string $category): Builder
    {
        if (! $category || $category === 'semua') {
            return $query;
        }

        $terms = self::expandCategoryTerms($category);

        return $query->where(function (Builder $q) use ($terms) {
            $q->whereIn('role_category', $terms);
            foreach ($terms as $term) {
                $q->orWhereJsonContains('role_categories', $term);
            }
        });
    }

    /**
     * Scope to filter by issue (e.g. ekonomi, hukum, pertahanan, politik).
     */
    public function scopeIssue(Builder $query, ?string $issue): Builder
    {
        if (! $issue || $issue === 'semua') {
            return $query;
        }

        $term = strtolower(trim($issue));

        return $query->where(function (Builder $q) use ($term) {
            $q->whereJsonContains('issues', $term)
              ->orWhere('summary_analysis', 'like', "%{$term}%")
              ->orWhere('position', 'like', "%{$term}%");
        });
    }

    /**
     * Scope to filter by starting alphabet letter (A-Z).
     */
    public function scopeAlphabet(Builder $query, ?string $letter): Builder
    {
        if (! $letter || $letter === 'semua' || strlen($letter) !== 1) {
            return $query;
        }

        return $query->where('name', 'like', strtoupper($letter) . '%');
    }

    /**
     * Scope for Tokoh Paling Berpengaruh Minggu Ini (Hero).
     */
    public function scopeInfluentialWeekly(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('is_featured', true)
              ->orWhere('is_influential_weekly', true);
        });
    }

    /**
     * The published "Sosok Pekan Ini".
     */
    public static function currentFeatured(): ?self
    {
        return static::query()->terbit()
            ->where('is_featured', true)
            ->first()
            ?? static::query()->terbit()->where('is_influential_weekly', true)->orderByDesc('id')->first()
            ?? static::query()->terbit()->orderByDesc('influence_score')->first();
    }
}
