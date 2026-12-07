<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\AiConversation;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Lets the Laravel AI SDK Concierge persist structured client project requirements
 * progressively as the customer answers discovery and scoping questions.
 */
final readonly class UpdateProjectIntakeTool implements Tool
{
    public function __construct(
        private ?AiConversation $conversation = null,
    ) {}

    public function description(): string
    {
        return 'Save or update structured client project requirements (category, title, business goal, features, integrations, platform, timeline, budget, client contact, and intake stage) on the active conversation.';
    }

    public function handle(Request $request): string
    {
        $conv = $this->conversation;
        if ($conv === null) {
            return (string) json_encode(['saved' => false, 'error' => 'No active conversation context.']);
        }

        /** @var array<string, mixed> $intake */
        $intake = is_array($conv->intake_data) ? $conv->intake_data : [];

        $stringFields = [
            'project_category',
            'project_title',
            'business_goal',
            'target_users',
            'platform',
            'timeline',
            'budget_range',
            'client_phone',
        ];

        foreach ($stringFields as $field) {
            $val = trim((string) ($request[$field] ?? ''));
            if ($val !== '') {
                $intake[$field] = mb_substr($val, 0, 600);
            }
        }

        if (is_array($request['features'] ?? null)) {
            $newFeatures = array_values(array_filter(array_map(
                static fn (mixed $item): string => is_string($item) ? mb_substr(trim($item), 0, 140) : '',
                $request['features'],
            )));
            if ($newFeatures !== []) {
                $existing = is_array($intake['features'] ?? null) ? array_values($intake['features']) : [];
                $intake['features'] = array_values(array_unique(array_merge($existing, $newFeatures)));
            }
        }

        if (is_array($request['integrations'] ?? null)) {
            $newIntegrations = array_values(array_filter(array_map(
                static fn (mixed $item): string => is_string($item) ? mb_substr(trim($item), 0, 100) : '',
                $request['integrations'],
            )));
            if ($newIntegrations !== []) {
                $existing = is_array($intake['integrations'] ?? null) ? array_values($intake['integrations']) : [];
                $intake['integrations'] = array_values(array_unique(array_merge($existing, $newIntegrations)));
            }
        }

        $updates = ['intake_data' => $intake, 'mode' => AiConversation::MODE_INTAKE];

        $stage = trim((string) ($request['intake_stage'] ?? ''));
        if ($stage !== '' && in_array($stage, AiConversation::STAGES, true)) {
            $updates['intake_stage'] = $stage;
        }

        $name = trim((string) ($request['visitor_name'] ?? ''));
        if ($name !== '') {
            $updates['visitor_name'] = mb_substr($name, 0, 120);
        }

        $email = strtolower(trim((string) ($request['visitor_email'] ?? '')));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            $updates['visitor_email'] = mb_substr($email, 0, 160);
        }

        $company = trim((string) ($request['visitor_company'] ?? ''));
        if ($company !== '') {
            $updates['visitor_company'] = mb_substr($company, 0, 140);
        }

        if (filled($intake['timeline'] ?? null)) {
            $updates['timeline'] = mb_substr((string) $intake['timeline'], 0, 80);
        }

        if (filled($intake['budget_range'] ?? null)) {
            $updates['budget_range'] = mb_substr((string) $intake['budget_range'], 0, 80);
        }

        $conv->forceFill($updates)->save();
        $conv->refresh();

        return (string) json_encode([
            'saved' => true,
            'progress' => $conv->intakeProgress(),
            'intake_data' => $conv->intake_data,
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
                ->description('Matched project blueprint category.'),
            'project_title' => $schema->string()->description('Concise project title summarizing what the client wants to build.'),
            'business_goal' => $schema->string()->description('Primary business problem or objective the client is solving.'),
            'target_users' => $schema->string()->description('Who will use the system (customers, vendors, internal staff, B2B teams).'),
            'features' => $schema->array()->items($schema->string())->description('List of required features or modules.'),
            'integrations' => $schema->array()->items($schema->string())->description('External services, payment gateways, or APIs needed.'),
            'platform' => $schema->string()->description('Target platform (Web App, Mobile API, Admin Portal, etc.).'),
            'timeline' => $schema->string()->description('Target launch timeline or urgency.'),
            'budget_range' => $schema->string()->description('Client budget range or preference.'),
            'visitor_name' => $schema->string()->description('Client full name when shared.'),
            'visitor_email' => $schema->string()->description('Client email address when shared.'),
            'visitor_company' => $schema->string()->description('Client company or brand name when shared.'),
            'client_phone' => $schema->string()->description('Optional client phone or WhatsApp number.'),
            'intake_stage' => $schema->string()
                ->enum(AiConversation::STAGES)
                ->description('Current step in the automated project intake workflow.'),
        ];
    }
}
