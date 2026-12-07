<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Models\AiKnowledgeEntry;
use Illuminate\Support\Facades\Schema;

/**
 * Deterministic, tamper-proof dynamic project pricing & timeline calculator.
 *
 * Calculates an itemized USD + BDT estimate strictly from structured client
 * requirements (project category, detected features/modules, payment & API
 * integrations, delivery platform, scale, and urgency). Enforces hard server-side
 * minimum price floors so prompt injection can never force unrealistic quotes.
 */
final readonly class AiBrainPricingEngine
{
    private const int BDT_PER_USD = 120;

    private const int HARD_MINIMUM_USD = 800;

    /**
     * @var array<string, array{label: string, base_usd: int, base_weeks: int}>
     */
    private const array CATEGORY_BASES = [
        'ecommerce' => ['label' => 'E-Commerce Core & Storefront Architecture', 'base_usd' => 2200, 'base_weeks' => 4],
        'saas' => ['label' => 'Multi-Tenant SaaS Foundation & Auth Core', 'base_usd' => 3400, 'base_weeks' => 5],
        'erp_portal' => ['label' => 'Custom ERP / Operations Domain Core', 'base_usd' => 2800, 'base_weeks' => 5],
        'api_backend' => ['label' => 'Versioned Laravel 13 REST API & Auth Core', 'base_usd' => 1800, 'base_weeks' => 3],
        'ai_automation' => ['label' => 'Autonomous AI Agent & Tooling Core', 'base_usd' => 1700, 'base_weeks' => 3],
        'rescue_audit' => ['label' => 'Architecture, SQL & Security Audit + Hardening', 'base_usd' => 1100, 'base_weeks' => 2],
        'portfolio_cms' => ['label' => 'Dynamic CMS Website & SEO Architecture', 'base_usd' => 1100, 'base_weeks' => 2],
    ];

    /**
     * @var array<string, array{usd: int, weeks: float}>
     */
    private const array FEATURE_ADDONS = [
        'Role-Based Auth & Permissions (RBAC)' => ['usd' => 450, 'weeks' => 0.5],
        'Admin Dashboard & Analytics' => ['usd' => 600, 'weeks' => 0.7],
        'Multi-Gateway Payments (Stripe/SSLCommerz/bKash/Nagad)' => ['usd' => 750, 'weeks' => 1.0],
        'Multi-Vendor / Marketplace' => ['usd' => 1400, 'weeks' => 2.0],
        'Multi-Tenant Workspaces' => ['usd' => 1200, 'weeks' => 1.5],
        'Inventory & Order Management' => ['usd' => 900, 'weeks' => 1.2],
        'Automated PDF Invoices & Receipts' => ['usd' => 350, 'weeks' => 0.4],
        'AI Chat / Support Automation' => ['usd' => 950, 'weeks' => 1.2],
        'Telegram / WhatsApp Notifications' => ['usd' => 400, 'weeks' => 0.5],
        'Mobile App REST API' => ['usd' => 1100, 'weeks' => 1.5],
        'SEO, Blog & Content CMS' => ['usd' => 450, 'weeks' => 0.5],
        'Security & Performance Hardening' => ['usd' => 650, 'weeks' => 0.8],
    ];

    /**
     * Calculate itemized USD + BDT estimate & delivery timeline from structured intake data.
     *
     * @param  array<string, mixed>  $intake
     * @return array{
     *     ready: bool,
     *     category: string,
     *     min_usd: int,
     *     max_usd: int,
     *     min_bdt: int,
     *     max_bdt: int,
     *     formatted_usd: string,
     *     formatted_bdt: string,
     *     weeks_min: int,
     *     weeks_max: int,
     *     formatted_timeline: string,
     *     confidence: string,
     *     line_items: list<array{label: string, usd: int, kind: string}>,
     *     multiplier_notes: list<string>
     * }
     */
    public function estimate(array $intake): array
    {
        $category = is_string($intake['project_category'] ?? null) && isset(self::CATEGORY_BASES[$intake['project_category']])
            ? $intake['project_category']
            : null;

        if ($category === null) {
            return [
                'ready' => false,
                'category' => 'undecided',
                'min_usd' => 0,
                'max_usd' => 0,
                'min_bdt' => 0,
                'max_bdt' => 0,
                'formatted_usd' => 'Pending project category',
                'formatted_bdt' => 'প্রজেক্ট ধরন নির্ধারণের পর',
                'weeks_min' => 0,
                'weeks_max' => 0,
                'formatted_timeline' => 'TBD based on scope',
                'confidence' => 'low',
                'line_items' => [],
                'multiplier_notes' => [],
            ];
        }

        $base = self::CATEGORY_BASES[$category];
        $subtotalUsd = $base['base_usd'];
        $totalWeeks = (float) $base['base_weeks'];
        $lineItems = [
            ['label' => $base['label'], 'usd' => $base['base_usd'], 'kind' => 'base'],
        ];

        /** @var list<string> $features */
        $features = is_array($intake['features'] ?? null) ? array_values(array_unique(array_map('strval', $intake['features']))) : [];
        foreach ($features as $feature) {
            $addon = self::FEATURE_ADDONS[$feature] ?? ['usd' => 450, 'weeks' => 0.5];
            $subtotalUsd += $addon['usd'];
            $totalWeeks += $addon['weeks'];
            $lineItems[] = ['label' => $feature, 'usd' => $addon['usd'], 'kind' => 'module'];
        }

        /** @var list<string> $integrations */
        $integrations = is_array($intake['integrations'] ?? null) ? array_values(array_unique(array_map('strval', $intake['integrations']))) : [];
        $extraIntegrations = max(0, count($integrations) - 1);
        if ($extraIntegrations > 0) {
            $intUsd = $extraIntegrations * 280;
            $subtotalUsd += $intUsd;
            $totalWeeks += $extraIntegrations * 0.35;
            $lineItems[] = [
                'label' => 'Additional Integrations ('.implode(', ', array_slice($integrations, 0, 4)).')',
                'usd' => $intUsd,
                'kind' => 'integration',
            ];
        }

        // Custom specifics or uploaded documentation complexity adjustment
        if (filled($intake['custom_specifics'] ?? null)) {
            $subtotalUsd += 400;
            $totalWeeks += 0.5;
            $lineItems[] = ['label' => 'Custom Workflows & Client-Specific Logic', 'usd' => 400, 'kind' => 'custom'];
        }

        // Platform multiplier
        $multiplier = 1.0;
        $notes = [];
        $platform = strtolower((string) ($intake['platform'] ?? ''));
        if (str_contains($platform, 'mobile') && str_contains($platform, 'web')) {
            $multiplier *= 1.25;
            $totalWeeks *= 1.2;
            $notes[] = 'Web + Mobile API dual-surface architecture (+25%)';
        } elseif (str_contains($platform, 'api only') || str_contains($platform, 'backend rest api')) {
            $multiplier *= 0.88;
            $notes[] = 'Headless backend API focus (-12%)';
        }

        // Urgency / rush timeline multiplier
        $timeline = strtolower((string) ($intake['timeline'] ?? ''));
        if (preg_match('/\b(urgent|asap|rush|immediately|2\s*weeks?)\b|জরুরি|দ্রুত/u', $timeline) === 1) {
            $multiplier *= 1.20;
            $notes[] = 'Accelerated delivery schedule (+20%)';
        }

        // Scale multiplier if high-concurrency / enterprise volume mentioned
        $scale = strtolower((string) ($intake['expected_scale'] ?? $intake['business_goal'] ?? ''));
        if (preg_match('/\b(enterprise|100k|million|high[\s-]?traffic|multi[\s-]?region|bank[\s-]?grade)\b/u', $scale) === 1) {
            $multiplier *= 1.22;
            $totalWeeks += 1.5;
            $notes[] = 'High-throughput caching, indexing & load hardening (+22%)';
        }

        // Bounded Admin-tuned pricing rules multiplier from approved knowledge base (0.85x .. 1.35x safety clamp)
        $tuningAdjust = $this->resolveApprovedPricingMultiplier($category);
        if ($tuningAdjust !== 1.0) {
            $multiplier *= $tuningAdjust;
            $notes[] = 'Admin-tuned pricing calibration applied';
        }

        $adjusted = max(self::HARD_MINIMUM_USD, (int) round(($subtotalUsd * $multiplier) / 100) * 100);
        $minUsd = max(self::HARD_MINIMUM_USD, (int) round(($adjusted * 0.88) / 100) * 100);
        $maxUsd = max($minUsd + 400, (int) round(($adjusted * 1.18) / 100) * 100);

        $minBdt = $minUsd * self::BDT_PER_USD;
        $maxBdt = $maxUsd * self::BDT_PER_USD;

        $weeksMin = max(1, (int) floor($totalWeeks));
        $weeksMax = max($weeksMin + 1, (int) ceil($totalWeeks * 1.3));

        $signals = ($features !== [] ? 1 : 0)
            + ($platform !== '' ? 1 : 0)
            + ($timeline !== '' ? 1 : 0)
            + (filled($intake['custom_specifics'] ?? null) || filled($intake['document_summary'] ?? null) ? 1 : 0);

        $confidence = match (true) {
            $signals >= 3 => 'high',
            $signals >= 2 => 'medium',
            default => 'indicative',
        };

        return [
            'ready' => true,
            'category' => $category,
            'min_usd' => $minUsd,
            'max_usd' => $maxUsd,
            'min_bdt' => $minBdt,
            'max_bdt' => $maxBdt,
            'formatted_usd' => '$'.number_format($minUsd).' – $'.number_format($maxUsd),
            'formatted_bdt' => '৳'.number_format($minBdt).' – ৳'.number_format($maxBdt),
            'weeks_min' => $weeksMin,
            'weeks_max' => $weeksMax,
            'formatted_timeline' => "{$weeksMin}–{$weeksMax} weeks",
            'confidence' => $confidence,
            'line_items' => $lineItems,
            'multiplier_notes' => $notes,
        ];
    }

    /**
     * Format a concise prompt block so the LLM quotes consistent, defensible pricing.
     *
     * @param  array<string, mixed>  $estimate
     */
    public function toPromptSummary(array $estimate): string
    {
        if (empty($estimate['ready'])) {
            return 'Not calculated yet — identify project category & key modules first before giving a detailed price estimate.';
        }

        /** @var list<array{label: string, usd: int, kind: string}> $items */
        $items = is_array($estimate['line_items'] ?? null) ? $estimate['line_items'] : [];
        $lines = array_map(
            static fn (array $item): string => sprintf('  - %s: ~$%s', $item['label'], number_format($item['usd'])),
            $items,
        );

        /** @var list<string> $notes */
        $notes = is_array($estimate['multiplier_notes'] ?? null) ? $estimate['multiplier_notes'] : [];
        $noteLine = $notes !== [] ? "\n  Adjustments: ".implode('; ', $notes) : '';

        return sprintf(
            "Detected Requirement Estimate (%s confidence):\n  Range: %s USD (%s BDT) · Est. Timeline: %s\n  Itemized Breakdown:\n%s%s",
            (string) $estimate['confidence'],
            (string) $estimate['formatted_usd'],
            (string) $estimate['formatted_bdt'],
            (string) $estimate['formatted_timeline'],
            implode("\n", $lines),
            $noteLine,
        );
    }

    private function resolveApprovedPricingMultiplier(string $category): float
    {
        if (! Schema::hasTable('ai_knowledge_entries')) {
            return 1.0;
        }

        $rules = AiKnowledgeEntry::query()
            ->approved()
            ->where('category', 'pricing_rule')
            ->limit(10)
            ->get(['trigger_keywords', 'content']);

        foreach ($rules as $rule) {
            $keywords = is_array($rule->trigger_keywords) ? array_map('strtolower', $rule->trigger_keywords) : [];
            if ($keywords !== [] && ! in_array($category, $keywords, true) && ! in_array('all', $keywords, true)) {
                continue;
            }
            // Optional explicit multiplier tag like "multiplier:1.10" written by an Admin
            if (preg_match('/multiplier\s*:\s*(0\.\d+|1\.\d+)/i', $rule->content, $m) === 1) {
                $val = (float) $m[1];

                return max(0.85, min(1.35, $val));
            }
        }

        return 1.0;
    }
}
