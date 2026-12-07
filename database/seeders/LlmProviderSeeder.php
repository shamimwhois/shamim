<?php

namespace Database\Seeders;

use App\Models\LlmProvider;
use Illuminate\Database\Seeder;

class LlmProviderSeeder extends Seeder
{
    /**
     * Seed default built-in LLM profiles in strict zero-simulation state (`is_active = false`,
     * empty encrypted API keys) with Google DeepMind Gemini as #1 default and OpenAI as #2.
     *
     * Strictly idempotent so admin keys, custom models, and custom LLM profiles are never overwritten.
     */
    public function run(): void
    {
        $hasDefault = LlmProvider::query()->where('is_default', true)->exists();

        $defaults = [
            [
                'slug' => 'google-gemini',
                'name' => 'Google DeepMind Gemini',
                'driver' => 'gemini',
                'model' => 'gemini-2.5-flash',
                'recommended_models' => [
                    'gemini-2.5-flash',
                    'gemini-2.5-pro',
                    'gemini-2.0-flash',
                ],
                'base_url' => 'https://generativelanguage.googleapis.com/v1beta/',
                'requires_api_key' => true,
                'temperature' => 0.40,
                'max_tokens' => 2048,
                'timeout_seconds' => 45,
                'notes' => 'Primary default LLM powered by Google DeepMind Gemini API (AI Studio / Vertex compatible).',
                'is_builtin' => true,
                'is_active' => false,
                'is_default' => ! $hasDefault,
                'sort_order' => 1,
            ],
            [
                'slug' => 'openai',
                'name' => 'OpenAI',
                'driver' => 'openai',
                'model' => 'gpt-4.1-mini',
                'recommended_models' => [
                    'gpt-4.1-mini',
                    'gpt-4.1',
                    'gpt-4o',
                    'o4-mini',
                ],
                'base_url' => 'https://api.openai.com/v1',
                'requires_api_key' => true,
                'temperature' => 0.40,
                'max_tokens' => 2048,
                'timeout_seconds' => 45,
                'notes' => 'Secondary default LLM supporting OpenAI GPT-4.1, GPT-4o, and o-series reasoning models.',
                'is_builtin' => true,
                'is_active' => false,
                'is_default' => false,
                'sort_order' => 2,
            ],
            [
                'slug' => 'anthropic-claude',
                'name' => 'Anthropic Claude',
                'driver' => 'anthropic',
                'model' => 'claude-sonnet-4-20250514',
                'recommended_models' => [
                    'claude-sonnet-4-20250514',
                    'claude-3-7-sonnet-latest',
                    'claude-3-5-haiku-latest',
                ],
                'base_url' => 'https://api.anthropic.com/v1',
                'requires_api_key' => true,
                'temperature' => 0.40,
                'max_tokens' => 2048,
                'timeout_seconds' => 45,
                'notes' => 'Anthropic Messages API for Claude Sonnet and Haiku models.',
                'is_builtin' => true,
                'is_active' => false,
                'is_default' => false,
                'sort_order' => 3,
            ],
            [
                'slug' => 'ollama-local',
                'name' => 'Ollama (Local / Private)',
                'driver' => 'ollama',
                'model' => 'llama3.2',
                'recommended_models' => [
                    'llama3.2',
                    'qwen2.5-coder:14b',
                    'deepseek-r1:14b',
                ],
                'base_url' => 'http://127.0.0.1:11434',
                'requires_api_key' => false,
                'temperature' => 0.35,
                'max_tokens' => 2048,
                'timeout_seconds' => 60,
                'notes' => 'Self-hosted private LLM server via Ollama (no external API key required).',
                'is_builtin' => true,
                'is_active' => false,
                'is_default' => false,
                'sort_order' => 4,
            ],
        ];

        foreach ($defaults as $provider) {
            LlmProvider::query()->firstOrCreate(
                ['slug' => $provider['slug']],
                $provider,
            );
        }
    }
}
