<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\TagRequest;
use App\Models\Isf\Tag;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * CMS API — Tags Artikel (feature: tags).
 */
class TagController extends CmsResourceController
{
    protected string $model = Tag::class;

    protected array $listColumns = ['id', 'name', 'slug', 'status', 'updated_at'];

    protected array $searchColumns = ['name', 'slug'];

    protected array $order = ['id' => 'desc'];

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', 'in:draf,terbit'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $query = Tag::query()
            ->select($this->listColumns)
            ->withCount('articles');

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%'.addcslashes($keyword, '\\%_').'%';
            $query->where(function ($q) use ($like) {
                foreach ($this->searchColumns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        foreach ($this->order as $column => $direction) {
            $query->orderBy($column, $direction);
        }

        $perPage = min(500, max(1, (int) $request->query('per_page', 20)));

        return response()->json($query->paginate($perPage)->withQueryString()->toArray());
    }

    public function show(Tag $tag): JsonResponse
    {
        return $this->showModel($tag);
    }

    public function store(TagRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(TagRequest $request, Tag $tag): JsonResponse
    {
        return $this->updateModel($tag, $request->validated());
    }

    public function destroy(Tag $tag): Response
    {
        $tag->articles()->detach();
        IsfCacheService::clearAll();

        return $this->destroyModel($tag);
    }

    /**
     * Daftar ringkas tags terbit untuk dropdown / multi-select picker lintas modul CMS.
     */
    public function options(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:500'],
            'ids' => ['nullable', 'string', 'max:500'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = Tag::query()
            ->terbit()
            ->select(['id', 'name', 'slug'])
            ->withCount('articles')
            ->orderByDesc('articles_count')
            ->orderBy('name', 'asc');

        if ($idsParam = trim((string) $request->query('ids', ''))) {
            $ids = array_values(array_filter(array_map('intval', explode(',', $idsParam)), fn ($v) => $v > 0));
            if (empty($ids)) {
                return response()->json(['data' => []]);
            }
            $rows = $query->whereIn('id', $ids)->get();

            return response()->json(['data' => $rows]);
        }

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%'.addcslashes($keyword, '\\%_').'%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->orWhere('slug', 'like', $like);
            });
        }

        $perPage = min(200, max(1, (int) $request->query('per_page', 10)));
        $paginated = $query->paginate($perPage);

        return response()->json([
            'data' => $paginated->items(),
            'total' => $paginated->total(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
        ]);
    }
}
