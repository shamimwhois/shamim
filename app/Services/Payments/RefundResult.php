<?php

namespace App\Services\Payments;

readonly class RefundResult
{
    public function __construct(
        public bool $succeeded,
        public ?string $providerReference = null,
        public ?string $message = null,
    ) {}
}
