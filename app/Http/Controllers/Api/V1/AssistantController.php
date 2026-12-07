<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Assistant\ApproveTelegramHandoff;
use App\Actions\Assistant\HandleTelegramWebhook;
use App\Actions\Assistant\ProcessVisitorMessage;
use App\Http\Controllers\Controller;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\AiBrain\AiBrainBriefCompiler;
use App\Services\AiBrain\AiBrainPricingEngine;
use App\Services\AiBrain\AiBrainSelfLearningService;
use App\Services\AiBrain\AiDocumentParser;
use App\Services\AutomationSettings;
use App\Services\PortfolioContentService;
use App\Services\Security\SecureFileUploadGuard;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Thin public API controller for the Autonomous AI Brain Client Concierge,
 * structured step-by-step project intake, customer support, and explicit-consent
 * Telegram human handoff flow.
 */
class AssistantController extends Controller
{
    public function status(AutomationSettings $automation, PortfolioContentService $portfolio): JsonResponse
    {
        $profile = $portfolio->profile();

        return response()->json([
            'capabilities' => $automation->publicCapabilities(),
            'engineer_name' => $profile->name,
            'engineer_role' => $profile->role,
            'response_sla' => $profile->response_sla,
        ]);
    }

    public function createConversation(Request $request, PortfolioContentService $portfolio): JsonResponse
    {
        $validated = $request->validate([
            'visitor_name' => ['nullable', 'string', 'max:120'],
            'visitor_email' => ['nullable', 'email', 'max:160'],
            'project_type' => ['nullable', 'string', 'in:hiring,consulting,support,general'],
            'locale' => ['nullable', 'string', Rule::in([
                AiConversation::LOCALE_EN,
                AiConversation::LOCALE_BN,
                AiConversation::LOCALE_BANGLISH,
            ])],
            'mode' => ['nullable', 'string', Rule::in(AiConversation::MODES)],
        ]);

        /** @var User|null $authUser */
        $authUser = $request->user('sanctum') ?? $request->user();
        $plainToken = Str::random(48);
        $locale = (string) ($validated['locale'] ?? AiConversation::LOCALE_EN);
        $mode = (string) ($validated['mode'] ?? AiConversation::MODE_GENERAL);
        $initialStage = in_array($mode, [AiConversation::MODE_DISCOVERY, AiConversation::MODE_INTAKE], true)
            ? AiConversation::STAGE_PROJECT_DISCOVERY
            : AiConversation::STAGE_IDLE;

        $conversation = new AiConversation;
        $conversation->forceFill([
            'session_token_hash' => hash('sha256', $plainToken),
            'user_id' => $authUser?->id,
            'visitor_name' => $validated['visitor_name'] ?? $authUser?->name,
            'visitor_email' => $validated['visitor_email'] ?? $authUser?->email,
            'project_type' => $validated['project_type'] ?? 'general',
            'mode' => $mode,
            'locale' => $locale,
            'intake_stage' => $initialStage,
            'intake_data' => [],
            'lead_score' => 10,
            'status' => AiConversation::STATUS_AI_ACTIVE,
            'last_message_at' => now(),
        ])->save();

        $profile = $portfolio->profile();
        $welcomeBody = $locale === AiConversation::LOCALE_BN
            ? "স্বাগতম! আমি {$profile->name}-এর অটোনোমাস **AI Brain & Client Support Assistant**। আপনার কি ধরনের প্রজেক্ট লাগবে তা ঠিক করা থেকে শুরু করে স্টেপ-বাই-স্টেপ রিকোয়ারমেন্ট, বাজেট-রোডম্যাপ এবং ২৪/৭ কাস্টমার সাপোর্ট — সবকিছু এখানেই অটোমেটিক পাবেন।"
            : "Hi! I'm the autonomous **AI Brain** for {$profile->name} ({$profile->role}, {$profile->years_of_experience}+ years). Ask me what project you need, walk through automated requirements & architecture scoping, get 24/7 customer support, or connect live on Telegram anytime.";

        $welcome = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_AI,
            'sender_name' => 'AI Brain Concierge',
            'body' => $welcomeBody,
        ]);

        return response()->json([
            'session_token' => $plainToken,
            'conversation' => $this->presentConversation($conversation),
            'messages' => [$this->presentMessage($welcome)],
        ], 201);
    }

    public function showConversation(
        Request $request,
        string $publicId,
        TelegramBotService $telegram,
        HandleTelegramWebhook $webhookHandler,
    ): JsonResponse {
        $conversation = $this->resolveAuthorizedConversation($request, $publicId);

        // In local HTTP / polling mode, transparently pull pending Admin Telegram replies
        // so visitors receive live replies without requiring an external HTTPS tunnel.
        $telegram->syncUpdatesIfPollingMode($webhookHandler);
        $conversation->refresh();

        $afterId = max(0, (int) $request->query('after_id', 0));

        $messages = $conversation->messages()
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->limit(100)
            ->get();

        return response()->json([
            'conversation' => $this->presentConversation($conversation),
            'messages' => $messages->map(fn (AiMessage $m): array => $this->presentMessage($m))->values()->all(),
        ]);
    }

    public function sendMessage(
        Request $request,
        string $publicId,
        ProcessVisitorMessage $action,
    ): JsonResponse {
        $conversation = $this->resolveAuthorizedConversation($request, $publicId);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $result = $action->handle($conversation, (string) $validated['body']);
        $conversation->refresh();

        return response()->json([
            'conversation' => $this->presentConversation($conversation),
            'visitor_message' => $this->presentMessage($result['visitor_message']),
            'reply_message' => $result['reply_message'] !== null ? $this->presentMessage($result['reply_message']) : null,
            'suggested_actions' => $result['suggested_actions'],
            'telegram_forwarded' => $result['telegram_forwarded'],
        ], 201);
    }

    /**
     * Structured intake update / one-click brief submission from the live Brief Card UI.
     */
    public function updateIntake(
        Request $request,
        string $publicId,
        AiBrainBriefCompiler $compiler,
    ): JsonResponse {
        $conversation = $this->resolveAuthorizedConversation($request, $publicId);

        $validated = $request->validate([
            'locale' => ['sometimes', 'string', Rule::in([
                AiConversation::LOCALE_EN,
                AiConversation::LOCALE_BN,
                AiConversation::LOCALE_BANGLISH,
            ])],
            'mode' => ['sometimes', 'string', Rule::in(AiConversation::MODES)],
            'project_category' => ['nullable', 'string', Rule::in([
                'ecommerce', 'saas', 'erp_portal', 'api_backend', 'ai_automation', 'rescue_audit', 'portfolio_cms',
            ])],
            'project_title' => ['nullable', 'string', 'max:160'],
            'business_goal' => ['nullable', 'string', 'max:1200'],
            'features' => ['nullable', 'array', 'max:16'],
            'features.*' => ['string', 'max:140'],
            'platform' => ['nullable', 'string', 'max:160'],
            'timeline' => ['nullable', 'string', 'max:80'],
            'budget_range' => ['nullable', 'string', 'max:80'],
            'visitor_name' => ['nullable', 'string', 'max:120'],
            'visitor_email' => ['nullable', 'email', 'max:160'],
            'visitor_company' => ['nullable', 'string', 'max:140'],
            'client_phone' => ['nullable', 'string', 'max:40'],
            'submit_brief' => ['sometimes', 'boolean'],
        ]);

        /** @var array<string, mixed> $intake */
        $intake = is_array($conversation->intake_data) ? $conversation->intake_data : [];

        foreach (['project_category', 'project_title', 'business_goal', 'platform', 'timeline', 'budget_range', 'client_phone'] as $key) {
            if (array_key_exists($key, $validated) && filled($validated[$key])) {
                $intake[$key] = trim((string) $validated[$key]);
            }
        }

        if (array_key_exists('features', $validated) && is_array($validated['features'])) {
            $intake['features'] = array_values(array_unique(array_filter(array_map(
                static fn (mixed $v): string => is_string($v) ? trim($v) : '',
                $validated['features'],
            ))));
        }

        $convUpdates = [
            'intake_data' => $intake,
            'last_message_at' => now(),
        ];

        if (isset($validated['locale'])) {
            $convUpdates['locale'] = (string) $validated['locale'];
        }
        if (isset($validated['mode'])) {
            $convUpdates['mode'] = (string) $validated['mode'];
        }
        if (filled($validated['visitor_name'] ?? null)) {
            $convUpdates['visitor_name'] = trim((string) $validated['visitor_name']);
        }
        if (filled($validated['visitor_email'] ?? null)) {
            $convUpdates['visitor_email'] = strtolower(trim((string) $validated['visitor_email']));
        }
        if (filled($validated['visitor_company'] ?? null)) {
            $convUpdates['visitor_company'] = trim((string) $validated['visitor_company']);
        }
        if (filled($validated['timeline'] ?? null)) {
            $convUpdates['timeline'] = trim((string) $validated['timeline']);
        }
        if (filled($validated['budget_range'] ?? null)) {
            $convUpdates['budget_range'] = trim((string) $validated['budget_range']);
        }

        $conversation->forceFill($convUpdates)->save();
        $conversation->refresh();

        $systemMessage = null;
        if (! empty($validated['submit_brief'])) {
            $compiled = $compiler->compileBlueprint($intake, $conversation->locale);
            $inquiry = $compiler->syncToCrm($conversation, $compiled);

            if ($inquiry === null) {
                return response()->json([
                    'message' => 'Please provide your name and a valid email address to submit your project brief.',
                    'errors' => ['visitor_email' => ['Name and a valid email are required to log the brief.']],
                ], 422);
            }

            $conversation->forceFill([
                'mode' => AiConversation::MODE_INTAKE,
                'intake_stage' => AiConversation::STAGE_PROPOSAL_READY,
                'lead_score' => max(90, (int) $conversation->lead_score),
            ])->save();

            $systemMessage = AiMessage::query()->create([
                'conversation_id' => $conversation->id,
                'sender_type' => AiMessage::SENDER_SYSTEM,
                'sender_name' => 'AI Brain Brief',
                'body' => "Project brief BRIEF-#{$inquiry->id} ({$conversation->shortRef()}) has been saved to Shamim's CRM. You can continue refining details or connect live on Telegram anytime.",
            ]);
        }

        $conversation->refresh();

        return response()->json([
            'conversation' => $this->presentConversation($conversation),
            'system_message' => $systemMessage !== null ? $this->presentMessage($systemMessage) : null,
        ]);
    }

    public function approveHandoff(
        Request $request,
        string $publicId,
        ApproveTelegramHandoff $action,
    ): JsonResponse {
        $conversation = $this->resolveAuthorizedConversation($request, $publicId);

        $validated = $request->validate([
            'consent' => ['required', 'accepted'],
            'visitor_name' => ['required', 'string', 'min:2', 'max:120'],
            'visitor_email' => ['required', 'email', 'max:160'],
            'visitor_company' => ['nullable', 'string', 'max:140'],
            'project_type' => ['nullable', 'string', 'in:hiring,consulting,support,general'],
            'budget_range' => ['nullable', 'string', 'max:80'],
            'timeline' => ['nullable', 'string', 'max:80'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $action->handle($conversation, [
            'visitor_name' => (string) $validated['visitor_name'],
            'visitor_email' => (string) $validated['visitor_email'],
            'visitor_company' => isset($validated['visitor_company']) ? (string) $validated['visitor_company'] : null,
            'project_type' => isset($validated['project_type']) ? (string) $validated['project_type'] : null,
            'budget_range' => isset($validated['budget_range']) ? (string) $validated['budget_range'] : null,
            'timeline' => isset($validated['timeline']) ? (string) $validated['timeline'] : null,
            'reason' => isset($validated['reason']) ? (string) $validated['reason'] : null,
        ]);

        return response()->json([
            'conversation' => $this->presentConversation($result['conversation']),
            'system_message' => $this->presentMessage($result['system_message']),
            'telegram_delivered' => $result['telegram_delivered'],
        ]);
    }

    /**
     * Zero-trust client documentation upload stored privately on the bot's local disk.
     */
    public function uploadAttachment(
        Request $request,
        string $publicId,
        SecureFileUploadGuard $uploadGuard,
        AiDocumentParser $parser,
        ProcessVisitorMessage $action,
    ): JsonResponse {
        $conversation = $this->resolveAuthorizedConversation($request, $publicId);

        if ($conversation->attachments()->count() >= 5) {
            return response()->json([
                'message' => 'Maximum 5 project documents can be attached per conversation.',
                'errors' => ['file' => ['Upload limit reached (5 documents per conversation).']],
            ], 422);
        }

        $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'note' => ['nullable', 'string', 'max:400'],
        ]);

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return response()->json(['message' => 'No document file uploaded.'], 422);
        }

        // Multi-layer anti-tampering binary inspection (magic bytes, polyglot, Zip-Slip, XXE, PDF JS)
        $inspected = $uploadGuard->inspectAssistantDocument($file, 'file');

        $directory = 'assistant-docs/'.$conversation->public_id;
        $storedPath = Storage::disk('local')->putFileAs($directory, $file, $inspected['safe_storage_name']);
        if (! is_string($storedPath)) {
            return response()->json(['message' => 'Unable to store uploaded document safely.'], 500);
        }

        $absolutePath = Storage::disk('local')->path($storedPath);
        $parsed = $parser->extractText(
            $absolutePath,
            $inspected['extension'],
            $inspected['original_name'],
            $inspected['width'],
            $inspected['height'],
        );

        $isSuspiciousDoc = $parsed['risk_score'] >= 45;

        $attachment = AiAttachment::query()->create([
            'conversation_id' => $conversation->id,
            'original_name' => $inspected['original_name'],
            'stored_disk' => 'local',
            'stored_path' => $storedPath,
            'detected_mime' => $inspected['detected_mime'],
            'extension' => $inspected['extension'],
            'size_bytes' => $inspected['size_bytes'],
            'sha256_hash' => $inspected['sha256'],
            'extracted_text' => $isSuspiciousDoc ? null : ($parsed['text'] !== '' ? $parsed['text'] : null),
            'scan_status' => $isSuspiciousDoc ? AiAttachment::SCAN_QUARANTINED : AiAttachment::SCAN_CLEAN,
            'injection_risk_score' => $parsed['risk_score'],
        ]);

        // Store non-poisoned summary inside conversation intake for pricing & CRM brief compilation
        if (! $isSuspiciousDoc && $parsed['text'] !== '') {
            /** @var array<string, mixed> $intake */
            $intake = is_array($conversation->intake_data) ? $conversation->intake_data : [];
            $existingSummary = trim((string) ($intake['document_summary'] ?? ''));
            $snippet = $inspected['original_name'].': '.mb_strimwidth($parsed['text'], 0, 500, '…');
            $intake['document_summary'] = mb_substr($existingSummary !== '' ? $existingSummary."\n".$snippet : $snippet, 0, 1200);
            $intake['specifics_confirmed'] = true;
            $conversation->forceFill(['intake_data' => $intake])->save();
        }

        $note = is_string($request->input('note')) ? trim($request->input('note')) : '';
        $turnPrompt = $isSuspiciousDoc
            ? "Uploaded document: {$inspected['original_name']} (quarantined by security filter; ask visitor to describe requirements in plain text)."
            : sprintf(
                'Uploaded project document: %s (%s KB).%s Please review the extracted requirements, suggest any improvements, ask the next focused question, and update my estimated project price.',
                $inspected['original_name'],
                (string) max(1, (int) round($inspected['size_bytes'] / 1024)),
                $note !== '' ? " Note: {$note}" : ($parsed['text'] !== '' ? ' Key excerpt: '.mb_strimwidth($parsed['text'], 0, 420, '…') : ''),
            );

        $result = $action->handle($conversation, $turnPrompt);
        $attachment->forceFill(['message_id' => $result['visitor_message']->id])->save();
        $conversation->refresh();

        return response()->json([
            'message' => $isSuspiciousDoc
                ? 'Document stored in quarantine due to embedded prompt-injection text; text was not fed to the AI.'
                : 'Document verified, scanned, and analyzed by AI Brain.',
            'attachment' => $attachment->toPublicArray(),
            'conversation' => $this->presentConversation($conversation),
            'visitor_message' => $this->presentMessage($result['visitor_message']),
            'reply_message' => $result['reply_message'] !== null ? $this->presentMessage($result['reply_message']) : null,
            'suggested_actions' => $result['suggested_actions'],
        ], 201);
    }

    /**
     * Record visitor 👍/👎 reinforcement feedback on an AI Brain reply for self-learning.
     */
    public function submitFeedback(
        Request $request,
        string $publicId,
        int $messageId,
        AiBrainSelfLearningService $learning,
    ): JsonResponse {
        $conversation = $this->resolveAuthorizedConversation($request, $publicId);

        $message = $conversation->messages()
            ->whereKey($messageId)
            ->where('sender_type', AiMessage::SENDER_AI)
            ->firstOrFail();

        $validated = $request->validate([
            'feedback' => ['required', 'string', Rule::in([AiMessage::FEEDBACK_HELPFUL, AiMessage::FEEDBACK_UNHELPFUL])],
            'note' => ['nullable', 'string', 'max:280'],
        ]);

        $updated = $learning->recordFeedback(
            $message,
            (string) $validated['feedback'],
            isset($validated['note']) ? (string) $validated['note'] : null,
        );

        return response()->json([
            'message' => 'Feedback recorded for AI Brain learning.',
            'ai_message' => $this->presentMessage($updated),
        ]);
    }

    private function resolveAuthorizedConversation(Request $request, string $publicId): AiConversation
    {
        $conversation = AiConversation::query()->where('public_id', $publicId)->firstOrFail();
        $token = (string) $request->header('X-Assistant-Token', '');

        abort_unless($conversation->matchesSessionToken($token), 403, 'Invalid assistant session token.');

        return $conversation;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentConversation(AiConversation $conversation): array
    {
        /** @var array<string, mixed> $intakeData */
        $intakeData = is_array($conversation->intake_data) ? $conversation->intake_data : [];
        $pricingEstimate = app(AiBrainPricingEngine::class)->estimate($intakeData);
        $attachments = $conversation->attachments()->get();

        return [
            'public_id' => $conversation->public_id,
            'short_ref' => $conversation->shortRef(),
            'status' => $conversation->status,
            'mode' => $conversation->mode,
            'locale' => $conversation->locale,
            'intake_stage' => $conversation->intake_stage,
            'intake_data' => $intakeData,
            'intake_progress' => $conversation->intakeProgress(),
            'pricing_estimate' => $pricingEstimate,
            'attachments' => $attachments->map(static fn (AiAttachment $a): array => $a->toPublicArray())->values()->all(),
            'attachments_limit' => 5,
            'lead_score' => (int) $conversation->lead_score,
            'support_topic' => $conversation->support_topic,
            'visitor_name' => $conversation->visitor_name,
            'visitor_email' => $conversation->visitor_email,
            'visitor_company' => $conversation->visitor_company,
            'project_type' => $conversation->project_type,
            'budget_range' => $conversation->budget_range,
            'timeline' => $conversation->timeline,
            'contact_inquiry_id' => $conversation->contact_inquiry_id,
            'handoff_reason' => $conversation->handoff_reason,
            'handoff_approved_at' => $conversation->handoff_approved_at?->toIso8601String(),
            'last_message_at' => $conversation->last_message_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMessage(AiMessage $message): array
    {
        return [
            'id' => $message->id,
            'sender_type' => $message->sender_type,
            'sender_name' => $message->sender_name,
            'body' => $message->body,
            'tool_calls' => $message->tool_calls ?? [],
            'suggests_human_handoff' => $message->suggests_human_handoff,
            'feedback' => $message->feedback,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }
}
