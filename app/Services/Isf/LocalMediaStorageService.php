<?php

namespace App\Services\Isf;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Mengelola penyimpanan media lokal (/storage/uploads/YYYY/MM/...),
 * optimasi resize + konversi WebP, serta pembersihan file fisik yang tidak lagi direferensikan DB.
 */
class LocalMediaStorageService
{
    public const MAX_IMAGE_WIDTH = 1600;
    public const WEBP_QUALITY = 82;

    private const ALLOWED_VIDEO_EXTENSIONS = [
        'mp4' => 'mp4',
        'webm' => 'webm',
        'ogg' => 'ogg',
        'ogv' => 'ogg',
        'mov' => 'mov',
        'qt' => 'mov',
    ];

    private const ALLOWED_IMAGE_EXTENSIONS = [
        'jpeg' => 'jpg',
        'jpg' => 'jpg',
        'png' => 'png',
        'gif' => 'gif',
        'webp' => 'webp',
    ];

    /**
     * Peta tabel dan kolom URL langsung yang dapat menampung path /storage/uploads/...
     *
     * @var array<string, string[]>
     */
    private const DIRECT_URL_COLUMNS = [
        'isf_ads' => ['image_url', 'video_url'],
        'isf_articles' => ['image_url', 'author_avatar', 'expert_avatar'],
        'isf_banners' => ['image_url'],
        'isf_case_timelines' => ['gambar'],
        'isf_charts' => ['author_avatar'],
        'isf_infographics' => ['image_url', 'thumbnail_url'],
        'isf_letters' => ['image_url', 'author_avatar'],
        'isf_policy_briefs' => ['pdf_path'],
        'isf_surveys' => ['thumbnail_url', 'pdf_path'],
        'isf_tokohs' => ['photo_url'],
    ];

    /**
     * Kolom rich-text / JSON yang dapat menyematkan URL /storage/uploads/...
     *
     * @var array<string, string[]>
     */
    private const EMBEDDED_TEXT_COLUMNS = [
        'isf_articles' => ['body'],
        'isf_letters' => ['body'],
        'isf_settings' => ['value'],
    ];

    /**
     * Simpan file upload gambar atau video ke subfolder YYYY/MM pada disk public.
     * Gambar raster statis otomatis di-resize (maks lebar 1600px) dan dikonversi ke WebP.
     *
     * @return array{url: string, filename: string, type: string, path: string}
     */
    public static function storeOptimizedUpload(UploadedFile $file, string $type = 'image', ?string $preferredFormat = null): array
    {
        $monthPartition = now()->format('Y/m');

        if ($type === 'pdf') {
            $filename = time() . '_' . Str::random(10) . '.pdf';
            $directory = 'uploads/pdfs/' . $monthPartition;
            $sizeBytes = (int) ($file->getSize() ?: 0);
            $path = $file->storeAs($directory, $filename, 'public');

            return [
                'url' => '/storage/' . $path,
                'filename' => $filename,
                'type' => 'pdf',
                'path' => $path,
                'size' => self::formatHumanSize($sizeBytes),
            ];
        }

        if ($type === 'video') {
            $guessed = strtolower((string) $file->guessExtension());
            $extension = self::ALLOWED_VIDEO_EXTENSIONS[$guessed] ?? 'mp4';
            $filename = time() . '_' . Str::random(10) . '.' . $extension;
            $directory = 'uploads/videos/' . $monthPartition;
            $path = $file->storeAs($directory, $filename, 'public');

            return [
                'url' => '/storage/' . $path,
                'filename' => $filename,
                'type' => 'video',
                'path' => $path,
            ];
        }

        $guessed = strtolower((string) $file->guessExtension());
        $originalExt = self::ALLOWED_IMAGE_EXTENSIONS[$guessed] ?? 'webp';
        $directory = 'uploads/' . $monthPartition;
        $baseName = time() . '_' . Str::random(10);

        $realPath = $file->getRealPath();
        $rawBytes = $realPath ? @file_get_contents($realPath) : false;

        if ($rawBytes !== false && $rawBytes !== '' && ! self::isAnimatedGif($rawBytes, $originalExt)) {
            $stored = self::storeRawImageBytes($rawBytes, $originalExt, $preferredFormat, $baseName);
            if ($stored !== null) {
                return $stored;
            }
        }

        $sizeBytes = (int) ($file->getSize() ?: 0);
        $filename = $baseName . '.' . $originalExt;
        $path = $file->storeAs($directory, $filename, 'public');

        return [
            'url' => '/storage/' . $path,
            'filename' => $filename,
            'type' => 'image',
            'path' => $path,
            'size' => self::formatHumanSize($sizeBytes),
            'size_bytes' => $sizeBytes,
        ];
    }

    /**
     * Simpan byte gambar statis ke storage/app/public/uploads/YYYY/MM/ dengan optimasi WebP.
     *
     * @return array{url: string, filename: string, type: string, path: string, size: string, size_bytes: int}|null
     */
    public static function storeRawImageBytes(
        string $rawBytes,
        string $originalExt = 'jpg',
        ?string $preferredFormat = null,
        ?string $customBaseName = null
    ): ?array {
        $monthPartition = now()->format('Y/m');
        $directory = 'uploads/' . $monthPartition;
        $baseName = $customBaseName ?: (time() . '_' . Str::random(10));

        if ($preferredFormat === 'jpg' && $originalExt === 'jpg' && ($dimensions = @getimagesizefromstring($rawBytes)) && ($dimensions[0] ?? 0) <= self::MAX_IMAGE_WIDTH) {
            $sizeBytes = strlen($rawBytes);
            $filename = $baseName . '.jpg';
            $path = $directory . '/' . $filename;
            Storage::disk('public')->put($path, $rawBytes);

            return [
                'url' => '/storage/' . $path,
                'filename' => $filename,
                'type' => 'image',
                'path' => $path,
                'size' => self::formatHumanSize($sizeBytes),
                'size_bytes' => $sizeBytes,
            ];
        }

        $optimized = self::optimizeRasterImageToWebp($rawBytes, $originalExt);
        if ($optimized !== null) {
            $filename = $baseName . '.webp';
            $path = $directory . '/' . $filename;
            Storage::disk('public')->put($path, $optimized);
            $sizeBytes = strlen($optimized);

            return [
                'url' => '/storage/' . $path,
                'filename' => $filename,
                'type' => 'image',
                'path' => $path,
                'size' => self::formatHumanSize($sizeBytes),
                'size_bytes' => $sizeBytes,
            ];
        }

        return null;
    }

    private static function formatHumanSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return max(1, (int) round($bytes / 1024)) . ' KB';
        }
        return $bytes . ' B';
    }

    /**
     * Normalisasi URL/path media menjadi path relatif di bawah disk public ('uploads/...').
     * Mengembalikan null untuk URL eksternal atau path di luar folder uploads/.
     */
    public static function normalizeUploadRelativePath(?string $urlOrPath): ?string
    {
        if ($urlOrPath === null) {
            return null;
        }

        $trimmed = trim($urlOrPath);
        if ($trimmed === '') {
            return null;
        }

        $candidate = $trimmed;
        if (preg_match('#^https?://#i', $trimmed)) {
            $parsedHost = strtolower((string) parse_url($trimmed, PHP_URL_HOST));
            $appHost = strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));
            if ($appHost === '' || $parsedHost !== $appHost) {
                return null;
            }
            $candidate = (string) parse_url($trimmed, PHP_URL_PATH);
        }

        $candidate = ltrim(str_replace('\\', '/', $candidate), '/');
        if (str_starts_with($candidate, 'storage/')) {
            $candidate = substr($candidate, strlen('storage/'));
        }

        if (! str_starts_with($candidate, 'uploads/') || str_contains($candidate, '..')) {
            return null;
        }

        return $candidate;
    }

    /**
     * Ekstrak seluruh path relatif uploads/... yang disematkan pada teks HTML atau JSON.
     *
     * @return string[]
     */
    public static function extractUploadPathsFromContent(mixed $content): array
    {
        if ($content === null || $content === '') {
            return [];
        }

        $text = is_string($content)
            ? $content
            : (json_encode($content, JSON_UNESCAPED_SLASHES) ?: '');

        if ($text === '' || ! str_contains($text, 'uploads/')) {
            return [];
        }

        preg_match_all('#(?:/storage/|storage/)(uploads/[a-zA-Z0-9_\-./]+)#i', $text, $matches);
        $paths = [];
        foreach ($matches[1] ?? [] as $match) {
            $normalized = self::normalizeUploadRelativePath($match);
            if ($normalized !== null) {
                $paths[] = $normalized;
            }
        }

        return array_values(array_unique($paths));
    }

    /**
     * Hapus file fisik di Storage disk 'public' apabila berada di folder uploads/
     * dan tidak lagi direferensikan oleh baris database mana pun.
     */
    public static function deleteIfUnreferenced(?string $urlOrPath): bool
    {
        $relativePath = self::normalizeUploadRelativePath($urlOrPath);
        if ($relativePath === null) {
            return false;
        }

        if (self::isUploadPathReferenced($relativePath)) {
            return false;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($relativePath)) {
            return false;
        }

        return $disk->delete($relativePath);
    }

    /**
     * Periksa apakah path relatif 'uploads/...' masih direferensikan oleh minimal satu tabel DB.
     */
    public static function isUploadPathReferenced(string $relativePath): bool
    {
        $cleanPath = ltrim(str_replace('\\', '/', $relativePath), '/');
        $publicUrl = '/storage/' . $cleanPath;

        foreach (self::DIRECT_URL_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existingCols = array_values(array_filter(
                $columns,
                fn (string $col): bool => Schema::hasColumn($table, $col),
            ));
            if ($existingCols === []) {
                continue;
            }

            $exists = DB::table($table)->where(function ($query) use ($existingCols, $publicUrl, $cleanPath) {
                foreach ($existingCols as $idx => $col) {
                    $method = $idx === 0 ? 'whereIn' : 'orWhereIn';
                    $query->{$method}($col, [$publicUrl, $cleanPath]);
                }
            })->exists();

            if ($exists) {
                return true;
            }
        }

        $likePattern = '%' . addcslashes($cleanPath, '\\%_') . '%';
        foreach (self::EMBEDDED_TEXT_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existingCols = array_values(array_filter(
                $columns,
                fn (string $col): bool => Schema::hasColumn($table, $col),
            ));
            if ($existingCols === []) {
                continue;
            }

            $exists = DB::table($table)->where(function ($query) use ($existingCols, $likePattern) {
                foreach ($existingCols as $idx => $col) {
                    $method = $idx === 0 ? 'where' : 'orWhere';
                    $query->{$method}($col, 'like', $likePattern);
                }
            })->exists();

            if ($exists) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kumpulkan seluruh path 'uploads/...' yang sedang aktif direferensikan di DB.
     *
     * @return array<string, true>
     */
    public static function collectReferencedUploadPaths(): array
    {
        $referenced = [];

        foreach (self::DIRECT_URL_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existingCols = array_values(array_filter(
                $columns,
                fn (string $col): bool => Schema::hasColumn($table, $col),
            ));
            if ($existingCols === []) {
                continue;
            }

            $rows = DB::table($table)->select($existingCols)->get();
            foreach ($rows as $row) {
                foreach ($existingCols as $col) {
                    $normalized = self::normalizeUploadRelativePath($row->{$col} ?? null);
                    if ($normalized !== null) {
                        $referenced[$normalized] = true;
                    }
                }
            }
        }

        foreach (self::EMBEDDED_TEXT_COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $existingCols = array_values(array_filter(
                $columns,
                fn (string $col): bool => Schema::hasColumn($table, $col),
            ));
            if ($existingCols === []) {
                continue;
            }

            $rows = DB::table($table)->select($existingCols)->get();
            foreach ($rows as $row) {
                foreach ($existingCols as $col) {
                    foreach (self::extractUploadPathsFromContent($row->{$col} ?? null) as $embeddedPath) {
                        $referenced[$embeddedPath] = true;
                    }
                }
            }
        }

        return $referenced;
    }

    /**
     * Audit dan bersihkan file yatim (orphan) di folder uploads/ disk 'public'.
     * File yang lebih baru dari $minAgeMinutes dilewati agar draft yang sedang diunggah tidak terhapus.
     *
     * @return array{
     *   scanned: int,
     *   orphans: array<int, array{path: string, size: int}>,
     *   deleted_count: int,
     *   freed_bytes: int,
     *   skipped_recent: int
     * }
     */
    public static function cleanupOrphanUploads(bool $dryRun = false, int $minAgeMinutes = 60): array
    {
        $disk = Storage::disk('public');
        if (! $disk->exists('uploads')) {
            return [
                'scanned' => 0,
                'orphans' => [],
                'deleted_count' => 0,
                'freed_bytes' => 0,
                'skipped_recent' => 0,
            ];
        }

        $files = $disk->allFiles('uploads');
        $referenced = self::collectReferencedUploadPaths();
        $cutoffTimestamp = now()->subMinutes(max(0, $minAgeMinutes))->getTimestamp();

        $scanned = 0;
        $orphans = [];
        $deletedCount = 0;
        $freedBytes = 0;
        $skippedRecent = 0;

        foreach ($files as $filePath) {
            $baseName = basename($filePath);
            if (str_starts_with($baseName, '.')) {
                continue;
            }

            $scanned++;
            $normalized = self::normalizeUploadRelativePath($filePath);
            if ($normalized === null || isset($referenced[$normalized])) {
                continue;
            }

            if ($minAgeMinutes > 0 && $disk->lastModified($filePath) > $cutoffTimestamp) {
                $skippedRecent++;
                continue;
            }

            $size = (int) $disk->size($filePath);
            $orphans[] = ['path' => $filePath, 'size' => $size];
            $freedBytes += $size;

            if (! $dryRun && $disk->delete($filePath)) {
                $deletedCount++;
            }
        }

        return [
            'scanned' => $scanned,
            'orphans' => $orphans,
            'deleted_count' => $deletedCount,
            'freed_bytes' => $freedBytes,
            'skipped_recent' => $skippedRecent,
        ];
    }

    private static function isAnimatedGif(string $rawBytes, string $extension): bool
    {
        if ($extension !== 'gif') {
            return false;
        }

        return (bool) preg_match('#(\x00\x21\xF9\x04.{4}\x00[\x2C\x21]){2,}#s', $rawBytes);
    }

    private static function optimizeRasterImageToWebp(string $rawBytes, string $originalExt): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return null;
        }

        $image = @imagecreatefromstring($rawBytes);
        if (! $image) {
            return null;
        }

        $canvas = null;
        $tmpFile = null;

        try {
            $image = self::applyExifOrientation($image, $rawBytes, $originalExt);

            if (! imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }
            imagealphablending($image, false);
            imagesavealpha($image, true);

            $width = imagesx($image);
            $height = imagesy($image);
            if ($width <= 0 || $height <= 0) {
                return null;
            }

            if ($width > self::MAX_IMAGE_WIDTH) {
                $targetWidth = self::MAX_IMAGE_WIDTH;
                $targetHeight = max(1, (int) round($height * ($targetWidth / $width)));

                $resized = imagecreatetruecolor($targetWidth, $targetHeight);
                if ($resized) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                    imagefill($resized, 0, 0, $transparent);
                    imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
                    imagedestroy($image);
                    $image = $resized;
                }
            }

            $canvas = $image;
            $tmpFile = tempnam(sys_get_temp_dir(), 'isf_webp_');
            if ($tmpFile === false) {
                return null;
            }

            if (! @imagewebp($canvas, $tmpFile, self::WEBP_QUALITY)) {
                return null;
            }

            $webpBytes = @file_get_contents($tmpFile);
            if ($webpBytes === false || $webpBytes === '') {
                return null;
            }

            if ($originalExt === 'webp' && $width <= self::MAX_IMAGE_WIDTH && strlen($webpBytes) >= strlen($rawBytes)) {
                return $rawBytes;
            }

            return $webpBytes;
        } finally {
            if ($canvas instanceof \GdImage) {
                imagedestroy($canvas);
            } elseif ($image instanceof \GdImage) {
                imagedestroy($image);
            }
            if (is_string($tmpFile) && file_exists($tmpFile)) {
                @unlink($tmpFile);
            }
        }
    }

    private static function applyExifOrientation(\GdImage $image, string $rawBytes, string $originalExt): \GdImage
    {
        if ($originalExt !== 'jpg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $tmpJpg = tempnam(sys_get_temp_dir(), 'isf_exif_');
        if ($tmpJpg === false) {
            return $image;
        }

        try {
            if (@file_put_contents($tmpJpg, $rawBytes) === false) {
                return $image;
            }
            $exif = @exif_read_data($tmpJpg);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $angle = match ($orientation) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if ($angle === 0) {
                return $image;
            }
            $rotated = @imagerotate($image, $angle, 0);
            if ($rotated instanceof \GdImage) {
                imagedestroy($image);
                return $rotated;
            }
        } finally {
            @unlink($tmpJpg);
        }

        return $image;
    }
}
