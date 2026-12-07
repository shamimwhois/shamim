<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Assistant\ApproveTelegramHandoff;
use App\Actions\Assistant\ProcessVisitorMessage;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use App\Services\AutomationSettings;
use App\Services\PortfolioContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Thin public API controller for the Laravel AI SDK Client Concierge
 * and explicit-consent Telegram human handoff flow.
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
        ]);

        /** @var User|null $authUser */
        $authUser = $request->user('sanctum') ?? $request->user();
        $plainToken = Str::random(48);

        $conversation = new AiConversation;
        $conversation->forceFill([
            'session_token_hash' => hash('sha256', $plainToken),
            'user_id' => $authUser?->id,
            'visitor_name' => $validated['visitor_name'] ?? $authUser?->name,
            'visitor_email' => $validated['visitor_email'] ?? $authUser?->email,
            'project_type' => $validated['project_type'] ?? 'general',
            'status' => AiConversation::STATUS_AI_ACTIVE,
            'last_message_at' => now(),
        ])->save();

        $profile = $portfolio->profile();

        $welcome = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_AI,
            'sender_name' => 'Project Concierge',
            'body' => "Hi! I'm the AI Project Concierge for {$profile->name} ({$profile->role}, {$profile->years_of_experience}+ years). Ask about hiring fit, custom Laravel architecture, packages, or request live human support on Telegram anytime.",
        ]);

        return response()->json([
            'session_token' => $plainToken,
            'conversation' => $this->presentConversation($conversation),
            'messages' => [$this->presentMessage($welcome)],
        ], 201);
    }

    public function showConversation(Request $request, string $publicId): JsonResponse
    {
        $conversation = $this->resolveAuthorizedConversation($request, $publicId);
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
        return [
            'public_id' => $conversation->public_id,
            'short_ref' => $conversation->shortRef(),
            'status' => $conversation->status,
            'visitor_name' => $conversation->visitor_name,
            'visitor_email' => $conversation->visitor_email,
            'visitor_company' => $conversation->visitor_company,
            'project_type' => $conversation->project_type,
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
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }
}
