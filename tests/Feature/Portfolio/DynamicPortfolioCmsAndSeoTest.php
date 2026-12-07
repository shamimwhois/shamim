<?php

use App\Enums\PostStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\PortfolioProfile;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Services\SiteSettings;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('PortfolioSeeder hydrates 15+ year Principal Architect dynamic tables and serves them via API', function (): void {
    $this->seed(PortfolioSeeder::class);

    $response = $this->getJson('/api/v1/portfolio')->assertOk();

    $response->assertJsonPath('author.years_of_experience', 15);
    expect($response->json('why_hire_me'))->toHaveCount(4);
    expect($response->json('impact_blueprint'))->toHaveCount(3);
    expect($response->json('engineering_standards'))->toHaveCount(4);
    expect($response->json('principles'))->toHaveCount(4);
    expect($response->json('hiring_faq'))->toHaveCount(5);
    expect($response->json('ecosystem'))->toHaveCount(8);
    expect($response->json('projects'))->toHaveCount(12);
    expect(collect($response->json('projects'))->pluck('repo_url')->all())
        ->toContain('https://github.com/shamimwhois/storix', 'https://github.com/shamimwhois/auth', 'https://github.com/pkgmcp/breach-php');
    expect($response->json('experience'))->toHaveCount(4);
    expect($response->json('expertise'))->toHaveCount(6);
});

test('Admin Portfolio CMS CRUD updates live public portfolio, SSR meta tags, and audit trail', function (): void {
    $this->seed(PortfolioSeeder::class);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/portfolio')
        ->assertOk()
        ->assertJsonStructure(['profile', 'experiences', 'projects', 'capabilities', 'highlights', 'seo_pages']);

    $profile = PortfolioProfile::query()->firstOrFail();

    $this->actingAs($admin)
        ->putJson('/api/v1/admin/portfolio/profile', [
            'name' => $profile->name,
            'short_name' => $profile->short_name,
            'role' => 'Principal Systems & AI Architect',
            'tagline' => 'Updated dynamic tagline from CMS.',
            'location' => $profile->location,
            'years_of_experience' => 16,
            'bio' => $profile->bio,
            'long_bio' => $profile->long_bio,
            'work_preference' => $profile->work_preference,
            'timezone' => $profile->timezone,
            'response_sla' => $profile->response_sla,
            'availability_status' => 'open',
            'availability_text' => 'Available for Principal Roles',
        ])
        ->assertOk();

    $this->getJson('/api/v1/portfolio')
        ->assertOk()
        ->assertJsonPath('author.role', 'Principal Systems & AI Architect')
        ->assertJsonPath('author.years_of_experience', 16);

    // Highlight CRUD
    $created = $this->actingAs($admin)
        ->postJson('/api/v1/admin/portfolio/highlights', [
            'kind' => 'faq',
            'title' => 'Do you support Laravel AI SDK agents?',
            'summary' => 'Yes, with tool calling and explicit Telegram human handoff.',
            'sort_order' => 99,
        ])
        ->assertCreated()
        ->json('highlight');

    $this->actingAs($admin)
        ->putJson("/api/v1/admin/portfolio/highlights/{$created['id']}", [
            'title' => 'Do you architect Laravel AI SDK + MCP systems?',
            'summary' => 'Yes — production agents, tools, MCP, and Telegram bots.',
        ])
        ->assertOk();

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/portfolio/highlights/{$created['id']}")
        ->assertOk();

    // Route SEO update
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/portfolio/seo/home', [
            'title' => 'Custom Executive SEO Title',
            'description' => 'Custom database-backed SEO description.',
            'keywords' => 'Laravel, PHP 8.5, AI SDK, MCP',
            'og_type' => 'profile',
        ])
        ->assertOk();

    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('Custom Executive SEO Title');
    expect($html)->toContain('Custom database-backed SEO description.');
    expect($html)->toContain('application/ld+json');
    expect($html)->toContain('FAQPage');
    expect($html)->toContain('<noscript>');

    expect(AuditLog::query()->where('action', 'portfolio.profile_updated')->exists())->toBeTrue();
    expect(AuditLog::query()->where('action', 'seo.page_updated')->exists())->toBeTrue();
});

test('Enterprise SEO enforces true HTTP 404s, robots directives, dynamic OG PNG, and admin CV preview bypass', function (): void {
    $this->seed(PortfolioSeeder::class);
    $admin = User::factory()->admin()->create();

    // True HTTP 404s (no soft-404s)
    $this->get('/this-route-does-not-exist')->assertNotFound();
    $this->get('/blog/non-existent-article-slug')->assertNotFound();
    $this->get('/marketplace/non-existent-package-slug')->assertNotFound();

    // Indexable published post + JSON-LD BlogPosting
    $post = Post::factory()->published()->create(['slug' => 'php-85-architecture-guide']);
    $postHtml = $this->get('/blog/php-85-architecture-guide')->assertOk()->getContent();
    expect($postHtml)->toContain('BlogPosting')->toContain('BreadcrumbList');

    // Indexable published product + JSON-LD SoftwareApplication
    (new Product)->forceFill([
        'user_id' => $admin->id,
        'name' => 'Enterprise Billing Kit',
        'slug' => 'enterprise-billing-kit',
        'tagline' => 'Zero-simulation billing starter kit.',
        'description' => 'Complete Laravel 13 billing kit.',
        'description_html' => '<p>Complete Laravel 13 billing kit.</p>',
        'pricing_model' => 'one_time',
        'price_cents' => 7900,
        'currency' => 'USD',
        'license_type' => 'commercial',
        'version' => '1.0.0',
        'status' => 'published',
        'published_at' => now(),
    ])->save();
    $prodHtml = $this->get('/marketplace/enterprise-billing-kit')->assertOk()->getContent();
    expect($prodHtml)->toContain('SoftwareApplication');

    // Noindex on filtered queries & private workspaces
    $filtered = $this->get('/blog?q=laravel')->assertOk();
    expect($filtered->headers->get('X-Robots-Tag'))->toContain('noindex');
    expect($filtered->getContent())->toContain('noindex, follow');

    $privateAdmin = $this->get('/admin/settings')->assertOk();
    expect($privateAdmin->headers->get('X-Robots-Tag'))->toContain('noindex, nofollow');

    // Dynamic OG PNG endpoint + CORP cross-origin header
    $og = $this->get('/og/page/home.png')->assertOk();
    expect($og->headers->get('Content-Type'))->toBe('image/png');
    expect($og->headers->get('Cross-Origin-Resource-Policy'))->toBe('cross-origin');

    // /orders redirect to /dashboard/orders
    $this->get('/orders')->assertRedirect('/dashboard/orders');

    // CV preview bypass for Admin vs real counter increment for visitors
    $settings = app(SiteSettings::class);
    $settings->setMany([
        'cv.mode' => 'external',
        'cv.external_url' => 'https://drive.google.com/file/d/test123/view',
    ], 'cv', $admin->id);

    $before = $settings->cvDownloadsCount();
    $this->actingAs($admin)->get('/cv/download?preview=1')->assertRedirect('https://drive.google.com/file/d/test123/view');
    $settings->forgetMemo();
    expect($settings->cvDownloadsCount())->toBe($before);

    // Guest real download increments count
    $this->app['auth']->forgetGuards();
    $this->get('/cv/download')->assertRedirect('https://drive.google.com/file/d/test123/view');
    $settings->forgetMemo();
    expect($settings->cvDownloadsCount())->toBe($before + 1);
});

test('Future scheduled posts are hidden from public blog until published_at passes', function (): void {
    $future = Post::factory()->create([
        'status' => PostStatus::Published,
        'published_at' => now()->addDay(),
        'slug' => 'scheduled-future-article',
    ]);

    $this->getJson('/api/v1/posts')
        ->assertOk()
        ->assertJsonMissing(['slug' => $future->slug]);

    $this->get('/blog/scheduled-future-article')->assertNotFound();
});

test('PortfolioContentService hydrates cleanly from database cache with serializable_classes disabled', function (): void {
    $this->seed(PortfolioSeeder::class);

    config()->set('cache.default', 'database');
    config()->set('cache.serializable_classes', false);
    app('cache')->forgetDriver('database');

    // First call populates serialized database cache; second call reads & unserializes from cache
    $this->get('/')->assertOk();
    $this->get('/')->assertOk();

    $this->getJson('/api/v1/portfolio')->assertOk();
    $this->getJson('/api/v1/portfolio')
        ->assertOk()
        ->assertJsonPath('author.years_of_experience', 15);
});

test('Blog detail API resolves related posts cleanly under Eloquent strict mode', function (): void {
    $category = Category::factory()->create(['name' => 'Architecture']);
    $primary = Post::factory()->published()->create([
        'category_id' => $category->id,
        'slug' => 'strict-mode-primary-article',
    ]);
    Post::factory()->published()->create([
        'category_id' => $category->id,
        'slug' => 'strict-mode-related-article',
    ]);

    $this->getJson("/api/v1/posts/{$primary->slug}")
        ->assertOk()
        ->assertJsonPath('post.slug', $primary->slug)
        ->assertJsonCount(1, 'related');
});
