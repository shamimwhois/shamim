<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BlogController;
use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\CommerceController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\MarketplaceController;
use App\Http\Controllers\Api\V1\PortfolioController;
use App\Http\Controllers\Api\V1\SellerController;
use App\Http\Controllers\Editor\EditorAiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function (): void {
    /*
    |--------------------------------------------------------------------------
    | Health & SPA Bootstrap
    |--------------------------------------------------------------------------
    */
    Route::get('/health', [BootstrapController::class, 'health'])->name('api.v1.health');
    Route::get('/bootstrap', [BootstrapController::class, 'bootstrap'])->name('api.v1.bootstrap');

    /*
    |--------------------------------------------------------------------------
    | Public Portfolio, Social Hub, Blog & Marketplace
    |--------------------------------------------------------------------------
    */
    Route::get('/portfolio', [PortfolioController::class, 'show'])->name('api.v1.portfolio');
    Route::get('/social', [PortfolioController::class, 'social'])->name('api.v1.social');
    Route::post('/inquiries', [PortfolioController::class, 'storeInquiry'])
        ->middleware('throttle:public-writes')
        ->name('api.v1.inquiries.store');

    Route::get('/posts', [BlogController::class, 'index'])->name('api.v1.posts.index');
    Route::get('/posts/{post:slug}', [BlogController::class, 'show'])->name('api.v1.posts.show');

    Route::get('/products', [MarketplaceController::class, 'index'])->name('api.v1.products.index');
    Route::get('/products/{product:slug}', [MarketplaceController::class, 'show'])->name('api.v1.products.show');
    Route::get('/gateways', [CommerceController::class, 'gateways'])->name('api.v1.gateways.index');

    /*
    |--------------------------------------------------------------------------
    | Authentication (Sanctum SPA Cookie + Bearer Token)
    |--------------------------------------------------------------------------
    */
    Route::prefix('auth')->middleware('throttle:auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])->name('api.v1.auth.register');
        Route::post('/login', [AuthController::class, 'login'])->name('api.v1.auth.login');
    });

    /*
    |--------------------------------------------------------------------------
    | Authenticated Account, Cart, Orders & Workspaces
    |--------------------------------------------------------------------------
    */
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::post('/posts/{post:slug}/comments', [BlogController::class, 'storeComment'])
            ->middleware('throttle:public-writes')
            ->name('api.v1.posts.comments.store');

        // Account Settings & Sanctum Personal Access Tokens
        Route::prefix('account')->group(function (): void {
            Route::put('/profile', [AuthController::class, 'updateProfile'])->name('api.v1.account.profile');
            Route::put('/password', [AuthController::class, 'updatePassword'])->name('api.v1.account.password');
            Route::get('/tokens', [AuthController::class, 'listTokens'])->name('api.v1.account.tokens.index');
            Route::post('/tokens', [AuthController::class, 'createToken'])->name('api.v1.account.tokens.store');
            Route::delete('/tokens/{tokenId}', [AuthController::class, 'revokeToken'])
                ->whereNumber('tokenId')
                ->name('api.v1.account.tokens.destroy');
            Route::delete('/', [AuthController::class, 'destroyAccount'])->name('api.v1.account.destroy');
        });

        // Buyer Commerce (Cart, Orders, Real Payments)
        Route::get('/cart', [CommerceController::class, 'cart'])->name('api.v1.cart.index');
        Route::post('/cart', [CommerceController::class, 'addToCart'])->name('api.v1.cart.store');
        Route::delete('/cart/{product:id}', [CommerceController::class, 'removeFromCart'])->name('api.v1.cart.destroy');
        Route::delete('/cart', [CommerceController::class, 'clearCart'])->name('api.v1.cart.clear');

        Route::get('/orders', [CommerceController::class, 'orders'])->name('api.v1.orders.index');
        Route::post('/orders', [CommerceController::class, 'createOrder'])->name('api.v1.orders.store');
        Route::get('/orders/{order:order_number}', [CommerceController::class, 'showOrder'])->name('api.v1.orders.show');
        Route::post('/orders/{order:order_number}/pay', [CommerceController::class, 'initiatePayment'])->name('api.v1.orders.pay');
        Route::post('/orders/{order:order_number}/cancel', [CommerceController::class, 'cancelOrder'])->name('api.v1.orders.cancel');

        // Author Dashboard Workspace
        Route::prefix('dashboard')->group(function (): void {
            Route::get('/overview', [DashboardController::class, 'overview'])->name('api.v1.dashboard.overview');

            Route::get('/posts', [DashboardController::class, 'posts'])->name('api.v1.dashboard.posts.index');
            Route::post('/posts', [DashboardController::class, 'storePost'])
                ->middleware('permission:post:create')
                ->name('api.v1.dashboard.posts.store');
            Route::get('/posts/{post:id}', [DashboardController::class, 'showPost'])->name('api.v1.dashboard.posts.show');
            Route::put('/posts/{post:id}', [DashboardController::class, 'updatePost'])->name('api.v1.dashboard.posts.update');
            Route::post('/posts/{post:id}/publish', [DashboardController::class, 'publishPost'])
                ->middleware('permission:post:publish')
                ->name('api.v1.dashboard.posts.publish');
            Route::post('/posts/{post:id}/unpublish', [DashboardController::class, 'unpublishPost'])
                ->middleware('permission:post:publish')
                ->name('api.v1.dashboard.posts.unpublish');
            Route::post('/posts/{post:id}/archive', [DashboardController::class, 'archivePost'])->name('api.v1.dashboard.posts.archive');
            Route::delete('/posts/{post:id}', [DashboardController::class, 'destroyPost'])->name('api.v1.dashboard.posts.destroy');

            Route::post('/editor/preview', [DashboardController::class, 'previewMarkdown'])->name('api.v1.dashboard.editor.preview');
            Route::prefix('/editor/ai')->middleware('permission:post:create')->group(function (): void {
                Route::get('/capabilities', [EditorAiController::class, 'capabilities'])->name('editor.ai.capabilities');
                Route::post('/preview', [EditorAiController::class, 'preview'])->name('editor.ai.preview');

                Route::middleware('permission:post:publish')->group(function (): void {
                    Route::post('/generate', [EditorAiController::class, 'generate'])->name('editor.ai.generate');
                    Route::post('/correct', [EditorAiController::class, 'correct'])->name('editor.ai.correct');
                    Route::post('/image-prompt', [EditorAiController::class, 'imagePrompt'])->name('editor.ai.image-prompt');
                    Route::post('/image', [EditorAiController::class, 'generateImage'])->name('editor.ai.image');
                });
            });

            Route::middleware('permission:comment:moderate')->group(function (): void {
                Route::get('/comments', [DashboardController::class, 'comments'])->name('api.v1.dashboard.comments.index');
                Route::post('/comments/{comment}/approve', [DashboardController::class, 'approveComment'])->name('api.v1.dashboard.comments.approve');
                Route::post('/comments/{comment}/reject', [DashboardController::class, 'rejectComment'])->name('api.v1.dashboard.comments.reject');
                Route::delete('/comments/{comment}', [DashboardController::class, 'destroyComment'])->name('api.v1.dashboard.comments.destroy');
            });

            Route::get('/taxonomy', [DashboardController::class, 'taxonomy'])->name('api.v1.dashboard.taxonomy.index');
            Route::middleware('permission:taxonomy:manage')->group(function (): void {
                Route::post('/categories', [DashboardController::class, 'storeCategory'])->name('api.v1.dashboard.categories.store');
                Route::delete('/categories/{category:id}', [DashboardController::class, 'destroyCategory'])->name('api.v1.dashboard.categories.destroy');
                Route::post('/tags', [DashboardController::class, 'storeTag'])->name('api.v1.dashboard.tags.store');
                Route::delete('/tags/{tag:id}', [DashboardController::class, 'destroyTag'])->name('api.v1.dashboard.tags.destroy');
            });
        });

        // Seller Workspace
        Route::prefix('seller')->middleware('permission:product:create')->group(function (): void {
            Route::get('/overview', [SellerController::class, 'overview'])->name('api.v1.seller.overview');
            Route::get('/products', [SellerController::class, 'products'])->name('api.v1.seller.products.index');
            Route::post('/products', [SellerController::class, 'storeProduct'])->name('api.v1.seller.products.store');
            Route::get('/products/{product:id}', [SellerController::class, 'showProduct'])->name('api.v1.seller.products.show');
            Route::post('/products/{product:id}', [SellerController::class, 'updateProduct'])->name('api.v1.seller.products.update');
            Route::put('/products/{product:id}', [SellerController::class, 'updateProduct']);
            Route::delete('/products/{product:id}', [SellerController::class, 'destroyProduct'])->name('api.v1.seller.products.destroy');
        });

        // Admin Console
        Route::prefix('admin')->middleware('permission:admin:access')->group(function (): void {
            Route::get('/overview', [AdminController::class, 'overview'])->name('api.v1.admin.overview');

            Route::middleware('permission:user:manage')->group(function (): void {
                Route::get('/users', [AdminController::class, 'users'])->name('api.v1.admin.users.index');
                Route::patch('/users/{user}/role', [AdminController::class, 'updateUserRole'])
                    ->middleware('permission:role:manage')
                    ->name('api.v1.admin.users.role');
                Route::delete('/users/{user}', [AdminController::class, 'destroyUser'])->name('api.v1.admin.users.destroy');
            });

            Route::middleware('permission:sale:view-any')->group(function (): void {
                Route::get('/orders', [AdminController::class, 'orders'])->name('api.v1.admin.orders.index');
                Route::post('/orders/{order:order_number}/verify-manual', [AdminController::class, 'verifyManualOrder'])->name('api.v1.admin.orders.verify');
                Route::post('/orders/{order:order_number}/refund', [AdminController::class, 'refundOrder'])
                    ->middleware('permission:refund:process')
                    ->name('api.v1.admin.orders.refund');
                Route::post('/orders/{order:order_number}/cancel', [AdminController::class, 'cancelOrder'])->name('api.v1.admin.orders.cancel');
            });

            Route::middleware('permission:payment:configure')->group(function (): void {
                Route::get('/payments', [AdminController::class, 'payments'])->name('api.v1.admin.payments.index');
                Route::put('/payments/{driver}', [AdminController::class, 'updatePaymentGateway'])->name('api.v1.admin.payments.update');
            });

            Route::get('/inquiries', [AdminController::class, 'inquiries'])->name('api.v1.admin.inquiries.index');
            Route::patch('/inquiries/{inquiry}', [AdminController::class, 'updateInquiry'])->name('api.v1.admin.inquiries.update');
            Route::delete('/inquiries/{inquiry}', [AdminController::class, 'destroyInquiry'])->name('api.v1.admin.inquiries.destroy');

            Route::get('/settings', [AdminController::class, 'settings'])->name('api.v1.admin.settings.show');
            Route::put('/settings', [AdminController::class, 'updateSettings'])->name('api.v1.admin.settings.update');
            Route::post('/settings/cv', [AdminController::class, 'uploadCv'])->name('api.v1.admin.settings.cv.upload');
            Route::delete('/settings/cv', [AdminController::class, 'deleteCv'])->name('api.v1.admin.settings.cv.delete');
        });
    });
});
