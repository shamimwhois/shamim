<?php

namespace App\Ai\Tools;

use App\Models\AiConversation;
use App\Services\AutomationSettings;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class RequestHumanHandoffTool implements Tool
{
    public function __construct(
        private readonly AutomationSettings $automation,
        private readonly ?AiConversation $conversation = null,
    ) {}

    public function description(): Stringable|string
    {
        return 'Flag that the visitor requested direct human support or requires custom pricing, NDA, contract negotiation, or deep bespoke scoping that must be escalated to Shamim via Telegram after explicit user permission.';
    }

    public function handle(Request $request): Stringable|string
    {
        $reason = trim((string) ($request['reason'] ?? 'Visitor requested live human engineer assistance.'));

        if ($this->conversation !== null && $this->conversation->status === AiConversation::STATUS_AI_ACTIVE) {
            $this->conversation->forceFill([
                'status' => AiConversation::STATUS_AWAITING_PERMISSION,
                'handoff_reason' => mb_substr($reason, 0, 500),
                'handoff_requested_at' => now(),
            ])->save();
        }

        return (string) json_encode([
            'status' => AiConversation::STATUS_AWAITING_PERMISSION,
            'telegram_available' => $this->automation->isTelegramReady(),
            'reason' => $reason,
            'next_step' => 'Ask the user to confirm permission on the Human Handoff card to send this conversation to Telegram.',
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'reason' => $schema->string()->required()->description('Clear reason why live human support or Telegram escalation is needed.'),
        ];
    }
}
