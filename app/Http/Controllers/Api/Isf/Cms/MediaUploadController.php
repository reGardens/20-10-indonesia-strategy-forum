<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Services\Isf\LocalMediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class MediaUploadController extends Controller
{
    /**
     * Upload an image or video file for CMS content and return its public URL.
     * Max size: 3MB for images, 50MB for video. Allowed: jpeg, png, jpg, gif, webp, mp4, webm, ogg, mov (SVG blocked).
     * Static raster images are stored under YYYY/MM, resized (max width 1600px), and optimized to WebP.
     */
    public function upload(Request $request): JsonResponse
    {
        if ($request->hasFile('pdf')) {
            $request->validate([
                'pdf' => [
                    'required',
                    'file',
                    'mimes:pdf',
                    'mimetypes:application/pdf',
                    'max:20480',
                ],
            ]);

            $stored = LocalMediaStorageService::storeOptimizedUpload($request->file('pdf'), 'pdf');

            return response()->json([
                'success' => true,
                'url' => $stored['url'],
                'filename' => $stored['filename'],
                'type' => $stored['type'],
                'size' => $stored['size'] ?? null,
            ]);
        }

        if ($request->hasFile('video')) {
            $request->validate([
                'video' => [
                    'required',
                    'file',
                    'mimes:mp4,webm,ogg,mov',
                    'mimetypes:video/mp4,video/webm,video/ogg,video/quicktime',
                    'max:51200',
                ],
            ]);

            $stored = LocalMediaStorageService::storeOptimizedUpload($request->file('video'), 'video');

            return response()->json([
                'success' => true,
                'url' => $stored['url'],
                'filename' => $stored['filename'],
                'type' => $stored['type'],
            ]);
        }

        $request->validate([
            'image' => [
                'required',
                'file',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'mimetypes:image/jpeg,image/png,image/gif,image/webp',
                'max:3072',
            ],
            'format' => ['nullable', 'string', 'in:webp,jpg'],
        ]);

        $uploadedFile = $request->file('image');
        $preferredFormat = $request->input('format');
        $stored = LocalMediaStorageService::storeOptimizedUpload($uploadedFile, 'image', is_string($preferredFormat) ? $preferredFormat : null);

        return response()->json([
            'success' => true,
            'url' => $stored['url'],
            'filename' => $stored['filename'],
            'original_name' => $uploadedFile->getClientOriginalName(),
            'size' => $stored['size'] ?? null,
            'size_bytes' => $stored['size_bytes'] ?? null,
            'type' => $stored['type'],
        ]);
    }

    /**
     * Unduh thumbnail video YouTube dari host resmi i.ytimg.com dan simpan ke storage lokal.
     */
    public function importYoutubeThumbnail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:500'],
            'quality' => ['nullable', 'string', 'in:maxresdefault,sddefault,hqdefault,mqdefault'],
        ]);

        $videoId = self::extractYoutubeVideoId((string) $validated['url']);
        if ($videoId === null) {
            return response()->json([
                'message' => 'Link YouTube tidak valid. Masukkan URL YouTube (contoh: https://www.youtube.com/watch?v=... atau https://youtu.be/...).',
            ], 422);
        }

        $requested = $validated['quality'] ?? 'maxresdefault';
        $qualities = array_values(array_unique([$requested, 'maxresdefault', 'sddefault', 'hqdefault']));

        $chosenQuality = null;
        $rawBytes = null;

        foreach ($qualities as $quality) {
            $thumbUrl = "https://i.ytimg.com/vi/{$videoId}/{$quality}.jpg";
            try {
                $response = Http::timeout(10)->get($thumbUrl);
            } catch (\Throwable) {
                continue;
            }
            if (! $response->successful()) {
                continue;
            }
            $body = $response->body();
            $dims = $body !== '' ? @getimagesizefromstring($body) : false;
            if (! is_array($dims) || ($dims[0] ?? 0) <= 120) {
                continue;
            }
            $rawBytes = $body;
            $chosenQuality = $quality;
            break;
        }

        if ($rawBytes === null) {
            return response()->json([
                'message' => 'Thumbnail YouTube tidak ditemukan atau gagal diunduh dari i.ytimg.com.',
            ], 422);
        }

        $stored = LocalMediaStorageService::storeRawImageBytes($rawBytes, 'jpg');
        if ($stored === null) {
            return response()->json([
                'message' => 'Gagal memproses file thumbnail YouTube ke penyimpanan lokal.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'url' => $stored['url'],
            'filename' => $stored['filename'],
            'size' => $stored['size'] ?? null,
            'size_bytes' => $stored['size_bytes'] ?? null,
            'type' => 'image',
            'video_id' => $videoId,
            'quality' => $chosenQuality,
        ]);
    }

    /**
     * Unduh thumbnail video TikTok melalui TikTok oEmbed API (atau fallback OpenGraph resmi TikTok).
     * Bila parameter `preview=true`, kembalikan data URI pratinjau tanpa menyimpan file ke storage lokal.
     */
    public function importTiktokThumbnail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:500'],
            'preview' => ['nullable', 'boolean'],
        ]);

        $isPreview = filter_var($validated['preview'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $tiktokUrl = self::normalizeTiktokVideoUrl((string) $validated['url']);
        if ($tiktokUrl === null) {
            return response()->json([
                'message' => 'Link TikTok tidak valid. Masukkan URL video TikTok resmi (contoh: https://www.tiktok.com/@akun/video/... atau https://vt.tiktok.com/...).',
            ], 422);
        }

        $oembedTitle = null;
        $thumbUrl = '';

        try {
            $oembedResp = Http::timeout(10)
                ->withHeaders(['Accept' => 'application/json'])
                ->get('https://www.tiktok.com/oembed', ['url' => $tiktokUrl]);

            if ($oembedResp->successful()) {
                $decoded = $oembedResp->json();
                if (is_array($decoded)) {
                    $oembedTitle = $decoded['title'] ?? null;
                    $candidate = trim((string) ($decoded['thumbnail_url'] ?? ''));
                    if ($candidate !== '') {
                        if (! self::isAllowedTiktokCdnUrl($candidate)) {
                            return response()->json([
                                'message' => 'URL thumbnail TikTok tidak valid atau tidak berasal dari CDN resmi TikTok.',
                            ], 422);
                        }
                        $thumbUrl = $candidate;
                    }
                }
            }
        } catch (\Throwable) {
            // Lanjutkan ke fallback OpenGraph TikTok jika oEmbed gagal dihubungi.
        }

        // TikTok oEmbed modern (player/v1) sering tidak menyertakan thumbnail_url;
        // ambil metadata og:image resmi dari halaman video TikTok sebagai fallback.
        if ($thumbUrl === '') {
            $og = self::fetchTiktokOpenGraphMetadata($tiktokUrl);
            if (($og['image_url'] ?? '') !== '') {
                $thumbUrl = $og['image_url'];
                if ($oembedTitle === null && ($og['title'] ?? null) !== null) {
                    $oembedTitle = $og['title'];
                }
            }
        }

        if ($thumbUrl === '' || ! self::isAllowedTiktokCdnUrl($thumbUrl)) {
            return response()->json([
                'message' => 'Thumbnail video TikTok tidak ditemukan. Pastikan link mengarah ke video TikTok publik yang aktif (bukan video privat atau link profil).',
            ], 422);
        }

        try {
            $imgResp = Http::timeout(10)->get($thumbUrl);
        } catch (\Throwable) {
            return response()->json([
                'message' => 'Gagal mengunduh gambar thumbnail dari CDN TikTok.',
            ], 422);
        }

        $rawBytes = $imgResp->successful() ? $imgResp->body() : '';
        $imageInfo = $rawBytes !== '' ? @getimagesizefromstring($rawBytes) : false;
        if (! is_array($imageInfo)) {
            return response()->json([
                'message' => 'File thumbnail TikTok tidak valid atau gagal diproses.',
            ], 422);
        }

        if ($isPreview) {
            $mime = (string) ($imageInfo['mime'] ?? 'image/jpeg');
            return response()->json([
                'success' => true,
                'preview' => true,
                'preview_url' => 'data:' . $mime . ';base64,' . base64_encode($rawBytes),
                'title' => $oembedTitle,
            ]);
        }

        $stored = LocalMediaStorageService::storeRawImageBytes($rawBytes, 'jpg');
        if ($stored === null) {
            return response()->json([
                'message' => 'Gagal menyimpan file thumbnail TikTok ke penyimpanan lokal.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'url' => $stored['url'],
            'filename' => $stored['filename'],
            'size' => $stored['size'] ?? null,
            'size_bytes' => $stored['size_bytes'] ?? null,
            'type' => 'image',
            'title' => $oembedTitle,
        ]);
    }

    private static function extractYoutubeVideoId(string $input): ?string
    {
        $trimmed = trim($input);
        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $trimmed)) {
            return $trimmed;
        }

        if (preg_match('/(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:embed\/|shorts\/|live\/|v\/|watch\?v=|watch\?.+&v=))([a-zA-Z0-9_-]{11})/', $trimmed, $m)) {
            return $m[1];
        }

        return null;
    }

    private static function normalizeTiktokVideoUrl(string $input): ?string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        if (! preg_match('/^https?:\/\//i', $trimmed) && preg_match('/^(?:(?:www|m|vt|vm)\.)?tiktok\.com\//i', $trimmed)) {
            $trimmed = 'https://' . $trimmed;
        }

        $parts = @parse_url($trimmed);
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = trim((string) ($parts['path'] ?? ''), '/');

        if (! in_array($scheme, ['http', 'https'], true) || $path === '') {
            return null;
        }

        $allowedHosts = ['tiktok.com', 'www.tiktok.com', 'm.tiktok.com', 'vt.tiktok.com', 'vm.tiktok.com'];
        if (! in_array($host, $allowedHosts, true)) {
            return null;
        }

        $normalized = 'https://' . $host . '/' . $path;
        if (! empty($parts['query'])) {
            $normalized .= '?' . $parts['query'];
        }

        return $normalized;
    }

    /**
     * Ambil metadata OpenGraph (og:image / video_cover_image_url) dari halaman TikTok dengan validasi redirect ketat.
     *
     * @return array{image_url: string, title: ?string}
     */
    private static function fetchTiktokOpenGraphMetadata(string $tiktokUrl): array
    {
        $currentUrl = $tiktokUrl;
        $html = '';

        for ($hop = 0; $hop < 4; $hop++) {
            try {
                $resp = Http::timeout(10)
                    ->withOptions(['allow_redirects' => false])
                    ->withHeaders([
                        'User-Agent' => 'WhatsApp/2.23.20.0',
                        'Accept' => 'text/html,application/xhtml+xml',
                    ])
                    ->get($currentUrl);
            } catch (\Throwable) {
                return ['image_url' => '', 'title' => null];
            }

            $status = $resp->status();
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = trim((string) $resp->header('Location'));
                $nextUrl = self::normalizeTiktokVideoUrl($location);
                if ($nextUrl === null) {
                    return ['image_url' => '', 'title' => null];
                }
                $currentUrl = $nextUrl;
                continue;
            }

            if ($resp->successful()) {
                $html = $resp->body();
            }
            break;
        }

        if ($html === '') {
            return ['image_url' => '', 'title' => null];
        }

        $imageUrl = '';
        $metaNames = ['og:image', 'lark:url:video_cover_image_url', 'twitter:image'];
        foreach ($metaNames as $metaName) {
            $quoted = preg_quote($metaName, '/');
            if (preg_match('/<meta[^>]+(?:property|name)=["\']' . $quoted . '["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)
                || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name)=["\']' . $quoted . '["\']/i', $html, $m)) {
                $decodedUrl = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($decodedUrl !== '' && self::isAllowedTiktokCdnUrl($decodedUrl)) {
                    $imageUrl = $decodedUrl;
                    break;
                }
            }
        }

        $title = null;
        if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $tm)
            || preg_match('/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:title["\']/i', $html, $tm)) {
            $decodedTitle = trim(html_entity_decode($tm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($decodedTitle !== '' && ! str_contains(strtolower($decodedTitle), 'visit tiktok to discover')) {
                $title = $decodedTitle;
            }
        }

        return ['image_url' => $imageUrl, 'title' => $title];
    }

    private static function isAllowedTiktokCdnUrl(string $url): bool
    {
        $parts = @parse_url($url);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $lowerUrl = strtolower($url);

        if ($scheme !== 'https' || $host === '') {
            return false;
        }

        if (str_contains($lowerUrl, 'tiktok-logo/') || str_contains($lowerUrl, 'poster-square')) {
            return false;
        }

        $suffixes = [
            'tiktokcdn.com',
            'tiktokcdn-us.com',
            'tiktokcdn-eu.com',
            'tiktokcdn-in.com',
            'muscdn.com',
            'tiktokv.com',
            'byteoversea.com',
            'ibyteimg.com',
        ];

        foreach ($suffixes as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.' . $suffix)) {
                return true;
            }
        }

        return false;
    }
}
