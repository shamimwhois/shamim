<?php

use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\get;

/**
 * Unified Social Hub & Community Stream — backed by real published posts and verified social channels.
 */
it('renders verified social channels and real published posts on /social and permanently redirects /feed', function (): void {
    $author = User::factory()->seller()->create(['name' => 'Amina Karim']);
    $category = Category::factory()->create(['name' => 'Architecture', 'slug' => 'architecture']);

    Post::factory()->for($author)->for($category)->published()->count(7)->create();
    Post::factory()->for($author)->for($category)->create(['title' => 'Secret unpublished draft']);

    get('/feed')
        ->assertStatus(301)
        ->assertRedirect('/social');

    get(route('social.index'))
        ->assertOk()
        ->assertSee('Social channels &amp; community stream.', false)
        ->assertSee('GitHub')
        ->assertSee('LinkedIn')
        ->assertSee('X (Twitter)')
        ->assertSee('Published notes &amp; active discussions.', false)
        ->assertSee('Amina Karim')
        ->assertSee('Architecture')
        ->assertSee('Load more posts')
        ->assertDontSee('Secret unpublished draft')
        ->assertDontSee('Daniel Okafor')
        ->assertDontSee('Priya Menon')
        ->assertDontSee('Post to feed');
});

it('filters posts by URL-bound category, tag, search, and sort state', function (): void {
    $author = User::factory()->seller()->create();
    $backend = Category::factory()->create(['name' => 'Backend', 'slug' => 'backend']);
    $frontend = Category::factory()->create(['name' => 'Frontend', 'slug' => 'frontend']);
    $tag = Tag::factory()->create(['name' => 'PostgreSQL', 'slug' => 'postgresql']);

    $discussed = Post::factory()->for($author)->for($backend)->published()->create([
        'title' => 'Indexing composite keys cleanly',
        'view_count' => 10,
    ]);
    $discussed->tags()->attach($tag);
    Comment::factory()->for($discussed)->approved()->count(3)->create();

    Post::factory()->for($author)->for($backend)->published()->create([
        'title' => 'Zero-downtime queue deploys',
        'view_count' => 500,
    ]);

    Post::factory()->for($author)->for($frontend)->published()->create([
        'title' => 'CSS grid subgrids',
        'view_count' => 900,
    ]);

    Livewire::withQueryParams(['category' => 'backend', 'tag' => 'postgresql', 'sort' => 'discussed'])
        ->test('pages::social')
        ->assertOk()
        ->assertSee('Indexing composite keys cleanly')
        ->assertDontSee('Zero-downtime queue deploys')
        ->assertDontSee('CSS grid subgrids')
        ->assertSee('1 matching post');

    Livewire::withQueryParams(['category' => 'backend', 'sort' => 'popular'])
        ->test('pages::social')
        ->assertOk()
        ->assertSeeInOrder(['Zero-downtime queue deploys', 'Indexing composite keys cleanly']);
});

it('degrades a crafted query string to the default stream', function (): void {
    $post = Post::factory()->published()->create(['title' => 'Resilient query handling']);

    Livewire::withQueryParams(['category' => 'privilege-escalation', 'tag' => 'nonexistent', 'sort' => 'hot'])
        ->test('pages::social')
        ->assertOk()
        ->assertSet('category', '')
        ->assertSet('tag', '')
        ->assertSet('sort', 'latest')
        ->assertSee($post->title);
});
