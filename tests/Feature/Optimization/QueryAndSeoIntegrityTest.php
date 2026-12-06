<?php

use App\Actions\Posts\ResolveRelatedPosts;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\CommerceSeeder;

test('Post::search escapes literal SQLite LIKE metacharacters so % and _ never act as wildcards', function () {
    $literal = Post::factory()->published()->create([
        'title' => 'Achieving 100% uptime with snake_case columns',
    ]);
    Post::factory()->published()->create([
        'title' => 'Achieving 1000 requests with snakexcase columns',
    ]);

    $percentMatches = Post::query()->published()->search('100%')->pluck('id')->all();
    $underscoreMatches = Post::query()->published()->search('snake_case')->pluck('id')->all();

    expect($percentMatches)->toBe([$literal->id])
        ->and($underscoreMatches)->toBe([$literal->id]);
});

test('ResolveRelatedPosts exposes approved comments as comments_count for post cards', function () {
    $category = Category::factory()->create();
    $anchor = Post::factory()->published()->for($category)->create();
    $sibling = Post::factory()->published()->for($category)->create();

    Comment::factory()->approved()->count(3)->for($sibling)->create();
    Comment::factory()->count(2)->for($sibling)->create(['status' => 'pending']);

    $related = app(ResolveRelatedPosts::class)->handle($anchor, 3);

    expect($related)->toHaveCount(1)
        ->and((int) $related->first()->comments_count)->toBe(3);
});

test('sitemap includes canonical portfolio and marketplace product URLs and excludes noindex query filters', function () {
    $this->seed(CommerceSeeder::class);

    $category = Category::factory()->create(['slug' => 'architecture']);
    $post = Post::factory()->published()->for($category)->create();
    $product = Product::query()->published()->firstOrFail();

    $xml = $this->get(route('sitemap'))
        ->assertOk()
        ->getContent();

    expect($xml)
        ->toContain(route('home'))
        ->toContain(route('resume'))
        ->toContain(route('social.index'))
        ->toContain(route('marketplace.index'))
        ->toContain(route('blog.show', $post))
        ->toContain(route('marketplace.show', $product))
        ->not->toContain('?category=')
        ->not->toContain('?tag=');
});

test('dashboard overview pending comment metrics ignore soft-deleted posts', function () {
    $admin = User::factory()->admin()->create();
    $activePost = Post::factory()->published()->create();
    $deletedPost = Post::factory()->published()->create();

    Comment::factory()->count(2)->for($activePost)->create(['status' => 'pending']);
    Comment::factory()->count(4)->for($deletedPost)->create(['status' => 'pending']);
    $deletedPost->delete();

    $this->actingAs($admin)
        ->getJson('/api/v1/dashboard/overview')
        ->assertOk()
        ->assertJsonPath('metrics.pending_comments', 2);
});
