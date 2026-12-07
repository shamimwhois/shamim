<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_knowledge_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 40)->index();
            $table->string('title', 180);
            $table->json('trigger_keywords')->nullable();
            $table->text('content');
            $table->string('source_type', 40)->default('manual')->index();
            $table->foreignId('source_conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
            $table->unsignedTinyInteger('confidence_score')->default(80);
            $table->unsignedInteger('usage_count')->default(0);
            $table->unsignedInteger('helpful_votes')->default(0);
            $table->unsignedInteger('unhelpful_votes')->default(0);
            $table->string('status', 24)->default('pending_review')->index();
            $table->unsignedTinyInteger('risk_score')->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'category', 'confidence_score'], 'ai_kb_status_cat_conf_idx');
        });

        Schema::create('ai_learning_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('trigger_type', 24)->default('manual')->index();
            $table->unsignedInteger('conversations_scanned')->default(0);
            $table->unsignedInteger('entries_created')->default(0);
            $table->unsignedInteger('entries_updated')->default(0);
            $table->unsignedInteger('quarantined_count')->default(0);
            $table->string('provider_name', 120)->nullable();
            $table->string('model_name', 140)->nullable();
            $table->text('summary')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_attachments', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 36)->unique();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->foreignId('message_id')->nullable()->constrained('ai_messages')->nullOnDelete();
            $table->string('original_name', 160);
            $table->string('stored_disk', 32)->default('local');
            $table->string('stored_path', 255);
            $table->string('detected_mime', 120);
            $table->string('extension', 16);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('sha256_hash', 64)->index();
            $table->longText('extracted_text')->nullable();
            $table->string('scan_status', 24)->default('clean')->index();
            $table->unsignedTinyInteger('injection_risk_score')->default(0);
            $table->timestamps();

            $table->index(['conversation_id', 'created_at'], 'ai_attach_conv_created_idx');
        });

        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->string('feedback', 16)->nullable()->after('suggests_human_handoff')->index();
            $table->string('feedback_note', 300)->nullable()->after('feedback');
        });
    }

    public function down(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->dropIndex(['feedback']);
            $table->dropColumn(['feedback', 'feedback_note']);
        });

        Schema::dropIfExists('ai_attachments');
        Schema::dropIfExists('ai_learning_runs');
        Schema::dropIfExists('ai_knowledge_entries');
    }
};
