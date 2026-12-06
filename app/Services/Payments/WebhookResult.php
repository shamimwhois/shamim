<?php

namespace App\Services\Payments;

readonly class WebhookResult
{
    /**
     * @param  'succeed'|'fail'|'cancel'|'refund'|'ignore'  $action
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public bool $verified,
        public string $eventId,
        public string $eventType,
        public string $action = 'ignore',
        public ?string $providerReference = null,
        public ?int $paymentId = null,
        public ?string $reason = null,
        public ?int $verifiedAmountCents = null,
        public ?string $verifiedCurrency = null,
        public ?string $verifiedOrderNumber = null,
        public array $meta = [],
        public ?string $verifiedInvoiceNumber = null,
        public ?string $verifiedIdempotencyKey = null,
        public ?string $expectedProviderReference = null,
    ) {}
}
