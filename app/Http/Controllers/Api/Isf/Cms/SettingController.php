<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Isf\SettingRequest;
use App\Models\Isf\Article;
use App\Models\Isf\Category;
use App\Models\Isf\Setting;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * CMS API — Pengaturan Halaman (feature: pengaturan_halaman).
 * Page-level copy: Beranda top bar + "Pekan Ini" period, sample member profile.
 */
class SettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->current()]);
    }

    public function update(SettingRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $beranda = $validated['beranda'];

        if (!empty($beranda['topBars'])) {
            $firstActive = collect($beranda['topBars'])->first(fn ($item) => ($item['status'] ?? 'terbit') === 'terbit')
                ?? ($beranda['topBars'][0] ?? null);

            if ($firstActive) {
                $beranda['topBar'] = [
                    'badge' => $firstActive['badge'] ?? 'Sorotan',
                    'announcement' => $firstActive['announcement'] ?? '',
                    'info' => $firstActive['info'] ?? '',
                ];
            }
        }

        $existingBeranda = Setting::get('beranda', []);
        $beranda['mediaSorotan'] = $beranda['mediaSorotan'] ?? ($existingBeranda['mediaSorotan'] ?? []);
        $beranda['hotNews'] = $beranda['hotNews'] ?? ($existingBeranda['hotNews'] ?? []);

        Setting::put('beranda', $beranda);
        if (!empty($validated['anggota'])) {
            Setting::put('anggota', $validated['anggota']);
        }

        return response()->json(['data' => $this->current()]);
    }

    public function getRunningText(\Illuminate\Http\Request $request): JsonResponse
    {
        $current = $this->current();
        $items = $current['beranda']['topBars'] ?? [];

        $q = trim((string) $request->input('q', ''));
        $status = (string) $request->input('status', '');

        if ($q !== '') {
            $items = array_values(array_filter($items, function ($it) use ($q) {
                return str_contains(strtolower($it['announcement'] ?? ''), strtolower($q))
                    || str_contains(strtolower($it['badge'] ?? ''), strtolower($q))
                    || str_contains(strtolower($it['info'] ?? ''), strtolower($q));
            }));
        }

        if ($status !== '') {
            $items = array_values(array_filter($items, function ($it) use ($status) {
                return ($it['status'] ?? 'terbit') === $status;
            }));
        }

        $latestCount = count(array_filter($current['beranda']['mediaSorotan'] ?? [], fn ($it) => ! empty($it['show_in_latest'])));
        $popularCount = count(array_filter($current['beranda']['mediaSorotan'] ?? [], fn ($it) => ! empty($it['is_popular'])));

        return response()->json([
            'data' => $items,
            'total' => count($items),
            'latest_count' => $latestCount,
            'popular_count' => $popularCount,
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => 50,
        ]);
    }

    public function showRunningText(int $id): JsonResponse
    {
        $current = $this->current();
        $items = $current['beranda']['topBars'] ?? [];
        $item = collect($items)->first(fn ($it) => (int) ($it['id'] ?? 0) === $id);

        if (!$item) {
            abort(404, 'Running text tidak ditemukan.');
        }

        return response()->json(['data' => $item]);
    }

    public function createRunningText(\Illuminate\Http\Request $request): JsonResponse
    {
        $validated = $request->validate([
            'announcement' => 'required|string|max:500',
            'badge' => 'nullable|string|max:50',
            'info' => 'nullable|string|max:100',
            'url' => 'nullable|string|max:500',
            'status' => 'nullable|string|in:terbit,draf',
            'summary' => 'nullable|string',
            'content' => 'nullable|string',
            'author' => 'nullable|string|max:255',
            'is_popular' => 'nullable|boolean',
        ]);

        $beranda = Setting::get('beranda', []);
        $topBars = $beranda['topBars'] ?? ($this->current()['beranda']['topBars'] ?? []);

        $nextId = (int) (collect($topBars)->max('id') ?? 0) + 1;
        $newItem = [
            'id' => $nextId,
            'badge' => $validated['badge'] ?: 'Sorotan',
            'announcement' => $validated['announcement'],
            'info' => $validated['info'] ?: 'Edisi Pekan Ini',
            'url' => $validated['url'] ?? ($request->input('url') ?? null),
            'status' => $validated['status'] ?: 'terbit',
        ];

        $topBars[] = $newItem;
        $beranda['topBars'] = $topBars;
        $this->syncFirstActiveTopBar($beranda, $topBars);
        Setting::put('beranda', $beranda);

        return response()->json(['data' => $newItem], 201);
    }

    public function updateRunningTextItem(\Illuminate\Http\Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'announcement' => 'required|string|max:500',
            'badge' => 'nullable|string|max:50',
            'info' => 'nullable|string|max:100',
            'url' => 'nullable|string|max:500',
            'status' => 'nullable|string|in:terbit,draf',
            'summary' => 'nullable|string',
            'content' => 'nullable|string',
            'author' => 'nullable|string|max:255',
            'is_popular' => 'nullable|boolean',
        ]);

        $beranda = Setting::get('beranda', []);
        $topBars = $beranda['topBars'] ?? ($this->current()['beranda']['topBars'] ?? []);

        $index = collect($topBars)->search(fn ($it) => (int) ($it['id'] ?? 0) === $id);
        if ($index === false) {
            abort(404, 'Running text tidak ditemukan.');
        }

        $topBars[$index] = array_merge($topBars[$index], [
            'badge' => $validated['badge'] ?: 'Sorotan',
            'announcement' => $validated['announcement'],
            'info' => $validated['info'] ?: 'Edisi Pekan Ini',
            'url' => $validated['url'] ?? ($request->input('url') ?? ($topBars[$index]['url'] ?? null)),
            'status' => $validated['status'] ?: 'terbit',
        ]);

        $beranda['topBars'] = array_values($topBars);
        $this->syncFirstActiveTopBar($beranda, $beranda['topBars']);
        Setting::put('beranda', $beranda);

        return response()->json(['data' => $topBars[$index]]);
    }

    public function deleteRunningTextItem(int $id): JsonResponse
    {
        $beranda = Setting::get('beranda', []);
        $topBars = $beranda['topBars'] ?? ($this->current()['beranda']['topBars'] ?? []);

        $topBars = array_values(array_filter($topBars, fn ($it) => (int) ($it['id'] ?? 0) !== $id));
        $beranda['topBars'] = $topBars;
        $this->syncFirstActiveTopBar($beranda, $topBars);
        Setting::put('beranda', $beranda);

        return response()->json(['message' => 'Running text berhasil dihapus.']);
    }

    public function updateRunningText(\Illuminate\Http\Request $request): JsonResponse
    {
        $items = $request->input('items', []);
        $beranda = Setting::get('beranda', []);
        $beranda['topBars'] = $items;
        $this->syncFirstActiveTopBar($beranda, $items);
        Setting::put('beranda', $beranda);
        return response()->json(['data' => $beranda['topBars']]);
    }

    public function getMediaSorotan(\Illuminate\Http\Request $request): JsonResponse
    {
        $current = $this->current();
        $items = $current['beranda']['mediaSorotan'] ?? [];

        $q = trim((string) $request->input('q', ''));
        $status = (string) $request->input('status', '');
        $platform = strtolower(trim((string) $request->input('platform', '')));

        if ($q !== '') {
            $items = array_values(array_filter($items, function ($it) use ($q) {
                return str_contains(strtolower($it['title'] ?? ''), strtolower($q))
                    || str_contains(strtolower($it['category'] ?? ''), strtolower($q))
                    || str_contains(strtolower($it['mediaUrl'] ?? ''), strtolower($q));
            }));
        }

        if ($status !== '') {
            $items = array_values(array_filter($items, function ($it) use ($status) {
                return ($it['status'] ?? 'terbit') === $status;
            }));
        }

        if ($platform !== '') {
            $items = array_values(array_filter($items, function ($it) use ($platform) {
                return strtolower(trim((string) ($it['category'] ?? ''))) === $platform;
            }));
        }

        $sort = strtolower(trim((string) $request->input('sort', 'published_desc')));
        usort($items, function ($a, $b) use ($sort) {
            $popA = ! empty($a['is_popular']);
            $popB = ! empty($b['is_popular']);
            if ($popA !== $popB) {
                return $popA ? -1 : 1;
            }
            if ($popA && $popB) {
                $ordA = (int) ($a['popular_order'] ?? 999);
                $ordB = (int) ($b['popular_order'] ?? 999);
                if ($ordA !== $ordB) {
                    return $ordA <=> $ordB;
                }
            }
            $pubA = strtotime($a['publishedAt'] ?? ($a['published_at'] ?? '1970-01-01'));
            $pubB = strtotime($b['publishedAt'] ?? ($b['published_at'] ?? '1970-01-01'));
            if ($pubA !== $pubB) {
                return $sort === 'published_asc' ? ($pubA <=> $pubB) : ($pubB <=> $pubA);
            }
            $timeA = strtotime($a['created_at'] ?? ($a['createdAt'] ?? '1970-01-01'));
            $timeB = strtotime($b['created_at'] ?? ($b['createdAt'] ?? '1970-01-01'));
            if ($timeA !== $timeB) {
                return $sort === 'published_asc' ? ($timeA <=> $timeB) : ($timeB <=> $timeA);
            }
            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });

        $items = array_map(function ($it) {
            $pub = $it['publishedAt'] ?? ($it['published_at'] ?? date('Y-m-d'));
            $it['publishedAt'] = $pub;
            $it['published_at'] = $pub;
            $it['to'] = '/media/' . ($it['id'] ?? 1);
            return $it;
        }, $items);

        $latestCount = count(array_filter($current['beranda']['mediaSorotan'] ?? [], fn ($it) => ! empty($it['show_in_latest'])));
        $popularCount = count(array_filter($current['beranda']['mediaSorotan'] ?? [], fn ($it) => ! empty($it['is_popular'])));

        return response()->json([
            'data' => $items,
            'total' => count($items),
            'latest_count' => $latestCount,
            'popular_count' => $popularCount,
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => 50,
        ]);
    }

    public function showMediaSorotan(int $id): JsonResponse
    {
        $current = $this->current();
        $items = $current['beranda']['mediaSorotan'] ?? [];
        $item = collect($items)->first(fn ($it) => (int) ($it['id'] ?? 0) === $id);

        if (!$item) {
            abort(404, 'Media sorotan tidak ditemukan.');
        }

        $item['to'] = '/media/' . ($item['id'] ?? $id);

        return response()->json(['data' => $item]);
    }

    public function createMediaSorotan(\Illuminate\Http\Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'imageUrl' => 'required|string|max:500',
            'mediaUrl' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:50',
            'publishedAt' => 'nullable|string|max:50',
            'order' => 'nullable|integer',
            'status' => 'nullable|string|in:terbit,draf',
            'summary' => 'nullable|string',
            'content' => 'nullable|string',
            'author' => 'nullable|string|max:255',
            'is_popular' => 'nullable|boolean',
            'show_in_latest' => 'nullable|boolean',
            // Tampilan section Multimedia & Video Beranda (kosong = nilai bawaan lama).
            'duration' => ['nullable', 'string', 'max:8', 'regex:/^\d{1,2}:[0-5]\d(:[0-5]\d)?$/'],
            'label' => 'nullable|string|max:40',
        ], [
            'duration.regex' => 'Format durasi mm:ss atau jj:mm:ss, contoh 18:45.',
            'imageUrl.required' => 'Thumbnail gambar wajib diisi.',
        ]);

        $beranda = Setting::get('beranda', []);
        $mediaSorotan = $beranda['mediaSorotan'] ?? ($this->current()['beranda']['mediaSorotan'] ?? []);

        $nextId = (int) (collect($mediaSorotan)->max('id') ?? 0) + 1;
        $maxOrder = (int) (collect($mediaSorotan)->max('order') ?? 0);
        $order = isset($validated['order']) && $validated['order'] !== null && $validated['order'] !== ''
            ? (int) $validated['order']
            : ($maxOrder + 1);

        $newItem = [
            'id' => $nextId,
            'title' => $validated['title'],
            'imageUrl' => $validated['imageUrl'] ?? '',
            'mediaUrl' => $validated['mediaUrl'] ?? '',
            'category' => $validated['category'] ?: 'YouTube',
            'publishedAt' => $validated['publishedAt'] ?: date('Y-m-d'),
            'order' => $order,
            'status' => $validated['status'] ?: 'terbit',
            'summary' => $validated['summary'] ?? '',
            'content' => $validated['content'] ?? '',
            'author' => $validated['author'] ?? 'Tim Redaksi ISF',
            'is_popular' => (bool) ($validated['is_popular'] ?? false),
            'show_in_latest' => (bool) ($validated['show_in_latest'] ?? false),
            'duration' => $validated['duration'] ?? '',
            'label' => $validated['label'] ?? '',
            'created_at' => now()->toIso8601String(),
            'to' => '/media/' . $nextId,
        ];

        $mediaSorotan[] = $newItem;
        usort($mediaSorotan, fn ($a, $b) => ((int) ($a['order'] ?? 0)) <=> ((int) ($b['order'] ?? 0)));
        $beranda['mediaSorotan'] = $mediaSorotan;
        Setting::put('beranda', $beranda);

        return response()->json(['data' => $newItem], 201);
    }

    public function updateMediaSorotanItem(\Illuminate\Http\Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'imageUrl' => 'required|string|max:500',
            'mediaUrl' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:50',
            'publishedAt' => 'nullable|string|max:50',
            'order' => 'nullable|integer',
            'status' => 'nullable|string|in:terbit,draf',
            'summary' => 'nullable|string',
            'content' => 'nullable|string',
            'author' => 'nullable|string|max:255',
            'is_popular' => 'nullable|boolean',
            'show_in_latest' => 'nullable|boolean',
            // Tampilan section Multimedia & Video Beranda (kosong = nilai bawaan lama).
            'duration' => ['nullable', 'string', 'max:8', 'regex:/^\d{1,2}:[0-5]\d(:[0-5]\d)?$/'],
            'label' => 'nullable|string|max:40',
        ], [
            'duration.regex' => 'Format durasi mm:ss atau jj:mm:ss, contoh 18:45.',
            'imageUrl.required' => 'Thumbnail gambar wajib diisi.',
        ]);

        $beranda = Setting::get('beranda', []);
        $mediaSorotan = $beranda['mediaSorotan'] ?? ($this->current()['beranda']['mediaSorotan'] ?? []);

        $index = collect($mediaSorotan)->search(fn ($it) => (int) ($it['id'] ?? 0) === $id);
        if ($index === false) {
            abort(404, 'Media sorotan tidak ditemukan.');
        }

        $mediaSorotan[$index] = array_merge($mediaSorotan[$index], [
            'title' => $validated['title'],
            'imageUrl' => $validated['imageUrl'] ?? '',
            'mediaUrl' => $validated['mediaUrl'] ?? '',
            'category' => $validated['category'] ?: 'YouTube',
            'publishedAt' => $validated['publishedAt'] ?: date('Y-m-d'),
            'order' => (int) ($validated['order'] ?? ($mediaSorotan[$index]['order'] ?? 1)),
            'status' => $validated['status'] ?: 'terbit',
            'summary' => $validated['summary'] ?? ($mediaSorotan[$index]['summary'] ?? ''),
            'content' => $validated['content'] ?? ($mediaSorotan[$index]['content'] ?? ''),
            'author' => $validated['author'] ?? ($mediaSorotan[$index]['author'] ?? 'Tim Redaksi ISF'),
            'is_popular' => isset($validated['is_popular']) ? (bool) $validated['is_popular'] : ($mediaSorotan[$index]['is_popular'] ?? false),
            'show_in_latest' => isset($validated['show_in_latest']) ? (bool) $validated['show_in_latest'] : ($mediaSorotan[$index]['show_in_latest'] ?? false),
            // Field tidak dikirim → nilai lama dipertahankan; dikirim kosong → dikosongkan.
            'duration' => $request->has('duration') ? ($validated['duration'] ?? '') : ($mediaSorotan[$index]['duration'] ?? ''),
            'label' => $request->has('label') ? ($validated['label'] ?? '') : ($mediaSorotan[$index]['label'] ?? ''),
            'to' => '/media/' . $id,
        ]);

        usort($mediaSorotan, fn ($a, $b) => ((int) ($a['order'] ?? 0)) <=> ((int) ($b['order'] ?? 0)));
        $beranda['mediaSorotan'] = array_values($mediaSorotan);
        Setting::put('beranda', $beranda);

        return response()->json(['data' => $mediaSorotan[$index]]);
    }

    public function toggleMediaSorotanLatest(\Illuminate\Http\Request $request, int $id): JsonResponse
    {
        $beranda = Setting::get('beranda', []);
        $mediaSorotan = $beranda['mediaSorotan'] ?? ($this->current()['beranda']['mediaSorotan'] ?? []);

        $index = collect($mediaSorotan)->search(fn ($it) => (int) ($it['id'] ?? 0) === $id);
        if ($index === false) {
            abort(404, 'Media sorotan tidak ditemukan.');
        }

        $action = $request->input('action');
        $requestedOrder = $request->input('order');
        $currentItem = $mediaSorotan[$index];
        $wasActive = (bool) ($currentItem['show_in_latest'] ?? false);

        if ($action === 'off' || ($wasActive && $requestedOrder === null && $action === null)) {
            $mediaSorotan[$index]['show_in_latest'] = false;
            $mediaSorotan[$index]['latest_order'] = null;
            $next = false;
        } else {
            if (($currentItem['status'] ?? 'terbit') !== 'terbit') {
                return response()->json([
                    'success' => false,
                    'message' => 'Media sorotan berstatus draf tidak dapat ditampilkan di Tab Latest Beranda.',
                ], 422);
            }

            if (!$wasActive) {
                $selectedCount = count(array_filter($mediaSorotan, fn ($it) => ! empty($it['show_in_latest'])));
                if ($selectedCount >= 10) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Maksimal 10 media sorotan untuk Tab Latest Beranda agar tata letak tetap seimbang.',
                    ], 422);
                }
            }

            $activeOthers = [];
            foreach ($mediaSorotan as $i => $it) {
                if ($i !== $index && ! empty($it['show_in_latest'])) {
                    $activeOthers[] = [
                        'idx' => $i,
                        'order' => (int) ($it['latest_order'] ?? $it['order'] ?? 999),
                    ];
                }
            }
            usort($activeOthers, fn ($a, $b) => $a['order'] <=> $b['order']);

            $maxSlot = min(10, count($activeOthers) + 1);
            $targetSlot = $requestedOrder !== null
                ? max(1, min($maxSlot, (int) $requestedOrder))
                : ($wasActive ? (int) ($currentItem['latest_order'] ?? $maxSlot) : $maxSlot);

            $pos = 1;
            $inserted = false;
            foreach ($activeOthers as $other) {
                if ($pos === $targetSlot) {
                    $mediaSorotan[$index]['show_in_latest'] = true;
                    $mediaSorotan[$index]['latest_order'] = $pos;
                    $inserted = true;
                    $pos++;
                }
                $mediaSorotan[$other['idx']]['latest_order'] = $pos;
                $pos++;
            }
            if (!$inserted) {
                $mediaSorotan[$index]['show_in_latest'] = true;
                $mediaSorotan[$index]['latest_order'] = $pos;
            }
            $next = true;
        }

        // Rapikan urutan 1..N agar konsisten setelah penonaktifan
        $remaining = [];
        foreach ($mediaSorotan as $i => $it) {
            if (! empty($it['show_in_latest'])) {
                $remaining[] = ['idx' => $i, 'order' => (int) ($it['latest_order'] ?? $it['order'] ?? 999)];
            } else {
                $mediaSorotan[$i]['latest_order'] = null;
            }
        }
        usort($remaining, fn ($a, $b) => $a['order'] <=> $b['order']);
        foreach ($remaining as $seq => $r) {
            $mediaSorotan[$r['idx']]['latest_order'] = $seq + 1;
        }

        $beranda['mediaSorotan'] = array_values($mediaSorotan);
        Setting::put('beranda', $beranda);

        $latestCount = count($remaining);

        return response()->json([
            'success' => true,
            'message' => $next
                ? 'Pilihan Tab Latest Beranda berhasil diperbarui.'
                : 'Media sorotan dilepas dari Tab Latest Beranda.',
            'data' => $mediaSorotan[$index],
            'latest_count' => $latestCount,
        ]);
    }

    public function toggleMediaSorotanPopular(\Illuminate\Http\Request $request, int $id): JsonResponse
    {
        $beranda = Setting::get('beranda', []);
        $mediaSorotan = $beranda['mediaSorotan'] ?? ($this->current()['beranda']['mediaSorotan'] ?? []);

        $index = collect($mediaSorotan)->search(fn ($it) => (int) ($it['id'] ?? 0) === $id);
        if ($index === false) {
            abort(404, 'Media sorotan tidak ditemukan.');
        }

        $action = $request->input('action');
        $requestedOrder = $request->input('order');
        $currentItem = $mediaSorotan[$index];
        $wasActive = (bool) ($currentItem['is_popular'] ?? false);

        if ($action === 'off' || ($wasActive && $requestedOrder === null && $action === null)) {
            $mediaSorotan[$index]['is_popular'] = false;
            $mediaSorotan[$index]['popular_order'] = null;
            $next = false;
        } else {
            if (($currentItem['status'] ?? 'terbit') !== 'terbit') {
                return response()->json([
                    'success' => false,
                    'message' => 'Media sorotan berstatus draf tidak dapat ditandai sebagai Populer.',
                ], 422);
            }

            if (!$wasActive) {
                $selectedCount = count(array_filter($mediaSorotan, fn ($it) => ! empty($it['is_popular'])));
                if ($selectedCount >= 2) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Maksimal 2 media sorotan untuk Tab Popular Beranda. Nonaktifkan salah satu terlebih dahulu.',
                    ], 422);
                }
            }

            $activeOthers = [];
            foreach ($mediaSorotan as $i => $it) {
                if ($i !== $index && ! empty($it['is_popular'])) {
                    $activeOthers[] = [
                        'idx' => $i,
                        'order' => (int) ($it['popular_order'] ?? $it['order'] ?? 999),
                    ];
                }
            }
            usort($activeOthers, fn ($a, $b) => $a['order'] <=> $b['order']);

            $maxSlot = min(2, count($activeOthers) + 1);
            $targetSlot = $requestedOrder !== null
                ? max(1, min($maxSlot, (int) $requestedOrder))
                : ($wasActive ? (int) ($currentItem['popular_order'] ?? $maxSlot) : $maxSlot);

            $pos = 1;
            $inserted = false;
            foreach ($activeOthers as $other) {
                if ($pos === $targetSlot) {
                    $mediaSorotan[$index]['is_popular'] = true;
                    $mediaSorotan[$index]['popular_order'] = $pos;
                    $inserted = true;
                    $pos++;
                }
                $mediaSorotan[$other['idx']]['popular_order'] = $pos;
                $pos++;
            }
            if (!$inserted) {
                $mediaSorotan[$index]['is_popular'] = true;
                $mediaSorotan[$index]['popular_order'] = $pos;
            }
            $next = true;
        }

        // Rapikan urutan 1..2 agar konsisten
        $remaining = [];
        foreach ($mediaSorotan as $i => $it) {
            if (! empty($it['is_popular'])) {
                $remaining[] = ['idx' => $i, 'order' => (int) ($it['popular_order'] ?? $it['order'] ?? 999)];
            } else {
                $mediaSorotan[$i]['popular_order'] = null;
            }
        }
        usort($remaining, fn ($a, $b) => $a['order'] <=> $b['order']);
        foreach ($remaining as $seq => $r) {
            $mediaSorotan[$r['idx']]['popular_order'] = $seq + 1;
        }

        $beranda['mediaSorotan'] = array_values($mediaSorotan);
        Setting::put('beranda', $beranda);

        $popularCount = count($remaining);

        return response()->json([
            'success' => true,
            'message' => $next
                ? 'Pilihan Tab Popular Beranda berhasil diperbarui.'
                : 'Media sorotan dilepas dari Tab Popular.',
            'data' => $mediaSorotan[$index],
            'popular_count' => $popularCount,
        ]);
    }

    public function deleteMediaSorotanItem(int $id): JsonResponse
    {
        $beranda = Setting::get('beranda', []);
        $mediaSorotan = $beranda['mediaSorotan'] ?? ($this->current()['beranda']['mediaSorotan'] ?? []);

        $mediaSorotan = array_values(array_filter($mediaSorotan, fn ($it) => (int) ($it['id'] ?? 0) !== $id));
        $beranda['mediaSorotan'] = $mediaSorotan;
        Setting::put('beranda', $beranda);

        return response()->json(['message' => 'Media sorotan berhasil dihapus.']);
    }

    public function updateMediaSorotan(\Illuminate\Http\Request $request): JsonResponse
    {
        $items = $request->input('items', []);
        if (is_array($items)) {
            usort($items, fn ($a, $b) => ((int) ($a['order'] ?? 0)) <=> ((int) ($b['order'] ?? 0)));
        }
        $beranda = Setting::get('beranda', []);
        $beranda['mediaSorotan'] = $items;
        Setting::put('beranda', $beranda);
        return response()->json(['data' => $beranda['mediaSorotan']]);
    }

    public function getHotNews(\Illuminate\Http\Request $request): JsonResponse
    {
        $current = $this->current();
        $items = $current['beranda']['hotNews'] ?? [];

        $categoryMap = [
            'hukum & regulasi' => 'Hukum',
            'kebijakan publik' => 'Kebijakan Publik',
            // RUU & Ekonomi digabung ke Hukum & Kebijakan (migration 2026_11_14_000003).
            'ekonomi & pasar' => 'Kebijakan Publik',
            'ruu' => 'Hukum',
            'kebijakan' => 'Kebijakan Publik',
            'ekonomi' => 'Kebijakan Publik',
            'politik & parlemen' => 'Politik',
            'kebijakan publik & fiskal' => 'Kebijakan Publik',
            'politik' => 'Politik',
            'hukum' => 'Hukum',
        ];

        $items = array_map(function ($it) use ($categoryMap) {
            $cat = $it['category'] ?? '';
            $key = strtolower(trim((string) $cat));
            if (isset($categoryMap[$key])) {
                $it['category'] = $categoryMap[$key];
            }
            return $it;
        }, $items);

        $q = trim((string) $request->input('q', ''));
        $status = (string) $request->input('status', '');

        if ($q !== '') {
            $items = array_values(array_filter($items, function ($it) use ($q) {
                return str_contains(strtolower($it['title'] ?? ''), strtolower($q))
                    || str_contains(strtolower($it['category'] ?? ''), strtolower($q));
            }));
        }

        if ($status !== '') {
            $items = array_values(array_filter($items, function ($it) use ($status) {
                return ($it['status'] ?? 'terbit') === $status;
            }));
        }

        $latestCount = count(array_filter($current['beranda']['mediaSorotan'] ?? [], fn ($it) => ! empty($it['show_in_latest'])));
        $popularCount = count(array_filter($current['beranda']['mediaSorotan'] ?? [], fn ($it) => ! empty($it['is_popular'])));

        return response()->json([
            'data' => $items,
            'total' => count($items),
            'latest_count' => $latestCount,
            'popular_count' => $popularCount,
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => 50,
        ]);
    }

    public function showHotNews(int $id): JsonResponse
    {
        $current = $this->current();
        $items = $current['beranda']['hotNews'] ?? [];
        $item = collect($items)->first(fn ($it) => (int) ($it['id'] ?? 0) === $id);

        if (!$item) {
            abort(404, 'Hot news tidak ditemukan.');
        }

        return response()->json(['data' => $item]);
    }

    public function createHotNews(\Illuminate\Http\Request $request): JsonResponse
    {
        // Multi-select dari artikel terbit (Form Hot News baru)
        if ($request->has('article_ids')) {
            $validated = $request->validate([
                'article_ids' => 'required|array|min:1|max:50',
                'article_ids.*' => 'integer|exists:isf_articles,id',
                'status' => 'nullable|string|in:terbit,draf',
            ]);

            $categoriesBySlug = Category::query()->terbit()->pluck('name', 'slug')->all();
            $articles = Article::query()
                ->terbit()
                ->withPublicTags()
                ->whereIn('id', $validated['article_ids'])
                ->get()
                ->keyBy('id');

            $beranda = Setting::get('beranda', []);
            $hotNews = $beranda['hotNews'] ?? ($this->current()['beranda']['hotNews'] ?? []);
            $nextId = (int) (collect($hotNews)->max('id') ?? 0) + 1;
            $existingUrls = collect($hotNews)->pluck('to')->filter()->all();

            $created = [];
            foreach ($validated['article_ids'] as $artId) {
                $a = $articles->get((int) $artId);
                if (! $a) {
                    continue;
                }
                $targetUrl = $a->publicUrl();
                if (in_array($targetUrl, $existingUrls, true)) {
                    continue;
                }
                $catSlug = strtolower(trim((string) $a->category));
                $catLabel = $a->categoryKey()
                    ? \App\Support\IsfRubrik::label($a->categoryKey())
                    : ($categoriesBySlug[$catSlug] ?? ($a->category ? ucfirst($a->category) : 'Berita Utama'));
                $item = [
                    'id' => $nextId++,
                    'article_id' => $a->id,
                    'title' => $a->title,
                    'to' => $targetUrl,
                    'url' => $targetUrl,
                    'category' => $catLabel,
                    'tags' => $a->publicTagsPayload(),
                    'published_at' => $a->published_at ? $a->published_at->format('d M Y') : date('d M Y'),
                    'status' => $validated['status'] ?? 'terbit',
                ];
                $hotNews[] = $item;
                $existingUrls[] = $targetUrl;
                $created[] = $item;
            }

            $beranda['hotNews'] = array_values($hotNews);
            Setting::put('beranda', $beranda);
            IsfCacheService::clearBeranda();

            return response()->json([
                'message' => count($created) . ' Hot News berhasil ditambahkan.',
                'data' => $created,
            ], 201);
        }

        $validated = $request->validate([
            'article_id' => 'nullable|integer|exists:isf_articles,id',
            'title' => 'required|string|max:500',
            'to' => 'nullable|string|max:500',
            'url' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:100',
            'tags' => 'nullable|array',
            'published_at' => 'nullable|string|max:100',
            'status' => 'nullable|string|in:terbit,draf',
            'summary' => 'nullable|string',
            'content' => 'nullable|string',
            'author' => 'nullable|string|max:255',
            'is_popular' => 'nullable|boolean',
        ]);

        $beranda = Setting::get('beranda', []);
        $hotNews = $beranda['hotNews'] ?? ($this->current()['beranda']['hotNews'] ?? []);

        $nextId = (int) (collect($hotNews)->max('id') ?? 0) + 1;
        $target = $validated['to'] ?? ($validated['url'] ?? '/beranda');

        $newItem = [
            'id' => $nextId,
            'article_id' => $validated['article_id'] ?? null,
            'title' => $validated['title'],
            'to' => $target,
            'url' => $target,
            'category' => $validated['category'] ?: 'Berita Utama',
            'tags' => $validated['tags'] ?? [],
            'published_at' => $validated['published_at'] ?: date('d M Y'),
            'status' => $validated['status'] ?: 'terbit',
        ];

        $hotNews[] = $newItem;
        $beranda['hotNews'] = $hotNews;
        Setting::put('beranda', $beranda);
        IsfCacheService::clearBeranda();

        return response()->json(['data' => $newItem], 201);
    }

    public function updateHotNewsItem(\Illuminate\Http\Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'article_id' => 'nullable|integer|exists:isf_articles,id',
            'title' => 'required|string|max:500',
            'to' => 'nullable|string|max:500',
            'url' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:100',
            'tags' => 'nullable|array',
            'published_at' => 'nullable|string|max:100',
            'status' => 'nullable|string|in:terbit,draf',
            'summary' => 'nullable|string',
            'content' => 'nullable|string',
            'author' => 'nullable|string|max:255',
            'is_popular' => 'nullable|boolean',
        ]);

        $beranda = Setting::get('beranda', []);
        $hotNews = $beranda['hotNews'] ?? ($this->current()['beranda']['hotNews'] ?? []);

        $index = collect($hotNews)->search(fn ($it) => (int) ($it['id'] ?? 0) === $id);
        if ($index === false) {
            abort(404, 'Hot news tidak ditemukan.');
        }

        $target = $validated['to'] ?? ($validated['url'] ?? ($hotNews[$index]['to'] ?? '/beranda'));

        $hotNews[$index] = array_merge($hotNews[$index], [
            'article_id' => array_key_exists('article_id', $validated) ? $validated['article_id'] : ($hotNews[$index]['article_id'] ?? null),
            'title' => $validated['title'],
            'to' => $target,
            'url' => $target,
            'category' => $validated['category'] ?: ($hotNews[$index]['category'] ?? 'Berita Utama'),
            'tags' => array_key_exists('tags', $validated) ? ($validated['tags'] ?? []) : ($hotNews[$index]['tags'] ?? []),
            'published_at' => $validated['published_at'] ?: ($hotNews[$index]['published_at'] ?? date('d M Y')),
            'status' => $validated['status'] ?: 'terbit',
        ]);

        $beranda['hotNews'] = array_values($hotNews);
        Setting::put('beranda', $beranda);
        IsfCacheService::clearBeranda();

        return response()->json(['data' => $hotNews[$index]]);
    }

    public function deleteHotNewsItem(int $id): JsonResponse
    {
        $beranda = Setting::get('beranda', []);
        $hotNews = $beranda['hotNews'] ?? ($this->current()['beranda']['hotNews'] ?? []);

        $hotNews = array_values(array_filter($hotNews, fn ($it) => (int) ($it['id'] ?? 0) !== $id));
        $beranda['hotNews'] = $hotNews;
        Setting::put('beranda', $beranda);
        IsfCacheService::clearBeranda();

        return response()->json(['message' => 'Hot news berhasil dihapus.']);
    }

    public function updateHotNews(\Illuminate\Http\Request $request): JsonResponse
    {
        $items = $request->input('items', []);
        $beranda = Setting::get('beranda', []);
        $beranda['hotNews'] = is_array($items) ? array_values($items) : [];
        Setting::put('beranda', $beranda);
        IsfCacheService::clearBeranda();

        return response()->json(['data' => $beranda['hotNews']]);
    }

    public function getHotNewsArticleOptions(\Illuminate\Http\Request $request): JsonResponse
    {
        $categoriesBySlug = Category::query()->terbit()->pluck('name', 'slug')->all();

        $query = Article::query()
            ->terbit()
            ->withPublicTags()
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($keyword = trim((string) $request->query('q', ''))) {
            $like = '%'.addcslashes($keyword, '\\%_').'%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhere('category', 'like', $like)
                    ->orWhereHas('tags', function ($tq) use ($like) {
                        $tq->where('name', 'like', $like)->orWhere('slug', 'like', $like);
                    });
            });
        }

        if ($tag = trim((string) $request->query('tag', ''))) {
            $tagLike = '%'.addcslashes($tag, '\\%_').'%';
            $query->whereHas('tags', function ($tq) use ($tag, $tagLike) {
                $tq->where('slug', strtolower($tag))->orWhere('name', 'like', $tagLike);
            });
        }

        $limit = min(200, max(1, (int) $request->query('per_page', 100)));
        $articles = $query->limit($limit)
            ->get(['id', 'slug', 'title', 'category', 'link_url', 'published_at'])
            ->map(function ($a) use ($categoriesBySlug) {
                $catSlug = strtolower(trim((string) $a->category));
                // Label pendek kategori (Politik / Hukum / Kebijakan) agar ticker tetap ringkas.
                $catLabel = $a->categoryKey() ? \App\Support\IsfRubrik::label($a->categoryKey()) : ($categoriesBySlug[$catSlug] ?? ($a->category ? ucfirst($a->category) : 'Berita Utama'));
                return [
                    'id' => $a->id,
                    'slug' => $a->slug,
                    'title' => $a->title,
                    'category' => $catLabel,
                    'tags' => $a->publicTagsPayload(),
                    'to' => $a->publicUrl(),
                    'url' => $a->publicUrl(),
                    'published_at' => $a->published_at ? $a->published_at->format('d M Y') : date('d M Y'),
                ];
            });

        return response()->json(['data' => $articles]);
    }

    public function syncHotNewsArticles(): JsonResponse
    {
        $categoriesBySlug = Category::query()->terbit()->pluck('name', 'slug')->all();

        $articles = Article::query()->terbit()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $hotNews = [];
        $id = 1;
        foreach ($articles as $a) {
            $catSlug = strtolower(trim((string) $a->category));
            // Label pendek kategori (Politik / Hukum / Kebijakan) agar ticker tetap ringkas.
                $catLabel = $a->categoryKey() ? \App\Support\IsfRubrik::label($a->categoryKey()) : ($categoriesBySlug[$catSlug] ?? ($a->category ? ucfirst($a->category) : 'Berita Utama'));
            $hotNews[] = [
                'id' => $id++,
                'title' => $a->title,
                'category' => $catLabel,
                'to' => $a->publicUrl(),
                'url' => $a->publicUrl(),
                'published_at' => $a->published_at ? $a->published_at->format('d M Y') : date('d M Y'),
                'status' => 'terbit',
            ];
        }

        if (empty($hotNews)) {
            $hotNews = [
                [
                    'id' => 1,
                    'title' => 'RUU Perampasan Aset Masuk Pembahasan Tingkat I di DPR Pekan Ini',
                    'to' => '/beranda',
                    'url' => '/beranda',
                    'category' => 'Hukum',
                    'published_at' => date('d M Y'),
                    'status' => 'terbit',
                ],
                [
                    'id' => 2,
                    'title' => 'Kemenkeu Rilis Panduan Insentif Fiskal Transisi Energi Terbarukan 2026',
                    'to' => '/beranda',
                    'url' => '/beranda',
                    'category' => 'Kebijakan',
                    'published_at' => date('d M Y'),
                    'status' => 'terbit',
                ],
            ];
        }

        $beranda = Setting::get('beranda', []);
        $beranda['hotNews'] = $hotNews;
        Setting::put('beranda', $beranda);
        IsfCacheService::clearBeranda();

        return response()->json([
            'message' => 'Hot news berhasil disinkronkan dengan artikel terkini.',
            'data' => $hotNews,
        ]);
    }

    private function syncFirstActiveTopBar(array &$beranda, array $topBars): void
    {
        $firstActive = collect($topBars)->first(fn ($item) => ($item['status'] ?? 'terbit') === 'terbit')
            ?? ($topBars[0] ?? null);

        if ($firstActive) {
            $beranda['topBar'] = [
                'badge' => $firstActive['badge'] ?? 'Sorotan',
                'announcement' => $firstActive['announcement'] ?? '',
                'info' => $firstActive['info'] ?? '',
                'url' => $firstActive['url'] ?? ($firstActive['link'] ?? ''),
            ];
        }
    }

    private function current(): array
    {
        $beranda = Setting::get('beranda', []);
        $topBar = $beranda['topBar'] ?? ['badge' => 'Sorotan', 'announcement' => '', 'info' => ''];
        $topBars = $beranda['topBars'] ?? null;

        if ($topBars === null) {
            $topBars = [
                [
                    'id' => 1,
                    'badge' => !empty($topBar['badge']) ? $topBar['badge'] : 'Sorotan',
                    'announcement' => !empty($topBar['announcement']) ? $topBar['announcement'] : 'KUHP baru resmi berlaku sejak 2 Januari 2026 — simak dampaknya bagi dunia usaha.',
                    'info' => !empty($topBar['info']) ? $topBar['info'] : 'Edisi Pekan Ini',
                    'status' => 'terbit',
                ],
                [
                    'id' => 2,
                    'badge' => 'Regulasi',
                    'announcement' => 'DPR jadwalkan rapat kerja lanjutan pembahasan RUU Perampasan Aset bersama pemerintah.',
                    'info' => 'Pembaruan Terkini',
                    'status' => 'terbit',
                ],
                [
                    'id' => 3,
                    'badge' => 'Kebijakan',
                    'announcement' => 'Pedoman tata kelola dan kepatuhan ESG korporasi mulai diimplementasikan bertahap.',
                    'info' => 'Sorotan Industri',
                    'status' => 'terbit',
                ],
            ];
            $beranda['topBars'] = $topBars;
        }

        $hotNews = $beranda['hotNews'] ?? null;
        if ($hotNews === null) {
            $hotNews = [
                [
                    'id' => 1,
                    'title' => 'RUU Perampasan Aset Masuk Pembahasan Tingkat I di DPR Pekan Ini',
                    'to' => '/beranda',
                    'url' => '/beranda',
                    'category' => 'Hukum',
                    'published_at' => date('d M Y'),
                    'status' => 'terbit',
                ],
                [
                    'id' => 2,
                    'title' => 'Kemenkeu Rilis Panduan Insentif Fiskal Transisi Energi Terbarukan 2026',
                    'to' => '/beranda',
                    'url' => '/beranda',
                    'category' => 'Kebijakan',
                    'published_at' => date('d M Y'),
                    'status' => 'terbit',
                ],
                [
                    'id' => 3,
                    'title' => 'IHSG Menguat ke Level 7.450 Didorong Sektor Keuangan dan Konsumer',
                    'to' => '/beranda',
                    'url' => '/beranda',
                    'category' => 'Kebijakan',
                    'published_at' => date('d M Y'),
                    'status' => 'terbit',
                ],
            ];
            $beranda['hotNews'] = $hotNews;
        }

        $mediaSorotan = $beranda['mediaSorotan'] ?? [
            [
                'id' => 1,
                'title' => 'Diskusi Panel: Transformasi Digital dan Kepatuhan Regulasi Perbankan',
                'imageUrl' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-20',
                'order' => 1,
                'status' => 'terbit',
                'is_popular' => true,
            ],
            [
                'id' => 2,
                'title' => 'Sorotan Kilat: Implikasi Regulasi Transisi Energi Terbarukan bagi Industri',
                'imageUrl' => 'https://images.unsplash.com/photo-1466611653911-95081537e5b7?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000000',
                'category' => 'TikTok',
                'publishedAt' => '2026-10-18',
                'order' => 2,
                'status' => 'terbit',
                'is_popular' => false,
            ],
            [
                'id' => 3,
                'title' => 'Kupas Tuntas: RUU Perampasan Aset dan Efek Jeranya bagi Koruptor',
                'imageUrl' => 'https://i.ytimg.com/vi/ScMzIvxBSi4/hqdefault.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=ScMzIvxBSi4',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-16',
                'order' => 3,
                'status' => 'terbit',
                'is_popular' => true,
            ],
            [
                'id' => 4,
                'title' => 'Penjelasan Singkat: Dinamika Anggaran Pendidikan dan Gaji Pendidik 2026',
                'imageUrl' => 'https://images.unsplash.com/photo-1524178232363-1fb2b075b655?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000001',
                'category' => 'TikTok',
                'publishedAt' => '2026-10-15',
                'order' => 4,
                'status' => 'terbit',
                'is_popular' => true,
            ],
            [
                'id' => 5,
                'title' => 'Bedah Kebijakan: Strategi Ketahanan Pangan dan Stabilitas Harga Komoditas',
                'imageUrl' => 'https://i.ytimg.com/vi/M7lc1UVf-VE/hqdefault.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=M7lc1UVf-VE',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-14',
                'order' => 5,
                'status' => 'terbit',
                'is_popular' => false,
            ],
            [
                'id' => 6,
                'title' => 'Briefing Cepat: Reformasi Perizinan Berusaha Berbasis Risiko di Daerah',
                'imageUrl' => 'https://images.unsplash.com/photo-1488590528505-98d2b5aba04b?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.instagram.com/indonesiastrategyforum/',
                'category' => 'Instagram',
                'publishedAt' => '2026-10-12',
                'order' => 6,
                'status' => 'terbit',
                'is_popular' => false,
            ],
            [
                'id' => 7,
                'title' => 'Forum Strategis: Tata Kelola Mineral Kritis dan Hilirisasi Industri 2026',
                'imageUrl' => 'https://i.ytimg.com/vi/aqz-KE-bpKQ/hqdefault.jpg',
                'mediaUrl' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-10',
                'order' => 7,
                'status' => 'terbit',
                'is_popular' => false,
            ],
            [
                'id' => 8,
                'title' => 'Catatan Hukum: Evaluasi Penerapan KUHP Nasional di Tahun Pertama',
                'imageUrl' => 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.tiktok.com/@indonesiastrategyforum/video/7200000000000000002',
                'category' => 'TikTok',
                'publishedAt' => '2026-10-08',
                'order' => 8,
                'status' => 'terbit',
                'is_popular' => false,
            ],
            [
                'id' => 9,
                'title' => 'Wawancara Khusus: Arah Kebijakan Suku Bunga dan Stabilitas Rupiah',
                'imageUrl' => 'https://images.unsplash.com/photo-1590283603385-17ffb3a7f29f?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.youtube.com/watch?v=aBxlmrCPjBA',
                'category' => 'YouTube',
                'publishedAt' => '2026-10-06',
                'order' => 9,
                'status' => 'terbit',
                'is_popular' => false,
            ],
            [
                'id' => 10,
                'title' => 'Sorotan Parlemen: Konsolidasi Pembahasan RUU Prioritas Prolegnas 2026',
                'imageUrl' => 'https://images.unsplash.com/photo-1517048676732-d65bc937f952?q=80&w=800&auto=format&fit=crop',
                'mediaUrl' => 'https://www.instagram.com/indonesiastrategyforum/',
                'category' => 'Instagram',
                'publishedAt' => '2026-10-04',
                'order' => 10,
                'status' => 'terbit',
                'is_popular' => false,
            ],
        ];

        return [
            'beranda' => [
                'topBar' => $topBar,
                'topBars' => $topBars,
                'mediaSorotan' => $mediaSorotan,
                'hotNews' => $hotNews,
                'topRank' => $beranda['topRank'] ?? [],
                'pekanIni' => $beranda['pekanIni'] ?? ['dateStart' => '', 'dateEnd' => ''],
            ],
            'anggota' => Setting::get('anggota', [
                'name' => '', 'role' => '', 'organization' => '', 'plan' => '', 'sektor' => [],
            ]),
        ];
    }

    /**
     * Opsi artikel untuk selector Top Rank 1-3 di CMS.
     */
    public function getTopRankArticleOptions(): JsonResponse
    {
        $articles = Article::query()->terbit()
            ->withPublicTags()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'title', 'slug', 'category', 'author_name', 'summary', 'body', 'image_url', 'published_at'])
            ->map(function ($a) {
                return [
                    'id' => (string) $a->id,
                    'title' => $a->title,
                    'slug' => $a->slug,
                    'category' => $a->category,
                    'tags' => $a->publicTagsPayload(),
                    'summary' => $a->summary ?: Str::limit(strip_tags((string) $a->body), 120),
                    'author' => $a->author_name ?: 'Redaksi ISF',
                    'image_url' => $a->image_url,
                    'url' => $a->publicUrl(),
                    'published_at' => $a->published_at ? $a->published_at->format('d M Y') : date('d M Y'),
                ];
            });

        return response()->json(['data' => $articles]);
    }

    /**
     * Mendapatkan daftar 3 slot Top Rank 1-3 of the Week di CMS.
     */
    public function getTopRank(): JsonResponse
    {
        $beranda = Setting::get('beranda', []);
        $items = $beranda['topRank'] ?? [];

        if (empty($items)) {
            $defaultArticles = Article::query()->terbit()->orderByDesc('created_at')->orderByDesc('id')->limit(3)->get();
            $items = [
                [
                    'rank' => 1,
                    'article_id' => $defaultArticles->get(0)?->id ?? '',
                    'title' => $defaultArticles->get(0)?->title ?? 'Peringkat 1: Analisis Dinamika Kebijakan Strategis Nasional',
                    'summary' => $defaultArticles->get(0)?->summary ?? 'Telaah mendalam arah kebijakan pembangunan dan stabilitas regulasi nasional.',
                    'author' => $defaultArticles->get(0)?->author_name ?: 'Tim Riset ISF',
                    'image_url' => $defaultArticles->get(0)?->image_url ?? 'https://images.unsplash.com/photo-1541872703-74c5e44368f9?q=80&w=600&auto=format&fit=crop',
                    'url' => $defaultArticles->get(0)?->publicUrl() ?? '/beranda',
                    'status' => 'terbit',
                ],
                [
                    'rank' => 2,
                    'article_id' => $defaultArticles->get(1)?->id ?? '',
                    'title' => $defaultArticles->get(1)?->title ?? 'Peringkat 2: Evaluasi Kepatuhan Regulasi dan Kepastian Hukum Usaha',
                    'summary' => $defaultArticles->get(1)?->summary ?? 'Dampak regulasi mutakhir bagi organ korporasi dan iklim investasi.',
                    'author' => $defaultArticles->get(1)?->author_name ?: 'Dewan Pakar Hukum',
                    'image_url' => $defaultArticles->get(1)?->image_url ?? 'https://images.unsplash.com/photo-1589829545856-d10d557cf95f?q=80&w=600&auto=format&fit=crop',
                    'url' => $defaultArticles->get(1)?->publicUrl() ?? '/beranda',
                    'status' => 'terbit',
                ],
                [
                    'rank' => 3,
                    'article_id' => $defaultArticles->get(2)?->id ?? '',
                    'title' => $defaultArticles->get(2)?->title ?? 'Peringkat 3: Peta Jalan Transformasi Fiskal dan Sektor Energi Bersih',
                    'summary' => $defaultArticles->get(2)?->summary ?? 'Kesiapan instrumen fiskal dalam mendorong transisi energi terbarukan.',
                    'author' => $defaultArticles->get(2)?->author_name ?: 'Analis Kebijakan Publik',
                    'image_url' => $defaultArticles->get(2)?->image_url ?? 'https://images.unsplash.com/photo-1473341304170-971dccb5ac1e?q=80&w=600&auto=format&fit=crop',
                    'url' => $defaultArticles->get(2)?->publicUrl() ?? '/beranda',
                    'status' => 'terbit',
                ],
            ];
        }

        return response()->json(['data' => $items]);
    }

    /**
     * Memperbarui kurasi Top Rank 1-3 of the Week di CMS.
     */
    public function updateTopRank(\Illuminate\Http\Request $request): JsonResponse
    {
        $items = $request->input('items', []);
        $beranda = Setting::get('beranda', []);

        $sanitized = [];
        for ($i = 1; $i <= 3; $i++) {
            $incoming = collect($items)->first(fn($it) => (int) ($it['rank'] ?? 0) === $i) ?? ($items[$i - 1] ?? []);
            $sanitized[] = [
                'rank' => $i,
                'article_id' => $incoming['article_id'] ?? null,
                'title' => trim((string) ($incoming['title'] ?? '')),
                'summary' => trim((string) ($incoming['summary'] ?? '')),
                'author' => trim((string) ($incoming['author'] ?? 'Redaksi ISF')),
                'image_url' => trim((string) ($incoming['image_url'] ?? '')),
                'url' => trim((string) ($incoming['url'] ?? '/beranda')),
                'status' => in_array($incoming['status'] ?? 'terbit', ['terbit', 'draf']) ? $incoming['status'] : 'terbit',
            ];
        }

        $beranda['topRank'] = $sanitized;
        Setting::put('beranda', $beranda);
        IsfCacheService::clearBeranda();

        return response()->json([
            'message' => 'Top Rank 1-3 of the Week berhasil diperbarui.',
            'data' => $sanitized,
        ]);
    }
}
