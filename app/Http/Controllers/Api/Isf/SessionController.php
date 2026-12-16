<?php

namespace App\Http\Controllers\Api\Isf;

use App\Http\Controllers\Controller;
use App\Support\WhatsAppNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/isf/me — status login untuk header publik ISF (tampil avatar + Keluar, bukan "Login").
 *
 * Sengaja hanya mengirim nama, inisial, dan status Nomor WhatsApp milik user sendiri
 * (tanpa email/role/id) dan tidak boleh di-cache,
 * karena isinya berbeda per sesi.
 */
class SessionController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $payload = ['authenticated' => true, 'name' => (string) $user->name, 'initials' => self::initials((string) $user->name)] + self::whatsapp($user);
            if (! empty($user->avatar_url)) {
                $payload['avatar_url'] = (string) $user->avatar_url;
            }
        } else {
            $payload = ['authenticated' => false, 'name' => null, 'initials' => null];
        }

        return response()->json($payload)->header('Cache-Control', 'no-store, private');
    }

    /** Status Nomor WhatsApp (Issue #42) — dipakai header publik untuk alert "perbarui nomor". */
    public static function whatsapp($user): array
    {
        return [
            'whatsapp' => $user->whatsapp,
            'whatsappDisplay' => WhatsAppNumber::display($user->whatsapp),
            'whatsappVerified' => (bool) $user->whatsapp_verified_at,
            // Saklar verifikasi OTP (default mati): frontend hanya meminta "tambahkan nomor" bila kosong.
            'whatsappVerification' => WhatsAppVerificationController::enabled(),
        ];
    }

    /** Inisial maks. 2 huruf dari nama (sama dengan memberInitials di IsfHeader.vue). */
    public static function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name)))->filter()->take(2)
            ->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'U';
    }

    /**
     * GET /api/isf/profile — Data profil lengkap untuk halaman Detail Profile publik.
     */
    public function profile(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->all() : [];
        $roleLabel = !empty($roles) ? ucfirst(str_replace('-', ' ', $roles[0])) : 'Anggota';

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => (string) $user->name,
                'first_name' => (string) ($user->first_name ?? ''),
                'last_name' => (string) ($user->last_name ?? ''),
                'email' => (string) $user->email,
                'email_verified' => (bool) $user->email_verified_at,
                'whatsapp' => (string) ($user->whatsapp ?? ''),
                'whatsappDisplay' => WhatsAppNumber::display($user->whatsapp),
                'whatsappVerified' => (bool) $user->whatsapp_verified_at,
                'avatar_url' => $user->avatar_url ? (string) $user->avatar_url : null,
                'initials' => self::initials((string) $user->name),
                'roles' => $roles,
                'role_label' => $roleLabel,
                'features' => method_exists($user, 'features') ? $user->features() : [],
                'crud_permissions' => method_exists($user, 'featurePermissions') ? $user->featurePermissions() : [],
                'created_at' => $user->created_at ? $user->created_at->format('d M Y') : date('d M Y'),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * GET /api/isf/member/activities — Activity log komprehensif (semua create, edit berulang, dan delete terekam).
     */
    public function activities(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $isSuperAdmin = $user->hasRole('super-admin');
        $isAdmin = ! $isSuperAdmin && $user->hasRole('admin');
        $allowedUserIds = null;
        if ($isAdmin) {
            $memberIds = \App\Models\User::role('member')->pluck('id')->all();
            $allowedUserIds = array_values(array_unique(array_merge([$user->id], $memberIds)));
        } elseif (! $isSuperAdmin) {
            $allowedUserIds = [$user->id];
        }

        $query = \App\Models\Isf\ActivityLog::query()
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(200);

        if ($allowedUserIds !== null) {
            $query->where(function ($q) use ($allowedUserIds, $isAdmin) {
                $q->whereIn('user_id', $allowedUserIds);
                if ($isAdmin) {
                    $q->orWhere('user_role', 'member')->orWhereNull('user_id');
                }
            });
        }

        $rows = $query->get();

        $logs = $rows->map(function (\App\Models\Isf\ActivityLog $log) use ($user) {
            $actorLabel = ($log->user_id && $log->user_id === $user->id)
                ? 'Anda'
                : ($log->user?->name ?: ($log->user_name ?: 'Pengguna'));

            return [
                'id' => $log->id,
                'type' => $log->type,
                'type_label' => $log->type_label,
                'action' => $log->action,
                'action_label' => $log->action_label,
                'actor_label' => $actorLabel,
                'user_role' => $log->user_role ?: 'member',
                'title' => $log->target_label ?: '-',
                'category' => $log->category ?: 'umum',
                'detail' => $log->detail ?: '',
                'status' => $log->status ?: 'tercatat',
                'created_at' => $log->created_at ? $log->created_at->format('d M Y, H:i') : null,
                'timestamp' => $log->created_at ? $log->created_at->timestamp : 0,
                'url' => $log->url,
            ];
        })->values();

        // Sub-buckets untuk kompatibilitas filter kategori dan test
        $letters = $rows->where('type', 'artikel')->map(function (\App\Models\Isf\ActivityLog $log) use ($user) {
            $actorLabel = ($log->user_id && $log->user_id === $user->id)
                ? 'Anda'
                : ($log->user?->name ?: ($log->user_name ?: 'Redaksi ISF'));

            return [
                'id' => 'log-'.$log->id,
                'title' => $log->target_label ?: '-',
                'category' => $log->category ?: 'Kebijakan',
                'actor_label' => $actorLabel,
                'action' => $log->action,
                'action_label' => $log->action_label,
                'moderation_status' => $log->status === 'terbit' ? 'disetujui' : ($log->status ?: 'draf'),
                'moderation_notes' => null,
                'created_at' => $log->created_at ? $log->created_at->format('d M Y, H:i') : null,
                'timestamp' => $log->created_at ? $log->created_at->timestamp : 0,
                'url' => $log->url,
            ];
        })->values();

        $reviews = $rows->where('type', 'rating')->map(function (\App\Models\Isf\ActivityLog $log) use ($user) {
            $actorLabel = ($log->user_id && $log->user_id === $user->id)
                ? 'Anda'
                : ($log->user?->name ?: ($log->user_name ?: 'Pengguna'));
            $meta = is_array($log->meta) ? $log->meta : [];

            return [
                'id' => 'log-'.$log->id,
                'actor_label' => $actorLabel,
                'action' => $log->action,
                'action_label' => $log->action_label,
                'tokoh_name' => $log->target_label ?: 'Tokoh ISF',
                'tokoh_slug' => $meta['tokoh_slug'] ?? null,
                'tokoh_title' => $meta['tokoh_title'] ?? null,
                'rating' => $meta['rating'] ?? 5,
                'body' => $log->detail,
                'created_at' => $log->created_at ? $log->created_at->format('d M Y, H:i') : null,
                'timestamp' => $log->created_at ? $log->created_at->timestamp : 0,
            ];
        })->values();

        $surveys = $rows->where('type', 'survei')->map(function (\App\Models\Isf\ActivityLog $log) use ($user) {
            $actorLabel = ($log->user_id && $log->user_id === $user->id)
                ? 'Anda'
                : ($log->user?->name ?: ($log->user_name ?: 'Pengguna'));
            $meta = is_array($log->meta) ? $log->meta : [];

            return [
                'id' => 'log-'.$log->id,
                'actor_label' => $actorLabel,
                'action' => $log->action,
                'action_label' => $log->action_label,
                'survey_id' => $meta['survey_id'] ?? $log->subject_id,
                'survey_title' => $log->target_label ?: 'Survei Opini Publik',
                'survey_slug' => $meta['survey_slug'] ?? null,
                'topic' => $meta['topic'] ?? $log->category,
                'status' => $meta['raw_status'] ?? ($log->status === 'selesai' ? 'completed' : 'draft'),
                'updated_at' => $log->created_at ? $log->created_at->format('d M Y, H:i') : null,
                'timestamp' => $log->created_at ? $log->created_at->timestamp : 0,
            ];
        })->values();

        $reports = $rows->where('type', 'report')->map(function (\App\Models\Isf\ActivityLog $log) use ($user) {
            $actorLabel = ($log->user_id && $log->user_id === $user->id)
                ? 'Anda'
                : ($log->user?->name ?: ($log->user_name ?: 'Pengguna'));

            return [
                'id' => 'log-'.$log->id,
                'actor_label' => $actorLabel,
                'action' => $log->action,
                'action_label' => $log->action_label,
                'category' => $log->category ?: 'lainnya',
                'category_label' => $log->detail ?: $log->category,
                'subject' => $log->target_label ?: '-',
                'status' => $log->status ?: 'pending',
                'created_at' => $log->created_at ? $log->created_at->format('d M Y, H:i') : null,
                'timestamp' => $log->created_at ? $log->created_at->timestamp : 0,
            ];
        })->values();

        return response()->json([
            'logs' => $logs,
            'letters' => $letters,
            'reviews' => $reviews,
            'surveys' => $surveys,
            'reports' => $reports,
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * PUT /api/isf/profile — Perbarui nama dan kontak pengguna dari landing page.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'name' => 'nullable|string|max:255',
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'whatsapp' => 'nullable|string|max:25',
            'avatar_url' => 'nullable|string|max:1000',
        ]);

        if (array_key_exists('avatar_url', $validated)) {
            $rawAvatar = trim((string) ($validated['avatar_url'] ?? ''));
            if ($rawAvatar === '') {
                $user->avatar_url = null;
            } elseif (preg_match('#^(https?://|/storage/|/images/)#i', $rawAvatar)) {
                $user->avatar_url = $rawAvatar;
            } else {
                return response()->json([
                    'message' => 'URL foto profil tidak valid.',
                    'errors' => ['avatar_url' => ['URL foto profil harus berupa path unggahan lokal atau URL http(s) yang valid.']],
                ], 422);
            }
        }

        $firstName = trim((string) ($validated['first_name'] ?? ''));
        $lastName = trim((string) ($validated['last_name'] ?? ''));
        $name = trim((string) ($validated['name'] ?? ''));

        if ($firstName !== '' || $lastName !== '') {
            $user->first_name = $firstName;
            $user->last_name = $lastName;
            $user->name = trim($firstName . ' ' . $lastName) ?: $user->name;
        } elseif ($name !== '') {
            $user->name = $name;
        }

        if (array_key_exists('whatsapp', $validated)) {
            $rawWa = trim((string) $validated['whatsapp']);
            $normalizedWa = $rawWa !== '' ? WhatsAppNumber::normalize($rawWa) : null;
            if ($user->whatsapp !== $normalizedWa) {
                $user->whatsapp = $normalizedWa;
                $user->whatsapp_verified_at = null;
            }
        }

        $user->save();

        $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->all() : [];
        $roleLabel = !empty($roles) ? ucfirst(str_replace('-', ' ', $roles[0])) : 'Anggota';

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'data' => [
                'id' => $user->id,
                'name' => (string) $user->name,
                'first_name' => (string) ($user->first_name ?? ''),
                'last_name' => (string) ($user->last_name ?? ''),
                'email' => (string) $user->email,
                'whatsapp' => (string) ($user->whatsapp ?? ''),
                'whatsappDisplay' => WhatsAppNumber::display($user->whatsapp),
                'whatsappVerified' => (bool) $user->whatsapp_verified_at,
                'avatar_url' => $user->avatar_url ? (string) $user->avatar_url : null,
                'initials' => self::initials((string) $user->name),
                'roles' => $roles,
                'role_label' => $roleLabel,
            ],
        ]);
    }
}
