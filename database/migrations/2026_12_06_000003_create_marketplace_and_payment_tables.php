<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('products_count')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'product_categories_active_sort_idx');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('name', 180);
            $table->string('slug', 200)->unique();
            $table->string('tagline', 280);
            $table->longText('description');
            $table->longText('description_html');
            $table->string('pricing_model', 24)->default('one_time');
            $table->unsignedInteger('price_cents')->default(0);
            $table->char('currency', 3)->default('USD');
            $table->string('license_type', 32)->default('commercial');
            $table->string('version', 32)->default('1.0.0');
            $table->text('changelog')->nullable();
            $table->string('demo_url', 500)->nullable();
            $table->string('docs_url', 500)->nullable();
            $table->string('repo_url', 500)->nullable();
            $table->string('composer_package', 180)->nullable();
            $table->json('requirements_json')->nullable();
            $table->json('features_json')->nullable();
            $table->string('artifact_disk', 32)->default('local');
            $table->string('artifact_path', 500)->nullable();
            $table->string('artifact_name', 255)->nullable();
            $table->unsignedBigInteger('artifact_size')->nullable();
            $table->string('status', 24)->default('draft');
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('downloads_count')->default(0);
            $table->unsignedInteger('sales_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['status', 'published_at'], 'products_status_published_idx');
            $table->index(['product_category_id', 'status'], 'products_category_status_idx');
            $table->index(['user_id', 'status'], 'products_user_status_idx');
            $table->index(['pricing_model', 'status'], 'products_pricing_status_idx');
        });

        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('list_type', 16)->default('cart');
            $table->string('license_type', 32)->default('commercial');
            $table->unsignedTinyInteger('quantity')->default(1);
            $table->timestamps();

            $table->unique(['user_id', 'product_id', 'list_type'], 'cart_items_user_product_list_uq');
            $table->index(['user_id', 'list_type'], 'cart_items_user_list_idx');
        });

        Schema::create('payment_gateways', function (Blueprint $table) {
            $table->id();
            $table->string('driver', 32)->unique();
            $table->string('display_name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->string('mode', 16)->default('live');
            $table->json('supported_currencies');
            $table->json('public_config')->nullable();
            $table->text('secret_config')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->index(['is_enabled', 'sort_order'], 'payment_gateways_enabled_sort_idx');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->string('invoice_number', 40)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24)->default('pending');
            $table->string('purchase_flow', 24)->default('direct');
            $table->char('currency', 3)->default('USD');
            $table->unsignedInteger('subtotal_cents')->default(0);
            $table->unsignedInteger('tax_rate_bps')->default(0);
            $table->unsignedInteger('tax_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->unsignedInteger('platform_commission_cents')->default(0);
            $table->string('gateway_driver', 32)->nullable();
            $table->string('billing_name', 160);
            $table->string('billing_email', 255);
            $table->string('billing_company', 160)->nullable();
            $table->string('billing_address', 300)->nullable();
            $table->json('billing_snapshot')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at'], 'orders_user_status_created_idx');
            $table->index(['status', 'created_at'], 'orders_status_created_idx');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('seller_id')->constrained('users')->restrictOnDelete();
            $table->string('product_name', 180);
            $table->string('product_version', 32);
            $table->string('license_type', 32);
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedTinyInteger('quantity')->default(1);
            $table->unsignedInteger('line_total_cents');
            $table->unsignedInteger('commission_rate_bps')->default(0);
            $table->unsignedInteger('commission_cents')->default(0);
            $table->unsignedInteger('seller_net_cents')->default(0);
            $table->timestamps();

            $table->index(['order_id'], 'order_items_order_idx');
            $table->index(['seller_id', 'created_at'], 'order_items_seller_created_idx');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('gateway_driver', 32);
            $table->string('mode', 16)->default('live');
            $table->string('status', 24)->default('initiated');
            $table->unsignedInteger('amount_cents');
            $table->char('currency', 3)->default('USD');
            $table->string('idempotency_key', 100)->unique();
            $table->string('provider_reference', 200)->nullable()->index();
            $table->string('manual_reference', 120)->nullable();
            $table->string('manual_sender', 120)->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('meta')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'status'], 'payments_order_status_idx');
            $table->index(['gateway_driver', 'status'], 'payments_gateway_status_idx');
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway_driver', 32);
            $table->string('event_id', 160);
            $table->string('event_type', 80);
            $table->char('payload_hash', 64);
            $table->string('status', 24)->default('processed');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway_driver', 'event_id'], 'payment_events_driver_event_uq');
        });

        Schema::create('entitlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('license_key', 64)->unique();
            $table->string('license_type', 32)->default('commercial');
            $table->string('status', 24)->default('active');
            $table->unsignedInteger('downloads_count')->default(0);
            $table->timestamp('last_downloaded_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revocation_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'product_id'], 'entitlements_user_product_uq');
            $table->index(['user_id', 'status'], 'entitlements_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlements');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('payment_gateways');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
