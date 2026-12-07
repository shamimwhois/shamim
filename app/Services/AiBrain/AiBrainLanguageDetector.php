<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Models\AiConversation;

/**
 * Detects whether a visitor is communicating in Bengali script (`bn`),
 * phonetic Romanized Bengali (`banglish`), or English (`en`) while
 * preserving previous locale across short numeric/email answers.
 */
final readonly class AiBrainLanguageDetector
{
    private const string BANGLISH_PATTERN = '/\b(amar|amader|apni|apnar|tumi|tomar|bhai|vai|dada|lagbe|lagte|dorkar|proyojon|banabo|banate|banai|korbo|korte|chai|chacchi|kemon|koto|taka|takar|lakh|hajar|shomoy|shoptaho|mash|din|ki\s+project|project\s+lagbe|website\s+ban|app\s+ban|kivabe|saha|sahajjo|somossa|shomossha|dhonnobad|thakbe|hobe|parben|parbo|ekta|akta|kono|ami|amake|bolen|bolo|janate|jante|niye|theke|jonno|ache|ase|nai)\b/i';

    public function detect(string $text, ?string $previousLocale = null): string
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return $this->normalizeLocale($previousLocale);
        }

        if (preg_match('/[\x{0980}-\x{09FF}]/u', $trimmed) === 1) {
            return AiConversation::LOCALE_BN;
        }

        if (preg_match(self::BANGLISH_PATTERN, $trimmed) === 1) {
            return AiConversation::LOCALE_BANGLISH;
        }

        // Preserve prior Bengali/Banglish session on short neutral replies (emails, numbers, budgets, names).
        if (
            in_array($previousLocale, [AiConversation::LOCALE_BN, AiConversation::LOCALE_BANGLISH], true)
            && (
                filter_var($trimmed, FILTER_VALIDATE_EMAIL) !== false
                || preg_match('/^[\d\s$,.+kKmM\-–~@A-Za-z]{1,28}$/', $trimmed) === 1
            )
            && preg_match('/\b(english|switch to english|please|explain|what|how|which|where|when|build|need|want|help)\b/i', $trimmed) !== 1
        ) {
            return $previousLocale;
        }

        return AiConversation::LOCALE_EN;
    }

    public function isBengaliFamily(string $locale): bool
    {
        return in_array($locale, [AiConversation::LOCALE_BN, AiConversation::LOCALE_BANGLISH], true);
    }

    private function normalizeLocale(?string $locale): string
    {
        return in_array($locale, [
            AiConversation::LOCALE_EN,
            AiConversation::LOCALE_BN,
            AiConversation::LOCALE_BANGLISH,
        ], true) ? (string) $locale : AiConversation::LOCALE_EN;
    }
}
