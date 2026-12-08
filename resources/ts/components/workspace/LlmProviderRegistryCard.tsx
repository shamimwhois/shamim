import React, { useState } from 'react';
import {
  AlertTriangle,
  CheckCircle2,
  Cpu,
  KeyRound,
  Lock,
  Plus,
  Settings2,
  Sparkles,
  Star,
  Trash2,
  Zap,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { Badge, Button, ConfirmDialog, Modal } from '@/design-system';
import { LlmDriverIcon } from '@/components/icon/Icons';
import type { AutomationConfigPayload, LlmProviderRecord } from '@/types/api';

interface CustomLlmTemplate {
  label: string;
  name: string;
  driver: string;
  model: string;
  recommended: string[];
  baseUrl: string;
  requiresKey: boolean;
  notes: string;
}

const CUSTOM_TEMPLATES: CustomLlmTemplate[] = [
  {
    label: 'OpenAI-Compatible (vLLM / LM Studio / LiteLLM)',
    name: 'Custom OpenAI-Compatible Endpoint',
    driver: 'openai-compatible',
    model: 'qwen2.5-coder-32b-instruct',
    recommended: ['qwen2.5-coder-32b-instruct', 'llama-3.3-70b-instruct', 'deepseek-r1'],
    baseUrl: 'http://127.0.0.1:8000/v1',
    requiresKey: false,
    notes: 'Self-hosted or third-party OpenAI Chat Completions compatible gateway.',
  },
  {
    label: 'River AI (OpenAI-Compatible)',
    name: 'River AI',
    driver: 'openai-compatible',
    model: 'deepseek-ai/DeepSeek-V4.1-Flash',
    recommended: [
      'deepseek-ai/DeepSeek-V4.1-Flash',
      'moonshotai/Kimi-K3.1-Pro',
      'moonshotai/Kimi-K3',
      'GLM-5.3',
      'zai-org/GLM-5.3-Flash',
      'nvidia/NVIDIA-Nemotron-3.5-Super-VL-120B-A12B-NVFP4',
      'deepseek-ai/DeepSeek-V4.1-Flash-1017',
      'Qwen/Qwen3.8-27B-FP8',
      'Qwen/Qwen3.5-9B',
    ],
    baseUrl: 'https://api.river.ai/v1',
    requiresKey: true,
    notes: 'River AI OpenAI-compatible multi-model inference endpoint (DeepSeek, Kimi, GLM, Nemotron, Qwen).',
  },
  {
    label: 'OpenRouter',
    name: 'OpenRouter Multi-Model',
    driver: 'openrouter',
    model: 'google/gemini-2.5-flash',
    recommended: ['google/gemini-2.5-flash', 'openai/gpt-4.1-mini', 'anthropic/claude-sonnet-4'],
    baseUrl: 'https://openrouter.ai/api/v1',
    requiresKey: true,
    notes: 'Unified OpenRouter gateway with automatic model routing.',
  },
  {
    label: 'Groq Cloud',
    name: 'Groq LPU Inference',
    driver: 'groq',
    model: 'llama-3.3-70b-versatile',
    recommended: ['llama-3.3-70b-versatile', 'llama-3.1-8b-instant', 'deepseek-r1-distill-llama-70b'],
    baseUrl: 'https://api.groq.com/openai/v1',
    requiresKey: true,
    notes: 'Ultra-low-latency Groq LPU inference.',
  },
  {
    label: 'DeepSeek',
    name: 'DeepSeek API',
    driver: 'deepseek',
    model: 'deepseek-chat',
    recommended: ['deepseek-chat', 'deepseek-reasoner'],
    baseUrl: 'https://api.deepseek.com/v1',
    requiresKey: true,
    notes: 'DeepSeek V3 / R1 reasoning and coding API.',
  },
  {
    label: 'Mistral AI',
    name: 'Mistral AI',
    driver: 'mistral',
    model: 'mistral-large-latest',
    recommended: ['mistral-large-latest', 'codestral-latest', 'mistral-small-latest'],
    baseUrl: 'https://api.mistral.ai/v1',
    requiresKey: true,
    notes: 'Mistral AI flagship & Codestral endpoints.',
  },
  {
    label: 'xAI Grok',
    name: 'xAI Grok',
    driver: 'xai',
    model: 'grok-3-mini',
    recommended: ['grok-3-mini', 'grok-3'],
    baseUrl: 'https://api.x.ai/v1',
    requiresKey: true,
    notes: 'xAI Grok inference endpoint.',
  },
  {
    label: 'Custom Google Gemini',
    name: 'Google DeepMind Gemini (Custom)',
    driver: 'gemini',
    model: 'gemini-2.5-pro',
    recommended: ['gemini-2.5-pro', 'gemini-2.5-flash', 'gemini-2.0-flash'],
    baseUrl: 'https://generativelanguage.googleapis.com/v1beta/',
    requiresKey: true,
    notes: 'Dedicated Google DeepMind Gemini profile with custom model or proxy.',
  },
  {
    label: 'Custom OpenAI',
    name: 'OpenAI (Custom Profile)',
    driver: 'openai',
    model: 'gpt-4.1',
    recommended: ['gpt-4.1', 'gpt-4.1-mini', 'gpt-4o', 'o4-mini'],
    baseUrl: 'https://api.openai.com/v1',
    requiresKey: true,
    notes: 'Dedicated OpenAI profile with custom parameters or enterprise gateway.',
  },
];

interface ProviderFormState {
  id: number | null;
  isBuiltin: boolean;
  hasExistingKey: boolean;
  existingHeaderKeys: string[];
  name: string;
  driver: string;
  model: string;
  recommendedModels: string[];
  baseUrl: string;
  apiKey: string;
  clearApiKey: boolean;
  requiresApiKey: boolean;
  temperature: string;
  maxTokens: string;
  timeoutSeconds: string;
  extraHeadersText: string;
  clearExtraHeaders: boolean;
  notes: string;
  isActive: boolean;
  isDefault: boolean;
}

function createEmptyForm(defaultDriver = 'openai-compatible'): ProviderFormState {
  return {
    id: null,
    isBuiltin: false,
    hasExistingKey: false,
    existingHeaderKeys: [],
    name: '',
    driver: defaultDriver,
    model: '',
    recommendedModels: [],
    baseUrl: '',
    apiKey: '',
    clearApiKey: false,
    requiresApiKey: defaultDriver !== 'ollama',
    temperature: '0.4',
    maxTokens: '2048',
    timeoutSeconds: '45',
    extraHeadersText: '',
    clearExtraHeaders: false,
    notes: '',
    isActive: false,
    isDefault: false,
  };
}

function formFromProvider(p: LlmProviderRecord): ProviderFormState {
  return {
    id: p.id,
    isBuiltin: p.is_builtin,
    hasExistingKey: p.has_api_key,
    existingHeaderKeys: p.extra_header_keys ?? [],
    name: p.name,
    driver: p.driver,
    model: p.model,
    recommendedModels: p.recommended_models ?? [],
    baseUrl: p.base_url ?? '',
    apiKey: '',
    clearApiKey: false,
    requiresApiKey: p.requires_api_key,
    temperature: String(p.temperature ?? 0.4),
    maxTokens: String(p.max_tokens ?? 2048),
    timeoutSeconds: String(p.timeout_seconds ?? 45),
    extraHeadersText: '',
    clearExtraHeaders: false,
    notes: p.notes ?? '',
    isActive: p.is_active,
    isDefault: p.is_default,
  };
}

function parseHeadersText(text: string): Record<string, string> | undefined {
  const lines = text
    .split('\n')
    .map((line) => line.trim())
    .filter(Boolean);
  if (lines.length === 0) return undefined;

  const headers: Record<string, string> = {};
  for (const line of lines) {
    const idx = line.indexOf(':');
    if (idx <= 0) continue;
    const key = line.slice(0, idx).trim();
    const val = line.slice(idx + 1).trim();
    if (key && val) {
      headers[key] = val;
    }
  }
  return Object.keys(headers).length > 0 ? headers : undefined;
}

export function LlmProviderRegistryCard({
  config,
  onConfigUpdated,
  notify,
}: {
  config: AutomationConfigPayload;
  onConfigUpdated: (next: AutomationConfigPayload) => Promise<void> | void;
  notify: (message: string, tone?: 'success' | 'error' | 'info') => void;
}) {
  const providers = config.llm_providers ?? [];
  const drivers = config.ai_drivers ?? config.ai_providers;

  const [modalOpen, setModalOpen] = useState(false);
  const [form, setForm] = useState<ProviderFormState>(() => createEmptyForm());
  const [savingProvider, setSavingProvider] = useState(false);
  const [defaultingId, setDefaultingId] = useState<number | null>(null);
  const [testingId, setTestingId] = useState<number | null>(null);
  const [testResults, setTestResults] = useState<Record<number, { ok: boolean; message: string; latencyMs?: number }>>({});
  const [deleteTarget, setDeleteTarget] = useState<LlmProviderRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const openCreateModal = () => {
    setForm(createEmptyForm('openai-compatible'));
    setModalOpen(true);
  };

  const openEditModal = (provider: LlmProviderRecord) => {
    setForm(formFromProvider(provider));
    setModalOpen(true);
  };

  const applyTemplate = (tpl: CustomLlmTemplate) => {
    setForm((prev) => ({
      ...prev,
      name: tpl.name,
      driver: tpl.driver,
      model: tpl.model,
      recommendedModels: tpl.recommended,
      baseUrl: tpl.baseUrl,
      requiresApiKey: tpl.requiresKey,
      notes: tpl.notes,
    }));
  };

  const handleSaveProvider = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingProvider(true);
    try {
      const parsedHeaders = parseHeadersText(form.extraHeadersText);
      const payload: Record<string, unknown> = {
        name: form.name.trim(),
        driver: form.driver,
        model: form.model.trim(),
        recommended_models: form.recommendedModels,
        base_url: form.baseUrl.trim() || null,
        api_key: form.apiKey.trim() || null,
        requires_api_key: form.requiresApiKey,
        temperature: Number.parseFloat(form.temperature) || 0.4,
        max_tokens: Number.parseInt(form.maxTokens, 10) || 2048,
        timeout_seconds: Number.parseInt(form.timeoutSeconds, 10) || 45,
        notes: form.notes.trim() || null,
        is_active: form.isActive,
        is_default: form.isDefault,
      };

      if (form.id !== null) {
        payload.clear_api_key = form.clearApiKey;
        payload.clear_extra_headers = form.clearExtraHeaders;
      }
      if (parsedHeaders) {
        payload.extra_headers = parsedHeaders;
      }

      const res = form.id === null
        ? await api.post<{ message: string; config: AutomationConfigPayload }>('/admin/automation/providers', payload)
        : await api.put<{ message: string; config: AutomationConfigPayload }>(`/admin/automation/providers/${form.id}`, payload);

      await onConfigUpdated(res.config);
      setModalOpen(false);
      notify(res.message);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not save LLM configuration.', 'error');
    } finally {
      setSavingProvider(false);
    }
  };

  const handleSetDefault = async (provider: LlmProviderRecord) => {
    setDefaultingId(provider.id);
    try {
      const res = await api.post<{ message: string; config: AutomationConfigPayload }>(
        `/admin/automation/providers/${provider.id}/default`,
      );
      await onConfigUpdated(res.config);
      notify(res.message);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not switch default LLM.', 'error');
    } finally {
      setDefaultingId(null);
    }
  };

  const handleTestProvider = async (provider: LlmProviderRecord) => {
    setTestingId(provider.id);
    try {
      const res = await api.post<{ ok: boolean; latency_ms?: number; message: string }>(
        `/admin/automation/providers/${provider.id}/test`,
      );
      setTestResults((prev) => ({
        ...prev,
        [provider.id]: { ok: res.ok, message: res.message, latencyMs: res.latency_ms },
      }));
      notify(res.message, res.ok ? 'success' : 'error');
    } catch (err) {
      const msg = err instanceof ApiError ? err.firstError() : 'Live LLM connectivity test failed.';
      setTestResults((prev) => ({
        ...prev,
        [provider.id]: { ok: false, message: msg },
      }));
      notify(msg, 'error');
    } finally {
      setTestingId(null);
    }
  };

  const handleConfirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      const res = await api.delete<{ message: string; config: AutomationConfigPayload }>(
        `/admin/automation/providers/${deleteTarget.id}`,
      );
      await onConfigUpdated(res.config);
      setDeleteTarget(null);
      notify(res.message);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not delete custom LLM.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="df-card space-y-5 p-6">
      <div className="flex flex-col gap-3 border-b border-[var(--border-hairline)] pb-4 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex flex-1 items-start gap-2.5 min-w-0">
          <Cpu className="mt-0.5 h-5 w-5 shrink-0 text-[var(--accent)]" />
          <div className="min-w-0">
            <h2 className="text-base font-bold text-[var(--text-primary)]">
              Multi-LLM Registry — Built-In Defaults &amp; Custom Endpoints
            </h2>
            <p className="mt-0.5 text-xs text-[var(--text-secondary)]">
              Ships preloaded with <strong>Google DeepMind Gemini</strong> (#1 Default) and <strong>OpenAI</strong> (#2), plus Anthropic Claude, local Ollama, and unlimited custom LLM profiles (OpenAI-compatible, vLLM, LM Studio, OpenRouter, Groq, DeepSeek). Every API key and custom header is AES-256 encrypted at rest.
            </p>
          </div>
        </div>
        <Button type="button" size="sm" variant="primary" className="shrink-0" onClick={openCreateModal}>
          <Plus className="h-3.5 w-3.5" /> Add Custom LLM
        </Button>
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        {providers.map((provider) => {
          const testResult = testResults[provider.id];
          return (
            <div
              key={provider.id}
              className={`flex flex-col justify-between gap-3 rounded-xl border p-4 transition-colors min-w-0 ${
                provider.is_default
                  ? 'border-[var(--accent)]/60 bg-[var(--accent-soft)]/25'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)]/40'
              }`}
            >
              <div className="space-y-2.5 min-w-0">
                <div className="flex items-start justify-between gap-2">
                  <div className="flex min-w-0 flex-1 items-start gap-2.5">
                    <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--accent)]">
                      <LlmDriverIcon driver={provider.driver} className="h-4 w-4" />
                    </span>
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <h3 className="text-sm font-bold text-[var(--text-primary)]">{provider.name}</h3>
                        {provider.is_default && (
                          <Badge tone="emerald">Default LLM</Badge>
                        )}
                        <Badge tone="neutral">{provider.is_builtin ? 'Built-In' : 'Custom'}</Badge>
                      </div>
                      <p className="mt-1 flex flex-wrap items-center gap-1.5 font-mono text-[11px] text-[var(--text-secondary)]">
                        <span className="rounded border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-1.5 py-0.5">
                          {provider.driver}
                        </span>
                        <span className="truncate font-semibold text-[var(--text-primary)]">{provider.model}</span>
                      </p>
                    </div>
                  </div>

                  <Badge tone={provider.is_configured ? 'emerald' : 'amber'} className="shrink-0">
                    {provider.is_configured ? 'Configured' : 'Key Required'}
                  </Badge>
                </div>

                {provider.notes && (
                  <p className="text-xs leading-relaxed text-[var(--text-secondary)]">{provider.notes}</p>
                )}

                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 font-mono text-[11px] text-[var(--text-muted)]">
                  <span className="inline-flex items-center gap-1">
                    <KeyRound className="h-3 w-3 text-[var(--accent)]" />
                    {!provider.requires_api_key
                      ? 'Keyless / Local'
                      : provider.has_api_key
                        ? 'AES-256 Key Stored'
                        : 'No Key Set'}
                  </span>
                  <span>temp {provider.temperature.toFixed(2)}</span>
                  <span>{provider.max_tokens} tok</span>
                  <span>{provider.timeout_seconds}s</span>
                  {provider.extra_header_keys.length > 0 && (
                    <span>+{provider.extra_header_keys.length} header(s)</span>
                  )}
                </div>

                {provider.base_url && (
                  <p className="truncate font-mono text-[11px] text-[var(--text-muted)]" title={provider.base_url}>
                    Endpoint: {provider.base_url}
                  </p>
                )}

                {testResult && (
                  <div
                    className={`flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-[11px] ${
                      testResult.ok
                        ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                        : 'bg-amber-500/10 text-[var(--amber-ink)]'
                    }`}
                  >
                    {testResult.ok ? (
                      <CheckCircle2 className="h-3.5 w-3.5 shrink-0" />
                    ) : (
                      <AlertTriangle className="h-3.5 w-3.5 shrink-0" />
                    )}
                    <span className="truncate">{testResult.message}</span>
                  </div>
                )}
              </div>

              <div className="flex flex-wrap items-center gap-2 border-t border-[var(--border-hairline)] pt-3">
                <Button type="button" size="sm" variant="secondary" onClick={() => openEditModal(provider)}>
                  <Settings2 className="h-3.5 w-3.5" /> Configure
                </Button>
                {!provider.is_default && (
                  <Button
                    type="button"
                    size="sm"
                    variant="secondary"
                    loading={defaultingId === provider.id}
                    onClick={() => void handleSetDefault(provider)}
                  >
                    <Star className="h-3.5 w-3.5" /> Set Default
                  </Button>
                )}
                <Button
                  type="button"
                  size="sm"
                  variant="ghost"
                  loading={testingId === provider.id}
                  onClick={() => void handleTestProvider(provider)}
                >
                  <Zap className="h-3.5 w-3.5" /> Test Live
                </Button>
                {!provider.is_builtin && !provider.is_default && (
                  <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() => setDeleteTarget(provider)}
                    aria-label={`Delete ${provider.name}`}
                    className="ml-auto text-[var(--danger-ink)]"
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                )}
              </div>
            </div>
          );
        })}
      </div>

      {/* Add / Edit LLM Configuration Modal */}
      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={form.id === null ? 'Add Custom LLM Provider' : `Configure ${form.name}`}
        maxWidth="2xl"
      >
        <form onSubmit={(e) => void handleSaveProvider(e)} className="space-y-4">
          {form.id === null && (
            <div className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 p-3">
              <p className="mb-2 flex items-center gap-1.5 text-[11px] font-semibold text-[var(--text-secondary)]">
                <Sparkles className="h-3.5 w-3.5 text-[var(--accent)]" /> Quick Custom Provider Templates
              </p>
              <div className="flex flex-wrap gap-1.5">
                {CUSTOM_TEMPLATES.map((tpl) => (
                  <button
                    key={tpl.label}
                    type="button"
                    onClick={() => applyTemplate(tpl)}
                    className="cursor-pointer rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2 py-1 text-[11px] font-medium text-[var(--text-secondary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--text-primary)]"
                  >
                    {tpl.label}
                  </button>
                ))}
              </div>
            </div>
          )}

          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Provider Name *</label>
              <input
                required
                value={form.name}
                onChange={(e) => setForm((p) => ({ ...p, name: e.target.value }))}
                placeholder="e.g. Google DeepMind Gemini, Local vLLM, OpenRouter"
                className="df-input text-xs"
              />
            </div>

            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                Protocol Driver * {form.isBuiltin && <span className="text-[10px] text-[var(--text-muted)]">(locked on built-in)</span>}
              </label>
              <select
                value={form.driver}
                disabled={form.isBuiltin}
                onChange={(e) => {
                  const nextDriver = e.target.value;
                  setForm((p) => ({
                    ...p,
                    driver: nextDriver,
                    requiresApiKey: nextDriver === 'ollama' ? false : p.requiresApiKey,
                  }));
                }}
                className="df-input font-mono text-xs disabled:opacity-60"
              >
                {drivers.map((d) => (
                  <option key={d} value={d}>{d}</option>
                ))}
              </select>
            </div>

            <div className="sm:col-span-2">
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Model ID *</label>
              <input
                required
                value={form.model}
                onChange={(e) => setForm((p) => ({ ...p, model: e.target.value }))}
                placeholder="e.g. gemini-2.5-flash, gpt-4.1-mini, meta-llama/Llama-3.3-70B-Instruct"
                className="df-input font-mono text-xs"
              />
              {form.recommendedModels.length > 0 && (
                <div className="mt-2 flex flex-wrap items-center gap-1.5">
                  <span className="text-[11px] text-[var(--text-muted)]">Presets:</span>
                  {form.recommendedModels.map((preset) => (
                    <button
                      key={preset}
                      type="button"
                      onClick={() => setForm((p) => ({ ...p, model: preset }))}
                      className={`cursor-pointer rounded-md border px-2 py-0.5 font-mono text-[11px] transition-colors ${
                        form.model === preset
                          ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                          : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                      }`}
                    >
                      {preset}
                    </button>
                  ))}
                </div>
              )}
            </div>

            <div>
              <div className="mb-1 flex items-center justify-between">
                <label className="flex items-center gap-1 text-xs font-medium text-[var(--text-secondary)]">
                  <Lock className="h-3 w-3 text-[var(--accent)]" /> API Key (AES-256 Encrypted)
                </label>
                {form.id !== null && (
                  <Badge tone={form.hasExistingKey ? 'emerald' : 'neutral'}>
                    {form.hasExistingKey ? 'Stored' : 'Not Set'}
                  </Badge>
                )}
              </div>
              <input
                type="password"
                autoComplete="new-password"
                value={form.apiKey}
                onChange={(e) => setForm((p) => ({ ...p, apiKey: e.target.value }))}
                placeholder={form.hasExistingKey ? '•••••••• (leave blank to keep stored key)' : 'Paste real API key...'}
                className="df-input font-mono text-xs"
              />
              <div className="mt-1.5 flex flex-wrap items-center gap-3">
                <label className="inline-flex cursor-pointer items-center gap-1.5 text-[11px] text-[var(--text-secondary)]">
                  <input
                    type="checkbox"
                    checked={form.requiresApiKey}
                    onChange={(e) => setForm((p) => ({ ...p, requiresApiKey: e.target.checked }))}
                    className="accent-[var(--accent)]"
                  />
                  Requires API key
                </label>
                {form.id !== null && form.hasExistingKey && (
                  <label className="inline-flex cursor-pointer items-center gap-1.5 text-[11px] text-[var(--danger-ink)]">
                    <input
                      type="checkbox"
                      checked={form.clearApiKey}
                      onChange={(e) => setForm((p) => ({ ...p, clearApiKey: e.target.checked }))}
                    />
                    Clear stored key
                  </label>
                )}
              </div>
            </div>

            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                API Base URL {['ollama', 'openai-compatible'].includes(form.driver) ? '*' : '(optional override)'}
              </label>
              <input
                type="url"
                required={['ollama', 'openai-compatible'].includes(form.driver)}
                value={form.baseUrl}
                onChange={(e) => setForm((p) => ({ ...p, baseUrl: e.target.value }))}
                placeholder="https://api.openai.com/v1 or http://127.0.0.1:11434"
                className="df-input font-mono text-xs"
              />
            </div>

            <div className="grid grid-cols-3 gap-2 sm:col-span-2">
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Temperature (0–2)</label>
                <input
                  type="number"
                  step="0.05"
                  min="0"
                  max="2"
                  value={form.temperature}
                  onChange={(e) => setForm((p) => ({ ...p, temperature: e.target.value }))}
                  className="df-input font-mono text-xs"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Max Tokens</label>
                <input
                  type="number"
                  min="64"
                  max="128000"
                  value={form.maxTokens}
                  onChange={(e) => setForm((p) => ({ ...p, maxTokens: e.target.value }))}
                  className="df-input font-mono text-xs"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Timeout (sec)</label>
                <input
                  type="number"
                  min="5"
                  max="180"
                  value={form.timeoutSeconds}
                  onChange={(e) => setForm((p) => ({ ...p, timeoutSeconds: e.target.value }))}
                  className="df-input font-mono text-xs"
                />
              </div>
            </div>

            <div className="sm:col-span-2">
              <div className="mb-1 flex items-center justify-between">
                <label className="text-xs font-medium text-[var(--text-secondary)]">
                  Custom Encrypted Headers (optional, one <code className="font-mono">Key: Value</code> per line)
                </label>
                {form.existingHeaderKeys.length > 0 && (
                  <span className="font-mono text-[10px] text-[var(--accent)]">
                    Stored: {form.existingHeaderKeys.join(', ')}
                  </span>
                )}
              </div>
              <textarea
                rows={2}
                value={form.extraHeadersText}
                onChange={(e) => setForm((p) => ({ ...p, extraHeadersText: e.target.value }))}
                placeholder={'HTTP-Referer: https://shamimstack.com\nX-Title: ShamimStack AI Brain'}
                className="df-input font-mono text-xs"
              />
              {form.id !== null && form.existingHeaderKeys.length > 0 && (
                <label className="mt-1 inline-flex cursor-pointer items-center gap-1.5 text-[11px] text-[var(--danger-ink)]">
                  <input
                    type="checkbox"
                    checked={form.clearExtraHeaders}
                    onChange={(e) => setForm((p) => ({ ...p, clearExtraHeaders: e.target.checked }))}
                  />
                  Clear stored custom headers
                </label>
              )}
            </div>

            <div className="sm:col-span-2">
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Notes (optional)</label>
              <input
                value={form.notes}
                onChange={(e) => setForm((p) => ({ ...p, notes: e.target.value }))}
                placeholder="e.g. Production Gemini 2.5 Flash account for fast concierge replies"
                className="df-input text-xs"
              />
            </div>

            <div className="flex flex-wrap items-center gap-5 sm:col-span-2 border-t border-[var(--border-hairline)] pt-3">
              <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-[var(--text-primary)]">
                <input
                  type="checkbox"
                  checked={form.isDefault}
                  onChange={(e) => setForm((p) => ({ ...p, isDefault: e.target.checked }))}
                  className="h-4 w-4 accent-[var(--accent)]"
                />
                Set as Active Default LLM
              </label>
              <label className="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-[var(--text-primary)]">
                <input
                  type="checkbox"
                  checked={form.isActive}
                  onChange={(e) => setForm((p) => ({ ...p, isActive: e.target.checked }))}
                  className="h-4 w-4 accent-[var(--accent)]"
                />
                Enable for Post AI Editor &amp; Concierge
              </label>
            </div>
          </div>

          <div className="flex justify-end gap-2.5 border-t border-[var(--border-hairline)] pt-4">
            <Button type="button" size="sm" variant="secondary" onClick={() => setModalOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" size="sm" variant="primary" loading={savingProvider}>
              {form.id === null ? 'Create Custom LLM' : 'Save LLM Configuration'}
            </Button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete Custom LLM?"
        description={`Remove "${deleteTarget?.name ?? ''}" and its AES-256 encrypted credentials permanently? Built-in defaults remain unaffected.`}
        confirmLabel="Delete Custom LLM"
        loading={deleting}
        onConfirm={() => void handleConfirmDelete()}
        onClose={() => setDeleteTarget(null)}
      />
    </div>
  );
}
