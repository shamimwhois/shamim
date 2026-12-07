<?php

namespace App\Http\Controllers\Portfolio;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CvDownloadController extends Controller
{
    public function __invoke(Request $request, SiteSettings $settings): StreamedResponse|RedirectResponse
    {
        $mode = $settings->cvMode();

        if ($mode === 'hidden') {
            abort(404);
        }

        /** @var User|null $actor */
        $actor = $request->user('web') ?? $request->user('sanctum');
        $isAdminPreview = $request->boolean('preview') && $actor !== null && $actor->isAdmin();

        if ($mode === 'uploaded' && $settings->hasUploadedCv()) {
            $path = (string) $settings->cvFilePath();

            abort_unless(
                str_starts_with($path, 'cv/') && ! str_contains($path, '..'),
                404,
            );

            $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', basename($settings->cvFileName())) ?: 'CV.pdf';
            if (! str_ends_with(strtolower($safeName), '.pdf')) {
                $safeName .= '.pdf';
            }

            if (! $isAdminPreview) {
                $settings->incrementCvDownloads();
            }

            return Storage::disk('local')->download($path, $safeName, [
                'Content-Type' => 'application/pdf',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => 'sandbox',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        if ($mode === 'external') {
            $url = $settings->cvExternalUrl();

            if ($url !== null && str_starts_with($url, 'https://')) {
                if (! $isAdminPreview) {
                    $settings->incrementCvDownloads();
                }

                return redirect()->away($url);
            }
        }

        return redirect()->route('resume');
    }
}
