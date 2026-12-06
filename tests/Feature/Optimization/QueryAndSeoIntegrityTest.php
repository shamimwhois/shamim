<?php

use App\Actions\Posts\ResolveRelatedPosts;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Support\DashboardNavigation;
use Database\Seeders\CommerceSeeder;
use Illuminate\Support\Facades\DB;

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

test('pending comment count ignores soft-deleted posts and executes only once across dashboard, sidenav, icon rail, and navbar', function () {
    $admin = User::factory()->admin()->create();
    $activePost = Post::factory()->published()->create();
    $deletedPost = Post::factory()->published()->create();

    Comment::factory()->count(2)->for($activePost)->create(['status' => 'pending']);
    Comment::factory()->count(4)->for($deletedPost)->create(['status' => 'pending']);
    $deletedPost->delete();

    expect(DashboardNavigation::pendingCommentCount($admin))->toBe(2);

    DB::enableQueryLog();
    DB::flushQueryLog();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

    $commentCountQueries = collect(DB::getQueryLog())
        ->filter(fn (array $q): bool => str_contains(strtolower($q['query']), 'count(*)') && str_contains(strtolower($q['query']), '"comments"'))
        ->count();

    // Admin Dashboard, sidenav, collapsed rail, and navbar all share ONE request-memoized query.
    expect($commentCountQueries)->toBe(1);
});
