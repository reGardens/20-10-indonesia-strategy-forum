<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\SosokPolicyRequest;
use App\Models\Isf\SosokPolicy;
use App\Models\Isf\Tokoh;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * CMS API — Master Kebijakan & Regulasi (Tab Analisis ISF Sosok) (feature: kebijakan_sosok).
 */
class SosokPolicyController extends CmsResourceController
{
    protected string $model = SosokPolicy::class;

    protected array $listColumns = [
        'id', 'nama', 'slug', 'deskripsi', 'urutan', 'status', 'created_at', 'updated_at',
    ];

    protected array $searchColumns = ['nama', 'slug', 'deskripsi'];

    protected array $filterColumns = ['status'];

    protected array $order = ['urutan' => 'asc', 'nama' => 'asc', 'id' => 'asc'];

    public function show(SosokPolicy $kebijakanSosok): JsonResponse
    {
        return $this->showModel($kebijakanSosok);
    }

    public function options(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = SosokPolicy::query()
            ->terbit()
            ->select(['id', 'nama', 'slug', 'deskripsi', 'urutan'])
            ->orderBy('urutan', 'asc')
            ->orderBy('nama', 'asc');

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%'.addcslashes($keyword, '\\%_').'%';
            $query->where(function ($q) use ($like) {
                $q->where('nama', 'like', $like)->orWhere('slug', 'like', $like);
            });
        }

        $perPage = min(200, max(1, (int) $request->query('per_page', 100)));
        $paginated = $query->paginate($perPage);

        return response()->json([
            'data' => $paginated->items(),
            'total' => $paginated->total(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
        ]);
    }

    public function usage(SosokPolicy $kebijakanSosok): JsonResponse
    {
        $tokohCount = Tokoh::query()
            ->whereHas('relatedPolicies', fn ($rel) => $rel->where('isf_sosok_policies.id', $kebijakanSosok->id))
            ->count();

        return response()->json([
            'data' => [
                'is_lembaga' => true,
                'tokoh' => $tokohCount,
                'articles' => 0,
                'other_content' => $tokohCount,
                'total' => $tokohCount,
            ],
        ]);
    }

    public function store(SosokPolicyRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(SosokPolicyRequest $request, SosokPolicy $kebijakanSosok): JsonResponse
    {
        $validated = $request->validated();
        $kebijakanSosok->update($validated);
        IsfCacheService::clearAll();

        return response()->json(['data' => $kebijakanSosok->fresh()]);
    }

    public function destroy(SosokPolicy $kebijakanSosok): Response|JsonResponse
    {
        $tokohCount = Tokoh::query()
            ->whereHas('relatedPolicies', fn ($rel) => $rel->where('isf_sosok_policies.id', $kebijakanSosok->id))
            ->count();

        if ($tokohCount > 0) {
            return response()->json([
                'message' => "Tidak dapat menghapus kebijakan & regulasi \"{$kebijakanSosok->nama}\" karena masih terhubung dengan {$tokohCount} profil sosok. Lepas tautan terlebih dahulu.",
                'counts' => [
                    'tokoh' => $tokohCount,
                    'total' => $tokohCount,
                ],
            ], 422);
        }

        return $this->destroyModel($kebijakanSosok);
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:isf_sosok_policies,id'],
            'items.*.urutan' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['items'] as $row) {
                SosokPolicy::query()->where('id', $row['id'])->update(['urutan' => $row['urutan']]);
            }
        });

        IsfCacheService::clearAll();

        return response()->json(['message' => 'Urutan kebijakan & regulasi berhasil diperbarui.']);
    }
}
