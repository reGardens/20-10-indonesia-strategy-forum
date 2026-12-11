<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\AlertRequest;
use App\Models\Isf\Alert;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * CMS API — Alert Peringatan Dini (feature: alert).
 */
class AlertController extends CmsResourceController
{
    protected string $model = Alert::class;

    protected array $listColumns = ['id', 'title', 'priority', 'date', 'sektor', 'status', 'updated_at'];

    protected array $searchColumns = ['title', 'sektor'];

    protected array $order = ['id' => 'desc'];

    public function show(Alert $alert): JsonResponse
    {
        return $this->showModel($alert);
    }

    public function store(AlertRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(AlertRequest $request, Alert $alert): JsonResponse
    {
        return $this->updateModel($alert, $request->validated());
    }

    public function destroy(Alert $alert): Response
    {
        return $this->destroyModel($alert);
    }

    public function batch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:delete,move_category'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:isf_alerts,id'],
            'sektor' => ['required_if:action,move_category', 'nullable', 'string', 'max:100'],
        ]);

        $items = Alert::query()->whereIn('id', $validated['ids'])->get();
        if ($items->isEmpty()) {
            return response()->json(['message' => 'Tidak ada alert yang dipilih.'], 422);
        }

        if ($validated['action'] === 'delete') {
            foreach ($items as $alert) {
                $alert->delete();
            }
            IsfCacheService::clearAll();

            return response()->json([
                'message' => "{$items->count()} alert peringatan dini berhasil dihapus.",
                'affected' => $items->count(),
            ]);
        }

        $sektor = trim((string) $validated['sektor']);
        foreach ($items as $alert) {
            $alert->update(['sektor' => $sektor]);
        }
        IsfCacheService::clearAll();

        return response()->json([
            'message' => "Sektor untuk {$items->count()} alert berhasil diperbarui.",
            'affected' => $items->count(),
        ]);
    }
}
