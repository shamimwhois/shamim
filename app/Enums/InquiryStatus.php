<?php

namespace App\Enums;

enum InquiryStatus: string
{
    case New = 'new';
    case Replied = 'replied';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Replied => 'Replied',
            self::Archived => 'Archived',
        };
    }
}
