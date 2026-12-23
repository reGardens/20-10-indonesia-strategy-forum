<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Models\Isf\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    /**
     * GET /api/cms/aktifitas
     * Membaca dari append-only isf_activity_logs sehingga setiap create, edit berulang, dan delete tercatat.
     * - Member: hanya melihat aktifitasnya sendiri.
     * - Admin: melihat aktifitas dirinya sendiri + semua member + entri sistem/legacy.
     * - Super Admin: melihat semua aktifitas tanpa batasan.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        [$isSuperAdmin, $isAdmin, $allowedUserIds] = $this->resolveScope($user);

        $contentType = trim((string) ($request->query('content', $request->query('type', 'semua'))));
        $category = trim((string) $request->query('category', ''));
        $actionFilter = trim((string) $request->query('action', 'semua'));
        $filterUserId = (int) $request->query('user_id', 0);
        $date = trim((string) $request->query('date', ''));
        $search = trim((string) $request->query('search', ''));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(50, (int) $request->query('per_page', 20)));

        $query = ActivityLog::query()
            ->with(['user:id,name,email'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($allowedUserIds !== null) {
            $query->where(function ($q) use ($allowedUserIds, $isAdmin) {
                $q->whereIn('user_id', $allowedUserIds);
                if ($isAdmin) {
                    $q->orWhere('user_role', 'member')->orWhereNull('user_id');
                }
            });
        }

        if ($filterUserId > 0) {
            $query->where('user_id', $filterUserId);
        }

        if ($contentType !== '' && $contentType !== 'semua') {
            if ($contentType === 'lainnya') {
                $query->whereNotIn('type', ['artikel', 'rating', 'survei', 'report', 'sosok', 'interaksi', 'profil']);
            } else {
                $query->where(function ($q) use ($contentType) {
                    $q->where('type', $contentType)
                        ->orWhere(function ($sq) use ($contentType) {
                            $sq->where('type', 'interaksi')->where('category', $contentType);
                        });
                    if ($contentType === 'sosok') {
                        $q->orWhere('type', 'rating');
                    }
                });
            }
        }

        if ($actionFilter !== '' && $actionFilter !== 'semua') {
            $query->where(function ($q) use ($actionFilter) {
                match ($actionFilter) {
                    'tambah' => $q->where('action', 'created')
                        ->where('type', '!=', 'interaksi'),
                    'edit' => $q->where('action', 'updated'),
                    'hapus' => $q->where('action', 'deleted')
                        ->where('type', '!=', 'interaksi'),
                    'suka_simpan' => $q->where('type', 'interaksi')
                        ->orWhere('action_label', 'like', '%suka%')
                        ->orWhere('action_label', 'like', '%simpan%'),
                    'suka' => $q->where('action_label', 'like', '%suka%'),
                    'simpan' => $q->where('action_label', 'like', '%simpan%'),
                    'setujui' => $q->where('action', 'approved')
                        ->orWhere('action_label', 'like', '%menyetujui%'),
                    'tolak' => $q->where('action', 'rejected')
                        ->orWhere('action_label', 'like', '%menolak%'),
                    default => $q->where('action', $actionFilter)
                        ->orWhere('action_label', 'like', '%'.addcslashes($actionFilter, '\\%_').'%'),
                };
            });
        }

        if ($category !== '' && $category !== 'semua') {
            $catLike = '%'.addcslashes(mb_strtolower($category), '\\%_').'%';
            $query->where(function ($q) use ($catLike) {
                $q->whereRaw('LOWER(COALESCE(category, "")) like ?', [$catLike])
                    ->orWhereRaw('LOWER(COALESCE(detail, "")) like ?', [$catLike]);
            });
        }

        if ($date !== '') {
            $query->whereDate('created_at', $date);
        }

        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->where(function ($q) use ($like) {
                $q->where('target_label', 'like', $like)
                    ->orWhere('user_name', 'like', $like)
                    ->orWhere('action_label', 'like', $like)
                    ->orWhere('detail', 'like', $like)
                    ->orWhere('type_label', 'like', $like);
            });
        }

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $data = $paginator->getCollection()->map(function (ActivityLog $log) use ($user) {
            $userName = $log->user?->name ?: ($log->user_name ?: 'Pengguna');
            $actor = ($log->user_id && $log->user_id === $user->id) ? 'Anda' : $userName;

            return [
                'uid' => 'log-'.$log->id,
                'type' => $log->type,
                'type_label' => $log->type_label,
                'user_name' => $userName,
                'user_role' => $log->user_role ?: 'member',
                'actor_label' => $actor,
                'action' => $log->action,
                'action_label' => $log->action_label,
                'target_label' => $log->target_label ?: '-',
                'title' => trim("{$actor} {$log->action_label} \"{$log->target_label}\""),
                'detail' => $log->detail ?: '',
                'category' => $log->category ?: 'umum',
                'date_iso' => $log->created_at?->format('Y-m-d'),
                'status' => $log->status ?: 'tercatat',
                'created_at' => $log->created_at?->format('d M Y, H:i') ?? '-',
                'timestamp' => $log->created_at?->timestamp ?? 0,
            ];
        })->values();

        $usersPage = max(1, (int) $request->query('users_page', 1));
        $usersPerPage = max(1, min(50, (int) $request->query('users_per_page', 10)));
        [$userOptions, $usersMeta] = $this->paginateUserOptions($user, $allowedUserIds, $usersPage, $usersPerPage, 'users_page');

        return response()->json([
            'data' => $data,
            'users' => $userOptions,
            'users_meta' => $usersMeta,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'scope' => $isSuperAdmin ? 'all' : ($isAdmin ? 'self_and_members' : 'self'),
        ]);
    }

    /**
     * GET /api/cms/aktifitas/users — Paginated infinite scroll options (10 per load).
     */
    public function users(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        [, , $allowedUserIds] = $this->resolveScope($user);
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(50, (int) $request->query('per_page', 20)));

        [$options, $meta] = $this->paginateUserOptions($user, $allowedUserIds, $page, $perPage, 'page');

        return response()->json([
            'data' => $options,
            ...$meta,
        ]);
    }

    /**
     * @return array{0: bool, 1: bool, 2: array<int, int>|null}
     */
    private function resolveScope(User $user): array
    {
        $isSuperAdmin = $user->hasRole('super-admin');
        $isAdmin = ! $isSuperAdmin && $user->hasRole('admin');
        $allowedUserIds = null;

        if ($isAdmin) {
            $memberIds = User::role('member')->pluck('id')->all();
            $allowedUserIds = array_values(array_unique(array_merge([$user->id], $memberIds)));
        } elseif (! $isSuperAdmin) {
            $allowedUserIds = [$user->id];
        }

        return [$isSuperAdmin, $isAdmin, $allowedUserIds];
    }

    /**
     * @param  array<int, int>|null  $allowedUserIds
     * @return array{0: array<int, array{value: string, label: string}>, 1: array{current_page: int, last_page: int, total: int}}
     */
    private function paginateUserOptions(User $viewer, ?array $allowedUserIds, int $page, int $perPage, string $pageName): array
    {
        $userQuery = User::query()->select(['id', 'name', 'email'])->orderBy('name');
        if ($allowedUserIds !== null) {
            $userQuery->whereIn('id', $allowedUserIds);
        }

        $paginator = $userQuery->paginate($perPage, ['*'], $pageName, $page);
        $options = collect($paginator->items())->map(fn (User $u) => [
            'value' => (string) $u->id,
            'label' => ($u->id === $viewer->id) ? "{$u->name} (Anda)" : ($u->name ?: $u->email),
        ])->values()->all();

        return [
            $options,
            [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
