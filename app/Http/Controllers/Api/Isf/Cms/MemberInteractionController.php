<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Models\Isf\Article;
use App\Models\Isf\Category;
use App\Models\Isf\MemberInteraction;
use App\Models\Isf\Survey;
use App\Models\Isf\Tokoh;
use App\Services\Isf\MemberInteractionService;
use App\Support\IsfRubrik;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * CMS API — Data Simpan & Suka Member (feature: simpan_suka).
 */
class MemberInteractionController extends Controller
{
    public function __construct(private readonly MemberInteractionService $service) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'view' => ['nullable', 'in:activity,content'],
            'member_mode' => ['nullable', 'in:log,top_all,top_likes,top_saves'],
            'item_type' => ['nullable', 'in:artikel,sosok,survei'],
            'article_category' => ['nullable', 'string', 'max:100'],
            'action_type' => ['nullable', 'in:save,like'],
            'sort' => ['nullable', 'in:most_liked,most_saved,most_total,latest'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $view = (string) $request->query('view', 'activity');
        $memberMode = (string) $request->query('member_mode', 'log');
        $itemType = $request->query('item_type');
        $articleCategory = trim((string) $request->query('article_category', ''));
        $actionType = $request->query('action_type');
        $sort = (string) $request->query('sort', $view === 'content' ? 'most_liked' : 'latest');
        $keyword = trim((string) $request->query('q', ''));
        $perPage = max(1, min(200, (int) $request->query('per_page', 15)));
        $page = max(1, (int) $request->query('page', 1));

        $articleCategories = $this->articleCategoryOptions();

        if ($view === 'content') {
            return $this->contentSummaryResponse(
                $itemType,
                $articleCategory,
                $actionType,
                $sort,
                $keyword,
                $perPage,
                $page,
                $articleCategories,
            );
        }

        if (in_array($memberMode, ['top_all', 'top_likes', 'top_saves'], true)) {
            return $this->memberRankingResponse(
                $memberMode,
                $itemType,
                $articleCategory,
                $keyword,
                $perPage,
                $page,
                $articleCategories,
            );
        }

        // Default: Log aktifitas like & simpan member (terbaru / terfilter)
        $query = MemberInteraction::query()
            ->with('user:id,name,email');

        $this->applyItemFilters($query, $itemType, $articleCategory);

        if ($actionType) {
            $query->where('action_type', $actionType);
        }

        if ($keyword !== '') {
            $like = '%'.addcslashes($keyword, '\\%_').'%';
            $matchingArticleIds = Article::query()->where('title', 'like', $like)->pluck('id')->all();
            $matchingTokohIds = Tokoh::query()->where('name', 'like', $like)->pluck('id')->all();
            $matchingSurveyIds = Survey::query()->where('title', 'like', $like)->pluck('id')->all();

            $query->where(function ($sub) use ($like, $matchingArticleIds, $matchingTokohIds, $matchingSurveyIds) {
                $sub->whereHas('user', function ($uq) use ($like) {
                    $uq->where('name', 'like', $like)->orWhere('email', 'like', $like);
                });

                if (! empty($matchingArticleIds)) {
                    $sub->orWhere(fn ($q) => $q->where('item_type', MemberInteraction::ITEM_ARTIKEL)->whereIn('item_id', $matchingArticleIds));
                }
                if (! empty($matchingTokohIds)) {
                    $sub->orWhere(fn ($q) => $q->where('item_type', MemberInteraction::ITEM_SOSOK)->whereIn('item_id', $matchingTokohIds));
                }
                if (! empty($matchingSurveyIds)) {
                    $sub->orWhere(fn ($q) => $q->where('item_type', MemberInteraction::ITEM_SURVEI)->whereIn('item_id', $matchingSurveyIds));
                }
            });
        }

        $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);
        $itemMap = $this->service->hydrateItemsMap($paginator->getCollection());

        $data = $paginator->getCollection()->map(function (MemberInteraction $row) use ($itemMap) {
            $meta = $itemMap[$row->item_type.':'.$row->item_id] ?? null;

            return [
                'id' => $row->id,
                'user_id' => $row->user_id,
                'user_name' => $row->user?->name ?? 'Member Terhapus',
                'user_email' => $row->user?->email ?? '-',
                'item_type' => $row->item_type,
                'item_id' => $row->item_id,
                'item_title' => $meta['title'] ?? ("#{$row->item_id} (Konten tidak tersedia)"),
                'item_subtitle' => $meta['subtitle'] ?? ucfirst($row->item_type),
                'item_to' => $meta['to'] ?? null,
                'action_type' => $row->action_type,
                'created_at' => $row->created_at?->format('d M Y, H:i') ?? '-',
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'summary' => $this->buildSummary(),
            'article_categories' => $articleCategories,
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSummary(): array
    {
        $agg = MemberInteraction::query()
            ->select('item_type', 'action_type', DB::raw('COUNT(*) as total'))
            ->groupBy('item_type', 'action_type')
            ->get();

        $summary = [
            'total_all' => 0,
            'total_save' => 0,
            'total_like' => 0,
            'by_type' => [
                'artikel' => ['save' => 0, 'like' => 0, 'total' => 0],
                'sosok' => ['save' => 0, 'like' => 0, 'total' => 0],
                'survei' => ['save' => 0, 'like' => 0, 'total' => 0],
            ],
        ];

        foreach ($agg as $row) {
            $count = (int) $row->total;
            $summary['total_all'] += $count;
            if ($row->action_type === MemberInteraction::ACTION_SAVE) {
                $summary['total_save'] += $count;
            } elseif ($row->action_type === MemberInteraction::ACTION_LIKE) {
                $summary['total_like'] += $count;
            }
            if (isset($summary['by_type'][$row->item_type][$row->action_type])) {
                $summary['by_type'][$row->item_type][$row->action_type] = $count;
                $summary['by_type'][$row->item_type]['total'] += $count;
            }
        }

        return $summary;
    }

    private function contentSummaryResponse(
        ?string $itemType,
        string $articleCategory,
        ?string $actionType,
        string $sort,
        string $keyword,
        int $perPage,
        int $page,
        array $articleCategories,
    ): JsonResponse {
        $query = MemberInteraction::query()
            ->select(
                'item_type',
                'item_id',
                DB::raw("SUM(CASE WHEN action_type = 'like' THEN 1 ELSE 0 END) as like_count"),
                DB::raw("SUM(CASE WHEN action_type = 'save' THEN 1 ELSE 0 END) as save_count"),
                DB::raw('COUNT(*) as total_count'),
                DB::raw('MAX(created_at) as last_interacted_at'),
            )
            ->groupBy('item_type', 'item_id');

        $this->applyItemFilters($query, $itemType, $articleCategory);

        $rows = $query->get();
        $itemMap = $this->service->hydrateItemsMap($rows);

        $typeLabels = [
            MemberInteraction::ITEM_ARTIKEL => 'Artikel',
            MemberInteraction::ITEM_SOSOK => 'Sosok',
            MemberInteraction::ITEM_SURVEI => 'Survei',
        ];

        $mapped = $rows->map(function ($row) use ($itemMap, $typeLabels) {
            $meta = $itemMap[$row->item_type.':'.$row->item_id] ?? null;
            $lastCarbon = $row->last_interacted_at ? Carbon::parse($row->last_interacted_at) : null;

            return [
                'id' => $row->item_type.':'.$row->item_id,
                'item_type' => $row->item_type,
                'type_label' => $typeLabels[$row->item_type] ?? ucfirst((string) $row->item_type),
                'item_id' => (int) $row->item_id,
                'item_title' => $meta['title'] ?? ("#{$row->item_id} (Konten tidak tersedia)"),
                'item_subtitle' => $meta['subtitle'] ?? ($typeLabels[$row->item_type] ?? ucfirst((string) $row->item_type)),
                'item_category' => $meta['category'] ?? null,
                'item_to' => $meta['to'] ?? null,
                'like_count' => (int) $row->like_count,
                'save_count' => (int) $row->save_count,
                'total_count' => (int) $row->total_count,
                'last_interacted_at' => $lastCarbon?->format('d M Y, H:i') ?? '-',
                'last_timestamp' => $lastCarbon?->timestamp ?? 0,
            ];
        });

        if ($actionType === MemberInteraction::ACTION_LIKE) {
            $mapped = $mapped->filter(fn (array $item) => $item['like_count'] > 0);
        } elseif ($actionType === MemberInteraction::ACTION_SAVE) {
            $mapped = $mapped->filter(fn (array $item) => $item['save_count'] > 0);
        }

        if ($keyword !== '') {
            $needle = mb_strtolower($keyword);
            $mapped = $mapped->filter(function (array $item) use ($needle) {
                return str_contains(mb_strtolower((string) $item['item_title']), $needle)
                    || str_contains(mb_strtolower((string) $item['item_subtitle']), $needle)
                    || str_contains(mb_strtolower((string) $item['type_label']), $needle);
            });
        }

        $sorted = match ($sort) {
            'most_saved' => $mapped->sort(function ($a, $b) {
                return ($b['save_count'] <=> $a['save_count'])
                    ?: ($b['like_count'] <=> $a['like_count'])
                    ?: ($b['last_timestamp'] <=> $a['last_timestamp']);
            }),
            'most_total' => $mapped->sort(function ($a, $b) {
                return ($b['total_count'] <=> $a['total_count'])
                    ?: ($b['like_count'] <=> $a['like_count'])
                    ?: ($b['last_timestamp'] <=> $a['last_timestamp']);
            }),
            'latest' => $mapped->sort(fn ($a, $b) => $b['last_timestamp'] <=> $a['last_timestamp']),
            default => $mapped->sort(function ($a, $b) {
                return ($b['like_count'] <=> $a['like_count'])
                    ?: ($b['save_count'] <=> $a['save_count'])
                    ?: ($b['last_timestamp'] <=> $a['last_timestamp']);
            }),
        };

        $values = $sorted->values();
        $total = $values->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $sliced = $values->slice(($page - 1) * $perPage, $perPage)->values();

        return response()->json([
            'data' => $sliced,
            'article_categories' => $articleCategories,
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'total' => $total,
        ]);
    }

    private function memberRankingResponse(
        string $memberMode,
        ?string $itemType,
        string $articleCategory,
        string $keyword,
        int $perPage,
        int $page,
        array $articleCategories,
    ): JsonResponse {
        $query = MemberInteraction::query()
            ->with('user:id,name,email')
            ->select(
                'user_id',
                DB::raw("SUM(CASE WHEN action_type = 'like' THEN 1 ELSE 0 END) as like_count"),
                DB::raw("SUM(CASE WHEN action_type = 'save' THEN 1 ELSE 0 END) as save_count"),
                DB::raw('COUNT(*) as total_count'),
                DB::raw('MAX(created_at) as last_interacted_at'),
            )
            ->groupBy('user_id');

        $this->applyItemFilters($query, $itemType, $articleCategory);

        if ($keyword !== '') {
            $like = '%'.addcslashes($keyword, '\\%_').'%';
            $query->whereHas('user', function ($uq) use ($like) {
                $uq->where('name', 'like', $like)->orWhere('email', 'like', $like);
            });
        }

        if ($memberMode === 'top_likes') {
            $query->havingRaw("SUM(CASE WHEN action_type = 'like' THEN 1 ELSE 0 END) > 0")
                ->orderByDesc('like_count')
                ->orderByDesc('total_count')
                ->orderByDesc('last_interacted_at');
        } elseif ($memberMode === 'top_saves') {
            $query->havingRaw("SUM(CASE WHEN action_type = 'save' THEN 1 ELSE 0 END) > 0")
                ->orderByDesc('save_count')
                ->orderByDesc('total_count')
                ->orderByDesc('last_interacted_at');
        } else {
            $query->orderByDesc('total_count')
                ->orderByDesc('like_count')
                ->orderByDesc('save_count')
                ->orderByDesc('last_interacted_at');
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $data = $paginator->getCollection()->map(function ($row) {
            $lastCarbon = $row->last_interacted_at ? Carbon::parse($row->last_interacted_at) : null;

            return [
                'id' => (int) $row->user_id,
                'user_id' => (int) $row->user_id,
                'user_name' => $row->user?->name ?? 'Member Terhapus',
                'user_email' => $row->user?->email ?? '-',
                'like_count' => (int) $row->like_count,
                'save_count' => (int) $row->save_count,
                'total_count' => (int) $row->total_count,
                'last_interacted_at' => $lastCarbon?->format('d M Y, H:i') ?? '-',
            ];
        })->values();

        return response()->json([
            'data' => $data,
            'summary' => $this->buildSummary(),
            'article_categories' => $articleCategories,
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    private function applyItemFilters($query, ?string $itemType, string $articleCategory): void
    {
        if ($articleCategory !== '') {
            $cats = $this->expandArticleCategoryCandidates($articleCategory);
            $articleIds = Article::query()->whereIn('category', $cats)->pluck('id')->all();
            $query->where('item_type', MemberInteraction::ITEM_ARTIKEL);
            if (! empty($articleIds)) {
                $query->whereIn('item_id', $articleIds);
            } else {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        if ($itemType) {
            $query->where('item_type', $itemType);
        }
    }

    private function expandArticleCategoryCandidates(string $slug): array
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === 'kebijakan' || $normalized === 'kebijakan-publik') {
            return ['kebijakan', 'kebijakan-publik', 'ekonomi'];
        }
        if ($normalized === 'opini' || $normalized === 'opini-publik') {
            return ['opini', 'opini-publik'];
        }
        if ($normalized === 'hukum') {
            return ['hukum', 'ruu'];
        }

        return [$normalized];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function articleCategoryOptions(): array
    {
        $fromCms = Category::query()
            ->whereNull('parent_id')
            ->terbit()
            ->orderBy('order')
            ->orderBy('id')
            ->get(['slug', 'name']);

        if ($fromCms->isNotEmpty()) {
            return $fromCms
                ->reject(fn ($c) => $c->slug === 'survei' || $c->slug === 'sosok')
                ->map(fn ($c) => [
                    'value' => $c->slug === 'kebijakan-publik' ? 'kebijakan' : ($c->slug === 'opini-publik' ? 'opini' : $c->slug),
                    'label' => $c->name,
                ])
                ->unique('value')
                ->values()
                ->all();
        }

        return collect(IsfRubrik::ALL)
            ->map(fn ($cfg, $key) => ['value' => $key, 'label' => $cfg['title'] ?? ucfirst($key)])
            ->values()
            ->all();
    }

    public function destroy(MemberInteraction $memberInteraction): Response
    {
        $memberInteraction->delete();

        return response()->noContent();
    }
}
