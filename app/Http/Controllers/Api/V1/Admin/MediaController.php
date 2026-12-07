<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Security\SecureFileUploadGuard;
use finfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MediaController extends Controller
{
    /** @var array<string, string> */
    private const array ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function index(): JsonResponse
    {
        $items = [];

        // 1. Uploaded studio assets stored privately on local disk and served via /media/{filename}
        if (Storage::disk('local')->exists('media')) {
            foreach (Storage::disk('local')->files('media') as $relativePath) {
                $filename = basename($relativePath);
                if (! preg_match('/^[A-Za-z0-9._-]+$/', $filename)) {
                    continue;
                }

                $fullPath = Storage::disk('local')->path($relativePath);
                if (! is_file($fullPath)) {
                    continue;
                }

                $info = @getimagesize($fullPath);
                $items[] = [
                    'id' => $filename,
                    'name' => $filename,
                    'url' => '/media/'.$filename,
                    'source' => 'uploaded',
                    'size_bytes' => (int) filesize($fullPath),
                    'width' => is_array($info) ? (int) $info[0] : null,
                    'height' => is_array($info) ? (int) $info[1] : null,
                    'mime' => is_array($info) ? $info['mime'] : 'image/webp',
                    'deletable' => true,
                    'updated_at' => date(DATE_ATOM, (int) filemtime($fullPath)),
                ];
            }
        }

        // 2. Built-in public showcase images (read-only)
        $publicImagesDir = public_path('images');
        if (is_dir($publicImagesDir)) {
            $entries = scandir($publicImagesDir);
            if (is_array($entries)) {
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..' || ! preg_match('/\.(webp|png|jpe?g|svg)$/i', $entry)) {
                        continue;
                    }
                    $fullPath = $publicImagesDir.DIRECTORY_SEPARATOR.$entry;
                    if (! is_file($fullPath)) {
                        continue;
                    }
                    $info = @getimagesize($fullPath);
                    $items[] = [
                        'id' => 'public:'.$entry,
                        'name' => $entry,
                        'url' => '/images/'.$entry,
                        'source' => 'builtin',
                        'size_bytes' => (int) filesize($fullPath),
                        'width' => is_array($info) ? (int) $info[0] : null,
                        'height' => is_array($info) ? (int) $info[1] : null,
                        'mime' => is_array($info) ? $info['mime'] : 'image/svg+xml',
                        'deletable' => false,
                        'updated_at' => date(DATE_ATOM, (int) filemtime($fullPath)),
                    ];
                }
            }
        }

        usort($items, static fn (array $a, array $b): int => strcmp((string) $b['updated_at'], (string) $a['updated_at']));

        return response()->json([
            'items' => $items,
            'total_size_bytes' => array_sum(array_column($items, 'size_bytes')),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, SecureFileUploadGuard $uploadGuard): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'label' => ['nullable', 'string', 'max:80'],
        ]);

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return response()->json(['message' => 'No image file received.'], 422);
        }

        // Pre-storage magic-byte, getimagesize(), pixel-flood & polyglot verification
        $inspected = $uploadGuard->inspectMediaImage($file, 'file');
        $detectedMime = $inspected['detected_mime'];
        $ext = $inspected['extension'];

        $slugBase = is_string($request->input('label')) && trim($request->input('label')) !== ''
            ? Str::slug(trim($request->input('label')))
            : Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $prefix = $slugBase !== '' ? Str::limit($slugBase, 32, '') : 'asset';
        $safeFilename = $prefix.'-'.Str::lower(Str::random(10)).'.'.$ext;

        Storage::disk('local')->putFileAs('media', $file, $safeFilename);

        $fullPath = Storage::disk('local')->path('media/'.$safeFilename);

        $audit->record($actor, 'media.uploaded', 'Media', $safeFilename, null, [
            'mime' => $detectedMime,
            'size_bytes' => $inspected['size_bytes'],
            'sha256' => $inspected['sha256'],
        ], $request);

        return response()->json([
            'message' => 'Image uploaded to media gallery.',
            'item' => [
                'id' => $safeFilename,
                'name' => $safeFilename,
                'url' => '/media/'.$safeFilename,
                'source' => 'uploaded',
                'size_bytes' => $inspected['size_bytes'],
                'width' => $inspected['width'],
                'height' => $inspected['height'],
                'mime' => $detectedMime,
                'deletable' => true,
                'updated_at' => date(DATE_ATOM, (int) filemtime($fullPath)),
            ],
        ], 201);
    }

    public function destroy(Request $request, string $filename, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $safe = basename($filename);
        if ($safe !== $filename || ! preg_match('/^[A-Za-z0-9._-]+$/', $safe)) {
            return response()->json(['message' => 'Invalid media filename.'], 422);
        }

        $baseDir = realpath(Storage::disk('local')->path('media'));
        $target = $baseDir !== false ? realpath($baseDir.DIRECTORY_SEPARATOR.$safe) : false;

        if ($baseDir === false || $target === false || ! str_starts_with($target, $baseDir.DIRECTORY_SEPARATOR) || ! is_file($target)) {
            return response()->json(['message' => 'Media file not found.'], 404);
        }

        Storage::disk('local')->delete('media/'.$safe);

        $audit->record($actor, 'media.deleted', 'Media', $safe, null, null, $request);

        return response()->json([
            'message' => "Deleted {$safe} from media gallery.",
        ]);
    }

    /**
     * Serve uploaded studio images safely from private local storage with strict canonical path containment.
     */
    public function serve(string $filename): BinaryFileResponse
    {
        $safe = basename($filename);
        abort_if($safe !== $filename || ! preg_match('/^[A-Za-z0-9._-]+$/', $safe), 404);

        $baseDir = realpath(Storage::disk('local')->path('media'));
        abort_if($baseDir === false, 404);

        $rawTarget = $baseDir.DIRECTORY_SEPARATOR.$safe;
        abort_if(is_link($rawTarget), 404);

        $target = realpath($rawTarget);

        abort_if(
            $target === false || ! str_starts_with($target, $baseDir.DIRECTORY_SEPARATOR) || ! is_file($target),
            404,
        );

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($target);
        abort_if(! is_string($mime) || ! isset(self::ALLOWED_MIMES[$mime]), 404);

        return response()->file($target, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }
}
