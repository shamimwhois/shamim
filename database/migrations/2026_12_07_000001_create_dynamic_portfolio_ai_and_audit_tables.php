<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolio_profiles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('short_name', 40);
            $table->string('role', 160);
            $table->string('tagline', 500);
            $table->string('location', 120);
            $table->unsignedSmallInteger('years_of_experience')->default(15);
            $table->text('bio');
            $table->longText('long_bio');
            $table->string('work_preference', 120)->default('Remote / Hybrid');
            $table->string('timezone', 80)->default('UTC+6 (Dhaka)');
            $table->string('response_sla', 120)->default('Within 1 business day');
            $table->string('availability_status', 32)->default('open');
            $table->string('availability_text', 160)->default('Open to Principal / Staff Laravel Roles');
            $table->string('email', 160)->nullable();
            $table->string('github_url', 255)->nullable();
            $table->string('github_handle', 80)->nullable();
            $table->string('linkedin_url', 255)->nullable();
            $table->string('x_url', 255)->nullable();
            $table->string('x_handle', 80)->nullable();
            $table->string('default_seo_title', 180)->nullable();
            $table->string('default_seo_description', 340)->nullable();
            $table->string('default_seo_keywords', 400)->nullable();
            $table->timestamps();
        });

        Schema::create('portfolio_experiences', function (Blueprint $table): void {
            $table->id();
            $table->string('company', 140);
            $table->string('role', 140);
            $table->string('location', 120)->nullable();
            $table->string('period', 80);
            $table->text('summary')->nullable();
            $table->json('highlights');
            $table->json('stack');
            $table->boolean('is_current')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['is_published', 'sort_order'], 'portfolio_experiences_pub_order_idx');
        });

        Schema::create('portfolio_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 140);
            $table->string('slug', 160)->unique();
            $table->string('role', 120);
            $table->string('metric', 100);
            $table->string('scale', 140);
            $table->text('summary');
            $table->text('outcome');
            $table->text('architecture_notes')->nullable();
            $table->json('stack');
            $table->string('live_url', 500)->nullable();
            $table->string('repo_url', 500)->nullable();
            $table->boolean('is_featured')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['is_published', 'is_featured', 'sort_order'], 'portfolio_projects_pub_feat_order_idx');
        });

        Schema::create('portfolio_capabilities', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 160);
            $table->string('domain', 40);
            $table->text('description');
            $table->string('icon', 60)->default('cube-transparent');
            $table->json('tags');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['is_published', 'domain', 'sort_order'], 'portfolio_capabilities_pub_domain_order_idx');
        });

        Schema::create('portfolio_highlights', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 32);
            $table->string('badge', 80)->nullable();
            $table->string('title', 180);
            $table->string('subtitle', 220)->nullable();
            $table->text('summary')->nullable();
            $table->text('details')->nullable();
            $table->string('metric', 100)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();

            $table->index(['kind', 'is_published', 'sort_order'], 'portfolio_highlights_kind_pub_order_idx');
        });

        Schema::create('seo_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('route_key', 60)->unique();
            $table->string('title', 180);
            $table->string('description', 340);
            $table->string('keywords', 400)->nullable();
            $table->string('og_type', 40)->default('website');
            $table->timestamps();
        });

        Schema::create('ai_conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 36)->unique();
            $table->string('session_token_hash', 64)->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('visitor_name', 120)->nullable();
            $table->string('visitor_email', 160)->nullable();
            $table->string('visitor_company', 140)->nullable();
            $table->string('project_type', 40)->default('general');
            $table->string('budget_range', 80)->nullable();
            $table->string('timeline', 80)->nullable();
            $table->string('status', 40)->default('ai_active')->index();
            $table->text('handoff_reason')->nullable();
            $table->timestamp('handoff_requested_at')->nullable();
            $table->timestamp('handoff_approved_at')->nullable();
            $table->string('telegram_chat_id', 64)->nullable();
            $table->unsignedBigInteger('telegram_thread_message_id')->nullable()->index();
            $table->foreignId('contact_inquiry_id')->nullable()->constrained('contact_inquiries')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();

            $table->index(['status', 'last_message_at'], 'ai_conversations_status_last_msg_idx');
        });

        Schema::create('ai_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->string('sender_type', 32);
            $table->string('sender_name', 120)->nullable();
            $table->text('body');
            $table->json('tool_calls')->nullable();
            $table->boolean('suggests_human_handoff')->default(false);
            $table->unsignedBigInteger('telegram_message_id')->nullable()->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['conversation_id', 'created_at'], 'ai_messages_conv_created_idx');
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->string('auditable_type', 120)->nullable();
            $table->string('auditable_id', 64)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['action', 'created_at'], 'audit_logs_action_created_idx');
            $table->index(['actor_id', 'created_at'], 'audit_logs_actor_created_idx');
            $table->index(['auditable_type', 'auditable_id'], 'audit_logs_auditable_idx');
        });

        Schema::table('posts', function (Blueprint $table): void {
            $table->string('meta_title', 160)->nullable()->after('excerpt');
            $table->string('meta_description', 320)->nullable()->after('meta_title');
            $table->string('og_image_url', 500)->nullable()->after('meta_description');
            $table->string('canonical_url', 500)->nullable()->after('og_image_url');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->string('meta_title', 160)->nullable()->after('tagline');
            $table->string('meta_description', 320)->nullable()->after('meta_title');
            $table->text('review_notes')->nullable()->after('status');
            $table->index(['status', 'is_featured', 'deleted_at', 'published_at'], 'products_featured_public_idx');
            $table->index(['deleted_at', 'updated_at'], 'products_dashboard_updated_idx');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable()->after('role');
            $table->softDeletes();
        });

        Schema::table('entitlements', function (Blueprint $table): void {
            $table->index('order_id', 'entitlements_order_id_idx');
        });

        Schema::table('contact_inquiries', function (Blueprint $table): void {
            $table->index(['type', 'status', 'created_at'], 'inquiries_type_status_created_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['gateway_driver', 'status', 'created_at'], 'orders_gateway_status_created_idx');
            $table->index('paid_at', 'orders_paid_at_idx');
        });

        Schema::table('payment_events', function (Blueprint $table): void {
            $table->index(['payment_id', 'created_at'], 'payment_events_payment_created_idx');
            $table->index(['gateway_driver', 'status', 'created_at'], 'payment_events_driver_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payment_events', function (Blueprint $table): void {
            $table->dropIndex('payment_events_payment_created_idx');
            $table->dropIndex('payment_events_driver_status_created_idx');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_gateway_status_created_idx');
            $table->dropIndex('orders_paid_at_idx');
        });

        Schema::table('contact_inquiries', function (Blueprint $table): void {
            $table->dropIndex('inquiries_type_status_created_idx');
        });

        Schema::table('entitlements', function (Blueprint $table): void {
            $table->dropIndex('entitlements_order_id_idx');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn('suspended_at');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_featured_public_idx');
            $table->dropIndex('products_dashboard_updated_idx');
            $table->dropColumn(['meta_title', 'meta_description', 'review_notes']);
        });

        Schema::table('posts', function (Blueprint $table): void {
            $table->dropColumn(['meta_title', 'meta_description', 'og_image_url', 'canonical_url']);
        });

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('seo_pages');
        Schema::dropIfExists('portfolio_highlights');
        Schema::dropIfExists('portfolio_capabilities');
        Schema::dropIfExists('portfolio_projects');
        Schema::dropIfExists('portfolio_experiences');
        Schema::dropIfExists('portfolio_profiles');
    }
};
