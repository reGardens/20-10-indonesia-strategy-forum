<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\KategoriLembagaRequest;
use App\Models\Isf\KategoriLembaga;
use App\Models\Isf\Tokoh;
use App\Services\Isf\IsfCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class KategoriLembagaController extends CmsResourceController
{
    protected string $model = KategoriLembaga::class;

    protected array $listColumns = [
        'id', 'nama', 'slug', 'deskripsi', 'urutan', 'status', 'created_at', 'updated_at',
    ];

    protected array $searchColumns = ['nama', 'slug', 'deskripsi'];

    protected array $filterColumns = ['status'];

    protected array $order = ['urutan' => 'asc', 'nama' => 'asc', 'id' => 'asc'];

    public function show(KategoriLembaga $kategoriLembaga): JsonResponse
    {
        return $this->showModel($kategoriLembaga);
    }

    public function usage(KategoriLembaga $kategoriLembaga): JsonResponse
    {
        $tokohCount = Tokoh::query()->roleCategory((string) $kategoriLembaga->slug)->count();

        return response()->json([
            'data' => [
                'is_lembaga' => true,
                'tokoh' => $tokohCount,
                'articles' => 0,
                'other_content' => $tokohCount,
                'total' => $tokohCount,
            ],
        ]);
    }

    public function store(KategoriLembagaRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(KategoriLembagaRequest $request, KategoriLembaga $kategoriLembaga): JsonResponse
    {
        $validated = $request->validated();
        $oldSlug = (string) $kategoriLembaga->slug;

        DB::transaction(function () use ($kategoriLembaga, $validated, $oldSlug) {
            $kategoriLembaga->update($validated);
            $newSlug = (string) $kategoriLembaga->slug;

            if ($oldSlug !== '' && $newSlug !== '' && $oldSlug !== $newSlug) {
                Tokoh::query()->roleCategory($oldSlug)->get()->each(function (Tokoh $tokoh) use ($oldSlug, $newSlug) {
                    $cats = is_array($tokoh->role_categories) ? $tokoh->role_categories : [];
                    $updatedCats = array_values(array_unique(array_map(
                        fn ($item) => $item === $oldSlug ? $newSlug : $item,
                        $cats
                    )));
                    $primary = $tokoh->role_category === $oldSlug ? $newSlug : $tokoh->role_category;
                    $tokoh->update([
                        'role_category' => $primary,
                        'role_categories' => $updatedCats,
                    ]);
                });
            }
        });

        IsfCacheService::clearAll();

        return response()->json(['data' => $kategoriLembaga->fresh()]);
    }

    public function destroy(KategoriLembaga $kategoriLembaga): Response|JsonResponse
    {
        $tokohCount = Tokoh::query()->roleCategory((string) $kategoriLembaga->slug)->count();
        if ($tokohCount > 0) {
            return response()->json([
                'message' => "Tidak dapat menghapus kategori lembaga \"{$kategoriLembaga->nama}\" karena masih terhubung dengan {$tokohCount} profil sosok. Harap pindahkan kategori lembaga profil sosok tersebut terlebih dahulu.",
                'counts' => [
                    'tokoh' => $tokohCount,
                    'total' => $tokohCount,
                ],
            ], 422);
        }

        return $this->destroyModel($kategoriLembaga);
    }

    public function reorder(\Illuminate\Http\Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:isf_kategori_lembagas,id'],
            'items.*.urutan' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['items'] as $row) {
                KategoriLembaga::query()->where('id', $row['id'])->update(['urutan' => $row['urutan']]);
            }
        });

        IsfCacheService::clearAll();

        return response()->json(['message' => 'Urutan kategori lembaga berhasil diperbarui.']);
    }
}

