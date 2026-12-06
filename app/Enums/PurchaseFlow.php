<?php

namespace App\Enums;

enum PurchaseFlow: string
{
    case Direct = 'direct';
    case Cart = 'cart';
    case PayLater = 'pay_later';
    case Free = 'free';

    public function label(): string
    {
        return match ($this) {
            self::Direct => 'Direct purchase',
            self::Cart => 'Cart checkout',
            self::PayLater => 'Invoice / Pay later',
            self::Free => 'Free claim',
        };
    }
}
