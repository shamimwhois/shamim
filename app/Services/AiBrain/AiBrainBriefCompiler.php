<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\AiConversation;
use App\Models\ContactInquiry;

/**
 * Compiles structured intake requirements into a grounded architecture blueprint,
 * phased roadmap, indicative estimate, and automatically persists qualified
 * client project briefs into the CRM (`contact_inquiries`).
 */
final readonly class AiBrainBriefCompiler
{
    public function __construct(
        private AiBrainCatalog $catalog,
        private AiBrainPricingEngine $pricing,
    ) {}

    /**
     * Enrich intake data with blueprint recommendations, stack, and delivery phases.
     *
     * @param  array<string, mixed>  $intake
     * @return array<string, mixed>
     */
    public function compileBlueprint(array $intake, string $locale = AiConversation::LOCALE_EN): array
    {
        $category = is_string($intake['project_category'] ?? null) && $intake['project_category'] !== ''
            ? $intake['project_category']
            : 'saas';

        $blueprint = $this->catalog->blueprint($category);

        /** @var list<string> $features */
        $features = is_array($intake['features'] ?? null) && count($intake['features']) > 0
            ? array_values(array_unique(array_map('strval', $intake['features'])))
            : $blueprint['core_modules'];

        /** @var list<string> $integrations */
        $integrations = is_array($intake['integrations'] ?? null)
            ? array_values(array_unique(array_map('strval', $intake['integrations'])))
            : [];

        $stack = $blueprint['default_stack'];
        foreach ($integrations as $integration) {
            if (! in_array($integration, $stack, true)) {
                $stack[] = $integration;
            }
        }

        $pricingEstimate = $this->pricing->estimate($intake);

        $intake['project_category'] = $blueprint['key'];
        $intake['project_title'] = filled($intake['project_title'] ?? null)
            ? (string) $intake['project_title']
            : ($locale === AiConversation::LOCALE_BN ? $blueprint['title_bn'] : $blueprint['title_en']);
        $intake['features'] = $features;
        $intake['platform'] = filled($intake['platform'] ?? null)
            ? (string) $intake['platform']
            : $blueprint['default_platform'];
        $intake['recommended_stack'] = array_slice(array_unique($stack), 0, 8);
        $intake['estimated_phases'] = $blueprint['phases'];
        $intake['estimated_timeline'] = filled($intake['timeline'] ?? null)
            ? (string) $intake['timeline']
            : ($pricingEstimate['ready'] ? $pricingEstimate['formatted_timeline'] : $blueprint['typical_timeline']);
        $intake['estimated_range'] = $pricingEstimate['ready']
            ? "{$pricingEstimate['formatted_usd']} ({$pricingEstimate['formatted_bdt']})"
            : $blueprint['indicative_budget'];
        $intake['pricing_estimate'] = $pricingEstimate;

        return $intake;
    }

    /**
     * Create or update the linked CRM `ContactInquiry` once client name + valid email exist.
     *
     * @param  array<string, mixed>  $intake
     */
    public function syncToCrm(AiConversation $conversation, array $intake): ?ContactInquiry
    {
        $name = trim((string) ($conversation->visitor_name ?? $intake['client_name'] ?? ''));
        $email = strtolower(trim((string) ($conversation->visitor_email ?? $intake['client_email'] ?? '')));

        if ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $compiled = $this->compileBlueprint($intake, $conversation->locale);
        $title = (string) ($compiled['project_title'] ?? 'Custom Engineering Project');
        /** @var list<string> $features */
        $features = is_array($compiled['features'] ?? null) ? $compiled['features'] : [];
        /** @var list<string> $stack */
        $stack = is_array($compiled['recommended_stack'] ?? null) ? $compiled['recommended_stack'] : [];

        $lines = array_filter([
            "AI Brain Conversation Ref: {$conversation->shortRef()} (Lead Score: {$conversation->lead_score}/100)",
            "Project Blueprint: {$title}",
            filled($compiled['business_goal'] ?? null) ? 'Business Goal: '.(string) $compiled['business_goal'] : null,
            filled($compiled['platform'] ?? null) ? 'Target Platform: '.(string) $compiled['platform'] : null,
            $features !== [] ? 'Requested Scope: '.implode('; ', $features) : null,
            $stack !== [] ? 'Recommended Stack: '.implode(', ', $stack) : null,
            filled($conversation->timeline ?? $compiled['timeline'] ?? null)
                ? 'Timeline: '.(string) ($conversation->timeline ?? $compiled['timeline'])
                : null,
            filled($conversation->budget_range ?? $compiled['budget_range'] ?? null)
                ? 'Budget: '.(string) ($conversation->budget_range ?? $compiled['budget_range'])
                : null,
            filled($compiled['estimated_range'] ?? null) ? 'Calculated Requirement Estimate: '.(string) $compiled['estimated_range'] : null,
            filled($compiled['custom_specifics'] ?? null) ? 'Client Specifics: '.(string) $compiled['custom_specifics'] : null,
            filled($compiled['document_summary'] ?? null) ? 'Uploaded Docs Summary: '.mb_strimwidth((string) $compiled['document_summary'], 0, 400, '…') : null,
            filled($compiled['client_phone'] ?? null) ? 'Phone / WhatsApp: '.(string) $compiled['client_phone'] : null,
        ]);

        $inquiryType = InquiryType::normalize($conversation->project_type ?: 'consulting');
        $company = trim((string) ($conversation->visitor_company ?? $compiled['client_company'] ?? ''));

        $inquiry = $conversation->inquiry;
        if ($inquiry === null) {
            $inquiry = new ContactInquiry;
            $inquiry->forceFill([
                'name' => mb_substr($name, 0, 120),
                'email' => mb_substr($email, 0, 160),
                'company' => $company !== '' ? mb_substr($company, 0, 140) : null,
                'type' => $inquiryType,
                'subject' => mb_substr("AI Brain Project Brief [{$conversation->shortRef()}] — {$title}", 0, 180),
                'message' => mb_substr(implode("\n", $lines), 0, 4000),
                'status' => InquiryStatus::New,
            ])->save();
        } else {
            $inquiry->forceFill([
                'name' => mb_substr($name, 0, 120),
                'email' => mb_substr($email, 0, 160),
                'company' => $company !== '' ? mb_substr($company, 0, 140) : $inquiry->company,
                'type' => $inquiryType,
                'subject' => mb_substr("AI Brain Project Brief [{$conversation->shortRef()}] — {$title}", 0, 180),
                'message' => mb_substr(implode("\n", $lines), 0, 4000),
            ])->save();
        }

        $compiled['brief_submitted'] = true;
        $compiled['inquiry_id'] = $inquiry->id;

        $conversation->forceFill([
            'contact_inquiry_id' => $inquiry->id,
            'intake_data' => $compiled,
        ])->save();

        return $inquiry;
    }
}
