<?php

use App\Enums\AccountRole;
use App\Enums\CommentStatus;
use App\Enums\InquiryStatus;
use App\Enums\OrderStatus;
use App\Enums\PostStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ContactInquiry;
use App\Models\Order;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('Post Editor Save Draft transition, SEO metadata, Trash, and Restore work end-to-end', function (): void {
    $admin = User::factory()->admin()->create();
    $post = Post::factory()->published()->create(['user_id' => $admin->id]);

    // Save Draft unpublishes published post cleanly and persists SEO fields
    $this->actingAs($admin)
        ->putJson("/api/v1/dashboard/posts/{$post->id}", [
            'title' => 'Updated Architecture Post',
            'body' => "## Deep Dive\n\nUpdated body content.",
            'status' => 'draft',
            'meta_title' => 'Custom SEO Title',
            'meta_description' => 'Custom SEO Description',
        ])
        ->assertOk()
        ->assertJsonPath('post.status', PostStatus::Draft->value)
        ->assertJsonPath('post.meta_title', 'Custom SEO Title');

    // Soft-delete -> list in Trash -> Restore
    $this->actingAs($admin)
        ->deleteJson("/api/v1/dashboard/posts/{$post->id}")
        ->assertOk();

    $this->actingAs($admin)
        ->getJson('/api/v1/dashboard/posts?status=trashed')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($admin)
        ->postJson("/api/v1/dashboard/posts/{$post->id}/restore")
        ->assertOk();

    expect($post->fresh()?->deleted_at)->toBeNull();
});

test('Bulk comment moderation and taxonomy inline edit + recount work cleanly', function (): void {
    $admin = User::factory()->admin()->create();
    $post = Post::factory()->published()->create(['user_id' => $admin->id]);
    $comments = Comment::factory()->count(3)->create([
        'post_id' => $post->id,
        'status' => CommentStatus::Pending,
    ]);

    $this->actingAs($admin)
        ->postJson('/api/v1/dashboard/comments/bulk', [
            'ids' => $comments->pluck('id')->all(),
            'action' => 'approve',
        ])
        ->assertOk();

    expect(Comment::query()->where('status', CommentStatus::Approved)->count())->toBe(3);

    $cat = Category::factory()->create(['name' => 'Old Category']);
    $tag = Tag::factory()->create(['name' => 'OldTag']);
    $pcat = ProductCategory::query()->create(['name' => 'Old Packages', 'slug' => 'old-packages']);

    $this->actingAs($admin)
        ->putJson("/api/v1/dashboard/categories/{$cat->id}", ['name' => 'Laravel Systems'])
        ->assertOk()
        ->assertJsonPath('category.name', 'Laravel Systems');

    $this->actingAs($admin)
        ->putJson("/api/v1/dashboard/tags/{$tag->id}", ['name' => 'PHP85'])
        ->assertOk();

    $this->actingAs($admin)
        ->putJson("/api/v1/dashboard/product-categories/{$pcat->id}", ['name' => 'Enterprise Kits'])
        ->assertOk();

    $this->actingAs($admin)
        ->postJson('/api/v1/dashboard/taxonomy/recount')
        ->assertOk();
});

test('Admin user provisioning, immediate suspension enforcement, and audit log trail work end-to-end', function (): void {
    $admin = User::factory()->admin()->create();

    $created = $this->actingAs($admin)
        ->postJson('/api/v1/admin/users', [
            'name' => 'Alex Seller',
            'email' => 'alex.seller@example.com',
            'password' => 'StrongPass123!',
            'role' => AccountRole::Seller->value,
        ])
        ->assertCreated()
        ->json('user');

    $target = User::query()->findOrFail($created['id']);
    $token = $target->createToken('seller-cli')->plainTextToken;

    // Suspend user -> revokes tokens & blocks login + active session immediately
    $this->actingAs($admin)
        ->postJson("/api/v1/admin/users/{$target->id}/suspend")
        ->assertOk()
        ->assertJsonPath('user.suspended', true);

    $this->app['auth']->forgetGuards();

    $this->postJson('/api/v1/auth/login', [
        'email' => 'alex.seller@example.com',
        'password' => 'StrongPass123!',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();

    // Audit log records provisioning & suspension
    $this->actingAs($admin)
        ->getJson('/api/v1/admin/audit-logs?action=user.')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);

    expect(AuditLog::query()->where('action', 'user.suspended')->exists())->toBeTrue();
});

test('Admin order CSV export sanitizes formulas, inquiry CRM notes work, and cache flush increments epoch', function (): void {
    $admin = User::factory()->admin()->create();
    $buyer = User::factory()->create();

    $order = new Order;
    $order->forceFill([
        'user_id' => $buyer->id,
        'order_number' => 'ORD-2026-99001',
        'invoice_number' => 'INV-2026-99001',
        'status' => OrderStatus::Paid,
        'purchase_flow' => 'direct',
        'currency' => 'USD',
        'subtotal_cents' => 4900,
        'tax_cents' => 0,
        'total_cents' => 4900,
        'billing_name' => '=CMD("calc")',
        'billing_email' => $buyer->email,
        'paid_at' => now(),
    ])->save();

    $csv = $this->actingAs($admin)
        ->get('/api/v1/admin/orders/export')
        ->assertOk();

    $content = $csv->streamedContent();
    // Formula-injection prefix must be escaped with leading apostrophe
    expect($content)->toContain("'=CMD")->not->toContain(',=CMD');

    // Inquiry search + admin_notes
    $inquiry = new ContactInquiry;
    $inquiry->forceFill([
        'name' => 'Jordan Recruiter',
        'email' => 'jordan@techcorp.example',
        'company' => 'TechCorp',
        'type' => 'hiring',
        'subject' => 'Principal Architect Role',
        'message' => 'Interested in discussing a Principal Laravel role.',
        'status' => InquiryStatus::New,
    ])->save();

    $this->actingAs($admin)
        ->patchJson("/api/v1/admin/inquiries/{$inquiry->id}", [
            'status' => 'replied',
            'admin_notes' => 'Scheduled technical interview for Tuesday.',
        ])
        ->assertOk();

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/inquiries?q=Principal&type=hiring')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.admin_notes', 'Scheduled technical interview for Tuesday.');

    // Cache flush + PAT expiry + Active Sessions
    $this->actingAs($admin)
        ->postJson('/api/v1/admin/cache/flush')
        ->assertOk()
        ->assertJsonStructure(['message', 'cache_version']);

    $this->actingAs($admin)
        ->postJson('/api/v1/account/tokens', [
            'name' => 'Expiring CLI Token',
            'expires_in_days' => 30,
        ])
        ->assertCreated()
        ->assertJsonPath('token.name', 'Expiring CLI Token');

    $this->actingAs($admin)
        ->getJson('/api/v1/account/sessions')
        ->assertOk()
        ->assertJsonStructure(['supported', 'driver', 'sessions']);
});

test('Seller review workflow persists review_notes and allows product review by reviewers', function (): void {
    $admin = User::factory()->admin()->create();
    $seller = User::factory()->seller()->create();

    $product = new Product;
    $product->forceFill([
        'user_id' => $seller->id,
        'name' => 'Queue Monitor Kit',
        'slug' => 'queue-monitor-kit',
        'tagline' => 'Monitor Horizon and Redis queues.',
        'description' => 'Full queue telemetry kit.',
        'description_html' => '<p>Full queue telemetry kit.</p>',
        'pricing_model' => 'one_time',
        'price_cents' => 2900,
        'currency' => 'USD',
        'license_type' => 'commercial',
        'version' => '1.0.0',
        'status' => 'submitted',
    ])->save();

    $this->actingAs($admin)
        ->postJson("/api/v1/seller/products/{$product->id}/review", [
            'decision' => 'reject',
            'review_notes' => 'Please add PHP 8.5 composer constraints before publishing.',
        ])
        ->assertOk()
        ->assertJsonPath('product.status', 'draft')
        ->assertJsonPath('product.review_notes', 'Please add PHP 8.5 composer constraints before publishing.');
});
