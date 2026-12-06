<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;

interface PaymentGatewayDriver
{
    public function driver(): string;

    /**
     * Initiate a payment attempt for the given order.
     *
     * @param  array<string, mixed>  $input
     */
    public function initiate(Order $order, Payment $payment, PaymentGateway $gateway, array $input = []): PaymentInitiationResult;

    /**
     * Verify an inbound webhook or callback request cryptographically/server-side.
     */
    public function verifyWebhook(Request $request, PaymentGateway $gateway): WebhookResult;

    /**
     * Execute a full refund against the payment gateway.
     */
    public function refund(Payment $payment, PaymentGateway $gateway, string $reason): RefundResult;

    /**
     * Inspect whether this gateway has all required configuration for production use.
     *
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array;
}
