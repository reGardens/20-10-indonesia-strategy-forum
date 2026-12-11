<?php

namespace App\Http\Controllers\Api\Isf;

use App\Http\Controllers\Controller;
use App\Models\Isf\Alert;
use App\Models\Isf\Article;
use App\Models\Isf\Letter;
use App\Models\User;
use App\Services\IsfPushNotificationService;
use App\Support\SafeRedirect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PushNotificationController extends Controller
{
    public function __construct(
        protected IsfPushNotificationService $pushService
    ) {
    }

    /**
     * Return public VAPID key.
     */
    public function vapidKey(): JsonResponse
    {
        $key = $this->pushService->getVapidPublicKey();

        return response()->json([
            'public_key' => $key,
            'enabled' => !empty($key),
        ]);
    }

    /**
     * Subscribe endpoint to web push notifications.
     */
    public function subscribe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'url'],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string'],
            'keys.auth' => ['required', 'string'],
            'content_encoding' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        $subscription = $this->pushService->subscribe($validated, $user);

        return response()->json([
            'success' => true,
            'message' => 'Berhasil berlangganan notifikasi web push.',
            'id' => $subscription->id,
        ]);
    }

    /**
     * Unsubscribe endpoint.
     * Authenticated user-owned subscriptions can only be removed by their owner.
     */
    public function unsubscribe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'url'],
        ]);

        $subscription = \NotificationChannels\WebPush\PushSubscription::where('endpoint', $validated['endpoint'])->first();
        if ($subscription && $subscription->subscribable_id !== null) {
            $user = $request->user();
            if (! $user || (int) $subscription->subscribable_id !== (int) $user->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak untuk menghentikan langganan perangkat milik pengguna lain.',
                ], 403);
            }
        }

        $this->pushService->unsubscribe($validated['endpoint']);

        return response()->json([
            'success' => true,
            'message' => 'Berhasil berhenti berlangganan notifikasi web push.',
        ]);
    }

    /**
     * Test notification (POST only, protected by admin/super-admin + CSRF + SafeRedirect URL).
     */
    public function sendTest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:500'],
            'url' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $title = trim((string) ($validated['title'] ?? '')) ?: 'Indonesia Strategy Forum';
        $body = trim((string) ($validated['body'] ?? '')) ?: 'Uji coba notifikasi web push berhasil terhubung!';
        $rawUrl = trim((string) ($validated['url'] ?? '/'));
        $safePath = SafeRedirect::path($rawUrl) ?? ($rawUrl === '/' ? '/' : null);
        $url = $safePath ? url($safePath) : url('/');

        $totalInDb = \NotificationChannels\WebPush\PushSubscription::count();
        if ($user && $user->pushSubscriptions()->exists()) {
            $result = $this->pushService->sendToUser($user, $title, $body, $url);
        } else {
            $result = $this->pushService->broadcast($title, $body, $url);
        }

        return response()->json([
            'success' => true,
            'subscribers_in_db' => $totalInDb,
            'result' => $result,
            'message' => $totalInDb === 0
                ? 'Belum ada perangkat yang terdaftar di tabel push_subscriptions. Pastikan Anda telah mengizinkan notifikasi di browser/HP terlebih dahulu.'
                : ($result['sent'] > 0
                    ? 'Notifikasi berhasil dikirimkan ke ' . $result['sent'] . ' perangkat!'
                    : 'Gagal mengirim ke ' . $result['failed'] . ' perangkat (kemungkinan token endpoint telah kedaluwarsa).'),
        ]);
    }

    /**
     * Diagnostic status of push notifications.
     */
    public function status(): JsonResponse
    {
        $total = \NotificationChannels\WebPush\PushSubscription::count();
        $recent = \NotificationChannels\WebPush\PushSubscription::latest()->limit(5)->get()->map(function ($s) {
            return [
                'id' => $s->id,
                'user_id' => $s->subscribable_id,
                'user_type' => $s->subscribable_type,
                'endpoint_host' => parse_url($s->endpoint, PHP_URL_HOST),
                'created_at' => $s->created_at?->toIso8601String(),
            ];
        });

        return response()->json([
            'vapid_configured' => !empty($this->pushService->getVapidPublicKey()),
            'public_key' => $this->pushService->getVapidPublicKey(),
            'total_subscriptions' => $total,
            'recent_subscriptions' => $recent,
        ]);
    }

    /**
     * Mark single notification or all notifications as read.
     */
    public function markRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $id = $request->input('id');
        $ids = (array) $request->input('ids', []);
        $all = $request->boolean('all');

        $readIds = $this->getReadNotificationIds($user, $request);
        $allReadAt = null;

        if ($all) {
            $allReadAt = time();
            $this->storeAllReadAt($user, $request, $allReadAt);
        }

        $toAdd = array_filter(array_merge([$id], $ids));
        foreach ($toAdd as $singleId) {
            $strId = (string) $singleId;
            if ($strId !== '' && !in_array($strId, $readIds, true)) {
                $readIds[] = $strId;
            }
        }
        $this->storeReadNotificationIds($user, $request, $readIds);

        return response()->json([
            'success' => true,
            'read_ids' => $readIds,
            'all_read_at' => $allReadAt,
        ]);
    }

    /**
     * Get recent notifications/alerts for CMS & Landing Page.
     */
    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();
        $isMember = $user && $user->hasRole('member') && ! $user->hasAnyRole(['admin', 'super-admin', 'editor']);
        $isStaff = $user && $user->hasAnyRole(['super-admin', 'admin', 'editor']);

        $readIds = $this->getReadNotificationIds($user, $request);
        $allReadAt = $this->getAllReadAt($user, $request);

        if ($request->filled('client_read_ids')) {
            $clientIds = array_filter(explode(',', (string) $request->input('client_read_ids')));
            $readIds = array_values(array_unique(array_merge($readIds, $clientIds)));
        }

        $notifications = [];

        if ($isMember) {
            // Role member: HANYA notifikasi yang berkaitan dengan artikel/naskah yang dibuat oleh member tersebut
            try {
                $letters = Letter::where('user_id', $user->id)
                    ->orderByDesc('updated_at')
                    ->take(10)
                    ->get();

                foreach ($letters as $letter) {
                    if ($letter->moderation_status === 'disetujui') {
                        $notifications[] = [
                            'id' => 'letter-approved-' . $letter->id,
                            'type' => 'approved',
                            'title' => 'Naskah Disetujui & Terbit',
                            'message' => 'Naskah "' . Str::limit($letter->title, 45) . '" telah disetujui dewan redaksi dan terbit.',
                            'url' => $letter->link_url ?: ('/artikel/' . ($letter->category ?: 'opini') . '/' . $letter->slug),
                            'created_at' => $letter->moderated_at?->diffForHumans() ?? $letter->updated_at?->diffForHumans() ?? 'Baru saja',
                            'timestamp' => $letter->moderated_at?->timestamp ?? $letter->updated_at?->timestamp ?? time(),
                        ];
                    } elseif ($letter->moderation_status === 'ditolak') {
                        $notifications[] = [
                            'id' => 'letter-rejected-' . $letter->id,
                            'type' => 'rejected',
                            'title' => 'Naskah Belum Disetujui',
                            'message' => 'Naskah "' . Str::limit($letter->title, 40) . '" belum disetujui: ' . Str::limit($letter->moderation_notes ?: 'Periksa catatan redaksi.', 45),
                            'url' => '/cms/artikel',
                            'created_at' => $letter->moderated_at?->diffForHumans() ?? $letter->updated_at?->diffForHumans() ?? 'Baru saja',
                            'timestamp' => $letter->moderated_at?->timestamp ?? $letter->updated_at?->timestamp ?? time(),
                        ];
                    } else {
                        $notifications[] = [
                            'id' => 'letter-pending-' . $letter->id,
                            'type' => 'pending',
                            'title' => 'Naskah Dalam Tinjauan Redaksi',
                            'message' => 'Naskah "' . Str::limit($letter->title, 45) . '" sedang menunggu antrean moderasi.',
                            'url' => '/cms/artikel',
                            'created_at' => $letter->created_at?->diffForHumans() ?? 'Baru saja',
                            'timestamp' => $letter->created_at?->timestamp ?? time(),
                        ];
                    }
                }
            } catch (\Throwable) {}

            try {
                $articles = Article::where('user_id', $user->id)
                    ->where('is_by_member', true)
                    ->where('status', 'terbit')
                    ->orderByDesc('updated_at')
                    ->take(5)
                    ->get();

                foreach ($articles as $article) {
                    $already = collect($notifications)->first(fn($n) => str_contains($n['message'], Str::limit($article->title, 25)));
                    if (! $already) {
                        $notifications[] = [
                            'id' => 'article-pub-' . $article->id,
                            'type' => 'approved',
                            'title' => 'Naskah Anda Telah Terbit',
                            'message' => 'Naskah "' . Str::limit($article->title, 45) . '" telah tayang di Indonesia Strategy Forum.',
                            'url' => $article->link_url ?: ('/artikel/' . $article->category . '/' . $article->slug),
                            'created_at' => $article->updated_at?->diffForHumans() ?? 'Baru saja',
                            'timestamp' => $article->updated_at?->timestamp ?? time(),
                        ];
                    }
                }
            } catch (\Throwable) {}
        } elseif ($isStaff) {
            // Redaksi / Admin / Super Admin
            // 0. Pending member reports (HANYA untuk super-admin & admin)
            if ($user && $user->hasAnyRole(['super-admin', 'admin'])) {
                try {
                    $pendingReports = \App\Models\Isf\MemberReport::with('user:id,name')
                        ->where('status', 'pending')
                        ->orderByDesc('created_at')
                        ->take(5)
                        ->get();

                    foreach ($pendingReports as $rep) {
                        $notifications[] = [
                            'id' => 'member-report-' . $rep->id,
                            'type' => 'report',
                            'title' => 'Laporan Baru dari Member',
                            'message' => ($rep->user?->name ?: 'Member') . ': ' . Str::limit($rep->subject, 45),
                            'url' => '/cms/laporan-member',
                            'created_at' => $rep->created_at?->diffForHumans() ?? 'Baru saja',
                            'timestamp' => $rep->created_at?->timestamp ?? time(),
                        ];
                    }
                } catch (\Throwable) {}
            }

            // 1. Pending member articles / letters needing moderation
            $pendingSlugs = [];
            try {
                $pendingLetters = Letter::where('moderation_status', 'pending')
                    ->orderByDesc('created_at')
                    ->take(5)
                    ->get();

                foreach ($pendingLetters as $letter) {
                    if ($letter->slug) {
                        $pendingSlugs[] = $letter->slug;
                    }
                    $notifications[] = [
                        'id' => 'letter-' . $letter->id,
                        'type' => 'moderation',
                        'title' => 'Review Naskah Member',
                        'message' => 'Naskah "' . Str::limit($letter->title, 45) . '" oleh ' . ($letter->sender_name ?? 'Member'),
                        'url' => '/cms/surat-pembaca/' . $letter->id,
                        'created_at' => $letter->created_at?->diffForHumans() ?? 'Baru saja',
                        'timestamp' => $letter->created_at?->timestamp ?? time(),
                    ];
                }
            } catch (\Throwable) {}

            // Fallback: artikel by member berstatus draf yang belum tercatat di isf_letters
            try {
                $pendingMemberArticles = Article::where('is_by_member', true)
                    ->where('status', 'draf')
                    ->when(! empty($pendingSlugs), fn ($q) => $q->whereNotIn('slug', $pendingSlugs))
                    ->orderByDesc('created_at')
                    ->take(5)
                    ->get();

                foreach ($pendingMemberArticles as $art) {
                    $pendingSlugs[] = $art->slug;
                    $notifications[] = [
                        'id' => 'member-article-' . $art->id,
                        'type' => 'moderation',
                        'title' => 'Review Naskah Member',
                        'message' => 'Naskah "' . Str::limit($art->title, 45) . '" oleh ' . ($art->author_name ?? 'Member'),
                        'url' => '/cms/artikel/' . $art->id . '/edit',
                        'created_at' => $art->created_at?->diffForHumans() ?? 'Baru saja',
                        'timestamp' => $art->created_at?->timestamp ?? time(),
                    ];
                }
            } catch (\Throwable) {}

            // 2. High priority alerts
            try {
                $alerts = Alert::where('priority', 'Tinggi')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->take(3)
                    ->get();

                foreach ($alerts as $alert) {
                    $notifications[] = [
                        'id' => 'alert-' . $alert->id,
                        'type' => 'alert',
                        'title' => 'Peringatan Regulasi Prioritas',
                        'message' => Str::limit($alert->title, 55),
                        'url' => '/cms/alert',
                        'created_at' => $alert->created_at?->diffForHumans() ?? 'Baru saja',
                        'timestamp' => $alert->created_at?->timestamp ?? time(),
                    ];
                }
            } catch (\Throwable) {}

            // 3. Latest CMS articles (terbit & draf terbaru dibuat)
            try {
                $recentArticles = Article::with('authorUser:id,name')
                    ->whereIn('status', ['terbit', 'draf'])
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->take(8)
                    ->get();

                foreach ($recentArticles as $article) {
                    if ($article->is_by_member && $article->status === 'draf' && in_array($article->slug, $pendingSlugs, true)) {
                        continue;
                    }
                    $authorLabel = $article->authorUser?->name ?: ($article->author_name ?: 'Redaksi');
                    $isDraft = $article->status !== 'terbit';
                    $notifications[] = [
                        'id' => 'article-' . $article->id,
                        'type' => 'article',
                        'title' => $isDraft ? 'Artikel Baru (Draf)' : 'Artikel Terbit',
                        'message' => Str::limit($article->title, 45) . ($authorLabel ? ' · ' . $authorLabel : ''),
                        'url' => '/cms/artikel/' . $article->id . '/edit',
                        'created_at' => $article->created_at?->diffForHumans() ?? 'Baru saja',
                        'timestamp' => $article->created_at?->timestamp ?? time(),
                    ];
                }
            } catch (\Throwable) {}
        } else {
            // Pengunjung anonim / non-staf: hanya tampilkan artikel terbit publik (tanpa data moderasi/CMS).
            try {
                $publicArticles = Article::where('status', 'terbit')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->take(5)
                    ->get();

                foreach ($publicArticles as $article) {
                    $notifications[] = [
                        'id' => 'public-article-' . $article->id,
                        'type' => 'article',
                        'title' => 'Artikel Terbit',
                        'message' => Str::limit($article->title, 55),
                        'url' => $article->publicUrl(),
                        'created_at' => $article->created_at?->diffForHumans() ?? 'Baru saja',
                        'timestamp' => $article->created_at?->timestamp ?? time(),
                    ];
                }
            } catch (\Throwable) {}
        }

        // Apply unread status based on persisted read state
        foreach ($notifications as &$item) {
            $itemId = (string) ($item['id'] ?? '');
            $itemTime = (int) ($item['timestamp'] ?? 0);
            $isRead = in_array($itemId, $readIds, true) || ($allReadAt && $itemTime <= $allReadAt);
            $item['unread'] = ! $isRead;
        }
        unset($item);

        usort($notifications, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));

        $unreadCount = count(array_filter($notifications, fn($n) => $n['unread'] ?? false));

        return response()->json([
            'notifications' => array_slice($notifications, 0, 15),
            'unread_count' => $unreadCount,
        ], 200, [
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    protected function getReadNotificationIds(?User $user, Request $request): array
    {
        if ($user) {
            $key = "isf_notif_read_user_{$user->id}";
            return Cache::get($key, []);
        }
        return $request->session()->get('isf_notif_read_ids', []);
    }

    protected function storeReadNotificationIds(?User $user, Request $request, array $ids): void
    {
        $ids = array_values(array_slice(array_unique($ids), -100));
        if ($user) {
            $key = "isf_notif_read_user_{$user->id}";
            Cache::put($key, $ids, now()->addDays(30));
        } else {
            $request->session()->put('isf_notif_read_ids', $ids);
        }
    }

    protected function getAllReadAt(?User $user, Request $request): ?int
    {
        if ($user) {
            $key = "isf_notif_all_read_user_{$user->id}";
            return Cache::get($key);
        }
        return $request->session()->get('isf_notif_all_read_at');
    }

    protected function storeAllReadAt(?User $user, Request $request, int $timestamp): void
    {
        if ($user) {
            $key = "isf_notif_all_read_user_{$user->id}";
            Cache::put($key, $timestamp, now()->addDays(30));
        } else {
            $request->session()->put('isf_notif_all_read_at', $timestamp);
        }
    }
}
