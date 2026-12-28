<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\LetterModerationRequest;
use App\Mail\ArticleRejectionMail;
use App\Models\Isf\Article;
use App\Models\Isf\Letter;
use App\Services\Isf\IsfCacheService;
use App\Support\IsfOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * CMS API — Moderasi Surat Pembaca (feature: surat_pembaca).
 */
class LetterController extends CmsResourceController
{
    protected string $model = Letter::class;

    protected array $listColumns = [
        'id', 'user_id', 'sender_name', 'sender_email', 'sender_city', 'title', 'slug',
        'category', 'subcategory', 'summary', 'body', 'author_role', 'author_avatar',
        'reading_minutes', 'image_url', 'image_alt', 'link_url', 'fact_blocks',
        'moderation_status', 'moderated_at', 'moderated_by', 'published_at',
        'order', 'status', 'is_hidden', 'created_at', 'updated_at',
    ];

    protected array $searchColumns = ['sender_name', 'sender_email', 'title', 'body', 'summary', 'sender_city', 'author_role', 'category'];

    protected array $filterColumns = ['moderation_status', 'status', 'category', 'subcategory'];

    protected array $order = ['created_at' => 'desc', 'id' => 'desc'];

    protected function syncMemberArticlesToLetters(): void
    {
        $memberArticles = Article::where('is_by_member', true)->get();
        if ($memberArticles->isEmpty()) {
            return;
        }

        $existingSlugs = Letter::whereIn('slug', $memberArticles->pluck('slug')->filter()->all())
            ->pluck('slug')
            ->all();
        $existingLookup = array_flip($existingSlugs);

        foreach ($memberArticles as $art) {
            $slug = $art->slug ?: Str::slug((string) $art->title);
            if (! $slug) {
                $slug = 'artikel-member-' . $art->id;
            }
            if (isset($existingLookup[$slug])) {
                continue;
            }

            $user = $art->user_id ? \App\Models\User::find($art->user_id) : null;
            $modStatus = $art->status === 'terbit'
                ? 'disetujui'
                : ($art->status === 'ditolak' ? 'ditolak' : 'pending');

            try {
                Letter::create([
                    'user_id' => $art->user_id,
                    'sender_name' => Str::limit((string) ($art->author_name ?: ($user?->name ?? 'Member ISF')), 150, ''),
                    'sender_email' => Str::limit((string) ($user?->email ?: 'member@indonesiastrategyforum.org'), 150, ''),
                    'title' => Str::limit((string) $art->title, 300, ''),
                    'slug' => $slug,
                    'category' => $art->category ?: 'opini',
                    'subcategory' => $art->subcategory,
                    'summary' => $art->summary,
                    'body' => $art->body ?: ($art->summary ?: ''),
                    'author_role' => $art->author_role,
                    'author_avatar' => $art->author_avatar ? Str::limit((string) $art->author_avatar, 500, '') : null,
                    'reading_minutes' => $art->reading_minutes ?: 5,
                    'image_url' => $art->image_url ? Str::limit((string) $art->image_url, 500, '') : null,
                    'image_alt' => $art->image_alt ? Str::limit((string) $art->image_alt, 255, '') : null,
                    'link_url' => $art->link_url ? Str::limit((string) $art->link_url, 500, '') : null,
                    'fact_blocks' => $art->fact_blocks,
                    'moderation_status' => $modStatus,
                    'published_at' => $art->status === 'terbit' ? ($art->published_at ?? $art->created_at ?? now()) : null,
                    'status' => $art->status === 'terbit' ? 'terbit' : 'draft',
                    'is_hidden' => (bool) ($art->is_hidden ?? false),
                ]);
                $existingLookup[$slug] = true;
            } catch (\Throwable $e) {
                Log::warning('Gagal sinkron artikel member ke isf_letters: ' . $e->getMessage());
            }
        }
    }

    public function index(Request $request): JsonResponse
    {
        $this->syncMemberArticlesToLetters();

        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:50'],
            'moderation_status' => ['nullable', 'string', 'max:50'],
            'category' => ['nullable', 'string', 'max:50'],
            'subcategory' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);

        $query = Letter::query()->select($this->listColumns);

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%' . addcslashes($keyword, '\\%_') . '%';
            $query->where(function ($q) use ($like) {
                foreach ($this->searchColumns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        // Support filtering by moderation_status (or status param passed by UI as pending/disetujui/ditolak)
        $statusParam = $request->query('moderation_status') ?: $request->query('status');
        if ($statusParam !== null && $statusParam !== '') {
            if (in_array($statusParam, ['pending', 'disetujui', 'ditolak'], true)) {
                $query->where('moderation_status', $statusParam);
            } elseif (in_array($statusParam, ['terbit', 'draft', 'draf'], true)) {
                $query->where('status', $statusParam === 'draf' ? 'draft' : $statusParam);
            }
        }

        if ($cat = $request->query('category')) {
            $query->where('category', $cat);
        }

        if ($sub = trim((string) $request->query('subcategory', ''))) {
            $query->whereIn('subcategory', IsfOptions::expandSubcategoryFilterCandidates($sub));
        }

        foreach ($this->order as $column => $direction) {
            $query->orderBy($column, $direction);
        }

        $perPage = (int) $request->query('per_page', 50);
        $paginated = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function show(Letter $suratPembaca): JsonResponse
    {
        return $this->showModel($suratPembaca);
    }

    public function update(LetterModerationRequest $request, Letter $suratPembaca): JsonResponse
    {
        $validated = $request->validated();
        $newStatus = $validated['moderation_status'] ?? $suratPembaca->moderation_status;

        if ($suratPembaca->moderation_status === 'ditolak' && $newStatus !== 'ditolak') {
            return response()->json([
                'success' => false,
                'message' => 'Artikel yang sudah ditolak tidak dapat disetujui atau diubah statusnya lagi.',
            ], 422);
        }

        if ($newStatus === 'disetujui') {
            $user = $request->user();
            if (! $user || (! $user->hasRole('admin') && ! $user->hasRole('super-admin'))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hanya pengguna dengan role Admin atau Super Admin yang berwenang menyetujui artikel member.',
                ], 403);
            }
        }

        $payload = [
            ...$validated,
            'moderated_at' => now(),
            'moderated_by' => $request->user()?->id,
        ];

        if ($newStatus === 'disetujui' && empty($suratPembaca->published_at)) {
            $payload['published_at'] = now();
        }

        if ($newStatus === 'ditolak') {
            // Hapus dari isf_articles jika sebelumnya ada
            Article::where(function ($q) use ($suratPembaca) {
                if ($suratPembaca->slug) {
                    $q->where('slug', $suratPembaca->slug);
                }
                $q->orWhere('title', $suratPembaca->title);
            })->where('is_by_member', true)->delete();
            IsfCacheService::clearBeranda();

            $reason = $payload['moderation_notes'] ?? $suratPembaca->moderation_notes;
            if ($suratPembaca->sender_email && $reason) {
                try {
                    Mail::to($suratPembaca->sender_email)->send(new ArticleRejectionMail($suratPembaca, (string) $reason));
                } catch (\Throwable $e) {
                    Log::warning('Gagal kirim email penolakan: '.$e->getMessage());
                }
            }
        }

        return $this->updateModel($suratPembaca, $payload);
    }

    public function destroy(Letter $suratPembaca): Response
    {
        if ($suratPembaca->slug) {
            Article::where('slug', $suratPembaca->slug)->where('is_by_member', true)->delete();
        }

        return $this->destroyModel($suratPembaca);
    }

    public function batch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'string', 'in:delete,move_category'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:isf_letters,id'],
            'category' => ['required_if:action,move_category', 'nullable', 'string', 'max:100'],
            'subcategory' => ['nullable', 'string', 'max:100'],
        ]);

        $items = Letter::query()->whereIn('id', $validated['ids'])->get();
        if ($items->isEmpty()) {
            return response()->json(['message' => 'Tidak ada artikel by member yang dipilih.'], 422);
        }

        if ($validated['action'] === 'delete') {
            foreach ($items as $letter) {
                if ($letter->slug) {
                    Article::where('slug', $letter->slug)->where('is_by_member', true)->delete();
                }
                $letter->delete();
            }
            IsfCacheService::clearAll();

            return response()->json([
                'message' => "{$items->count()} artikel by member berhasil dihapus.",
                'affected' => $items->count(),
            ]);
        }

        $newCategory = strtolower(trim((string) $validated['category']));
        $newSubcategory = isset($validated['subcategory']) && trim((string) $validated['subcategory']) !== ''
            ? strtolower(trim((string) $validated['subcategory']))
            : null;

        foreach ($items as $letter) {
            $letter->update([
                'category' => $newCategory,
                'subcategory' => $newSubcategory,
            ]);
            if ($letter->slug) {
                Article::query()
                    ->where('slug', $letter->slug)
                    ->where('is_by_member', true)
                    ->update([
                        'category' => $newCategory,
                        'subcategory' => $newSubcategory,
                    ]);
            }
        }

        IsfCacheService::clearAll();

        return response()->json([
            'message' => "Kategori untuk {$items->count()} artikel by member berhasil diperbarui.",
            'affected' => $items->count(),
        ]);
    }

    public function approve(Request $request, Letter $suratPembaca): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! $user->hasRole('admin') && ! $user->hasRole('super-admin'))) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya pengguna dengan role Admin atau Super Admin yang berwenang menyetujui artikel member.',
            ], 403);
        }

        if ($suratPembaca->moderation_status === 'ditolak') {
            return response()->json([
                'success' => false,
                'message' => 'Artikel yang sudah ditolak tidak dapat disetujui lagi.',
            ], 422);
        }

        $publishedAt = $suratPembaca->published_at ?? now();

        $suratPembaca->update([
            'moderation_status' => 'disetujui',
            'moderation_notes' => $request->input('notes') ?? $request->input('catatan_redaksi') ?? $suratPembaca->moderation_notes,
            'moderated_at' => now(),
            'moderated_by' => $user->id,
            'published_at' => $publishedAt,
        ]);

        // Masukkan ke tabel artikel (isf_articles) dan ke landing page dengan kategorinya
        $slug = $suratPembaca->slug ?: Str::slug($suratPembaca->title);
        if (! $slug) {
            $slug = 'artikel-member-'.$suratPembaca->id;
        }

        $existingArticle = Article::where('slug', $slug)->first();
        if ($existingArticle && ! $existingArticle->is_by_member && $existingArticle->id !== $suratPembaca->id) {
            $slug = $slug.'-member-'.$suratPembaca->id;
        }

        $category = $suratPembaca->category ?: 'opini';
        $subcategory = $suratPembaca->subcategory ?: 'politik';

        Article::updateOrCreate(
            ['slug' => $slug],
            [
                'user_id' => $suratPembaca->user_id,
                'title' => $suratPembaca->title,
                'category' => $category,
                'subcategory' => $subcategory,
                'published_at' => $publishedAt,
                'summary' => $suratPembaca->summary ?: Str::limit(strip_tags($suratPembaca->body), 200),
                'body' => $suratPembaca->body,
                'author_name' => $suratPembaca->author_name ?: $suratPembaca->sender_name,
                'author_role' => $suratPembaca->author_role,
                'author_avatar' => $suratPembaca->author_avatar,
                'reading_minutes' => $suratPembaca->reading_minutes ?: 5,
                'image_url' => $suratPembaca->image_url,
                'image_alt' => $suratPembaca->image_alt,
                'link_url' => $suratPembaca->link_url ?: ('/artikel/' . $category . '/' . $slug),
                'fact_blocks' => $suratPembaca->fact_blocks,
                'status' => 'terbit',
                'is_by_member' => true,
                'is_hidden' => (bool) $suratPembaca->is_hidden,
            ]
        );

        IsfCacheService::clearBeranda();

        // Kirim push notifikasi langsung ke member pembuat naskah & siarkan ke pembaca
        try {
            $pushService = app(\App\Services\IsfPushNotificationService::class);
            $articleUrl = url($suratPembaca->link_url ?: ('/artikel/' . $category . '/' . $slug));

            if ($suratPembaca->user_id) {
                $author = \App\Models\User::find($suratPembaca->user_id);
                if ($author) {
                    $pushService->sendToUser(
                        $author,
                        'Naskah Anda Telah Disetujui!',
                        'Naskah "' . $suratPembaca->title . '" telah disetujui dewan redaksi dan terbit di Indonesia Strategy Forum.',
                        $articleUrl
                    );
                }
            }

            $pushService->broadcast(
                'Warta Baru: ' . $suratPembaca->title,
                $suratPembaca->summary ?: 'Analisis artikel terbaru telah terbit di Indonesia Strategy Forum.',
                $articleUrl
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal kirim notifikasi persetujuan artikel member: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Artikel by member berhasil disetujui untuk tayang.',
            'data' => $suratPembaca->fresh(),
        ]);
    }

    public function reject(Request $request, Letter $suratPembaca): JsonResponse
    {
        $reason = $request->input('notes') ?? $request->input('reason') ?? $request->input('catatan_redaksi') ?? $suratPembaca->moderation_notes;

        $suratPembaca->update([
            'moderation_status' => 'ditolak',
            'status' => 'draft',
            'moderation_notes' => $reason,
            'moderated_at' => now(),
            'moderated_by' => $request->user()?->id,
        ]);

        // Tandai status 'ditolak' di isf_articles agar muncul di menu artikel semua role
        $slug = $suratPembaca->slug ?: Str::slug($suratPembaca->title);
        if (! $slug) {
            $slug = 'artikel-member-'.$suratPembaca->id;
        }
        $category = $suratPembaca->category ?: 'opini';
        $subcategory = $suratPembaca->subcategory ?: 'politik';

        $existingArt = Article::where(function ($q) use ($suratPembaca) {
            if ($suratPembaca->slug) {
                $q->where('slug', $suratPembaca->slug);
            }
            $q->orWhere('title', $suratPembaca->title);
        })->where('is_by_member', true)->first();

        if ($existingArt) {
            $existingArt->update([
                'status' => 'ditolak',
                'is_hero' => false,
                'show_in_terkini' => false,
                'show_in_running_text' => false,
                'show_in_top_rank' => false,
            ]);
        } else {
            Article::create([
                'user_id' => $suratPembaca->user_id,
                'slug' => $slug,
                'title' => $suratPembaca->title,
                'category' => $category,
                'subcategory' => $subcategory,
                'published_at' => $suratPembaca->published_at ?? now(),
                'summary' => $suratPembaca->summary ?: Str::limit(strip_tags($suratPembaca->body), 200),
                'body' => $suratPembaca->body,
                'author_name' => $suratPembaca->author_name ?: $suratPembaca->sender_name,
                'author_role' => $suratPembaca->author_role,
                'author_avatar' => $suratPembaca->author_avatar,
                'reading_minutes' => $suratPembaca->reading_minutes ?: 5,
                'image_url' => $suratPembaca->image_url,
                'image_alt' => $suratPembaca->image_alt,
                'link_url' => $suratPembaca->link_url ?: ('/artikel/' . $category . '/' . $slug),
                'fact_blocks' => $suratPembaca->fact_blocks,
                'status' => 'ditolak',
                'is_by_member' => true,
            ]);
        }

        IsfCacheService::clearBeranda();

        // Kirim email penolakan dengan alasan evaluasi redaksi
        if ($suratPembaca->sender_email) {
            try {
                Mail::to($suratPembaca->sender_email)->send(new ArticleRejectionMail($suratPembaca, (string) $reason));
            } catch (\Throwable $e) {
                Log::warning('Gagal kirim email penolakan artikel ke '.$suratPembaca->sender_email.': '.$e->getMessage());
            }
        }

        // Kirim push notification ke member pemilik naskah
        if ($suratPembaca->user_id) {
            try {
                $author = \App\Models\User::find($suratPembaca->user_id);
                if ($author) {
                    app(\App\Services\IsfPushNotificationService::class)->sendToUser(
                        $author,
                        'Pembaruan Status Naskah',
                        'Naskah "' . $suratPembaca->title . '" belum dapat disetujui: ' . ($reason ?: 'Periksa catatan redaksi.'),
                        url('/cms/artikel')
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal kirim push notifikasi penolakan artikel member: ' . $e->getMessage());
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Artikel by member ditolak dan catatan evaluasi telah dikirimkan ke email penulis.',
            'data' => $suratPembaca->fresh(),
        ]);
    }

    /**
     * Toggle sembunyikan / tampilkan artikel by member di landing page (khusus role super-admin).
     */
    public function toggleHide(Request $request, Letter $suratPembaca): JsonResponse
    {
        if (! $request->user()?->hasRole('super-admin')) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Super Admin yang berwenang menyembunyikan atau menampilkan artikel member.',
            ], 403);
        }

        if ($suratPembaca->moderation_status !== 'disetujui') {
            return response()->json([
                'success' => false,
                'message' => 'Toggle Hide hanya dapat digunakan pada artikel member yang sudah disetujui.',
            ], 422);
        }

        $newHidden = ! (bool) $suratPembaca->is_hidden;
        $suratPembaca->update(['is_hidden' => $newHidden]);

        $articleUpdates = ['is_hidden' => $newHidden];
        if ($newHidden) {
            $articleUpdates = array_merge($articleUpdates, [
                'is_hero' => false,
                'hero_order' => null,
                'show_in_running_text' => false,
                'running_text_order' => null,
                'show_in_top_rank' => false,
                'top_rank_order' => null,
            ]);
        }

        Article::query()
            ->where('is_by_member', true)
            ->where(function ($q) use ($suratPembaca) {
                if ($suratPembaca->slug) {
                    $q->where('slug', $suratPembaca->slug);
                }
                if ($suratPembaca->title) {
                    $q->orWhere('title', $suratPembaca->title);
                }
            })
            ->update($articleUpdates);

        if ($newHidden) {
            Article::resequencePrioritySlots();
        }

        IsfCacheService::clearAll();

        return response()->json([
            'success' => true,
            'message' => $newHidden
                ? 'Artikel member disembunyikan dari halaman publik.'
                : 'Artikel member ditampilkan kembali di halaman publik.',
            'data' => $suratPembaca->fresh(),
        ]);
    }
}
