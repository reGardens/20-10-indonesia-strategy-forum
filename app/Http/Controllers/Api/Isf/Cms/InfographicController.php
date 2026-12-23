<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\InfographicRequest;
use App\Models\Isf\Infographic;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * CMS API — Infografik (feature: infografik).
 */
class InfographicController extends CmsResourceController
{
    protected string $model = Infographic::class;

    protected array $listColumns = [
        'id',
        'slug',
        'title',
        'category',
        'visual_type',
        'credit_team',
        'curator_name',
        'data_period',
        'image_url',
        'thumbnail_url',
        'image_alt',
        'published_at',
        'status',
        'show_in_beranda',
        'beranda_order',
        'updated_at',
    ];

    protected array $searchColumns = ['title', 'slug'];

    protected array $order = ['show_in_beranda' => 'desc', 'beranda_order' => 'asc', 'id' => 'desc'];

    public function index(Request $request): JsonResponse
    {
        $response = parent::index($request);
        $payload = $response->getData(true);
        $payload['beranda_count'] = Infographic::query()->where('show_in_beranda', true)->count();

        return response()->json($payload);
    }

    public function show(Infographic $infographic): JsonResponse
    {
        return $this->showModel($infographic);
    }

    public function store(InfographicRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(InfographicRequest $request, Infographic $infographic): JsonResponse
    {
        $data = $request->validated();
        if (($data['status'] ?? $infographic->status) !== 'terbit' && $infographic->show_in_beranda) {
            $data['show_in_beranda'] = false;
            $data['beranda_order'] = null;
        }

        $res = $this->updateModel($infographic, $data);
        $this->resequenceBeranda();

        return $res;
    }

    public function toggleBeranda(Request $request, Infographic $infographic): JsonResponse
    {
        $action = $request->input('action');
        $order = $request->input('order');

        if ($action !== 'off' && $infographic->status !== 'terbit') {
            return response()->json([
                'success' => false,
                'message' => 'Infografik berstatus draf tidak dapat ditampilkan di Beranda.',
            ], 422);
        }

        if ($action === 'off') {
            $infographic->update([
                'show_in_beranda' => false,
                'beranda_order' => null,
            ]);
            $this->resequenceBeranda();
            IsfCacheService::clearBeranda();
            IsfCacheService::clearInfografik();

            return response()->json([
                'success' => true,
                'message' => 'Infografik berhasil dilepas dari section Beranda.',
                'data' => $infographic->fresh(),
                'beranda_count' => Infographic::query()->where('show_in_beranda', true)->count(),
            ]);
        }

        if ($order !== null) {
            $targetOrder = max(1, min(6, (int) $order));
            $oldOrder = $infographic->show_in_beranda ? $infographic->beranda_order : null;

            if (! $infographic->show_in_beranda) {
                $activeCount = Infographic::query()->where('show_in_beranda', true)->count();
                if ($activeCount >= 6) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Maksimal 6 infografik tampil di Beranda (2 kartu besar + 4 kartu kecil). Nonaktifkan salah satu terlebih dahulu.',
                    ], 422);
                }
            }

            if ($oldOrder && $oldOrder !== $targetOrder) {
                if ($targetOrder < $oldOrder) {
                    Infographic::query()
                        ->whereKeyNot($infographic->id)
                        ->where('show_in_beranda', true)
                        ->whereBetween('beranda_order', [$targetOrder, $oldOrder - 1])
                        ->increment('beranda_order');
                } else {
                    Infographic::query()
                        ->whereKeyNot($infographic->id)
                        ->where('show_in_beranda', true)
                        ->whereBetween('beranda_order', [$oldOrder + 1, $targetOrder])
                        ->decrement('beranda_order');
                }
            } elseif (! $oldOrder) {
                Infographic::query()
                    ->where('show_in_beranda', true)
                    ->where('beranda_order', '>=', $targetOrder)
                    ->increment('beranda_order');
            }

            $infographic->update([
                'show_in_beranda' => true,
                'beranda_order' => $targetOrder,
            ]);
            $this->resequenceBeranda();
            IsfCacheService::clearBeranda();
            IsfCacheService::clearInfografik();

            return response()->json([
                'success' => true,
                'message' => 'Posisi infografik di Beranda berhasil diperbarui.',
                'data' => $infographic->fresh(),
                'beranda_count' => Infographic::query()->where('show_in_beranda', true)->count(),
            ]);
        }

        $next = ! $infographic->show_in_beranda;
        if ($next) {
            $activeCount = Infographic::query()->where('show_in_beranda', true)->count();
            if ($activeCount >= 6) {
                return response()->json([
                    'success' => false,
                    'message' => 'Maksimal 6 infografik tampil di Beranda (2 kartu besar + 4 kartu kecil). Nonaktifkan salah satu terlebih dahulu.',
                ], 422);
            }

            $maxOrder = (int) Infographic::query()->where('show_in_beranda', true)->max('beranda_order');
            $infographic->update([
                'show_in_beranda' => true,
                'beranda_order' => min(6, $maxOrder + 1),
            ]);
        } else {
            $infographic->update([
                'show_in_beranda' => false,
                'beranda_order' => null,
            ]);
        }

        $this->resequenceBeranda();
        IsfCacheService::clearBeranda();
        IsfCacheService::clearInfografik();

        return response()->json([
            'success' => true,
            'message' => $next
                ? 'Infografik berhasil dipilih untuk tampil di Beranda.'
                : 'Infografik berhasil dilepas dari Beranda.',
            'data' => $infographic->fresh(),
            'beranda_count' => Infographic::query()->where('show_in_beranda', true)->count(),
        ]);
    }

    public function destroy(Infographic $infographic): Response
    {
        $res = $this->destroyModel($infographic);
        $this->resequenceBeranda();

        return $res;
    }

    private function resequenceBeranda(): void
    {
        $items = Infographic::query()
            ->where('show_in_beranda', true)
            ->orderByRaw('CASE WHEN beranda_order IS NULL THEN 99 ELSE beranda_order END ASC')
            ->orderBy('id')
            ->get(['id', 'beranda_order']);

        foreach ($items as $idx => $row) {
            $pos = $idx + 1;
            if ((int) $row->beranda_order !== $pos) {
                $row->update(['beranda_order' => $pos]);
            }
        }
    }
}
