<?php

namespace App\Models\Isf;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class TokohSurvey extends Model
{
    protected $table = 'isf_tokoh_surveys';

    public const STATUSES = ['open', 'closed', 'hidden'];

    public const AI_STATUSES = ['auto_draft', 'editor_checked', 'published'];

    /**
     * Single Source of Truth — 7 Parameter Seragam (Brief Teknis Final Survei Tokoh Politik ISF).
     *
     * @var array<int, array{key: string, label: string, question_template: string, definition: string}>
     */
    public const PARAMETERS = [
        [
            'key' => 'popularity',
            'label' => 'Popularitas',
            'question_template' => 'Seberapa dikenal [Nama Tokoh] oleh publik?',
            'definition' => 'Tingkat pengenalan dan rekognisi publik terhadap profil tokoh.',
        ],
        [
            'key' => 'public_likability',
            'label' => 'Kesukaan Publik',
            'question_template' => 'Seberapa besar rasa suka/simpati Anda kepada [Nama Tokoh]?',
            'definition' => 'Sentimen penerimaan, afeksi, dan kesukaan responden terhadap figur tokoh.',
        ],
        [
            'key' => 'public_trust',
            'label' => 'Kepercayaan Publik',
            'question_template' => 'Seberapa yakin Anda pada konsistensi dan integritas [Nama Tokoh]?',
            'definition' => 'Tingkat keyakinan publik atas konsistensi moral dan integritas pernyataan/tindakan tokoh.',
        ],
        [
            'key' => 'electability',
            'label' => 'Keterpilihan',
            'question_template' => 'Seberapa kuat dukungan keterwakilan [Nama Tokoh] di mata Anda?',
            'definition' => 'Tingkat dukungan/simpati keterwakilan publik (berlaku universal untuk tokoh elektoral, non-elektoral, maupun purna tugas; bukan sebatas surat suara pemilu).',
        ],
        [
            'key' => 'honesty',
            'label' => 'Kejujuran',
            'question_template' => 'Seberapa jujur dan transparan [Nama Tokoh] menurut Anda?',
            'definition' => 'Persepsi atas transparansi, konsistensi antara ucapan dan tindakan, serta rekam jejak bebas manipulasi.',
        ],
        [
            'key' => 'character',
            'label' => 'Karakter / Sifat',
            'question_template' => 'Bagaimana etika, pembawaan, dan kedekatan [Nama Tokoh]?',
            'definition' => 'Persepsi atas etika, integritas personal, pembawaan, dan kedekatan emosional dengan publik.',
        ],
        [
            'key' => 'leadership',
            'label' => 'Kepemimpinan',
            'question_template' => 'Seberapa kuat kapasitas keputusan dan arah visi [Nama Tokoh]?',
            'definition' => 'Persepsi atas kapasitas pengambilan keputusan strategis, ketegasan manajerial, dan kejelasan arah visi.',
        ],
    ];

    protected $fillable = [
        'tokoh_id',
        'slug',
        'name',
        'role_label',
        'bio',
        'code_id',
        'survey_status',
        'period_label',
        'period_start',
        'period_end',
        'min_respondents_threshold',
        'ai_status',
        'ai_scores',
        'ai_citations',
        'ai_confidence',
        'seed_member_scores',
        'seed_member_count',
        'history_records',
        'order',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'min_respondents_threshold' => 'integer',
            'ai_scores' => 'array',
            'ai_citations' => 'array',
            'ai_confidence' => 'float',
            'seed_member_scores' => 'array',
            'seed_member_count' => 'integer',
            'history_records' => 'array',
            'order' => 'integer',
        ];
    }

    public function tokoh(): BelongsTo
    {
        return $this->belongsTo(Tokoh::class, 'tokoh_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(TokohSurveyVote::class, 'tokoh_survey_id');
    }

    public function scopePublicVisible(Builder $query): Builder
    {
        return $query->whereIn('survey_status', ['open', 'closed']);
    }

    /**
     * Hitung skor Member (Netizen) murni dari suara member periode aktif + baseline opsional (tidak digabung ke skor AI).
     *
     * @return array{average: float|null, count: int, scores: array<string, float|null>, calibrated: bool, threshold: int}
     */
    public function computedMemberBreakdown(?int $globalThreshold = null): array
    {
        $threshold = $globalThreshold !== null
            ? max(0, $globalThreshold)
            : max(0, (int) $this->min_respondents_threshold);

        $seedN = 0;
        $seedScores = [];

        $votes = $this->relationLoaded('votes')
            ? $this->votes->where('period_label', $this->period_label)
            : $this->votes()->where('period_label', $this->period_label)->get();

        $voteCount = $votes->count();
        $totalN = $seedN + $voteCount;

        $scores = [];
        $validValues = [];

        foreach (self::PARAMETERS as $param) {
            $key = $param['key'];
            $sum = 0.0;
            $nForKey = 0;

            if ($seedN > 0 && isset($seedScores[$key]) && is_numeric($seedScores[$key])) {
                $sum += ((float) $seedScores[$key]) * $seedN;
                $nForKey += $seedN;
            }

            foreach ($votes as $vote) {
                $vScores = is_array($vote->scores) ? $vote->scores : [];
                if (isset($vScores[$key]) && is_numeric($vScores[$key])) {
                    $sum += (float) $vScores[$key];
                    $nForKey += 1;
                }
            }

            if ($nForKey > 0) {
                $avg = round($sum / $nForKey, 1);
                $scores[$key] = $avg;
                $validValues[] = $avg;
            } else {
                $scores[$key] = null;
            }
        }

        $overallAvg = count($validValues) > 0
            ? round(array_sum($validValues) / count($validValues), 1)
            : null;

        // Bila threshold = 0: skor tampil real-time; label Terkalibrasi pakai n >= 10 atau n >= threshold jika > 0.
        $calibrationMin = $threshold > 0 ? $threshold : 10;
        $calibrated = $totalN >= $calibrationMin;

        return [
            'average' => $overallAvg,
            'count' => $totalN,
            'scores' => $scores,
            'calibrated' => $calibrated,
            'threshold' => $threshold,
        ];
    }

    /**
     * Hitung ringkasan skor AI berbasis bukti tanpa menginterpolasi parameter yang null (insufficient_evidence).
     *
     * @return array{average: float|null, valid_count: int, total_count: int, scores: array<string, float|null>, statuses: array<string, string>, insufficient_evidence: bool}
     */
    public function computedAiBreakdown(): array
    {
        $raw = is_array($this->ai_scores) ? $this->ai_scores : [];
        $scores = [];
        $statuses = [];
        $validValues = [];

        foreach (self::PARAMETERS as $param) {
            $key = $param['key'];
            $val = $raw[$key] ?? null;
            if (is_numeric($val)) {
                $rounded = round((float) $val, 1);
                $scores[$key] = $rounded;
                $statuses[$key] = 'verified';
                $validValues[] = $rounded;
            } else {
                $scores[$key] = null;
                $statuses[$key] = 'insufficient_evidence';
            }
        }

        $validCount = count($validValues);
        $avg = $validCount > 0 ? round(array_sum($validValues) / $validCount, 1) : null;

        return [
            'average' => $avg,
            'valid_count' => $validCount,
            'total_count' => count(self::PARAMETERS),
            'scores' => $scores,
            'statuses' => $statuses,
            'insufficient_evidence' => $validCount === 0,
        ];
    }

    /**
     * Sinkronkan data survei dari isf_tokohs. Tidak membuat data tokoh fiktif bila direktori tokoh sudah terisi.
     */
    public static function ensureDefaultRecords(): void
    {
        if (! Schema::hasTable('isf_tokoh_surveys')) {
            return;
        }

        if (Schema::hasTable('isf_tokohs') && Tokoh::query()->exists()) {
            self::syncFromTokohs();
            return;
        }

        if (self::query()->exists()) {
            return;
        }

        $defaults = [
            [
                'tokoh_id' => null,
                'slug' => 'budi-santoso',
                'name' => 'Budi Santoso',
                'role_label' => 'Eksekutif',
                'bio' => 'Pejabat eksekutif sektor ekonomi dan infrastruktur dengan fokus reformasi birokrasi.',
                'survey_status' => 'open',
                'period_label' => 'Desember 2026',
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'min_respondents_threshold' => 0,
                'ai_status' => 'editor_checked',
                'ai_confidence' => 0.84,
                'ai_scores' => [
                    'popularity' => 8.1,
                    'public_likability' => 6.9,
                    'public_trust' => 7.0,
                    'electability' => null,
                    'honesty' => 6.8,
                    'character' => 7.2,
                    'leadership' => 7.5,
                ],
                'ai_citations' => [
                    [
                        'source' => 'Kompas.com',
                        'source_tier' => 'Fase 1 · Dewan Pers',
                        'date' => '18 Des 2026',
                        'title' => 'Evaluasi kinerja proyek infrastruktur kuartal IV dan respons publik',
                        'url' => 'https://www.kompas.com',
                        'excerpt_verbatim' => 'Realisasi percepatan konektivitas logistik kuartal IV mencatat tingkat penyelesaian 88%.',
                    ],
                ],
                'seed_member_count' => 0,
                'seed_member_scores' => null,
                'history_records' => [],
                'order' => 1,
            ],
        ];

        foreach ($defaults as $row) {
            self::query()->create($row);
        }
    }

    /**
     * Standar Periode Survei Default: Kuartalan (3 Bulan).
     *
     * @return array{label: string, start: string, end: string}
     */
    public static function defaultQuarterlyPeriod(): array
    {
        $now = now();
        $quarter = (int) ceil($now->month / 3);
        $startMonth = (($quarter - 1) * 3) + 1;
        $start = $now->copy()->setMonth($startMonth)->startOfMonth();
        $end = $start->copy()->addMonths(2)->endOfMonth();
        $shortMonths = [
            1 => 'Jan–Mar',
            2 => 'Apr–Jun',
            3 => 'Jul–Sep',
            4 => 'Okt–Des',
        ];

        return [
            'label' => 'Q' . $quarter . ' ' . $now->year . ' (' . ($shortMonths[$quarter] ?? 'Kuartal') . ')',
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
        ];
    }

    /**
     * Pastikan seluruh profil pada isf_tokohs memiliki entri sinkron di isf_tokoh_surveys.
     */
    public static function syncFromTokohs(): void
    {
        if (! Schema::hasTable('isf_tokoh_surveys') || ! Schema::hasTable('isf_tokohs')) {
            return;
        }

        $tokohs = Tokoh::query()->orderBy('id')->get();
        if ($tokohs->isEmpty()) {
            return;
        }

        $quarterly = self::defaultQuarterlyPeriod();
        $existingByTokohId = self::query()->whereNotNull('tokoh_id')->pluck('id', 'tokoh_id')->all();
        $existingBySlug = self::query()->get(['id', 'tokoh_id', 'slug'])->keyBy('slug');

        foreach ($tokohs as $tokoh) {
            if (isset($existingByTokohId[$tokoh->id])) {
                continue;
            }

            $matchedBySlug = $existingBySlug->get($tokoh->slug);
            if ($matchedBySlug && $matchedBySlug->tokoh_id === null) {
                $matchedBySlug->update(['tokoh_id' => $tokoh->id]);
                $existingByTokohId[$tokoh->id] = $matchedBySlug->id;
                continue;
            }

            $candidateSlug = $tokoh->slug;
            if ($existingBySlug->has($candidateSlug)) {
                $candidateSlug = $tokoh->slug . '-' . $tokoh->id;
            }

            $cleanCode = strtoupper(substr((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $tokoh->slug), 0, 8));
            if ($cleanCode === '') {
                $cleanCode = 'TOKOH' . $tokoh->id;
            }

            $created = self::query()->create([
                'tokoh_id' => $tokoh->id,
                'slug' => $candidateSlug,
                'name' => $tokoh->name,
                'role_label' => $tokoh->position ?: ($tokoh->role_category_label ?: 'Tokoh Nasional'),
                'bio' => $tokoh->summary_analysis ?: $tokoh->bio,
                'code_id' => $cleanCode . '-2026',
                'survey_status' => $tokoh->status === 'terbit' ? 'open' : 'hidden',
                'period_label' => $quarterly['label'],
                'period_start' => $quarterly['start'],
                'period_end' => $quarterly['end'],
                'min_respondents_threshold' => 0,
                'ai_status' => 'auto_draft',
                'order' => (int) $tokoh->id,
            ]);

            $existingByTokohId[$tokoh->id] = $created->id;
            $existingBySlug->put($candidateSlug, $created);
        }
    }

    /**
     * Cek apakah profil Tokoh di direktori masih belum lengkap (mis. hasil input cepat di Form Artikel).
     *
     * @return array<int, string>
     */
    public static function incompleteReasons(Tokoh $tokoh): array
    {
        $reasons = [];
        if ((bool) $tokoh->is_quick_created) {
            $reasons[] = 'Input Cepat Artikel';
        }
        if (trim((string) $tokoh->photo_url) === '') {
            $reasons[] = 'Belum ada foto';
        }
        if (trim((string) $tokoh->bio) === '' && trim((string) $tokoh->summary_analysis) === '') {
            $reasons[] = 'Ringkasan/biografi kosong';
        }

        return $reasons;
    }

    public static function isTokohIncomplete(Tokoh $tokoh): bool
    {
        return count(self::incompleteReasons($tokoh)) > 0;
    }
}
