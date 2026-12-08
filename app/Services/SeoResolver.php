<?php

namespace App\Services;

use App\Models\PortfolioHighlight;
use App\Models\Post;
use App\Models\Product;
use App\Support\Seo;
use Illuminate\Http\Request;

/**
 * Resolves per-route SEO metadata, canonical URLs, robots directives,
 * OpenGraph/Twitter tags, Schema.org JSON-LD graphs, and HTTP status codes
 * strictly from database models (zero hardcoded copy in SpaController).
 */
class SeoResolver
{
    public function __construct(
        private readonly PortfolioContentService $portfolio,
        private readonly SiteSettings $settings,
        private readonly CustomerReviewService $reviews,
    ) {}

    /**
     * Populate the request-scoped Seo object and return the appropriate HTTP status (200 or 404).
     */
    public function resolve(Request $request, Seo $seo): int
    {
        $brandName = $this->settings->brandName();
        $profile = $this->portfolio->profile();
        $path = '/'.trim($request->path(), '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        // Private / authenticated / interactive utility paths: never index.
        if ($this->isPrivateRoute($path)) {
            $seo->set([
                'title' => $brandName,
                'description' => (string) ($profile->default_seo_description ?: $profile->tagline),
                'canonical' => url($path),
                'noindex' => true,
                'nofollow' => true,
                'authorName' => $profile->name,
            ]);

            return 200;
        }

        // Dynamic article detail: /blog/{slug}
        if (preg_match('#^/blog/([^/]+)$#', $path, $matches) === 1) {
            return $this->resolvePost($matches[1], $seo, $brandName);
        }

        // Dynamic marketplace product detail: /marketplace/{slug}
        if (preg_match('#^/marketplace/([^/]+)$#', $path, $matches) === 1) {
            return $this->resolveProduct($matches[1], $seo, $brandName);
        }

        // Canonical public pages defined dynamically in `seo_pages`.
        $routeKey = match ($path) {
            '/' => 'home',
            '/about' => 'about',
            '/resume' => 'resume',
            '/reviews' => 'reviews',
            '/download' => 'download',
            '/privacy' => 'privacy',
            '/blog' => 'blog',
            '/marketplace' => 'marketplace',
            '/social' => 'social',
            default => null,
        };

        if ($routeKey === null) {
            $seo->set([
                'title' => "404 — {$brandName}",
                'description' => (string) ($profile->default_seo_description ?: $profile->tagline),
                'canonical' => url($path),
                'noindex' => true,
                'nofollow' => true,
            ]);

            return 404;
        }

        $pageMeta = $this->portfolio->seoPage($routeKey);
        $defaultTitle = match ($routeKey) {
            'download' => "Download Android App (APK) — {$brandName}",
            'privacy' => "Privacy Policy & Android Data Safety — {$brandName}",
            default => ($profile->default_seo_title ?: "{$profile->name} — {$profile->role}"),
        };
        $defaultDesc = match ($routeKey) {
            'download' => 'Download the latest signed Android APK directly from GitHub Releases with SHA-256 verification and version history.',
            'privacy' => 'Privacy Policy, minimal Android permissions, native KeyStore encryption, and Data Safety disclosure for ShamimStack.',
            default => ($profile->default_seo_description ?: $profile->tagline),
        };
        $title = $pageMeta !== null ? $pageMeta->title : $defaultTitle;
        $description = $pageMeta !== null ? $pageMeta->description : $defaultDesc;
        $keywords = $pageMeta !== null && $pageMeta->keywords !== null ? $pageMeta->keywords : $profile->default_seo_keywords;
        $ogType = $pageMeta !== null && $pageMeta->og_type !== '' ? $pageMeta->og_type : 'website';

        $isFilteredBlog = $routeKey === 'blog' && ($request->filled('q') || $request->filled('category') || $request->filled('tag') || (int) $request->query('page', 1) > 1);
        $isFilteredMarket = $routeKey === 'marketplace' && ($request->filled('q') || $request->filled('category') || $request->filled('pricing') || (int) $request->query('page', 1) > 1);
        $isFilteredReviews = $routeKey === 'reviews' && ($request->filled('invite') || $request->filled('q') || $request->filled('category') || $request->filled('rating') || (int) $request->query('page', 1) > 1);

        $seo->set([
            'title' => $title,
            'description' => $description,
            'keywords' => $keywords,
            'type' => $ogType,
            'canonical' => url($path === '/' ? '/' : $path),
            'image' => route('og.image', ['type' => 'page', 'slug' => $routeKey]),
            'authorName' => $profile->name,
            'noindex' => $isFilteredBlog || $isFilteredMarket || $isFilteredReviews,
            'nofollow' => false,
            'noscriptHeading' => $routeKey === 'home' ? "{$profile->name} — {$profile->role}" : $title,
            'noscriptBody' => $routeKey === 'home' ? $profile->bio : $description,
        ]);

        $this->attachPageSchemas($routeKey, $seo, $brandName);

        return 200;
    }

    private function resolvePost(string $slug, Seo $seo, string $brandName): int
    {
        $post = Post::query()
            ->published()
            ->where('slug', $slug)
            ->with(['user:id,name', 'category:id,name,slug', 'tags:id,name,slug'])
            ->first();

        if ($post === null) {
            $seo->set([
                'title' => "404 — {$brandName}",
                'description' => '',
                'canonical' => url("/blog/{$slug}"),
                'noindex' => true,
                'nofollow' => true,
            ]);

            return 404;
        }

        $title = filled($post->meta_title) ? (string) $post->meta_title : "{$post->title} — {$brandName}";
        $description = filled($post->meta_description)
            ? (string) $post->meta_description
            : (string) ($post->excerpt ?: mb_strimwidth((string) ($post->body_text ?? ''), 0, 160, '…'));
        $canonical = filled($post->canonical_url) ? (string) $post->canonical_url : route('blog.show', $post);
        $image = filled($post->og_image_url) ? (string) $post->og_image_url : route('og.image', ['type' => 'post', 'slug' => $post->slug]);
        $tags = $post->tags->pluck('name')->values()->all();
        $authorName = $post->user->name ?? $this->portfolio->profile()->name;

        $seo->set([
            'title' => $title,
            'description' => $description,
            'keywords' => implode(', ', $tags),
            'type' => 'article',
            'canonical' => $canonical,
            'image' => $image,
            'publishedAt' => $post->published_at?->toIso8601String(),
            'modifiedAt' => ($post->updated_at ?? $post->published_at)?->toIso8601String(),
            'authorName' => $authorName,
            'tags' => $tags,
            'noscriptHeading' => $post->title,
            'noscriptBody' => $description,
        ]);

        $seo->addSchema([
            '@type' => 'BlogPosting',
            'headline' => $post->title,
            'description' => $description,
            'url' => $canonical,
            'image' => $image,
            'datePublished' => $post->published_at?->toIso8601String(),
            'dateModified' => ($post->updated_at ?? $post->published_at)?->toIso8601String(),
            'wordCount' => $post->word_count,
            'keywords' => $tags,
            'author' => [
                '@type' => 'Person',
                'name' => $authorName,
                'url' => url('/about'),
            ],
            'publisher' => [
                '@type' => 'Person',
                'name' => $this->portfolio->profile()->name,
            ],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
        ]);

        $seo->addSchema($this->breadcrumbSchema([
            ['name' => $brandName, 'url' => url('/')],
            ['name' => 'Blog', 'url' => url('/blog')],
            ['name' => $post->title, 'url' => $canonical],
        ]));

        return 200;
    }

    private function resolveProduct(string $slug, Seo $seo, string $brandName): int
    {
        $product = Product::query()
            ->published()
            ->where('slug', $slug)
            ->with(['category:id,name,slug', 'seller:id,name'])
            ->first();

        if ($product === null) {
            $seo->set([
                'title' => "404 — {$brandName}",
                'description' => '',
                'canonical' => url("/marketplace/{$slug}"),
                'noindex' => true,
                'nofollow' => true,
            ]);

            return 404;
        }

        $title = filled($product->meta_title) ? (string) $product->meta_title : "{$product->name} — {$brandName}";
        $description = filled($product->meta_description) ? (string) $product->meta_description : $product->tagline;
        $canonical = route('marketplace.show', $product);
        $image = route('og.image', ['type' => 'product', 'slug' => $product->slug]);

        $seo->set([
            'title' => $title,
            'description' => $description,
            'type' => 'product',
            'canonical' => $canonical,
            'image' => $image,
            'authorName' => $product->seller->name ?? $this->portfolio->profile()->name,
            'noscriptHeading' => $product->name,
            'noscriptBody' => $product->tagline,
        ]);

        $softwareSchema = [
            '@type' => 'SoftwareApplication',
            'name' => $product->name,
            'description' => $description,
            'applicationCategory' => 'DeveloperApplication',
            'operatingSystem' => 'PHP 8.5, Laravel 13',
            'softwareVersion' => $product->version,
            'url' => $canonical,
            'image' => $image,
            'offers' => [
                '@type' => 'Offer',
                'price' => number_format($product->price_cents / 100, 2, '.', ''),
                'priceCurrency' => $product->currency,
                'availability' => 'https://schema.org/InStock',
                'url' => $canonical,
            ],
        ];

        $productReviewSummary = $this->reviews->summary($product->id);
        if ($productReviewSummary['total_reviews'] > 0) {
            $softwareSchema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => $productReviewSummary['average_rating'],
                'reviewCount' => $productReviewSummary['total_reviews'],
                'bestRating' => 5,
                'worstRating' => 1,
            ];
        }

        $seo->addSchema($softwareSchema);

        $seo->addSchema($this->breadcrumbSchema([
            ['name' => $brandName, 'url' => url('/')],
            ['name' => 'Marketplace', 'url' => url('/marketplace')],
            ['name' => $product->name, 'url' => $canonical],
        ]));

        return 200;
    }

    private function attachPageSchemas(string $routeKey, Seo $seo, string $brandName): void
    {
        $profile = $this->portfolio->profile();
        $sameAs = array_values(array_filter([
            $profile->github_url,
            $profile->linkedin_url,
            $profile->x_url,
        ]));

        $person = [
            '@type' => 'Person',
            '@id' => url('/').'#person',
            'name' => $profile->name,
            'jobTitle' => $profile->role,
            'description' => $profile->bio,
            'url' => url('/'),
            'sameAs' => $sameAs,
            'knowsAbout' => $this->portfolio->capabilities()->pluck('title')->values()->all(),
        ];

        if ($routeKey === 'home') {
            $seo->addSchema($person);
            $seo->addSchema([
                '@type' => 'WebSite',
                '@id' => url('/').'#website',
                'name' => $brandName,
                'url' => url('/'),
                'description' => $seo->resolvedDescription(),
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => url('/blog').'?q={search_term_string}',
                    'query-input' => 'required name=search_term_string',
                ],
            ]);

            $faqs = $this->portfolio->highlights(PortfolioHighlight::KIND_FAQ);
            if ($faqs->isNotEmpty()) {
                $seo->addSchema([
                    '@type' => 'FAQPage',
                    'mainEntity' => $faqs->map(static fn (PortfolioHighlight $faq): array => [
                        '@type' => 'Question',
                        'name' => $faq->title,
                        'acceptedAnswer' => [
                            '@type' => 'Answer',
                            'text' => (string) ($faq->summary ?? ''),
                        ],
                    ])->values()->all(),
                ]);
            }

            $this->attachProfessionalServiceReviewSchema($seo, $brandName, $profile->name);

            return;
        }

        if ($routeKey === 'reviews') {
            $this->attachProfessionalServiceReviewSchema($seo, $brandName, $profile->name);
            $seo->addSchema($this->breadcrumbSchema([
                ['name' => $brandName, 'url' => url('/')],
                ['name' => 'Client Reviews', 'url' => url('/reviews')],
            ]));

            return;
        }

        if ($routeKey === 'about' || $routeKey === 'resume') {
            $seo->addSchema([
                '@type' => 'ProfilePage',
                'url' => $seo->resolvedCanonical(),
                'mainEntity' => $person,
            ]);
            $seo->addSchema($this->breadcrumbSchema([
                ['name' => $brandName, 'url' => url('/')],
                ['name' => $routeKey === 'about' ? 'About' : 'Resume', 'url' => $seo->resolvedCanonical()],
            ]));

            return;
        }

        $seo->addSchema([
            '@type' => 'CollectionPage',
            'name' => $seo->title ?? $brandName,
            'description' => $seo->resolvedDescription(),
            'url' => $seo->resolvedCanonical(),
        ]);
        $seo->addSchema($this->breadcrumbSchema([
            ['name' => $brandName, 'url' => url('/')],
            ['name' => ucfirst($routeKey), 'url' => $seo->resolvedCanonical()],
        ]));
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    private function breadcrumbSchema(array $items): array
    {
        $list = [];
        foreach ($items as $idx => $item) {
            $list[] = [
                '@type' => 'ListItem',
                'position' => $idx + 1,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $list,
        ];
    }

    private function attachProfessionalServiceReviewSchema(Seo $seo, string $brandName, string $authorName): void
    {
        $summary = $this->reviews->summary();
        if ($summary['total_reviews'] === 0) {
            return;
        }

        $featured = $this->reviews->featuredReviews(5);
        $reviewNodes = [];
        foreach ($featured as $item) {
            $reviewNodes[] = [
                '@type' => 'Review',
                'name' => (string) $item['headline'],
                'reviewBody' => (string) $item['body'],
                'datePublished' => (string) ($item['published_at'] ?? now()->toIso8601String()),
                'author' => [
                    '@type' => 'Person',
                    'name' => (string) $item['reviewer_name'],
                ],
                'reviewRating' => [
                    '@type' => 'Rating',
                    'ratingValue' => (int) $item['rating'],
                    'bestRating' => 5,
                    'worstRating' => 1,
                ],
            ];
        }

        $seo->addSchema([
            '@type' => 'ProfessionalService',
            '@id' => url('/').'#service',
            'name' => "{$authorName} — {$brandName}",
            'url' => url('/reviews'),
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => $summary['average_rating'],
                'reviewCount' => $summary['total_reviews'],
                'bestRating' => 5,
                'worstRating' => 1,
            ],
            'review' => $reviewNodes,
        ]);
    }

    private function isPrivateRoute(string $path): bool
    {
        $prefixes = [
            '/login',
            '/register',
            '/forgot-password',
            '/reset-password',
            '/cart',
            '/checkout',
            '/orders',
            '/dashboard',
            '/seller',
            '/admin',
            '/settings',
            '/tg-admin',
        ];

        foreach ($prefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }
}
