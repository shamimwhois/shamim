<?php

use App\Enums\AccountRole;
use App\Enums\CommentStatus;
use App\Enums\PostStatus;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ContactInquiry;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;

test('author dashboard API supports full post CRUD, live Markdown preview, comment moderation, and taxonomy management with strict RBAC', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->seller()->create();
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Systems']);
    $tag = Tag::factory()->create(['name' => 'Laravel']);

    // Plain user can create draft & preview Markdown, but cannot publish, moderate comments, or manage taxonomy
    $this->actingAs($user)
        ->postJson('/api/v1/dashboard/editor/preview', ['markdown' => "## Hello\n\nTesting **API** preview."])
        ->assertOk()
        ->assertJsonPath('words', 4);

    $draftRes = $this->actingAs($user)
        ->postJson('/api/v1/dashboard/posts', [
            'title' => 'User Draft Article',
            'body' => '## Draft Body\n\nContent written by standard user.',
            'category_id' => $category->id,
            'tag_ids' => [$tag->id],
            'status' => 'published', // downgraded to draft because user lacks post:publish
        ])
        ->assertCreated()
        ->assertJsonPath('post.status', PostStatus::Draft->value);

    $draftId = (int) $draftRes->json('post.id');

    $this->actingAs($user)->postJson("/api/v1/dashboard/posts/{$draftId}/publish")->assertForbidden();
    $this->actingAs($user)->getJson('/api/v1/dashboard/comments')->assertForbidden();
    $this->actingAs($user)->postJson('/api/v1/dashboard/categories', ['name' => 'Blocked'])->assertForbidden();

    // Seller can publish their own article and moderate comments on their own article
    $sellerPostRes = $this->actingAs($seller)
        ->postJson('/api/v1/dashboard/posts', [
            'title' => 'Seller Architecture Guide',
            'body' => "## Architecture\n\nDeep dive into Laravel 13 APIs on PHP 8.5.",
            'category_id' => $category->id,
            'status' => 'published',
        ])
        ->assertCreated()
        ->assertJsonPath('post.status', PostStatus::Published->value);

    $sellerPostId = (int) $sellerPostRes->json('post.id');

    $this->actingAs($seller)
        ->putJson("/api/v1/dashboard/posts/{$sellerPostId}", [
            'title' => 'Seller Architecture Guide Updated',
            'body' => "## Architecture\n\nUpdated guide with Sanctum details.",
            'category_id' => $category->id,
        ])
        ->assertOk()
        ->assertJsonPath('post.title', 'Seller Architecture Guide Updated');

    $comment = Comment::factory()->create([
        'post_id' => $sellerPostId,
        'user_id' => $user->id,
        'status' => CommentStatus::Pending,
    ]);

    $this->actingAs($seller)
        ->postJson("/api/v1/dashboard/comments/{$comment->id}/approve")
        ->assertForbidden();

    $this->actingAs($admin)
        ->postJson("/api/v1/dashboard/comments/{$comment->id}/approve")
        ->assertOk()
        ->assertJsonPath('comment.status', CommentStatus::Approved->value);

    $this->actingAs($seller)
        ->postJson("/api/v1/dashboard/posts/{$sellerPostId}/unpublish")
        ->assertOk()
        ->assertJsonPath('post.status', PostStatus::Draft->value);

    // Admin manages taxonomy cleanly
    $catRes = $this->actingAs($admin)
        ->postJson('/api/v1/dashboard/categories', ['name' => 'Distributed Systems'])
        ->assertCreated();
    $tagRes = $this->actingAs($admin)
        ->postJson('/api/v1/dashboard/tags', ['name' => 'PostgreSQL'])
        ->assertCreated();

    $this->actingAs($admin)->deleteJson('/api/v1/dashboard/categories/'.$catRes->json('category.id'))->assertOk();
    $this->actingAs($admin)->deleteJson('/api/v1/dashboard/tags/'.$tagRes->json('tag.id'))->assertOk();
    $this->actingAs($admin)->deleteJson("/api/v1/dashboard/posts/{$draftId}")->assertOk();

    expect(Post::query()->find($draftId))->toBeNull();
});

test('admin console API enforces RBAC, protects last admin, triages inquiries, and updates site & CV settings', function () {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->seller()->create();
    $member = User::factory()->create();

    // Non-admins blocked from all admin console endpoints
    $this->actingAs($member)->getJson('/api/v1/admin/overview')->assertForbidden();
    $this->actingAs($seller)->getJson('/api/v1/admin/users')->assertForbidden();
    $this->actingAs($seller)->getJson('/api/v1/admin/payments')->assertForbidden();
    $this->actingAs($seller)->getJson('/api/v1/admin/settings')->assertForbidden();

    // Admin overview & users
    $this->actingAs($admin)
        ->getJson('/api/v1/admin/overview')
        ->assertOk()
        ->assertJsonPath('metrics.php_version', PHP_VERSION);

    // Promote member -> seller, then protect self/last admin
    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/users/{$member->id}/role", ['role' => AccountRole::Seller->value])
        ->assertOk()
        ->assertJsonPath('user.role', AccountRole::Seller->value);

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/users/{$admin->id}/role", ['role' => AccountRole::User->value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    // Inquiry triage
    $inquiry = ContactInquiry::query()->create([
        'name' => 'Hiring Manager',
        'email' => 'hm@example.com',
        'type' => 'hiring',
        'subject' => 'Interview invitation',
        'message' => 'Let us schedule a technical architecture chat.',
    ]);

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/inquiries/{$inquiry->id}", [
            'status' => 'replied',
            'admin_notes' => 'Sent calendar link.',
        ])
        ->assertOk()
        ->assertJsonPath('inquiry.status', 'replied');

    // Site settings & external CV URL validation
    $this->actingAs($admin)
        ->putJson('/api/v1/admin/settings', [
            'brand_name' => 'Shamim Engineering',
            'brand_mark' => 'shamim',
            'availability_status' => 'open',
            'availability_text' => 'Open to Staff & Principal Laravel roles',
            'work_preference' => 'Remote Worldwide',
            'timezone' => 'Asia/Dhaka (UTC+6)',
            'response_sla' => '< 24 hours',
            'cv_mode' => 'external',
            'cv_external_url' => 'https://example.com/shamim-cv.pdf',
            'currency' => 'USD',
            'tax_rate_bps' => 0,
            'business_name' => 'Shamim Engineering Studio',
            'billing_email' => 'billing@shamim.dev',
            'business_address' => 'Dhaka, Bangladesh',
            'tax_id' => 'TIN-001',
            'invoice_footer' => 'Thank you for your business.',
        ])
        ->assertOk()
        ->assertJsonPath('cv_action.mode', 'external')
        ->assertJsonPath('cv_action.url', route('cv.download'));

    $this->get(route('cv.download'))->assertRedirect('https://example.com/shamim-cv.pdf');
});
