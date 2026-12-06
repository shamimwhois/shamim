<?php

use App\Enums\AccountPermission;
use App\Http\Controllers\Commerce\InvoiceController;
use App\Http\Controllers\Commerce\ProductDownloadController;
use App\Http\Controllers\Editor\EditorAiController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\Payments\PaymentCallbackController;
use App\Http\Controllers\Payments\PaymentWebhookController;
use App\Http\Controllers\Portfolio\CvDownloadController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
*/

Route::livewire('/', 'pages::home')->name('home');

Route::livewire('blog', 'pages::blog.index')->name('blog.index');
Route::livewire('blog/{post:slug}', 'pages::blog.show')->name('blog.show');

Route::livewire('about', 'pages::about')->name('about');
Route::livewire('resume', 'pages::resume')->name('resume');
Route::get('cv/download', CvDownloadController::class)
    ->middleware('throttle:30,1')
    ->name('cv.download');

Route::livewire('social', 'pages::social')->name('social.index');
Route::redirect('feed', '/social', 301)->name('feed.index');

Route::livewire('marketplace', 'pages::marketplace.index')->name('marketplace.index');
Route::livewire('marketplace/{package}', 'pages::marketplace.show')->name('marketplace.show');

/*
| Feeds and machine-readable endpoints.
*/
Route::get('feed.xml', FeedController::class)->name('feed');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('robots.txt', RobotsController::class);

/*
| Payment webhooks (CSRF-exempt POST, cryptographically verified per driver)
| and hosted MFS redirect callbacks (bKash / Nagad server-to-server verified).
*/
Route::post('webhooks/payments/{driver}', PaymentWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('webhooks.payments');

Route::get('payments/callback/{driver}', PaymentCallbackController::class)
    ->whereIn('driver', ['bkash', 'nagad'])
    ->middleware('throttle:60,1')
    ->name('payments.callback');

/*
|--------------------------------------------------------------------------
| Role dashboards
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::livewire('/', 'pages::dashboard.index')->name('index');

    Route::livewire('posts', 'pages::dashboard.posts.index')->name('posts.index');
    Route::livewire('posts/create', 'pages::dashboard.posts.edit')->name('posts.create');
    Route::livewire('posts/{post:id}/edit', 'pages::dashboard.posts.edit')->name('posts.edit');
    Route::livewire('comments', 'pages::dashboard.comments')->name('comments');
    Route::livewire('taxonomy', 'pages::dashboard.taxonomy')
        ->middleware('permission:'.AccountPermission::ManageTaxonomy->value)
        ->name('taxonomy');

    Route::livewire('orders', 'pages::dashboard.orders')->name('orders');
});

/*
| Customer checkout, cart, invoices & protected digital downloads.
*/
Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('cart', 'pages::commerce.cart')->name('cart.index');
    Route::livewire('checkout', 'pages::commerce.checkout')->name('checkout.index');
    Route::livewire('checkout/order/{order:order_number}', 'pages::commerce.checkout')->name('checkout.order');

    Route::get('orders/{order:order_number}/invoice', [InvoiceController::class, 'show'])
        ->name('orders.invoice');
    Route::get('orders/{order:order_number}/invoice/download', [InvoiceController::class, 'download'])
        ->name('orders.invoice.download');

    Route::get('downloads/{entitlement}', ProductDownloadController::class)
        ->middleware('throttle:30,1')
        ->name('downloads.show');
});

/*
| Seller Studio.
*/
Route::middleware(['auth', 'verified', 'permission:'.AccountPermission::CreateProduct->value])
    ->prefix('seller')
    ->name('seller.')
    ->group(function () {
        Route::livewire('dashboard', 'pages::seller.dashboard')->name('dashboard');
        Route::livewire('products', 'pages::seller.products')->name('products.index');
        Route::livewire('products/create', 'pages::seller.product-edit')->name('products.create');
        Route::livewire('products/{product:id}/edit', 'pages::seller.product-edit')->name('products.edit');
    });

/*
| Admin Console.
*/
Route::middleware(['auth', 'verified', 'permission:'.AccountPermission::AccessAdminPanel->value])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::livewire('dashboard', 'pages::admin.dashboard')->name('dashboard');
        Route::livewire('users', 'pages::admin.users')
            ->middleware('permission:'.AccountPermission::ManageUsers->value)
            ->name('users');
        Route::livewire('orders', 'pages::admin.orders')
            ->middleware('permission:'.AccountPermission::ViewAnySales->value)
            ->name('orders');
        Route::livewire('settings', 'pages::admin.settings')
            ->name('settings');
        Route::livewire('settings/payments', 'pages::admin.payments')
            ->middleware('permission:'.AccountPermission::ConfigurePayments->value)
            ->name('payments');
        Route::livewire('inquiries', 'pages::admin.inquiries')
            ->name('inquiries');
    });

/*
|--------------------------------------------------------------------------
| Editor AI
|--------------------------------------------------------------------------
|
| JSON endpoints behind the rich text editor's AI features. They live under
| `/editor/ai` rather than inside `/dashboard` because the editor is mounted
| from the dashboard but is a self-contained widget, and because these are the
| only JSON endpoints in the app — one namespace makes that obvious at a glance.
|
| Every route requires `post:create`: reviewing text, generating drafts and
| generating images are all authoring operations. The throttle limits are
| deliberately tight because these endpoints spend real money on every call —
| the per-minute limit is what stops someone leaning on a keyboard shortcut
| from emptying an account. Image generation is throttled hardest.
|
*/

Route::middleware(['auth', 'verified', 'permission:'.AccountPermission::CreatePost->value])
    ->prefix('editor/ai')
    ->name('editor.ai.')
    ->group(function () {
        Route::get('capabilities', [EditorAiController::class, 'capabilities'])
            ->middleware('throttle:60,1')
            ->name('capabilities');

        Route::post('preview', [EditorAiController::class, 'preview'])
            ->middleware('throttle:120,1')
            ->name('preview');

        Route::middleware('permission:'.AccountPermission::PublishPost->value)->group(function () {
            Route::post('correct', [EditorAiController::class, 'correct'])
                ->middleware('throttle:20,1')
                ->name('correct');

            Route::post('generate', [EditorAiController::class, 'generate'])
                ->middleware('throttle:10,1')
                ->name('generate');

            Route::post('image-prompt', [EditorAiController::class, 'imagePrompt'])
                ->middleware('throttle:15,1')
                ->name('image-prompt');

            Route::post('image', [EditorAiController::class, 'generateImage'])
                ->middleware('throttle:5,1')
                ->name('image');
        });
    });

/*
|--------------------------------------------------------------------------
| Backward-compatible redirects
|--------------------------------------------------------------------------
|
| The role dashboards moved from nested paths to role-owned top-level spaces.
| These redirects keep existing bookmarks, external links, and any in-flight
| email working. 301 rather than 302 because the move is permanent — a search
| engine or browser is correct to cache it.
|
| The `team.dashboard` name is preserved as a redirect to `/dashboard`. It was
| the starter kit's team-scoped dashboard; with the team feature removed there
| is no team to scope by, but the name is still referenced in documentation and
| may be bookmarked, so it resolves rather than 404s.
|
*/

Route::redirect('dashboard/seller', '/seller/dashboard', 301)->name('dashboard.seller.redirect');
Route::redirect('dashboard/admin', '/admin/dashboard', 301)->name('dashboard.admin.redirect');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('teams/dashboard', '/dashboard', 301)->name('team.dashboard');
});

/*
| Authentication routes (login, register, password reset, two-factor, passkeys)
| are registered by Fortify. Their views live in resources/views/pages/auth.
*/

require __DIR__.'/settings.php';
