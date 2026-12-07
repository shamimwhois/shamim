<?php

namespace App\Actions\Assistant;

use App\Enums\InquiryStatus;
use App\Enums\InquiryType;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\ContactInquiry;
use App\Services\AutomationSettings;
use App\Services\Telegram\TelegramBotService;

class ApproveTelegramHandoff
{
    public function __construct(
        private readonly AutomationSettings $automation,
        private readonly TelegramBotService $telegram,
    ) {}

    /**
     * Execute visitor-consented escalation to Shamim via Telegram Bot + CRM Inquiry record.
     *
     * @param  array{visitor_name: string, visitor_email: string, visitor_company?: string|null, project_type?: string|null, budget_range?: string|null, timeline?: string|null, reason?: string|null}  $payload
     * @return array{conversation: AiConversation, system_message: AiMessage, telegram_delivered: bool, telegram_error: string|null}
     */
    public function handle(AiConversation $conversation, array $payload): array
    {
        $name = trim($payload['visitor_name']);
        $email = strtolower(trim($payload['visitor_email']));
        $company = isset($payload['visitor_company']) ? trim((string) $payload['visitor_company']) : '';
        $projectType = isset($payload['project_type']) && in_array($payload['project_type'], ['hiring', 'consulting', 'support', 'general'], true)
            ? $payload['project_type']
            : 'consulting';
        $budget = isset($payload['budget_range']) ? trim((string) $payload['budget_range']) : '';
        $timeline = isset($payload['timeline']) ? trim((string) $payload['timeline']) : '';
        $reason = isset($payload['reason']) && trim((string) $payload['reason']) !== ''
            ? trim((string) $payload['reason'])
            : ($conversation->handoff_reason ?: 'Visitor requested live human support via Telegram.');

        $recent = $conversation->messages()
            ->whereIn('sender_type', [AiMessage::SENDER_VISITOR, AiMessage::SENDER_AI])
            ->latest('id')
            ->limit(6)
            ->get()
            ->reverse()
            ->values();

        $transcriptSummary = $recent->map(static fn (AiMessage $m): string => sprintf(
            '%s: %s',
            $m->sender_type === AiMessage::SENDER_VISITOR ? $name : 'Concierge',
            $m->body,
        ))->implode("\n");

        // Ensure a durable CRM inquiry record exists regardless of Telegram availability.
        $inquiry = $conversation->inquiry;
        /** @var array<string, mixed> $intake */
        $intake = is_array($conversation->intake_data) ? $conversation->intake_data : [];
        /** @var list<string> $intakeFeatures */
        $intakeFeatures = is_array($intake['features'] ?? null) ? array_values(array_map('strval', $intake['features'])) : [];
        $inquiryBody = implode("\n", array_filter([
            "Conversation Ref: {$conversation->shortRef()} (Lead Score: {$conversation->lead_score}/100)",
            filled($intake['project_title'] ?? null) ? 'Project: '.(string) $intake['project_title'] : null,
            filled($intake['platform'] ?? null) ? 'Platform: '.(string) $intake['platform'] : null,
            $intakeFeatures !== [] ? 'Requirements: '.implode('; ', $intakeFeatures) : null,
            $budget !== '' ? "Budget: {$budget}" : null,
            $timeline !== '' ? "Timeline: {$timeline}" : null,
            filled($intake['client_phone'] ?? null) ? 'Phone / WhatsApp: '.(string) $intake['client_phone'] : null,
            "Handoff Reason: {$reason}",
            $transcriptSummary !== '' ? "\nTranscript:\n{$transcriptSummary}" : null,
        ]));

        if ($inquiry === null) {
            $inquiry = new ContactInquiry;
            $inquiry->forceFill([
                'name' => mb_substr($name, 0, 120),
                'email' => mb_substr($email, 0, 160),
                'company' => $company !== '' ? mb_substr($company, 0, 140) : null,
                'type' => InquiryType::normalize($projectType),
                'subject' => "Live Support Escalation [{$conversation->shortRef()}]",
                'message' => mb_substr($inquiryBody, 0, 4000),
                'status' => InquiryStatus::New,
            ])->save();
        } else {
            $inquiry->forceFill([
                'name' => mb_substr($name, 0, 120),
                'email' => mb_substr($email, 0, 160),
                'company' => $company !== '' ? mb_substr($company, 0, 140) : $inquiry->company,
                'type' => InquiryType::normalize($projectType),
                'message' => mb_substr($inquiryBody, 0, 4000),
            ])->save();
        }

        $conversation->forceFill([
            'visitor_name' => mb_substr($name, 0, 120),
            'visitor_email' => mb_substr($email, 0, 160),
            'visitor_company' => $company !== '' ? mb_substr($company, 0, 140) : $conversation->visitor_company,
            'project_type' => $projectType,
            'budget_range' => $budget !== '' ? mb_substr($budget, 0, 80) : $conversation->budget_range,
            'timeline' => $timeline !== '' ? mb_substr($timeline, 0, 80) : $conversation->timeline,
            'handoff_reason' => mb_substr($reason, 0, 500),
            'handoff_requested_at' => $conversation->handoff_requested_at ?? now(),
            'handoff_approved_at' => now(),
            'status' => AiConversation::STATUS_HUMAN_HANDOFF,
            'contact_inquiry_id' => $inquiry->id,
            'last_message_at' => now(),
        ])->save();

        $tgResult = ['ok' => false, 'message_id' => null, 'error' => null];

        if ($this->automation->isTelegramReady()) {
            $tgResult = $this->telegram->notifyHandoff(
                $conversation,
                array_values($recent->map(static fn (AiMessage $m): array => [
                    'sender' => $m->sender_type === AiMessage::SENDER_VISITOR ? $name : 'AI',
                    'body' => $m->body,
                ])->all()),
            );

            if ($tgResult['ok']) {
                $conversation->forceFill([
                    'telegram_chat_id' => $this->automation->telegramAdminChatId(),
                    'telegram_thread_message_id' => $tgResult['message_id'],
                ])->save();
            }
        }

        $systemText = $tgResult['ok']
            ? "Connected to Shamim on Telegram (Ref: {$conversation->shortRef()}). Any message you type now forwards directly to Telegram, and Shamim's reply will appear live right here."
            : "Your brief has been logged with priority (Ref: {$conversation->shortRef()}). Shamim will respond directly in this thread or via email at {$email}.";

        $systemMessage = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_SYSTEM,
            'sender_name' => 'Live Handoff',
            'body' => $systemText,
        ]);

        return [
            'conversation' => $conversation->fresh() ?? $conversation,
            'system_message' => $systemMessage,
            'telegram_delivered' => $tgResult['ok'],
            'telegram_error' => $tgResult['error'],
        ];
    }
}
