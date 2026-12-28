<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\ChartRequest;
use App\Models\Isf\Chart;
use App\Services\Isf\IsfCacheService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * CMS API — ISF Insight & Data Grafik (feature: data_grafik).
 */
class ChartController extends CmsResourceController
{
    protected string $model = Chart::class;

    protected array $listColumns = [
        'id',
        'title',
        'aspek_evaluasi',
        'source_type',
        'article_id',
        'author_name',
        'unit',
        'is_share_mode',
        'overall_verdict',
        'verdict_mode',
        'sector',
        'order',
        'is_beranda',
        'is_sample',
        'status',
        'updated_at',
    ];

    protected array $searchColumns = ['title', 'author_name', 'aspek_evaluasi'];

    protected array $order = ['is_beranda' => 'desc', 'order' => 'asc', 'id' => 'asc'];

    /** Beranda primary chart currently shown on the public page. */
    protected function liveId(): ?int
    {
        return Chart::query()
            ->terbit()
            ->where('is_sample', false)
            ->where('is_beranda', true)
            ->orderBy('order')
            ->value('id');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:terbit,draf'],
            'slider' => ['nullable', 'in:in_slider,non_slider'],
            'source_type' => ['nullable', 'in:internal,eksternal'],
            'aspek' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        /** @var Builder $query */
        $query = Chart::query()
            ->select($this->listColumns)
            ->with([
                'article:id,title,slug,category',
                'sosoks:id,slug,name,position,photo_url,status',
            ]);

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%' . addcslashes($keyword, '\\%_') . '%';
            $query->where(function (Builder $q) use ($like) {
                foreach ($this->searchColumns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($slider = $request->query('slider')) {
            if ($slider === 'in_slider') {
                $query->where('is_beranda', true);
            } elseif ($slider === 'non_slider') {
                $query->where('is_beranda', false);
            }
        }

        if ($sourceType = $request->query('source_type')) {
            $query->where('source_type', $sourceType);
        }

        if ($aspek = trim((string) $request->query('aspek', ''))) {
            $query->where('aspek_evaluasi', 'like', '%' . addcslashes($aspek, '\\%_') . '%');
        }

        foreach ($this->order as $column => $direction) {
            $query->orderBy($column, $direction);
        }

        $perPage = (int) $request->query('per_page', 20);
        if ($perPage < 1 || $perPage > 500) {
            $perPage = 20;
        }

        return response()->json(array_merge(
            $query->paginate($perPage)->withQueryString()->toArray(),
            [
                'live_id' => $this->liveId(),
                'slider_count' => Chart::query()->where('is_beranda', true)->where('is_sample', false)->count(),
            ],
        ));
    }

    public function show(Chart $chart): JsonResponse
    {
        $chart->load([
            'article:id,title,slug,category,author_name,author_role,author_avatar,published_at',
            'sosoks:id,slug,name,position,photo_url,photo_focal,status',
        ]);

        $payload = $chart->toArray();
        $payload['sosok_ids'] = $chart->sosoks->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        return response()->json(['data' => $payload]);
    }

    public function store(ChartRequest $request): JsonResponse
    {
        $data = $request->validated();
        $sosokIds = $data['sosok_ids'] ?? [];
        unset($data['sosok_ids']);

        $data['is_beranda'] = false; // Pemilihan slider dilakukan dari CTA tabel (maks 3).

        if (! isset($data['order']) || $data['order'] === null || (int) $data['order'] < 1) {
            $data['order'] = max(1, ((int) Chart::max('order')) + 1);
        }

        $this->syncComputedVerdict($data);

        $chart = Chart::query()->create($data);
        if (! empty($sosokIds)) {
            $chart->sosoks()->sync(array_values(array_unique(array_map('intval', $sosokIds))));
        }

        IsfCacheService::clearAll();

        $chart->load(['article:id,title,slug,category', 'sosoks:id,slug,name,position,photo_url,photo_focal,status']);
        $payload = $chart->toArray();
        $payload['sosok_ids'] = $chart->sosoks->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        return response()->json(['data' => $payload], 201);
    }

    public function update(ChartRequest $request, Chart $chart): JsonResponse
    {
        $hasSosokIds = $request->has('sosok_ids');
        $data = $request->validated();
        $sosokIds = $data['sosok_ids'] ?? [];
        unset($data['sosok_ids']);

        if (! empty($data['is_sample'])) {
            $data['is_beranda'] = false;
        } else {
            unset($data['is_beranda']);
        }

        if (! isset($data['order']) || $data['order'] === null || (int) $data['order'] < 1) {
            $data['order'] = max(1, (int) $chart->order);
        }

        $this->syncComputedVerdict($data);

        $chart->update($data);
        if ($hasSosokIds) {
            $chart->sosoks()->sync(array_values(array_unique(array_map('intval', $sosokIds))));
        }

        $this->resequenceSliderOrders();
        IsfCacheService::clearAll();

        $chart->load(['article:id,title,slug,category', 'sosoks:id,slug,name,position,photo_url,photo_focal,status']);
        $payload = $chart->toArray();
        $payload['sosok_ids'] = $chart->sosoks->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        return response()->json(['data' => $payload]);
    }

    private function syncComputedVerdict(array &$data): void
    {
        if (($data['verdict_mode'] ?? 'auto') !== 'auto') {
            return;
        }

        $temp = new Chart($data);
        $resolved = $temp->resolveHierarchicalVerdict($data['data'] ?? []);
        if ($resolved && ! empty($resolved['label'])) {
            $data['overall_verdict'] = $resolved['label'];
        } elseif (! isset($data['overall_verdict'])) {
            $data['overall_verdict'] = null;
        }
    }

    public function toggleBeranda(Request $request, Chart $chart): JsonResponse
    {
        $action = $request->input('action');
        $order = $request->input('order');

        if ($action !== 'off') {
            if ($chart->is_sample) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data uji (sample) tidak dapat ditampilkan di Slider Beranda.',
                ], 422);
            }
            if ($chart->status !== 'terbit') {
                return response()->json([
                    'success' => false,
                    'message' => 'ISF Insight berstatus draf tidak dapat ditampilkan di Slider Beranda.',
                ], 422);
            }
        }

        if ($action === 'off') {
            $chart->update(['is_beranda' => false]);
            $this->resequenceSliderOrders();
            IsfCacheService::clearAll();

            return response()->json([
                'success' => true,
                'message' => 'ISF Insight berhasil dilepas dari Slider Beranda.',
                'data' => $chart->fresh(),
                'slider_count' => Chart::query()->where('is_beranda', true)->where('is_sample', false)->count(),
            ]);
        }

        if ($order !== null) {
            $targetOrder = max(1, min(3, (int) $order));
            $oldOrder = $chart->is_beranda ? max(1, (int) $chart->order) : null;

            if (! $chart->is_beranda) {
                $activeCount = Chart::query()->where('is_beranda', true)->where('is_sample', false)->count();
                if ($activeCount >= 3) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Maksimal 3 ISF Insight aktif di Slider Beranda. Nonaktifkan salah satu terlebih dahulu.',
                    ], 422);
                }
            }

            if ($oldOrder && $oldOrder !== $targetOrder) {
                if ($targetOrder < $oldOrder) {
                    Chart::query()
                        ->whereKeyNot($chart->id)
                        ->where('is_beranda', true)
                        ->whereBetween('order', [$targetOrder, $oldOrder - 1])
                        ->increment('order');
                } else {
                    Chart::query()
                        ->whereKeyNot($chart->id)
                        ->where('is_beranda', true)
                        ->whereBetween('order', [$oldOrder + 1, $targetOrder])
                        ->decrement('order');
                }
            }

            $chart->update([
                'is_beranda' => true,
                'order' => $targetOrder,
            ]);
            $this->resequenceSliderOrders();
            IsfCacheService::clearAll();

            return response()->json([
                'success' => true,
                'message' => 'Posisi Slider ISF Insight berhasil diperbarui.',
                'data' => $chart->fresh(),
                'slider_count' => Chart::query()->where('is_beranda', true)->where('is_sample', false)->count(),
            ]);
        }

        $next = ! $chart->is_beranda;
        if ($next) {
            $activeCount = Chart::query()->where('is_beranda', true)->where('is_sample', false)->count();
            if ($activeCount >= 3) {
                return response()->json([
                    'success' => false,
                    'message' => 'Maksimal 3 ISF Insight aktif di Slider Beranda. Nonaktifkan salah satu terlebih dahulu.',
                ], 422);
            }

            $maxOrder = (int) Chart::query()->where('is_beranda', true)->max('order');
            $chart->update([
                'is_beranda' => true,
                'order' => min(3, max(1, $maxOrder + 1)),
            ]);
        } else {
            $chart->update(['is_beranda' => false]);
        }

        $this->resequenceSliderOrders();
        IsfCacheService::clearAll();

        return response()->json([
            'success' => true,
            'message' => $next
                ? 'ISF Insight berhasil ditambahkan ke Slider Beranda.'
                : 'ISF Insight berhasil dilepas dari Slider Beranda.',
            'data' => $chart->fresh(),
            'slider_count' => Chart::query()->where('is_beranda', true)->where('is_sample', false)->count(),
        ]);
    }

    public function toggleStatus(Chart $chart): JsonResponse
    {
        $nextStatus = $chart->status === 'terbit' ? 'draf' : 'terbit';
        $updates = ['status' => $nextStatus];
        if ($nextStatus !== 'terbit' && $chart->is_beranda) {
            $updates['is_beranda'] = false;
        }
        $chart->update($updates);
        $this->resequenceSliderOrders();
        IsfCacheService::clearAll();

        return response()->json([
            'success' => true,
            'message' => $nextStatus === 'terbit'
                ? 'ISF Insight berhasil diterbitkan.'
                : 'ISF Insight diubah menjadi draf.',
            'data' => $chart->fresh(),
            'slider_count' => Chart::query()->where('is_beranda', true)->where('is_sample', false)->count(),
        ]);
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|integer',
            'items.*.order' => 'required|integer|min:1',
        ]);

        foreach ($validated['items'] as $item) {
            Chart::where('id', $item['id'])->update(['order' => max(1, (int) $item['order'])]);
        }

        $this->resequenceSliderOrders();
        IsfCacheService::clearAll();

        return response()->json(['message' => 'Urutan ISF Insight berhasil diperbarui.']);
    }

    public function destroy(Chart $chart): Response
    {
        $response = $this->destroyModel($chart);
        $this->resequenceSliderOrders();

        return $response;
    }

    /**
     * GET /api/cms/options/charts — {id, title, status} list for the isu "Visual Kunci" select.
     */
    public function options(): JsonResponse
    {
        return response()->json([
            'data' => Chart::query()->orderBy('title')->get(['id', 'title', 'status']),
        ]);
    }

    private function resequenceSliderOrders(): void
    {
        $sliders = Chart::query()
            ->where('is_beranda', true)
            ->where('is_sample', false)
            ->orderBy('order')
            ->orderBy('id')
            ->get(['id', 'order']);

        foreach ($sliders as $idx => $item) {
            $pos = $idx + 1;
            if ((int) $item->order !== $pos) {
                $item->update(['order' => $pos]);
            }
        }
    }
}
