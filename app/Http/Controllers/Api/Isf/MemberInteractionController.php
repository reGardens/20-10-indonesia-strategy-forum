<?php

namespace App\Http\Controllers\Api\Isf;

use App\Http\Controllers\Controller;
use App\Models\Isf\MemberInteraction;
use App\Services\Isf\MemberInteractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * MemberInteractionController — API Save & Like untuk role member di landing page.
 */
class MemberInteractionController extends Controller
{
    public function __construct(private readonly MemberInteractionService $service) {}

    /**
     * GET /api/isf/member/interactions/summary
     * Ringkasan ID item yang sudah di-save & di-like oleh user login (untuk badge kartu).
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $isMember = $this->service->isPureMember($user);
        $canInteract = $this->service->canInteract($user);
        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->values()->all() : [];

        $emptyBuckets = [
            MemberInteraction::ITEM_ARTIKEL => [],
            MemberInteraction::ITEM_SOSOK => [],
            MemberInteraction::ITEM_SURVEI => [],
        ];

        if (! $canInteract) {
            return response()->json([
                'is_member' => false,
                'can_save_like' => false,
                'can_fill_survey' => $user->canFillSurvey(),
                'roles' => $roles,
                'saved' => $emptyBuckets,
                'liked' => $emptyBuckets,
                'saved_slugs' => $emptyBuckets,
                'liked_slugs' => $emptyBuckets,
            ])->header('Cache-Control', 'no-store, private');
        }

        $rows = MemberInteraction::query()
            ->where('user_id', $user->id)
            ->get(['item_type', 'item_id', 'action_type']);

        $saved = $emptyBuckets;
        $liked = $emptyBuckets;

        foreach ($rows as $row) {
            if (! isset($saved[$row->item_type])) {
                continue;
            }
            if ($row->action_type === MemberInteraction::ACTION_SAVE) {
                $saved[$row->item_type][] = (int) $row->item_id;
            } elseif ($row->action_type === MemberInteraction::ACTION_LIKE) {
                $liked[$row->item_type][] = (int) $row->item_id;
            }
        }

        $hydrated = $this->service->hydrateItemsMap($rows);
        $savedSlugs = $emptyBuckets;
        $likedSlugs = $emptyBuckets;
        foreach ($rows as $row) {
            $slug = $hydrated[$row->item_type.':'.$row->item_id]['slug'] ?? null;
            if (! $slug || ! isset($savedSlugs[$row->item_type])) {
                continue;
            }
            if ($row->action_type === MemberInteraction::ACTION_SAVE) {
                $savedSlugs[$row->item_type][] = $slug;
            } elseif ($row->action_type === MemberInteraction::ACTION_LIKE) {
                $likedSlugs[$row->item_type][] = $slug;
            }
        }

        return response()->json([
            'is_member' => $isMember,
            'can_save_like' => true,
            'can_fill_survey' => $user->canFillSurvey(),
            'roles' => $roles,
            'saved' => $saved,
            'liked' => $liked,
            'saved_slugs' => $savedSlugs,
            'liked_slugs' => $likedSlugs,
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * POST /api/isf/member/interactions/toggle
     * Toggle Save / Like pada Artikel, Sosok, atau Survei (khusus role member).
     */
    public function toggle(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $this->service->canInteract($user)) {
            return response()->json([
                'message' => 'Fitur Simpan & Suka pada kartu hanya tersedia untuk akun User dan Member.',
            ], 403);
        }

        $validated = $request->validate([
            'item_type' => ['required', 'string', Rule::in(MemberInteraction::ITEM_TYPES)],
            'action_type' => ['required', 'string', Rule::in(MemberInteraction::ACTION_TYPES)],
            'item_id' => ['nullable', 'integer', 'min:1'],
            'item_slug' => ['nullable', 'string', 'max:255'],
        ]);

        $resolvedId = $this->service->resolveItemId(
            $validated['item_type'],
            isset($validated['item_id']) ? (int) $validated['item_id'] : null,
            $validated['item_slug'] ?? null
        );

        if (! $resolvedId) {
            return response()->json([
                'message' => 'Konten tidak ditemukan atau merupakan konten contoh statis.',
            ], 404);
        }

        $attributes = [
            'user_id' => $user->id,
            'item_type' => $validated['item_type'],
            'item_id' => $resolvedId,
            'action_type' => $validated['action_type'],
        ];

        $existing = MemberInteraction::query()->where($attributes)->first();
        if ($existing) {
            $existing->delete();
            $active = false;
        } else {
            MemberInteraction::query()->create($attributes);
            $active = true;
        }

        return response()->json([
            'active' => $active,
            'item_type' => $validated['item_type'],
            'item_id' => $resolvedId,
            'action_type' => $validated['action_type'],
        ]);
    }

    /**
     * GET /api/isf/member/interactions
     * Daftar Save / Like member (Artikel, Sosok, Survei) untuk tab Portal Anggota.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $this->service->canInteract($user)) {
            return response()->json([
                'message' => 'Halaman Simpan & Suka khusus untuk akun User dan Member.',
            ], 403);
        }

        $request->validate([
            'type' => ['nullable', 'in:semua,artikel,sosok,survei'],
            'action' => ['nullable', 'in:semua,save,like'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $typeFilter = (string) $request->query('type', 'semua');
        $actionFilter = (string) $request->query('action', 'semua');
        $search = mb_strtolower(trim((string) $request->query('q', '')));

        $allRows = MemberInteraction::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $itemMap = $this->service->hydrateItemsMap($allRows);

        // Kelompokkan per (item_type, item_id) agar tampil bersih dengan badge Simpan & Suka sekaligus
        $grouped = [];
        $counts = [
            'all' => 0,
            'artikel' => 0,
            'sosok' => 0,
            'survei' => 0,
            'save' => 0,
            'like' => 0,
        ];

        foreach ($allRows as $row) {
            $key = $row->item_type.':'.$row->item_id;
            $meta = $itemMap[$key] ?? null;
            if (! $meta) {
                continue;
            }

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'key' => $key,
                    'item_type' => $row->item_type,
                    'item_id' => (int) $row->item_id,
                    'title' => $meta['title'],
                    'subtitle' => $meta['subtitle'],
                    'summary' => $meta['summary'],
                    'meta_info' => $meta['meta_info'],
                    'image_url' => $meta['image_url'],
                    'to' => $meta['to'],
                    'published_at' => $meta['published_at'],
                    'is_saved' => false,
                    'is_liked' => false,
                    'saved_at' => null,
                    'liked_at' => null,
                    'last_timestamp' => $row->created_at?->timestamp ?? 0,
                    'last_date_label' => $row->created_at?->format('d M Y, H:i') ?? '-',
                ];
            }

            if ($row->action_type === MemberInteraction::ACTION_SAVE) {
                $grouped[$key]['is_saved'] = true;
                $grouped[$key]['saved_at'] = $row->created_at?->format('d M Y, H:i');
                $counts['save']++;
            } elseif ($row->action_type === MemberInteraction::ACTION_LIKE) {
                $grouped[$key]['is_liked'] = true;
                $grouped[$key]['liked_at'] = $row->created_at?->format('d M Y, H:i');
                $counts['like']++;
            }

            $ts = $row->created_at?->timestamp ?? 0;
            if ($ts > $grouped[$key]['last_timestamp']) {
                $grouped[$key]['last_timestamp'] = $ts;
                $grouped[$key]['last_date_label'] = $row->created_at?->format('d M Y, H:i') ?? '-';
            }
        }

        $items = array_values($grouped);
        $counts['all'] = count($items);
        foreach ($items as $entry) {
            if (isset($counts[$entry['item_type']])) {
                $counts[$entry['item_type']]++;
            }
        }

        $filtered = array_values(array_filter($items, function (array $item) use ($typeFilter, $actionFilter, $search) {
            if ($typeFilter !== 'semua' && $item['item_type'] !== $typeFilter) {
                return false;
            }
            if ($actionFilter === 'save' && ! $item['is_saved']) {
                return false;
            }
            if ($actionFilter === 'like' && ! $item['is_liked']) {
                return false;
            }
            if ($search !== '') {
                $haystack = mb_strtolower($item['title'].' '.$item['subtitle'].' '.$item['meta_info']);
                if (! str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        }));

        usort($filtered, fn ($a, $b) => $b['last_timestamp'] <=> $a['last_timestamp']);

        return response()->json([
            'data' => $filtered,
            'counts' => $counts,
        ])->header('Cache-Control', 'no-store, private');
    }
}
