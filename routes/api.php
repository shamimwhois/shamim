<?php

use App\Http\Controllers\Api\V1\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Api\V1\Admin\AutomationController as AdminAutomationController;
use App\Http\Controllers\Api\V1\Admin\InquiryController as AdminInquiryController;
use App\Http\Controllers\Api\V1\Admin\MediaController as AdminMediaController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\OverviewController as AdminOverviewController;
use App\Http\Controllers\Api\V1\Admin\PaymentGatewayController as AdminPaymentGatewayController;
use App\Http\Controllers\Api\V1\Admin\PortfolioCmsController as AdminPortfolioCmsController;
use App\Http\Controllers\Api\V1\Admin\RbacController as AdminRbacController;
use App\Http\Controllers\Api\V1\Admin\ReportsController as AdminReportsController;
use App\Http\Controllers\Api\V1\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\V1\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Api\V1\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\V1\AssistantController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BlogController;
use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\CommerceController;
use App\Http\Controllers\Api\V1\CustomerReviewController;
use App\Http\Controllers\Api\V1\Dashboard\CommentModerationController;
use App\Http\Controllers\Api\V1\Dashboard\PostController as DashboardPostController;
use App\Http\Controllers\Api\V1\Dashboard\TaxonomyController;
use App\Http\Controllers\Api\V1\MarketplaceController;
use App\Http\Controllers\Api\V1\McpController;
use App\Http\Controllers\Api\V1\MobileAppController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PortfolioController;
use App\Http\Controllers\Api\V1\SellerController;
use App\Http\Controllers\Api\V1\TelegramMiniAppController;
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
    Route::get('/mobile/config', [MobileAppController::class, 'config'])->name('api.v1.mobile.config');
    Route::get('/mobile/release', [MobileAppController::class, 'release'])->name('api.v1.mobile.release');

    /*
    |--------------------------------------------------------------------------
    | Public Portfolio, Social Hub, Blog, Marketplace, AI Concierge & MCP
    |--------------------------------------------------------------------------
    */
    Route::get('/portfolio', [PortfolioController::class, 'show'])->name('api.v1.portfolio');
    Route::get('/social', [PortfolioController::class, 'social'])->name('api.v1.social');
    Route::post('/inquiries', [PortfolioController::class, 'storeInquiry'])
        ->middleware('throttle:public-writes')
        ->name('api.v1.inquiries.store');

    Route::get('/reviews', [CustomerReviewController::class, 'index'])->name('api.v1.reviews.index');
    Route::get('/reviews/invite/{token}', [CustomerReviewController::class, 'showInvite'])
        ->where('token', '[A-Fa-f0-9]+')
        ->name('api.v1.reviews.invite.show');
    Route::post('/reviews', [CustomerReviewController::class, 'store'])
        ->middleware('throttle:public-writes')
        ->name('api.v1.reviews.store');
    Route::post('/reviews/{review:public_id}/helpful', [CustomerReviewController::class, 'toggleHelpful'])
        ->middleware('throttle:public-writes')
        ->name('api.v1.reviews.helpful');

    Route::get('/posts', [BlogController::class, 'index'])->name('api.v1.posts.index');
    Route::get('/posts/{post:slug}', [BlogController::class, 'show'])->name('api.v1.posts.show');

    Route::get('/products', [MarketplaceController::class, 'index'])->name('api.v1.products.index');
    Route::get('/products/{product:slug}', [MarketplaceController::class, 'show'])->name('api.v1.products.show');
    Route::get('/gateways', [CommerceController::class, 'gateways'])->name('api.v1.gateways.index');

    Route::prefix('assistant')->group(function (): void {
        Route::get('/status', [AssistantController::class, 'status'])->name('api.v1.assistant.status');
        Route::post('/conversations', [AssistantController::class, 'createConversation'])
            ->middleware('throttle:public-writes')
            ->name('api.v1.assistant.conversations.store');
        Route::get('/conversations/{publicId}', [AssistantController::class, 'showConversation'])
            ->middleware('throttle:assistant-read')
            ->name('api.v1.assistant.conversations.show');
        Route::post('/conversations/{publicId}/messages', [AssistantController::class, 'sendMessage'])
            ->middleware('throttle:public-writes')
            ->name('api.v1.assistant.messages.store');
        Route::post('/conversations/{publicId}/messages/{messageId}/feedback', [AssistantController::class, 'submitFeedback'])
            ->whereNumber('messageId')
            ->middleware('throttle:public-writes')
            ->name('api.v1.assistant.messages.feedback');
        Route::post('/conversations/{publicId}/attachments', [AssistantController::class, 'uploadAttachment'])
            ->middleware('throttle:assistant-upload')
            ->name('api.v1.assistant.attachments.store');
        Route::post('/conversations/{publicId}/intake', [AssistantController::class, 'updateIntake'])
            ->middleware('throttle:public-writes')
            ->name('api.v1.assistant.intake.update');
        Route::post('/conversations/{publicId}/handoff', [AssistantController::class, 'approveHandoff'])
            ->middleware('throttle:public-writes')
            ->name('api.v1.assistant.handoff');
        Route::post('/conversations/{publicId}/presence', [AssistantController::class, 'updatePresence'])
            ->middleware('throttle:assistant-read')
            ->name('api.v1.assistant.presence');
    });

    Route::post('/mcp', McpController::class)
        ->middleware('throttle:api')
        ->name('api.v1.mcp');

    /*
    |--------------------------------------------------------------------------
    | Telegram Admin Mini App API (HMAC-SHA256 initData OR Admin Session)
    |--------------------------------------------------------------------------
    */
    Route::prefix('telegram-mini-app')->middleware('telegram.miniapp')->group(function (): void {
        Route::get('/bootstrap', [TelegramMiniAppController::class, 'bootstrap'])->name('api.v1.tma.bootstrap');
        Route::post('/sync', [TelegramMiniAppController::class, 'sync'])->name('api.v1.tma.sync');
        Route::post('/conversations/{conversation:public_id}/reply', [TelegramMiniAppController::class, 'reply'])->name('api.v1.tma.reply');
        Route::patch('/conversations/{conversation:public_id}/status', [TelegramMiniAppController::class, 'updateStatus'])->name('api.v1.tma.status');
        Route::put('/brain/entries/{entry}', [TelegramMiniAppController::class, 'moderateEntry'])->name('api.v1.tma.brain.moderate');
        Route::post('/brain/train', [TelegramMiniAppController::class, 'trainBrain'])->name('api.v1.tma.brain.train');
        Route::get('/attachments/{attachment:public_id}/download', [TelegramMiniAppController::class, 'downloadAttachment'])->name('api.v1.tma.attachments.download');
    });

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

        // Real-Time Push & In-App Notification Center (Web Workspace + Native Android)
        Route::prefix('notifications')->group(function (): void {
            Route::get('/', [NotificationController::class, 'index'])->name('api.v1.notifications.index');
            Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('api.v1.notifications.read_all');
            Route::post('/{notification}/read', [NotificationController::class, 'markRead'])->name('api.v1.notifications.read');
        });

        Route::post('/posts/{post:slug}/comments', [BlogController::class, 'storeComment'])
            ->middleware('throttle:public-writes')
            ->name('api.v1.posts.comments.store');

        // Account Settings, Active Sessions & Sanctum Personal Access Tokens
        Route::prefix('account')->group(function (): void {
            Route::put('/profile', [AuthController::class, 'updateProfile'])->name('api.v1.account.profile');
            Route::put('/password', [AuthController::class, 'updatePassword'])->name('api.v1.account.password');
            Route::get('/tokens', [AuthController::class, 'listTokens'])->name('api.v1.account.tokens.index');
            Route::post('/tokens', [AuthController::class, 'createToken'])->name('api.v1.account.tokens.store');
            Route::delete('/tokens/{tokenId}', [AuthController::class, 'revokeToken'])
                ->whereNumber('tokenId')
                ->name('api.v1.account.tokens.destroy');
            Route::get('/sessions', [AuthController::class, 'listSessions'])->name('api.v1.account.sessions.index');
            Route::delete('/sessions/{sessionId}', [AuthController::class, 'revokeSession'])->name('api.v1.account.sessions.destroy');
            Route::get('/devices', [MobileAppController::class, 'devices'])->name('api.v1.account.devices.index');
            Route::post('/devices', [MobileAppController::class, 'registerDevice'])->name('api.v1.account.devices.store');
            Route::delete('/devices/{device}', [MobileAppController::class, 'unregisterDevice'])->name('api.v1.account.devices.destroy');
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
            Route::post('/posts/{postId}/restore', [DashboardPostController::class, 'restore'])
                ->whereNumber('postId')
                ->name('api.v1.dashboard.posts.restore');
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
                Route::post('/comments/bulk', [CommentModerationController::class, 'bulk'])->name('api.v1.dashboard.comments.bulk');
                Route::post('/comments/{comment}/approve', [CommentModerationController::class, 'approve'])->name('api.v1.dashboard.comments.approve');
                Route::post('/comments/{comment}/reject', [CommentModerationController::class, 'reject'])->name('api.v1.dashboard.comments.reject');
                Route::delete('/comments/{comment}', [CommentModerationController::class, 'destroy'])->name('api.v1.dashboard.comments.destroy');
            });

            Route::get('/taxonomy', [TaxonomyController::class, 'index'])->name('api.v1.dashboard.taxonomy.index');
            Route::middleware('permission:taxonomy:manage')->group(function (): void {
                Route::post('/categories', [TaxonomyController::class, 'storeCategory'])->name('api.v1.dashboard.categories.store');
                Route::put('/categories/{category:id}', [TaxonomyController::class, 'updateCategory'])->name('api.v1.dashboard.categories.update');
                Route::delete('/categories/{category:id}', [TaxonomyController::class, 'destroyCategory'])->name('api.v1.dashboard.categories.destroy');
                Route::post('/tags', [TaxonomyController::class, 'storeTag'])->name('api.v1.dashboard.tags.store');
                Route::put('/tags/{tag:id}', [TaxonomyController::class, 'updateTag'])->name('api.v1.dashboard.tags.update');
                Route::delete('/tags/{tag:id}', [TaxonomyController::class, 'destroyTag'])->name('api.v1.dashboard.tags.destroy');
                Route::post('/product-categories', [TaxonomyController::class, 'storeProductCategory'])->name('api.v1.dashboard.product-categories.store');
                Route::put('/product-categories/{productCategory:id}', [TaxonomyController::class, 'updateProductCategory'])->name('api.v1.dashboard.product-categories.update');
                Route::delete('/product-categories/{productCategory:id}', [TaxonomyController::class, 'destroyProductCategory'])->name('api.v1.dashboard.product-categories.destroy');
                Route::post('/taxonomy/recount', [TaxonomyController::class, 'recount'])->name('api.v1.dashboard.taxonomy.recount');
            });
        });

        // Unified Storefront Packages & Review Queue (Seller + Admin)
        Route::prefix('seller')->middleware('permission:product:create,product:manage-any,product:review')->group(function (): void {
            Route::get('/overview', [SellerController::class, 'overview'])->name('api.v1.seller.overview');
            Route::get('/products', [SellerController::class, 'products'])->name('api.v1.seller.products.index');
            Route::post('/products', [SellerController::class, 'storeProduct'])
                ->middleware('permission:product:create')
                ->name('api.v1.seller.products.store');
            Route::get('/products/{product:id}', [SellerController::class, 'showProduct'])->name('api.v1.seller.products.show');
            Route::post('/products/{product:id}', [SellerController::class, 'updateProduct'])->name('api.v1.seller.products.update');
            Route::put('/products/{product:id}', [SellerController::class, 'updateProduct']);
            Route::post('/products/{product:id}/review', [SellerController::class, 'reviewProduct'])
                ->middleware('permission:product:review')
                ->name('api.v1.seller.products.review');
            Route::delete('/products/{product:id}', [SellerController::class, 'destroyProduct'])->name('api.v1.seller.products.destroy');
        });

        // Platform Governance, Dynamic Portfolio CMS & AI/Telegram/MCP Automation Console
        Route::prefix('admin')->middleware('permission:admin:access')->group(function (): void {
            Route::get('/overview', AdminOverviewController::class)->name('api.v1.admin.overview');
            Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])
                ->middleware('permission:user:manage,role:manage,settings:manage')
                ->name('api.v1.admin.audit-logs.index');

            Route::middleware('permission:user:manage')->group(function (): void {
                Route::get('/users', [AdminUserController::class, 'index'])->name('api.v1.admin.users.index');
                Route::post('/users', [AdminUserController::class, 'store'])->name('api.v1.admin.users.store');
                Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])
                    ->middleware('permission:role:manage')
                    ->name('api.v1.admin.users.role');
                Route::post('/users/{user}/suspend', [AdminUserController::class, 'toggleSuspend'])->name('api.v1.admin.users.suspend');
                Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('api.v1.admin.users.destroy');
            });

            Route::middleware('permission:role:manage')->group(function (): void {
                Route::get('/rbac', [AdminRbacController::class, 'index'])->name('api.v1.admin.rbac.index');
                Route::put('/rbac/roles/{role}', [AdminRbacController::class, 'updateRole'])->name('api.v1.admin.rbac.roles.update');
                Route::post('/rbac/reset', [AdminRbacController::class, 'reset'])->name('api.v1.admin.rbac.reset');
            });

            Route::middleware('permission:sale:view-any')->group(function (): void {
                Route::get('/orders', [AdminOrderController::class, 'index'])->name('api.v1.admin.orders.index');
                Route::get('/orders/export', [AdminOrderController::class, 'exportCsv'])->name('api.v1.admin.orders.export');
                Route::get('/reports/revenue', [AdminReportsController::class, 'revenue'])->name('api.v1.admin.reports.revenue');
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

                Route::get('/reviews', [AdminReviewController::class, 'index'])->name('api.v1.admin.reviews.index');
                Route::post('/reviews', [AdminReviewController::class, 'store'])->name('api.v1.admin.reviews.store');
                Route::post('/reviews/bulk', [AdminReviewController::class, 'bulk'])->name('api.v1.admin.reviews.bulk');
                Route::patch('/reviews/{review}', [AdminReviewController::class, 'update'])->name('api.v1.admin.reviews.update');
                Route::delete('/reviews/{review}', [AdminReviewController::class, 'destroy'])->name('api.v1.admin.reviews.destroy');

                Route::get('/reviews/invites', [AdminReviewController::class, 'invites'])->name('api.v1.admin.reviews.invites.index');
                Route::post('/reviews/invites', [AdminReviewController::class, 'storeInvite'])->name('api.v1.admin.reviews.invites.store');
                Route::delete('/reviews/invites/{invite}', [AdminReviewController::class, 'destroyInvite'])->name('api.v1.admin.reviews.invites.destroy');
            });

            Route::middleware('permission:settings:manage')->group(function (): void {
                Route::get('/settings', [AdminSettingsController::class, 'show'])->name('api.v1.admin.settings.show');
                Route::put('/settings', [AdminSettingsController::class, 'update'])->name('api.v1.admin.settings.update');
                Route::put('/settings/appearance', [AdminSettingsController::class, 'updateAppearance'])->name('api.v1.admin.settings.appearance.update');
                Route::put('/settings/announcement', [AdminSettingsController::class, 'updateAnnouncement'])->name('api.v1.admin.settings.announcement.update');
                Route::post('/settings/cv', [AdminSettingsController::class, 'uploadCv'])->name('api.v1.admin.settings.cv.upload');
                Route::delete('/settings/cv', [AdminSettingsController::class, 'deleteCv'])->name('api.v1.admin.settings.cv.delete');
                Route::post('/cache/flush', [AdminSettingsController::class, 'flushCache'])->name('api.v1.admin.cache.flush');
                Route::get('/system/diagnostics', [AdminSettingsController::class, 'diagnostics'])->name('api.v1.admin.system.diagnostics');

                Route::get('/media', [AdminMediaController::class, 'index'])->name('api.v1.admin.media.index');
                Route::post('/media', [AdminMediaController::class, 'store'])->name('api.v1.admin.media.store');
                Route::delete('/media/{filename}', [AdminMediaController::class, 'destroy'])
                    ->where('filename', '[A-Za-z0-9._-]+')
                    ->name('api.v1.admin.media.destroy');

                // Dynamic Portfolio & SEO CMS
                Route::prefix('portfolio')->group(function (): void {
                    Route::get('/', [AdminPortfolioCmsController::class, 'index'])->name('api.v1.admin.portfolio.index');
                    Route::put('/profile', [AdminPortfolioCmsController::class, 'updateProfile'])->name('api.v1.admin.portfolio.profile');

                    Route::post('/highlights', [AdminPortfolioCmsController::class, 'storeHighlight'])->name('api.v1.admin.portfolio.highlights.store');
                    Route::put('/highlights/{highlight}', [AdminPortfolioCmsController::class, 'updateHighlight'])->name('api.v1.admin.portfolio.highlights.update');
                    Route::delete('/highlights/{highlight}', [AdminPortfolioCmsController::class, 'destroyHighlight'])->name('api.v1.admin.portfolio.highlights.destroy');

                    Route::post('/projects', [AdminPortfolioCmsController::class, 'storeProject'])->name('api.v1.admin.portfolio.projects.store');
                    Route::put('/projects/{project}', [AdminPortfolioCmsController::class, 'updateProject'])->name('api.v1.admin.portfolio.projects.update');
                    Route::delete('/projects/{project}', [AdminPortfolioCmsController::class, 'destroyProject'])->name('api.v1.admin.portfolio.projects.destroy');

                    Route::post('/experiences', [AdminPortfolioCmsController::class, 'storeExperience'])->name('api.v1.admin.portfolio.experiences.store');
                    Route::put('/experiences/{experience}', [AdminPortfolioCmsController::class, 'updateExperience'])->name('api.v1.admin.portfolio.experiences.update');
                    Route::delete('/experiences/{experience}', [AdminPortfolioCmsController::class, 'destroyExperience'])->name('api.v1.admin.portfolio.experiences.destroy');

                    Route::post('/capabilities', [AdminPortfolioCmsController::class, 'storeCapability'])->name('api.v1.admin.portfolio.capabilities.store');
                    Route::put('/capabilities/{capability}', [AdminPortfolioCmsController::class, 'updateCapability'])->name('api.v1.admin.portfolio.capabilities.update');
                    Route::delete('/capabilities/{capability}', [AdminPortfolioCmsController::class, 'destroyCapability'])->name('api.v1.admin.portfolio.capabilities.destroy');

                    Route::put('/seo/{routeKey}', [AdminPortfolioCmsController::class, 'updateSeoPage'])->name('api.v1.admin.portfolio.seo.update');
                });

                // AI Concierge, Multi-LLM Registry, Telegram Bot & MCP Automation Console
                Route::prefix('automation')->group(function (): void {
                    Route::get('/', [AdminAutomationController::class, 'show'])->name('api.v1.admin.automation.show');
                    Route::put('/config', [AdminAutomationController::class, 'updateConfig'])->name('api.v1.admin.automation.config');

                    Route::post('/providers', [AdminAutomationController::class, 'storeProvider'])->name('api.v1.admin.automation.providers.store');
                    Route::put('/providers/{provider}', [AdminAutomationController::class, 'updateProvider'])->name('api.v1.admin.automation.providers.update');
                    Route::post('/providers/{provider}/default', [AdminAutomationController::class, 'setDefaultProvider'])->name('api.v1.admin.automation.providers.default');
                    Route::post('/providers/{provider}/test', [AdminAutomationController::class, 'testProvider'])->name('api.v1.admin.automation.providers.test');
                    Route::delete('/providers/{provider}', [AdminAutomationController::class, 'destroyProvider'])->name('api.v1.admin.automation.providers.destroy');

                    Route::post('/telegram/register-webhook', [AdminAutomationController::class, 'registerTelegramWebhook'])->name('api.v1.admin.automation.telegram.webhook');
                    Route::post('/telegram/test', [AdminAutomationController::class, 'sendTelegramTest'])->name('api.v1.admin.automation.telegram.test');
                    Route::post('/telegram/sync', [AdminAutomationController::class, 'syncTelegramUpdates'])->name('api.v1.admin.automation.telegram.sync');
                    Route::post('/telegram/setup-mini-app', [AdminAutomationController::class, 'configureTelegramMiniApp'])->name('api.v1.admin.automation.telegram.miniapp');
                    Route::get('/conversations', [AdminAutomationController::class, 'conversations'])->name('api.v1.admin.automation.conversations.index');
                    Route::post('/conversations/{conversation:public_id}/reply', [AdminAutomationController::class, 'replyConversation'])->name('api.v1.admin.automation.conversations.reply');
                    Route::patch('/conversations/{conversation:public_id}/status', [AdminAutomationController::class, 'updateConversationStatus'])->name('api.v1.admin.automation.conversations.status');

                    // Self-Learning AI Brain, Data Tuning & Private Client Document Downloads
                    Route::get('/brain', [AdminAutomationController::class, 'brainOverview'])->name('api.v1.admin.automation.brain.index');
                    Route::post('/brain/entries', [AdminAutomationController::class, 'storeKnowledgeEntry'])->name('api.v1.admin.automation.brain.entries.store');
                    Route::put('/brain/entries/{entry}', [AdminAutomationController::class, 'updateKnowledgeEntry'])->name('api.v1.admin.automation.brain.entries.update');
                    Route::delete('/brain/entries/{entry}', [AdminAutomationController::class, 'destroyKnowledgeEntry'])->name('api.v1.admin.automation.brain.entries.destroy');
                    Route::post('/brain/train', [AdminAutomationController::class, 'trainBrain'])->name('api.v1.admin.automation.brain.train');
                    Route::get('/attachments/{attachment:public_id}/download', [AdminAutomationController::class, 'downloadAttachment'])->name('api.v1.admin.automation.attachments.download');
                });
            });
        });
    });
});
