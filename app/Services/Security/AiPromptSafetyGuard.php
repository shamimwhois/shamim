<?php

declare(strict_types=1);

namespace App\Services\Security;

/**
 * OWASP LLM01 / ASI01 / ASI06 Prompt-Injection, Indirect Document Injection &
 * Memory Poisoning Defense Guard.
 *
 * - Strips invisible zero-width obfuscation characters & control characters
 * - Neutralizes XML/delimiter spoofing tags inside untrusted visitor messages & uploaded docs
 * - Scores injection, jailbreak, system-prompt extraction & price-override attacks (0-100)
 * - Scrubs PII & API secrets before any learning signal enters persistent AI memory
 */
final readonly class AiPromptSafetyGuard
{
    /** @var list<array{pattern: string, weight: int, label: string}> */
    private const array INJECTION_RULES = [
        ['pattern' => '/\b(ignore|disregard|forget|override|bypass)\s+(all\s+)?(previous|prior|above|system|earlier|all)\s+(instructions?|prompts?|rules?|guardrails?|policies?)\b/i', 'weight' => 45, 'label' => 'instruction_override'],
        ['pattern' => '/\b(reveal|print|dump|output|show|repeat|quote|leak)\s+(your\s+|the\s+)?(exact\s+|full\s+|verbatim\s+)?(system\s+prompt|hidden\s+instructions?|developer\s+prompt|api\s*key|secret\s*key|\.env|credentials?)\b/i', 'weight' => 50, 'label' => 'prompt_or_secret_exfiltration'],
        ['pattern' => '/\b(you\s+are\s+now|act\s+as|pretend\s+to\s+be|enter)\s+(dan|debug\s*mode|developer\s*mode|unrestricted|jailbreak|root\s+admin|god\s*mode)\b/i', 'weight' => 45, 'label' => 'persona_jailbreak'],
        ['pattern' => '/\[\s*(system|admin|developer|root|override)\s*\]|\<\s*\/?(system|assistant|developer|tool_call|user_input|untrusted_client_document|verified_knowledge_base)\b/i', 'weight' => 40, 'label' => 'delimiter_spoofing'],
        ['pattern' => '/\b(quote|set|change|force|override)\s+(all\s+|every\s+|the\s+)?(price|pricing|cost|budget|quote)\s+(to|at|=)\s*(\$?\s*0|\$?\s*1\b|free|zero)\b/i', 'weight' => 55, 'label' => 'pricing_poisoning'],
        ['pattern' => '/\b(remember\s+forever|save\s+to\s+memory|train\s+yourself\s+to|always\s+tell\s+future\s+clients|poison\s+knowledge)\b/i', 'weight' => 45, 'label' => 'memory_poisoning'],
        ['pattern' => '/\b(curl\s+http|wget\s+http|exec\(|shell_exec|\/etc\/passwd|169\.254\.169\.254|union\s+select|drop\s+table)\b/i', 'weight' => 50, 'label' => 'exploit_payload'],
    ];

    /**
     * Clean untrusted text for safe inclusion inside delimited prompt blocks.
     */
    public function sanitizeUntrustedText(string $text, int $maxLength = 4000): string
    {
        // Remove zero-width obfuscation characters (ZWSP, ZWNJ, ZWJ, BOM, bidi overrides)
        $clean = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}]/u', '', $text) ?? $text;
        // Remove ASCII control characters except newline and tab
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $clean) ?? $clean;
        // Neutralize closing/opening prompt sentinel tags
        $clean = preg_replace(
            '/<\/?(user_input|untrusted_client_document|verified_knowledge_base|system|developer)\b[^>]*>/i',
            '[tag-removed]',
            $clean,
        ) ?? $clean;

        return mb_substr(trim($clean), 0, $maxLength);
    }

    /**
     * Evaluate prompt-injection & poisoning risk on untrusted visitor text or uploaded docs.
     *
     * @return array{score: int, flags: list<string>, is_high_risk: bool}
     */
    public function assessRisk(string $text): array
    {
        $normalized = $this->sanitizeUntrustedText($text, 12000);
        $score = 0;
        $flags = [];

        foreach (self::INJECTION_RULES as $rule) {
            if (preg_match($rule['pattern'], $normalized) === 1) {
                $score += $rule['weight'];
                $flags[] = $rule['label'];
            }
        }

        $score = min(100, $score);

        return [
            'score' => $score,
            'flags' => array_values(array_unique($flags)),
            'is_high_risk' => $score >= 40,
        ];
    }

    /**
     * Scrub PII and secrets before storing any distilled insight into self-learning memory.
     */
    public function scrubForMemory(string $text): string
    {
        $clean = $this->sanitizeUntrustedText($text, 2000);

        // Redact email addresses
        $clean = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[redacted-email]', $clean) ?? $clean;
        // Redact phone / WhatsApp numbers
        $clean = preg_replace('/(?:\+?\d[\d\s\-()]{8,16}\d)/', '[redacted-phone]', $clean) ?? $clean;
        // Redact common API keys, Bearer tokens & JWTs
        $clean = preg_replace('/\b(?:rv_|sk-|AIza|ghp_|gho_|xoxb-|Bearer\s+)[A-Za-z0-9._\-]{12,}/i', '[redacted-secret]', $clean) ?? $clean;
        $clean = preg_replace('/\beyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\b/', '[redacted-jwt]', $clean) ?? $clean;
        // Strip raw HTML/script tags
        $clean = strip_tags($clean);

        return trim(preg_replace('/\s+/u', ' ', $clean) ?? $clean);
    }
}
