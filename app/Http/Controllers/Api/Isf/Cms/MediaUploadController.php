<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use App\Services\Isf\LocalMediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
