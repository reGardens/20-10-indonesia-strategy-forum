<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaUploadController extends Controller
{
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
     * Upload an image or video file for CMS content and return its public URL.
     * Max size: 5MB for images, 50MB for video. Allowed: jpeg, png, jpg, gif, webp, mp4, webm, ogg, mov (SVG blocked).
     */
    public function upload(Request $request): JsonResponse
    {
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

            $file = $request->file('video');
            $guessed = strtolower((string) $file->guessExtension());
            $extension = self::ALLOWED_VIDEO_EXTENSIONS[$guessed] ?? 'mp4';
            $filename = time() . '_' . Str::random(10) . '.' . $extension;

            $path = $file->storeAs('uploads/videos', $filename, 'public');
            $url = '/storage/' . $path;

            return response()->json([
                'success' => true,
                'url' => $url,
                'filename' => $filename,
                'type' => 'video',
            ]);
        }

        $request->validate([
            'image' => [
                'required',
                'file',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'mimetypes:image/jpeg,image/png,image/gif,image/webp',
                'max:5120',
            ],
        ]);

        $file = $request->file('image');
        $guessed = strtolower((string) $file->guessExtension());
        $extension = self::ALLOWED_IMAGE_EXTENSIONS[$guessed] ?? 'webp';
        $filename = time() . '_' . Str::random(10) . '.' . $extension;

        // Store into public/storage/uploads
        $path = $file->storeAs('uploads', $filename, 'public');

        $url = '/storage/' . $path;

        return response()->json([
            'success' => true,
            'url' => $url,
            'filename' => $filename,
            'type' => 'image',
        ]);
    }
}
