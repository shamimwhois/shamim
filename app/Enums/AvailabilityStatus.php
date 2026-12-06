<?php

namespace App\Enums;

enum AvailabilityStatus: string
{
    case Open = 'open';
    case Consulting = 'consulting';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open to senior platform and backend roles',
            self::Consulting => 'Available for selective architecture & consulting engagements',
            self::Unavailable => 'Currently booked — open for future conversations',
        };
    }

    public function badgeLabel(): string
    {
        return match ($this) {
            self::Open => 'Open to roles',
            self::Consulting => 'Selective consulting',
            self::Unavailable => 'Booked',
        };
    }

    public function dotClass(): string
    {
        return match ($this) {
            self::Open => 'bg-signal-600 dark:bg-signal-400',
            self::Consulting => 'bg-amber-500 dark:bg-amber-400',
            self::Unavailable => 'bg-ink-400 dark:bg-ink-500',
        };
    }
}
