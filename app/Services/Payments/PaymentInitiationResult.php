<?php

namespace App\Services\Payments;

readonly class PaymentInitiationResult
{
    /**
     * @param  'redirect'|'pending_review'|'paid'|'failed'  $status
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $status,
        public ?string $redirectUrl = null,
        public ?string $providerReference = null,
        public ?string $message = null,
        public array $meta = [],
    ) {}
}
