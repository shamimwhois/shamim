<?php

use App\Enums\CommentStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ContactInquiry;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Support\MarkdownRenderer;
use Database\Seeders\CommerceSeeder;

test('bootstrap and portfolio endpoints deliver complete site, author, case study, and featured content JSON', function () {
    $this->seed(CommerceSeeder::class);
    $author = User::factory()->admin()->create();
    Post::factory()->for($author)->published()->create(['is_featured' => true, 'title' => 'Scaling Laravel Queues']);

    $this->getJson('/api/v1/bootstrap')
        ->assertOk()
        ->assertJsonPath('site.cv_action.mode', 'external')
        ->assertJsonPath('site.cv_action.label', 'Download CV')
        ->assertJsonPath('site.cv_action.url', route('cv.download'))
        ->assertJsonPath('site.cv_action.external', true)
        ->assertJsonStructure(['site' => ['brand_name', 'brand_mark', 'cv_action', 'php_version'], 'user', 'cart_count', 'enabled_gateways_count']);

    $this->get(route('cv.download'))
        ->assertRedirect('https://drive.google.com/file/d/1d-CBn1Sqfenqogdgtt04g2eps9hMY0JL/view?usp=drivesdk');

    $this->getJson('/api/v1/portfolio')
        ->assertOk()
        ->assertJsonPath('featured_posts.0.title', 'Scaling Laravel Queues')
        ->assertJsonPath('author.cv_action.mode', 'external')
        ->assertJsonStructure([
            'author' => ['name', 'role', 'availability_status', 'cv_action', 'links'],
            'engineering_standards',
            'expertise',
            'projects',
            'experience',
            'stats',
            'featured_posts',
            'featured_products',
        ]);
});

test('recruiter inquiry endpoint validates and persists hiring leads', function () {
    $this->postJson('/api/v1/inquiries', [
        'name' => 'Sarah Jenkins',
        'email' => 'sarah@techcorp.io',
        'company' => 'TechCorp',
        'type' => 'hiring',
        'subject' => 'Staff Laravel Engineer Role',
        'message' => 'We would love to discuss a Principal Laravel & PHP 8.5 Backend Engineer role with you.',
    ])
        ->assertCreated()
        ->assertJsonPath('inquiry.status', 'new');

    expect(ContactInquiry::query()->where('email', 'sarah@techcorp.io')->count())->toBe(1);

    $this->postJson('/api/v1/inquiries', ['name' => 'A', 'email' => 'not-an-email'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email', 'type', 'subject', 'message']);
});

test('blog and social endpoints filter published posts, hide drafts, extract TOC, increment views, and accept authenticated comments', function () {
    $author = User::factory()->seller()->create(['name' => 'Amina Karim']);
    $reader = User::factory()->create(['name' => 'Reader User']);
    $backend = Category::factory()->create(['name' => 'Backend', 'slug' => 'backend']);
    $tag = Tag::factory()->create(['name' => 'PHP85', 'slug' => 'php85']);

    $markdown = "## Why Pipe Matters\n\nClean transformations.\n\n### Practical Usage\n\nComposable helpers.";
    $published = Post::factory()->for($author)->for($backend)->published()->create([
        'title' => 'PHP 8.5 Pipe Operator Patterns',
        'slug' => 'php-85-pipe-patterns',
        'body' => $markdown,
        'body_html' => app(MarkdownRenderer::class)->render($markdown),
        'view_count' => 10,
    ]);
    $published->tags()->attach($tag);

    Post::factory()->for($author)->for($backend)->create([
        'title' => 'Unpublished Secret Draft',
        'slug' => 'unpublished-secret-draft',
    ]);

    // Blog list hides draft and filters cleanly
    $this->getJson('/api/v1/posts?category=backend&tag=php85&q=Pipe')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'php-85-pipe-patterns');

    // Draft detail returns 404 to guest
    $this->getJson('/api/v1/posts/unpublished-secret-draft')->assertNotFound();

    // Published detail returns TOC and increments view count
    $this->getJson('/api/v1/posts/php-85-pipe-patterns')
        ->assertOk()
        ->assertJsonPath('post.title', 'PHP 8.5 Pipe Operator Patterns')
        ->assertJsonCount(2, 'toc');

    expect($published->refresh()->view_count)->toBe(11);

    // Social hub returns profile channels + only published dispatches
    $this->getJson('/api/v1/social')
        ->assertOk()
        ->assertJsonStructure(['profile' => ['name', 'links', 'feed_url'], 'dispatches', 'recent_releases'])
        ->assertJsonCount(1, 'dispatches');

    // Guests cannot comment; authenticated reader creates pending comment
    $this->postJson('/api/v1/posts/php-85-pipe-patterns/comments', ['body' => 'Great write-up!'])
        ->assertUnauthorized();

    $this->actingAs($reader)
        ->postJson('/api/v1/posts/php-85-pipe-patterns/comments', ['body' => 'Very clear explanation of PHP 8.5 features!'])
        ->assertCreated()
        ->assertJsonPath('comment.status', CommentStatus::Pending->value);

    expect(Comment::query()->where('post_id', $published->id)->count())->toBe(1);
});
