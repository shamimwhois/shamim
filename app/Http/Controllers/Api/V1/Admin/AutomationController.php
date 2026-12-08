<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\Assistant\HandleTelegramWebhook;
use App\Http\Controllers\Controller;
use App\Mcp\McpServer;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiKnowledgeEntry;
use App\Models\AiLearningRun;
use App\Models\AiMessage;
use App\Models\LlmProvider;
use App\Models\User;
use App\Services\AiBrain\AiBrainPricingEngine;
use App\Services\AiBrain\AiBrainSelfLearningService;
use App\Services\AuditLogger;
use App\Services\AutomationSettings;
use App\Services\NotificationCenterService;
use App\Services\Security\AiPromptSafetyGuard;
use App\Services\Security\SafeOutboundUrlValidator;
use App\Services\SiteSettings;
use App\Services\Telegram\TelegramBotService;
use App\Support\ContentCache;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Laravel\Ai\AnonymousAgent;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Admin console for Multi-LLM Provider Registry (Google DeepMind Gemini, OpenAI
 * & Custom LLMs), Laravel AI SDK Concierge, Two-Way Telegram Bot Handoff,
 * MCP Server inspection, Self-Learning AI Brain Tuning, and live inbox replies.
 */
class AutomationController extends Controller
{
    /** @var list<string> */
    private const array FORBIDDEN_HEADER_NAMES = [
        'host',
        'content-length',
        'transfer-encoding',
        'cookie',
    ];

    public function show(
        Request $request,
        AutomationSettings $automation,
        McpServer $mcp,
        TelegramBotService $telegram,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $webhookInfo = (! app()->runningUnitTests() && $automation->telegramBotToken() !== null)
            ? $telegram->getWebhookInfo()
            : [
                'ok' => false,
                'url' => '',
                'pending_update_count' => 0,
                'last_error_message' => null,
                'transport_mode' => $automation->telegramTransportMode(),
                'allowed_updates' => [],
            ];

        return response()->json([
            'config' => array_merge($automation->adminPayload(), [
                'telegram_webhook_info' => $webhookInfo,
            ]),
            'mcp_tools' => $mcp->listTools($actor),
        ]);
    }

    public function updateConfig(
        Request $request,
        SiteSettings $settings,
        AutomationSettings $automation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'ai_enabled' => ['sometimes', 'boolean'],
            'ai_provider' => ['sometimes', 'string', Rule::in(AutomationSettings::AI_PROVIDERS)],
            'ai_model' => ['nullable', 'string', 'max:140'],
            'ai_base_url' => ['nullable', 'url:http,https', 'max:255', $this->safeEndpointUrlRule((string) $request->input('ai_provider', $automation->aiProvider()))],
            'ai_api_key' => ['nullable', 'string', 'max:512'],
            'clear_ai_api_key' => ['sometimes', 'boolean'],
            'ai_playbook' => ['nullable', 'string', 'max:3000'],
            'telegram_enabled' => ['sometimes', 'boolean'],
            'telegram_bot_token' => ['nullable', 'string', 'max:256'],
            'clear_telegram_bot_token' => ['sometimes', 'boolean'],
            'telegram_bot_username' => ['nullable', 'string', 'max:80'],
            'telegram_admin_chat_id' => ['nullable', 'string', 'max:64'],
            'mcp_public_enabled' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('ai_provider', $validated)) {
            $settings->set('automation.ai.provider', (string) $validated['ai_provider'], 'automation', $actor->id);
        }
        if (array_key_exists('ai_model', $validated)) {
            $settings->set('automation.ai.model', $validated['ai_model'] ? trim((string) $validated['ai_model']) : null, 'automation', $actor->id);
        }
        if (array_key_exists('ai_base_url', $validated)) {
            $settings->set('automation.ai.base_url', $validated['ai_base_url'] ? trim((string) $validated['ai_base_url']) : null, 'automation', $actor->id);
        }
        if (! empty($validated['clear_ai_api_key'])) {
            $settings->set('automation.ai.api_key', null, 'automation', $actor->id);
        } elseif (! empty($validated['ai_api_key'])) {
            $settings->set('automation.ai.api_key', trim((string) $validated['ai_api_key']), 'automation', $actor->id, true);
        }
        if (array_key_exists('ai_playbook', $validated)) {
            $settings->set('automation.ai.playbook', $validated['ai_playbook'] ? trim((string) $validated['ai_playbook']) : null, 'automation', $actor->id);
        }

        // Keep the active LlmProvider registry record in sync with quick-setup fields.
        if (
            array_key_exists('ai_provider', $validated)
            || array_key_exists('ai_model', $validated)
            || array_key_exists('ai_base_url', $validated)
            || array_key_exists('ai_api_key', $validated)
            || ! empty($validated['clear_ai_api_key'])
        ) {
            $automation->syncProviderFromLegacyConfig(
                driver: array_key_exists('ai_provider', $validated) ? (string) $validated['ai_provider'] : null,
                model: array_key_exists('ai_model', $validated) && is_string($validated['ai_model']) ? $validated['ai_model'] : null,
                hasModelKey: array_key_exists('ai_model', $validated),
                baseUrl: array_key_exists('ai_base_url', $validated) && is_string($validated['ai_base_url']) ? $validated['ai_base_url'] : null,
                hasBaseUrlKey: array_key_exists('ai_base_url', $validated),
                apiKey: ! empty($validated['ai_api_key']) ? (string) $validated['ai_api_key'] : null,
                clearApiKey: ! empty($validated['clear_ai_api_key']),
                aiEnabled: array_key_exists('ai_enabled', $validated) ? (bool) $validated['ai_enabled'] : null,
            );
        }

        if (! empty($validated['clear_telegram_bot_token'])) {
            $settings->set('automation.telegram.bot_token', null, 'automation', $actor->id);
        } elseif (! empty($validated['telegram_bot_token'])) {
            $settings->set('automation.telegram.bot_token', trim((string) $validated['telegram_bot_token']), 'automation', $actor->id, true);
        }
        if (array_key_exists('telegram_bot_username', $validated)) {
            $settings->set('automation.telegram.bot_username', $validated['telegram_bot_username'] ? ltrim(trim((string) $validated['telegram_bot_username']), '@') : null, 'automation', $actor->id);
        }
        if (array_key_exists('telegram_admin_chat_id', $validated)) {
            $settings->set('automation.telegram.admin_chat_id', $validated['telegram_admin_chat_id'] ? trim((string) $validated['telegram_admin_chat_id']) : null, 'automation', $actor->id);
        }
        if (array_key_exists('mcp_public_enabled', $validated)) {
            $settings->set('automation.mcp.public_enabled', $validated['mcp_public_enabled'] ? '1' : '0', 'automation', $actor->id);
        }

        // Enforce zero-simulation readiness before activating AI or Telegram toggles.
        if (array_key_exists('ai_enabled', $validated)) {
            if ($validated['ai_enabled'] && $automation->aiReadinessErrors() !== []) {
                return response()->json([
                    'message' => 'Cannot enable AI Concierge until real provider credentials are configured.',
                    'errors' => ['ai_enabled' => $automation->aiReadinessErrors()],
                ], 422);
            }
            $settings->set('automation.ai.enabled', $validated['ai_enabled'] ? '1' : '0', 'automation', $actor->id);
            if ($validated['ai_enabled']) {
                $default = $automation->defaultProvider();
                if ($default instanceof LlmProvider && ! $default->is_active) {
                    LlmProvider::query()->whereKey($default->id)->update(['is_active' => true]);
                    ContentCache::flush();
                }
            }
        }

        if (array_key_exists('telegram_enabled', $validated)) {
            if ($validated['telegram_enabled'] && $automation->telegramReadinessErrors() !== []) {
                return response()->json([
                    'message' => 'Cannot enable Telegram Bot handoff until Bot Token and Admin Chat ID are configured.',
                    'errors' => ['telegram_enabled' => $automation->telegramReadinessErrors()],
                ], 422);
            }
            $settings->set('automation.telegram.enabled', $validated['telegram_enabled'] ? '1' : '0', 'automation', $actor->id);
        }

        $audit->record($actor, 'automation.config_updated', 'AutomationSettings', 'global', null, [
            'ai_enabled' => $automation->aiEnabled(),
            'ai_provider' => $automation->aiProvider(),
            'ai_provider_name' => $automation->aiProviderName(),
            'telegram_enabled' => $automation->telegramEnabled(),
            'mcp_public_enabled' => $automation->mcpPublicEnabled(),
        ], $request);

        return response()->json([
            'message' => 'AI, Telegram & MCP configuration updated.',
            'config' => $automation->adminPayload(),
        ]);
    }

    public function storeProvider(
        Request $request,
        SiteSettings $settings,
        AutomationSettings $automation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        // Ensure built-in defaults exist before appending custom LLM profiles.
        $automation->providers();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'driver' => ['required', 'string', Rule::in(LlmProvider::DRIVERS)],
            'model' => ['required', 'string', 'max:140'],
            'recommended_models' => ['nullable', 'array', 'max:12'],
            'recommended_models.*' => ['string', 'max:140'],
            'base_url' => ['nullable', 'url:http,https', 'max:255', $this->safeEndpointUrlRule((string) $request->input('driver', ''))],
            'api_key' => ['nullable', 'string', 'max:512'],
            'requires_api_key' => ['sometimes', 'boolean'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['nullable', 'integer', 'min:64', 'max:128000'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:180'],
            'extra_headers' => ['nullable', 'array', 'max:10', $this->safeHeadersRule()],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        $driver = (string) $validated['driver'];
        $requiresKey = array_key_exists('requires_api_key', $validated)
            ? (bool) $validated['requires_api_key']
            : $driver !== 'ollama';

        $recommended = $this->normalizeRecommendedModels($validated['recommended_models'] ?? [], (string) $validated['model']);
        $extraHeaders = $this->sanitizeHeaders($validated['extra_headers'] ?? null);

        $candidate = new LlmProvider([
            'slug' => LlmProvider::generateUniqueSlug((string) $validated['name']),
            'name' => trim((string) $validated['name']),
            'driver' => $driver,
            'model' => trim((string) $validated['model']),
            'recommended_models' => $recommended,
            'base_url' => ! empty($validated['base_url']) ? trim((string) $validated['base_url']) : null,
            'api_key_encrypted' => ! empty($validated['api_key']) ? trim((string) $validated['api_key']) : null,
            'requires_api_key' => $requiresKey,
            'temperature' => array_key_exists('temperature', $validated) && $validated['temperature'] !== null
                ? round((float) $validated['temperature'], 2)
                : 0.40,
            'max_tokens' => array_key_exists('max_tokens', $validated) && $validated['max_tokens'] !== null
                ? (int) $validated['max_tokens']
                : 2048,
            'timeout_seconds' => array_key_exists('timeout_seconds', $validated) && $validated['timeout_seconds'] !== null
                ? (int) $validated['timeout_seconds']
                : 45,
            'extra_headers_encrypted' => $extraHeaders !== [] ? $extraHeaders : null,
            'notes' => ! empty($validated['notes']) ? trim((string) $validated['notes']) : null,
            'is_builtin' => false,
            'is_active' => false,
            'is_default' => false,
            'sort_order' => ((int) LlmProvider::query()->max('sort_order')) + 1,
        ]);

        $wantsActive = (bool) ($validated['is_active'] ?? false);
        if ($wantsActive && ! $candidate->isConfigured()) {
            return response()->json([
                'message' => 'Cannot activate custom LLM until required credentials and endpoint are configured.',
                'errors' => ['is_active' => $candidate->readinessErrors()],
            ], 422);
        }

        $candidate->is_active = $wantsActive;
        $wantsDefault = (bool) ($validated['is_default'] ?? false);

        DB::transaction(function () use ($candidate, $wantsDefault, $settings, $actor): void {
            if ($wantsDefault) {
                LlmProvider::query()->update(['is_default' => false]);
                $candidate->is_default = true;
            }
            $candidate->save();

            if ($wantsDefault) {
                $settings->set('automation.ai.provider', $candidate->driver, 'automation', $actor->id);
            }
        });

        ContentCache::flush();

        $audit->record($actor, 'automation.llm_created', 'LlmProvider', (string) $candidate->id, null, [
            'slug' => $candidate->slug,
            'name' => $candidate->name,
            'driver' => $candidate->driver,
            'model' => $candidate->model,
            'is_default' => $candidate->is_default,
            'is_active' => $candidate->is_active,
        ], $request);

        return response()->json([
            'message' => "Custom LLM \"{$candidate->name}\" created.",
            'provider' => $candidate->toAdminArray(),
            'config' => $automation->adminPayload(),
        ], 201);
    }

    public function updateProvider(
        Request $request,
        LlmProvider $provider,
        SiteSettings $settings,
        AutomationSettings $automation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'driver' => ['sometimes', 'string', Rule::in(LlmProvider::DRIVERS)],
            'model' => ['sometimes', 'string', 'max:140'],
            'recommended_models' => ['nullable', 'array', 'max:12'],
            'recommended_models.*' => ['string', 'max:140'],
            'base_url' => ['nullable', 'url:http,https', 'max:255', $this->safeEndpointUrlRule((string) $request->input('driver', $provider->driver))],
            'api_key' => ['nullable', 'string', 'max:512'],
            'clear_api_key' => ['sometimes', 'boolean'],
            'requires_api_key' => ['sometimes', 'boolean'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['nullable', 'integer', 'min:64', 'max:128000'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:180'],
            'extra_headers' => ['nullable', 'array', 'max:10', $this->safeHeadersRule()],
            'clear_extra_headers' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('name', $validated)) {
            $provider->name = trim((string) $validated['name']);
        }
        if (array_key_exists('driver', $validated) && ! $provider->is_builtin) {
            $provider->driver = (string) $validated['driver'];
        }
        if (array_key_exists('model', $validated)) {
            $provider->model = trim((string) $validated['model']);
        }
        if (array_key_exists('recommended_models', $validated)) {
            $provider->recommended_models = $this->normalizeRecommendedModels($validated['recommended_models'] ?? [], $provider->model);
        }
        if (array_key_exists('base_url', $validated)) {
            $provider->base_url = ! empty($validated['base_url']) ? trim((string) $validated['base_url']) : null;
        }
        if (array_key_exists('requires_api_key', $validated)) {
            $provider->requires_api_key = (bool) $validated['requires_api_key'];
        }
        if (! empty($validated['clear_api_key'])) {
            $provider->api_key_encrypted = null;
        } elseif (! empty($validated['api_key'])) {
            $provider->api_key_encrypted = trim((string) $validated['api_key']);
        }
        if (array_key_exists('temperature', $validated) && $validated['temperature'] !== null) {
            $provider->temperature = round((float) $validated['temperature'], 2);
        }
        if (array_key_exists('max_tokens', $validated) && $validated['max_tokens'] !== null) {
            $provider->max_tokens = (int) $validated['max_tokens'];
        }
        if (array_key_exists('timeout_seconds', $validated) && $validated['timeout_seconds'] !== null) {
            $provider->timeout_seconds = (int) $validated['timeout_seconds'];
        }
        if (! empty($validated['clear_extra_headers'])) {
            $provider->extra_headers_encrypted = null;
        } elseif (array_key_exists('extra_headers', $validated)) {
            $sanitizedHeaders = $this->sanitizeHeaders($validated['extra_headers']);
            $provider->extra_headers_encrypted = $sanitizedHeaders !== [] ? $sanitizedHeaders : null;
        }
        if (array_key_exists('notes', $validated)) {
            $provider->notes = ! empty($validated['notes']) ? trim((string) $validated['notes']) : null;
        }

        if (array_key_exists('is_active', $validated)) {
            if ($validated['is_active'] && ! $provider->isConfigured()) {
                return response()->json([
                    'message' => "Cannot activate {$provider->name} until required credentials and endpoint are configured.",
                    'errors' => ['is_active' => $provider->readinessErrors()],
                ], 422);
            }
            $provider->is_active = (bool) $validated['is_active'];
        } elseif (! $provider->isConfigured()) {
            $provider->is_active = false;
        }

        $wantsDefault = ! empty($validated['is_default']);

        DB::transaction(function () use ($provider, $wantsDefault, $settings, $actor): void {
            if ($wantsDefault) {
                LlmProvider::query()->whereKeyNot($provider->id)->update(['is_default' => false]);
                $provider->is_default = true;
            }
            $provider->save();

            if ($wantsDefault) {
                $settings->set('automation.ai.provider', $provider->driver, 'automation', $actor->id);
            }
        });

        // Clear legacy mirror key if the default provider's key was explicitly wiped.
        if (! empty($validated['clear_api_key']) && $provider->is_default) {
            $settings->set('automation.ai.api_key', null, 'automation', $actor->id);
        }

        ContentCache::flush();

        $audit->record($actor, 'automation.llm_updated', 'LlmProvider', (string) $provider->id, null, [
            'slug' => $provider->slug,
            'name' => $provider->name,
            'driver' => $provider->driver,
            'model' => $provider->model,
            'is_default' => $provider->is_default,
            'is_active' => $provider->is_active,
        ], $request);

        return response()->json([
            'message' => "{$provider->name} configuration saved.",
            'provider' => $provider->fresh()?->toAdminArray() ?? $provider->toAdminArray(),
            'config' => $automation->adminPayload(),
        ]);
    }

    public function setDefaultProvider(
        Request $request,
        LlmProvider $provider,
        SiteSettings $settings,
        AutomationSettings $automation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($provider, $settings, $actor): void {
            LlmProvider::query()->whereKeyNot($provider->id)->update(['is_default' => false]);
            $provider->is_default = true;
            $provider->save();

            $settings->set('automation.ai.provider', $provider->driver, 'automation', $actor->id);
            $settings->set('automation.ai.model', $provider->model, 'automation', $actor->id);
        });

        ContentCache::flush();

        $audit->record($actor, 'automation.llm_default_changed', 'LlmProvider', (string) $provider->id, null, [
            'slug' => $provider->slug,
            'name' => $provider->name,
            'driver' => $provider->driver,
            'model' => $provider->model,
        ], $request);

        return response()->json([
            'message' => "{$provider->name} ({$provider->model}) is now the active default LLM.",
            'config' => $automation->adminPayload(),
        ]);
    }

    public function testProvider(
        Request $request,
        LlmProvider $provider,
        AutomationSettings $automation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $errors = $automation->providerReadinessErrors($provider);
        if ($errors !== []) {
            return response()->json([
                'ok' => false,
                'message' => implode(' ', $errors),
                'errors' => $errors,
            ], 422);
        }

        $runtimeKey = $automation->applyRuntimeAiConfig($provider);
        $startedAt = microtime(true);

        try {
            $probe = new AnonymousAgent(
                instructions: 'You are a live LLM connectivity probe. Reply with exactly "OK" and nothing else.',
                messages: [],
                tools: [],
            );

            $response = $probe->prompt(
                prompt: 'Respond with OK to confirm live API connectivity.',
                provider: $runtimeKey,
                model: trim($provider->model) !== '' ? trim($provider->model) : null,
                timeout: min(20, max(5, $provider->timeout_seconds)),
            );

            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            $reply = trim((string) $response);

            $audit->record($actor, 'automation.llm_tested', 'LlmProvider', (string) $provider->id, null, [
                'slug' => $provider->slug,
                'driver' => $provider->driver,
                'model' => $provider->model,
                'ok' => true,
                'latency_ms' => $latencyMs,
            ], $request);

            return response()->json([
                'ok' => true,
                'provider' => $provider->name,
                'driver' => $provider->driver,
                'model' => $provider->model,
                'latency_ms' => $latencyMs,
                'reply' => mb_substr($reply, 0, 120),
                'message' => sprintf('Live connection succeeded for %s (%s) in %d ms.', $provider->name, $provider->model, $latencyMs),
            ]);
        } catch (Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            $audit->record($actor, 'automation.llm_test_failed', 'LlmProvider', (string) $provider->id, null, [
                'slug' => $provider->slug,
                'driver' => $provider->driver,
                'model' => $provider->model,
                'latency_ms' => $latencyMs,
            ], $request);

            return response()->json([
                'ok' => false,
                'provider' => $provider->name,
                'driver' => $provider->driver,
                'model' => $provider->model,
                'latency_ms' => $latencyMs,
                'message' => 'Live connection failed: '.mb_substr($e->getMessage(), 0, 260),
            ], 422);
        }
    }

    public function destroyProvider(
        Request $request,
        LlmProvider $provider,
        AutomationSettings $automation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        if ($provider->is_builtin) {
            return response()->json([
                'message' => "Built-in LLM profile \"{$provider->name}\" cannot be deleted. You can edit or disable it instead.",
            ], 422);
        }

        if ($provider->is_default) {
            return response()->json([
                'message' => "Switch the default LLM to another provider before deleting \"{$provider->name}\".",
            ], 422);
        }

        $deletedMeta = [
            'slug' => $provider->slug,
            'name' => $provider->name,
            'driver' => $provider->driver,
            'model' => $provider->model,
        ];

        $provider->delete();
        ContentCache::flush();

        $audit->record($actor, 'automation.llm_deleted', 'LlmProvider', (string) $provider->id, $deletedMeta, null, $request);

        return response()->json([
            'message' => "Custom LLM \"{$deletedMeta['name']}\" deleted.",
            'config' => $automation->adminPayload(),
        ]);
    }

    /**
     * Block cloud metadata, RFC1918 private networks, IPv6-mapped IPv4, decimal/hex IP,
     * and DNS-rebinding SSRF targets while allowing local Ollama / vLLM inference ports.
     */
    private function safeEndpointUrlRule(string $driver = ''): Closure
    {
        $allowLocalInference = in_array(strtolower(trim($driver)), ['ollama', 'openai-compatible'], true);
        $validator = app(SafeOutboundUrlValidator::class);

        return static function (string $attribute, mixed $value, Closure $fail) use ($validator, $allowLocalInference): void {
            if (! is_string($value) || trim($value) === '') {
                return;
            }

            $error = $validator->validateError($value, $allowLocalInference);
            if ($error !== null) {
                $fail($error);
            }
        };
    }

    private function safeHeadersRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value)) {
                return;
            }

            foreach ($value as $headerName => $headerVal) {
                if (! is_string($headerName) || ! preg_match('/^[A-Za-z0-9-]+$/', $headerName)) {
                    $fail('Custom header names may only contain letters, digits, and hyphens.');

                    return;
                }
                if (in_array(strtolower($headerName), self::FORBIDDEN_HEADER_NAMES, true)) {
                    $fail("Header \"{$headerName}\" is reserved and cannot be overridden.");

                    return;
                }
                if (! is_string($headerVal) || mb_strlen($headerVal) > 512) {
                    $fail("Header \"{$headerName}\" must be a string up to 512 characters.");

                    return;
                }
            }
        };
    }

    /**
     * @param  array<mixed>|null  $headers
     * @return array<string, string>
     */
    private function sanitizeHeaders(?array $headers): array
    {
        if (! is_array($headers)) {
            return [];
        }

        $clean = [];
        foreach ($headers as $key => $val) {
            if (is_string($key) && is_string($val) && trim($key) !== '' && trim($val) !== '') {
                $clean[trim($key)] = trim($val);
            }
        }

        return $clean;
    }

    /**
     * @param  array<mixed>  $models
     * @return list<string>
     */
    private function normalizeRecommendedModels(array $models, string $primaryModel): array
    {
        $clean = [];
        foreach ($models as $item) {
            if (is_string($item) && trim($item) !== '') {
                $clean[] = trim($item);
            }
        }
        $primary = trim($primaryModel);
        if ($primary !== '' && ! in_array($primary, $clean, true)) {
            array_unshift($clean, $primary);
        }

        return array_values(array_unique($clean));
    }

    public function registerTelegramWebhook(
        Request $request,
        TelegramBotService $telegram,
        SiteSettings $settings,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $botInfo = $telegram->verifyBot();
            if ($botInfo['ok'] && $botInfo['username'] !== null) {
                $settings->set('automation.telegram.bot_username', $botInfo['username'], 'automation', $actor->id);
            }

            $res = $telegram->registerWebhook();
            $audit->record($actor, 'automation.telegram_webhook_registered', 'TelegramBot', 'webhook', null, $res, $request);

            return response()->json([
                'ok' => $res['ok'],
                'message' => $res['ok'] ? 'Telegram webhook registered and verified.' : $res['description'],
                'bot_username' => $botInfo['username'],
            ], $res['ok'] ? 200 : 422);
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function sendTelegramTest(
        Request $request,
        TelegramBotService $telegram,
        AutomationSettings $automation,
    ): JsonResponse {
        $chatId = $automation->telegramAdminChatId();
        if ($chatId === null) {
            return response()->json(['ok' => false, 'message' => 'Configure Admin Chat ID first.'], 422);
        }

        $res = $telegram->sendMessage($chatId, '✅ DevFolio Telegram Bot live handoff test succeeded. Replies from this chat route securely to your website.');

        return response()->json([
            'ok' => $res['ok'],
            'message' => $res['ok'] ? 'Test message delivered to your Telegram chat.' : ($res['error'] ?? 'Failed to deliver test message.'),
        ], $res['ok'] ? 200 : 422);
    }

    public function syncTelegramUpdates(
        Request $request,
        TelegramBotService $telegram,
        HandleTelegramWebhook $webhookHandler,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $res = $telegram->syncUpdates($webhookHandler);
        $audit->record($actor, 'automation.telegram_synced', 'TelegramBot', 'polling', null, [
            'ok' => $res['ok'],
            'processed' => $res['processed'],
            'replies' => $res['replies'],
            'callbacks' => $res['callbacks'],
        ], $request);

        return response()->json([
            'ok' => $res['ok'],
            'processed' => $res['processed'],
            'replies' => $res['replies'],
            'callbacks' => $res['callbacks'],
            'actions' => $res['actions'],
            'message' => $res['ok']
                ? ($res['processed'] > 0
                    ? "Synced {$res['processed']} Telegram update(s) ({$res['replies']} admin replies, {$res['callbacks']} button actions)."
                    : 'All caught up — no pending Telegram replies right now.')
                : ($res['error'] ?? 'Failed to sync Telegram updates.'),
        ], $res['ok'] ? 200 : 422);
    }

    public function configureTelegramMiniApp(
        Request $request,
        TelegramBotService $telegram,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'mini_app_url' => ['nullable', 'url:https', 'max:255'],
        ]);

        $res = $telegram->configureMiniAppAndCommands(
            isset($validated['mini_app_url']) ? (string) $validated['mini_app_url'] : null,
        );

        $audit->record($actor, 'automation.telegram_miniapp_configured', 'TelegramBot', 'miniapp', null, $res, $request);

        return response()->json([
            'ok' => $res['ok'],
            'commands_ok' => $res['commands_ok'],
            'menu_button_ok' => $res['menu_button_ok'],
            'message' => $res['description'],
        ], $res['ok'] ? 200 : 422);
    }

    public function conversations(
        Request $request,
        TelegramBotService $telegram,
        HandleTelegramWebhook $webhookHandler,
    ): JsonResponse {
        $telegram->syncUpdatesIfPollingMode($webhookHandler);

        $status = trim((string) $request->query('status', ''));

        $conversations = AiConversation::query()
            ->withCount('messages')
            ->with([
                'messages' => fn ($q) => $q->reorder('id', 'desc')->limit(25),
                'attachments',
            ])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('last_message_at')
            ->paginate(15);

        $pricingEngine = app(AiBrainPricingEngine::class);

        return response()->json([
            'data' => $conversations->getCollection()->map(static fn (AiConversation $c): array => [
                'id' => $c->id,
                'public_id' => $c->public_id,
                'short_ref' => $c->shortRef(),
                'visitor_name' => $c->visitor_name,
                'visitor_email' => $c->visitor_email,
                'visitor_company' => $c->visitor_company,
                'client_phone' => $c->clientPhone(),
                'customer_info_completed' => $c->hasCustomerInfo(),
                'is_authenticated_member' => $c->isAuthenticatedMember(),
                'user_id' => $c->user_id,
                'visitor_is_online' => $c->isVisitorCurrentlyOnline(),
                'visitor_last_seen_at' => $c->visitor_last_seen_at?->toIso8601String(),
                'project_type' => $c->project_type,
                'mode' => $c->mode,
                'locale' => $c->locale,
                'intake_stage' => $c->intake_stage,
                'intake_data' => $c->intake_data ?? [],
                'intake_progress' => $c->intakeProgress(),
                'pricing_estimate' => $pricingEngine->estimate(is_array($c->intake_data) ? $c->intake_data : []),
                'attachments' => $c->attachments->map(static fn (AiAttachment $a): array => $a->toPublicArray(includeAdminDownload: true))->values()->all(),
                'lead_score' => (int) $c->lead_score,
                'support_topic' => $c->support_topic,
                'budget_range' => $c->budget_range,
                'timeline' => $c->timeline,
                'status' => $c->status,
                'handoff_reason' => $c->handoff_reason,
                'contact_inquiry_id' => $c->contact_inquiry_id,
                'messages_count' => $c->messages_count ?? 0,
                'last_message_at' => $c->last_message_at?->toIso8601String(),
                'messages' => $c->messages->reverse()->values()->map(static fn (AiMessage $m): array => [
                    'id' => $m->id,
                    'sender_type' => $m->sender_type,
                    'sender_name' => $m->sender_name,
                    'body' => $m->body,
                    'tool_calls' => $m->tool_calls ?? [],
                    'feedback' => $m->feedback,
                    'created_at' => $m->created_at?->toIso8601String(),
                ])->all(),
            ])->values()->all(),
            'meta' => [
                'current_page' => $conversations->currentPage(),
                'last_page' => $conversations->lastPage(),
                'per_page' => $conversations->perPage(),
                'total' => $conversations->total(),
            ],
        ]);
    }

    public function replyConversation(
        Request $request,
        AiConversation $conversation,
        AuditLogger $audit,
        AiBrainSelfLearningService $learning,
        TelegramBotService $telegram,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:4000'],
        ]);

        $message = AiMessage::query()->create([
            'conversation_id' => $conversation->id,
            'sender_type' => AiMessage::SENDER_ADMIN,
            'sender_name' => $actor->name,
            'body' => trim((string) $validated['body']),
        ]);

        $conversation->forceFill([
            'status' => AiConversation::STATUS_HUMAN_HANDOFF,
            'last_message_at' => now(),
        ])->save();

        // Mirror Admin's web/app reply to Telegram so mobile/desktop Telegram stays in sync & replyable
        $telegramEcho = $telegram->forwardAdminWebReply($conversation, $actor->name, $message->body, 'Admin Support');
        if ($telegramEcho['ok'] && $telegramEcho['message_id'] !== null) {
            $message->forceFill(['telegram_message_id' => $telegramEcho['message_id']])->save();
        }

        // Notify signed-in client in real time when Admin replies
        app(NotificationCenterService::class)->onAdminRepliedToConversation($conversation, $message);

        // Automatically teach the AI Brain from verified Admin replies (PII-scrubbed & safety-checked)
        $learned = $learning->learnFromAdminReply($conversation, $message, $actor);

        $audit->record($actor, 'assistant.admin_replied', 'AiConversation', $conversation->public_id, null, [
            'message_id' => $message->id,
            'learned_entry_id' => $learned?->id,
            'telegram_synced' => $telegramEcho['ok'],
        ], $request);

        return response()->json([
            'message' => $learned !== null
                ? 'Reply sent to customer chat and distilled into AI Brain memory.'
                : 'Reply sent to customer chat.',
            'telegram_synced' => $telegramEcho['ok'],
            'reply' => [
                'id' => $message->id,
                'sender_type' => $message->sender_type,
                'sender_name' => $message->sender_name,
                'body' => $message->body,
                'tool_calls' => [],
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function updateConversationStatus(
        Request $request,
        AiConversation $conversation,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(AiConversation::STATUSES)],
        ]);

        $oldStatus = $conversation->status;
        $conversation->forceFill([
            'status' => (string) $validated['status'],
            'last_message_at' => now(),
        ])->save();

        $audit->record($actor, 'assistant.status_updated', 'AiConversation', $conversation->public_id, ['status' => $oldStatus], ['status' => $conversation->status], $request);

        return response()->json([
            'message' => 'Conversation status updated.',
            'status' => $conversation->status,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Self-Learning, Data Tuning & Secure Client Document Downloads
    |--------------------------------------------------------------------------
    */

    public function brainOverview(Request $request): JsonResponse
    {
        $status = trim((string) $request->query('status', ''));

        $entries = AiKnowledgeEntry::query()
            ->when($status !== '' && in_array($status, AiKnowledgeEntry::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('confidence_score')
            ->latest('updated_at')
            ->limit(100)
            ->get();

        $runs = AiLearningRun::query()->latest('id')->limit(15)->get();

        return response()->json([
            'stats' => [
                'approved_entries' => AiKnowledgeEntry::query()->where('status', AiKnowledgeEntry::STATUS_APPROVED)->count(),
                'pending_review' => AiKnowledgeEntry::query()->where('status', AiKnowledgeEntry::STATUS_PENDING)->count(),
                'quarantined_entries' => AiKnowledgeEntry::query()->where('status', AiKnowledgeEntry::STATUS_QUARANTINED)->count(),
                'helpful_votes' => AiMessage::query()->where('feedback', AiMessage::FEEDBACK_HELPFUL)->count(),
                'unhelpful_votes' => AiMessage::query()->where('feedback', AiMessage::FEEDBACK_UNHELPFUL)->count(),
                'documents_stored' => AiAttachment::query()->count(),
            ],
            'categories' => AiKnowledgeEntry::CATEGORIES,
            'entries' => $entries->map(static fn (AiKnowledgeEntry $e): array => $e->toAdminArray())->values()->all(),
            'runs' => $runs->map(static fn (AiLearningRun $r): array => $r->toAdminArray())->values()->all(),
        ]);
    }

    public function storeKnowledgeEntry(
        Request $request,
        AiPromptSafetyGuard $safety,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'category' => ['required', 'string', Rule::in(AiKnowledgeEntry::CATEGORIES)],
            'title' => ['required', 'string', 'min:3', 'max:180'],
            'content' => ['required', 'string', 'min:10', 'max:2500'],
            'trigger_keywords' => ['nullable', 'array', 'max:12'],
            'trigger_keywords.*' => ['string', 'max:60'],
            'confidence_score' => ['nullable', 'integer', 'min:10', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(AiKnowledgeEntry::STATUSES)],
        ]);

        $keywords = array_values(array_unique(array_filter(array_map(
            static fn (mixed $v): string => is_string($v) ? mb_strtolower(trim($v)) : '',
            is_array($validated['trigger_keywords'] ?? null) ? $validated['trigger_keywords'] : [],
        ))));

        $cleanContent = $safety->sanitizeUntrustedText((string) $validated['content'], 2500);
        $status = (string) ($validated['status'] ?? AiKnowledgeEntry::STATUS_APPROVED);

        $entry = AiKnowledgeEntry::query()->create([
            'category' => (string) $validated['category'],
            'title' => trim((string) $validated['title']),
            'trigger_keywords' => $keywords,
            'content' => $cleanContent,
            'source_type' => AiKnowledgeEntry::SOURCE_MANUAL,
            'confidence_score' => (int) ($validated['confidence_score'] ?? 95),
            'status' => $status,
            'risk_score' => 0,
            'approved_by' => $status === AiKnowledgeEntry::STATUS_APPROVED ? $actor->id : null,
            'approved_at' => $status === AiKnowledgeEntry::STATUS_APPROVED ? now() : null,
        ]);

        $audit->record($actor, 'automation.brain_entry_created', 'AiKnowledgeEntry', (string) $entry->id, null, [
            'category' => $entry->category,
            'title' => $entry->title,
            'status' => $entry->status,
        ], $request);

        return response()->json([
            'message' => 'AI Brain training entry saved.',
            'entry' => $entry->toAdminArray(),
        ], 201);
    }

    public function updateKnowledgeEntry(
        Request $request,
        AiKnowledgeEntry $entry,
        AiPromptSafetyGuard $safety,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'category' => ['sometimes', 'string', Rule::in(AiKnowledgeEntry::CATEGORIES)],
            'title' => ['sometimes', 'string', 'min:3', 'max:180'],
            'content' => ['sometimes', 'string', 'min:10', 'max:2500'],
            'trigger_keywords' => ['nullable', 'array', 'max:12'],
            'trigger_keywords.*' => ['string', 'max:60'],
            'confidence_score' => ['sometimes', 'integer', 'min:10', 'max:100'],
            'status' => ['sometimes', 'string', Rule::in(AiKnowledgeEntry::STATUSES)],
        ]);

        if (isset($validated['category'])) {
            $entry->category = (string) $validated['category'];
        }
        if (isset($validated['title'])) {
            $entry->title = trim((string) $validated['title']);
        }
        if (isset($validated['content'])) {
            $entry->content = $safety->sanitizeUntrustedText((string) $validated['content'], 2500);
        }
        if (array_key_exists('trigger_keywords', $validated)) {
            $entry->trigger_keywords = array_values(array_unique(array_filter(array_map(
                static fn (mixed $v): string => is_string($v) ? mb_strtolower(trim($v)) : '',
                is_array($validated['trigger_keywords']) ? $validated['trigger_keywords'] : [],
            ))));
        }
        if (isset($validated['confidence_score'])) {
            $entry->confidence_score = (int) $validated['confidence_score'];
        }
        if (isset($validated['status'])) {
            $entry->status = (string) $validated['status'];
            if ($entry->status === AiKnowledgeEntry::STATUS_APPROVED) {
                $entry->approved_by = $actor->id;
                $entry->approved_at = now();
            }
        }

        $entry->save();

        $audit->record($actor, 'automation.brain_entry_updated', 'AiKnowledgeEntry', (string) $entry->id, null, [
            'status' => $entry->status,
            'confidence_score' => $entry->confidence_score,
        ], $request);

        return response()->json([
            'message' => 'AI Brain knowledge entry updated.',
            'entry' => $entry->toAdminArray(),
        ]);
    }

    public function destroyKnowledgeEntry(
        Request $request,
        AiKnowledgeEntry $entry,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $id = (string) $entry->id;
        $title = $entry->title;
        $entry->delete();

        $audit->record($actor, 'automation.brain_entry_deleted', 'AiKnowledgeEntry', $id, ['title' => $title], null, $request);

        return response()->json([
            'message' => 'Knowledge entry removed from AI Brain.',
        ]);
    }

    public function trainBrain(
        Request $request,
        AiBrainSelfLearningService $learning,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $run = $learning->runSelfTrainingCycle('manual', $actor);

        $audit->record($actor, 'automation.brain_self_trained', 'AiLearningRun', (string) $run->id, null, [
            'conversations_scanned' => $run->conversations_scanned,
            'entries_created' => $run->entries_created,
            'quarantined_count' => $run->quarantined_count,
        ], $request);

        return response()->json([
            'message' => $run->summary ?? 'AI Brain self-training completed.',
            'run' => $run->toAdminArray(),
        ]);
    }

    /**
     * IDOR-safe, canonical-path-verified Admin download for private client documents.
     */
    public function downloadAttachment(AiAttachment $attachment): BinaryFileResponse
    {
        $disk = Storage::disk($attachment->stored_disk ?: 'local');
        $baseDir = realpath($disk->path('assistant-docs'));
        $rawTarget = $disk->path($attachment->stored_path);

        abort_if($baseDir === false || is_link($rawTarget), 404);
        $target = realpath($rawTarget);

        abort_if(
            $target === false
            || ! str_starts_with($target, $baseDir.DIRECTORY_SEPARATOR)
            || ! is_file($target),
            404,
        );

        $safeDownloadName = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($attachment->original_name)) ?: 'client-document.'.$attachment->extension;

        return response()->download($target, $safeDownloadName, [
            'Content-Type' => $attachment->detected_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
