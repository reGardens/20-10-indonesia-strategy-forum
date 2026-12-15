<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\CategoryRequest;
use App\Models\Isf\Article;
use App\Models\Isf\Category;
use App\Models\Isf\Infographic;
use App\Models\Isf\Letter;
use App\Models\Isf\MemberReport;
use App\Services\Isf\IsfCacheService;
use App\Support\IsfOptions;
use App\Support\IsfRubrik;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * CMS API — Kategori Konten.
 */
class CategoryController extends CmsResourceController
{
    protected string $model = Category::class;

    protected array $listColumns = ['id', 'parent_id', 'name', 'slug', 'description', 'color', 'order', 'status', 'show_in_menu', 'updated_at'];

    protected array $searchColumns = ['name', 'slug', 'description'];

    protected array $order = ['order' => 'asc', 'id' => 'asc'];

    public function show(Category $category): JsonResponse
    {
        return $this->showModel($category);
    }

    public function usage(Category $category): JsonResponse
    {
        return response()->json([
            'data' => $this->computeUsage($category),
        ]);
    }

    /**
     * Nonaktifkan tampilan menu sub-kategori beserta penanganan artikel terkait:
     * - action = 'move' : pindahkan artikel terkait ke sub-kategori tujuan
     * - action = 'hide' : sembunyikan artikel terkait (ubah status ke 'draf')
     */
    public function deactivateMenu(\Illuminate\Http\Request $request, Category $category): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:move,hide'],
            'target_subcategory_id' => ['required_if:action,move', 'nullable', 'integer', 'exists:isf_categories,id'],
        ]);

        $usage = $this->computeUsage($category);
        $affectedCount = 0;

        DB::transaction(function () use ($category, $validated, &$affectedCount) {
            if ($category->parent_id) {
                $parent = Category::find($category->parent_id);
                $parentSlugs = $parent ? $this->resolveParentMatchSlugs((string) $parent->slug) : [];
                $subSlugs = $this->resolveSubMatchSlugs($category, $parent);

                $articlesQuery = Article::query()->whereIn('subcategory', $subSlugs);
                $lettersQuery = Letter::query()->whereIn('subcategory', $subSlugs);
                if (! empty($parentSlugs)) {
                    $articlesQuery->whereIn('category', $parentSlugs);
                    $lettersQuery->whereIn('category', $parentSlugs);
                }

                if ($validated['action'] === 'move') {
                    $target = Category::findOrFail($validated['target_subcategory_id']);
                    abort_if((int) $target->id === (int) $category->id || ! $target->parent_id, 422, 'Pilih sub-kategori tujuan yang valid.');
                    $targetParent = Category::find($target->parent_id);

                    $payload = ['subcategory' => $target->slug];
                    if ($targetParent) {
                        $payload['category'] = $targetParent->slug;
                    }
                    $affectedCount = $articlesQuery->update($payload) + $lettersQuery->update($payload);
                } else {
                    $affectedCount = $articlesQuery->where('status', '!=', 'draf')->update(['status' => 'draf'])
                        + $lettersQuery->where('status', '!=', 'draf')->update(['status' => 'draf']);
                }
            }

            $category->update(['show_in_menu' => false]);
        });

        IsfCacheService::clearAll();

        $msg = $validated['action'] === 'move'
            ? "Sub-kategori \"{$category->name}\" dinonaktifkan dan {$affectedCount} artikel dipindahkan."
            : "Sub-kategori \"{$category->name}\" dinonaktifkan dan {$affectedCount} artikel disembunyikan (status draf).";

        return response()->json([
            'message' => $msg,
            'affected_articles' => $affectedCount,
            'usage' => $usage,
            'data' => $category->fresh(),
        ]);
    }

    public function store(CategoryRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(CategoryRequest $request, Category $category): JsonResponse
    {
        $validated = $request->validated();
        $oldSlug = (string) $category->slug;
        $oldParentId = $category->parent_id;

        DB::transaction(function () use ($category, $validated, $oldSlug, $oldParentId) {
            $category->update($validated);
            $newSlug = (string) $category->slug;

            if ($oldSlug !== '' && $newSlug !== '' && $oldSlug !== $newSlug) {
                $this->cascadeSlugUpdate($category, $oldSlug, $newSlug, $oldParentId);
            }
        });

        IsfCacheService::clearAll();

        return response()->json(['data' => $category->fresh()]);
    }

    public function destroy(Category $category): Response|JsonResponse
    {
        $usage = $this->computeUsage($category);
        if ($usage['total'] > 0 || ($usage['subcategories'] ?? 0) > 0) {
            $label = $category->parent_id ? 'sub-kategori' : 'kategori';

            return response()->json([
                'message' => "Tidak dapat menghapus {$label} \"{$category->name}\" karena masih terhubung dengan konten ({$usage['total']} konten, {$usage['subcategories']} sub-kategori). Harap pindahkan terlebih dahulu kategori & sub-kategori artikel atau konten terkait ke pilihan lain.",
                'counts' => $usage,
            ], 422);
        }

        return $this->destroyModel($category);
    }

    private function resolveParentMatchSlugs(string $slug): array
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === '') {
            return [];
        }

        $aliases = [$normalized];
        if (in_array($normalized, ['kebijakan', 'kebijakan-publik'], true)) {
            $aliases = array_merge($aliases, ['kebijakan', 'kebijakan-publik', 'ekonomi']);
        } elseif (in_array($normalized, ['opini', 'opini-publik'], true)) {
            $aliases = array_merge($aliases, ['opini', 'opini-publik']);
        } elseif ($normalized === 'hukum') {
            $aliases = array_merge($aliases, ['hukum', 'ruu']);
        } elseif ($resolved = IsfRubrik::resolve($normalized)) {
            $aliases = array_merge($aliases, IsfRubrik::categories($resolved));
        }

        return array_values(array_unique(array_filter($aliases)));
    }

    private function resolveSubMatchSlugs(Category $category, ?Category $parent, ?string $overrideSlug = null): array
    {
        $slug = strtolower(trim((string) ($overrideSlug ?? $category->slug)));
        if ($slug === '') {
            return [];
        }

        $parentSlugs = $parent ? $this->resolveParentMatchSlugs((string) $parent->slug) : [];
        $stripped = $slug;
        $stripPrefixes = array_values(array_unique(array_merge(
            $parentSlugs,
            ['kebijakan-publik', 'opini-publik', 'politik', 'hukum', 'kebijakan', 'opini']
        )));
        usort($stripPrefixes, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($stripPrefixes as $prefix) {
            if ($prefix !== '' && str_starts_with($stripped, "{$prefix}-")) {
                $stripped = substr($stripped, strlen($prefix) + 1);
                break;
            }
        }

        $subSlugs = array_merge(
            [$slug, $stripped],
            IsfOptions::expandSubcategoryFilterCandidates($slug),
            IsfOptions::expandSubcategoryFilterCandidates($stripped)
        );

        $extraAliases = [
            'regulasi' => ['regulasi', 'perundang-undangan', 'regulasi-perundang-undangan'],
            'perundang-undangan' => ['perundang-undangan', 'regulasi', 'regulasi-perundang-undangan'],
            'putusan' => ['putusan', 'putusan-peradilan'],
            'putusan-peradilan' => ['putusan-peradilan', 'putusan'],
            'kasus' => ['kasus', 'kasus-hukum'],
            'kasus-hukum' => ['kasus-hukum', 'kasus'],
            'penegakkan-hukum' => ['penegakkan-hukum', 'penegakan-hukum'],
            'penegakan-hukum' => ['penegakan-hukum', 'penegakkan-hukum'],
        ];

        $seeds = array_values(array_unique(array_merge([$slug, $stripped], $extraAliases[$stripped] ?? [])));
        foreach ($seeds as $seed) {
            $subSlugs[] = $seed;
            foreach ($parentSlugs as $pSlug) {
                $subSlugs[] = "{$pSlug}-{$seed}";
            }
        }

        return array_values(array_unique(array_filter($subSlugs)));
    }

    private function computeUsage(Category $category): array
    {
        $slug = (string) $category->slug;

        if ($category->parent_id) {
            $parent = Category::find($category->parent_id);
            $parentSlugs = $parent ? $this->resolveParentMatchSlugs((string) $parent->slug) : [];
            $subSlugs = $this->resolveSubMatchSlugs($category, $parent);

            $articlesQuery = Article::query()->whereIn('subcategory', $subSlugs);
            $lettersQuery = Letter::query()->whereIn('subcategory', $subSlugs);
            if (! empty($parentSlugs)) {
                $articlesQuery->whereIn('category', $parentSlugs);
                $lettersQuery->whereIn('category', $parentSlugs);
            }

            $articles = $articlesQuery->count();
            $letters = $lettersQuery->count();
            $other = $letters;

            return [
                'is_subcategory' => true,
                'articles' => $articles,
                'letters' => $letters,
                'infographics' => 0,
                'member_reports' => 0,
                'other_content' => $other,
                'subcategories' => 0,
                'total' => $articles + $other,
            ];
        }

        $matchSlugs = $this->resolveParentMatchSlugs($slug);
        $articles = Article::query()->whereIn('category', $matchSlugs)->count();
        $letters = Letter::query()->whereIn('category', $matchSlugs)->count();
        $infographics = Infographic::query()->whereIn('category', $matchSlugs)->count();
        $memberReports = MemberReport::query()->whereIn('category', $matchSlugs)->count();
        $subcategories = Category::query()->where('parent_id', $category->id)->count();
        $other = $letters + $infographics + $memberReports;

        return [
            'is_subcategory' => false,
            'articles' => $articles,
            'letters' => $letters,
            'infographics' => $infographics,
            'member_reports' => $memberReports,
            'other_content' => $other,
            'subcategories' => $subcategories,
            'total' => $articles + $other,
        ];
    }

    private function cascadeSlugUpdate(Category $category, string $oldSlug, string $newSlug, ?int $oldParentId): void
    {
        if ($category->parent_id || $oldParentId) {
            $parentId = $category->parent_id ?? $oldParentId;
            $parent = $parentId ? Category::find($parentId) : null;
            $parentSlugs = $parent ? $this->resolveParentMatchSlugs((string) $parent->slug) : [];
            $subMatch = $this->resolveSubMatchSlugs($category, $parent, $oldSlug);

            $articleQ = Article::query()->whereIn('subcategory', $subMatch);
            $letterQ = Letter::query()->whereIn('subcategory', $subMatch);
            if (! empty($parentSlugs)) {
                $articleQ->whereIn('category', $parentSlugs);
                $letterQ->whereIn('category', $parentSlugs);
            }
            $articleQ->update(['subcategory' => $newSlug]);
            $letterQ->update(['subcategory' => $newSlug]);

            return;
        }

        $oldMatch = $this->resolveParentMatchSlugs($oldSlug);
        Article::query()->whereIn('category', $oldMatch)->update(['category' => $newSlug]);
        Letter::query()->whereIn('category', $oldMatch)->update(['category' => $newSlug]);
        Infographic::query()->whereIn('category', $oldMatch)->update(['category' => $newSlug]);
        MemberReport::query()->whereIn('category', $oldMatch)->update(['category' => $newSlug]);
    }

    /**
     * Active categories for dropdown pickers in other CMS modules and frontend.
     */
    public function options(): JsonResponse
    {
        $categories = Category::query()
            ->terbit()
            ->orderBy('order', 'asc')
            ->orderBy('id', 'asc')
            ->get(['id', 'parent_id', 'name', 'slug', 'color', 'description'])
            ->map(fn (Category $c) => [
                'id' => $c->id,
                'parent_id' => $c->parent_id,
                'value' => $c->slug,
                'label' => $c->name,
                'color' => $c->color,
                'description' => $c->description,
            ]);

        return response()->json(['data' => $categories]);
    }
}
