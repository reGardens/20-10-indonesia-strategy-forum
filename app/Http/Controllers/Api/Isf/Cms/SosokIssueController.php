<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\SosokIssueRequest;
use App\Models\Isf\Infographic;
use App\Models\Isf\SosokIssue;
use App\Models\Isf\Tokoh;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * CMS API — Master Isu & Sektor Terkait Sosok (feature: isu_sosok).
 */
class SosokIssueController extends CmsResourceController
{
    protected string $model = SosokIssue::class;

    protected array $listColumns = [
        'id', 'nama', 'slug', 'deskripsi', 'urutan', 'status', 'created_at', 'updated_at',
    ];

    protected array $searchColumns = ['nama', 'slug', 'deskripsi'];

    protected array $filterColumns = ['status'];

    protected array $order = ['urutan' => 'asc', 'nama' => 'asc', 'id' => 'asc'];

    public function show(SosokIssue $isuSosok): JsonResponse
    {
        return $this->showModel($isuSosok);
    }

    public function options(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = SosokIssue::query()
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

    public function usage(SosokIssue $isuSosok): JsonResponse
    {
        $slug = (string) $isuSosok->slug;
        $tokohCount = Tokoh::query()
            ->where(function ($q) use ($isuSosok, $slug) {
                $q->whereHas('relatedIssues', fn ($rel) => $rel->where('isf_sosok_issues.id', $isuSosok->id));
                if ($slug !== '') {
                    $q->orWhereJsonContains('issues', $slug);
                }
            })
            ->count();

        $infographicCount = $slug !== ''
            ? Infographic::query()->whereJsonContains('issues', $slug)->count()
            : 0;

        $total = $tokohCount + $infographicCount;

        return response()->json([
            'data' => [
                'is_lembaga' => true,
                'tokoh' => $tokohCount,
                'articles' => $infographicCount,
                'other_content' => $total,
                'total' => $total,
            ],
        ]);
    }

    public function store(SosokIssueRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(SosokIssueRequest $request, SosokIssue $isuSosok): JsonResponse
    {
        $validated = $request->validated();
        $oldSlug = (string) $isuSosok->slug;

        DB::transaction(function () use ($isuSosok, $validated, $oldSlug) {
            $isuSosok->update($validated);
            $newSlug = (string) $isuSosok->slug;

            if ($oldSlug !== '' && $newSlug !== '' && $oldSlug !== $newSlug) {
                Tokoh::query()->whereJsonContains('issues', $oldSlug)->get()->each(function (Tokoh $tokoh) use ($oldSlug, $newSlug) {
                    $items = is_array($tokoh->issues) ? $tokoh->issues : [];
                    $updated = array_values(array_unique(array_map(
                        fn ($item) => $item === $oldSlug ? $newSlug : $item,
                        $items
                    )));
                    $tokoh->update(['issues' => $updated]);
                });

                Infographic::query()->whereJsonContains('issues', $oldSlug)->get()->each(function (Infographic $inf) use ($oldSlug, $newSlug) {
                    $items = is_array($inf->issues) ? $inf->issues : [];
                    $updated = array_values(array_unique(array_map(
                        fn ($item) => $item === $oldSlug ? $newSlug : $item,
                        $items
                    )));
                    $inf->update(['issues' => $updated]);
                });
            }
        });

        IsfCacheService::clearAll();

        return response()->json(['data' => $isuSosok->fresh()]);
    }

    public function destroy(SosokIssue $isuSosok): Response|JsonResponse
    {
        $usage = $this->usage($isuSosok)->getData(true)['data'] ?? ['tokoh' => 0, 'articles' => 0, 'total' => 0];
        if (($usage['total'] ?? 0) > 0) {
            return response()->json([
                'message' => "Tidak dapat menghapus isu & sektor \"{$isuSosok->nama}\" karena masih terhubung dengan {$usage['total']} konten/sosok. Lepas tautan terlebih dahulu.",
                'counts' => $usage,
            ], 422);
        }

        return $this->destroyModel($isuSosok);
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:isf_sosok_issues,id'],
            'items.*.urutan' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['items'] as $row) {
                SosokIssue::query()->where('id', $row['id'])->update(['urutan' => $row['urutan']]);
            }
        });

        IsfCacheService::clearAll();

        return response()->json(['message' => 'Urutan isu & sektor terkait berhasil diperbarui.']);
    }
}
