<?php

namespace App\Support;

use App\Enums\AccountPermission;
use App\Models\Category;
use App\Models\Comment;
use App\Models\ContactInquiry;
use App\Models\Entitlement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Tag;
use App\Models\User;
use App\Services\Payments\PaymentGatewayManager;

/**
 * Centralized, strictly-typed JSON payload serializer for all /api/v1 endpoints.
 */
final class ApiPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function user(User $user, bool $includePermissions = false): array
    {
        $attrs = $user->getAttributes();

        $payload = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'initials' => $user->initials(),
            'role' => $user->role->value,
            'role_label' => $user->role->label(),
            'email_verified' => array_key_exists('email_verified_at', $attrs) && $user->email_verified_at !== null,
            'suspended' => $user->isSuspended(),
            'suspended_at' => array_key_exists('suspended_at', $attrs) ? $user->suspended_at?->toIso8601String() : null,
            'created_at' => array_key_exists('created_at', $attrs) ? $user->created_at?->toIso8601String() : null,
        ];

        foreach (['posts_count', 'products_count', 'orders_count'] as $countAttr) {
            if (array_key_exists($countAttr, $attrs) && $attrs[$countAttr] !== null) {
                $payload[$countAttr] = (int) $attrs[$countAttr];
            }
        }

        if ($includePermissions) {
            $payload['permissions'] = array_map(
                static fn (AccountPermission $p): string => $p->value,
                $user->resolvedPermissions(),
            );
            $payload['dashboard_path'] = '/dashboard';
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public static function category(Category $category): array
    {
        $attrs = $category->getAttributes();

        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => array_key_exists('description', $attrs) ? $category->description : null,
            'posts_count' => array_key_exists('posts_count', $attrs) ? $category->posts_count : 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function tag(Tag $tag): array
    {
        $attrs = $tag->getAttributes();

        return [
            'id' => $tag->id,
            'name' => $tag->name,
            'slug' => $tag->slug,
            'posts_count' => array_key_exists('posts_count', $attrs) ? $tag->posts_count : 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function postSummary(Post $post): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt,
            'meta_title' => $post->meta_title,
            'meta_description' => $post->meta_description,
            'og_image_url' => $post->og_image_url,
            'canonical_url' => $post->canonical_url,
            'status' => $post->status->value,
            'status_label' => $post->status->label(),
            'reading_time' => $post->reading_time,
            'word_count' => $post->word_count,
            'view_count' => $post->view_count,
            'is_featured' => $post->is_featured,
            'published_at' => $post->published_at?->toIso8601String(),
            'created_at' => $post->created_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
            'deleted_at' => $post->deleted_at?->toIso8601String(),
            'author' => $post->relationLoaded('user') ? [
                'id' => $post->user->id,
                'name' => $post->user->name,
                'initials' => $post->user->initials(),
            ] : null,
            'category' => $post->relationLoaded('category') && $post->category !== null
                ? self::category($post->category)
                : null,
            'tags' => $post->relationLoaded('tags')
                ? $post->tags->map(fn (Tag $t): array => self::tag($t))->values()->all()
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function postDetail(Post $post, bool $includeRawBody = false): array
    {
        $summary = self::postSummary($post);
        $summary['body_html'] = $post->body_html ?? '';

        if ($includeRawBody) {
            $summary['body'] = $post->body;
            $summary['category_id'] = $post->category_id;
            $summary['tag_ids'] = $post->relationLoaded('tags')
                ? $post->tags->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all()
                : [];
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    public static function comment(Comment $comment): array
    {
        $post = $comment->relationLoaded('post') ? $comment->getRelation('post') : null;
        $user = $comment->relationLoaded('user') ? $comment->getRelation('user') : null;

        return [
            'id' => $comment->id,
            'post_id' => $comment->post_id,
            'post_title' => $post instanceof Post ? $post->title : null,
            'post_slug' => $post instanceof Post ? $post->slug : null,
            'author_name' => $user instanceof User ? $user->name : 'Member',
            'author_initials' => $user instanceof User ? $user->initials() : 'M',
            'body' => $comment->body,
            'status' => $comment->status->value,
            'status_label' => $comment->status->label(),
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function productCategory(ProductCategory $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'products_count' => $category->products_count,
        ];
    }

    /**
     * Compact listing projection omitting `longText` description columns.
     *
     * @return array<string, mixed>
     */
    public static function productSummary(Product $product, bool $owned = false, bool $includeSellerFields = false): array
    {
        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'tagline' => $product->tagline,
            'meta_title' => $product->meta_title,
            'meta_description' => $product->meta_description,
            'description' => '',
            'description_html' => '',
            'pricing_model' => $product->pricing_model->value,
            'price_cents' => $product->price_cents,
            'formatted_price' => $product->isFree() ? 'Free' : Money::format($product->price_cents, $product->currency),
            'is_free' => $product->isFree(),
            'currency' => $product->currency,
            'license_type' => $product->license_type->value,
            'license_label' => $product->license_type->label(),
            'version' => $product->version,
            'changelog' => null,
            'demo_url' => $product->demo_url,
            'docs_url' => $product->docs_url,
            'repo_url' => $product->repo_url,
            'composer_package' => $product->composer_package,
            'requirements' => $product->requirements_json ?? [],
            'features' => $product->features_json ?? [],
            'status' => $product->status->value,
            'status_label' => $product->status->label(),
            'review_notes' => $product->review_notes,
            'is_featured' => $product->is_featured,
            'downloads_count' => $product->downloads_count,
            'sales_count' => $product->sales_count,
            'has_artifact' => $product->artifact_path !== null && $product->artifact_path !== '',
            'artifact_name' => $product->artifact_name,
            'artifact_size' => $product->artifact_size,
            'owned' => $owned,
            'published_at' => $product->published_at?->toIso8601String(),
            'deleted_at' => $product->deleted_at?->toIso8601String(),
            'category' => $product->relationLoaded('category') && $product->category !== null
                ? self::productCategory($product->category)
                : null,
            'seller' => $product->relationLoaded('seller') ? [
                'id' => $product->seller->id,
                'name' => $product->seller->name,
                'initials' => $product->seller->initials(),
            ] : null,
        ];

        if ($includeSellerFields) {
            $data['product_category_id'] = $product->product_category_id;
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function product(Product $product, bool $owned = false, bool $includeSellerFields = false): array
    {
        $data = self::productSummary($product, $owned, $includeSellerFields);
        $data['description'] = $product->description;
        $data['description_html'] = $product->description_html;
        $data['changelog'] = $product->changelog;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function paymentGatewayPublic(PaymentGateway $gateway): array
    {
        $acceptedCoinsRaw = (string) ($gateway->publicValue('accepted_coins') ?? '');
        $acceptedCoins = array_values(array_filter(
            array_map(static fn (string $c): string => strtolower(trim($c)), explode(',', $acceptedCoinsRaw)),
            static fn (string $c): bool => $c !== '' && preg_match('/^[a-z0-9]{2,20}$/', $c) === 1,
        ));

        return [
            'driver' => $gateway->driver,
            'display_name' => $gateway->display_name,
            'description' => $gateway->description,
            'mode' => $gateway->mode,
            'supported_currencies' => $gateway->supported_currencies,
            'instructions' => $gateway->publicValue('instructions'),
            'account_details' => $gateway->publicValue('account_details'),
            'supported_assets' => $gateway->publicValue('supported_assets'),
            'accepted_coins' => $acceptedCoins,
            'default_coin' => $gateway->publicValue('default_coin'),
            'requires_manual_reference' => $gateway->driver === 'manual',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function paymentGatewayAdmin(PaymentGateway $gateway, PaymentGatewayManager $manager): array
    {
        $readinessErrors = $manager->readinessErrors($gateway);
        $secretKeys = match ($gateway->driver) {
            'stripe' => ['secret_key', 'webhook_secret'],
            'binance' => ['api_key', 'api_secret', 'webhook_public_key'],
            'crypto' => ['api_key', 'ipn_secret'],
            'sslcommerz' => ['store_password'],
            'bkash' => ['app_secret', 'password'],
            'nagad' => ['merchant_private_key', 'nagad_public_key'],
            default => [],
        };

        $secretStatus = [];
        foreach ($secretKeys as $key) {
            $secretStatus[$key] = $gateway->hasSecret($key);
        }

        return [
            'driver' => $gateway->driver,
            'display_name' => $gateway->display_name,
            'description' => $gateway->description,
            'is_enabled' => $gateway->is_enabled,
            'mode' => $gateway->mode,
            'supported_currencies' => $gateway->supported_currencies,
            'public_config' => $gateway->public_config ?? [],
            'secret_status' => $secretStatus,
            'is_ready' => $readinessErrors === [],
            'readiness_errors' => $readinessErrors,
            'webhook_url' => $gateway->driver !== 'manual' ? route('webhooks.payments', ['driver' => $gateway->driver]) : null,
            'callback_url' => $gateway->driver !== 'manual' ? route('payments.callback', ['driver' => $gateway->driver]) : null,
            'sort_order' => $gateway->sort_order,
            'last_verified_at' => $gateway->last_verified_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payment(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'gateway_driver' => $payment->gateway_driver,
            'mode' => $payment->mode,
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'amount_cents' => $payment->amount_cents,
            'formatted_amount' => Money::format($payment->amount_cents, $payment->currency),
            'currency' => $payment->currency,
            'provider_reference' => $payment->provider_reference,
            'manual_reference' => $payment->manual_reference,
            'manual_sender' => $payment->manual_sender,
            'failure_reason' => $payment->failure_reason,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'refunded_at' => $payment->refunded_at?->toIso8601String(),
            'created_at' => $payment->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function entitlement(Entitlement $entitlement): array
    {
        return [
            'id' => $entitlement->id,
            'product_id' => $entitlement->product_id,
            'product_name' => $entitlement->relationLoaded('product') ? $entitlement->product?->name : null,
            'product_slug' => $entitlement->relationLoaded('product') ? $entitlement->product?->slug : null,
            'license_key' => $entitlement->license_key,
            'license_type' => $entitlement->license_type->value,
            'status' => $entitlement->status,
            'downloads_count' => $entitlement->downloads_count,
            'download_url' => route('downloads.show', $entitlement),
            'granted_at' => $entitlement->created_at?->toIso8601String(),
            'revoked_at' => $entitlement->revoked_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function order(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_number' => $order->order_number,
            'invoice_number' => $order->invoice_number,
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'is_paid' => $order->isPaid(),
            'is_payable' => $order->isPayable(),
            'purchase_flow' => $order->purchase_flow->value,
            'currency' => $order->currency,
            'subtotal_cents' => $order->subtotal_cents,
            'formatted_subtotal' => $order->formattedSubtotal(),
            'tax_cents' => $order->tax_cents,
            'formatted_tax' => $order->formattedTax(),
            'total_cents' => $order->total_cents,
            'formatted_total' => $order->formattedTotal(),
            'gateway_driver' => $order->gateway_driver,
            'billing_name' => $order->billing_name,
            'billing_email' => $order->billing_email,
            'billing_company' => $order->billing_company,
            'billing_address' => $order->billing_address,
            'notes' => $order->notes,
            'invoice_url' => route('orders.invoice', $order),
            'invoice_download_url' => route('orders.invoice.download', $order),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'refunded_at' => $order->refunded_at?->toIso8601String(),
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'expires_at' => $order->expires_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'buyer' => $order->relationLoaded('buyer') ? [
                'id' => $order->buyer->id,
                'name' => $order->buyer->name,
                'email' => $order->buyer->email,
            ] : null,
            'items' => $order->relationLoaded('items')
                ? $order->items->map(static fn (OrderItem $item): array => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product_name' => $item->product_name,
                    'product_version' => $item->product_version,
                    'license_type' => $item->license_type->value,
                    'quantity' => $item->quantity,
                    'unit_price_cents' => $item->unit_price_cents,
                    'line_total_cents' => $item->line_total_cents,
                    'formatted_line_total' => Money::format($item->line_total_cents, $order->currency),
                ])->values()->all()
                : [],
            'payments' => $order->relationLoaded('payments')
                ? $order->payments->map(fn (Payment $p): array => self::payment($p))->values()->all()
                : [],
            'entitlements' => $order->relationLoaded('entitlements')
                ? $order->entitlements->map(fn (Entitlement $e): array => self::entitlement($e))->values()->all()
                : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function inquiry(ContactInquiry $inquiry): array
    {
        return [
            'id' => $inquiry->id,
            'name' => $inquiry->name,
            'email' => $inquiry->email,
            'company' => $inquiry->company,
            'type' => $inquiry->type->value,
            'type_label' => $inquiry->type->label(),
            'hiring_role' => $inquiry->hiring_role,
            'hiring_role_label' => $inquiry->hiringRoleLabel(),
            'engagement_model' => $inquiry->engagement_model,
            'engagement_model_label' => $inquiry->engagementModelLabel(),
            'subject' => $inquiry->subject,
            'message' => $inquiry->message,
            'status' => $inquiry->status->value,
            'status_label' => $inquiry->status->label(),
            'admin_notes' => $inquiry->admin_notes,
            'replied_at' => $inquiry->replied_at?->toIso8601String(),
            'created_at' => $inquiry->created_at?->toIso8601String(),
        ];
    }
}
