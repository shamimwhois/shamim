<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Product;
use App\Services\PortfolioContentService;
use App\Services\SiteSettings;
use App\Support\ContentCache;
use Illuminate\Http\Response;

/**
 * Generates cached 1200x630 editorial PNG OpenGraph social cards when GD is available,
 * gracefully falling back to the verified static `public/og-image.png` otherwise.
 */
class OgImageController extends Controller
{
    public function __invoke(
        string $type,
        string $slug,
        PortfolioContentService $portfolio,
        SiteSettings $settings,
    ): Response {
        [$eyebrow, $headline, $footer] = $this->resolveCardCopy($type, $slug, $portfolio, $settings);

        $cacheKey = 'og.png.'.sha1("{$type}|{$slug}|{$eyebrow}|{$headline}|{$footer}");

        $binary = ContentCache::flexible($cacheKey, 3600, 86400, function () use ($eyebrow, $headline, $footer): string {
            if (extension_loaded('gd') && function_exists('imagecreatetruecolor')) {
                return $this->renderGdPng($eyebrow, $headline, $footer);
            }

            $staticPath = public_path('og-image.png');
            if (is_file($staticPath)) {
                $contents = file_get_contents($staticPath);
                if (is_string($contents)) {
                    return $contents;
                }
            }

            // Minimal valid 1x1 dark PNG fallback if static asset missing.
            return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        });

        return response($binary, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400, stale-while-revalidate=86400',
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveCardCopy(
        string $type,
        string $slug,
        PortfolioContentService $portfolio,
        SiteSettings $settings,
    ): array {
        $profile = $portfolio->profile();
        $brand = $settings->brandName();

        if ($type === 'post') {
            $post = Post::query()->published()->where('slug', $slug)->select(['title', 'reading_time'])->first();
            if ($post !== null) {
                return [
                    'ENGINEERING ARTICLE',
                    $post->title,
                    "{$profile->name} · {$post->reading_time} min read · {$brand}",
                ];
            }
        }

        if ($type === 'product') {
            $product = Product::query()->published()->where('slug', $slug)->select(['name', 'tagline', 'version'])->first();
            if ($product !== null) {
                return [
                    "LARAVEL PACKAGE · v{$product->version}",
                    $product->name,
                    mb_strimwidth($product->tagline, 0, 72, '…'),
                ];
            }
        }

        $page = $portfolio->seoPage($slug);

        return [
            strtoupper($brand).' · '.$profile->years_of_experience.'+ YEARS',
            $page !== null ? $page->title : "{$profile->name} — {$profile->role}",
            $profile->location.' · '.$profile->work_preference,
        ];
    }

    private function renderGdPng(string $eyebrow, string $headline, string $footer): string
    {
        $w = 1200;
        $h = 630;
        $img = imagecreatetruecolor($w, $h);
        if ($img === false) {
            return '';
        }

        $bg = (int) imagecolorallocate($img, 12, 17, 25);
        $panel = (int) imagecolorallocate($img, 18, 25, 36);
        $border = (int) imagecolorallocate($img, 38, 49, 66);
        $accent = (int) imagecolorallocate($img, 16, 185, 129);
        $ink = (int) imagecolorallocate($img, 241, 245, 249);
        $muted = (int) imagecolorallocate($img, 148, 163, 184);

        imagefill($img, 0, 0, $bg);
        imagefilledrectangle($img, 56, 56, $w - 56, $h - 56, $panel);
        imagerectangle($img, 56, 56, $w - 56, $h - 56, $border);
        imagefilledrectangle($img, 56, 56, $w - 56, 64, $accent);

        imagestring($img, 5, 96, 110, strtoupper(mb_strimwidth($eyebrow, 0, 60, '')), $accent);

        $wrapped = explode("\n", wordwrap(mb_strimwidth($headline, 0, 140, '…'), 42, "\n", true));
        $y = 180;
        foreach (array_slice($wrapped, 0, 4) as $line) {
            imagestring($img, 5, 96, $y, $line, $ink);
            $y += 42;
        }

        imageline($img, 96, $h - 140, $w - 96, $h - 140, $border);
        imagestring($img, 4, 96, $h - 110, mb_strimwidth($footer, 0, 90, '…'), $muted);

        ob_start();
        imagepng($img, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }
}
