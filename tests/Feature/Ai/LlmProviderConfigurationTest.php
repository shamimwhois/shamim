<?php

use App\Ai\Agents\ClientConciergeAgent;
use App\Models\AiConversation;
use App\Models\AuditLog;
use App\Models\LlmProvider;
use App\Models\User;
use App\Services\AutomationSettings;
use App\Services\EditorAiService;
use App\Services\PortfolioContentService;
use App\Support\ContentCache;
use Database\Seeders\LlmProviderSeeder;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\AnonymousAgent;

uses(RefreshDatabase::class);

test('LlmProviderSeeder seeds Google DeepMind Gemini as #1 default and OpenAI as #2 in zero-simulation state and caches safely under database store', function (): void {
    $this->seed(LlmProviderSeeder::class);

    $providers = LlmProvider::query()->ordered()->get();
    expect($providers)->toHaveCount(4);
    expect($providers[0]->slug)->toBe('google-gemini')
        ->and($providers[0]->name)->toBe('Google DeepMind Gemini')
        ->and($providers[0]->driver)->toBe('gemini')
        ->and($providers[0]->model)->toBe('gemini-2.5-flash')
        ->and($providers[0]->is_default)->toBeTrue()
        ->and($providers[0]->is_builtin)->toBeTrue()
        ->and($providers[0]->is_active)->toBeFalse();

    expect($providers[1]->slug)->toBe('openai')
        ->and($providers[1]->name)->toBe('OpenAI')
        ->and($providers[1]->driver)->toBe('openai')
        ->and($providers[1]->model)->toBe('gpt-4.1-mini')
        ->and($providers[1]->is_default)->toBeFalse()
        ->and($providers[1]->is_builtin)->toBeTrue()
        ->and($providers[1]->is_active)->toBeFalse();

    // Idempotent re-seeding preserves admin customizations
    $providers[0]->forceFill(['model' => 'gemini-2.5-pro'])->save();
    $this->seed(LlmProviderSeeder::class);
    expect(LlmProvider::query()->where('slug', 'google-gemini')->value('model'))->toBe('gemini-2.5-pro');

    // Pure-array ContentCache works safely under database cache store (`serializable_classes => false`)
    config()->set('cache.default', 'database');
    ContentCache::flush();

    $automation = app(AutomationSettings::class);
    $firstLoad = $automation->providers();
    $cachedLoad = $automation->providers();

    expect($firstLoad)->toHaveCount(4)
        ->and($cachedLoad)->toHaveCount(4)
        ->and($cachedLoad->first())->toBeInstanceOf(LlmProvider::class)
        ->and($cachedLoad->first()?->slug)->toBe('google-gemini');
});

test('Admin can create custom LLMs, encrypt secrets at rest, switch defaults across Gemini, OpenAI, and Custom endpoints, and enforce SSRF & header guards', function (): void {
    $this->seed(LlmProviderSeeder::class);
    $this->seed(PortfolioSeeder::class);

    $admin = User::factory()->admin()->create();
    $regularUser = User::factory()->create();

    // RBAC: non-admin cannot create or modify LLM providers
    $this->actingAs($regularUser)
        ->postJson('/api/v1/admin/automation/providers', [
            'name' => 'Unauthorized LLM',
            'driver' => 'openai-compatible',
            'model' => 'llama-3.3',
            'base_url' => 'https://api.example.com/v1',
        ])
        ->assertForbidden();

    // Security: block cloud metadata SSRF endpoint
    $this->actingAs($admin)
        ->postJson('/api/v1/admin/automation/providers', [
            'name' => 'SSRF Probe',
            'driver' => 'openai-compatible',
            'model' => 'test-model',
            'base_url' => 'http://169.254.169.254/latest/meta-data/',
            'requires_api_key' => false,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['base_url']);

    // Security: block forbidden HTTP header override
    $this->actingAs($admin)
        ->postJson('/api/v1/admin/automation/providers', [
            'name' => 'Bad Header LLM',
            'driver' => 'openai-compatible',
            'model' => 'test-model',
            'base_url' => 'https://llm.example.com/v1',
            'requires_api_key' => false,
            'extra_headers' => ['Host' => 'evil.internal'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['extra_headers']);

    // Zero-simulation: refuse activating custom LLM without required API key
    $this->actingAs($admin)
        ->postJson('/api/v1/admin/automation/providers', [
            'name' => 'OpenRouter Enterprise',
            'driver' => 'openrouter',
            'model' => 'google/gemini-2.5-pro',
            'base_url' => 'https://openrouter.ai/api/v1',
            'requires_api_key' => true,
            'is_active' => true,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['is_active']);

    // Create a fully customized OpenAI-compatible LLM with AES-256 encrypted API key & headers
    $secretKey = 'sk-custom-vllm-secret-value-998877';
    $created = $this->actingAs($admin)
        ->postJson('/api/v1/admin/automation/providers', [
            'name' => 'Private vLLM Cluster',
            'driver' => 'openai-compatible',
            'model' => 'qwen2.5-coder-32b-instruct',
            'recommended_models' => ['qwen2.5-coder-32b-instruct', 'deepseek-r1-distill-70b'],
            'base_url' => 'https://vllm.example.org/v1',
            'api_key' => $secretKey,
            'requires_api_key' => true,
            'temperature' => 0.25,
            'max_tokens' => 4096,
            'timeout_seconds' => 60,
            'extra_headers' => [
                'X-Tenant-Id' => 'shamim-prod',
                'HTTP-Referer' => 'https://shamimwhois.com',
            ],
            'notes' => 'Dedicated GPU cluster',
            'is_active' => true,
            'is_default' => false,
        ])
        ->assertCreated();

    $customId = (int) $created->json('provider.id');
    expect($created->json('provider.has_api_key'))->toBeTrue()
        ->and($created->json('provider.extra_header_keys'))->toBe(['X-Tenant-Id', 'HTTP-Referer'])
        ->and($created->getContent())->not->toContain($secretKey)
        ->and($created->getContent())->not->toContain('shamim-prod');

    // Verify ciphertext at rest in DB (not plaintext)
    $rawRow = DB::table('llm_providers')->where('id', $customId)->first();
    expect($rawRow)->not->toBeNull()
        ->and((string) $rawRow->api_key_encrypted)->not->toContain($secretKey)
        ->and((string) $rawRow->extra_headers_encrypted)->not->toContain('shamim-prod');

    // Switch default to OpenAI built-in first
    $openai = LlmProvider::query()->where('slug', 'openai')->firstOrFail();
    $this->actingAs($admin)
        ->putJson("/api/v1/admin/automation/providers/{$openai->id}", [
            'model' => 'gpt-4.1',
            'api_key' => 'sk-openai-live-test-key-12345',
            'is_active' => true,
            'is_default' => true,
        ])
        ->assertOk()
        ->assertJsonPath('config.ai_provider', 'openai')
        ->assertJsonPath('config.ai_provider_name', 'OpenAI')
        ->assertJsonPath('config.ai_model', 'gpt-4.1');

    // EditorAiService picks up active DB default LLM automatically even without .env keys
    config()->set('ai.providers.openai.key', null);
    config()->set('ai.providers.gemini.key', null);
    expect(app(EditorAiService::class)->isConfigured())->toBeTrue();

    // Switch default to Custom Private vLLM Cluster
    $this->actingAs($admin)
        ->postJson("/api/v1/admin/automation/providers/{$customId}/default")
        ->assertOk()
        ->assertJsonPath('config.ai_provider', 'openai-compatible')
        ->assertJsonPath('config.ai_provider_name', 'Private vLLM Cluster')
        ->assertJsonPath('config.ai_model', 'qwen2.5-coder-32b-instruct');

    // Verify runtime config wiring for custom LLM (isolated `custom_<slug>` key, custom headers, model default)
    $automation = app(AutomationSettings::class);
    $runtimeKey = $automation->applyRuntimeAiConfig();
    expect($runtimeKey)->toBe('custom_private-vllm-cluster')
        ->and(config("ai.providers.{$runtimeKey}.driver"))->toBe('openai-compatible')
        ->and(config("ai.providers.{$runtimeKey}.url"))->toBe('https://vllm.example.org/v1')
        ->and(config("ai.providers.{$runtimeKey}.key"))->toBe($secretKey)
        ->and(config("ai.providers.{$runtimeKey}.headers"))->toMatchArray(['X-Tenant-Id' => 'shamim-prod'])
        ->and(config("ai.providers.{$runtimeKey}.models.text.default"))->toBe('qwen2.5-coder-32b-instruct');

    // ClientConciergeAgent reads temperature & max_tokens dynamically from the active custom LLM
    $conversation = new AiConversation;
    $conversation->forceFill([
        'public_id' => '01JTESTCONVERSATION1234567',
        'session_token_hash' => hash('sha256', 'tok'),
        'status' => AiConversation::STATUS_AI_ACTIVE,
    ])->save();
    $agent = new ClientConciergeAgent($conversation, app(PortfolioContentService::class), $automation);
    expect($agent->temperature())->toBe(0.25)
        ->and($agent->maxTokens())->toBe(4096);
});

test('Admin can run live LLM connection tests and safely delete custom providers while built-in defaults stay protected', function (): void {
    $this->seed(LlmProviderSeeder::class);
    $admin = User::factory()->admin()->create();

    $gemini = LlmProvider::query()->where('slug', 'google-gemini')->firstOrFail();

    // Unconfigured Gemini fails connection test honestly (zero simulation)
    $this->actingAs($admin)
        ->postJson("/api/v1/admin/automation/providers/{$gemini->id}/test")
        ->assertUnprocessable()
        ->assertJsonPath('ok', false);

    // Save real-shaped encrypted Gemini key and test live connectivity
    $this->actingAs($admin)
        ->putJson("/api/v1/admin/automation/providers/{$gemini->id}", [
            'api_key' => 'AIzaSyLiveConnectivityProbeKey12345',
            'model' => 'gemini-2.5-flash',
            'is_active' => true,
        ])
        ->assertOk();

    AnonymousAgent::fake(['OK']);

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/automation/providers/{$gemini->id}/test")
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('provider', 'Google DeepMind Gemini')
        ->assertJsonPath('model', 'gemini-2.5-flash')
        ->assertJsonPath('reply', 'OK');

    expect(AuditLog::query()->where('action', 'automation.llm_tested')->exists())->toBeTrue();

    // Built-in defaults cannot be deleted
    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/automation/providers/{$gemini->id}")
        ->assertUnprocessable();

    // Custom provider cannot be deleted while active default, then deletes cleanly once switched
    $custom = $this->actingAs($admin)
        ->postJson('/api/v1/admin/automation/providers', [
            'name' => 'Temporary Local LM Studio',
            'driver' => 'openai-compatible',
            'model' => 'llama-3.2-3b',
            'base_url' => 'http://127.0.0.1:1234/v1',
            'requires_api_key' => false,
            'is_default' => true,
        ])
        ->assertCreated();

    $customId = (int) $custom->json('provider.id');

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/automation/providers/{$customId}")
        ->assertUnprocessable();

    $this->actingAs($admin)
        ->postJson("/api/v1/admin/automation/providers/{$gemini->id}/default")
        ->assertOk();

    $this->actingAs($admin)
        ->deleteJson("/api/v1/admin/automation/providers/{$customId}")
        ->assertOk();

    expect(LlmProvider::query()->whereKey($customId)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'automation.llm_deleted')->exists())->toBeTrue();
});
