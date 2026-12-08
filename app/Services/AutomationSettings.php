<?php

namespace App\Services;

use App\Models\LlmProvider;
use App\Support\ContentCache;
use Database\Seeders\LlmProviderSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Ai\AiManager;

/**
 * Zero-simulation encrypted configuration manager for the Laravel AI SDK
 * Multi-LLM Registry (Google DeepMind Gemini, OpenAI, Anthropic, Ollama & Custom LLMs),
 * Client Concierge, Two-Way Telegram Bot Handoff, and MCP Server.
 *
 * All sensitive credentials (LLM API keys, custom headers, Telegram bot token,
 * Telegram webhook secret) are stored AES-256 encrypted at rest and ship strictly
 * disabled until configured by an administrator.
 */
class AutomationSettings
{
    /** @var list<string> */
    public const array AI_PROVIDERS = LlmProvider::DRIVERS;

    public function __construct(
        private readonly SiteSettings $settings,
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Multi-LLM Provider Registry (Built-In Defaults + Custom LLMs)
    |--------------------------------------------------------------------------
    */

    /**
     * Load all built-in and custom LLM providers ordered with the default first.
     *
     * Caches pure attribute arrays (never Eloquent objects) to stay 100% safe
     * under Laravel 13 `serializable_classes => false`.
     *
     * @return Collection<int, LlmProvider>
     */
    public function providers(): Collection
    {
        if (! Schema::hasTable('llm_providers')) {
            return new Collection;
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = ContentCache::flexible('llm.providers', 300, 600, static function (): array {
            $models = LlmProvider::query()->ordered()->get();

            if ($models->isEmpty()) {
                (new LlmProviderSeeder)->run();
                $models = LlmProvider::query()->ordered()->get();
            }

            return $models
                ->map(static fn (LlmProvider $provider): array => $provider->getAttributes())
                ->values()
                ->all();
        });

        $hydrated = array_map(static function (array $attributes): LlmProvider {
            /** @var LlmProvider $model */
            $model = (new LlmProvider)->newFromBuilder($attributes);

            return $model;
        }, $rows);

        return new Collection($hydrated);
    }

    /**
     * Resolve the active default LLM provider (Google DeepMind Gemini #1 out of the box).
     */
    public function defaultProvider(): ?LlmProvider
    {
        $providers = $this->providers();

        return $providers->first(static fn (LlmProvider $p): bool => $p->is_default)
            ?? $providers->first();
    }

    /**
     * Resolve an active, fully configured DB LLM provider for the Post AI Editor
     * when `.env` AI keys are not explicitly set.
     */
    public function activeEditorProvider(): ?LlmProvider
    {
        $provider = $this->defaultProvider();
        if (! $provider instanceof LlmProvider) {
            return null;
        }

        if (! $this->aiEnabled() && ! $provider->is_active) {
            return null;
        }

        return $this->providerReadinessErrors($provider) === [] ? $provider : null;
    }

    /**
     * Sync legacy quick-config updates onto the matching built-in or default LlmProvider row.
     */
    public function syncProviderFromLegacyConfig(
        ?string $driver = null,
        ?string $model = null,
        bool $hasModelKey = false,
        ?string $baseUrl = null,
        bool $hasBaseUrlKey = false,
        ?string $apiKey = null,
        bool $clearApiKey = false,
        ?bool $aiEnabled = null,
    ): ?LlmProvider {
        if (! Schema::hasTable('llm_providers')) {
            return null;
        }

        $providers = $this->providers();
        $target = $this->defaultProvider();

        if ($driver !== null && in_array($driver, LlmProvider::DRIVERS, true)) {
            $matched = $providers->first(static fn (LlmProvider $p): bool => $p->driver === $driver && $p->is_default)
                ?? $providers->first(static fn (LlmProvider $p): bool => $p->driver === $driver && $p->is_builtin)
                ?? $providers->first(static fn (LlmProvider $p): bool => $p->driver === $driver);

            if ($matched instanceof LlmProvider) {
                $target = $matched;
            } else {
                $target = LlmProvider::query()->create([
                    'slug' => LlmProvider::generateUniqueSlug($driver),
                    'name' => Str::headline($driver),
                    'driver' => $driver,
                    'model' => $model ?: 'default',
                    'recommended_models' => [],
                    'base_url' => $baseUrl,
                    'requires_api_key' => $driver !== 'ollama',
                    'temperature' => 0.40,
                    'max_tokens' => 2048,
                    'timeout_seconds' => 45,
                    'is_builtin' => false,
                    'is_active' => false,
                    'is_default' => false,
                    'sort_order' => ((int) LlmProvider::query()->max('sort_order')) + 1,
                ]);
            }
        }

        if (! $target instanceof LlmProvider) {
            return null;
        }

        $modelRow = LlmProvider::query()->find($target->id);
        if (! $modelRow instanceof LlmProvider) {
            return null;
        }

        if ($hasModelKey && $model !== null && trim($model) !== '') {
            $modelRow->model = trim($model);
        }
        if ($hasBaseUrlKey) {
            $modelRow->base_url = $baseUrl !== null && trim($baseUrl) !== '' ? trim($baseUrl) : null;
        }
        if ($clearApiKey) {
            $modelRow->api_key_encrypted = null;
        } elseif ($apiKey !== null && trim($apiKey) !== '') {
            $modelRow->api_key_encrypted = trim($apiKey);
        }

        if ($driver !== null && ! $modelRow->is_default) {
            LlmProvider::query()->whereKeyNot($modelRow->id)->update(['is_default' => false]);
            $modelRow->is_default = true;
        }

        if ($aiEnabled !== null && $aiEnabled && $modelRow->isConfigured()) {
            $modelRow->is_active = true;
        }

        $modelRow->save();
        ContentCache::flush();

        return $modelRow->fresh();
    }

    public function aiEnabled(): bool
    {
        return $this->settings->get('automation.ai.enabled') === '1';
    }

    public function aiProvider(): string
    {
        $default = $this->defaultProvider();
        if ($default instanceof LlmProvider) {
            return $default->driver;
        }

        $provider = (string) ($this->settings->get('automation.ai.provider') ?? config('ai.default', 'gemini'));

        return in_array($provider, self::AI_PROVIDERS, true) ? $provider : 'gemini';
    }

    public function aiProviderName(): string
    {
        $default = $this->defaultProvider();

        return $default instanceof LlmProvider ? $default->name : Str::headline($this->aiProvider());
    }

    public function aiModel(): ?string
    {
        $default = $this->defaultProvider();
        if ($default instanceof LlmProvider && trim($default->model) !== '') {
            return trim($default->model);
        }

        $model = $this->settings->get('automation.ai.model');

        return $model !== null && trim($model) !== '' ? trim($model) : null;
    }

    public function aiApiKey(?LlmProvider $provider = null): ?string
    {
        $target = $provider ?? $this->defaultProvider();
        if ($target instanceof LlmProvider) {
            $resolved = $target->resolvedApiKey();
            if ($resolved !== null) {
                return $resolved;
            }

            if ($target->is_default) {
                $legacy = $this->settings->get('automation.ai.api_key');
                $legacyProvider = $this->settings->get('automation.ai.provider');
                if (
                    $legacy !== null
                    && trim($legacy) !== ''
                    && ($legacyProvider === null || $legacyProvider === $target->driver)
                ) {
                    return trim($legacy);
                }
            }

            return null;
        }

        $stored = $this->settings->get('automation.ai.api_key');
        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        $envKey = config('ai.providers.'.$this->aiProvider().'.key');

        return is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
    }

    public function aiBaseUrl(?LlmProvider $provider = null): ?string
    {
        $target = $provider ?? $this->defaultProvider();
        if ($target instanceof LlmProvider) {
            return $target->resolvedBaseUrl();
        }

        $stored = $this->settings->get('automation.ai.base_url');
        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        $envUrl = config('ai.providers.'.$this->aiProvider().'.url');

        return is_string($envUrl) && trim($envUrl) !== '' ? trim($envUrl) : null;
    }

    public function aiTemperature(?LlmProvider $provider = null): float
    {
        $target = $provider ?? $this->defaultProvider();

        return $target instanceof LlmProvider && $target->temperature !== null
            ? (float) $target->temperature
            : 0.4;
    }

    public function aiMaxTokens(?LlmProvider $provider = null): int
    {
        $target = $provider ?? $this->defaultProvider();

        return $target instanceof LlmProvider && $target->max_tokens !== null
            ? (int) $target->max_tokens
            : 2048;
    }

    public function aiTimeoutSeconds(?LlmProvider $provider = null): int
    {
        $target = $provider ?? $this->defaultProvider();
        if ($target instanceof LlmProvider && $target->timeout_seconds > 0) {
            return $target->timeout_seconds;
        }

        return (int) config('ai.editor.timeout', 45);
    }

    public function aiPlaybook(): string
    {
        return (string) ($this->settings->get('automation.ai.playbook')
            ?? 'Help prospective clients, founders, and hiring managers evaluate architectural fit, explore case studies and marketplace packages, scope project requirements cleanly, and offer explicit Telegram escalation whenever live human negotiation or custom NDA pricing is requested.');
    }

    /**
     * @return list<string>
     */
    public function providerReadinessErrors(LlmProvider $provider): array
    {
        $errors = [];

        if (trim($provider->model) === '') {
            $errors[] = 'Model ID is required.';
        }

        if (in_array($provider->driver, ['ollama', 'openai-compatible'], true) && ! filled($provider->resolvedBaseUrl())) {
            $errors[] = "Provider Base URL is required for {$provider->driver}.";
        }

        if ($provider->requires_api_key && ! filled($this->aiApiKey($provider))) {
            $errors[] = "Encrypted API Key is required for {$provider->name}.";
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    public function aiReadinessErrors(): array
    {
        $default = $this->defaultProvider();
        if ($default instanceof LlmProvider) {
            return $this->providerReadinessErrors($default);
        }

        $provider = $this->aiProvider();
        $errors = [];

        if ($provider === 'ollama' || $provider === 'openai-compatible') {
            if (! filled($this->aiBaseUrl())) {
                $errors[] = 'Provider Base URL is required for '.$provider.'.';
            }
        }

        if ($provider !== 'ollama' && ! filled($this->aiApiKey())) {
            $errors[] = 'Encrypted API Key is required for '.$provider.'.';
        }

        return $errors;
    }

    public function isAiReady(): bool
    {
        return $this->aiEnabled() && $this->aiReadinessErrors() === [];
    }

    /**
     * Compute the Laravel AI SDK provider key for a given LLM profile.
     * Built-in profiles map cleanly to their native driver name; custom profiles
     * receive a dedicated `custom_<slug>` key so multiple custom endpoints never collide.
     */
    public function runtimeProviderKey(?LlmProvider $provider = null): string
    {
        $target = $provider ?? $this->defaultProvider();
        if (! $target instanceof LlmProvider) {
            return $this->aiProvider();
        }

        return $target->is_builtin ? $target->driver : 'custom_'.$target->slug;
    }

    /**
     * Apply stored AES-256 credentials, custom base URL, headers, and model defaults
     * into runtime `config('ai.*')`, forgetting any cached AiManager instance so
     * live switches take effect immediately.
     *
     * @return string The Laravel AI SDK provider key activated for this call.
     */
    public function applyRuntimeAiConfig(?LlmProvider $override = null): string
    {
        $target = $override ?? $this->defaultProvider();

        if (! $target instanceof LlmProvider) {
            $provider = $this->aiProvider();

            if (filled($this->aiApiKey())) {
                config()->set("ai.providers.{$provider}.key", $this->aiApiKey());
            }

            if (filled($this->aiBaseUrl())) {
                config()->set("ai.providers.{$provider}.url", $this->aiBaseUrl());
            }

            config()->set('ai.default', $provider);

            if (app()->bound(AiManager::class)) {
                app(AiManager::class)->forgetInstance($provider);
            }

            return $provider;
        }

        $runtimeKey = $this->runtimeProviderKey($target);
        $baseTemplate = config("ai.providers.{$target->driver}");
        $runtimeConfig = is_array($baseTemplate) ? $baseTemplate : [];
        $runtimeConfig['driver'] = $target->driver;

        $apiKey = $this->aiApiKey($target);
        if ($apiKey !== null) {
            $runtimeConfig['key'] = $apiKey;
        } elseif (! $target->requires_api_key) {
            $runtimeConfig['key'] = '';
        }

        $baseUrl = $target->resolvedBaseUrl();
        if ($baseUrl !== null) {
            $runtimeConfig['url'] = $baseUrl;
        }

        $extraHeaders = is_array($target->extra_headers_encrypted) ? $target->extra_headers_encrypted : [];
        if ($extraHeaders !== []) {
            $runtimeConfig['headers'] = array_merge(
                is_array($runtimeConfig['headers'] ?? null) ? $runtimeConfig['headers'] : [],
                $extraHeaders,
            );
        }

        if (trim($target->model) !== '') {
            $modelId = trim($target->model);
            $runtimeConfig['models'] = array_replace_recursive(
                is_array($runtimeConfig['models'] ?? null) ? $runtimeConfig['models'] : [],
                [
                    'text' => [
                        'default' => $modelId,
                        'cheapest' => $modelId,
                        'smartest' => $modelId,
                    ],
                ],
            );
        }

        config()->set("ai.providers.{$runtimeKey}", $runtimeConfig);
        config()->set('ai.default', $runtimeKey);

        if (app()->bound(AiManager::class)) {
            app(AiManager::class)->forgetInstance($runtimeKey);
        }

        return $runtimeKey;
    }

    /*
    |--------------------------------------------------------------------------
    | Telegram Two-Way Bot Configuration
    |--------------------------------------------------------------------------
    */

    public function telegramEnabled(): bool
    {
        return $this->settings->get('automation.telegram.enabled') === '1';
    }

    public function telegramBotToken(): ?string
    {
        $stored = $this->settings->get('automation.telegram.bot_token');

        return $stored !== null && trim($stored) !== '' ? trim($stored) : null;
    }

    public function telegramBotUsername(): ?string
    {
        $stored = $this->settings->get('automation.telegram.bot_username');

        return $stored !== null && trim($stored) !== '' ? ltrim(trim($stored), '@') : null;
    }

    public function telegramAdminChatId(): ?string
    {
        $stored = $this->settings->get('automation.telegram.admin_chat_id');

        return $stored !== null && trim($stored) !== '' ? trim($stored) : null;
    }

    public function telegramWebhookSecret(): string
    {
        $stored = $this->settings->get('automation.telegram.webhook_secret');

        if ($stored !== null && strlen($stored) >= 24) {
            return $stored;
        }

        $generated = Str::random(48);
        $this->settings->set('automation.telegram.webhook_secret', $generated, 'automation', null, true);

        return $generated;
    }

    public function telegramWebhookUrl(): string
    {
        return route('webhooks.telegram');
    }

    public function telegramMiniAppUrl(): string
    {
        return url('/tg-admin');
    }

    public function telegramUsesHttps(): bool
    {
        return str_starts_with(strtolower($this->telegramWebhookUrl()), 'https://');
    }

    public function telegramTransportMode(): string
    {
        return $this->telegramUsesHttps() ? 'webhook' : 'polling';
    }

    public function telegramLastUpdateId(): int
    {
        $raw = $this->settings->get('automation.telegram.last_update_id');

        return is_numeric($raw) ? max(0, (int) $raw) : 0;
    }

    public function setTelegramLastUpdateId(int $updateId): void
    {
        if ($updateId <= $this->telegramLastUpdateId()) {
            return;
        }

        $this->settings->set('automation.telegram.last_update_id', (string) $updateId, 'automation');
    }

    public function telegramActiveConversationId(): ?int
    {
        $raw = $this->settings->get('automation.telegram.active_conversation_id');

        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    public function setTelegramActiveConversation(int $conversationId): void
    {
        if ($conversationId <= 0 || $this->telegramActiveConversationId() === $conversationId) {
            return;
        }

        $this->settings->set('automation.telegram.active_conversation_id', (string) $conversationId, 'automation');
    }

    public function clearTelegramActiveConversation(?int $onlyIfConversationId = null): void
    {
        $current = $this->telegramActiveConversationId();
        if ($current === null) {
            return;
        }

        if ($onlyIfConversationId !== null && $current !== $onlyIfConversationId) {
            return;
        }

        $this->settings->set('automation.telegram.active_conversation_id', null, 'automation');
    }

    /**
     * @return list<string>
     */
    public function telegramReadinessErrors(): array
    {
        $errors = [];

        if (! filled($this->telegramBotToken())) {
            $errors[] = 'Encrypted Telegram Bot Token is required.';
        }

        if (! filled($this->telegramAdminChatId())) {
            $errors[] = 'Owner Admin Chat ID is required so escalations and replies bind strictly to your Telegram account.';
        }

        return $errors;
    }

    public function isTelegramReady(): bool
    {
        return $this->telegramEnabled() && $this->telegramReadinessErrors() === [];
    }

    /*
    |--------------------------------------------------------------------------
    | MCP Server Configuration
    |--------------------------------------------------------------------------
    */

    public function mcpPublicEnabled(): bool
    {
        $raw = $this->settings->get('automation.mcp.public_enabled');

        return $raw === null ? true : $raw === '1';
    }

    /**
     * Admin-safe payload masking all secrets while returning full LLM registry
     * and readiness telemetry.
     *
     * @return array<string, mixed>
     */
    public function adminPayload(): array
    {
        $default = $this->defaultProvider();

        return [
            'ai_enabled' => $this->aiEnabled(),
            'ai_provider' => $this->aiProvider(),
            'ai_provider_name' => $this->aiProviderName(),
            'ai_default_provider_id' => $default?->id,
            'ai_model' => $this->aiModel(),
            'ai_base_url' => $this->aiBaseUrl(),
            'ai_has_api_key' => filled($this->aiApiKey()),
            'ai_playbook' => $this->aiPlaybook(),
            'ai_ready' => $this->isAiReady(),
            'ai_readiness_errors' => $this->aiReadinessErrors(),
            'ai_providers' => self::AI_PROVIDERS,
            'ai_drivers' => LlmProvider::DRIVERS,
            'llm_providers' => $this->providers()
                ->map(fn (LlmProvider $provider): array => array_merge($provider->toAdminArray(), [
                    'has_api_key' => filled($this->aiApiKey($provider)),
                    'is_configured' => $this->providerReadinessErrors($provider) === [],
                    'readiness_errors' => $this->providerReadinessErrors($provider),
                ]))
                ->values()
                ->all(),
            'telegram_enabled' => $this->telegramEnabled(),
            'telegram_has_bot_token' => filled($this->telegramBotToken()),
            'telegram_bot_username' => $this->telegramBotUsername(),
            'telegram_admin_chat_id' => $this->telegramAdminChatId(),
            'telegram_ready' => $this->isTelegramReady(),
            'telegram_readiness_errors' => $this->telegramReadinessErrors(),
            'telegram_webhook_url' => $this->telegramWebhookUrl(),
            'telegram_mini_app_url' => $this->telegramMiniAppUrl(),
            'telegram_transport_mode' => $this->telegramTransportMode(),
            'telegram_https_ready' => $this->telegramUsesHttps(),
            'mcp_public_enabled' => $this->mcpPublicEnabled(),
            'mcp_endpoint_url' => url('/api/v1/mcp'),
        ];
    }

    /**
     * Public non-sensitive capability advertisement for the frontend AI widget.
     *
     * @return array{ai_ready: bool, ai_provider: string, ai_provider_name: string, telegram_ready: bool, telegram_bot_username: string|null, mcp_public_enabled: bool}
     */
    public function publicCapabilities(): array
    {
        return [
            'ai_ready' => $this->isAiReady(),
            'ai_provider' => $this->aiProvider(),
            'ai_provider_name' => $this->aiProviderName(),
            'telegram_ready' => $this->isTelegramReady(),
            'telegram_bot_username' => $this->isTelegramReady() ? $this->telegramBotUsername() : null,
            'mcp_public_enabled' => $this->mcpPublicEnabled(),
        ];
    }
}
