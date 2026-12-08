import React, { useCallback, useEffect, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
  AlertTriangle,
  BrainCircuit,
  Calculator,
  CheckCircle2,
  ClipboardList,
  Download,
  ExternalLink,
  FileText,
  Lock,
  MessageSquare,
  RefreshCcw,
  Save,
  Send,
  ShieldAlert,
  ShieldCheck,
  Smartphone,
  Terminal,
  ThumbsDown,
  ThumbsUp,
  Wrench,
} from 'lucide-react';
import { BrandIcon } from '@/components/icon/Icons';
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
import { LlmProviderRegistryCard } from './LlmProviderRegistryCard';
import { BrainLearningStudioTab } from './BrainLearningStudioTab';

type AutomationTab = 'config' | 'brain' | 'inbox' | 'mcp';

export function AdminAutomationPage() {
  useDocumentTitle('AI Concierge, Telegram & MCP');
  const { notify, refreshBootstrap } = useApp();
  const [searchParams] = useSearchParams();
  const requestedTab = searchParams.get('tab');
  const highlightedConvId = searchParams.get('conversation') ?? '';
  const initialTab: AutomationTab =
    requestedTab === 'inbox' || requestedTab === 'brain' || requestedTab === 'mcp' || requestedTab === 'config'
      ? requestedTab
      : 'config';
  const [tab, setTab] = useState<AutomationTab>(initialTab);
  const [autoSyncInbox, setAutoSyncInbox] = useState(true);
  const [onlineOnlyFilter, setOnlineOnlyFilter] = useState(false);
  const [config, setConfig] = useState<AutomationConfigPayload | null>(null);
  const [mcpTools, setMcpTools] = useState<McpToolDescriptor[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // Config form state
  const [aiEnabled, setAiEnabled] = useState(false);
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
  const [syncTgBusy, setSyncTgBusy] = useState(false);
  const [miniAppBusy, setMiniAppBusy] = useState(false);
  const [customMiniAppHttpsUrl, setCustomMiniAppHttpsUrl] = useState('');

  // Inbox state
  const [conversations, setConversations] = useState<AiConversationItem[]>([]);
  const [convMeta, setConvMeta] = useState<PaginationMeta | null>(null);
  const [convStatus, setConvStatus] = useState('');
  const [convPage, setConvPage] = useState(1);
  const [loadingInbox, setLoadingInbox] = useState(false);
  const [replyDrafts, setReplyDrafts] = useState<Record<string, string>>({});
  const [replyingRef, setReplyingRef] = useState<string | null>(null);
  const [downloadingAttId, setDownloadingAttId] = useState<string | null>(null);

  const syncForm = (cfg: AutomationConfigPayload) => {
    setConfig(cfg);
    setAiEnabled(cfg.ai_enabled);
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

  const loadInbox = useCallback(async (silent = false) => {
    if (!silent) setLoadingInbox(true);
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
      if (!silent) {
        notify(err instanceof ApiError ? err.firstError() : 'Could not load concierge inbox.', 'error');
      }
    } finally {
      if (!silent) setLoadingInbox(false);
    }
  }, [convStatus, convPage, notify]);

  useEffect(() => {
    void loadConfig();
  }, [loadConfig]);

  // Sync URL query (?tab=inbox&conversation=...) when Admin clicks a live notification popup
  useEffect(() => {
    if (requestedTab === 'inbox' || requestedTab === 'brain' || requestedTab === 'mcp' || requestedTab === 'config') {
      setTab(requestedTab);
    }
  }, [requestedTab]);

  useEffect(() => {
    if (tab !== 'inbox') return;
    void loadInbox(false);
    if (!autoSyncInbox) return;
    const timer = window.setInterval(() => {
      if (document.visibilityState !== 'hidden') {
        void loadInbox(true);
      }
    }, 5000);
    return () => window.clearInterval(timer);
  }, [tab, loadInbox, autoSyncInbox]);

  useEffect(() => {
    if (tab !== 'inbox' || !highlightedConvId || conversations.length === 0) return;
    const el = document.getElementById(`conv-${highlightedConvId}`);
    if (el) {
      el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }, [tab, highlightedConvId, conversations.length]);

  const handleSaveConfig = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const res = await api.put<{ message: string; config: AutomationConfigPayload }>('/admin/automation/config', {
        ai_enabled: aiEnabled,
        ai_playbook: aiPlaybook.trim() || null,
        telegram_enabled: tgEnabled,
        telegram_bot_token: tgBotToken.trim() || null,
        clear_telegram_bot_token: clearTgToken,
        telegram_bot_username: tgBotUsername.trim() || null,
        telegram_admin_chat_id: tgAdminChatId.trim() || null,
        mcp_public_enabled: mcpPublic,
      });
      syncForm(res.config);
      setTgBotToken('');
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

  const handleSyncTelegramReplies = async () => {
    setSyncTgBusy(true);
    try {
      const res = await api.post<{ ok: boolean; message: string; processed: number }>('/admin/automation/telegram/sync');
      notify(res.message, res.ok ? 'success' : 'error');
      await loadConfig();
      if (tab === 'inbox') {
        await loadInbox();
      }
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Telegram reply sync failed.', 'error');
    } finally {
      setSyncTgBusy(false);
    }
  };

  const handleConfigureMiniApp = async () => {
    setMiniAppBusy(true);
    try {
      const res = await api.post<{ ok: boolean; message: string }>('/admin/automation/telegram/setup-mini-app', {
        mini_app_url: customMiniAppHttpsUrl.trim() || null,
      });
      notify(res.message, res.ok ? 'success' : 'error');
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Mini App setup failed.', 'error');
    } finally {
      setMiniAppBusy(false);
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

  const handleDownloadAttachment = async (att: { public_id: string; original_name: string; download_url?: string }) => {
    if (!att.download_url) return;
    setDownloadingAttId(att.public_id);
    try {
      const response = await fetch(att.download_url, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
          Accept: '*/*',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
      if (!response.ok) {
        throw new Error(`Download failed (${response.status})`);
      }
      const blob = await response.blob();
      const objectUrl = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = objectUrl;
      link.download = att.original_name || 'client-document';
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
      notify(`Downloaded "${att.original_name}" securely.`, 'success');
    } catch (err) {
      notify(err instanceof Error ? err.message : 'Could not download client document.', 'error');
    } finally {
      setDownloadingAttId(null);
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
        title="AI Concierge, Multi-LLM Registry, Telegram Bot & MCP Console"
        description="Manage Google DeepMind Gemini, OpenAI, and custom LLM providers with AES-256 encrypted keys, plus explicit-consent two-way Telegram human handoff and Model Context Protocol (MCP) tools."
      />

      <Tabs<AutomationTab>
        value={tab}
        onChange={setTab}
        items={[
          { value: 'config', label: 'LLM & Telegram Setup', count: config.llm_providers?.length },
          { value: 'brain', label: 'Self-Learning & Tuning' },
          { value: 'inbox', label: 'Live Handoff Inbox' },
          { value: 'mcp', label: 'MCP Server & Tools', count: mcpTools.length },
        ]}
      />

      {tab === 'brain' && <BrainLearningStudioTab notify={notify} />}

      {tab === 'config' && (
        <div className="space-y-6">
          {/* Multi-LLM Provider Registry (Built-In Defaults: Google DeepMind Gemini, OpenAI + Custom LLMs) */}
          <LlmProviderRegistryCard
            config={config}
            notify={notify}
            onConfigUpdated={async (nextCfg) => {
              syncForm(nextCfg);
              await refreshBootstrap();
            }}
          />

          <form onSubmit={(e) => void handleSaveConfig(e)} className="space-y-6">
            {/* Laravel AI SDK Concierge Activation & Playbook Card */}
            <div className="df-card space-y-4 p-6">
              <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-hairline)] pb-4">
                <div className="flex items-center gap-2.5">
                  <BrainCircuit className="h-5 w-5 text-[var(--accent)]" />
                  <div>
                    <h2 className="text-base font-bold text-[var(--text-primary)]">Autonomous AI Brain &amp; Client Concierge</h2>
                    <p className="text-xs text-[var(--text-secondary)]">
                      Active Default LLM:{' '}
                      <strong className="text-[var(--text-primary)]">{config.ai_provider_name ?? config.ai_provider}</strong>{' '}
                      (<code className="font-mono">{config.ai_model ?? config.ai_provider}</code>) · Uses 8 live DB-backed{' '}
                      <code className="font-mono">Laravel\Ai\Contracts\Tool</code> classes + zero-key bilingual intake brain.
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
                    <AlertTriangle className="h-3.5 w-3.5" /> Required before activating AI Concierge (configure your active Default LLM above):
                  </p>
                  <ul className="list-disc pl-4">
                    {config.ai_readiness_errors.map((e, idx) => <li key={idx}>{e}</li>)}
                  </ul>
                </div>
              )}

              <div>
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

          {/* Two-Way Telegram Bot Card */}
          <div className="df-card space-y-4 p-6">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-hairline)] pb-4">
              <div className="flex items-center gap-2.5">
                <BrandIcon name="telegram" className="h-5 w-5 text-[var(--accent)]" />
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

            {/* Telegram Admin Mini App & Dual-Transport Live Sync Panel */}
            <div className="space-y-3 rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)]/35 p-4 text-xs">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                  <Smartphone className="h-4 w-4 text-[var(--accent)]" />
                  <span className="font-bold text-[var(--text-primary)]">Telegram Admin Mini App &amp; Reply Sync</span>
                  <Badge tone="emerald">
                    {config.telegram_webhook_info?.transport_mode === 'webhook'
                      ? 'HTTPS Push Webhook'
                      : 'Auto Polling Sync (Local Ready)'}
                  </Badge>
                  {(config.telegram_webhook_info?.pending_update_count ?? 0) > 0 && (
                    <Badge tone="amber">
                      {config.telegram_webhook_info?.pending_update_count} Pending Reply(s)
                    </Badge>
                  )}
                </div>
                <Link
                  to="/tg-admin"
                  className="inline-flex min-h-8 items-center gap-1.5 rounded-lg bg-[var(--accent)] px-3 py-1 font-semibold text-[var(--accent-fg)] transition-opacity hover:opacity-90"
                >
                  <Smartphone className="h-3.5 w-3.5" /> Open Admin Mini App <ExternalLink className="h-3 w-3" />
                </Link>
              </div>
              <p className="leading-relaxed text-[var(--text-secondary)]">
                Type directly in your Telegram bot chat (no <code className="font-mono">/reply</code> command needed!) to answer
                the active visitor live on the site and auto-teach the AI Brain — or tap <strong>💬 Reply Here</strong> / swipe-reply
                when juggling multiple visitors. On localhost HTTP, inbound replies sync automatically via{' '}
                <code className="font-mono">getUpdates</code> every 3s while chats are open.
              </p>
              <div className="grid gap-3 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block font-mono text-[10px] uppercase text-[var(--text-muted)]">
                    Mini App Endpoint
                  </label>
                  <div className="flex items-center gap-2">
                    <code className="flex-1 truncate rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 font-mono text-[11px]">
                      {config.telegram_mini_app_url ?? `${window.location.origin}/tg-admin`}
                    </code>
                    <CopyButton
                      text={config.telegram_mini_app_url ?? `${window.location.origin}/tg-admin`}
                      label="Copy"
                    />
                  </div>
                </div>
                <div>
                  <label className="mb-1 block font-mono text-[10px] uppercase text-[var(--text-muted)]">
                    Public HTTPS Mini App URL (optional for Telegram Menu Button)
                  </label>
                  <input
                    value={customMiniAppHttpsUrl}
                    onChange={(e) => setCustomMiniAppHttpsUrl(e.target.value)}
                    placeholder="https://www.shamimstack.com/tg-admin"
                    className="df-input py-1.5 font-mono text-xs"
                  />
                </div>
              </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border-hairline)] pt-4">
              <div className="flex flex-wrap gap-2">
                <Button type="button" size="sm" variant="primary" loading={syncTgBusy} onClick={() => void handleSyncTelegramReplies()}>
                  <RefreshCcw className="h-3.5 w-3.5" /> Sync Replies from Telegram
                </Button>
                <Button type="button" size="sm" variant="secondary" loading={miniAppBusy} onClick={() => void handleConfigureMiniApp()}>
                  <Smartphone className="h-3.5 w-3.5" /> Sync Bot Commands &amp; Mini App
                </Button>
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
        </div>
      )}

      {tab === 'inbox' && (
        <div className="space-y-4">
          <div className="df-card flex flex-wrap items-center justify-between gap-3 p-4">
            <div className="flex flex-wrap items-center gap-2">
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
                <option value="awaiting_handoff_permission">Awaiting Permission</option>
                <option value="ai_active">AI Active</option>
                <option value="resolved">Resolved</option>
              </select>
              <button
                type="button"
                onClick={() => setOnlineOnlyFilter((v) => !v)}
                className={`inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border px-3 py-1.5 font-mono text-[11px] font-semibold transition-colors ${
                  onlineOnlyFilter
                    ? 'border-emerald-500/50 bg-emerald-500/15 text-emerald-500'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                }`}
              >
                <span className={`h-2 w-2 rounded-full ${onlineOnlyFilter ? 'bg-emerald-500' : 'bg-[var(--text-muted)]'}`} />
                Online Now ({conversations.filter((c) => c.visitor_is_online).length})
              </button>
              <button
                type="button"
                onClick={() => setAutoSyncInbox((v) => !v)}
                className={`inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border px-3 py-1.5 font-mono text-[11px] font-semibold transition-colors ${
                  autoSyncInbox
                    ? 'border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-muted)]'
                }`}
              >
                <span className={`h-2 w-2 rounded-full ${autoSyncInbox ? 'animate-pulse bg-[var(--accent)]' : 'bg-[var(--text-muted)]'}`} />
                {autoSyncInbox ? 'Live Sync (5s)' : 'Sync Paused'}
              </button>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <Button type="button" size="sm" variant="primary" loading={syncTgBusy} onClick={() => void handleSyncTelegramReplies()}>
                <RefreshCcw className="h-3.5 w-3.5" /> Sync Telegram Replies
              </Button>
              <Link
                to="/tg-admin"
                className="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-1.5 text-xs font-semibold text-[var(--text-primary)] hover:border-[var(--accent)]"
              >
                <Smartphone className="h-3.5 w-3.5 text-[var(--accent)]" /> Mini App
              </Link>
              <Button type="button" size="sm" variant="secondary" onClick={() => void loadInbox(false)}>
                <RefreshCcw className="h-3.5 w-3.5" /> Refresh Inbox
              </Button>
            </div>
          </div>

          {loadingInbox ? (
            <PageLoader label="Loading concierge conversations..." />
          ) : (onlineOnlyFilter ? conversations.filter((c) => c.visitor_is_online) : conversations).length === 0 ? (
            <EmptyState
              title={onlineOnlyFilter ? 'No visitors online right now' : 'No assistant conversations yet'}
              description="Visitor questions and Telegram human-handoff requests from the floating Project Assistant appear here in real time."
            />
          ) : (
            <>
              <div className="space-y-4">
                {(onlineOnlyFilter ? conversations.filter((c) => c.visitor_is_online) : conversations).map((conv) => (
                  <div
                    key={conv.public_id}
                    id={`conv-${conv.public_id}`}
                    className={`df-card space-y-3 p-5 transition-shadow ${
                      highlightedConvId === conv.public_id ? 'ring-2 ring-[var(--accent)]' : ''
                    }`}
                  >
                    <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[var(--border-hairline)] pb-3">
                      <div>
                        <div className="flex flex-wrap items-center gap-2">
                          <MessageSquare className="h-4 w-4 text-[var(--accent)]" />
                          <span className="font-mono text-xs font-bold text-[var(--text-primary)]">{conv.short_ref}</span>
                          <Badge tone={statusTone(conv.status)}>{conv.status.replace(/_/g, ' ')}</Badge>
                          {conv.mode && <Badge tone="neutral">{conv.mode}</Badge>}
                          {conv.locale && <Badge tone="neutral">{conv.locale.toUpperCase()}</Badge>}
                          {typeof conv.lead_score === 'number' && conv.lead_score > 10 && (
                            <Badge tone={conv.lead_score >= 70 ? 'emerald' : 'amber'}>
                              Score {conv.lead_score}/100
                            </Badge>
                          )}
                          {conv.pricing_estimate?.ready && conv.pricing_estimate.formatted_usd && (
                            <Badge tone="emerald">
                              <Calculator className="h-3 w-3" /> {conv.pricing_estimate.formatted_usd}
                            </Badge>
                          )}
                          {conv.contact_inquiry_id && <Badge tone="emerald">BRIEF-#{conv.contact_inquiry_id}</Badge>}
                        </div>
                        <p className="mt-1 text-xs text-[var(--text-secondary)]">
                          {conv.is_authenticated_member && (
                            <span className="mr-1.5 inline-flex items-center rounded bg-[var(--accent-soft)] px-1.5 py-0.5 font-mono text-[9.5px] font-semibold text-[var(--accent-ink)]">
                              Verified Member #{conv.user_id}
                            </span>
                          )}
                          <span
                            className={`mr-1.5 inline-flex items-center gap-1 rounded px-1.5 py-0.5 font-mono text-[9.5px] font-semibold ${
                              conv.visitor_is_online
                                ? 'bg-emerald-500/15 text-emerald-500'
                                : 'bg-[var(--bg-subtle)] text-[var(--text-muted)]'
                            }`}
                          >
                            <span
                              className={`h-1.5 w-1.5 rounded-full ${
                                conv.visitor_is_online ? 'bg-emerald-500' : 'bg-[var(--text-muted)]'
                              }`}
                            />
                            {conv.visitor_is_online ? 'In Chat' : 'Away'}
                          </span>
                          {conv.visitor_name ?? 'Anonymous Visitor'}
                          {conv.visitor_email ? ` <${conv.visitor_email}>` : ''}
                          {conv.visitor_company ? ` · ${conv.visitor_company}` : ''}
                          {(conv.client_phone || conv.intake_data?.client_phone)
                            ? ` · ${conv.client_phone ?? conv.intake_data?.client_phone}`
                            : ''}{' '}
                          · Updated {formatDate(conv.last_message_at)}
                        </p>
                        {conv.handoff_reason && (
                          <p className="mt-1 font-mono text-[11px] text-[var(--amber-ink)]">Handoff: {conv.handoff_reason}</p>
                        )}
                      </div>
                      <div className="flex flex-wrap items-center gap-2">
                        {conv.status !== 'resolved' && (
                          <Button
                            type="button"
                            size="sm"
                            variant="secondary"
                            onClick={() => void setConversationStatus(conv.public_id, 'resolved')}
                          >
                            <CheckCircle2 className="h-3.5 w-3.5 text-[var(--accent)]" /> Mark Resolved
                          </Button>
                        )}
                        {conv.status !== 'ai_active' && (
                          <Button
                            type="button"
                            size="sm"
                            variant="secondary"
                            onClick={() => void setConversationStatus(conv.public_id, 'ai_active')}
                          >
                            <BrainCircuit className="h-3.5 w-3.5 text-[var(--accent)]" /> Resume AI
                          </Button>
                        )}
                        <select
                          value={conv.status}
                          aria-label={`Status for ${conv.short_ref}`}
                          onChange={(e) =>
                            void setConversationStatus(conv.public_id, e.target.value as AiConversationItem['status'])
                          }
                          className="df-input w-44 py-1 text-xs"
                        >
                          <option value="ai_active">AI Active</option>
                          <option value="awaiting_handoff_permission">Awaiting Permission</option>
                          <option value="human_handoff">Human Handoff</option>
                          <option value="resolved">Resolved</option>
                          <option value="closed">Closed</option>
                        </select>
                      </div>
                    </div>

                    {conv.intake_data && (conv.intake_data.project_title || conv.intake_data.project_category || (conv.intake_data.features && conv.intake_data.features.length > 0)) && (
                      <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/45 p-3 text-xs">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                          <span className="inline-flex items-center gap-1.5 font-semibold text-[var(--text-primary)]">
                            <ClipboardList className="h-3.5 w-3.5 text-[var(--accent)]" />
                            {conv.intake_data.project_title ?? conv.intake_data.project_category ?? 'Captured Project Scope'}
                          </span>
                          {conv.intake_progress && (
                            <span className="font-mono text-[10px] text-[var(--accent)]">
                              {conv.intake_progress.stage_label} ({conv.intake_progress.percent}%)
                            </span>
                          )}
                        </div>
                        <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-[var(--text-secondary)]">
                          {conv.intake_data.platform && <span>Platform: {conv.intake_data.platform}</span>}
                          {(conv.timeline || conv.intake_data.estimated_timeline) && (
                            <span>Timeline: {conv.timeline ?? conv.intake_data.estimated_timeline}</span>
                          )}
                          {(conv.budget_range || conv.intake_data.estimated_range) && (
                            <span>Budget: {conv.budget_range ?? conv.intake_data.estimated_range}</span>
                          )}
                          {conv.intake_data.client_phone && <span>Phone: {conv.intake_data.client_phone}</span>}
                        </div>
                        {conv.intake_data.features && conv.intake_data.features.length > 0 && (
                          <div className="mt-2 flex flex-wrap gap-1">
                            {conv.intake_data.features.map((feat) => (
                              <Badge key={feat} tone="neutral">
                                {feat}
                              </Badge>
                            ))}
                          </div>
                        )}
                        {conv.pricing_estimate?.ready && conv.pricing_estimate.formatted_bdt && (
                          <p className="mt-2 font-mono text-[11px] tabular-nums text-[var(--accent)]">
                            Dynamic Estimate: {conv.pricing_estimate.formatted_usd} ({conv.pricing_estimate.formatted_bdt}) ·{' '}
                            {conv.pricing_estimate.formatted_timeline} [{conv.pricing_estimate.confidence}]
                          </p>
                        )}
                      </div>
                    )}

                    {/* Stored Private Client Documentation Attachments */}
                    {conv.attachments && conv.attachments.length > 0 && (
                      <div className="space-y-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3 text-xs">
                        <p className="flex items-center gap-1.5 font-mono text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">
                          <FileText className="h-3.5 w-3.5 text-[var(--accent)]" />
                          Client Documents Stored on Bot ({conv.attachments.length})
                        </p>
                        <div className="space-y-1.5">
                          {conv.attachments.map((att) => (
                            <div
                              key={att.public_id}
                              className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/55 px-2.5 py-2"
                            >
                              <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-1.5">
                                  <span className="truncate font-semibold text-[var(--text-primary)]">{att.original_name}</span>
                                  <Badge tone={att.scan_status === 'clean' ? 'emerald' : 'danger'}>
                                    {att.scan_status === 'clean' ? (
                                      <ShieldCheck className="h-3 w-3" />
                                    ) : (
                                      <ShieldAlert className="h-3 w-3" />
                                    )}
                                    {att.scan_status}
                                  </Badge>
                                  <span className="font-mono text-[10px] tabular-nums text-[var(--text-muted)]">
                                    {Math.max(1, Math.round(att.size_bytes / 1024))} KB · sha256:{att.sha256_short}
                                  </span>
                                </div>
                                {att.excerpt && (
                                  <p className="mt-1 line-clamp-2 text-[11px] text-[var(--text-secondary)]">
                                    {att.excerpt}
                                  </p>
                                )}
                              </div>
                              {att.download_url && (
                                <Button
                                  type="button"
                                  size="sm"
                                  variant="secondary"
                                  loading={downloadingAttId === att.public_id}
                                  onClick={() => void handleDownloadAttachment(att)}
                                >
                                  <Download className="h-3 w-3 text-[var(--accent)]" /> Download
                                </Button>
                              )}
                            </div>
                          ))}
                        </div>
                      </div>
                    )}

                    <div className="max-h-60 space-y-2 overflow-y-auto rounded-lg bg-[var(--bg-subtle)]/50 p-3 text-xs">
                      {(conv.messages ?? []).map((m) => (
                        <div key={m.id} className="leading-relaxed">
                          <span className="font-mono font-semibold text-[var(--accent)]">
                            [{m.sender_type.toUpperCase()}] {m.sender_name ?? ''}:
                          </span>{' '}
                          <span className="whitespace-pre-line text-[var(--text-primary)]">{m.body}</span>
                          {m.feedback === 'helpful' && (
                            <span className="ml-2 inline-flex items-center gap-0.5 rounded bg-[var(--accent-soft)] px-1.5 py-0.5 font-mono text-[10px] text-[var(--accent-ink)]">
                              <ThumbsUp className="h-2.5 w-2.5" /> Helpful
                            </span>
                          )}
                          {m.feedback === 'unhelpful' && (
                            <span className="ml-2 inline-flex items-center gap-0.5 rounded bg-[var(--danger-soft)] px-1.5 py-0.5 font-mono text-[10px] text-[var(--danger-ink)]">
                              <ThumbsDown className="h-2.5 w-2.5" /> Needs tuning
                            </span>
                          )}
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
