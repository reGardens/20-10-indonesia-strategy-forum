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

        $isSuperAdmin = $user->hasRole('super-admin');
        $isAdmin = ! $isSuperAdmin && $user->hasRole('admin');

        $allowedUserIds = null;
        if ($isAdmin) {
            $memberIds = User::role('member')->pluck('id')->all();
            $allowedUserIds = array_values(array_unique(array_merge([$user->id], $memberIds)));
        } elseif (! $isSuperAdmin) {
            $allowedUserIds = [$user->id];
        }

        $type = trim((string) $request->query('type', 'semua'));
        $category = trim((string) $request->query('category', ''));
        $date = trim((string) $request->query('date', ''));
        $search = trim((string) $request->query('search', ''));
        $page = max(1, (int) $request->query('page', 1));
        $perPage = max(1, min(50, (int) $request->query('per_page', 10)));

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

        if ($type !== '' && $type !== 'semua') {
            if ($type === 'lainnya') {
                $query->whereNotIn('type', ['artikel', 'rating', 'survei', 'report', 'sosok', 'interaksi', 'profil']);
            } else {
                $query->where('type', $type);
            }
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

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'scope' => $isSuperAdmin ? 'all' : ($isAdmin ? 'self_and_members' : 'self'),
        ]);
    }
}
