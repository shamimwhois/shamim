<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Http\Controllers\Controller;
use App\Models\ContactInquiry;
use App\Models\Post;
use App\Models\Product;
use App\Services\SiteSettings;
use App\Support\ApiPresenter;
use App\Support\ContentCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PortfolioController extends Controller
{
    public function show(SiteSettings $settings): JsonResponse
    {
        $featuredPosts = ContentCache::flexible('api.v1.portfolio.posts', 120, 600, function (): array {
            return Post::query()
                ->published()
                ->with(['user', 'category', 'tags'])
                ->orderByDesc('is_featured')
                ->latest('published_at')
                ->limit(6)
                ->get()
                ->map(fn (Post $post): array => ApiPresenter::postSummary($post))
                ->values()
                ->all();
        });

        $featuredProducts = ContentCache::flexible('api.v1.portfolio.products', 120, 600, function (): array {
            return Product::query()
                ->published()
                ->with(['category', 'seller'])
                ->orderByDesc('is_featured')
                ->latest('published_at')
                ->limit(4)
                ->get()
                ->map(fn (Product $product): array => ApiPresenter::product($product))
                ->values()
                ->all();
        });

        return response()->json([
            'author' => [
                'name' => config('portfolio.author.name'),
                'short_name' => $settings->brandMark(),
                'role' => config('portfolio.author.role'),
                'tagline' => config('portfolio.author.tagline'),
                'location' => config('portfolio.author.location'),
                'years_of_experience' => config('portfolio.author.years_of_experience'),
                'bio' => config('portfolio.author.bio'),
                'long_bio' => config('portfolio.author.long_bio'),
                'availability_status' => $settings->availabilityStatus()->value,
                'availability_text' => $settings->availabilityText(),
                'work_preference' => $settings->workPreference(),
                'timezone' => $settings->timezone(),
                'response_sla' => $settings->responseSla(),
                'cv_action' => $settings->cvAction(),
                'links' => config('portfolio.author.links'),
            ],
            'engineering_standards' => config('portfolio.author.engineering_standards'),
            'expertise' => config('portfolio.author.expertise'),
            'projects' => config('portfolio.author.projects'),
            'experience' => config('portfolio.author.experience'),
            'stats' => config('portfolio.author.stats'),
            'featured_posts' => $featuredPosts,
            'featured_products' => $featuredProducts,
        ]);
    }

    public function social(SiteSettings $settings): JsonResponse
    {
        $dispatches = ContentCache::flexible('api.v1.social.dispatches', 120, 600, function (): array {
            return Post::query()
                ->published()
                ->with(['user', 'category', 'tags'])
                ->latest('published_at')
                ->limit(12)
                ->get()
                ->map(fn (Post $post): array => ApiPresenter::postSummary($post))
                ->values()
                ->all();
        });

        $recentReleases = ContentCache::flexible('api.v1.social.releases', 120, 600, function (): array {
            return Product::query()
                ->published()
                ->with(['category'])
                ->latest('published_at')
                ->limit(4)
                ->get()
                ->map(fn (Product $product): array => ApiPresenter::product($product))
                ->values()
                ->all();
        });

        return response()->json([
            'profile' => [
                'name' => config('portfolio.author.name'),
                'role' => config('portfolio.author.role'),
                'bio' => config('portfolio.author.bio'),
                'location' => config('portfolio.author.location'),
                'availability_text' => $settings->availabilityText(),
                'links' => config('portfolio.author.links'),
                'feed_url' => route('feed'),
            ],
            'dispatches' => $dispatches,
            'recent_releases' => $recentReleases,
        ]);
    }

    public function storeInquiry(Request $request): JsonResponse
    {
        /** @var array{name: string, email: string, company?: string|null, type: string, subject: string, message: string} $validated */
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'company' => ['nullable', 'string', 'max:160'],
            'type' => ['required', Rule::enum(InquiryType::class)],
            'subject' => ['required', 'string', 'min:3', 'max:180'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
        ]);

        $inquiry = new ContactInquiry($validated);
        $inquiry->status = InquiryStatus::New;
        $inquiry->ip_hash = hash('sha256', (string) $request->ip().'|'.(string) config('app.key'));
        $inquiry->save();

        return response()->json([
            'message' => 'Your inquiry has been received. I will respond within 1–2 business days.',
            'inquiry' => ApiPresenter::inquiry($inquiry),
        ], 201);
    }
}
