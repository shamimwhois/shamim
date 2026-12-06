<?php

namespace App\Enums;

enum ProductStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::Published => 'Published',
            self::Archived => 'Archived',
        };
    }
}
