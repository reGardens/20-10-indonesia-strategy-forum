<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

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

    /**
     * 9 taksonomi isu resmi ISF (Brief Teknis Direktori SOSOK ISF)
     * beserta kandidat slug pada tabel master `isf_sosok_issues`.
     */
    public const OFFICIAL_ISSUE_TAXONOMY = [
        'Politik' => ['politik'],
        'Hukum' => ['hukum', 'hukum-up'],
        'Ekonomi' => ['ekonomi'],
        'Kebijakan Publik' => ['kebijakan-publik', 'kebijakan'],
        'Pertahanan & Keamanan' => ['pertahanan-keamanan', 'pertahanan', 'keamanan'],
        'Energi & SDA' => ['energi-sda', 'energi'],
        'Pendidikan' => ['pendidikan'],
        'Digital & Teknologi' => ['digital-teknologi', 'digital'],
        'Sosial' => ['sosial'],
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
        'politik_order',
        'status',
        'catatan_validasi',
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
            'politik_order' => 'integer',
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
     * Normalisasi slug URL bersih dari gelar akademik, militer, dan kehormatan.
     */
    public static function normalizePersonSlug(string $nameOrSlug): string
    {
        $raw = trim($nameOrSlug);
        if ($raw === '') {
            return '';
        }

        // Hapus gelar pasca-nama setelah koma (e.g. ", S.E., M.Sc., Ph.D.")
        $beforeComma = explode(',', $raw, 2)[0];
        // Hapus keterangan dalam kurung (e.g. "(Purn.)", "(H.C.)", "(arsip/legasi)")
        $cleaned = preg_replace('/\([^)]*\)/u', ' ', $beforeComma) ?? $beforeComma;
        $tokens = preg_split('/\s+/u', trim($cleaned), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $prefixTitles = [
            'prof', 'dr', 'dr-ing', 'dring', 'drg', 'drs', 'dra', 'ir',
            'h', 'hj', 'kh', 'tgk', 'ust', 'ustadz', 'ustadzah',
            'rm', 'ra', 'r', 'dt', 'datuk', 'tengku', 'sultan', 'tuan', 'kyai', 'habib',
            'jenderal', 'letjen', 'mayjen', 'brigjen', 'komjen', 'irjen',
            'laksamana', 'laksdya', 'laksda', 'laksma',
            'marsekal', 'marsdya', 'marsda', 'marsma',
            'kolonel', 'letkol', 'kapten', 'tni', 'pol', 'purn', 'hc',
        ];

        while (! empty($tokens)) {
            $head = strtolower(str_replace(['.', '·'], '', (string) $tokens[0]));
            if (in_array($head, $prefixTitles, true)) {
                array_shift($tokens);
                continue;
            }
            break;
        }

        $base = trim(implode(' ', $tokens));
        $slug = Str::slug($base !== '' ? $base : $raw);
        if ($slug !== '' && in_array($slug, self::RESERVED_CATEGORIES, true)) {
            $slug .= '-tokoh';
        }

        return $slug;
    }

    /**
     * Hasilkan slug unik (auto-increment -2, -3, dst. jika bertabrakan).
     *
     * @return array{slug: string, base_slug: string, collided: bool}
     */
    public static function uniqueSlugFromName(string $nameOrSlug, ?int $ignoreId = null): array
    {
        $baseSlug = self::normalizePersonSlug($nameOrSlug) ?: 'sosok';
        $candidate = $baseSlug;
        $suffix = 2;
        $collided = false;

        while (self::query()
            ->where('slug', $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $collided = true;
            $candidate = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return [
            'slug' => $candidate,
            'base_slug' => $baseSlug,
            'collided' => $collided,
        ];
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
     * The published "Sosok Pekan Ini" (single primary helper).
     */
    public static function currentFeatured(): ?self
    {
        return static::currentFeaturedList(1)->first();
    }

    /**
     * Up to 2 published "Sosok Pekan Ini" items for Beranda 2-column section.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, self>
     */
    public static function currentFeaturedList(int $limit = 2): \Illuminate\Database\Eloquent\Collection
    {
        $featured = static::query()->terbit()
            ->where('is_featured', true)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        if ($featured->isNotEmpty()) {
            return $featured;
        }

        $weekly = static::query()->terbit()
            ->where('is_influential_weekly', true)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        if ($weekly->isNotEmpty()) {
            return $weekly;
        }

        return static::query()->terbit()
            ->orderByDesc('influence_score')
            ->orderByDesc('id')
            ->limit(1)
            ->get();
    }
}
