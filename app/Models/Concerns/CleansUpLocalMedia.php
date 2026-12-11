<?php

namespace App\Models\Concerns;

use App\Services\Isf\LocalMediaStorageService;
use Illuminate\Database\Eloquent\Model;

/**
 * Menghapus file media lokal (/storage/uploads/...) secara otomatis saat kolom media
 * diganti atau record model dihapus, hanya bila tidak ada lagi referensi lain di DB.
 */
trait CleansUpLocalMedia
{
    public static function bootCleansUpLocalMedia(): void
    {
        static::updated(function (Model $model): void {
            $oldUrls = static::extractMediaUrls($model, useOriginal: true);
            $newUrls = static::extractMediaUrls($model, useOriginal: false);

            foreach (array_diff($oldUrls, $newUrls) as $staleUrl) {
                LocalMediaStorageService::deleteIfUnreferenced($staleUrl);
            }
        });

        static::deleted(function (Model $model): void {
            foreach (static::extractMediaUrls($model, useOriginal: true) as $url) {
                LocalMediaStorageService::deleteIfUnreferenced($url);
            }
        });
    }

    /**
     * Kumpulkan path uploads/... dari kolom URL langsung & kolom teks/JSON tersemat.
     *
     * @return string[]
     */
    protected static function extractMediaUrls(Model $model, bool $useOriginal): array
    {
        $paths = [];

        $urlFields = property_exists($model, 'mediaUrlFields') ? $model::$mediaUrlFields : [];
        foreach ($urlFields as $field) {
            $value = $useOriginal ? $model->getRawOriginal($field) : $model->getAttribute($field);
            $normalized = LocalMediaStorageService::normalizeUploadRelativePath(is_string($value) ? $value : null);
            if ($normalized !== null) {
                $paths[] = $normalized;
            }
        }

        $embeddedFields = property_exists($model, 'mediaEmbeddedFields') ? $model::$mediaEmbeddedFields : [];
        foreach ($embeddedFields as $field) {
            $value = $useOriginal ? $model->getRawOriginal($field) : $model->getAttribute($field);
            foreach (LocalMediaStorageService::extractUploadPathsFromContent($value) as $embeddedPath) {
                $paths[] = $embeddedPath;
            }
        }

        return array_values(array_unique($paths));
    }
}
