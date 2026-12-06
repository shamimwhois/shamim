<?php

use App\Http\Controllers\Api\V1\Admin\InquiryController as AdminInquiryController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\OverviewController as AdminOverviewController;
use App\Http\Controllers\Api\V1\Admin\PaymentGatewayController as AdminPaymentGatewayController;
use App\Http\Controllers\Api\V1\Admin\RbacController as AdminRbacController;
use App\Http\Controllers\Api\V1\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BlogController;
use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\CommerceController;
use App\Http\Controllers\Api\V1\Dashboard\CommentModerationController;
use App\Http\Controllers\Api\V1\Dashboard\PostController as DashboardPostController;
use App\Http\Controllers\Api\V1\Dashboard\TaxonomyController;
use App\Http\Controllers\Api\V1\MarketplaceController;
use App\Http\Controllers\Api\V1\PortfolioController;
use App\Http\Controllers\Api\V1\SellerController;
use App\Http\Controllers\Api\V1\WorkspaceOverviewController;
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
    | Authentication & Password Recovery (Sanctum Cookie + Bearer Token)
    |--------------------------------------------------------------------------
    */
    Route::prefix('auth')->middleware('throttle:auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])->name('api.v1.auth.register');
        Route::post('/login', [AuthController::class, 'login'])->name('api.v1.auth.login');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('api.v1.auth.forgot-password');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('api.v1.auth.reset-password');
    });

    /*
    |--------------------------------------------------------------------------
    | Authenticated Account, Cart, Orders & Unified RBAC Workspace
    |--------------------------------------------------------------------------
    */
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::get('/workspace/overview', WorkspaceOverviewController::class)->name('api.v1.workspace.overview');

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

        // Publishing & Editorial Workspace
        Route::prefix('dashboard')->group(function (): void {
            Route::get('/overview', [DashboardPostController::class, 'overview'])->name('api.v1.dashboard.overview');

            Route::get('/posts', [DashboardPostController::class, 'index'])->name('api.v1.dashboard.posts.index');
            Route::post('/posts', [DashboardPostController::class, 'store'])
                ->middleware('permission:post:create')
                ->name('api.v1.dashboard.posts.store');
            Route::get('/posts/{post:id}', [DashboardPostController::class, 'show'])->name('api.v1.dashboard.posts.show');
            Route::put('/posts/{post:id}', [DashboardPostController::class, 'update'])->name('api.v1.dashboard.posts.update');
            Route::post('/posts/{post:id}/publish', [DashboardPostController::class, 'publish'])
                ->middleware('permission:post:publish')
                ->name('api.v1.dashboard.posts.publish');
            Route::post('/posts/{post:id}/unpublish', [DashboardPostController::class, 'unpublish'])
                ->middleware('permission:post:publish')
                ->name('api.v1.dashboard.posts.unpublish');
            Route::post('/posts/{post:id}/archive', [DashboardPostController::class, 'archive'])->name('api.v1.dashboard.posts.archive');
            Route::delete('/posts/{post:id}', [DashboardPostController::class, 'destroy'])->name('api.v1.dashboard.posts.destroy');

            Route::post('/editor/preview', [DashboardPostController::class, 'preview'])->name('api.v1.dashboard.editor.preview');
            Route::prefix('/editor/ai')->middleware('permission:post:create')->group(function (): void {
                Route::get('/capabilities', [EditorAiController::class, 'capabilities'])->name('editor.ai.capabilities');
                Route::post('/preview', [EditorAiController::class, 'preview'])->name('editor.ai.preview');

                Route::middleware(['permission:post:publish', 'throttle:editor-ai'])->group(function (): void {
                    Route::post('/generate', [EditorAiController::class, 'generate'])->name('editor.ai.generate');
                    Route::post('/correct', [EditorAiController::class, 'correct'])->name('editor.ai.correct');
                    Route::post('/image-prompt', [EditorAiController::class, 'imagePrompt'])->name('editor.ai.image-prompt');
                    Route::post('/image', [EditorAiController::class, 'generateImage'])
                        ->middleware('throttle:editor-ai-image')
                        ->name('editor.ai.image');
                });
            });

            Route::middleware('permission:comment:moderate')->group(function (): void {
                Route::get('/comments', [CommentModerationController::class, 'index'])->name('api.v1.dashboard.comments.index');
                Route::post('/comments/{comment}/approve', [CommentModerationController::class, 'approve'])->name('api.v1.dashboard.comments.approve');
                Route::post('/comments/{comment}/reject', [CommentModerationController::class, 'reject'])->name('api.v1.dashboard.comments.reject');
                Route::delete('/comments/{comment}', [CommentModerationController::class, 'destroy'])->name('api.v1.dashboard.comments.destroy');
            });

            Route::get('/taxonomy', [TaxonomyController::class, 'index'])->name('api.v1.dashboard.taxonomy.index');
            Route::middleware('permission:taxonomy:manage')->group(function (): void {
                Route::post('/categories', [TaxonomyController::class, 'storeCategory'])->name('api.v1.dashboard.categories.store');
                Route::delete('/categories/{category:id}', [TaxonomyController::class, 'destroyCategory'])->name('api.v1.dashboard.categories.destroy');
                Route::post('/tags', [TaxonomyController::class, 'storeTag'])->name('api.v1.dashboard.tags.store');
                Route::delete('/tags/{tag:id}', [TaxonomyController::class, 'destroyTag'])->name('api.v1.dashboard.tags.destroy');
                Route::post('/product-categories', [TaxonomyController::class, 'storeProductCategory'])->name('api.v1.dashboard.product-categories.store');
                Route::delete('/product-categories/{productCategory:id}', [TaxonomyController::class, 'destroyProductCategory'])->name('api.v1.dashboard.product-categories.destroy');
            });
        });

        // Unified Storefront Packages & Review Queue (Seller + Admin)
        Route::prefix('seller')->middleware('permission:product:create')->group(function (): void {
            Route::get('/overview', [SellerController::class, 'overview'])->name('api.v1.seller.overview');
            Route::get('/products', [SellerController::class, 'products'])->name('api.v1.seller.products.index');
            Route::post('/products', [SellerController::class, 'storeProduct'])->name('api.v1.seller.products.store');
            Route::get('/products/{product:id}', [SellerController::class, 'showProduct'])->name('api.v1.seller.products.show');
            Route::post('/products/{product:id}', [SellerController::class, 'updateProduct'])->name('api.v1.seller.products.update');
            Route::put('/products/{product:id}', [SellerController::class, 'updateProduct']);
            Route::post('/products/{product:id}/review', [SellerController::class, 'reviewProduct'])
                ->middleware('permission:product:review')
                ->name('api.v1.seller.products.review');
            Route::delete('/products/{product:id}', [SellerController::class, 'destroyProduct'])->name('api.v1.seller.products.destroy');
        });

        // Platform Governance & RBAC Rules Console
        Route::prefix('admin')->middleware('permission:admin:access')->group(function (): void {
            Route::get('/overview', AdminOverviewController::class)->name('api.v1.admin.overview');

            Route::middleware('permission:user:manage')->group(function (): void {
                Route::get('/users', [AdminUserController::class, 'index'])->name('api.v1.admin.users.index');
                Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])
                    ->middleware('permission:role:manage')
                    ->name('api.v1.admin.users.role');
                Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('api.v1.admin.users.destroy');
            });

            Route::middleware('permission:role:manage')->group(function (): void {
                Route::get('/rbac', [AdminRbacController::class, 'index'])->name('api.v1.admin.rbac.index');
                Route::put('/rbac/roles/{role}', [AdminRbacController::class, 'updateRole'])->name('api.v1.admin.rbac.roles.update');
                Route::post('/rbac/reset', [AdminRbacController::class, 'reset'])->name('api.v1.admin.rbac.reset');
            });

            Route::middleware('permission:sale:view-any')->group(function (): void {
                Route::get('/orders', [AdminOrderController::class, 'index'])->name('api.v1.admin.orders.index');
                Route::post('/orders/{order:order_number}/verify-manual', [AdminOrderController::class, 'verifyManual'])
                    ->middleware('permission:order:manage')
                    ->name('api.v1.admin.orders.verify');
                Route::post('/orders/{order:order_number}/refund', [AdminOrderController::class, 'refund'])
                    ->middleware('permission:refund:process')
                    ->name('api.v1.admin.orders.refund');
                Route::post('/orders/{order:order_number}/cancel', [AdminOrderController::class, 'cancel'])
                    ->middleware('permission:order:manage')
                    ->name('api.v1.admin.orders.cancel');
            });

            Route::middleware('permission:payment:configure')->group(function (): void {
                Route::get('/payments', [AdminPaymentGatewayController::class, 'index'])->name('api.v1.admin.payments.index');
                Route::put('/payments/{driver}', [AdminPaymentGatewayController::class, 'update'])->name('api.v1.admin.payments.update');
            });

            Route::middleware('permission:inquiry:manage')->group(function (): void {
                Route::get('/inquiries', [AdminInquiryController::class, 'index'])->name('api.v1.admin.inquiries.index');
                Route::patch('/inquiries/{inquiry}', [AdminInquiryController::class, 'update'])->name('api.v1.admin.inquiries.update');
                Route::delete('/inquiries/{inquiry}', [AdminInquiryController::class, 'destroy'])->name('api.v1.admin.inquiries.destroy');
            });

            Route::middleware('permission:settings:manage')->group(function (): void {
                Route::get('/settings', [AdminSettingsController::class, 'show'])->name('api.v1.admin.settings.show');
                Route::put('/settings', [AdminSettingsController::class, 'update'])->name('api.v1.admin.settings.update');
                Route::post('/settings/cv', [AdminSettingsController::class, 'uploadCv'])->name('api.v1.admin.settings.cv.upload');
                Route::delete('/settings/cv', [AdminSettingsController::class, 'deleteCv'])->name('api.v1.admin.settings.cv.delete');
            });
        });
    });
});
