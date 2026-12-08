<?php

declare(strict_types=1);

namespace App\Actions\Assistant;

use App\Ai\Agents\ClientConciergeAgent;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\AiBrain\AiBrainAutonomousEngine;
use App\Services\AiBrain\AiBrainBriefCompiler;
use App\Services\AiBrain\AiBrainHumanVoice;
use App\Services\AiBrain\AiBrainIntakeExtractor;
use App\Services\AiBrain\AiBrainLanguageDetector;
use App\Services\AiBrain\AiBrainPricingEngine;
use App\Services\AutomationSettings;
use App\Services\NotificationCenterService;
use App\Services\PortfolioContentService;
use App\Services\Security\AiPromptSafetyGuard;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class ProcessVisitorMessage
{
    public function __construct(
        private PortfolioContentService $portfolio,
        private AutomationSettings $automation,
        private TelegramBotService $telegram,
        private AiBrainLanguageDetector $languageDetector,
        private AiBrainIntakeExtractor $extractor,
        private AiBrainBriefCompiler $compiler,
        private AiBrainAutonomousEngine $autonomousBrain,
        private AiBrainPricingEngine $pricing,
        private AiPromptSafetyGuard $safety,
        private AiBrainHumanVoice $voice,
    ) {}

    /**
     * Record a visitor message, run the AI Brain slot & intent extractor, and produce either:
     * - a live Telegram forward (if human handoff is already active),
     * - a real Laravel AI SDK tool-calling AI Brain reply (when an LLM provider is configured), or
     * - a fully autonomous, multi-step bilingual AI Brain response (project intake + support).
     *
     * @return array{visitor_message: AiMessage, reply_message: AiMessage|null, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    public function handle(AiConversation $conversation, string $body): array
    {
        $cleanBody = trim($body);

        $visitorMessage = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_VISITOR,
            'sender_name' => $conversation->visitor_name ?: 'Visitor',
            'body' => $cleanBody,
        ]);

        $conversation->forceFill(['last_message_at' => now()])->save();

        // Real-time Admin app & web push/popup notification on every visitor chat message
        app(NotificationCenterService::class)->onVisitorChatMessage($conversation, $visitorMessage);

        // If human handoff is active, forward directly to Telegram without AI interruption.
        if ($conversation->status === AiConversation::STATUS_HUMAN_HANDOFF) {
            $forwarded = $this->telegram->forwardVisitorMessage($conversation, $cleanBody);

            // Persist Telegram message_id so swipe-replying to ANY follow-up message routes accurately!
            if ($forwarded['ok'] && $forwarded['message_id'] !== null) {
                $visitorMessage->forceFill(['telegram_message_id' => $forwarded['message_id']])->save();
            }

            return [
                'visitor_message' => $visitorMessage,
                'reply_message' => null,
                'suggested_actions' => [],
                'telegram_forwarded' => $forwarded['ok'],
            ];
        }

        // Re-open resolved/closed conversation into AI mode cleanly.
        if (in_array($conversation->status, [AiConversation::STATUS_RESOLVED, AiConversation::STATUS_CLOSED], true)) {
            $conversation->forceFill(['status' => AiConversation::STATUS_AI_ACTIVE])->save();
        }

        // Run AI Brain language detection, safety check, slot extraction & live dynamic pricing
        $safeBody = $this->safety->sanitizeUntrustedText($cleanBody, 2000);
        $locale = $this->languageDetector->detect($safeBody, $conversation->locale);
        /** @var array<string, mixed> $existingIntake */
        $existingIntake = is_array($conversation->intake_data) ? $conversation->intake_data : [];
        $extracted = $this->extractor->extract($safeBody, $existingIntake, $conversation);

        $intakeWithPricing = $extracted['intake'];
        $pricingEstimate = $this->pricing->estimate($intakeWithPricing);
        if ($pricingEstimate['ready']) {
            $intakeWithPricing['pricing_estimate'] = $pricingEstimate;
            $intakeWithPricing['estimated_range'] = "{$pricingEstimate['formatted_usd']} ({$pricingEstimate['formatted_bdt']})";
            $intakeWithPricing['estimated_timeline'] = $pricingEstimate['formatted_timeline'];
        }
        $extracted['intake'] = $intakeWithPricing;

        $conversationUpdates = array_merge($extracted['visitor_updates'], [
            'locale' => $locale,
            'intake_data' => $intakeWithPricing,
            'lead_score' => max((int) $conversation->lead_score, $extracted['lead_score']),
        ]);

        if ($extracted['intents']['support_topic'] !== null) {
            $conversationUpdates['support_topic'] = $extracted['intents']['support_topic'];
        }

        $conversation->forceFill($conversationUpdates)->save();
        $conversation->refresh();

        if ($this->automation->isAiReady()) {
            return $this->runLaravelAiAgent($conversation, $visitorMessage, $safeBody, $extracted, $locale);
        }

        return $this->autonomousBrain->respond($conversation, $visitorMessage, $safeBody, $extracted, $locale);
    }

    /**
     * @param  array{
     *     intake: array<string, mixed>,
     *     visitor_updates: array<string, string>,
     *     intents: array{
     *         asks_what_project: bool,
     *         wants_project_build: bool,
     *         wants_support: bool,
     *         wants_packages: bool,
     *         wants_articles: bool,
     *         wants_hiring: bool,
     *         wants_human_handoff: bool,
     *         wants_reset_intake: bool,
     *         confirms_brief: bool,
     *         mentions_order_number: string|null,
     *         support_topic: string|null
     *     },
     *     lead_score: int
     * }  $extracted
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function runLaravelAiAgent(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $cleanBody,
        array $extracted,
        string $locale,
    ): array {
        $runtimeProvider = $this->automation->applyRuntimeAiConfig();
        $agent = new ClientConciergeAgent($conversation, $this->portfolio, $this->automation, $this->compiler, $cleanBody);

        // Prompt-injection hardening: neutralize closing delimiter before wrapping untrusted visitor text.
        $sanitizedInput = $this->safety->sanitizeUntrustedText($cleanBody, 2000);
        $promptPayload = "<user_input>\n{$sanitizedInput}\n</user_input>";

        try {
            $response = $agent->prompt(
                prompt: $promptPayload,
                provider: $runtimeProvider,
                model: $this->automation->aiModel(),
                timeout: $this->automation->aiTimeoutSeconds(),
            );

            /** @var array<string, mixed> $structured */
            $structured = $response->toArray();
            $replyText = trim((string) ($structured['reply'] ?? (string) $response));
            $needsHandoff = (bool) ($structured['needs_human_handoff'] ?? false);
            $handoffReason = trim((string) ($structured['handoff_reason'] ?? ''));

            $rawActions = is_array($structured['suggested_actions'] ?? null) ? $structured['suggested_actions'] : [];
            $candidateActions = [];
            foreach ($rawActions as $candidate) {
                if (is_string($candidate) && trim($candidate) !== '') {
                    $candidateActions[] = trim($candidate);
                }
                if (count($candidateActions) >= 3) {
                    break;
                }
            }
            $suggestedActions = $this->voice->enforceCustomerVoiceSuggestions($candidateActions, $locale);

            $toolCalls = [];
            foreach ($response->toolCalls as $call) {
                $toolCalls[] = ['tool' => (string) $call->name];
            }

            $conversation->refresh();

            // Auto-sync CRM brief whenever the conversation has collected full requirements + valid contact
            $progress = $conversation->intakeProgress();
            if ($progress['proposal_ready'] && ! $progress['brief_submitted']) {
                /** @var array<string, mixed> $latestIntake */
                $latestIntake = is_array($conversation->intake_data) ? $conversation->intake_data : [];
                $this->compiler->syncToCrm($conversation, $latestIntake);
                $conversation->forceFill(['intake_stage' => AiConversation::STAGE_PROPOSAL_READY])->save();
            }

            if ($needsHandoff && $conversation->status === AiConversation::STATUS_AI_ACTIVE) {
                $conversation->forceFill([
                    'status' => AiConversation::STATUS_AWAITING_PERMISSION,
                    'handoff_reason' => $handoffReason !== '' ? mb_substr($handoffReason, 0, 500) : 'Requires direct human engineer consultation.',
                    'handoff_requested_at' => now(),
                ])->save();
            }

            $replyMessage = AiMessage::query()->create([
                'conversation_id' => $conversation->id,
                'sender_type' => AiMessage::SENDER_AI,
                'sender_name' => 'AI Brain Concierge',
                'body' => $replyText !== '' ? $replyText : 'I have logged your request. Would you like me to connect you directly with a human engineer?',
                'tool_calls' => $toolCalls !== [] ? $toolCalls : null,
                'suggests_human_handoff' => $needsHandoff || $conversation->status === AiConversation::STATUS_AWAITING_PERMISSION,
            ]);

            $conversation->forceFill(['last_message_at' => now()])->save();

            return [
                'visitor_message' => $visitorMessage,
                'reply_message' => $replyMessage,
                'suggested_actions' => $suggestedActions,
                'telegram_forwarded' => false,
            ];
        } catch (Throwable $e) {
            Log::warning('ClientConciergeAgent failed; falling back to autonomous AI Brain.', [
                'conversation' => $conversation->public_id,
                'error' => $e->getMessage(),
            ]);

            return $this->autonomousBrain->respond($conversation, $visitorMessage, $cleanBody, $extracted, $locale);
        }
    }
}
