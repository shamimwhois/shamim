<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

readonly class WebhookProcessingOutcome
{
    public function __construct(
        public int $httpStatus,
        public string $status,
        public ?string $message = null,
        public ?string $eventId = null,
        public ?string $action = null,
        public ?Payment $payment = null,
        public ?Order $order = null,
    ) {}
}
