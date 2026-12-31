<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Models\Isf\Setting;
use App\Models\Isf\Tokoh;
use App\Models\Isf\TokohSurvey;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * CMS API — Manajemen Survei Sosok Politik ISF (feature: survei).
 */
class TokohSurveyCmsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        TokohSurvey::ensureDefaultRecords();
        TokohSurvey::syncFromTokohs();

        $categoryOptions = $this->resolveCategoryOptions();
        $categoryLabelMap = [];
        foreach ($categoryOptions as $opt) {
            $categoryLabelMap[$opt['value']] = $opt['label'];
        }

        $q = trim((string) $request->query('q', ''));
        $roleCategory = strtolower(trim((string) $request->query('role_category', '')));
        $surveyStatus = strtolower(trim((string) $request->query('survey_status', '')));
        $completeness = strtolower(trim((string) $request->query('completeness', '')));

        $hasTokohTable = Schema::hasTable('isf_tokohs') && Tokoh::query()->exists();
        $allSurveys = TokohSurvey::query()
            ->with(['tokoh', 'votes'])
            ->orderByDesc('seed_member_count')
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        $settingVal = $this->resolveConfigSetting();
        $globalThreshold = (int) ($settingVal['default_min_respondents_threshold'] ?? config('isf.tokoh_survey.default_min_respondents_threshold', 0));

        // Statistik KPI global seluruh direktori sosok (100% data riil)
        $totalTokohAktif = 0;
        $totalSuaraMember = 0;
        $sosokBelumLengkap = 0;
        $topSurveyed = null;

        $rows = [];
        foreach ($allSurveys as $survey) {
            $tokoh = $survey->tokoh;
            if ($hasTokohTable && ! $tokoh) {
                continue;
            }

            $effectiveThreshold = $this->resolveEffectiveThreshold($survey, $globalThreshold);

            $member = $survey->computedMemberBreakdown($effectiveThreshold);
            $ai = $survey->computedAiBreakdown();
            $incompleteReasons = $tokoh ? TokohSurvey::incompleteReasons($tokoh) : [];
            $isIncomplete = count($incompleteReasons) > 0;
            $realVotesCount = (int) ($member['count'] ?? 0);

            if ($survey->survey_status === 'open') {
                $totalTokohAktif++;
            }
            $totalSuaraMember += $realVotesCount;
            if ($isIncomplete) {
                $sosokBelumLengkap++;
            }
            if ($realVotesCount > 0 && ($topSurveyed === null || $realVotesCount > $topSurveyed['count'])) {
                $topSurveyed = [
                    'id' => $survey->id,
                    'tokoh_id' => $tokoh?->id ?? $survey->tokoh_id,
                    'name' => $tokoh?->name ?: $survey->name,
                    'slug' => $tokoh?->slug ?: $survey->slug,
                    'count' => $realVotesCount,
                ];
            }

            $catSlug = strtolower((string) ($tokoh?->role_category ?? ''));
            $rawCats = is_array($tokoh?->role_categories) ? array_map('strtolower', array_filter($tokoh->role_categories)) : [];
            $catList = array_values(array_unique(array_filter(array_merge(
                $catSlug !== '' ? [$catSlug] : [],
                $rawCats,
            ))));
            if (empty($catList)) {
                $catList = ['legislatif-politisi'];
            }
            $catLabel = $categoryLabelMap[$catList[0]]
                ?? $tokoh?->role_category_label
                ?? ($survey->role_label ?: 'Sosok Nasional');

            if ($roleCategory !== '' && $catSlug !== $roleCategory && ! in_array($roleCategory, $catList, true)) {
                continue;
            }

            if ($surveyStatus !== '' && $survey->survey_status !== $surveyStatus) {
                continue;
            }

            if ($completeness === 'incomplete' && ! $isIncomplete) {
                continue;
            }
            if ($completeness === 'complete' && $isIncomplete) {
                continue;
            }

            if ($q !== '') {
                $needle = mb_strtolower($q);
                $haystack = mb_strtolower(implode(' ', [
                    (string) ($tokoh?->name ?: $survey->name),
                    (string) ($tokoh?->position ?: $survey->role_label),
                    (string) $survey->slug,
                    (string) $catLabel,
                ]));
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }

            $memberAvg = $member['average'];
            $aiAvg = $ai['average'];
            $gap = ($memberAvg !== null && $aiAvg !== null)
                ? round($aiAvg - $memberAvg, 1)
                : null;

            $rows[] = [
                'id' => $survey->id,
                'tokoh_id' => $tokoh?->id ?? $survey->tokoh_id,
                'slug' => $survey->slug,
                'tokoh_slug' => $tokoh?->slug ?: $survey->slug,
                'name' => $tokoh?->name ?: $survey->name,
                'position' => $tokoh?->position ?: $survey->role_label,
                'photo_url' => $tokoh?->photo_url,
                'photo_focal' => $tokoh?->photo_focal,
                'role_category' => $catList[0],
                'role_categories' => array_slice($catList, 0, 2),
                'role_category_label' => $catLabel,
                'tokoh_status' => $tokoh?->status,
                'role_label' => $survey->role_label,
                'bio' => $survey->bio,
                'code_id' => $survey->code_id,
                'is_quick_created' => (bool) ($tokoh?->is_quick_created ?? false),
                'is_incomplete' => $isIncomplete,
                'incomplete_reasons' => $incompleteReasons,
                'survey_status' => $survey->survey_status,
                'period_label' => $survey->period_label,
                'period_start' => $survey->period_start?->format('Y-m-d'),
                'period_end' => $survey->period_end?->format('Y-m-d'),
                'min_respondents_threshold' => (int) $survey->min_respondents_threshold,
                'effective_threshold' => $effectiveThreshold,
                'ai_status' => $survey->ai_status,
                'ai_confidence' => $survey->ai_confidence,
                'ai_scores' => $survey->ai_scores ?? [],
                'ai_citations' => $survey->ai_citations ?? [],
                'ai_citations_count' => is_array($survey->ai_citations) ? count($survey->ai_citations) : 0,
                'member_count' => (int) ($member['count'] ?? 0),
                'member_average' => $memberAvg,
                'ai_average' => $aiAvg,
                'gap' => $gap,
                'history_records' => $survey->history_records ?? [],
                'order' => (int) $survey->order,
            ];
        }

        return response()->json([
            'data' => array_values($rows),
            'stats' => [
                'total_tokoh' => $hasTokohTable ? Tokoh::query()->count() : $allSurveys->count(),
                'total_tokoh_aktif' => $totalTokohAktif,
                'total_suara_member' => $totalSuaraMember,
                'sosok_belum_lengkap' => $sosokBelumLengkap,
                'top_surveyed' => $topSurveyed,
            ],
            'categories' => $categoryOptions,
            'parameters' => TokohSurvey::PARAMETERS,
            'config' => [
                'paywall_enabled' => (bool) ($settingVal['paywall_enabled'] ?? config('isf.tokoh_survey.paywall_enabled', true)),
                'default_min_respondents_threshold' => $globalThreshold,
            ],
        ]);
    }

    public function show(int|string $id): JsonResponse
    {
        $survey = $this->resolveSurvey($id);
        if (! $survey) {
            return response()->json(['message' => 'Data survei sosok tidak ditemukan.'], 404);
        }

        $survey->load(['tokoh', 'votes']);
        $tokoh = $survey->tokoh;
        $settingVal = $this->resolveConfigSetting();
        $globalThreshold = (int) ($settingVal['default_min_respondents_threshold'] ?? config('isf.tokoh_survey.default_min_respondents_threshold', 0));
        $effectiveThreshold = $this->resolveEffectiveThreshold($survey, $globalThreshold);
        $member = $survey->computedMemberBreakdown($effectiveThreshold);
        $ai = $survey->computedAiBreakdown();
        $realHistory = $this->buildRealHistory($survey, $member, $ai);

        return response()->json([
            'data' => [
                'id' => $survey->id,
                'tokoh_id' => $tokoh?->id ?? $survey->tokoh_id,
                'slug' => $survey->slug,
                'tokoh_slug' => $tokoh?->slug ?: $survey->slug,
                'name' => $tokoh?->name ?: $survey->name,
                'tokoh_name' => $tokoh?->name ?: $survey->name,
                'tokoh_position' => $tokoh?->position ?: $survey->role_label,
                'tokoh_status' => $tokoh?->status,
                'photo_url' => $tokoh?->photo_url,
                'photo_focal' => $tokoh?->photo_focal,
                'role_category' => strtolower((string) ($tokoh?->role_category ?? '')),
                'role_categories' => is_array($tokoh?->role_categories) ? $tokoh->role_categories : [],
                'role_category_label' => $tokoh?->role_category_label ?: $survey->role_label,
                'is_incomplete' => $tokoh ? TokohSurvey::isTokohIncomplete($tokoh) : false,
                'incomplete_reasons' => $tokoh ? TokohSurvey::incompleteReasons($tokoh) : [],
                'role_label' => $survey->role_label,
                'bio' => $survey->bio,
                'code_id' => $survey->code_id,
                'survey_status' => $survey->survey_status,
                'period_label' => $survey->period_label,
                'period_start' => $survey->period_start?->format('Y-m-d'),
                'period_end' => $survey->period_end?->format('Y-m-d'),
                'min_respondents_threshold' => (int) $survey->min_respondents_threshold,
                'effective_threshold' => $effectiveThreshold,
                'ai_status' => $survey->ai_status,
                'ai_confidence' => $survey->ai_confidence,
                'ai_scores' => $survey->ai_scores ?? [],
                'ai_citations' => is_array($survey->ai_citations) ? $survey->ai_citations : [],
                'history_records' => $realHistory,
                'real_history_records' => $realHistory,
                'member_track' => $member,
                'ai_track' => $ai,
                'order' => (int) $survey->order,
            ],
            'parameters' => TokohSurvey::PARAMETERS,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);
        $item = TokohSurvey::query()->create($validated);
        IsfCacheService::clearAll();

        return response()->json(['data' => $item], 201);
    }

    public function update(Request $request, int|string $id): JsonResponse
    {
        $tokohSurvey = $this->resolveSurvey($id);
        if (! $tokohSurvey) {
            return response()->json(['message' => 'Data survei sosok tidak ditemukan.'], 404);
        }

        $validated = $this->validatePayload($request, $tokohSurvey->id);
        $tokohSurvey->update($validated);
        IsfCacheService::clearAll();

        return response()->json(['data' => $tokohSurvey->fresh()]);
    }

    public function destroy(TokohSurvey $tokohSurvey): Response
    {
        $tokohSurvey->delete();
        IsfCacheService::clearAll();

        return response()->noContent();
    }

    public function updateConfig(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'paywall_enabled' => ['required', 'boolean'],
            'default_min_respondents_threshold' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);

        Setting::query()->updateOrCreate(
            ['key' => 'survei_tokoh_config'],
            ['value' => $validated]
        );
        // Sinkronkan seluruh entri yang belum override threshold agar mengikuti pengaturan global terbaru
        TokohSurvey::query()->where('min_respondents_threshold', '>', 0)->update(['min_respondents_threshold' => 0]);
        IsfCacheService::clearAll();

        return response()->json(['data' => $validated]);
    }

    private function resolveSurvey(int|string $id): ?TokohSurvey
    {
        TokohSurvey::ensureDefaultRecords();
        TokohSurvey::syncFromTokohs();

        $survey = TokohSurvey::query()->find($id);
        if (! $survey) {
            $survey = TokohSurvey::query()->where('tokoh_id', $id)->first();
        }
        return $survey;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function resolveCategoryOptions(): array
    {
        if (Schema::hasTable('isf_kategori_lembagas')) {
            $dbRows = DB::table('isf_kategori_lembagas')
                ->where('status', 'terbit')
                ->orderBy('urutan', 'asc')
                ->orderBy('id', 'asc')
                ->get(['slug', 'nama']);

            if ($dbRows->isNotEmpty()) {
                return $dbRows->map(fn ($r) => [
                    'value' => strtolower((string) $r->slug),
                    'label' => (string) $r->nama,
                ])->values()->all();
            }
        }

        $out = [];
        foreach (Tokoh::ROLE_CATEGORIES as $slug => $label) {
            $out[] = ['value' => $slug, 'label' => $label];
        }
        return $out;
    }

    private function validatePayload(Request $request, ?int $ignoreId = null): array
    {
        $existing = $ignoreId ? TokohSurvey::query()->find($ignoreId) : null;
        if (! $request->filled('name') && $existing) {
            $request->merge(['name' => $existing->name]);
        }
        if (! $request->filled('role_label') && $existing) {
            $request->merge(['role_label' => $existing->role_label]);
        }
        if (! $request->filled('slug')) {
            if ($existing) {
                $request->merge(['slug' => $existing->slug]);
            } elseif ($request->filled('name')) {
                $request->merge(['slug' => Str::slug((string) $request->input('name'))]);
            }
        }

        $rules = [
            'tokoh_id' => ['nullable', 'integer', 'exists:isf_tokohs,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', Rule::unique('isf_tokoh_surveys', 'slug')->ignore($ignoreId)],
            'role_label' => ['required', 'string', 'max:120'],
            'bio' => ['nullable', 'string'],
            'code_id' => ['nullable', 'string', 'max:40'],
            'survey_status' => ['required', Rule::in(TokohSurvey::STATUSES)],
            'period_label' => ['required', 'string', 'max:100'],
            'period_start' => ['nullable', 'date'],
            'period_end' => ['nullable', 'date'],
            'min_respondents_threshold' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'ai_status' => ['required', Rule::in(TokohSurvey::AI_STATUSES)],
            'ai_confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'ai_scores' => ['nullable', 'array'],
            'ai_parameter_statuses' => ['nullable', 'array'],
            'ai_citations' => ['nullable', 'array'],
            'history_records' => ['nullable', 'array'],
            'order' => ['nullable', 'integer', 'min:0'],
        ];

        foreach (TokohSurvey::PARAMETERS as $param) {
            $rules['ai_scores.' . $param['key']] = ['nullable', 'numeric', 'min:1', 'max:10'];
        }

        $validated = $request->validate($rules);
        if (! array_key_exists('min_respondents_threshold', $validated) || $validated['min_respondents_threshold'] === null) {
            $validated['min_respondents_threshold'] = $existing ? (int) $existing->min_respondents_threshold : 0;
        }

        $paramStatuses = is_array($validated['ai_parameter_statuses'] ?? null) ? $validated['ai_parameter_statuses'] : [];
        $aiScores = ($request->exists('ai_scores') || array_key_exists('ai_scores', $validated))
            ? (is_array($validated['ai_scores'] ?? null) ? $validated['ai_scores'] : [])
            : ($existing && is_array($existing->ai_scores) ? $existing->ai_scores : []);
        foreach (TokohSurvey::PARAMETERS as $param) {
            $k = $param['key'];
            $pStatus = strtolower((string) ($paramStatuses[$k] ?? ''));
            $pScore = $aiScores[$k] ?? null;
            if ($pStatus === 'insufficient_evidence' && $pScore !== null && $pScore !== '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "ai_scores.{$k}" => ["Parameter \"{$param['label']}\" berstatus insufficient_evidence sehingga ai_score wajib null."],
                ]);
            }
        }
        unset($validated['ai_parameter_statuses']);

        if (($validated['ai_status'] ?? 'auto_draft') === 'published') {
            $hasAnyScore = count(array_filter($aiScores, fn ($v) => $v !== null && $v !== '' && is_numeric($v))) > 0;
            $citations = ($request->exists('ai_citations') || array_key_exists('ai_citations', $validated))
                ? (is_array($validated['ai_citations'] ?? null) ? $validated['ai_citations'] : [])
                : ($existing && is_array($existing->ai_citations) ? $existing->ai_citations : []);
            $hasAnyCitation = count(array_filter($citations, function ($c) {
                if (! is_array($c)) {
                    return false;
                }
                return trim((string) ($c['source'] ?? $c['title'] ?? $c['excerpt_verbatim'] ?? '')) !== '';
            })) > 0;

            if (! $hasAnyScore && ! $hasAnyCitation) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'ai_status' => ['Status Published tidak dapat disimpan apabila JSON Skor Analisis AI dan bukti sitasi masih kosong.'],
                ]);
            }
        }

        return $validated;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildRealHistory(TokohSurvey $survey, array $currentMember, array $currentAi): array
    {
        $rows = [[
            'period' => $survey->period_label,
            'member_average_100' => $currentMember['average'] !== null ? round($currentMember['average'] * 10, 1) : null,
            'member_count' => (int) ($currentMember['count'] ?? 0),
            'member' => $currentMember['average'] !== null
                ? number_format($currentMember['average'] * 10, 1) . ' / 100 (' . ($currentMember['count'] ?? 0) . ' suara)'
                : 'Belum ada data (0 suara)',
            'ai_average_100' => $currentAi['average'] !== null ? round($currentAi['average'] * 10, 1) : null,
            'ai' => $currentAi['average'] !== null
                ? number_format($currentAi['average'] * 10, 1) . " / 100 ({$currentAi['valid_count']}/{$currentAi['total_count']} parameter)"
                : 'Data Belum Cukup',
            'status' => ucfirst($survey->survey_status),
        ]];

        if ($survey->relationLoaded('votes')) {
            $grouped = $survey->votes
                ->filter(fn ($v) => $v->period_label && $v->period_label !== $survey->period_label)
                ->groupBy('period_label');
            foreach ($grouped as $periodLabel => $votes) {
                $vals = [];
                foreach ($votes as $v) {
                    $sc = is_array($v->scores) ? array_filter($v->scores, 'is_numeric') : [];
                    if (count($sc) > 0) {
                        $vals[] = array_sum($sc) / count($sc);
                    }
                }
                $avg = count($vals) > 0 ? round(array_sum($vals) / count($vals), 1) : null;
                $rows[] = [
                    'period' => (string) $periodLabel,
                    'member_average_100' => $avg !== null ? round($avg * 10, 1) : null,
                    'member_count' => $votes->count(),
                    'member' => $avg !== null
                        ? number_format($avg * 10, 1) . ' / 100 (' . $votes->count() . ' suara)'
                        : 'Belum ada data (0 suara)',
                    'ai_average_100' => null,
                    'ai' => 'Data Belum Cukup',
                    'status' => 'Closed',
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveConfigSetting(): array
    {
        if (! Schema::hasTable('isf_settings')) {
            return [];
        }

        $raw = Setting::query()->where('key', 'survei_tokoh_config')->value('value');

        return is_array($raw) ? $raw : [];
    }

    private function resolveEffectiveThreshold(TokohSurvey $survey, int $globalThreshold): int
    {
        return $survey->min_respondents_threshold > 0
            ? (int) $survey->min_respondents_threshold
            : $globalThreshold;
    }
}
