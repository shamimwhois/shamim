<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\AiConversation;
use App\Models\Order;
use App\Models\PaymentGateway;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Authorization-safe Customer Support lookup tool.
 *
 * Returns enabled payment gateway capabilities, support policies, and — ONLY
 * when the conversation belongs to an authenticated user (`user_id !== null`) —
 * that specific user's own orders and active license counts (strict IDOR boundary).
 */
final readonly class LookupCustomerSupportTool implements Tool
{
    public function __construct(
        private ?AiConversation $conversation = null,
    ) {}

    public function description(): string
    {
        return 'Look up live customer support information: active payment gateways (Stripe, SSLCommerz, bKash, Nagad, Manual), license/download help, and — strictly for signed-in users — their own recent orders and licenses.';
    }

    public function handle(Request $request): string
    {
        $topic = strtolower(trim((string) ($request['topic'] ?? 'all')));
        $orderNumber = strtoupper(trim((string) ($request['order_number'] ?? '')));

        $result = [
            'support_channels' => [
                'orders_portal' => '/dashboard/orders',
                'marketplace' => '/marketplace',
                'direct_contact' => '/#hire-me',
            ],
        ];

        if ($topic === 'all' || $topic === 'payments') {
            $result['enabled_payment_gateways'] = PaymentGateway::query()
                ->where('is_enabled', true)
                ->orderBy('sort_order')
                ->get(['driver', 'display_name', 'mode', 'supported_currencies'])
                ->map(static fn (PaymentGateway $g): array => [
                    'driver' => $g->driver,
                    'name' => $g->display_name,
                    'mode' => $g->mode,
                    'currencies' => $g->supported_currencies,
                ])
                ->values()
                ->all();
        }

        if ($topic === 'all' || $topic === 'orders') {
            if ($this->conversation?->user_id === null) {
                $result['orders'] = [];
                $result['orders_note'] = 'Visitor is not signed in. Ask them to sign in at /login and check /dashboard/orders, or request Telegram support with their order number.';
            } else {
                $query = Order::query()
                    ->where('user_id', $this->conversation->user_id)
                    ->with(['entitlements'])
                    ->latest();

                if ($orderNumber !== '') {
                    $query->where(static function ($q) use ($orderNumber): void {
                        $q->where('order_number', $orderNumber)
                            ->orWhere('invoice_number', $orderNumber);
                    });
                }

                $result['orders'] = $query->limit(5)->get()->map(static fn (Order $o): array => [
                    'order_number' => $o->order_number,
                    'invoice_number' => $o->invoice_number,
                    'status' => $o->status->value,
                    'status_label' => $o->status->label(),
                    'total' => $o->formattedTotal(),
                    'active_licenses' => $o->entitlements->where('status', 'active')->count(),
                    'created_at' => $o->created_at?->toIso8601String(),
                ])->values()->all();
            }
        }

        return (string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'topic' => $schema->string()
                ->enum(['all', 'orders', 'payments'])
                ->description('Support domain to inspect.'),
            'order_number' => $schema->string()
                ->description('Optional order or invoice reference (e.g. ORD-...) scoped strictly to the signed-in user.'),
        ];
    }
}
