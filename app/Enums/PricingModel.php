<?php

namespace App\Enums;

enum PricingModel: string
{
    case Free = 'free';
    case OneTime = 'one_time';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::OneTime => 'One-time purchase',
        };
    }
}
