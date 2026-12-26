<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Model Survey — Dashboard & Laporan Hasil Survei Opini Publik Nasional / Regional.
 */
class Survey extends Model
{
    use CleansUpLocalMedia, HasPublishStatus;

    /** @var string[] */
    public static array $mediaUrlFields = ['thumbnail_url', 'pdf_path'];

    protected $table = 'isf_surveys';

    protected $fillable = [
        'title',
        'slug',
        'institution',
        'thumbnail_url',
        'is_isf',
        'topic',
        'region',
        'survey_period',
        'release_date',
        'sample_size',
        'margin_of_error',
        'confidence_level',
        'sampling_method',
        'interview_method',
        'headline_stat_value',
        'headline_stat_label',
        'headline_stat_comparison',
        'editorial_intro',
        'estimated_minutes',
        'questions',
        'summary',
        'expert_analysis',
        'chart_data',
        'pdf_path',
        'pdf_size',
        'order',
        'is_featured',
        'is_member_active',
        'mode_survei',
        'result_visibility',
        'is_closed',
        'status',
    ];

    protected $appends = [
        'channel_key',
        'channel_label',
        'topic_label',
        'region_label',
    ];

    protected function casts(): array
    {
        return [
            'is_isf' => 'boolean',
            'is_featured' => 'boolean',
            'is_member_active' => 'boolean',
            'is_closed' => 'boolean',
            'release_date' => 'date',
            'sample_size' => 'integer',
            'estimated_minutes' => 'integer',
            'order' => 'integer',
            'chart_data' => 'array',
            'questions' => 'array',
        ];
    }

    public static function boot(): void
    {
        parent::boot();

        static::creating(function (Survey $survey) {
            if (empty($survey->slug)) {
                $survey->slug = Str::slug($survey->title);
            }
            $table = $survey->getTable();
            if (Schema::hasColumn($table, 'mode_survei') && empty($survey->mode_survei)) {
                $hasLegacyArchiveShape = ! $survey->is_member_active && (int) ($survey->sample_size ?? 0) > 0;
                $survey->mode_survei = $hasLegacyArchiveShape ? 'research_archive' : 'member_poll';
            }
            if (Schema::hasColumn($table, 'result_visibility') && empty($survey->result_visibility)) {
                $resolvedMode = $survey->mode_survei
                    ?? (! $survey->is_member_active && (int) ($survey->sample_size ?? 0) > 0 ? 'research_archive' : 'member_poll');
                $survey->result_visibility = $resolvedMode === 'research_archive'
                    ? 'visible'
                    : 'hidden_until_closed';
            }
        });
    }

    /**
     * Pemetaan 4 pilar ISF tanpa field ganda:
     * Politik & Tata Kelola -> Politik
     * Hukum & HAM -> Hukum
     * Ekonomi & Kesejahteraan / Sosial & Budaya -> Kebijakan Publik
     */
    public function channelKey(): string
    {
        return match (strtolower((string) $this->topic)) {
            'politik' => 'politik',
            'hukum' => 'hukum',
            default => 'kebijakan',
        };
    }

    public function channelLabel(): string
    {
        return match ($this->channelKey()) {
            'politik' => 'Politik',
            'hukum' => 'Hukum',
            default => 'Kebijakan Publik',
        };
    }

    public function topicShortLabel(): string
    {
        return match (strtolower((string) $this->topic)) {
            'politik' => 'Politik',
            'ekonomi' => 'Ekonomi',
            'sosial' => 'Sosial',
            'hukum' => 'Hukum',
            default => 'Umum',
        };
    }

    public function regionLabel(): string
    {
        return match (strtolower((string) $this->region)) {
            'nasional' => 'Nasional',
            'jawa' => 'Pulau Jawa',
            'sumatera' => 'Sumatera',
            'kalimantan' => 'Kalimantan',
            'sulawesi' => 'Sulawesi',
            'bali_nusra' => 'Bali & Nusa Tenggara',
            'maluku_papua' => 'Maluku & Papua',
            default => $this->region ? ucwords(str_replace('_', ' ', (string) $this->region)) : 'Nasional',
        };
    }

    public function getChannelKeyAttribute(): string
    {
        return $this->channelKey();
    }

    public function getChannelLabelAttribute(): string
    {
        return $this->channelLabel();
    }

    public function getTopicLabelAttribute(): string
    {
        return $this->topicShortLabel();
    }

    public function getRegionLabelAttribute(): string
    {
        return $this->regionLabel();
    }

    public function isMemberPollMode(): bool
    {
        $mode = $this->mode_survei ?: ($this->is_member_active ? 'member_poll' : 'research_archive');

        return $mode === 'member_poll';
    }

    public function canViewResults(): bool
    {
        if (! $this->isMemberPollMode()) {
            return true;
        }

        return ($this->result_visibility ?? 'hidden_until_closed') === 'visible';
    }

    public function scopeForChannel(Builder $query, string $channel): Builder
    {
        $topics = match (strtolower($channel)) {
            'politik' => ['politik'],
            'hukum' => ['hukum'],
            default => ['ekonomi', 'sosial'],
        };

        return $query->whereIn('topic', $topics);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function scopeTopic(Builder $query, ?string $topic): Builder
    {
        if ($topic && $topic !== 'semua') {
            return $query->where('topic', strtolower($topic));
        }

        return $query;
    }

    public function responses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(SurveyResponse::class, 'survey_id');
    }

    public function scopeMemberActive(Builder $query): Builder
    {
        return $query->where('is_member_active', true);
    }

    public function scopeRegion(Builder $query, ?string $region): Builder
    {
        if ($region && $region !== 'semua') {
            return $query->where('region', strtolower($region));
        }

        return $query;
    }

    /**
     * Kembalikan data grafik survei: gunakan chart_data manual dari CMS jika tersedia,
     * atau agregasikan otomatis dari jawaban member yang telah selesai apabila survei partisipatif aktif.
     */
    public function resolvedChartData(): array
    {
        $manual = is_array($this->chart_data) ? $this->chart_data : [];
        if (! empty($manual['segments']) && is_array($manual['segments'])) {
            return $manual;
        }

        if (! $this->is_member_active) {
            return ['segments' => []];
        }

        $responses = $this->responses()
            ->where('status', 'completed')
            ->get(['answers', 'demographics']);

        if ($responses->isEmpty()) {
            return ['segments' => []];
        }

        $palette = ['#16A34A', '#E10600', '#2563EB', '#F59E0B', '#7C3AED', '#0D9488', '#0B1220', '#64748B'];
        $questions = is_array($this->questions) ? $this->questions : [];
        $primaryQuestion = collect($questions)->first(
            fn ($q) => is_array($q) && in_array($q['type'] ?? '', ['radio', 'scale', 'checkbox'], true)
        );

        $segments = [];

        if ($primaryQuestion) {
            $overallItems = $this->aggregateQuestionItems($primaryQuestion, $responses, $palette);
            if (! empty($overallItems)) {
                $segments[] = [
                    'key' => 'overall',
                    'label' => 'Keseluruhan Responden',
                    'items' => $overallItems,
                ];
            }

            $dimensions = [
                'age' => ['key' => 'usia', 'label' => 'Berdasarkan Usia'],
                'domicile' => ['key' => 'wilayah', 'label' => 'Berdasarkan Wilayah'],
                'profession' => ['key' => 'profesi', 'label' => 'Berdasarkan Profesi'],
            ];

            foreach ($dimensions as $field => $meta) {
                $grouped = $responses->groupBy(function ($resp) use ($field) {
                    $val = trim((string) data_get($resp->demographics, $field, ''));

                    return $field === 'age' ? $this->formatAgeLabel($val) : $val;
                })->filter(fn ($group, $label) => $label !== '');

                if ($grouped->isEmpty()) {
                    continue;
                }

                $groups = [];
                foreach ($grouped as $groupLabel => $groupResponses) {
                    $items = $this->aggregateQuestionItems($primaryQuestion, $groupResponses, $palette);
                    if (! empty($items)) {
                        $groups[] = [
                            'name' => $groupLabel,
                            'items' => $items,
                        ];
                    }
                }

                if (! empty($groups)) {
                    $segments[] = [
                        'key' => $meta['key'],
                        'label' => $meta['label'],
                        'groups' => $groups,
                    ];
                }
            }
        }

        // Jika belum ada segmen pertanyaan (mis. pertanyaan hanya isian teks), tampilkan komposisi demografi responden.
        if (empty($segments)) {
            $ageItems = $this->aggregateDemographicDistribution($responses, 'age', $palette);
            if (! empty($ageItems)) {
                $segments[] = [
                    'key' => 'usia',
                    'label' => 'Berdasarkan Usia',
                    'items' => $ageItems,
                ];
            }
            $regionItems = $this->aggregateDemographicDistribution($responses, 'domicile', $palette);
            if (! empty($regionItems)) {
                $segments[] = [
                    'key' => 'wilayah',
                    'label' => 'Berdasarkan Wilayah',
                    'items' => $regionItems,
                ];
            }
        }

        return ['segments' => $segments];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SurveyResponse>  $responses
     */
    private function aggregateQuestionItems(array $question, \Illuminate\Support\Collection $responses, array $palette): array
    {
        $qId = $question['id'] ?? null;
        $type = $question['type'] ?? 'radio';
        if (! $qId) {
            return [];
        }

        $counts = [];
        $validTotal = 0;

        if ($type === 'scale') {
            $counts = [
                'Setuju / Positif (7-10)' => 0,
                'Netral / Moderat (4-6)' => 0,
                'Tidak Setuju / Negatif (1-3)' => 0,
            ];
            foreach ($responses as $resp) {
                $val = data_get($resp->answers, $qId);
                if (! is_numeric($val)) {
                    continue;
                }
                $num = (float) $val;
                $validTotal++;
                if ($num >= 7) {
                    $counts['Setuju / Positif (7-10)']++;
                } elseif ($num >= 4) {
                    $counts['Netral / Moderat (4-6)']++;
                } else {
                    $counts['Tidak Setuju / Negatif (1-3)']++;
                }
            }
        } elseif ($type === 'checkbox') {
            foreach ((array) ($question['options'] ?? []) as $opt) {
                $counts[(string) $opt] = 0;
            }
            foreach ($responses as $resp) {
                $vals = data_get($resp->answers, $qId);
                if (! is_array($vals) || empty($vals)) {
                    continue;
                }
                $validTotal++;
                foreach ($vals as $selected) {
                    $key = (string) $selected;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }
        } else {
            foreach ((array) ($question['options'] ?? []) as $opt) {
                $counts[(string) $opt] = 0;
            }
            foreach ($responses as $resp) {
                $val = trim((string) data_get($resp->answers, $qId, ''));
                if ($val === '') {
                    continue;
                }
                $validTotal++;
                $counts[$val] = ($counts[$val] ?? 0) + 1;
            }
        }

        if ($validTotal === 0) {
            return [];
        }

        $items = [];
        $idx = 0;
        foreach ($counts as $label => $count) {
            $items[] = [
                'label' => $label,
                'value' => round(($count / $validTotal) * 100, 1),
                'color' => $palette[$idx % count($palette)],
            ];
            $idx++;
        }

        return $items;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SurveyResponse>  $responses
     */
    private function aggregateDemographicDistribution(\Illuminate\Support\Collection $responses, string $field, array $palette): array
    {
        $counts = [];
        $total = 0;
        foreach ($responses as $resp) {
            $raw = trim((string) data_get($resp->demographics, $field, ''));
            if ($raw === '') {
                continue;
            }
            $label = $field === 'age' ? $this->formatAgeLabel($raw) : $raw;
            $counts[$label] = ($counts[$label] ?? 0) + 1;
            $total++;
        }

        if ($total === 0) {
            return [];
        }

        $items = [];
        $idx = 0;
        foreach ($counts as $label => $count) {
            $items[] = [
                'label' => $label,
                'value' => round(($count / $total) * 100, 1),
                'color' => $palette[$idx % count($palette)],
            ];
            $idx++;
        }

        return $items;
    }

    private function formatAgeLabel(string $raw): string
    {
        return match ($raw) {
            '17-27' => '17 - 27 Thn (Gen Z)',
            '28-43' => '28 - 43 Thn (Milenial)',
            '44-59' => '44 - 59 Thn (Gen X)',
            '60+' => '60+ Thn (Baby Boomer)',
            default => $raw,
        };
    }
}

