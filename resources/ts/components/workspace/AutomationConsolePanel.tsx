import React, { useCallback, useEffect, useState } from 'react';
import {
  AlertTriangle,
  Bot,
  CheckCircle2,
  Lock,
  MessageSquare,
  Radio,
  RefreshCcw,
  Save,
  Send,
  Terminal,
  Wrench,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  CopyButton,
  EmptyState,
  PageLoader,
  Pagination,
  SectionHeader,
  Tabs,
  formatDate,
  statusTone,
} from '@/design-system';
import type {
  AiConversationItem,
  AutomationConfigPayload,
  McpToolDescriptor,
  PaginationMeta,
} from '@/types/api';

type AutomationTab = 'config' | 'inbox' | 'mcp';

export function AdminAutomationPage() {
  useDocumentTitle('AI Concierge, Telegram & MCP');
  const { notify, refreshBootstrap } = useApp();
  const [tab, setTab] = useState<AutomationTab>('config');
  const [config, setConfig] = useState<AutomationConfigPayload | null>(null);
  const [mcpTools, setMcpTools] = useState<McpToolDescriptor[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // Config form state
  const [aiEnabled, setAiEnabled] = useState(false);
  const [aiProvider, setAiProvider] = useState('gemini');
  const [aiModel, setAiModel] = useState('');
  const [aiBaseUrl, setAiBaseUrl] = useState('');
  const [aiApiKey, setAiApiKey] = useState('');
  const [clearAiKey, setClearAiKey] = useState(false);
  const [aiPlaybook, setAiPlaybook] = useState('');

  const [tgEnabled, setTgEnabled] = useState(false);
  const [tgBotToken, setTgBotToken] = useState('');
  const [clearTgToken, setClearTgToken] = useState(false);
  const [tgBotUsername, setTgBotUsername] = useState('');
  const [tgAdminChatId, setTgAdminChatId] = useState('');
  const [mcpPublic, setMcpPublic] = useState(true);

  const [saving, setSaving] = useState(false);
  const [webhookBusy, setWebhookBusy] = useState(false);
  const [testBusy, setTestBusy] = useState(false);

  // Inbox state
  const [conversations, setConversations] = useState<AiConversationItem[]>([]);
  const [convMeta, setConvMeta] = useState<PaginationMeta | null>(null);
  const [convStatus, setConvStatus] = useState('');
  const [convPage, setConvPage] = useState(1);
  const [loadingInbox, setLoadingInbox] = useState(false);
  const [replyDrafts, setReplyDrafts] = useState<Record<string, string>>({});
  const [replyingRef, setReplyingRef] = useState<string | null>(null);

  const syncForm = (cfg: AutomationConfigPayload) => {
    setConfig(cfg);
    setAiEnabled(cfg.ai_enabled);
    setAiProvider(cfg.ai_provider);
    setAiModel(cfg.ai_model ?? '');
    setAiBaseUrl(cfg.ai_base_url ?? '');
    setAiPlaybook(cfg.ai_playbook ?? '');
    setTgEnabled(cfg.telegram_enabled);
    setTgBotUsername(cfg.telegram_bot_username ?? '');
    setTgAdminChatId(cfg.telegram_admin_chat_id ?? '');
    setMcpPublic(cfg.mcp_public_enabled);
  };

  const loadConfig = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<{ config: AutomationConfigPayload; mcp_tools: McpToolDescriptor[] }>('/admin/automation');
      syncForm(res.config);
      setMcpTools(res.mcp_tools);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load AI & Telegram settings.');
    } finally {
      setLoading(false);
    }
  }, []);

  const loadInbox = useCallback(async () => {
    setLoadingInbox(true);
    try {
      const params = new URLSearchParams();
      if (convStatus) params.set('status', convStatus);
      if (convPage > 1) params.set('page', String(convPage));
      const res = await api.get<{ data: AiConversationItem[]; meta: PaginationMeta }>(
        `/admin/automation/conversations?${params.toString()}`,
      );
      setConversations(res.data);
      setConvMeta(res.meta);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not load concierge inbox.', 'error');
    } finally {
      setLoadingInbox(false);
    }
  }, [convStatus, convPage, notify]);

  useEffect(() => {
    void loadConfig();
  }, [loadConfig]);

  useEffect(() => {
    if (tab === 'inbox') {
      void loadInbox();
    }
  }, [tab, loadInbox]);

  const handleSaveConfig = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const res = await api.put<{ message: string; config: AutomationConfigPayload }>('/admin/automation/config', {
        ai_enabled: aiEnabled,
        ai_provider: aiProvider,
        ai_model: aiModel.trim() || null,
        ai_base_url: aiBaseUrl.trim() || null,
        ai_api_key: aiApiKey.trim() || null,
        clear_ai_api_key: clearAiKey,
        ai_playbook: aiPlaybook.trim() || null,
        telegram_enabled: tgEnabled,
        telegram_bot_token: tgBotToken.trim() || null,
        clear_telegram_bot_token: clearTgToken,
        telegram_bot_username: tgBotUsername.trim() || null,
        telegram_admin_chat_id: tgAdminChatId.trim() || null,
        mcp_public_enabled: mcpPublic,
      });
      syncForm(res.config);
      setAiApiKey('');
      setTgBotToken('');
      setClearAiKey(false);
      setClearTgToken(false);
      notify(res.message);
      await refreshBootstrap();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not save automation settings.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const handleRegisterWebhook = async () => {
    setWebhookBusy(true);
    try {
      const res = await api.post<{ ok: boolean; message: string }>('/admin/automation/telegram/register-webhook');
      notify(res.message, res.ok ? 'success' : 'error');
      await loadConfig();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Webhook registration failed.', 'error');
    } finally {
      setWebhookBusy(false);
    }
  };

  const handleTelegramTest = async () => {
    setTestBusy(true);
    try {
      const res = await api.post<{ ok: boolean; message: string }>('/admin/automation/telegram/test');
      notify(res.message, res.ok ? 'success' : 'error');
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Telegram test failed.', 'error');
    } finally {
      setTestBusy(false);
    }
  };

  const sendAdminReply = async (publicId: string) => {
    const body = (replyDrafts[publicId] ?? '').trim();
    if (!body) return;
    setReplyingRef(publicId);
    try {
      const res = await api.post<{ message: string }>(`/admin/automation/conversations/${publicId}/reply`, { body });
      setReplyDrafts((prev) => ({ ...prev, [publicId]: '' }));
      notify(res.message);
      await loadInbox();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not send reply.', 'error');
    } finally {
      setReplyingRef(null);
    }
  };

  const setConversationStatus = async (publicId: string, nextStatus: AiConversationItem['status']) => {
    try {
      const res = await api.patch<{ message: string }>(`/admin/automation/conversations/${publicId}/status`, {
        status: nextStatus,
      });
      notify(res.message);
      await loadInbox();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Status update failed.', 'error');
    }
  };

  if (loading) return <PageLoader label="Loading AI, Telegram & MCP automation console..." />;
  if (error || !config) return <Alert tone="danger" title="Automation console unavailable">{error ?? 'Unavailable.'}</Alert>;

  const mcpSampleCurl = `curl -X POST "${config.mcp_endpoint_url}" \\\n  -H "Content-Type: application/json" \\\n  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'`;

  return (
    <div className="space-y-6">
      <SectionHeader
        as="h1"
        eyebrow="Autonomous Client Operations"
        title="AI Concierge, Telegram Bot & MCP Console"
        description="Configure your Laravel AI SDK autonomous agent, explicit-consent two-way Telegram human handoff, live support inbox, and Model Context Protocol (MCP) tools."
      />

      <Tabs<AutomationTab>
        value={tab}
        onChange={setTab}
        items={[
          { value: 'config', label: 'AI & Telegram Setup' },
          { value: 'inbox', label: 'Live Handoff Inbox' },
          { value: 'mcp', label: 'MCP Server & Tools', count: mcpTools.length },
        ]}
      />

      {tab === 'config' && (
        <form onSubmit={(e) => void handleSaveConfig(e)} className="space-y-6">
          {/* Laravel AI SDK Card */}
          <div className="df-card space-y-4 p-6">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-hairline)] pb-4">
              <div className="flex items-center gap-2.5">
                <Bot className="h-5 w-5 text-[var(--accent)]" />
                <div>
                  <h2 className="text-base font-bold text-[var(--text-primary)]">Laravel AI SDK Client Concierge</h2>
                  <p className="text-xs text-[var(--text-secondary)]">
                    Uses 5 live DB-backed <code className="font-mono">Laravel\Ai\Contracts\Tool</code> classes with zero-simulation guardrails.
                  </p>
                </div>
              </div>
              <div className="flex items-center gap-3">
                <Badge tone={config.ai_ready ? 'emerald' : 'amber'}>{config.ai_ready ? 'AI Live Ready' : 'Disabled'}</Badge>
                <label className="flex cursor-pointer items-center gap-2 text-xs font-semibold text-[var(--text-primary)]">
                  <input
                    type="checkbox"
                    checked={aiEnabled}
                    onChange={(e) => setAiEnabled(e.target.checked)}
                    className="h-4 w-4 accent-[var(--accent)]"
                  />
                  Enable AI Agent
                </label>
              </div>
            </div>

            {config.ai_readiness_errors.length > 0 && (
              <div className="rounded-lg border border-amber-500/30 bg-[var(--amber-soft)] p-3 text-xs text-[var(--amber-ink)]">
                <p className="mb-1 flex items-center gap-1.5 font-semibold">
                  <AlertTriangle className="h-3.5 w-3.5" /> Required before activating AI Concierge:
                </p>
                <ul className="list-disc pl-4">
                  {config.ai_readiness_errors.map((e, idx) => <li key={idx}>{e}</li>)}
                </ul>
              </div>
            )}

            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">AI Provider</label>
                <select value={aiProvider} onChange={(e) => setAiProvider(e.target.value)} className="df-input">
                  {config.ai_providers.map((p) => (
                    <option key={p} value={p}>{p}</option>
                  ))}
                </select>
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Model Override (optional)</label>
                <input
                  value={aiModel}
                  onChange={(e) => setAiModel(e.target.value)}
                  placeholder="e.g. gemini-2.5-flash, gpt-4o-mini, claude-sonnet-4"
                  className="df-input font-mono text-xs"
                />
              </div>
              <div>
                <div className="mb-1 flex items-center justify-between">
                  <label className="flex items-center gap-1 text-xs font-medium text-[var(--text-secondary)]">
                    <Lock className="h-3 w-3 text-[var(--accent)]" /> Provider API Key (AES-256)
                  </label>
                  <Badge tone={config.ai_has_api_key ? 'emerald' : 'neutral'}>
                    {config.ai_has_api_key ? 'Stored (Encrypted)' : 'Not Set'}
                  </Badge>
                </div>
                <input
                  type="password"
                  autoComplete="new-password"
                  value={aiApiKey}
                  onChange={(e) => setAiApiKey(e.target.value)}
                  placeholder={config.ai_has_api_key ? '•••••••• (leave blank to keep stored key)' : 'Paste real API key...'}
                  className="df-input font-mono text-xs"
                />
                {config.ai_has_api_key && (
                  <label className="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-[11px] text-[var(--danger-ink)]">
                    <input type="checkbox" checked={clearAiKey} onChange={(e) => setClearAiKey(e.target.checked)} />
                    Clear stored API key on save
                  </label>
                )}
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Base URL (Ollama / Custom Gateway)</label>
                <input
                  type="url"
                  value={aiBaseUrl}
                  onChange={(e) => setAiBaseUrl(e.target.value)}
                  placeholder="http://127.0.0.1:11434 (optional)"
                  className="df-input font-mono text-xs"
                />
              </div>
              <div className="sm:col-span-2">
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                  Custom Engagement Playbook / Pricing Guardrails
                </label>
                <textarea
                  rows={3}
                  value={aiPlaybook}
                  onChange={(e) => setAiPlaybook(e.target.value)}
                  placeholder="e.g. Mention typical sprint retainer availability, preferred Laravel + React project minimum scope, and escalation SLA..."
                  className="df-input text-xs"
                />
              </div>
            </div>
          </div>

          {/* Two-Way Telegram Bot Card */}
          <div className="df-card space-y-4 p-6">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-hairline)] pb-4">
              <div className="flex items-center gap-2.5">
                <Radio className="h-5 w-5 text-[var(--accent)]" />
                <div>
                  <h2 className="text-base font-bold text-[var(--text-primary)]">Two-Way Telegram Bot Human Handoff</h2>
                  <p className="text-xs text-[var(--text-secondary)]">
                    Visitors grant explicit consent before escalating. Reply directly to Telegram messages and your answer appears live in their browser chat.
                  </p>
                </div>
              </div>
              <div className="flex items-center gap-3">
                <Badge tone={config.telegram_ready ? 'emerald' : 'amber'}>
                  {config.telegram_ready ? 'Telegram Connected' : 'Disabled'}
                </Badge>
                <label className="flex cursor-pointer items-center gap-2 text-xs font-semibold text-[var(--text-primary)]">
                  <input
                    type="checkbox"
                    checked={tgEnabled}
                    onChange={(e) => setTgEnabled(e.target.checked)}
                    className="h-4 w-4 accent-[var(--accent)]"
                  />
                  Enable Telegram Handoff
                </label>
              </div>
            </div>

            {config.telegram_readiness_errors.length > 0 && (
              <div className="rounded-lg border border-amber-500/30 bg-[var(--amber-soft)] p-3 text-xs text-[var(--amber-ink)]">
                <p className="mb-1 flex items-center gap-1.5 font-semibold">
                  <AlertTriangle className="h-3.5 w-3.5" /> Required before enabling Telegram Bot:
                </p>
                <ul className="list-disc pl-4">
                  {config.telegram_readiness_errors.map((e, idx) => <li key={idx}>{e}</li>)}
                </ul>
              </div>
            )}

            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <div className="mb-1 flex items-center justify-between">
                  <label className="flex items-center gap-1 text-xs font-medium text-[var(--text-secondary)]">
                    <Lock className="h-3 w-3 text-[var(--accent)]" /> BotFather Token (AES-256)
                  </label>
                  <Badge tone={config.telegram_has_bot_token ? 'emerald' : 'neutral'}>
                    {config.telegram_has_bot_token ? 'Stored (Encrypted)' : 'Not Set'}
                  </Badge>
                </div>
                <input
                  type="password"
                  autoComplete="new-password"
                  value={tgBotToken}
                  onChange={(e) => setTgBotToken(e.target.value)}
                  placeholder={config.telegram_has_bot_token ? '•••••••• (leave blank to keep stored token)' : '123456789:AAH...'}
                  className="df-input font-mono text-xs"
                />
                {config.telegram_has_bot_token && (
                  <label className="mt-1.5 inline-flex cursor-pointer items-center gap-1.5 text-[11px] text-[var(--danger-ink)]">
                    <input type="checkbox" checked={clearTgToken} onChange={(e) => setClearTgToken(e.target.checked)} />
                    Clear stored bot token on save
                  </label>
                )}
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Owner Telegram Chat ID *</label>
                <input
                  value={tgAdminChatId}
                  onChange={(e) => setTgAdminChatId(e.target.value)}
                  placeholder="e.g. 987654321 (only this chat can reply)"
                  className="df-input font-mono text-xs"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Bot Username (optional)</label>
                <input
                  value={tgBotUsername}
                  onChange={(e) => setTgBotUsername(e.target.value)}
                  placeholder="shamim_concierge_bot"
                  className="df-input font-mono text-xs"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Inbound Webhook Endpoint</label>
                <div className="flex items-center gap-2">
                  <code className="flex-1 truncate rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3 py-2 font-mono text-[11px]">
                    {config.telegram_webhook_url}
                  </code>
                  <CopyButton text={config.telegram_webhook_url} label="Copy" />
                </div>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border-hairline)] pt-4">
              <div className="flex flex-wrap gap-2">
                <Button type="button" size="sm" variant="secondary" loading={webhookBusy} onClick={() => void handleRegisterWebhook()}>
                  <CheckCircle2 className="h-3.5 w-3.5" /> Register &amp; Verify Webhook
                </Button>
                <Button type="button" size="sm" variant="secondary" loading={testBusy} onClick={() => void handleTelegramTest()}>
                  <Send className="h-3.5 w-3.5" /> Send Test Message
                </Button>
              </div>
              <label className="flex cursor-pointer items-center gap-2 text-xs text-[var(--text-secondary)]">
                <input type="checkbox" checked={mcpPublic} onChange={(e) => setMcpPublic(e.target.checked)} className="h-4 w-4 accent-[var(--accent)]" />
                Expose read-only public MCP tools
              </label>
            </div>
          </div>

          <div className="flex justify-end">
            <Button type="submit" variant="primary" loading={saving}>
              <Save className="h-4 w-4" /> Save Automation Config
            </Button>
          </div>
        </form>
      )}

      {tab === 'inbox' && (
        <div className="space-y-4">
          <div className="df-card flex flex-wrap items-center justify-between gap-3 p-4">
            <select
              value={convStatus}
              onChange={(e) => {
                setConvStatus(e.target.value);
                setConvPage(1);
              }}
              aria-label="Filter conversations by status"
              className="df-input w-52 text-xs"
            >
              <option value="">All conversations</option>
              <option value="human_handoff">Live Human Handoff</option>
              <option value="awaiting_permission">Awaiting Permission</option>
              <option value="ai_active">AI Active</option>
              <option value="resolved">Resolved</option>
            </select>
            <Button type="button" size="sm" variant="secondary" onClick={() => void loadInbox()}>
              <RefreshCcw className="h-3.5 w-3.5" /> Refresh Inbox
            </Button>
          </div>

          {loadingInbox ? (
            <PageLoader label="Loading concierge conversations..." />
          ) : conversations.length === 0 ? (
            <EmptyState
              title="No assistant conversations yet"
              description="Visitor questions and Telegram human-handoff requests from the floating Project Assistant appear here."
            />
          ) : (
            <>
              <div className="space-y-4">
                {conversations.map((conv) => (
                  <div key={conv.public_id} className="df-card space-y-3 p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[var(--border-hairline)] pb-3">
                      <div>
                        <div className="flex flex-wrap items-center gap-2">
                          <MessageSquare className="h-4 w-4 text-[var(--accent)]" />
                          <span className="font-mono text-xs font-bold text-[var(--text-primary)]">{conv.short_ref}</span>
                          <Badge tone={statusTone(conv.status)}>{conv.status.replace(/_/g, ' ')}</Badge>
                          {conv.project_type && <Badge>{conv.project_type}</Badge>}
                        </div>
                        <p className="mt-1 text-xs text-[var(--text-secondary)]">
                          {conv.visitor_name ?? 'Anonymous Visitor'}
                          {conv.visitor_email ? ` <${conv.visitor_email}>` : ''}
                          {conv.visitor_company ? ` · ${conv.visitor_company}` : ''} · Updated {formatDate(conv.last_message_at)}
                        </p>
                        {conv.handoff_reason && (
                          <p className="mt-1 font-mono text-[11px] text-[var(--amber-ink)]">Handoff: {conv.handoff_reason}</p>
                        )}
                      </div>
                      <div className="flex items-center gap-2">
                        <select
                          value={conv.status}
                          aria-label={`Status for ${conv.short_ref}`}
                          onChange={(e) =>
                            void setConversationStatus(conv.public_id, e.target.value as AiConversationItem['status'])
                          }
                          className="df-input w-40 py-1 text-xs"
                        >
                          <option value="ai_active">AI Active</option>
                          <option value="awaiting_permission">Awaiting Permission</option>
                          <option value="human_handoff">Human Handoff</option>
                          <option value="resolved">Resolved</option>
                        </select>
                      </div>
                    </div>

                    <div className="max-h-60 space-y-2 overflow-y-auto rounded-lg bg-[var(--bg-subtle)]/50 p-3 text-xs">
                      {(conv.messages ?? []).map((m) => (
                        <div key={m.id} className="leading-relaxed">
                          <span className="font-mono font-semibold text-[var(--accent)]">
                            [{m.sender_type.toUpperCase()}] {m.sender_name ?? ''}:
                          </span>{' '}
                          <span className="text-[var(--text-primary)] whitespace-pre-line">{m.body}</span>
                        </div>
                      ))}
                    </div>

                    <form
                      onSubmit={(e) => {
                        e.preventDefault();
                        void sendAdminReply(conv.public_id);
                      }}
                      className="flex items-center gap-2"
                    >
                      <input
                        value={replyDrafts[conv.public_id] ?? ''}
                        onChange={(e) => setReplyDrafts((prev) => ({ ...prev, [conv.public_id]: e.target.value }))}
                        placeholder="Send direct reply into visitor's browser chat..."
                        aria-label={`Reply to ${conv.short_ref}`}
                        className="df-input flex-1 text-xs"
                      />
                      <Button type="submit" size="sm" variant="primary" loading={replyingRef === conv.public_id}>
                        <Send className="h-3.5 w-3.5" /> Reply Live
                      </Button>
                    </form>
                  </div>
                ))}
              </div>
              <Pagination meta={convMeta} onPageChange={setConvPage} />
            </>
          )}
        </div>
      )}

      {tab === 'mcp' && (
        <div className="space-y-5">
          <div className="df-card space-y-3 p-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
                <Terminal className="h-4 w-4 text-[var(--accent)]" /> Model Context Protocol (MCP) Server
              </h2>
              <Badge tone={config.mcp_public_enabled ? 'emerald' : 'amber'}>
                {config.mcp_public_enabled ? 'Public + Admin Bearer Active' : 'Authenticated Bearer Only'}
              </Badge>
            </div>
            <p className="text-xs leading-relaxed text-[var(--text-secondary)]">
              Connect Claude Desktop, Cursor, Antigravity, or automated hiring agents directly via HTTP JSON-RPC 2.0 or
              local CLI stdio (<code className="font-mono">php artisan mcp:serve</code>).
            </p>
            <div className="flex items-center gap-2">
              <code className="flex-1 truncate rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3 py-2 font-mono text-xs">
                POST {config.mcp_endpoint_url}
              </code>
              <CopyButton text={config.mcp_endpoint_url} label="Copy Endpoint" />
            </div>
            <div className="relative">
              <pre className="overflow-x-auto rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3.5 font-mono text-[11px] text-[var(--text-primary)]">
                {mcpSampleCurl}
              </pre>
            </div>
          </div>

          <div className="grid gap-4 md:grid-cols-2">
            {mcpTools.map((tool) => (
              <div key={tool.name} className="df-card p-5">
                <div className="flex items-center justify-between gap-2">
                  <span className="flex items-center gap-1.5 font-mono text-xs font-bold text-[var(--accent)]">
                    <Wrench className="h-3.5 w-3.5" /> {tool.name}
                  </span>
                  <Badge tone={tool.scope === 'admin' ? 'amber' : 'emerald'}>
                    {tool.scope === 'admin' ? 'Admin · RBAC' : 'Public'}
                  </Badge>
                </div>
                <p className="mt-2 text-xs leading-relaxed text-[var(--text-secondary)]">{tool.description}</p>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}
