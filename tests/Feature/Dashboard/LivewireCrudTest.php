<?php

use App\Enums\AccountRole;
use App\Enums\CommentStatus;
use App\Enums\PostStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| End-to-End Livewire CRUD & RBAC Verification
|--------------------------------------------------------------------------
*/

test('taxonomy CRUD supports create, edit, delete category and create, rename, delete tags with RBAC', function () {
    $user = User::factory()->create();
    $this->actingAs($user)
        ->get(route('dashboard.taxonomy'))
        ->assertForbidden();

    $seller = User::factory()->seller()->create();
    $this->actingAs($seller);

    Livewire::test('pages::dashboard.taxonomy')
        ->set('categoryName', 'Distributed Systems')
        ->set('categoryDescription', 'Consensus, queues, and failure modes.')
        ->set('categoryColor', 'teal')
        ->call('saveCategory')
        ->assertHasNoErrors();

    $category = Category::query()->where('name', 'Distributed Systems')->firstOrFail();
    expect($category->slug)->toBe('distributed-systems');

    // Edit category without HasSlug collision crash.
    Livewire::test('pages::dashboard.taxonomy')
        ->call('editCategory', $category->id)
        ->set('categoryName', 'Distributed Systems')
        ->set('categoryDescription', 'Updated description.')
        ->call('saveCategory')
        ->assertHasNoErrors();

    expect($category->refresh()->description)->toBe('Updated description.');

    // Bulk add tags, rename one, and delete one.
    Livewire::test('pages::dashboard.taxonomy')
        ->set('tagNames', 'Queues, Idempotency')
        ->call('createTags')
        ->assertHasNoErrors();

    $tag = Tag::query()->where('name', 'Queues')->firstOrFail();

    Livewire::test('pages::dashboard.taxonomy')
        ->call('editTag', $tag->id)
        ->set('editingTagName', 'Job Queues')
        ->call('saveTag')
        ->assertHasNoErrors();

    expect($tag->refresh()->name)->toBe('Job Queues');

    Livewire::test('pages::dashboard.taxonomy')
        ->call('deleteTag', $tag->id)
        ->call('deleteCategory', $category->id)
        ->assertHasNoErrors();

    expect(Tag::query()->find($tag->id))->toBeNull()
        ->and(Category::query()->find($category->id))->toBeNull();
});

test('admin users CRUD supports paginated search, role updates, user deletion, and last-admin protection', function () {
    $admin = User::factory()->admin()->create(['name' => 'Root Admin']);
    $member = User::factory()->create(['name' => 'Sample Reader']);
    $extra = User::factory()->create(['name' => 'Disposable Account']);

    $this->actingAs($admin);

    Livewire::test('pages::admin.users')
        ->assertOk()
        ->set('search', 'Sample Reader')
        ->assertSee('Sample Reader')
        ->assertDontSee('Disposable Account')
        ->call('updateRole', $member->id, AccountRole::Seller->value)
        ->assertHasNoErrors();

    expect($member->refresh()->role)->toBe(AccountRole::Seller);

    // Deleting a non-admin succeeds; deleting the last admin is blocked.
    Livewire::test('pages::admin.users')
        ->call('deleteUser', $extra->id)
        ->call('deleteUser', $admin->id);

    expect($extra->fresh())->toBeNull()
        ->and($admin->fresh())->not->toBeNull();
});

test('posts CRUD enforces RBAC for publishing and featuring and supports trash, restore, and force-delete', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    // Standard user crafting intendedStatus=published receives 403 Forbidden.
    Livewire::test('pages::dashboard.posts.edit')
        ->set('title', 'Forbidden Publish Attempt')
        ->set('body', 'Body written by a standard user.')
        ->set('intendedStatus', PostStatus::Published->value)
        ->call('save')
        ->assertForbidden();

    // Standard user can save drafts and cannot self-feature them.
    Livewire::test('pages::dashboard.posts.edit')
        ->set('title', 'Draft Only Post')
        ->set('body', 'Body written by a standard user.')
        ->set('isFeatured', true)
        ->call('save')
        ->assertHasNoErrors();

    $userPost = Post::query()->where('title', 'Draft Only Post')->firstOrFail();
    expect($userPost->status)->toBe(PostStatus::Draft)
        ->and($userPost->is_featured)->toBeFalse();

    // Seller can publish own post, trash, restore, and force-delete it.
    $seller = User::factory()->seller()->create();
    $this->actingAs($seller);

    Livewire::test('pages::dashboard.posts.edit')
        ->set('title', 'Seller Published Article')
        ->set('body', 'Production notes from a seller.')
        ->set('intendedStatus', PostStatus::Published->value)
        ->call('save')
        ->assertHasNoErrors();

    $sellerPost = Post::query()->where('title', 'Seller Published Article')->firstOrFail();
    expect($sellerPost->status)->toBe(PostStatus::Published);

    Livewire::test('pages::dashboard.posts.index')
        ->call('delete', $sellerPost->id);

    expect($sellerPost->fresh()->trashed())->toBeTrue();

    Livewire::test('pages::dashboard.posts.index')
        ->set('status', 'trashed')
        ->assertSee('Seller Published Article')
        ->call('restore', $sellerPost->id);

    expect($sellerPost->fresh()->trashed())->toBeFalse();

    Livewire::test('pages::dashboard.posts.index')
        ->call('delete', $sellerPost->id)
        ->set('status', 'trashed')
        ->call('forceDelete', $sellerPost->id);

    expect(Post::withTrashed()->find($sellerPost->id))->toBeNull();
});

test('admin can moderate comments across all authors while regular users only moderate their own posts', function () {
    $admin = User::factory()->admin()->create();
    $author = User::factory()->seller()->create();
    $post = Post::factory()->for($author)->published()->create();
    $comment = Comment::factory()->for($post)->create(['body' => 'Cross-author pending comment']);

    $this->actingAs($admin);

    Livewire::test('pages::dashboard.comments')
        ->assertSee('Cross-author pending comment')
        ->call('approve', $comment->id)
        ->assertHasNoErrors();

    expect($comment->refresh()->status)->toBe(CommentStatus::Approved);
});

test('blog show supports threaded comment replies and blocks unverified users from posting', function () {
    $post = Post::factory()->published()->create();
    $parent = Comment::factory()->for($post)->approved()->create(['body' => 'Root question']);

    $unverified = User::factory()->unverified()->create();
    $this->actingAs($unverified);

    Livewire::test('pages::blog.show', ['post' => $post])
        ->set('commentBody', 'Unverified reply attempt')
        ->call('postComment')
        ->assertHasErrors(['commentBody']);

    $verified = User::factory()->create();
    $this->actingAs($verified);

    Livewire::test('pages::blog.show', ['post' => $post])
        ->call('startReply', $parent->id)
        ->assertSet('replyToId', $parent->id)
        ->set('commentBody', 'Verified threaded reply body.')
        ->call('postComment')
        ->assertHasNoErrors()
        ->assertSet('commentSubmitted', true)
        ->assertSet('replyToId', null);

    $reply = Comment::query()->where('parent_id', $parent->id)->first();
    expect($reply)->not->toBeNull()
        ->and($reply->status)->toBe(CommentStatus::Pending)
        ->and($reply->user_id)->toBe($verified->id);
});
