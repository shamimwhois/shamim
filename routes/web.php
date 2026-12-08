<?php

use App\Http\Controllers\Api\V1\Admin\MediaController as PublicMediaController;
use App\Http\Controllers\Api\V1\MobileAppController;
use App\Http\Controllers\Commerce\InvoiceController;
use App\Http\Controllers\Commerce\ProductDownloadController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\OgImageController;
use App\Http\Controllers\Payments\PaymentCallbackController;
use App\Http\Controllers\Payments\PaymentWebhookController;
use App\Http\Controllers\Portfolio\CvDownloadController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SpaController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Server-Rendered Technical Endpoints (XML, OG Cards, Downloads, Invoices, Webhooks)
|--------------------------------------------------------------------------
*/

Route::get('/feed.xml', FeedController::class)->name('feed');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', RobotsController::class)->name('robots');
Route::get('/.well-known/assetlinks.json', static function () {
    return response()->json([
        [
            'relation' => [
                'delegate_permission/common.handle_all_urls',
                'delegate_permission/common.get_login_creds',
            ],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => 'com.shamimstack.devfolio',
                'sha256_cert_fingerprints' => [
                    'F1:13:DA:A4:5A:AA:91:49:19:5F:EE:1F:A3:52:26:9E:EE:09:5A:10:1C:ED:79:BA:86:F4:4E:04:6E:E5:AB:18',
                ],
            ],
        ],
    ], 200, ['Cache-Control' => 'public, max-age=3600']);
})->name('well-known.assetlinks');
Route::get('/og/{type}/{slug}.png', OgImageController::class)
    ->where(['type' => 'page|post|product', 'slug' => '[A-Za-z0-9._-]+'])
    ->name('og.image');
Route::get('/media/{filename}', [PublicMediaController::class, 'serve'])
    ->where('filename', '[A-Za-z0-9._-]+')
    ->name('media.serve');
Route::get('/cv/download', CvDownloadController::class)->name('cv.download');
Route::get('/download/android', [MobileAppController::class, 'downloadAndroid'])
    ->middleware('throttle:60,1')
    ->name('mobile.android.download');
Route::permanentRedirect('/feed', '/social');
Route::redirect('/orders', '/dashboard/orders', 302);

Route::middleware('auth:sanctum,web')->group(function (): void {
    Route::get('/orders/{order:order_number}/invoice', [InvoiceController::class, 'show'])->name('orders.invoice');
    Route::get('/orders/{order:order_number}/invoice/download', [InvoiceController::class, 'download'])->name('orders.invoice.download');
    Route::get('/downloads/{entitlement}', ProductDownloadController::class)->name('downloads.show');
});

Route::post('/webhooks/payments/{driver}', PaymentWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.payments');

Route::post('/webhooks/telegram', TelegramWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.telegram');

Route::match(['get', 'post'], '/payments/callback/{driver}', PaymentCallbackController::class)
    ->middleware('throttle:30,1')
    ->name('payments.callback');

/*
|--------------------------------------------------------------------------
| Named SPA Routes (Consumed by Sitemap, RSS, Payment Callbacks, CV Links)
|--------------------------------------------------------------------------
*/

Route::get('/', SpaController::class)->name('home');
Route::get('/about', SpaController::class)->name('about');
Route::get('/resume', SpaController::class)->name('resume');
Route::get('/reviews', SpaController::class)->name('reviews.index');
Route::get('/download', SpaController::class)->name('download.index');
Route::get('/privacy', SpaController::class)->name('privacy.index');
Route::get('/social', SpaController::class)->name('social.index');
Route::get('/blog', SpaController::class)->name('blog.index');
Route::get('/blog/{post:slug}', SpaController::class)->name('blog.show');
Route::get('/marketplace', SpaController::class)->name('marketplace.index');
Route::get('/marketplace/{product:slug}', SpaController::class)->name('marketplace.show');
Route::get('/checkout/{order:order_number}', SpaController::class)->name('checkout.order');
Route::get('/dashboard/orders', SpaController::class)->name('dashboard.orders');
Route::get('/login', SpaController::class)->name('login');
Route::get('/register', SpaController::class)->name('register');

/*
|--------------------------------------------------------------------------
| React 19 + TypeScript Single-Page Application Fallback
|--------------------------------------------------------------------------
*/

Route::get('/{path}', SpaController::class)
    ->where('path', '^(?!api(?:/|$)|webhooks(?:/|$)|payments/callback(?:/|$)|og(?:/|$)|media(?:/|$)|orders/[^/]+/invoice(?:/|$)|downloads(?:/|$)|up(?:/|$)|storage(?:/|$)|build(?:/|$)).*$')
    ->name('spa.fallback');
