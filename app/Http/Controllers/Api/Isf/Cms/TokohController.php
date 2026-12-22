<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\TokohRequest;
use App\Models\Isf\Tokoh;
use App\Services\Isf\ArticleTokohSyncService;
use App\Services\Isf\IsfCacheService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * CMS API — Tokoh / Sosok (feature: tokoh).
 */
class TokohController extends CmsResourceController
{
    protected string $model = Tokoh::class;

    protected array $listColumns = ['id', 'slug', 'name', 'position', 'role_category', 'role_categories', 'photo_url', 'photo_focal', 'influence_score', 'is_featured', 'is_influential_weekly', 'show_in_politik', 'status', 'updated_at'];

    protected array $searchColumns = ['name', 'slug', 'position', 'summary_analysis'];

    protected array $filterColumns = ['status', 'role_category', 'show_in_politik', 'is_influential_weekly'];

    protected function applyFilters(Builder $query, Request $request): void
    {
        foreach ($this->filterColumns as $column) {
            $value = $request->query($column);
            if ($value === null || $value === '') {
                continue;
            }
            if ($column === 'role_category') {
                $query->roleCategory((string) $value);
                continue;
            }
            $query->where($column, $value);
        }
    }

    /** Sosok aktif (Pekan Ini & Widget Politik) selalu berada di paling atas daftar */
    protected array $order = [
        'is_featured' => 'desc',
        'show_in_politik' => 'desc',
        'id' => 'desc',
    ];

    /** "Sosok Pekan Ini" currently shown on the public pages. */
    protected function liveId(): ?int
    {
        return Tokoh::currentFeatured()?->id;
    }

    public function index(Request $request): JsonResponse
    {
        $response = parent::index($request);
        $data = $response->getData(true);
        $data['politik_count'] = Tokoh::where('show_in_politik', true)->count();
        $data['featured_id'] = Tokoh::where('is_featured', true)->value('id');

        return response()->json($data);
    }

    public function show(Tokoh $tokoh): JsonResponse
    {
        $payload = $tokoh->toArray();
        $payload['related_articles'] = ArticleTokohSyncService::mergeLinkedArticlesForCmsShow($tokoh);
        $payload['policy_ids'] = $tokoh->relatedPolicies()->pluck('isf_sosok_policies.id')->values()->all();
        $payload['policies'] = $tokoh->relatedPolicies()
            ->orderBy('urutan')
            ->orderBy('nama')
            ->get(['isf_sosok_policies.id', 'nama', 'slug', 'deskripsi'])
            ->values()
            ->all();

        return response()->json(['data' => $payload]);
    }

    public function store(TokohRequest $request): JsonResponse
    {
        $data = $request->validated();
        $hasPolicyIds = array_key_exists('policy_ids', $data);
        $policyIds = array_values(array_unique(array_map('intval', $data['policy_ids'] ?? [])));
        unset($data['policy_ids']);

        if (!empty($data['is_featured'])) {
            Tokoh::query()->update([
                'is_featured' => false,
                'is_influential_weekly' => false,
            ]);
            $data['is_influential_weekly'] = true;
            IsfCacheService::clearBeranda();
            IsfCacheService::clearAll();
            Cache::flush();
        }

        if (!empty($data['show_in_politik'])) {
            $count = Tokoh::where('show_in_politik', true)->count();
            if ($count >= 4) {
                $oldest = Tokoh::where('show_in_politik', true)->orderBy('updated_at', 'asc')->orderBy('id', 'asc')->first();
                if ($oldest) {
                    $oldest->update(['show_in_politik' => false]);
                }
            }
            Cache::flush();
        }

        $res = $this->storeModel($data);
        $created = Tokoh::where('slug', $data['slug'])->first();
        if ($created) {
            if ($hasPolicyIds) {
                $created->relatedPolicies()->sync($policyIds);
            }
            $created->syncIssuesPivot((array) ($data['issues'] ?? []));
            ArticleTokohSyncService::syncFromTokoh($created);
            IsfCacheService::clearAll();
        }

        return $res;
    }

    public function update(TokohRequest $request, Tokoh $tokoh): JsonResponse
    {
        $data = $request->validated();
        $hasPolicyIds = array_key_exists('policy_ids', $data);
        $policyIds = array_values(array_unique(array_map('intval', $data['policy_ids'] ?? [])));
        unset($data['policy_ids']);

        if (!empty($data['is_featured'])) {
            Tokoh::query()->where('id', '!=', $tokoh->id)->update([
                'is_featured' => false,
                'is_influential_weekly' => false,
            ]);
            $data['is_influential_weekly'] = true;
            IsfCacheService::clearBeranda();
            IsfCacheService::clearAll();
            Cache::flush();
        }

        if (!empty($data['show_in_politik'])) {
            $count = Tokoh::where('id', '!=', $tokoh->id)->where('show_in_politik', true)->count();
            if ($count >= 4) {
                $oldest = Tokoh::where('id', '!=', $tokoh->id)->where('show_in_politik', true)->orderBy('updated_at', 'asc')->orderBy('id', 'asc')->first();
                if ($oldest) {
                    $oldest->update(['show_in_politik' => false]);
                }
            }
            Cache::flush();
        }

        $res = $this->updateModel($tokoh, $data);
        $fresh = $tokoh->fresh();
        if ($fresh) {
            if ($hasPolicyIds) {
                $fresh->relatedPolicies()->sync($policyIds);
            }
            if (array_key_exists('issues', $data)) {
                $fresh->syncIssuesPivot((array) ($data['issues'] ?? []));
            }
            ArticleTokohSyncService::syncFromTokoh($fresh);
        }
        IsfCacheService::clearAll();

        return $res;
    }

    public function destroy(Tokoh $tokoh): Response
    {
        return $this->destroyModel($tokoh);
    }

    public function batch(\Illuminate\Http\Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:delete,move_category'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:isf_tokohs,id'],
            'role_categories' => ['required_if:action,move_category', 'array', 'min:1', 'max:2'],
            'role_categories.*' => ['string', 'max:100'],
        ]);

        $items = Tokoh::query()->whereIn('id', $validated['ids'])->get();
        if ($items->isEmpty()) {
            return response()->json(['message' => 'Tidak ada sosok yang dipilih.'], 422);
        }

        if ($validated['action'] === 'delete') {
            foreach ($items as $tokoh) {
                $tokoh->delete();
            }
            IsfCacheService::clearBeranda();
            IsfCacheService::clearAll();

            return response()->json([
                'message' => "{$items->count()} profil sosok berhasil dihapus.",
                'affected' => $items->count(),
            ]);
        }

        $cats = array_slice(array_values(array_unique(array_filter(array_map(
            fn ($s) => strtolower(trim((string) $s)),
            $validated['role_categories'] ?? []
        )))), 0, 2);
        $primary = $cats[0] ?? 'legislatif-politisi';

        foreach ($items as $tokoh) {
            $tokoh->update([
                'role_category' => $primary,
                'role_categories' => $cats,
            ]);
        }

        IsfCacheService::clearBeranda();
        IsfCacheService::clearAll();

        return response()->json([
            'message' => "Kategori sosok untuk {$items->count()} sosok berhasil diperbarui.",
            'affected' => $items->count(),
        ]);
    }

    /**
     * Jadikan satu-satunya sosok sebagai Sosok Pekan Ini.
     */
    public function setFeatured(Tokoh $tokoh): JsonResponse
    {
        Tokoh::query()->where('id', '!=', $tokoh->id)->update([
            'is_featured' => false,
            'is_influential_weekly' => false,
        ]);

        $tokoh->update([
            'is_featured' => true,
            'is_influential_weekly' => true,
        ]);

        // Bersihkan cache agar langsung update di Beranda
        IsfCacheService::clearBeranda();
        IsfCacheService::clearAll();
        Cache::flush();

        return response()->json([
            'success' => true,
            'message' => 'Sosok berhasil ditetapkan sebagai Sosok Pekan Ini.',
            'data' => $tokoh->fresh(),
            'featured_id' => $tokoh->id,
            'politik_count' => Tokoh::where('show_in_politik', true)->count(),
        ]);
    }

    /**
     * Toggle penempatan pada Profil Tokoh Politik (maksimal 4).
     */
    public function togglePolitik(Tokoh $tokoh): JsonResponse
    {
        if ($tokoh->show_in_politik) {
            $tokoh->update(['show_in_politik' => false]);
            Cache::flush();

            return response()->json([
                'success' => true,
                'message' => 'Sosok berhasil dilepas dari Profil Tokoh Politik.',
                'data' => $tokoh->fresh(),
                'featured_id' => Tokoh::where('is_featured', true)->value('id'),
                'politik_count' => Tokoh::where('show_in_politik', true)->count(),
            ]);
        }

        $currentCount = Tokoh::where('show_in_politik', true)->count();
        if ($currentCount >= 4) {
            return response()->json([
                'success' => false,
                'message' => 'Harap nonaktifkan salah satu sosok yang dipilih terlebih dahulu.',
            ], 422);
        }

        $tokoh->update(['show_in_politik' => true]);
        Cache::flush();

        return response()->json([
            'success' => true,
            'message' => 'Sosok berhasil dipilih untuk Profil Tokoh Politik.',
            'data' => $tokoh->fresh(),
            'featured_id' => Tokoh::where('is_featured', true)->value('id'),
            'politik_count' => Tokoh::where('show_in_politik', true)->count(),
        ]);
    }
}
