<?php

namespace App\Enums;

enum LicenseType: string
{
    case Mit = 'mit';
    case Personal = 'personal';
    case Commercial = 'commercial';
    case Extended = 'extended';

    public function label(): string
    {
        return match ($this) {
            self::Mit => 'MIT Open Source',
            self::Personal => 'Personal License',
            self::Commercial => 'Commercial License',
            self::Extended => 'Extended Team License',
        };
    }

    public function summary(): string
    {
        return match ($this) {
            self::Mit => 'Permissive open-source license for personal and commercial projects.',
            self::Personal => 'Single developer use across personal or non-commercial projects.',
            self::Commercial => 'Production use in a single commercial application or client project.',
            self::Extended => 'Organization-wide use across unlimited internal and client deployments.',
        };
    }
}
