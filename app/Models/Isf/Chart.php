<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Data Grafik — ISF Insight bar chart dataset (3-Lapis, Multi-Sosok, Hierarchical Rating).
 */
class Chart extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /**
     * Lapis 1 — Aspek / Dimensi Evaluasi baku.
     *
     * @var list<string>
     */
    public const OFFICIAL_ASPEK_OPTIONS = [
        'Komunikasi Pemerintah',
        'Kinerja',
        'Program Strategis',
        'Pelayanan Publik',
        'Capaian',
    ];

    /**
     * Lapis 3 — Skala Peringkat 5 tingkat baku beserta bobot numerik.
     *
     * @var array<string, int>
     */
    public const VERDICT_SCALES = [
        'Buruk Sekali' => 1,
        'Buruk' => 2,
        'Biasa Saja' => 3,
        'Baik' => 4,
        'Sangat Baik' => 5,
    ];

    /** @var string[] */
    public static array $mediaUrlFields = ['author_avatar'];

    protected $table = 'isf_charts';

    protected $fillable = [
        'title',
        'aspek_evaluasi',
        'description',
        'source_type',
        'article_id',
        'author_name',
        'author_role',
        'author_avatar',
        'read_more_url',
        'unit',
        'is_share_mode',
        'overall_verdict',
        'verdict_mode',
        'verdict_basis',
        'data',
        'source_title',
        'source_url',
        'is_beranda',
        'is_sample',
        'sector',
        'order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'is_share_mode' => 'boolean',
            'is_beranda' => 'boolean',
            'is_sample' => 'boolean',
            'article_id' => 'integer',
            'order' => 'integer',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'article_id');
    }

    public function sosoks(): BelongsToMany
    {
        return $this->belongsToMany(Tokoh::class, 'insight_sosok', 'insight_id', 'sosok_id')
            ->withTimestamps();
    }

    /**
     * Hitung ringkasan Lapis 3 (Hierarchical Rating):
     * - Mode otomatis: rata-rata bobot `row_verdict` tiap baris lalu dibulatkan ke skala terdekat.
     * - Mode manual: pakai `overall_verdict` yang ditetapkan redaksi (tetap menyertakan rata-rata entitas jika ada).
     *
     * @return array{label: ?string, mode: string, avg: ?float, count: int, basis: string}|null
     */
    public function resolveHierarchicalVerdict(?array $rows = null): ?array
    {
        $series = is_array($rows) ? $rows : (is_array($this->data) ? $this->data : []);
        $scores = [];
        foreach ($series as $row) {
            if (! is_array($row)) {
                continue;
            }
            $rv = trim((string) ($row['row_verdict'] ?? ''));
            if ($rv !== '' && isset(self::VERDICT_SCALES[$rv])) {
                $scores[] = self::VERDICT_SCALES[$rv];
            }
        }

        $count = count($scores);
        $avg = $count > 0 ? round(array_sum($scores) / $count, 2) : null;
        $mode = $this->verdict_mode === 'manual' ? 'manual' : 'auto';
        $basis = trim((string) ($this->verdict_basis ?? ''));

        $label = null;
        if ($mode === 'manual') {
            $manual = trim((string) ($this->overall_verdict ?? ''));
            $label = isset(self::VERDICT_SCALES[$manual]) ? $manual : null;
        } elseif ($avg !== null) {
            $rounded = (int) min(5, max(1, round($avg)));
            $byScore = array_flip(self::VERDICT_SCALES);
            $label = $byScore[$rounded] ?? null;
        } else {
            $stored = trim((string) ($this->overall_verdict ?? ''));
            $label = isset(self::VERDICT_SCALES[$stored]) ? $stored : null;
        }

        if ($label === null && $basis === '') {
            return null;
        }

        return [
            'label' => $label,
            'mode' => $mode,
            'avg' => $avg,
            'count' => $count,
            'basis' => $basis,
        ];
    }

    /**
     * Format ringkas entitas Tokoh (rasio 1:1 + fallback inisial 2 huruf) untuk UI publik.
     *
     * @return array{id: int, name: string, slug: string, position: string, photoUrl: ?string, focalPosition: string, initials: string, to: string}
     */
    public static function formatPublicSosok(Tokoh $t): array
    {
        $parts = preg_split('/\s+/', trim((string) $t->name)) ?: [];
        $clean = array_values(array_filter($parts, fn ($p) => $p !== ''));
        if (count($clean) >= 2) {
            $initials = mb_strtoupper(mb_substr($clean[0], 0, 1) . mb_substr($clean[1], 0, 1));
        } else {
            $initials = mb_strtoupper(mb_substr(trim((string) $t->name), 0, 2)) ?: 'IS';
        }

        $focal = is_array($t->photo_focal) ? $t->photo_focal : [];
        $fx = isset($focal['x']) ? (float) $focal['x'] : 50.0;
        $fy = isset($focal['y']) ? (float) $focal['y'] : 50.0;

        return [
            'id' => (int) $t->id,
            'name' => $t->name,
            'slug' => $t->slug,
            'position' => $t->position ?? '',
            'photoUrl' => $t->photo_url ?: null,
            'focalPosition' => "{$fx}% {$fy}%",
            'initials' => $initials,
            'to' => '/sosok/' . $t->slug,
        ];
    }

    /**
     * Daftar Multi-Sosok terbit tingkat kartu untuk payload publik.
     *
     * @return array<int, array{id: int, name: string, slug: string, position: string, photoUrl: ?string, focalPosition: string, initials: string, to: string}>
     */
    public function publicSosoksPayload(): array
    {
        $collection = $this->relationLoaded('sosoks')
            ? $this->sosoks->filter(fn (Tokoh $t) => $t->status === 'terbit')
            : $this->sosoks()->terbit()->select('isf_tokohs.id', 'slug', 'name', 'position', 'photo_url', 'photo_focal', 'status')->get();

        return $collection->map(fn (Tokoh $t) => self::formatPublicSosok($t))->values()->all();
    }

    /**
     * The primary published Beranda chart (non-sample, ordered 1-based).
     */
    public static function currentBeranda(): ?self
    {
        return static::query()->terbit()
            ->where('is_sample', false)
            ->where('is_beranda', true)
            ->orderBy('order')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();
    }
}
