<?php

namespace App\Http\Controllers\Api\Isf;

use App\Http\Controllers\Controller;
use App\Models\Isf\Setting;
use App\Models\Isf\Tokoh;
use App\Models\Isf\TokohSurvey;
use App\Models\Isf\TokohSurveyVote;
use App\Models\User;
use App\Services\Isf\TokohCsvService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public & Member API untuk modul Survei Tokoh Politik ISF.
 *
 * Menjaga pemisahan mutlak antara Skor Member (Netizen) dan Skor Analisis AI (Berbasis Bukti),
 * kontrol ambang batas CMS, paywall feature flag pada level skema DB & API, serta aturan 1 akun = 1 suara per periode.
 */
class TokohSurveyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if (! Schema::hasTable('isf_tokoh_surveys')) {
            return response()->json([
                'config' => $this->resolveConfig($request->user()),
                'parameters' => TokohSurvey::PARAMETERS,
                'candidates' => [],
            ]);
        }

        TokohSurvey::ensureDefaultRecords();
        TokohSurvey::syncFromTokohs();

        $user = $request->user();
        $config = $this->resolveConfig($user);
        $paywallLocked = (bool) $config['paywall_locked'];
        $kategori = strtolower(trim((string) ($request->query('kategori') ?? '')));
        $search = trim((string) ($request->query('q') ?? ''));

        $surveys = TokohSurvey::query()
            ->publicVisible()
            ->with(['tokoh:id,slug,name,position,role_category,role_categories,issues,photo_url,photo_focal,status', 'votes'])
            ->withCount('votes')
            ->orderByDesc('votes_count')
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        if ($kategori !== '' && ! in_array($kategori, ['semua', 'sosok'], true)) {
            $normKat = str_replace(['-publik', '_'], ['', '-'], $kategori);
            $surveys = $surveys->filter(function (TokohSurvey $item) use ($kategori, $normKat) {
                $tokoh = $item->tokoh;
                $issues = array_map('strtolower', is_array($tokoh?->issues) ? $tokoh->issues : []);
                $roleCat = strtolower((string) ($tokoh?->role_category ?? ''));
                $roleCats = array_map('strtolower', is_array($tokoh?->role_categories) ? $tokoh->role_categories : []);
                $roleLabel = strtolower((string) $item->role_label);

                if (in_array($normKat, ['politik'], true)) {
                    return in_array('politik', $issues, true)
                        || in_array('pemilu', $issues, true)
                        || str_contains($roleCat, 'politik')
                        || str_contains($roleCat, 'legislatif')
                        || str_contains($roleCat, 'eksekutif')
                        || str_contains($roleLabel, 'politik')
                        || str_contains($roleLabel, 'legislatif')
                        || str_contains($roleLabel, 'eksekutif');
                }
                if (in_array($normKat, ['hukum'], true)) {
                    return in_array('hukum', $issues, true)
                        || in_array('korupsi', $issues, true)
                        || str_contains($roleCat, 'hukum')
                        || str_contains($roleCat, 'yudikatif')
                        || str_contains($roleLabel, 'hukum');
                }
                if (in_array($normKat, ['kebijakan'], true)) {
                    return in_array('kebijakan', $issues, true)
                        || in_array('ekonomi', $issues, true)
                        || in_array('sosial', $issues, true)
                        || in_array('pendidikan', $issues, true)
                        || str_contains($roleCat, 'ekonom')
                        || str_contains($roleCat, 'akademisi')
                        || str_contains($roleLabel, 'ekonom');
                }
                if (in_array($normKat, ['opini'], true)) {
                    return in_array('opini', $issues, true)
                        || in_array('sosial', $issues, true)
                        || str_contains($roleCat, 'aktivis')
                        || str_contains($roleCat, 'tokoh-masyarakat')
                        || str_contains($roleLabel, 'akademisi')
                        || str_contains($roleLabel, 'masyarakat')
                        || str_contains($roleLabel, 'pengamat');
                }

                return in_array($kategori, $issues, true)
                    || in_array($normKat, $issues, true)
                    || in_array($kategori, $roleCats, true)
                    || str_contains($roleCat, $normKat)
                    || str_contains($roleLabel, $normKat);
            })->values();
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $surveys = $surveys->filter(function (TokohSurvey $item) use ($needle) {
                $haystack = mb_strtolower(implode(' ', [
                    (string) $item->name,
                    (string) $item->role_label,
                    (string) ($item->tokoh?->position ?? ''),
                    (string) $item->bio,
                ]));

                return str_contains($haystack, $needle);
            })->values();
        }

        $userVotesBySurvey = [];
        if ($user && Schema::hasTable('isf_tokoh_survey_votes')) {
            $votes = TokohSurveyVote::query()
                ->where('user_id', $user->id)
                ->whereIn('tokoh_survey_id', $surveys->pluck('id'))
                ->get();
            foreach ($votes as $v) {
                $userVotesBySurvey[$v->tokoh_survey_id . ':' . $v->period_label] = $v;
            }
        }

        $categoryOptions = $this->resolveCategoryOptions();
        $categoryLabelMap = [];
        foreach ($categoryOptions as $opt) {
            $categoryLabelMap[$opt['value']] = $opt['label'];
        }

        $candidates = $surveys->map(function (TokohSurvey $item) use ($paywallLocked, $userVotesBySurvey, $config, $categoryLabelMap) {
            $voteKey = $item->id . ':' . $item->period_label;
            $myVote = $userVotesBySurvey[$voteKey] ?? null;
            return $this->serializeCandidate($item, $paywallLocked, $myVote, $config, $categoryLabelMap);
        })->values()->all();

        return response()->json([
            'config' => $config,
            'parameters' => TokohSurvey::PARAMETERS,
            'categories' => $categoryOptions,
            'candidates' => $candidates,
            'methodology' => [
                'summary' => 'Indeks Persepsi Member & Jejak Media ISF — bukan survei probabilistik tatap muka representatif nasional.',
                'whitelist_phase_1' => [
                    'Media berita nasional terverifikasi & terdaftar di Dewan Pers (mis. Kompas, Tempo, CNN Indonesia, LKBN Antara)',
                    'Domain resmi portal lembaga negara & produk regulasi (DPR, Kemenkeu, BPK, KPU, Setkab)',
                    'Laporan rilis publik lembaga survei nasional kredibel (Litbang Kompas, LSI, Indikator, SMRC, CSIS, dll.)',
                ],
                'excluded_sources' => 'Artikel opini editorial dan transkrip podcast internal ISF dikecualikan dari sumber skor AI untuk mencegah sirkularitas analitis.',
            ],
        ]);
    }

    /**
     * GET /api/isf/survei-tokoh/by-tokoh/{slug}
     * Mengembalikan hasil survei & evaluasi parameter untuk tab Detail Sosok.
     * Hanya terbuka penuh bila user memiliki role 'member' dan sudah menyelesaikan survei untuk sosok ini.
     */
    public function byTokoh(Request $request, string $slug): JsonResponse
    {
        if (! Schema::hasTable('isf_tokoh_surveys')) {
            return response()->json([
                'eligible_tab' => false,
                'user_has_voted' => false,
                'parameters' => TokohSurvey::PARAMETERS,
                'candidate' => null,
            ]);
        }

        TokohSurvey::ensureDefaultRecords();
        TokohSurvey::syncFromTokohs();

        $tokohId = Schema::hasTable('isf_tokohs')
            ? Tokoh::query()->where('slug', $slug)->value('id')
            : null;

        $survey = TokohSurvey::query()
            ->publicVisible()
            ->with(['tokoh:id,slug,name,position,role_category,role_categories,issues,photo_url,photo_focal,status', 'votes'])
            ->where(function ($q) use ($slug, $tokohId) {
                $q->where('slug', $slug);
                if ($tokohId) {
                    $q->orWhere('tokoh_id', $tokohId);
                }
            })
            ->first();

        if (! $survey) {
            return response()->json([
                'eligible_tab' => false,
                'user_has_voted' => false,
                'parameters' => TokohSurvey::PARAMETERS,
                'candidate' => null,
            ]);
        }

        $user = $request->user();
        $isMemberRole = $user ? $user->hasRole('member') : false;

        $myVote = null;
        if ($user && Schema::hasTable('isf_tokoh_survey_votes')) {
            $myVote = TokohSurveyVote::query()
                ->where('tokoh_survey_id', $survey->id)
                ->where('user_id', $user->id)
                ->where('period_label', $survey->period_label)
                ->first();
        }

        $eligibleTab = $isMemberRole && $myVote !== null;
        $config = $this->resolveConfig($user);

        if (! $eligibleTab) {
            return response()->json([
                'eligible_tab' => false,
                'user_has_voted' => $myVote !== null,
                'parameters' => TokohSurvey::PARAMETERS,
                'candidate' => null,
            ]);
        }

        return response()->json([
            'eligible_tab' => true,
            'user_has_voted' => true,
            'parameters' => TokohSurvey::PARAMETERS,
            'candidate' => $this->serializeCandidate($survey, false, $myVote, $config),
        ]);
    }

    public function vote(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Silakan masuk terlebih dahulu.'], 401);
        }

        if (! $this->canSubmitMemberVote($user)) {
            return response()->json([
                'message' => 'Pengisian survei sosok hanya tersedia untuk akun Member ISF.',
            ], 403);
        }

        $survey = TokohSurvey::query()
            ->publicVisible()
            ->where('slug', $slug)
            ->first();

        if (! $survey) {
            return response()->json(['message' => 'Survei sosok tidak ditemukan.'], 404);
        }

        if ($survey->survey_status !== 'open') {
            return response()->json(['message' => 'Periode survei sosok ini sedang ditutup.'], 422);
        }

        $rules = [];
        foreach (TokohSurvey::PARAMETERS as $param) {
            $rules['scores.' . $param['key']] = ['required', 'integer', 'min:1', 'max:10'];
        }
        $validated = $request->validate($rules);

        $alreadyVoted = TokohSurveyVote::query()
            ->where('tokoh_survey_id', $survey->id)
            ->where('user_id', $user->id)
            ->where('period_label', $survey->period_label)
            ->exists();

        if ($alreadyVoted) {
            return response()->json([
                'message' => 'Anda sudah memberikan penilaian untuk sosok ini pada periode aktif (kebijakan: 1 akun = 1 suara/periode).',
            ], 422);
        }

        $cleanScores = [];
        foreach (TokohSurvey::PARAMETERS as $param) {
            $key = $param['key'];
            $cleanScores[$key] = (int) $validated['scores'][$key];
        }

        $vote = DB::transaction(fn () => TokohSurveyVote::query()->create([
            'tokoh_survey_id' => $survey->id,
            'user_id' => $user->id,
            'period_label' => $survey->period_label,
            'scores' => $cleanScores,
        ]));

        $survey->load(['tokoh:id,slug,name,position,role_category,status', 'votes']);
        $config = $this->resolveConfig($user);

        return response()->json([
            'message' => 'Penilaian Anda berhasil dicatat untuk periode ' . $survey->period_label . '.',
            'candidate' => $this->serializeCandidate($survey, (bool) $config['paywall_locked'], $vote, $config),
        ], 201);
    }

    public function exportCsv(Request $request, string $slug): Response|StreamedResponse|JsonResponse
    {
        $user = $request->user();
        $config = $this->resolveConfig($user);
        if ($config['paywall_locked']) {
            return response()->json([
                'message' => 'Ekspor data hanya tersedia untuk akun Member ISF.',
            ], 403);
        }

        $survey = TokohSurvey::query()
            ->publicVisible()
            ->with('votes')
            ->where('slug', $slug)
            ->first();

        if (! $survey) {
            return response()->json(['message' => 'Survei sosok tidak ditemukan.'], 404);
        }

        $member = $survey->computedMemberBreakdown();
        $ai = $survey->computedAiBreakdown();

        $headers = [
            'Kode Sosok',
            'Nama Sosok',
            'Peran / Jabatan',
            'Periode Survei',
            'Status Survei',
            'Jumlah Suara Member',
            'Status Kalibrasi',
            'Rerata Member (0-100)',
            'Rerata AI (0-100)',
            'Parameter Evaluasi',
            'Skor Member (0-100)',
            'Skor AI (0-100)',
            'Status Bukti AI',
        ];

        $rows = [$headers];
        foreach (TokohSurvey::PARAMETERS as $param) {
            $key = $param['key'];
            $aiVal = $ai['scores'][$key];
            $rows[] = [
                $survey->code_id ?: strtoupper($survey->slug),
                $survey->name,
                $survey->role_label,
                $survey->period_label,
                ucfirst($survey->survey_status),
                $member['count'] . ' suara',
                $member['calibrated'] ? 'Terkalibrasi' : 'Sampel Awal',
                $member['average'] !== null ? number_format($member['average'] * 10, 1, '.', '') : '-',
                $ai['average'] !== null ? number_format($ai['average'] * 10, 1, '.', '') : '-',
                $param['label'],
                $member['scores'][$key] !== null ? number_format($member['scores'][$key] * 10, 1, '.', '') : '-',
                $aiVal !== null ? number_format($aiVal * 10, 1, '.', '') : '-',
                $ai['statuses'][$key] === 'verified' ? 'Terverifikasi' : 'Data Belum Cukup',
            ];
        }

        if (strtolower((string) $request->query('format', 'xlsx')) === 'csv') {
            $filename = 'survei-sosok-' . $survey->slug . '-' . now()->format('Y-m-d') . '.csv';

            return response()->streamDownload(function () use ($rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBFsep=,\r\n");
                foreach ($rows as $r) {
                    fputcsv($out, $r);
                }
                fclose($out);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $colWidths = [22, 34, 28, 22, 16, 22, 20, 24, 20, 26, 22, 18, 24];
        $xlsx = TokohCsvService::buildXlsxBinary($rows, $colWidths, 'survei_sosok_' . $survey->slug);
        $filename = 'survei-sosok-' . $survey->slug . '-' . now()->format('Y-m-d') . '.xlsx';

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    private function canSubmitMemberVote(User $user): bool
    {
        return $user->hasAnyRole(['member', 'admin', 'super-admin', 'editor']);
    }

    /**
     * @return array{paywall_enabled: bool, has_member_access: bool, paywall_locked: bool, default_min_respondents_threshold: int}
     */
    private function resolveConfig(?User $user): array
    {
        $settingVal = [];
        if (Schema::hasTable('isf_settings')) {
            $raw = Setting::query()->where('key', 'survei_tokoh_config')->value('value');
            if (is_array($raw)) {
                $settingVal = $raw;
            }
        }

        $paywallEnabled = array_key_exists('paywall_enabled', $settingVal)
            ? (bool) $settingVal['paywall_enabled']
            : (bool) config('isf.tokoh_survey.paywall_enabled', true);

        $defaultThreshold = array_key_exists('default_min_respondents_threshold', $settingVal)
            ? max(0, (int) $settingVal['default_min_respondents_threshold'])
            : max(0, (int) config('isf.tokoh_survey.default_min_respondents_threshold', 0));

        $hasMemberAccess = $user
            ? ((bool) $user->is_member || $user->hasAnyRole(['member', 'super-admin', 'admin']))
            : false;

        return [
            'paywall_enabled' => $paywallEnabled,
            'has_member_access' => $hasMemberAccess,
            'paywall_locked' => $paywallEnabled && ! $hasMemberAccess,
            'default_min_respondents_threshold' => $defaultThreshold,
        ];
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

    private function serializeCandidate(TokohSurvey $item, bool $paywallLocked, ?TokohSurveyVote $myVote, array $config, array $categoryLabelMap = []): array
    {
        $threshold = $item->min_respondents_threshold > 0
            ? $item->min_respondents_threshold
            : (int) ($config['default_min_respondents_threshold'] ?? 0);

        $member = $item->computedMemberBreakdown($threshold);
        $ai = $item->computedAiBreakdown();
        $aiStatus = strtolower((string) ($item->ai_status ?: 'auto_draft'));
        $allowedPublicAiStatuses = app()->environment(['local', 'staging', 'testing'])
            ? ['published', 'editor_checked']
            : ['published'];
        $aiPublicVisible = in_array($aiStatus, $allowedPublicAiStatuses, true);

        $tokohSlug = $item->tokoh?->slug ?: $item->slug;
        $rawCat = strtolower((string) ($item->tokoh?->role_category ?? ''));
        $rawCats = is_array($item->tokoh?->role_categories)
            ? array_values(array_unique(array_filter(array_map('strtolower', $item->tokoh->role_categories))))
            : [];
        if ($rawCat !== '' && ! in_array($rawCat, $rawCats, true)) {
            array_unshift($rawCats, $rawCat);
        }
        $primaryCat = $rawCats[0] ?? '';
        $catLabel = $categoryLabelMap[$primaryCat]
            ?? $item->tokoh?->role_category_label
            ?? ($primaryCat !== '' ? ucwords(str_replace('-', ' ', $primaryCat)) : ($item->role_label ?: 'Tokoh Nasional'));
        $tokohPosition = trim((string) ($item->tokoh?->position ?: '')) ?: (trim((string) $item->role_label) ?: null);

        $currentHistoryRow = [
            'period' => $item->period_label,
            'member' => $member['average'] !== null
                ? number_format($member['average'] * 10, 1) . ' / 100 (' . $member['count'] . ' suara)'
                : 'Belum ada data (0 suara)',
            'ai' => ($aiPublicVisible && $ai['average'] !== null)
                ? number_format($ai['average'] * 10, 1) . " / 100 ({$ai['valid_count']}/{$ai['total_count']} parameter)"
                : 'Data Belum Cukup',
            'status' => ucfirst($item->survey_status),
        ];

        $otherPeriodHistory = [];
        if ($item->relationLoaded('votes')) {
            $groupedByPeriod = $item->votes
                ->filter(fn ($v) => $v->period_label && $v->period_label !== $item->period_label)
                ->groupBy('period_label');
            foreach ($groupedByPeriod as $pLabel => $pVotes) {
                $vals = [];
                foreach ($pVotes as $pv) {
                    $sc = is_array($pv->scores) ? array_filter($pv->scores, 'is_numeric') : [];
                    if (count($sc) > 0) {
                        $vals[] = array_sum($sc) / count($sc);
                    }
                }
                $pAvg = count($vals) > 0 ? round(array_sum($vals) / count($vals), 1) : null;
                $otherPeriodHistory[] = [
                    'period' => (string) $pLabel,
                    'member' => $pAvg !== null
                        ? number_format($pAvg * 10, 1) . ' / 100 (' . $pVotes->count() . ' suara)'
                        : 'Belum ada data (0 suara)',
                    'ai' => 'Data Belum Cukup',
                    'status' => 'Closed',
                ];
            }
        }

        $history = array_merge([$currentHistoryRow], $otherPeriodHistory);

        $belowThreshold = $threshold > 0 && $member['count'] < $threshold;

        return [
            'id' => $item->id,
            'slug' => $item->slug,
            'tokoh_id' => $item->tokoh_id,
            'name' => $item->name,
            'role_label' => $catLabel,
            'tokoh_position' => $tokohPosition,
            'position' => $tokohPosition,
            'bio' => $item->bio,
            'code_id' => $item->code_id ?: strtoupper(str_replace('-', '', substr($item->slug, 0, 8))) . '-2026',
            'survey_status' => $item->survey_status,
            'period_label' => $item->period_label,
            'period_start' => $item->period_start?->format('Y-m-d'),
            'period_end' => $item->period_end?->format('Y-m-d'),
            'min_respondents_threshold' => $threshold,
            'below_threshold' => $belowThreshold,
            'tokoh_url' => '/sosok/' . $tokohSlug,
            'tokoh_slug' => $tokohSlug,
            'policy_matrix_url' => '/sosok/' . $tokohSlug . '/analisis',
            'photo_url' => $item->tokoh?->photo_url,
            'photo_focal' => $item->tokoh?->photo_focal,
            'role_category' => $primaryCat !== '' ? $primaryCat : $item->tokoh?->role_category,
            'role_categories' => $rawCats,
            'role_category_label' => $catLabel,
            'issues' => is_array($item->tokoh?->issues) ? $item->tokoh->issues : [],
            'member_track' => [
                'average' => $belowThreshold ? null : $member['average'],
                'count' => $member['count'],
                'calibrated' => $member['calibrated'],
                'scores' => ($paywallLocked || $belowThreshold) ? null : $member['scores'],
            ],
            'ai_track' => [
                'average' => $aiPublicVisible ? $ai['average'] : null,
                'status' => $item->ai_status,
                'public_visible' => $aiPublicVisible,
                'confidence' => $aiPublicVisible ? $item->ai_confidence : null,
                'valid_count' => $aiPublicVisible ? $ai['valid_count'] : 0,
                'total_count' => $ai['total_count'],
                'insufficient_evidence' => $aiPublicVisible ? $ai['insufficient_evidence'] : true,
                'scores' => ($paywallLocked || ! $aiPublicVisible) ? null : $ai['scores'],
                'statuses' => ($paywallLocked || ! $aiPublicVisible) ? null : $ai['statuses'],
                'citations' => ($paywallLocked || ! $aiPublicVisible) ? [] : (is_array($item->ai_citations) ? $item->ai_citations : []),
            ],
            'history' => $paywallLocked ? [] : $history,
            'user_has_voted' => $myVote !== null,
            'user_vote_scores' => $myVote?->scores,
        ];
    }
}
