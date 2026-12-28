<?php

namespace App\Http\Controllers\Api\Isf;

use App\Http\Controllers\Controller;
use App\Http\Requests\Isf\MemberSurveyResponseRequest;
use App\Models\Isf\Survey;
use App\Models\Isf\SurveyResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberSurveyController extends Controller
{
    /**
     * GET /api/isf/member/survei — Katalog survei aktif dengan status pengisian per member.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $surveys = Survey::query()
            ->where('status', 'terbit')
            ->where('is_member_active', true)
            ->orderByDesc('release_date')
            ->orderByDesc('id')
            ->get();

        $responsesByUser = $user
            ? SurveyResponse::where('user_id', $user->id)
                ->whereIn('survey_id', $surveys->pluck('id'))
                ->get()
                ->keyBy('survey_id')
            : collect();

        $data = $surveys->map(function (Survey $survey) use ($responsesByUser) {
            $resp = $responsesByUser->get($survey->id);
            $questions = is_array($survey->questions) ? $survey->questions : [];
            $totalQuestions = count($questions);

            $memberStatus = 'belum_diisi';
            $progress = 0;
            $answeredCount = 0;

            if ($resp) {
                if ($resp->status === 'completed') {
                    $memberStatus = 'selesai';
                    $progress = 100;
                    $answeredCount = $totalQuestions;
                } else {
                    $memberStatus = 'draft';
                    $answers = is_array($resp->answers) ? $resp->answers : [];
                    $answeredCount = count(array_filter($answers, fn ($v) => !empty($v)));
                    $progress = $totalQuestions > 0 ? (int) round(($answeredCount / $totalQuestions) * 100) : 50;
                }
            }

            return [
                'id' => $survey->id,
                'title' => $survey->title,
                'slug' => $survey->slug,
                'institution' => $survey->institution,
                'is_isf' => (bool) $survey->is_isf,
                'topic' => $survey->topic,
                'region' => $survey->region,
                'survey_period' => $survey->survey_period,
                'estimated_minutes' => $survey->estimated_minutes ?: 5,
                'mode_survei' => $survey->mode_survei ?: 'member_poll',
                'result_visibility' => $survey->result_visibility ?: 'hidden_until_closed',
                'is_closed' => (bool) $survey->is_closed,
                'can_view_results' => $survey->canViewResults(),
                'topic_label' => $survey->topicShortLabel(),
                'region_label' => $survey->regionLabel(),
                'channel_key' => $survey->channelKey(),
                'channel_label' => $survey->channelLabel(),
                'editorial_intro' => $survey->editorial_intro,
                'total_questions' => $totalQuestions,
                'answered_count' => $answeredCount,
                'member_status' => $memberStatus, // belum_diisi | draft | selesai
                'progress' => $progress,
                'completed_at' => $resp?->completed_at?->format('d M Y H:i'),
                'updated_at' => $resp?->updated_at?->format('d M Y H:i'),
            ];
        });

        return response()->json([
            'data' => $data,
            'can_participate' => $user ? $user->canFillSurvey() : true,
        ]);
    }

    /**
     * GET /api/isf/member/survei/widget — Data ringkasan survei untuk Member Dashboard.
     */
    public function widget(Request $request): JsonResponse
    {
        $user = $request->user();

        $surveys = Survey::query()
            ->where('status', 'terbit')
            ->where('is_member_active', true)
            ->orderByDesc('release_date')
            ->orderByDesc('id')
            ->get();

        $responsesByUser = $user
            ? SurveyResponse::where('user_id', $user->id)
                ->whereIn('survey_id', $surveys->pluck('id'))
                ->get()
                ->keyBy('survey_id')
            : collect();

        $waitingList = [];
        $draftList = [];
        $completedList = [];

        foreach ($surveys as $survey) {
            $resp = $responsesByUser->get($survey->id);
            $questions = is_array($survey->questions) ? $survey->questions : [];
            $totalQuestions = count($questions);

            $item = [
                'id' => $survey->id,
                'title' => $survey->title,
                'slug' => $survey->slug,
                'topic' => $survey->topic,
                'estimated_minutes' => $survey->estimated_minutes ?: 5,
                'total_questions' => $totalQuestions,
                'is_isf' => (bool) $survey->is_isf,
            ];

            if ($resp && $resp->status === 'completed') {
                $item['completed_at'] = $resp->completed_at?->format('d M Y');
                $completedList[] = $item;
            } elseif ($resp && $resp->status === 'draft') {
                $answers = is_array($resp->answers) ? $resp->answers : [];
                $answeredCount = count(array_filter($answers, fn ($v) => !empty($v)));
                $item['progress'] = $totalQuestions > 0 ? (int) round(($answeredCount / $totalQuestions) * 100) : 50;
                $item['updated_at'] = $resp->updated_at?->diffForHumans();
                $draftList[] = $item;
            } else {
                $waitingList[] = $item;
            }
        }

        return response()->json([
            'can_participate' => $user ? $user->canFillSurvey() : true,
            'summary' => [
                'total_active' => $surveys->count(),
                'waiting_count' => count($waitingList),
                'draft_count' => count($draftList),
                'completed_count' => count($completedList),
            ],
            'survei_menunggu' => array_slice(array_merge($draftList, $waitingList), 0, 5),
            'survei_belum_diisi' => $waitingList,
            'survei_draft' => $draftList,
            'survei_selesai' => $completedList,
        ]);
    }

    /**
     * GET /api/isf/member/survei/{id} — Detail survei, pertanyaan, dan respon member.
     */
    public function show(Request $request, $id): JsonResponse
    {
        $survey = $this->findSurvey($id);
        if (!$survey) {
            return response()->json(['message' => 'Survei tidak ditemukan atau belum aktif.'], 404);
        }

        $user = $request->user();
        $response = $user
            ? SurveyResponse::where('survey_id', $survey->id)
                ->where('user_id', $user->id)
                ->first()
            : null;

        $questions = is_array($survey->questions) ? $survey->questions : [];

        // Pre-fill demografi default jika belum tersimpan di draf
        $demographics = $response?->demographics ?? [
            'age' => '',
            'domicile' => '',
            'profession' => '',
        ];

        return response()->json([
            'survey' => [
                'id' => $survey->id,
                'title' => $survey->title,
                'slug' => $survey->slug,
                'institution' => $survey->institution,
                'topic' => $survey->topic,
                'region' => $survey->region,
                'survey_period' => $survey->survey_period,
                'estimated_minutes' => $survey->estimated_minutes ?: 5,
                'mode_survei' => $survey->mode_survei ?: 'member_poll',
                'result_visibility' => $survey->result_visibility ?: 'hidden_until_closed',
                'is_closed' => (bool) $survey->is_closed,
                'can_view_results' => $survey->canViewResults(),
                'topic_label' => $survey->topicShortLabel(),
                'region_label' => $survey->regionLabel(),
                'channel_key' => $survey->channelKey(),
                'channel_label' => $survey->channelLabel(),
                'editorial_intro' => $survey->editorial_intro,
                'sample_size' => $survey->sample_size,
                'pdf_path' => $survey->pdf_path,
                'pdf_size' => $survey->pdf_size,
                'chart_data' => $survey->canViewResults() ? $survey->chart_data : ['segments' => []],
                'questions' => $questions,
                'is_isf' => (bool) $survey->is_isf,
            ],
            'response' => $response ? [
                'id' => $response->id,
                'status' => $response->status,
                'answers' => $response->answers ?? (object)[],
                'demographics' => $demographics,
                'current_step' => $response->current_step ?? 1,
                'completed_at' => $response->completed_at?->format('d M Y H:i'),
            ] : null,
            'is_completed' => $response?->status === 'completed',
            'is_draft' => $response?->status === 'draft',
            'can_participate' => $user ? $user->canFillSurvey() : true,
        ]);
    }

    /**
     * POST /api/isf/member/survei/{id}/draft — Simpan draf jawaban sementara (Auto-Save / Simpan).
     */
    public function saveDraft(MemberSurveyResponseRequest $request, $id): JsonResponse
    {
        $survey = $this->findSurvey($id);
        if (!$survey) {
            return response()->json(['message' => 'Survei tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user->canFillSurvey()) {
            return response()->json([
                'message' => 'Akun pengguna (User) tidak memiliki izin mengisi survei. Fitur pengisian survei hanya tersedia untuk Member ISF.',
            ], 403);
        }

        if ($survey->is_closed) {
            return response()->json([
                'message' => 'Periode pengisian survei ini telah ditutup oleh redaksi.',
            ], 422);
        }

        $validated = $request->validated();

        $result = DB::transaction(function () use ($survey, $user, $validated) {
            // Kunci baris respons agar draf tidak menimpa jawaban final akibat race condition
            $existing = SurveyResponse::where('survey_id', $survey->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($existing && $existing->status === 'completed') {
                return null;
            }

            return SurveyResponse::updateOrCreate(
                [
                    'survey_id' => $survey->id,
                    'user_id' => $user->id,
                ],
                [
                    'status' => 'draft',
                    'answers' => $validated['answers'] ?? [],
                    'demographics' => $validated['demographics'] ?? [],
                    'current_step' => (int) ($validated['current_step'] ?? 1),
                ]
            );
        });

        if (! $result) {
            return response()->json([
                'message' => 'Survei ini sudah diselesaikan dan tidak dapat diubah kembali.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Draf berhasil disimpan.',
            'saved_at' => now()->format('H:i:s'),
            'response_id' => $result->id,
        ]);
    }

    /**
     * POST /api/isf/member/survei/{id}/submit — Kirim jawaban final dengan pencegahan double-voting.
     */
    public function submit(MemberSurveyResponseRequest $request, $id): JsonResponse
    {
        $survey = $this->findSurvey($id);
        if (!$survey) {
            return response()->json(['message' => 'Survei tidak ditemukan.'], 404);
        }

        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user->canFillSurvey()) {
            return response()->json([
                'message' => 'Akun pengguna (User) tidak memiliki izin mengisi survei. Fitur pengisian survei hanya tersedia untuk Member ISF.',
            ], 403);
        }

        if ($survey->is_closed) {
            return response()->json([
                'message' => 'Periode pengisian survei ini telah ditutup oleh redaksi.',
            ], 422);
        }

        $validated = $request->validated();
        $answers = $validated['answers'] ?? [];
        $demographics = $validated['demographics'] ?? [];

        // 1. Validasi Pertanyaan Wajib (Required)
        $questions = is_array($survey->questions) ? $survey->questions : [];
        $errors = [];

        foreach ($questions as $q) {
            $qId = $q['id'] ?? null;
            if (!$qId) continue;

            $isRequired = !empty($q['required']);
            $ans = $answers[$qId] ?? null;

            if ($isRequired) {
                if (is_null($ans) || $ans === '' || (is_array($ans) && empty($ans))) {
                    $errors["answers.{$qId}"] = "Pertanyaan \"{$q['question']}\" wajib diisi.";
                }
            }
        }

        // 2. Validasi Data Demografi Wajib
        if (empty($demographics['age'])) {
            $errors['demographics.age'] = 'Kelompok usia wajib dipilih untuk analisis segmen data.';
        }
        if (empty($demographics['domicile'])) {
            $errors['demographics.domicile'] = 'Domisili wilayah wajib diisi.';
        }
        if (empty($demographics['profession'])) {
            $errors['demographics.profession'] = 'Latar belakang profesi wajib dipilih.';
        }

        if (!empty($errors)) {
            return response()->json([
                'message' => 'Mohon lengkapi semua isian wajib sebelum mengirim jawaban.',
                'errors' => $errors,
            ], 422);
        }

        // 3. Simpan Final Jawaban secara Atomik dengan Row Lock (Pencegahan Race Condition & Double-Voting)
        try {
            $saved = DB::transaction(function () use ($survey, $user, $answers, $demographics) {
                $existing = SurveyResponse::where('survey_id', $survey->id)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing && $existing->status === 'completed') {
                    return false;
                }

                SurveyResponse::updateOrCreate(
                    [
                        'survey_id' => $survey->id,
                        'user_id' => $user->id,
                    ],
                    [
                        'status' => 'completed',
                        'answers' => $answers,
                        'demographics' => $demographics,
                        'completed_at' => now(),
                    ]
                );

                return true;
            });
        } catch (QueryException $e) {
            // Tangkap benturan unique key (survey_id, user_id) bila dua request submit pertama tiba bersamaan
            if ($e->getCode() === '23000') {
                return response()->json([
                    'message' => 'Anda sudah pernah mengisi survei ini. Satu akun hanya dapat memberikan satu suara.',
                ], 422);
            }
            throw $e;
        }

        if (! $saved) {
            return response()->json([
                'message' => 'Anda sudah pernah mengisi survei ini. Satu akun hanya dapat memberikan satu suara.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Terima kasih! Jawaban survei Anda berhasil dikirim dan dicatat.',
            'redirect' => "/member/survei/{$survey->id}/selesai",
        ]);
    }

    /**
     * GET /api/isf/member/survei/{id}/results — Tampilkan grafik hasil sementara khusus untuk member sebagai reward.
     */
    public function results(Request $request, $id): JsonResponse
    {
        $survey = $this->findSurvey($id);
        if (!$survey) {
            return response()->json(['message' => 'Survei tidak ditemukan.'], 404);
        }

        $user = $request->user();
        $response = $user
            ? SurveyResponse::where('survey_id', $survey->id)
                ->where('user_id', $user->id)
                ->first()
            : null;

        $completedCount = SurveyResponse::where('survey_id', $survey->id)
            ->where('status', 'completed')
            ->count();

        return response()->json([
            'survey' => [
                'id' => $survey->id,
                'title' => $survey->title,
                'slug' => $survey->slug,
                'institution' => $survey->institution,
                'headline_stat_value' => $survey->headline_stat_value,
                'headline_stat_label' => $survey->headline_stat_label,
                'summary' => $survey->summary,
                'expert_analysis' => $survey->expert_analysis,
                'mode_survei' => $survey->mode_survei ?: 'member_poll',
                'result_visibility' => $survey->result_visibility ?: 'hidden_until_closed',
                'is_closed' => (bool) $survey->is_closed,
                'can_view_results' => $survey->canViewResults(),
                'chart_data' => $survey->resolvedChartData(),
                'sample_size' => $survey->sample_size,
            ],
            'user_response' => $response ? [
                'status' => $response->status,
                'completed_at' => $response->completed_at?->format('d M Y H:i'),
                'answers' => $response->answers,
            ] : null,
            'stats' => [
                'total_member_respondents' => $completedCount,
            ],
        ]);
    }

    protected function findSurvey($id): ?Survey
    {
        return Survey::query()
            ->where('is_member_active', true)
            ->where(function ($q) use ($id) {
                if (is_numeric($id)) {
                    $q->where('id', (int) $id);
                } else {
                    $q->where('slug', $id);
                }
            })
            ->first();
    }
}
