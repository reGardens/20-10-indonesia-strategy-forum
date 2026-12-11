<?php

namespace App\Models\Isf;

use App\Models\Concerns\CleansUpLocalMedia;
use App\Models\Concerns\HasPublishStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_isf' => 'boolean',
            'is_featured' => 'boolean',
            'is_member_active' => 'boolean',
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
        });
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

