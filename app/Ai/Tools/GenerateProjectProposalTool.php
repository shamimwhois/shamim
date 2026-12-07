<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\AiConversation;
use App\Services\AiBrain\AiBrainBriefCompiler;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Compiles the collected project requirements into a structured architecture
 * blueprint, phased delivery plan, indicative estimate, and automatically
 * persists the brief into CRM when client contact details are available.
 */
final readonly class GenerateProjectProposalTool implements Tool
{
    public function __construct(
        private AiBrainBriefCompiler $compiler,
        private ?AiConversation $conversation = null,
    ) {}

    public function description(): string
    {
        return 'Generate a tailored architecture stack, 3-phase delivery roadmap, indicative budget/timeline estimate from the collected project requirements, and auto-submit the brief to the CRM once client name and email are present.';
    }

    public function handle(Request $request): string
    {
        $conv = $this->conversation;
        if ($conv === null) {
            return (string) json_encode(['ok' => false, 'error' => 'No active conversation context.']);
        }

        /** @var array<string, mixed> $intake */
        $intake = is_array($conv->intake_data) ? $conv->intake_data : [];

        $category = trim((string) ($request['project_category'] ?? ''));
        if ($category !== '') {
            $intake['project_category'] = $category;
        }

        $compiled = $this->compiler->compileBlueprint($intake, $conv->locale);
        $inquiry = $this->compiler->syncToCrm($conv, $compiled);

        $conv->forceFill([
            'mode' => AiConversation::MODE_INTAKE,
            'intake_stage' => $inquiry !== null ? AiConversation::STAGE_PROPOSAL_READY : AiConversation::STAGE_CLIENT_CONTACT,
            'intake_data' => $compiled,
            'lead_score' => $inquiry !== null ? max(90, (int) $conv->lead_score) : max(75, (int) $conv->lead_score),
        ])->save();

        return (string) json_encode([
            'ok' => true,
            'brief_submitted' => $inquiry !== null,
            'inquiry_id' => $inquiry?->id,
            'conversation_ref' => $conv->shortRef(),
            'proposal' => [
                'project_title' => $compiled['project_title'] ?? null,
                'platform' => $compiled['platform'] ?? null,
                'recommended_stack' => $compiled['recommended_stack'] ?? [],
                'estimated_phases' => $compiled['estimated_phases'] ?? [],
                'estimated_timeline' => $compiled['estimated_timeline'] ?? null,
                'estimated_range' => $compiled['estimated_range'] ?? null,
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project_category' => $schema->string()
                ->enum(['ecommerce', 'saas', 'erp_portal', 'api_backend', 'ai_automation', 'rescue_audit', 'portfolio_cms'])
                ->description('Optional project blueprint override if not already stored on intake_data.'),
        ];
    }
}
