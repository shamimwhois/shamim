<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_invites', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('client_name', 120);
            $table->string('client_email', 255);
            $table->string('client_company', 140)->nullable();
            $table->string('client_role', 120)->nullable();
            $table->string('service_category', 40)->default('custom_build');
            $table->string('project_title', 160)->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->boolean('auto_approve')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['used_at', 'expires_at'], 'review_invites_active_idx');
        });

        Schema::create('customer_reviews', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 36)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('ai_conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
            $table->foreignId('review_invite_id')->nullable()->constrained('review_invites')->nullOnDelete();

            $table->string('reviewer_name', 120);
            $table->string('reviewer_email', 255)->nullable();
            $table->string('reviewer_role', 120)->nullable();
            $table->string('reviewer_company', 140)->nullable();
            $table->string('reviewer_location', 100)->nullable();

            $table->string('service_category', 40)->default('custom_build');
            $table->string('project_title', 160)->nullable();
            $table->string('outcome_highlight', 140)->nullable();

            $table->unsignedTinyInteger('rating');
            $table->unsignedTinyInteger('quality_rating')->nullable();
            $table->unsignedTinyInteger('communication_rating')->nullable();
            $table->unsignedTinyInteger('timeliness_rating')->nullable();
            $table->boolean('would_recommend')->default(true);

            $table->string('headline', 160);
            $table->text('body');

            $table->string('source', 32)->default('web');
            $table->string('status', 24)->default('pending');
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('helpful_count')->default(0);

            $table->text('admin_reply')->nullable();
            $table->timestamp('admin_replied_at')->nullable();
            $table->foreignId('admin_replied_by')->nullable()->constrained('users')->nullOnDelete();

            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->string('moderation_note', 500)->nullable();

            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'is_featured', 'rating', 'published_at'], 'customer_reviews_public_idx');
            $table->index(['product_id', 'status'], 'customer_reviews_product_idx');
            $table->index(['service_category', 'status'], 'customer_reviews_category_idx');
            $table->index(['order_id', 'product_id'], 'customer_reviews_order_product_idx');
        });

        Schema::create('customer_review_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_review_id')->constrained('customer_reviews')->cascadeOnDelete();
            $table->string('voter_hash', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['customer_review_id', 'voter_hash'], 'customer_review_votes_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_review_votes');
        Schema::dropIfExists('customer_reviews');
        Schema::dropIfExists('review_invites');
    }
};
