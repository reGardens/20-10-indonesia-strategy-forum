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
        'politisi' => 'Politisi',
        'akademisi' => 'Akademisi',
        'pengamat' => 'Pengamat',
        'aktivis' => 'Aktivis',
        'tokoh-masyarakat' => 'Tokoh Masyarakat',
    ];

    public const RESERVED_CATEGORIES = [
        'politisi',
        'akademisi',
        'pengamat',
        'aktivis',
        'tokoh-masyarakat',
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
        ];
    }

    public function reviews(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TokohReview::class, 'tokoh_id');
    }

    /**
     * Daftar slug kategori lembaga milik tokoh (unik, lowercase), fallback ke role_category.
     *
     * @return string[]
     */
    public function resolvedRoleCategories(): array
    {
        $items = is_array($this->role_categories) ? $this->role_categories : [];
        $normalized = [];

        foreach ($items as $item) {
            $slug = strtolower(trim((string) $item));
            if ($slug !== '' && ! in_array($slug, $normalized, true)) {
                $normalized[] = $slug;
            }
        }

        $primary = strtolower(trim((string) ($this->role_category ?? '')));
        if ($primary !== '' && ! in_array($primary, $normalized, true)) {
            if (empty($normalized)) {
                $normalized[] = $primary;
            }
        }

        return ! empty($normalized) ? $normalized : ['politisi'];
    }

    /**
     * Label manusiawi terurut untuk setiap kategori lembaga tokoh.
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
     * Scope to filter by role category (supports primary column & role_categories JSON array).
     */
    public function scopeRoleCategory(Builder $query, ?string $category): Builder
    {
        if (! $category || $category === 'semua') {
            return $query;
        }

        $term = strtolower(trim($category));

        return $query->where(function (Builder $q) use ($term) {
            $q->where('role_category', $term)
                ->orWhereJsonContains('role_categories', $term);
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
