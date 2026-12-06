<?php

namespace App\Services\Payments\Drivers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Services\Payments\PaymentGatewayDriver;
use App\Services\Payments\PaymentInitiationResult;
use App\Services\Payments\RefundResult;
use App\Services\Payments\WebhookResult;
use Illuminate\Http\Request;

/**
 * Manual Bank Transfer / bKash / Nagad TxID verification driver.
 *
 * Places the order into `processing` (`payment.status = pending_review`) until
 * an administrator explicitly approves the submitted Transaction ID.
 */
class ManualVerificationDriver implements PaymentGatewayDriver
{
    public function driver(): string
    {
        return 'manual';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function initiate(Order $order, Payment $payment, PaymentGateway $gateway, array $input = []): PaymentInitiationResult
    {
        $errors = $this->readinessErrors($gateway);

        if ($errors !== []) {
            return new PaymentInitiationResult(
                status: 'failed',
                message: implode(' ', $errors),
            );
        }

        $reference = is_string($input['manual_reference'] ?? null) ? trim($input['manual_reference']) : '';
        $sender = is_string($input['manual_sender'] ?? null) ? trim($input['manual_sender']) : '';

        if ($reference === '' || $sender === '') {
            return new PaymentInitiationResult(
                status: 'failed',
                message: 'Please enter both the sender account/number and the transaction reference ID.',
            );
        }

        return new PaymentInitiationResult(
            status: 'pending_review',
            providerReference: $reference,
            message: 'Payment proof received. An administrator will verify your transaction ID and unlock your license.',
            meta: [
                'manual_reference' => $reference,
                'manual_sender' => $sender,
            ],
        );
    }

    public function verifyWebhook(Request $request, PaymentGateway $gateway): WebhookResult
    {
        return new WebhookResult(
            verified: false,
            eventId: '',
            eventType: 'manual.unsupported',
            reason: 'Manual verification payments are approved in Admin Orders, not via webhooks.',
        );
    }

    public function refund(Payment $payment, PaymentGateway $gateway, string $reason): RefundResult
    {
        return new RefundResult(
            succeeded: true,
            providerReference: $payment->provider_reference ?? 'MANUAL-REFUND-'.strtoupper(substr($payment->idempotency_key, 0, 10)),
            message: 'Manual refund recorded and customer license revoked: '.$reason,
        );
    }

    /**
     * @return list<string>
     */
    public function readinessErrors(PaymentGateway $gateway): array
    {
        $errors = [];
        $instructions = $gateway->publicValue('instructions');

        if ($instructions === null || mb_strlen($instructions) < 15) {
            $errors[] = 'Enter real bank or MFS transfer instructions (at least 15 characters) before enabling manual verification.';
        }

        return $errors;
    }
}
