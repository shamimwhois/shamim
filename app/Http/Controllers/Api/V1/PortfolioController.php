<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\HiringRole;
use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Http\Controllers\Controller;
use App\Models\ContactInquiry;
use App\Models\PortfolioHighlight;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Services\CustomerReviewService;
use App\Services\NotificationCenterService;
use App\Services\PortfolioContentService;
use App\Services\Telegram\TelegramBotService;
use App\Support\ApiPresenter;
use App\Support\ContentCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * 100% database-driven Portfolio, Social Hub & Recruiter Inquiry controller.
 * Contains zero static portfolio copy — all data resolves from Eloquent models.
 */
class PortfolioController extends Controller
{
    public function show(
        Request $request,
        PortfolioContentService $portfolio,
        CustomerReviewService $reviews,
    ): JsonResponse {
        $featuredPosts = ContentCache::flexible('api.v1.portfolio.posts', 120, 600, static function (): array {
            return Post::query()
                ->published()
                ->cardColumns()
                ->with(['user', 'category', 'tags'])
                ->orderByDesc('is_featured')
                ->latest('published_at')
                ->limit(6)
                ->get()
                ->map(fn (Post $post): array => ApiPresenter::postSummary($post))
                ->values()
                ->all();
        });

        $featuredProducts = ContentCache::flexible('api.v1.portfolio.products', 120, 600, static function (): array {
            return Product::query()
                ->published()
                ->cardColumns()
                ->with(['category', 'seller'])
                ->orderByDesc('is_featured')
                ->latest('published_at')
                ->limit(4)
                ->get()
                ->map(fn (Product $product): array => ApiPresenter::productSummary($product))
                ->values()
                ->all();
        });

        /** @var User|null $viewer */
        $viewer = Auth::guard('sanctum')->user();
        $voterHash = $reviews->voterHash($viewer?->id, (string) $request->ip());

        return response()->json([
            'author' => $portfolio->authorPayload(),
            'stats' => $portfolio->formattedHighlights(PortfolioHighlight::KIND_STAT),
            'why_hire_me' => $portfolio->formattedHighlights(PortfolioHighlight::KIND_WHY_HIRE),
            'impact_blueprint' => $portfolio->formattedHighlights(PortfolioHighlight::KIND_IMPACT_STEP),
            'engineering_standards' => $portfolio->formattedHighlights(PortfolioHighlight::KIND_STANDARD),
            'principles' => $portfolio->formattedHighlights(PortfolioHighlight::KIND_PRINCIPLE),
            'hiring_faq' => $portfolio->formattedHighlights(PortfolioHighlight::KIND_FAQ),
            'ecosystem' => $portfolio->formattedHighlights(PortfolioHighlight::KIND_ECOSYSTEM),
            'expertise' => $portfolio->formattedCapabilities(),
            'projects' => $portfolio->formattedProjects(),
            'experience' => $portfolio->formattedExperiences(),
            'featured_posts' => $featuredPosts,
            'featured_products' => $featuredProducts,
            'reviews_summary' => $reviews->summary(),
            'featured_reviews' => $reviews->featuredReviews(6, $voterHash),
            'hiring_roles' => HiringRole::catalog(),
            'engagement_models' => HiringRole::engagementModels(),
        ]);
    }

    public function social(PortfolioContentService $portfolio): JsonResponse
    {
        $dispatches = ContentCache::flexible('api.v1.social.dispatches', 120, 600, static function (): array {
            return Post::query()
                ->published()
                ->cardColumns()
                ->with(['user', 'category', 'tags'])
                ->latest('published_at')
                ->limit(12)
                ->get()
                ->map(fn (Post $post): array => ApiPresenter::postSummary($post))
                ->values()
                ->all();
        });

        $recentReleases = ContentCache::flexible('api.v1.social.releases', 120, 600, static function (): array {
            return Product::query()
                ->published()
                ->cardColumns()
                ->with(['category'])
                ->latest('published_at')
                ->limit(4)
                ->get()
                ->map(fn (Product $product): array => ApiPresenter::productSummary($product))
                ->values()
                ->all();
        });

        $author = $portfolio->authorPayload();

        return response()->json([
            'profile' => [
                'name' => $author['name'],
                'role' => $author['role'],
                'bio' => $author['bio'],
                'location' => $author['location'],
                'availability_text' => $author['availability_text'],
                'links' => $author['links'],
                'feed_url' => route('feed'),
            ],
            'ecosystem' => $portfolio->formattedHighlights(PortfolioHighlight::KIND_ECOSYSTEM),
            'dispatches' => $dispatches,
            'recent_releases' => $recentReleases,
        ]);
    }

    public function storeInquiry(
        Request $request,
        PortfolioContentService $portfolio,
        TelegramBotService $telegram,
    ): JsonResponse {
        /** @var array{name: string, email: string, company?: string|null, type: string, hiring_role?: string|null, engagement_model?: string|null, subject: string, message: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'company' => ['nullable', 'string', 'max:160'],
            'type' => ['required', Rule::enum(InquiryType::class)],
            'hiring_role' => ['nullable', 'string', Rule::enum(HiringRole::class)],
            'engagement_model' => ['nullable', 'string', Rule::in(['full_time', 'part_time', 'contract', 'advisory'])],
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
        ]);

        $inquiry = new ContactInquiry($validated);
        $inquiry->status = InquiryStatus::New;
        $inquiry->ip_hash = hash('sha256', (string) $request->ip().'|'.(string) config('app.key'));
        $inquiry->save();

        // Notify owner on Telegram + real-time Admin App/Web notifications
        $telegram->notifyNewInquiry($inquiry);
        app(NotificationCenterService::class)->onNewInquiry($inquiry);

        $profile = $portfolio->profile();
        if (filled($profile->email) && filter_var((string) $profile->email, FILTER_VALIDATE_EMAIL)) {
            try {
                $roleLine = $inquiry->hiringRoleLabel() !== null ? "Hiring Role: {$inquiry->hiringRoleLabel()}\n" : '';
                $engagementLine = $inquiry->engagementModelLabel() !== null ? "Engagement: {$inquiry->engagementModelLabel()}\n" : '';
                Mail::raw(
                    "New {$inquiry->type->label()} inquiry from {$inquiry->name} ({$inquiry->email})\n"
                    .($inquiry->company ? "Company: {$inquiry->company}\n" : '')
                    .$roleLine
                    .$engagementLine
                    ."Subject: {$inquiry->subject}\n\n{$inquiry->message}",
                    static function ($message) use ($profile, $inquiry): void {
                        $message->to((string) $profile->email)
                            ->replyTo($inquiry->email, $inquiry->name)
                            ->subject("[Portfolio Inquiry] {$inquiry->subject}");
                    },
                );
            } catch (Throwable $e) {
                Log::warning('Inquiry owner notification mail skipped.', ['error' => $e->getMessage()]);
            }
        }

        return response()->json([
            'message' => "Inquiry recorded. Typical response SLA: {$profile->response_sla}.",
            'inquiry' => ApiPresenter::inquiry($inquiry),
        ], 201);
    }
}
