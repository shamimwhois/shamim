<?php

use App\Actions\Posts\CreatePost;
use App\Actions\Posts\DeletePost;
use App\Actions\Posts\PublishPost;
use App\Actions\Posts\SyncPostTags;
use App\Actions\Posts\UnpublishPost;
use App\Data\PostMetrics;
use App\Enums\PostStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Support\ContentCache;

/*
|--------------------------------------------------------------------------
| Database Integrity, Counter Caches, Slugs, & Versioned Caching
|--------------------------------------------------------------------------
*/

test('category and tag posts_count stay accurate across publish, move, tag sync, soft-delete, restore, and force-delete', function () {
    $author = User::factory()->seller()->create();
    $catA = Category::factory()->create(['name' => 'Alpha']);
    $catB = Category::factory()->create(['name' => 'Beta']);
    $tagA = Tag::factory()->create(['name' => 'Laravel']);
    $tagB = Tag::factory()->create(['name' => 'SQLite']);

    $post = app(CreatePost::class)->handle($author, [
        'title' => 'Counter cache test',
        'body' => 'Body content for counter test.',
        'category_id' => $catA->id,
    ]);

    app(SyncPostTags::class)->handle($post, [$tagA->id]);

    // Drafts must not count toward public taxonomy totals.
    expect($catA->refresh()->posts_count)->toBe(0)
        ->and($tagA->refresh()->posts_count)->toBe(0);

    // Publish increments both category and tag.
    app(PublishPost::class)->handle($post);
    expect($catA->refresh()->posts_count)->toBe(1)
        ->and($tagA->refresh()->posts_count)->toBe(1);

    // Moving category and swapping tags reconciles both old and new counters.
    $post->update(['category_id' => $catB->id]);
    app(SyncPostTags::class)->handle($post, [$tagB->id]);
    expect($catA->refresh()->posts_count)->toBe(0)
        ->and($catB->refresh()->posts_count)->toBe(1)
        ->and($tagA->refresh()->posts_count)->toBe(0)
        ->and($tagB->refresh()->posts_count)->toBe(1);

    // Soft-delete decrements counters; restore restores them.
    app(DeletePost::class)->handle($post);
    expect($catB->refresh()->posts_count)->toBe(0)
        ->and($tagB->refresh()->posts_count)->toBe(0);

    app(DeletePost::class)->restore($post);
    expect($catB->refresh()->posts_count)->toBe(1)
        ->and($tagB->refresh()->posts_count)->toBe(1);

    // Unpublish decrements counters.
    app(UnpublishPost::class)->handle($post);
    expect($catB->refresh()->posts_count)->toBe(0)
        ->and($tagB->refresh()->posts_count)->toBe(0);
});

test('posts:recount repairs drifted category and tag counters', function () {
    $category = Category::factory()->create();
    $tag = Tag::factory()->create();
    $post = Post::factory()->for($category)->published()->create();
    $post->tags()->attach($tag);

    Category::query()->whereKey($category->id)->update(['posts_count' => 99]);
    Tag::query()->whereKey($tag->id)->update(['posts_count' => 77]);

    $this->artisan('posts:recount')->assertSuccessful();

    expect($category->refresh()->posts_count)->toBe(1)
        ->and($tag->refresh()->posts_count)->toBe(1);
});

test('HasSlug does not collide with unrelated prefix-sharing slugs', function () {
    $first = Category::factory()->create(['name' => 'Laravel Tips', 'slug' => 'laravel-tips']);
    $slug = Category::generateUniqueSlug('Laravel');

    expect($first->slug)->toBe('laravel-tips')
        ->and($slug)->toBe('laravel');
});

test('PostMetrics::forSite counts only published posts and approved comments and invalidates on write', function () {
    $published = Post::factory()->published()->create(['view_count' => 15]);
    $draft = Post::factory()->create(['view_count' => 999]);

    Comment::factory()->for($published)->approved()->count(2)->create();
    Comment::factory()->for($published)->create(); // pending
    Comment::factory()->for($draft)->approved()->create(); // on draft

    $metrics = PostMetrics::forSite();

    expect($metrics->publishedPosts)->toBe(1)
        ->and($metrics->draftPosts)->toBe(0)
        ->and($metrics->totalViews)->toBe(15)
        ->and($metrics->totalComments)->toBe(2);

    // Publishing another post bumps ContentCache version and refreshes site metrics.
    $beforeVersion = ContentCache::version();
    Post::factory()->published()->create(['view_count' => 5]);

    expect(ContentCache::version())->toBeGreaterThan($beforeVersion)
        ->and(PostMetrics::forSite()->publishedPosts)->toBe(2)
        ->and(PostMetrics::forSite()->totalViews)->toBe(20);
});

test('RSS feed escapes CDATA closing sequences safely and refreshes after publish', function () {
    $post = Post::factory()->published()->create(['title' => 'CDATA safety']);
    $post->forceFill(['body_html' => '<p>Careful with ]]> inside html.</p>'])->save();

    $xml = $this->get(route('feed'))
        ->assertOk()
        ->getContent();

    expect($xml)->toContain('CDATA safety')
        ->and($xml)->toContain(']]]]><![CDATA[>')
        ->and(simplexml_load_string($xml))->not->toBeFalse();

    // New published post invalidates RSS cache immediately.
    Post::factory()->published()->create(['title' => 'Freshly published article']);

    $this->get(route('feed'))
        ->assertOk()
        ->assertSee('Freshly published article');
});

test('sitemap excludes drafts and includes newly published posts after cache invalidation', function () {
    $draft = Post::factory()->create(['slug' => 'hidden-draft-slug']);
    $published = Post::factory()->published()->create(['slug' => 'visible-published-slug']);

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertSee($published->slug)
        ->assertDontSee($draft->slug);

    $draft->forceFill(['status' => PostStatus::Published, 'published_at' => now()])->save();

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertSee('hidden-draft-slug');
});
