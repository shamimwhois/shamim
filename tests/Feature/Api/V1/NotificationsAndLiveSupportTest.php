<?php

declare(strict_types=1);

use App\Actions\Commerce\FulfillOrder;
use App\Enums\AccountRole;
use App\Models\AiConversation;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\CommerceSeeder;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Support\Facades\Auth;

beforeEach(function (): void {
    $this->seed([
        PortfolioSeeder::class,
        CommerceSeeder::class,
    ]);
});

it('notifies admins in real time for visitor chat, member join, live handoff, and notifies signed-in client on admin support reply', function (): void {
    $admin = User::factory()->create(['role' => AccountRole::Admin, 'name' => 'Shamim Admin']);
    $client = User::factory()->create(['role' => AccountRole::User, 'name' => 'Farhana Client', 'email' => 'farhana@client.test']);

    // 1. Guests cannot access notifications
    $this->getJson('/api/v1/notifications')->assertUnauthorized();

    // 2. Signed-in member opens chat -> Admin receives member_chat_joined notification
    $startRes = $this->actingAs($client, 'sanctum')
        ->postJson('/api/v1/assistant/conversations', ['locale' => 'en'])
        ->assertCreated();

    $publicId = (string) $startRes->json('conversation.public_id');
    $assistantToken = (string) $startRes->json('session_token');

    Auth::forgetGuards();
    $adminNotifs = $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/notifications')
        ->assertOk();

    expect($adminNotifs->json('unread_count'))->toBeGreaterThanOrEqual(1);
    $joinedNotif = collect($adminNotifs->json('data'))->firstWhere('type', UserNotification::TYPE_MEMBER_CHAT_JOINED);
    expect($joinedNotif)->not->toBeNull()
        ->and($joinedNotif['action_payload']['conversation_public_id'] ?? null)->toBe($publicId)
        ->and($joinedNotif['action_payload']['workspace_section'] ?? null)->toBe('inbox');

    $cursorId = (int) $adminNotifs->json('latest_id');

    // 3. Client sends a chat message -> Admin receives chat_message notification incrementally via after_id
    Auth::forgetGuards();
    $this->actingAs($client, 'sanctum')
        ->withHeader('X-Assistant-Token', $assistantToken)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/messages", [
            'body' => 'Hello Shamim, I need a Laravel SaaS architecture audit this week.',
        ])
        ->assertCreated();

    Auth::forgetGuards();
    $deltaRes = $this->actingAs($admin, 'sanctum')
        ->getJson("/api/v1/notifications?after_id={$cursorId}")
        ->assertOk();

    $chatNotif = collect($deltaRes->json('data'))->firstWhere('type', UserNotification::TYPE_CHAT_MESSAGE);
    expect($chatNotif)->not->toBeNull()
        ->and($chatNotif['title'])->toContain('Farhana Client')
        ->and($chatNotif['body'])->toContain('Laravel SaaS architecture audit');

    // 4. Client requests live human handoff -> Admin receives urgent human_handoff notification
    Auth::forgetGuards();
    $this->actingAs($client, 'sanctum')
        ->withHeader('X-Assistant-Token', $assistantToken)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/handoff", [
            'consent' => true,
            'visitor_name' => 'Farhana Client',
            'visitor_email' => 'farhana@client.test',
            'reason' => 'Urgent live support needed for deployment',
        ])
        ->assertOk();

    Auth::forgetGuards();
    $handoffFeed = $this->actingAs($admin, 'sanctum')
        ->getJson('/api/v1/notifications')
        ->assertOk();
    $handoffNotif = collect($handoffFeed->json('data'))->firstWhere('type', UserNotification::TYPE_HUMAN_HANDOFF);
    expect($handoffNotif)->not->toBeNull()
        ->and($handoffNotif['severity'])->toBe(UserNotification::SEVERITY_URGENT);

    // 5. Admin replies from Support Desk -> Client receives real-time admin_reply notification
    Auth::forgetGuards();
    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/v1/admin/automation/conversations/{$publicId}/reply", [
            'body' => 'Hi Farhana! I am online now — let us review your Laravel stack.',
        ])
        ->assertCreated();

    Auth::forgetGuards();
    $clientNotifs = $this->actingAs($client, 'sanctum')
        ->getJson('/api/v1/notifications')
        ->assertOk();

    $replyNotif = collect($clientNotifs->json('data'))->firstWhere('type', UserNotification::TYPE_ADMIN_REPLY);
    expect($replyNotif)->not->toBeNull()
        ->and($replyNotif['body'])->toContain('review your Laravel stack')
        ->and($replyNotif['action_payload']['conversation_public_id'] ?? null)->toBe($publicId);

    // 6. Strict IDOR protection: Client cannot mark Admin's notification read
    $adminNotifId = (int) $handoffNotif['id'];
    Auth::forgetGuards();
    $this->actingAs($client, 'sanctum')
        ->postJson("/api/v1/notifications/{$adminNotifId}/read")
        ->assertNotFound();

    // 7. Admin marks single notification read and then marks all read
    Auth::forgetGuards();
    $this->actingAs($admin, 'sanctum')
        ->postJson("/api/v1/notifications/{$adminNotifId}/read")
        ->assertOk()
        ->assertJsonPath('notification.is_read', true);

    $this->actingAs($admin, 'sanctum')
        ->postJson('/api/v1/notifications/read-all')
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    // 8. Admin updates live support conversation status to resolved & back to ai_active
    $this->actingAs($admin, 'sanctum')
        ->patchJson("/api/v1/admin/automation/conversations/{$publicId}/status", [
            'status' => AiConversation::STATUS_RESOLVED,
        ])
        ->assertOk();

    expect(AiConversation::query()->where('public_id', $publicId)->value('status'))
        ->toBe(AiConversation::STATUS_RESOLVED);
});

it('notifies admins on hiring inquiry and review submission and notifies both admin and buyer on order fulfillment', function (): void {
    $admin = User::factory()->create(['role' => AccountRole::Admin]);
    $buyer = User::factory()->create(['role' => AccountRole::User, 'name' => 'Tanvir Buyer']);

    // 1. Public multi-role hiring inquiry -> Admin notification
    $this->postJson('/api/v1/inquiries', [
        'name' => 'Recruiter Lead',
        'email' => 'recruiter@enterprise.io',
        'company' => 'Enterprise Cloud',
        'type' => 'hiring',
        'hiring_role' => 'senior_developer',
        'engagement_model' => 'full_time',
        'subject' => 'Senior Laravel Engineer Role',
        'message' => 'We would like to discuss a Senior Laravel Engineer position on our core platform team.',
    ])->assertCreated();

    // 2. Public verified customer review -> Admin notification
    $this->postJson('/api/v1/reviews', [
        'reviewer_name' => 'Elena Rostova',
        'reviewer_email' => 'elena@fintech.dev',
        'service_category' => 'custom_build',
        'rating' => 5,
        'quality_rating' => 5,
        'communication_rating' => 5,
        'timeliness_rating' => 5,
        'would_recommend' => true,
        'headline' => 'Flawless delivery',
        'body' => 'Delivered a hardened Laravel 13 architecture ahead of schedule with complete test coverage.',
    ])->assertCreated();

    // 3. Paid order creation + fulfillment -> Admin (new_order) + Buyer (payment_verified) notifications
    $product = Product::query()->where('status', 'published')->where('price_cents', '>', 0)->firstOrFail();
    $orderRes = $this->actingAs($buyer, 'sanctum')
        ->postJson('/api/v1/orders', [
            'flow' => 'direct',
            'product_ids' => [$product->id],
        ])
        ->assertCreated();

    $orderNumber = (string) $orderRes->json('order.order_number');
    $order = Order::query()->where('order_number', $orderNumber)->firstOrFail();
    app(FulfillOrder::class)->handle($order);

    $adminTypes = UserNotification::query()
        ->where('user_id', $admin->id)
        ->pluck('type')
        ->all();

    expect($adminTypes)
        ->toContain(UserNotification::TYPE_NEW_INQUIRY)
        ->toContain(UserNotification::TYPE_NEW_REVIEW)
        ->toContain(UserNotification::TYPE_NEW_ORDER);

    $buyerTypes = UserNotification::query()
        ->where('user_id', $buyer->id)
        ->pluck('type')
        ->all();

    expect($buyerTypes)->toContain(UserNotification::TYPE_PAYMENT_VERIFIED);
});
