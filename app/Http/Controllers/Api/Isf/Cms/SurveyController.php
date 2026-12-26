<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\SurveyRequest;
use App\Models\Isf\Survey;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * CMS API — Manajemen Survei (feature: survei).
 */
class SurveyController extends CmsResourceController
{
    protected string $model = Survey::class;

    protected array $listColumns = [
        'id', 'title', 'slug', 'institution', 'thumbnail_url', 'is_isf', 'topic', 'region',
        'survey_period', 'release_date', 'sample_size', 'margin_of_error',
        'headline_stat_value', 'headline_stat_label', 'is_featured', 'is_member_active',
        'mode_survei', 'result_visibility', 'is_closed', 'estimated_minutes', 'order', 'status', 'created_at', 'updated_at',
    ];

    protected array $searchColumns = ['title', 'institution', 'summary', 'expert_analysis', 'headline_stat_label'];

    protected array $filterColumns = ['topic', 'region', 'is_isf', 'is_featured', 'status', 'mode_survei', 'is_closed'];

    protected array $order = ['release_date' => 'desc', 'id' => 'desc'];

    public function show(Survey $survei): JsonResponse
    {
        return $this->showModel($survei);
    }

    public function store(SurveyRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(SurveyRequest $request, Survey $survei): JsonResponse
    {
        return $this->updateModel($survei, $request->validated());
    }

    public function destroy(Survey $survei): Response
    {
        return $this->destroyModel($survei);
    }

    public function batch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:delete,move_category'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:isf_surveys,id'],
            'topic' => ['required_if:action,move_category', 'nullable', 'string', Rule::in(['politik', 'ekonomi', 'sosial', 'hukum'])],
        ]);

        $items = Survey::query()->whereIn('id', $validated['ids'])->get();
        if ($items->isEmpty()) {
            return response()->json(['message' => 'Tidak ada survei yang dipilih.'], 422);
        }

        if ($validated['action'] === 'delete') {
            foreach ($items as $survey) {
                $survey->delete();
            }
            IsfCacheService::clearAll();

            return response()->json([
                'message' => "{$items->count()} survei berhasil dihapus.",
                'affected' => $items->count(),
            ]);
        }

        foreach ($items as $survey) {
            $survey->update(['topic' => $validated['topic']]);
        }
        IsfCacheService::clearAll();

        return response()->json([
            'message' => "Kategori isu untuk {$items->count()} survei berhasil diperbarui.",
            'affected' => $items->count(),
        ]);
    }
}

