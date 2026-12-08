<?php

namespace App\Http\Controllers\Commerce;

use App\Enums\AccountPermission;
use App\Http\Controllers\Controller;
use App\Models\Entitlement;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductDownloadController extends Controller
{
    public function __invoke(Request $request, Entitlement $entitlement): StreamedResponse
    {
        $user = $request->user();

        abort_if($user === null, 403);

        $isOwner = $entitlement->user_id === $user->id;
        $isAdmin = $user->hasPermission(AccountPermission::ManageAnyProduct);

        abort_unless($isOwner || $isAdmin, 403, __('You are not authorized to download this package.'));
        abort_unless($entitlement->isActive(), 403, __('This license entitlement has been revoked.'));

        $entitlement->loadMissing('product');
        $product = $entitlement->product;

        abort_unless($product !== null && $product->hasArtifact() && $product->artifact_path !== null, 404, __('No downloadable release archive is attached to this package yet.'));

        $path = $product->artifact_path;

        abort_unless(
            str_starts_with($path, 'products/') && ! str_contains($path, '..') && ! str_contains($path, '\\') && ! str_contains($path, "\0"),
            404,
            __('Release artifact path is invalid.'),
        );

        $diskName = $product->artifact_disk ?: 'local';
        $disk = Storage::disk($diskName);

        abort_unless($disk->exists($path), 404, __('Release artifact file could not be located.'));

        if ($diskName === 'local') {
            $baseDir = realpath($disk->path('products'));
            $rawTarget = $disk->path($path);
            $realTarget = $baseDir !== false && ! is_link($rawTarget) ? realpath($rawTarget) : false;

            abort_unless(
                $baseDir !== false && $realTarget !== false && str_starts_with($realTarget, $baseDir.DIRECTORY_SEPARATOR) && is_file($realTarget),
                404,
                __('Release artifact path is invalid.'),
            );
        }

        $entitlement->forceFill([
            'downloads_count' => $entitlement->downloads_count + 1,
            'last_downloaded_at' => now(),
        ])->save();

        Product::query()->whereKey($product->id)->increment('downloads_count');

        $rawName = $product->artifact_name ?: basename($path);
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', basename($rawName)) ?: 'release-artifact.zip';
        $safeName = ltrim($safeName, '.');
        if ($safeName === '') {
            $safeName = 'release-artifact.zip';
        }

        return $disk->download($path, $safeName, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
