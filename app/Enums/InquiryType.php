<?php

namespace App\Enums;

enum InquiryType: string
{
    case Hiring = 'hiring';
    case Consulting = 'consulting';
    case Advisory = 'advisory';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Hiring => 'Senior / Staff Engineering Role',
            self::Consulting => 'Architecture & Performance Consulting',
            self::Advisory => 'Technical Advisory / Code Review',
            self::Other => 'General Inquiry',
        };
    }
}
