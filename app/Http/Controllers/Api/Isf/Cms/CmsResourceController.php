<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Services\Isf\IsfCacheService;
use App\Support\IsfOptions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Shared list/show/delete behaviour for the ISF CMS JSON API.
 * Concrete controllers define the model, list columns, search column(s)
 * and ordering, plus typed store()/update() with their FormRequest.
 */
abstract class CmsResourceController extends Controller
{
    /** @var class-string<Model> */
    protected string $model;

    /** Columns returned by index(). */
    protected array $listColumns = ['id', 'status', 'updated_at'];

    /** Columns matched by ?q= */
    protected array $searchColumns = ['title'];

    /** Kolom yang boleh difilter persis lewat query string (mis. ['category'] → ?category=hukum). */
    protected array $filterColumns = [];

    /** true = baris yang sedang tayang (liveId) selalu di urutan paling atas daftar. */
    protected bool $liveFirst = false;

    /** [column => direction] ordering for index(). */
    protected array $order = ['id' => 'desc'];

    /**
     * GET  ?q=keyword&status=draf|terbit&page=N&per_page=10  → paginated list (default 10 per page).
     *      + ?{kolom}=nilai untuk kolom di $filterColumns (mis. ?category=hukum).
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:'.implode(',', IsfOptions::STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
            ...array_fill_keys($this->filterColumns, ['nullable', 'string', 'max:100']),
        ]);

        /** @var Builder $query */
        $query = $this->model::query()->select($this->listColumns);

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%'.addcslashes($keyword, '\\%_').'%';
            $query->where(function (Builder $q) use ($like) {
                foreach ($this->searchColumns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $this->applyFilters($query, $request);

        $liveId = $this->liveId();
        if ($this->liveFirst && $liveId) {
            $query->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$liveId]);
        }

        foreach ($this->order as $column => $direction) {
            $query->orderBy($column, $direction);
        }

        $perPage = (int) $request->query('per_page', 10);
        if ($perPage < 1 || $perPage > 500) {
            $perPage = 10;
        }

        return response()->json(array_merge(
            $query->paginate($perPage)->withQueryString()->toArray(),
            ['live_id' => $liveId],
        ));
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        foreach ($this->filterColumns as $column) {
            if (($value = $request->query($column)) !== null && $value !== '') {
                $query->where($column, $value);
            }
        }
    }

    /**
     * Id of the row the public pages currently show for this module's
     * placement flag (e.g. Beranda hero), so the CMS list can mark it.
     * Null for modules without a single-pick placement.
     */
    protected function liveId(): ?int
    {
        return null;
    }

    /**
     * Full record for the edit form.
     */
    protected function showModel(Model $model): JsonResponse
    {
        return response()->json(['data' => $model]);
    }

    protected function storeModel(array $validated): JsonResponse
    {
        $model = $this->model::query()->create($validated);
        IsfCacheService::clearAll();

        return response()->json(['data' => $model->fresh()], 201);
    }

    protected function updateModel(Model $model, array $validated): JsonResponse
    {
        $model->update($validated);
        IsfCacheService::clearAll();

        return response()->json(['data' => $model->fresh()]);
    }

    protected function destroyModel(Model $model): Response
    {
        $model->delete();
        IsfCacheService::clearAll();

        return response()->noContent();
    }
}
