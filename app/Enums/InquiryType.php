<?php

declare(strict_types=1);

namespace App\Enums;

enum InquiryType: string
{
    case Hiring = 'hiring';
    case Consulting = 'consulting';
    case Advisory = 'advisory';
    case Support = 'support';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Hiring => 'Senior / Staff Engineering Role',
            self::Consulting => 'Custom Project & Architecture Consulting',
            self::Advisory => 'Technical Advisory / Code Review',
            self::Support => 'Product & Client Support',
            self::Other => 'General Inquiry',
        };
    }

    public static function normalize(?string $value): self
    {
        $clean = strtolower(trim((string) $value));

        return match ($clean) {
            'hiring' => self::Hiring,
            'consulting', 'project', 'custom' => self::Consulting,
            'advisory' => self::Advisory,
            'support' => self::Support,
            default => self::Other,
        };
    }
}
