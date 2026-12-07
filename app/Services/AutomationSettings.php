<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Zero-simulation encrypted configuration manager for the Laravel AI SDK
 * Client Concierge, Two-Way Telegram Bot Handoff, and MCP Server.
 *
 * All sensitive credentials (LLM API key, Telegram bot token, Telegram webhook
 * secret) are stored AES-256 encrypted in `site_settings` and ship strictly
 * disabled (`is_enabled = false`) until configured by an administrator.
 */
class AutomationSettings
{
    /** @var list<string> */
    public const array AI_PROVIDERS = [
        'openai',
        'anthropic',
        'gemini',
        'groq',
        'deepseek',
        'mistral',
        'openrouter',
        'ollama',
        'openai-compatible',
    ];

    public function __construct(
        private readonly SiteSettings $settings,
    ) {}

    public function aiEnabled(): bool
    {
        return $this->settings->get('automation.ai.enabled') === '1';
    }

    public function aiProvider(): string
    {
        $provider = (string) ($this->settings->get('automation.ai.provider') ?? config('ai.default', 'openai'));

        return in_array($provider, self::AI_PROVIDERS, true) ? $provider : 'openai';
    }

    public function aiModel(): ?string
    {
        $model = $this->settings->get('automation.ai.model');

        return $model !== null && trim($model) !== '' ? trim($model) : null;
    }

    public function aiApiKey(): ?string
    {
        $stored = $this->settings->get('automation.ai.api_key');
        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        $envKey = config('ai.providers.'.$this->aiProvider().'.key');

        return is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
    }

    public function aiBaseUrl(): ?string
    {
        $stored = $this->settings->get('automation.ai.base_url');
        if ($stored !== null && trim($stored) !== '') {
            return trim($stored);
        }

        $envUrl = config('ai.providers.'.$this->aiProvider().'.url');

        return is_string($envUrl) && trim($envUrl) !== '' ? trim($envUrl) : null;
    }

    public function aiPlaybook(): string
    {
        return (string) ($this->settings->get('automation.ai.playbook')
            ?? 'Help prospective clients, founders, and hiring managers evaluate architectural fit, explore case studies and marketplace packages, scope project requirements cleanly, and offer explicit Telegram escalation whenever live human negotiation or custom NDA pricing is requested.');
    }

    /**
     * @return list<string>
     */
    public function aiReadinessErrors(): array
    {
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
     * Apply stored AES-256 credentials into runtime `config('ai.*')` for the active request.
     */
    public function applyRuntimeAiConfig(): void
    {
        $provider = $this->aiProvider();

        if (filled($this->aiApiKey())) {
            config()->set("ai.providers.{$provider}.key", $this->aiApiKey());
        }

        if (filled($this->aiBaseUrl())) {
            config()->set("ai.providers.{$provider}.url", $this->aiBaseUrl());
        }

        config()->set('ai.default', $provider);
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
     * Admin-safe payload masking all secrets while returning full readiness telemetry.
     *
     * @return array<string, mixed>
     */
    public function adminPayload(): array
    {
        return [
            'ai_enabled' => $this->aiEnabled(),
            'ai_provider' => $this->aiProvider(),
            'ai_model' => $this->aiModel(),
            'ai_base_url' => $this->aiBaseUrl(),
            'ai_has_api_key' => filled($this->aiApiKey()),
            'ai_playbook' => $this->aiPlaybook(),
            'ai_ready' => $this->isAiReady(),
            'ai_readiness_errors' => $this->aiReadinessErrors(),
            'ai_providers' => self::AI_PROVIDERS,
            'telegram_enabled' => $this->telegramEnabled(),
            'telegram_has_bot_token' => filled($this->telegramBotToken()),
            'telegram_bot_username' => $this->telegramBotUsername(),
            'telegram_admin_chat_id' => $this->telegramAdminChatId(),
            'telegram_ready' => $this->isTelegramReady(),
            'telegram_readiness_errors' => $this->telegramReadinessErrors(),
            'telegram_webhook_url' => $this->telegramWebhookUrl(),
            'mcp_public_enabled' => $this->mcpPublicEnabled(),
            'mcp_endpoint_url' => url('/api/v1/mcp'),
        ];
    }

    /**
     * Public non-sensitive capability advertisement for the frontend AI widget.
     *
     * @return array{ai_ready: bool, ai_provider: string, telegram_ready: bool, telegram_bot_username: string|null, mcp_public_enabled: bool}
     */
    public function publicCapabilities(): array
    {
        return [
            'ai_ready' => $this->isAiReady(),
            'ai_provider' => $this->aiProvider(),
            'telegram_ready' => $this->isTelegramReady(),
            'telegram_bot_username' => $this->isTelegramReady() ? $this->telegramBotUsername() : null,
            'mcp_public_enabled' => $this->mcpPublicEnabled(),
        ];
    }
}
