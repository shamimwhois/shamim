<?php

namespace App\Actions\Assistant;

use App\Ai\Agents\ClientConciergeAgent;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\PortfolioHighlight;
use App\Models\Post;
use App\Models\Product;
use App\Services\AutomationSettings;
use App\Services\PortfolioContentService;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessVisitorMessage
{
    public function __construct(
        private readonly PortfolioContentService $portfolio,
        private readonly AutomationSettings $automation,
        private readonly TelegramBotService $telegram,
    ) {}

    /**
     * Record a visitor message and produce either:
     * - a live Telegram forward (if human handoff is already active),
     * - a real Laravel AI SDK tool-calling agent reply (when an AI provider is configured), or
     * - an honest, database-guided concierge reply (zero-simulation fallback when no LLM key is set).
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

        // If human handoff is active, forward directly to Telegram without AI interruption.
        if ($conversation->status === AiConversation::STATUS_HUMAN_HANDOFF) {
            $forwarded = $this->telegram->forwardVisitorMessage($conversation, $cleanBody);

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

        if ($this->automation->isAiReady()) {
            return $this->runLaravelAiAgent($conversation, $visitorMessage, $cleanBody);
        }

        return $this->runDatabaseGuidedConcierge($conversation, $visitorMessage, $cleanBody);
    }

    /**
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function runLaravelAiAgent(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $cleanBody,
    ): array {
        $runtimeProvider = $this->automation->applyRuntimeAiConfig();
        $agent = new ClientConciergeAgent($conversation, $this->portfolio, $this->automation);

        try {
            $response = $agent->prompt(
                prompt: $cleanBody,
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
            $suggestedActions = [];
            foreach ($rawActions as $candidate) {
                if (is_string($candidate) && trim($candidate) !== '') {
                    $suggestedActions[] = mb_substr(trim($candidate), 0, 80);
                }
                if (count($suggestedActions) >= 3) {
                    break;
                }
            }

            $toolCalls = [];
            foreach ($response->toolCalls as $call) {
                $toolCalls[] = ['tool' => (string) $call->name];
            }

            $conversation->refresh();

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
                'sender_name' => 'AI Project Concierge',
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
            Log::warning('ClientConciergeAgent failed; falling back to guided concierge.', [
                'conversation' => $conversation->public_id,
                'error' => $e->getMessage(),
            ]);

            return $this->runDatabaseGuidedConcierge($conversation, $visitorMessage, $cleanBody);
        }
    }

    /**
     * Zero-simulation database-backed concierge used honestly when no LLM API key is configured.
     * Queries live database models (profile, projects, packages, articles, FAQs) and offers
     * explicit-permission human handoff when requested or needed.
     *
     * @return array{visitor_message: AiMessage, reply_message: AiMessage, suggested_actions: list<string>, telegram_forwarded: bool}
     */
    private function runDatabaseGuidedConcierge(
        AiConversation $conversation,
        AiMessage $visitorMessage,
        string $cleanBody,
    ): array {
        $lower = mb_strtolower($cleanBody);
        $profile = $this->portfolio->profile();
        $toolsUsed = [];

        $wantsHuman = (bool) preg_match('/\b(human|person|telegram|call|quote|price|pricing|budget|nda|contract|hire|urgent|support|talk to|speak with)\b|মানুষ|টেলিগ্রাম|হায়ার|প্রজেক্ট/u', $lower);

        if ($wantsHuman) {
            $conversation->forceFill([
                'status' => AiConversation::STATUS_AWAITING_PERMISSION,
                'handoff_reason' => mb_strimwidth($cleanBody, 0, 300, '…'),
                'handoff_requested_at' => now(),
            ])->save();

            $toolsUsed[] = ['tool' => 'RequestHumanHandoffTool'];

            $channelNote = $this->automation->isTelegramReady()
                ? 'With your permission below, I can escalate this chat directly to Shamim on Telegram so he can reply right here in real time.'
                : 'Confirm your details below to record a priority brief in the CRM (and notify Shamim directly once Telegram Bot is connected).';

            $reply = "I'd be glad to connect you directly with {$profile->name} ({$profile->role}, {$profile->years_of_experience}+ years experience). {$channelNote}";

            $replyMessage = AiMessage::query()->create([
                'conversation_id' => $conversation->id,
                'sender_type' => AiMessage::SENDER_AI,
                'sender_name' => 'Project Concierge',
                'body' => $reply,
                'tool_calls' => $toolsUsed,
                'suggests_human_handoff' => true,
            ]);

            $conversation->forceFill(['last_message_at' => now()])->save();

            return [
                'visitor_message' => $visitorMessage,
                'reply_message' => $replyMessage,
                'suggested_actions' => ['View case studies', 'Browse Laravel packages'],
                'telegram_forwarded' => false,
            ];
        }

        if (str_contains($lower, 'package') || str_contains($lower, 'product') || str_contains($lower, 'store') || str_contains($lower, 'marketplace')) {
            $toolsUsed[] = ['tool' => 'SearchMarketplacePackagesTool'];
            $products = Product::query()->published()->cardColumns()->orderByDesc('is_featured')->limit(3)->get();
            $lines = ['Here are featured production packages from the marketplace:'];
            foreach ($products as $p) {
                $lines[] = "• {$p->name} ({$p->formattedPrice()}, v{$p->version}) — {$p->tagline}";
            }
            $lines[] = 'Need a custom architecture or enterprise license? Click "Request Human Support" anytime.';
            $reply = implode("\n", $lines);
        } elseif (str_contains($lower, 'blog') || str_contains($lower, 'article') || str_contains($lower, 'write') || str_contains($lower, 'sql') || str_contains($lower, 'queue')) {
            $toolsUsed[] = ['tool' => 'SearchEngineeringArticlesTool'];
            $posts = Post::query()->published()->cardColumns()->recent()->limit(3)->get();
            $lines = ['Recent architecture articles you may find relevant:'];
            foreach ($posts as $post) {
                $lines[] = "• {$post->title} ({$post->reading_time} min read) — /blog/{$post->slug}";
            }
            $reply = implode("\n", $lines);
        } else {
            $toolsUsed[] = ['tool' => 'SearchPortfolioKnowledgeTool'];
            $pillars = $this->portfolio->highlights(PortfolioHighlight::KIND_WHY_HIRE)->take(3);
            $lines = [
                "{$profile->name} is a {$profile->role} with {$profile->years_of_experience}+ years building scalable Laravel 13, PHP 8.5, MySQL/PostgreSQL, payment, and React/TypeScript systems.",
                "Availability: {$profile->availability_text} ({$profile->work_preference} · {$profile->timezone} · replies {$profile->response_sla}).",
            ];
            foreach ($pillars as $pillar) {
                $lines[] = "• {$pillar->title}: {$pillar->metric}";
            }
            $lines[] = 'Ask about case studies, packages, technical stack, or request direct human support on Telegram to scope your project.';
            $reply = implode("\n", $lines);
        }

        $replyMessage = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_AI,
            'sender_name' => 'Project Concierge',
            'body' => $reply,
            'tool_calls' => $toolsUsed,
            'suggests_human_handoff' => false,
        ]);

        $conversation->forceFill(['last_message_at' => now()])->save();

        return [
            'visitor_message' => $visitorMessage,
            'reply_message' => $replyMessage,
            'suggested_actions' => ['Request human support on Telegram', 'Show marketplace packages', 'Recent architecture articles'],
            'telegram_forwarded' => false,
        ];
    }
}
