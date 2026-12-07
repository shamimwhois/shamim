<?php

namespace App\Models;

use App\Support\ContentCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Dynamic built-in & custom LLM provider configuration (AES-256 encrypted secrets).
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $driver
 * @property string $model
 * @property list<string>|null $recommended_models
 * @property string|null $base_url
 * @property string|null $api_key_encrypted
 * @property bool $requires_api_key
 * @property float|null $temperature
 * @property int|null $max_tokens
 * @property int $timeout_seconds
 * @property array<string, string>|null $extra_headers_encrypted
 * @property string|null $notes
 * @property bool $is_builtin
 * @property bool $is_active
 * @property bool $is_default
 * @property int $sort_order
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'slug',
    'name',
    'driver',
    'model',
    'recommended_models',
    'base_url',
    'api_key_encrypted',
    'requires_api_key',
    'temperature',
    'max_tokens',
    'timeout_seconds',
    'extra_headers_encrypted',
    'notes',
    'is_builtin',
    'is_active',
    'is_default',
    'sort_order',
])]
#[Hidden([
    'api_key_encrypted',
    'extra_headers_encrypted',
])]
class LlmProvider extends Model
{
    /** @var list<string> */
    public const array DRIVERS = [
        'gemini',
        'openai',
        'anthropic',
        'openai-compatible',
        'groq',
        'deepseek',
        'mistral',
        'openrouter',
        'xai',
        'ollama',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => ContentCache::flush());
        static::deleted(fn () => ContentCache::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'recommended_models' => 'array',
            'api_key_encrypted' => 'encrypted',
            'extra_headers_encrypted' => 'encrypted:array',
            'requires_api_key' => 'boolean',
            'temperature' => 'float',
            'max_tokens' => 'integer',
            'timeout_seconds' => 'integer',
            'is_builtin' => 'boolean',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_default')->orderBy('sort_order')->orderBy('id');
    }

    public static function generateUniqueSlug(string $seed, ?int $ignoreId = null): string
    {
        $base = Str::slug($seed);
        $base = $base !== '' ? substr($base, 0, 68) : 'custom-llm';
        $slug = $base;
        $counter = 2;

        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = substr($base, 0, 62).'-'.$counter;
            $counter++;
        }

        return $slug;
    }

    public function resolvedApiKey(): ?string
    {
        $stored = $this->api_key_encrypted;
        if (is_string($stored) && trim($stored) !== '') {
            return trim($stored);
        }

        if (! $this->is_builtin) {
            return null;
        }

        $envKey = config("ai.providers.{$this->driver}.key");

        return is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
    }

    public function resolvedBaseUrl(): ?string
    {
        if (is_string($this->base_url) && trim($this->base_url) !== '') {
            return trim($this->base_url);
        }

        if (! $this->is_builtin) {
            return null;
        }

        $envUrl = config("ai.providers.{$this->driver}.url");

        return is_string($envUrl) && trim($envUrl) !== '' ? trim($envUrl) : null;
    }

    /**
     * @return list<string>
     */
    public function readinessErrors(): array
    {
        $errors = [];

        if (trim($this->model) === '') {
            $errors[] = 'Model ID is required.';
        }

        if (in_array($this->driver, ['ollama', 'openai-compatible'], true) && ! filled($this->resolvedBaseUrl())) {
            $errors[] = "Base URL is required for the {$this->driver} driver.";
        }

        if ($this->requires_api_key && ! filled($this->resolvedApiKey())) {
            $errors[] = "Encrypted API Key is required for {$this->name}.";
        }

        return $errors;
    }

    public function isConfigured(): bool
    {
        return $this->readinessErrors() === [];
    }

    /**
     * Admin-safe JSON shape (secrets masked via boolean flags only).
     *
     * @return array<string, mixed>
     */
    public function toAdminArray(): array
    {
        $headers = is_array($this->extra_headers_encrypted) ? $this->extra_headers_encrypted : [];

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'driver' => $this->driver,
            'model' => $this->model,
            'recommended_models' => is_array($this->recommended_models) ? $this->recommended_models : [],
            'base_url' => $this->resolvedBaseUrl(),
            'has_api_key' => filled($this->resolvedApiKey()),
            'requires_api_key' => $this->requires_api_key,
            'temperature' => $this->temperature ?? 0.4,
            'max_tokens' => $this->max_tokens ?? 2048,
            'timeout_seconds' => $this->timeout_seconds,
            'extra_header_keys' => array_keys($headers),
            'notes' => $this->notes,
            'is_builtin' => $this->is_builtin,
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
            'is_configured' => $this->isConfigured(),
            'readiness_errors' => $this->readinessErrors(),
            'sort_order' => $this->sort_order,
        ];
    }
}
