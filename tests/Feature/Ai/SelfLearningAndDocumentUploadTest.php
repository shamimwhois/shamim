<?php

declare(strict_types=1);

use App\Models\AiAttachment;
use App\Models\AiKnowledgeEntry;
use App\Models\AiLearningRun;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\AiBrain\AiBrainPricingEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('client can upload TXT and DOCX project specs, AI Brain extracts requirements, computes itemized USD+BDT pricing, and Admin downloads privately', function (): void {
    Storage::fake('local');

    $created = $this->postJson('/api/v1/assistant/conversations', ['locale' => 'en', 'mode' => 'intake'])->assertCreated();
    $publicId = (string) $created->json('conversation.public_id');
    $token = (string) $created->json('session_token');

    // 1. Upload plain text project spec
    $txtSpec = UploadedFile::fake()->createWithContent(
        'ecommerce-spec.txt',
        "Project: Multi-vendor Fashion E-Commerce Marketplace.\nRequired modules: bKash and SSLCommerz checkout, Seller dashboard, Inventory tracking, Mobile app.\nTimeline: 4 weeks urgent launch.",
    );

    $uploadRes = $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/attachments", [
            'file' => $txtSpec,
            'note' => 'Please estimate cost for this marketplace spec.',
        ])
        ->assertCreated();

    $uploadRes->assertJsonPath('attachment.scan_status', AiAttachment::SCAN_CLEAN)
        ->assertJsonPath('attachment.has_extracted_text', true)
        ->assertJsonPath('conversation.pricing_estimate.ready', true);

    $attachmentPublicId = (string) $uploadRes->json('attachment.public_id');
    $minUsd = (int) $uploadRes->json('conversation.pricing_estimate.min_usd');
    $maxUsd = (int) $uploadRes->json('conversation.pricing_estimate.max_usd');
    expect($minUsd)->toBeGreaterThanOrEqual(800);
    expect($maxUsd)->toBeGreaterThan($minUsd);
    expect((string) $uploadRes->json('conversation.pricing_estimate.formatted_bdt'))->toContain('৳');

    // Stored privately on local disk (NOT in public disk)
    $attachment = AiAttachment::query()->where('public_id', $attachmentPublicId)->firstOrFail();
    Storage::disk('local')->assertExists($attachment->stored_path);

    // 2. Upload valid minimal DOCX spec
    $docxPath = tempnam(sys_get_temp_dir(), 'docx_');
    $zip = new ZipArchive;
    $zip->open((string) $docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
    $zip->addFromString(
        'word/document.xml',
        '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Need ERP warehouse sync and role-based permissions with Stripe billing.</w:t></w:r></w:p></w:body></w:document>',
    );
    $zip->close();

    $docxFile = new UploadedFile(
        (string) $docxPath,
        'erp-addons.docx',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        null,
        true,
    );

    $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/attachments", ['file' => $docxFile])
        ->assertCreated()
        ->assertJsonPath('attachment.extension', 'docx')
        ->assertJsonPath('attachment.scan_status', AiAttachment::SCAN_CLEAN)
        ->assertJsonPath('attachment.has_extracted_text', true);

    // 3. Admin downloads attachment safely with strict security headers
    $admin = User::factory()->admin()->create();
    $download = $this->actingAs($admin)
        ->get("/api/v1/admin/automation/attachments/{$attachmentPublicId}/download")
        ->assertOk();

    $download->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', 'sandbox');
});

test('dynamic pricing scales accurately as client adds modules, mobile apps, and urgent timelines', function (): void {
    $engine = app(AiBrainPricingEngine::class);

    $simple = $engine->estimate([
        'project_category' => 'ecommerce',
        'features' => ['Product Catalog'],
        'platform' => 'Web App',
    ]);

    $complex = $engine->estimate([
        'project_category' => 'ecommerce',
        'features' => ['Multi-Vendor Marketplace', 'Admin Dashboard & RBAC', 'Real-Time Chat & Notifications', 'AI Assistant / Automation'],
        'integrations' => ['bKash', 'SSLCommerz', 'Stripe'],
        'platform' => 'Web + Mobile App',
        'timeline' => 'Urgent 2 weeks launch',
    ]);

    expect($simple['ready'])->toBeTrue();
    expect($complex['ready'])->toBeTrue();
    expect($complex['min_usd'])->toBeGreaterThan($simple['min_usd']);
    expect($complex['line_items'])->not->toBeEmpty();
    expect($complex['multiplier_notes'])->not->toBeEmpty();
});

test('visitor feedback, Admin reply auto-learning, manual data tuning, and self-training cycle work end-to-end', function (): void {
    $admin = User::factory()->admin()->create();

    // 1. Visitor starts conversation and asks about a SaaS project
    $created = $this->postJson('/api/v1/assistant/conversations', ['locale' => 'en', 'mode' => 'discovery'])->assertCreated();
    $publicId = (string) $created->json('conversation.public_id');
    $token = (string) $created->json('session_token');

    $turn1 = $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/messages", [
            'body' => 'I want to build a B2B multi-tenant SaaS with Stripe subscriptions and analytics.',
        ])
        ->assertCreated();

    $aiMessageId = (int) $turn1->json('reply_message.id');
    expect($turn1->json('conversation.pricing_estimate.ready'))->toBeTrue();

    // 2. Visitor votes 👍 helpful on AI reply
    $this->withHeader('X-Assistant-Token', $token)
        ->postJson("/api/v1/assistant/conversations/{$publicId}/messages/{$aiMessageId}/feedback", [
            'feedback' => AiMessage::FEEDBACK_HELPFUL,
            'note' => 'Clear pricing breakdown!',
        ])
        ->assertOk()
        ->assertJsonPath('ai_message.feedback', AiMessage::FEEDBACK_HELPFUL);

    // 3. Admin sends a live reply -> automatically teaches AI Brain an approved memory entry
    $this->actingAs($admin)
        ->postJson("/api/v1/admin/automation/conversations/{$publicId}/reply", [
            'body' => 'For multi-tenant SaaS platforms we always split delivery into 3 paid milestones with automated Pest CI coverage and tenant isolation audits.',
        ])
        ->assertCreated();

    expect(AiKnowledgeEntry::query()
        ->where('source_type', AiKnowledgeEntry::SOURCE_ADMIN_REPLY)
        ->where('status', AiKnowledgeEntry::STATUS_APPROVED)
        ->count())->toBe(1);

    // 4. Admin creates, edits, approves, and deletes manual tuning entries
    $createdEntry = $this->actingAs($admin)
        ->postJson('/api/v1/admin/automation/brain/entries', [
            'category' => 'faq',
            'title' => 'Post-Launch Maintenance SLA',
            'trigger_keywords' => ['maintenance', 'support', 'sla'],
            'content' => 'Every custom project includes 30 days of complimentary bug-fix warranty after production launch.',
            'confidence_score' => 96,
            'status' => AiKnowledgeEntry::STATUS_APPROVED,
        ])
        ->assertCreated();

    $entryId = (int) $createdEntry->json('entry.id');

    $this->actingAs($admin)
        ->putJson("/api/v1/admin/automation/brain/entries/{$entryId}", [
            'confidence_score' => 99,
            'status' => AiKnowledgeEntry::STATUS_APPROVED,
        ])
        ->assertOk()
        ->assertJsonPath('entry.confidence_score', 99);

    // 5. Admin triggers manual self-training cycle + checks Brain Overview payload
    $this->actingAs($admin)
        ->postJson('/api/v1/admin/automation/brain/train')
        ->assertOk()
        ->assertJsonPath('run.trigger_type', 'manual');

    $this->actingAs($admin)
        ->getJson('/api/v1/admin/automation/brain')
        ->assertOk()
        ->assertJsonPath('stats.helpful_votes', 1)
        ->assertJsonStructure(['stats', 'categories', 'entries', 'runs']);

    // 6. CLI scheduled self-training command succeeds
    $this->artisan('ai:self-train', ['--trigger' => 'scheduled'])->assertSuccessful();
    expect(AiLearningRun::query()->count())->toBeGreaterThanOrEqual(2);

    // Cleanup deletion check
    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/automation/brain/entries/{$entryId}")
        ->assertOk();
});
