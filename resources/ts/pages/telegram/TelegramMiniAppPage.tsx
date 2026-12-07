import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import {
  ArrowLeft,
  Bot,
  BrainCircuit,
  Calculator,
  CheckCircle2,
  Download,
  ExternalLink,
  FileText,
  Headphones,
  MessageSquare,
  Moon,
  Radio,
  RefreshCcw,
  Send,
  ShieldAlert,
  ShieldCheck,
  Sparkles,
  Sun,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import { Alert, Badge, Button, EmptyState, PageLoader, formatDate, statusTone } from '@/design-system';
import type {
  AiAttachmentItem,
  AiConversationItem,
  AiKnowledgeEntryItem,
  TelegramMiniAppBootstrapPayload,
} from '@/types/api';

interface TelegramWebAppSdk {
  initData?: string;
  colorScheme?: 'light' | 'dark';
  ready?: () => void;
  expand?: () => void;
  HapticFeedback?: {
    impactOccurred?: (style: 'light' | 'medium' | 'heavy') => void;
    notificationOccurred?: (type: 'success' | 'warning' | 'error') => void;
  };
  BackButton?: {
    show?: () => void;
    hide?: () => void;
    onClick?: (cb: () => void) => void;
    offClick?: (cb: () => void) => void;
  };
}

declare global {
  interface Window {
    Telegram?: {
      WebApp?: TelegramWebAppSdk;
    };
  }
}

type MiniAppTab = 'inbox' | 'brain' | 'status';

const QUICK_REPLIES = [
  'Thanks for reaching out! I am reviewing your requirements right now.',
  'Got your document — let us schedule a quick 15-minute architecture call.',
  'Yes, we support bKash, Nagad, SSLCommerz, and Stripe with full webhook verification.',
  'Everything is set! Feel free to message here anytime if you need anything else.',
];

function getTelegramSdk(): TelegramWebAppSdk | null {
  if (typeof window === 'undefined') return null;
  return window.Telegram?.WebApp ?? null;
}

export function TelegramMiniAppPage() {
  useDocumentTitle('Telegram Admin Mini App');
  const { theme, toggleTheme, notify } = useApp();
  const [searchParams, setSearchParams] = useSearchParams();

  const [tab, setTab] = useState<MiniAppTab>('inbox');
  const [statusFilter, setStatusFilter] = useState<string>('');
  const [data, setData] = useState<TelegramMiniAppBootstrapPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [selectedPublicId, setSelectedPublicId] = useState<string | null>(() => searchParams.get('conv'));

  // Action states
  const [replyText, setReplyText] = useState('');
  const [sendingReply, setSendingReply] = useState(false);
  const [syncing, setSyncing] = useState(false);
  const [updatingStatus, setUpdatingStatus] = useState(false);
  const [trainingBrain, setTrainingBrain] = useState(false);
  const [moderatingId, setModeratingId] = useState<number | null>(null);
  const [downloadingId, setDownloadingId] = useState<string | null>(null);

  const chatEndRef = useRef<HTMLDivElement | null>(null);

  const initData = useMemo(() => getTelegramSdk()?.initData?.trim() ?? '', []);

  const authHeaders = useMemo<Record<string, string>>(() => {
    const out: Record<string, string> = {};
    if (initData) out['X-Telegram-Init-Data'] = initData;
    return out;
  }, [initData]);

  // Initialize Telegram WebApp SDK when running inside Telegram client
  useEffect(() => {
    const tg = getTelegramSdk();
    if (!tg) return;
    tg.ready?.();
    tg.expand?.();
  }, []);

  // Native Telegram BackButton integration when inside a conversation thread
  useEffect(() => {
    const tg = getTelegramSdk();
    if (!tg?.BackButton) return;
    const handleBack = () => {
      setSelectedPublicId(null);
      setSearchParams({}, { replace: true });
    };

    if (selectedPublicId) {
      tg.BackButton.show?.();
      tg.BackButton.onClick?.(handleBack);
    } else {
      tg.BackButton.hide?.();
    }

    return () => {
      tg.BackButton?.offClick?.(handleBack);
    };
  }, [selectedPublicId, setSearchParams]);

  const loadBootstrap = useCallback(
    async (silent = false) => {
      if (!silent) setLoading(true);
      setError(null);
      try {
        const qs = statusFilter ? `?status=${encodeURIComponent(statusFilter)}` : '';
        const res = await api.get<TelegramMiniAppBootstrapPayload>(
          `/telegram-mini-app/bootstrap${qs}`,
          undefined,
          authHeaders,
        );
        setData(res);
      } catch (err) {
        setError(
          err instanceof ApiError
            ? err.firstError()
            : 'Unable to authenticate Telegram Admin Mini App. Open from your authorized Telegram bot or sign in as Admin.',
        );
      } finally {
        if (!silent) setLoading(false);
      }
    },
    [authHeaders, statusFilter],
  );

  useEffect(() => {
    void loadBootstrap(false);
  }, [loadBootstrap]);

  // Gentle live refresh every 6s while visible
  useEffect(() => {
    const timer = window.setInterval(() => {
      if (!document.hidden && !sendingReply) {
        void loadBootstrap(true);
      }
    }, 6000);
    return () => window.clearInterval(timer);
  }, [loadBootstrap, sendingReply]);

  const selectedConversation: AiConversationItem | null = useMemo(() => {
    if (!selectedPublicId || !data) return null;
    return data.conversations.find((c) => c.public_id === selectedPublicId) ?? null;
  }, [selectedPublicId, data]);

  useEffect(() => {
    if (selectedConversation) {
      chatEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }
  }, [selectedConversation?.messages?.length, selectedConversation]);

  const handleOpenConversation = (publicId: string) => {
    getTelegramSdk()?.HapticFeedback?.impactOccurred?.('light');
    setSelectedPublicId(publicId);
    setSearchParams({ conv: publicId }, { replace: true });
  };

  const handleCloseConversation = () => {
    setSelectedPublicId(null);
    setSearchParams({}, { replace: true });
  };

  const handleSendReply = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedConversation || !replyText.trim() || sendingReply) return;

    setSendingReply(true);
    try {
      const res = await api.post<{ message: string; telegram_synced: boolean }>(
        `/telegram-mini-app/conversations/${selectedConversation.public_id}/reply`,
        { body: replyText.trim() },
        authHeaders,
      );
      setReplyText('');
      getTelegramSdk()?.HapticFeedback?.notificationOccurred?.('success');
      notify(res.message, 'success');
      await loadBootstrap(true);
    } catch (err) {
      getTelegramSdk()?.HapticFeedback?.notificationOccurred?.('error');
      notify(err instanceof ApiError ? err.firstError() : 'Failed to deliver reply.', 'error');
    } finally {
      setSendingReply(false);
    }
  };

  const handleUpdateStatus = async (nextStatus: AiConversationItem['status']) => {
    if (!selectedConversation || updatingStatus) return;
    setUpdatingStatus(true);
    try {
      const res = await api.patch<{ message: string }>(
        `/telegram-mini-app/conversations/${selectedConversation.public_id}/status`,
        { status: nextStatus },
        authHeaders,
      );
      getTelegramSdk()?.HapticFeedback?.impactOccurred?.('medium');
      notify(res.message, 'success');
      await loadBootstrap(true);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Status update failed.', 'error');
    } finally {
      setUpdatingStatus(false);
    }
  };

  const handleSyncTelegram = async () => {
    setSyncing(true);
    try {
      const res = await api.post<{ ok: boolean; message: string; processed: number }>(
        '/telegram-mini-app/sync',
        undefined,
        authHeaders,
      );
      getTelegramSdk()?.HapticFeedback?.notificationOccurred?.(res.ok ? 'success' : 'warning');
      notify(res.message, res.ok ? 'success' : 'error');
      await loadBootstrap(true);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Telegram sync failed.', 'error');
    } finally {
      setSyncing(false);
    }
  };

  const handleModerateEntry = async (entry: AiKnowledgeEntryItem, nextStatus: 'approved' | 'quarantined') => {
    setModeratingId(entry.id);
    try {
      const res = await api.put<{ message: string }>(
        `/telegram-mini-app/brain/entries/${entry.id}`,
        { status: nextStatus },
        authHeaders,
      );
      getTelegramSdk()?.HapticFeedback?.impactOccurred?.('light');
      notify(res.message, 'success');
      await loadBootstrap(true);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Moderation failed.', 'error');
    } finally {
      setModeratingId(null);
    }
  };

  const handleTrainBrain = async () => {
    setTrainingBrain(true);
    try {
      const res = await api.post<{ message: string }>('/telegram-mini-app/brain/train', undefined, authHeaders);
      getTelegramSdk()?.HapticFeedback?.notificationOccurred?.('success');
      notify(res.message, 'success');
      await loadBootstrap(true);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Self-training failed.', 'error');
    } finally {
      setTrainingBrain(false);
    }
  };

  const handleDownloadAttachment = async (att: AiAttachmentItem) => {
    if (!att.download_url) return;
    setDownloadingId(att.public_id);
    try {
      const res = await fetch(att.download_url, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
          Accept: '*/*',
          'X-Requested-With': 'XMLHttpRequest',
          ...authHeaders,
        },
      });
      if (!res.ok) throw new Error(`Download failed (${res.status})`);
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = att.original_name || 'client-document';
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.setTimeout(() => URL.revokeObjectURL(url), 1000);
      notify(`Downloaded "${att.original_name}" securely.`, 'success');
    } catch (err) {
      notify(err instanceof Error ? err.message : 'Download failed.', 'error');
    } finally {
      setDownloadingId(null);
    }
  };

  if (loading && !data) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-[var(--bg-canvas)] p-6">
        <PageLoader label="Connecting Telegram Admin Mini App..." />
      </div>
    );
  }

  if (error || !data) {
    return (
      <div className="mx-auto flex min-h-screen max-w-md flex-col justify-center bg-[var(--bg-canvas)] p-5">
        <Alert tone="danger" title="Telegram Admin Mini App Locked">
          <p>{error ?? 'Authorization required.'}</p>
          <div className="mt-3 flex flex-wrap gap-2">
            <Button type="button" size="sm" variant="secondary" onClick={() => void loadBootstrap(false)}>
              <RefreshCcw className="h-3.5 w-3.5" /> Retry
            </Button>
            <Link
              to="/login"
              className="inline-flex items-center gap-1 rounded-lg bg-[var(--accent)] px-3 py-1.5 text-xs font-semibold text-[var(--accent-fg)]"
            >
              Admin Sign In
            </Link>
          </div>
        </Alert>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-[var(--bg-canvas)] text-[var(--text-primary)]">
      {/* Native Mobile-First Sheet Shell (centered on desktop, edge-to-edge on mobile) */}
      <div className="mx-auto flex min-h-screen w-full max-w-xl flex-col border-x border-[var(--border-hairline)] bg-[var(--bg-canvas)]">
        {/* Sticky Native Header */}
        <header className="sticky top-0 z-30 flex h-14 items-center justify-between gap-2 border-b border-[var(--border-hairline)] bg-[var(--bg-surface)]/95 px-3.5 backdrop-blur-md">
          <div className="flex min-w-0 items-center gap-2.5">
            {selectedConversation ? (
              <button
                type="button"
                onClick={handleCloseConversation}
                aria-label="Back to inbox"
                className="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-primary)]"
              >
                <ArrowLeft className="h-4 w-4" />
              </button>
            ) : (
              <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[var(--accent)] text-[var(--accent-fg)]">
                <Bot className="h-4.5 w-4.5" />
              </span>
            )}
            <div className="min-w-0">
              <p className="truncate text-sm font-bold leading-tight text-[var(--text-primary)]">
                {selectedConversation
                  ? selectedConversation.visitor_name || selectedConversation.short_ref
                  : 'Admin Mini App'}
              </p>
              <p className="flex min-w-0 items-center gap-1.5 font-mono text-[10px] text-[var(--text-muted)]">
                <span className="h-1.5 w-1.5 shrink-0 rounded-full bg-emerald-500" />
                <span className="min-w-0 truncate">
                  {selectedConversation
                    ? `${selectedConversation.short_ref} · ${selectedConversation.status.replace(/_/g, ' ')}`
                    : `@${data.bot.username ?? 'bot'} · ${data.auth_mode === 'telegram_webapp' ? 'HMAC Auth' : 'Admin'}`}
                </span>
              </p>
            </div>
          </div>

          <div className="flex shrink-0 items-center gap-1.5">
            <button
              type="button"
              onClick={() => void handleSyncTelegram()}
              disabled={syncing}
              aria-label="Sync Telegram replies"
              title="Pull latest Telegram replies"
              className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--accent)]"
            >
              <RefreshCcw className={`h-3.5 w-3.5 ${syncing ? 'animate-spin' : ''}`} />
            </button>
            <button
              type="button"
              onClick={toggleTheme}
              aria-label="Toggle theme"
              className="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]"
            >
              {theme === 'dark' ? <Sun className="h-3.5 w-3.5" /> : <Moon className="h-3.5 w-3.5" />}
            </button>
            {data.auth_mode !== 'telegram_webapp' && (
              <Link
                to="/admin/automation"
                title="Open Full Admin Console"
                aria-label="Open Full Admin Console"
                className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:text-[var(--accent)]"
              >
                <ExternalLink className="h-3.5 w-3.5" />
              </Link>
            )}
          </div>
        </header>

        {/* Main Scrollable Content */}
        <main className="flex-1 overflow-y-auto px-3.5 py-4 pb-24">
          {/* CONVERSATION DETAIL VIEW */}
          {selectedConversation ? (
            <div className="space-y-3.5">
              {/* Quick Status Action Strip */}
              <div className="df-card flex flex-wrap items-center justify-between gap-2 p-3">
                <div className="flex flex-wrap items-center gap-1.5">
                  <Badge tone={statusTone(selectedConversation.status)}>
                    {selectedConversation.status.replace(/_/g, ' ')}
                  </Badge>
                  {typeof selectedConversation.lead_score === 'number' && (
                    <Badge tone={selectedConversation.lead_score >= 70 ? 'emerald' : 'amber'}>
                      Score {selectedConversation.lead_score}
                    </Badge>
                  )}
                </div>
                <div className="flex flex-wrap items-center gap-1.5">
                  {selectedConversation.status !== 'ai_active' && (
                    <Button
                      type="button"
                      size="sm"
                      variant="secondary"
                      loading={updatingStatus}
                      onClick={() => void handleUpdateStatus('ai_active')}
                    >
                      <BrainCircuit className="h-3.5 w-3.5" /> Resume AI
                    </Button>
                  )}
                  {selectedConversation.status !== 'resolved' && (
                    <Button
                      type="button"
                      size="sm"
                      variant="primary"
                      loading={updatingStatus}
                      onClick={() => void handleUpdateStatus('resolved')}
                    >
                      <CheckCircle2 className="h-3.5 w-3.5" /> Resolve
                    </Button>
                  )}
                </div>
              </div>

              {/* Dynamic Pricing & Client Info Card */}
              {(selectedConversation.pricing_estimate?.ready ||
                selectedConversation.visitor_email ||
                (selectedConversation.attachments && selectedConversation.attachments.length > 0)) && (
                <div className="df-card space-y-2.5 p-3.5 text-xs">
                  {selectedConversation.visitor_email && (
                    <p className="text-[var(--text-secondary)]">
                      <strong className="text-[var(--text-primary)]">{selectedConversation.visitor_name ?? 'Visitor'}</strong>{' '}
                      · {selectedConversation.visitor_email}
                      {selectedConversation.visitor_company ? ` (${selectedConversation.visitor_company})` : ''}
                    </p>
                  )}
                  {selectedConversation.pricing_estimate?.ready && (
                    <div className="rounded-lg border border-[var(--accent-border)] bg-[var(--accent-soft)]/50 px-3 py-2">
                      <p className="flex items-center gap-1 font-mono text-[10px] font-semibold uppercase text-[var(--accent-ink)]">
                        <Calculator className="h-3 w-3" /> Dynamic Estimate ({selectedConversation.pricing_estimate.confidence})
                      </p>
                      <p className="mt-0.5 font-mono text-sm font-bold tabular-nums text-[var(--text-primary)]">
                        {selectedConversation.pricing_estimate.formatted_usd}{' '}
                        <span className="text-xs font-normal text-[var(--text-secondary)]">
                          ({selectedConversation.pricing_estimate.formatted_bdt})
                        </span>
                      </p>
                    </div>
                  )}
                  {selectedConversation.attachments && selectedConversation.attachments.length > 0 && (
                    <div className="space-y-1.5 border-t border-[var(--border-hairline)] pt-2">
                      <p className="font-mono text-[10px] font-bold uppercase text-[var(--text-muted)]">
                        Client Docs ({selectedConversation.attachments.length})
                      </p>
                      {selectedConversation.attachments.map((att) => (
                        <div
                          key={att.public_id}
                          className="flex items-center justify-between gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-2"
                        >
                          <div className="flex min-w-0 items-center gap-1.5">
                            <FileText className="h-3.5 w-3.5 shrink-0 text-[var(--accent)]" />
                            <span className="truncate font-medium text-[var(--text-primary)]">{att.original_name}</span>
                            <Badge tone={att.scan_status === 'clean' ? 'emerald' : 'danger'}>{att.scan_status}</Badge>
                          </div>
                          <Button
                            type="button"
                            size="sm"
                            variant="secondary"
                            loading={downloadingId === att.public_id}
                            onClick={() => void handleDownloadAttachment(att)}
                          >
                            <Download className="h-3 w-3" />
                          </Button>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              )}

              {/* Live Message Bubbles */}
              <div className="space-y-2.5">
                {(selectedConversation.messages ?? []).map((msg) => {
                  const isAdmin = msg.sender_type === 'human_admin' || msg.sender_type === 'admin';
                  const isVisitor = msg.sender_type === 'visitor';
                  const isSystem = msg.sender_type === 'system';

                  if (isSystem) {
                    return (
                      <div
                        key={msg.id}
                        className="rounded-lg border border-[var(--accent-border)] bg-[var(--accent-soft)]/50 px-3 py-2 text-center text-[11px] text-[var(--accent-ink)]"
                      >
                        {msg.body}
                      </div>
                    );
                  }

                  return (
                    <div key={msg.id} className={`flex flex-col ${isAdmin ? 'items-end' : 'items-start'}`}>
                      <span className="mb-1 font-mono text-[10px] text-[var(--text-muted)]">
                        {isAdmin ? 'You (Admin)' : isVisitor ? selectedConversation.visitor_name ?? 'Visitor' : 'AI Brain'}
                      </span>
                      <div
                        className={`max-w-[88%] rounded-2xl px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-line ${
                          isAdmin
                            ? 'bg-[var(--accent)] font-medium text-[var(--accent-fg)]'
                            : isVisitor
                              ? 'border border-[var(--border-strong)] bg-[var(--bg-surface)] text-[var(--text-primary)]'
                              : 'border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]'
                        }`}
                      >
                        {msg.body}
                      </div>
                    </div>
                  );
                })}
                <div ref={chatEndRef} />
              </div>

              {/* 1-Tap Quick Reply Chips */}
              <div className="flex gap-1.5 overflow-x-auto pb-1">
                {QUICK_REPLIES.map((snippet) => (
                  <button
                    key={snippet}
                    type="button"
                    onClick={() => setReplyText(snippet)}
                    className="shrink-0 cursor-pointer rounded-full border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-3 py-1.5 text-[11px] text-[var(--text-secondary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--text-primary)]"
                  >
                    {snippet.slice(0, 42)}…
                  </button>
                ))}
              </div>
            </div>
          ) : tab === 'inbox' ? (
            /* INBOX LIST TAB */
            <div className="space-y-4">
              {/* Compact Live Telemetry Pills */}
              <div className="grid grid-cols-3 gap-2">
                <div className="df-card p-3">
                  <p className="text-[10.5px] font-medium text-[var(--text-muted)]">Live Handoffs</p>
                  <p className="mt-1 font-mono text-xl font-bold tabular-nums text-[var(--accent)]">
                    {data.stats.human_handoffs}
                  </p>
                </div>
                <div className="df-card p-3">
                  <p className="text-[10.5px] font-medium text-[var(--text-muted)]">Client Docs</p>
                  <p className="mt-1 font-mono text-xl font-bold tabular-nums text-[var(--text-primary)]">
                    {data.stats.documents_stored}
                  </p>
                </div>
                <div className="df-card p-3">
                  <p className="text-[10.5px] font-medium text-[var(--text-muted)]">New Leads</p>
                  <p className="mt-1 font-mono text-xl font-bold tabular-nums text-[var(--amber-ink)]">
                    {data.stats.unread_inquiries}
                  </p>
                </div>
              </div>

              {/* Filter Pills */}
              <div className="flex gap-1.5 overflow-x-auto pb-1">
                {[
                  { value: '', label: 'All Threads' },
                  { value: 'human_handoff', label: 'Live Handoff' },
                  { value: 'awaiting_handoff_permission', label: 'Awaiting' },
                  { value: 'ai_active', label: 'AI Active' },
                  { value: 'resolved', label: 'Resolved' },
                ].map((f) => (
                  <button
                    key={f.value || 'all'}
                    type="button"
                    onClick={() => setStatusFilter(f.value)}
                    className={`min-h-9 shrink-0 cursor-pointer rounded-lg border px-3 py-1.5 text-xs font-semibold transition-colors ${
                      statusFilter === f.value
                        ? 'border-[var(--accent)] bg-[var(--accent)] text-[var(--accent-fg)]'
                        : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)]'
                    }`}
                  >
                    {f.label}
                  </button>
                ))}
              </div>

              {data.conversations.length === 0 ? (
                <EmptyState
                  title="No conversations in this filter"
                  description="Client chats and Telegram handoffs appear here in real time."
                />
              ) : (
                <div className="space-y-2.5">
                  {data.conversations.map((conv) => {
                    const lastMsg = conv.messages?.[conv.messages.length - 1];
                    return (
                      <button
                        key={conv.public_id}
                        type="button"
                        onClick={() => handleOpenConversation(conv.public_id)}
                        className="df-card block w-full cursor-pointer p-3.5 text-left transition-colors hover:border-[var(--accent)]"
                      >
                        <div className="flex items-start justify-between gap-2">
                          <div className="min-w-0">
                            <p className="truncate text-sm font-bold text-[var(--text-primary)]">
                              {conv.visitor_name ?? 'Anonymous Visitor'}
                            </p>
                            <p className="mt-0.5 font-mono text-[10.5px] text-[var(--text-muted)]">
                              {conv.short_ref} · {formatDate(conv.last_message_at)}
                            </p>
                          </div>
                          <Badge tone={statusTone(conv.status)} className="shrink-0">
                            {conv.status.replace(/_/g, ' ')}
                          </Badge>
                        </div>

                        {lastMsg && (
                          <p className="mt-2 line-clamp-2 text-xs leading-relaxed text-[var(--text-secondary)]">
                            {lastMsg.body}
                          </p>
                        )}

                        <div className="mt-2.5 flex flex-wrap items-center gap-1.5">
                          {conv.pricing_estimate?.ready && conv.pricing_estimate.formatted_usd && (
                            <Badge tone="emerald">
                              <Calculator className="h-3 w-3" /> {conv.pricing_estimate.formatted_usd}
                            </Badge>
                          )}
                          {conv.attachments && conv.attachments.length > 0 && (
                            <Badge tone="neutral">
                              <FileText className="h-3 w-3" /> {conv.attachments.length} doc(s)
                            </Badge>
                          )}
                          {typeof conv.lead_score === 'number' && conv.lead_score > 15 && (
                            <Badge tone="amber">Score {conv.lead_score}</Badge>
                          )}
                        </div>
                      </button>
                    );
                  })}
                </div>
              )}
            </div>
          ) : tab === 'brain' ? (
            /* AI BRAIN QUICK MODERATION TAB */
            <div className="space-y-4">
              <div className="grid grid-cols-3 gap-2">
                <div className="df-card p-3">
                  <p className="text-[10.5px] font-medium text-[var(--text-muted)]">Approved</p>
                  <p className="mt-1 font-mono text-xl font-bold tabular-nums text-[var(--accent)]">
                    {data.brain_stats.approved_entries}
                  </p>
                </div>
                <div className="df-card p-3">
                  <p className="text-[10.5px] font-medium text-[var(--text-muted)]">Pending</p>
                  <p className="mt-1 font-mono text-xl font-bold tabular-nums text-[var(--amber-ink)]">
                    {data.brain_stats.pending_review}
                  </p>
                </div>
                <div className="df-card p-3">
                  <p className="text-[10.5px] font-medium text-[var(--text-muted)]">Quarantined</p>
                  <p className="mt-1 font-mono text-xl font-bold tabular-nums text-[var(--danger-ink)]">
                    {data.brain_stats.quarantined_entries}
                  </p>
                </div>
              </div>

              <Button
                type="button"
                variant="primary"
                className="min-h-11 w-full"
                loading={trainingBrain}
                onClick={() => void handleTrainBrain()}
              >
                <Sparkles className="h-4 w-4" /> Train AI Brain Now
              </Button>

              {data.brain_entries.length === 0 ? (
                <EmptyState
                  title="No AI Brain memories yet"
                  description="Tap 'Train AI Brain Now' to distill patterns from recent client chats."
                />
              ) : (
                <div className="space-y-2.5">
                  {data.brain_entries.map((entry) => (
                    <div key={entry.id} className="df-card space-y-2.5 p-3.5">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-xs font-bold text-[var(--text-primary)]">{entry.title}</p>
                        <Badge
                          tone={
                            entry.status === 'approved'
                              ? 'emerald'
                              : entry.status === 'quarantined'
                                ? 'danger'
                                : 'amber'
                          }
                        >
                          {entry.status.replace(/_/g, ' ')}
                        </Badge>
                      </div>
                      <p className="text-xs leading-relaxed text-[var(--text-secondary)]">{entry.content}</p>
                      <div className="flex items-center gap-2 pt-1">
                        {entry.status !== 'approved' && (
                          <Button
                            type="button"
                            size="sm"
                            variant="primary"
                            loading={moderatingId === entry.id}
                            onClick={() => void handleModerateEntry(entry, 'approved')}
                          >
                            <ShieldCheck className="h-3.5 w-3.5" /> Approve
                          </Button>
                        )}
                        {entry.status !== 'quarantined' && (
                          <Button
                            type="button"
                            size="sm"
                            variant="secondary"
                            loading={moderatingId === entry.id}
                            onClick={() => void handleModerateEntry(entry, 'quarantined')}
                          >
                            <ShieldAlert className="h-3.5 w-3.5" /> Quarantine
                          </Button>
                        )}
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </div>
          ) : (
            /* BOT STATUS & DIAGNOSTICS TAB */
            <div className="space-y-4">
              <div className="df-card space-y-3 p-4">
                <div className="flex items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <Radio className="h-4 w-4 text-[var(--accent)]" />
                    <h2 className="text-sm font-bold text-[var(--text-primary)]">Two-Way Bot Diagnostics</h2>
                  </div>
                  <Badge tone={data.bot.ready ? 'emerald' : 'amber'}>
                    {data.bot.ready ? 'Connected' : 'Setup Needed'}
                  </Badge>
                </div>

                <dl className="divide-y divide-[var(--border-hairline)] text-xs">
                  <div className="flex justify-between gap-2 py-2">
                    <dt className="text-[var(--text-muted)]">Bot Username</dt>
                    <dd className="font-mono font-semibold text-[var(--text-primary)]">@{data.bot.username ?? '—'}</dd>
                  </div>
                  <div className="flex justify-between gap-2 py-2">
                    <dt className="text-[var(--text-muted)]">Admin Chat ID</dt>
                    <dd className="font-mono font-semibold tabular-nums text-[var(--text-primary)]">
                      {data.bot.admin_chat_id ?? '—'}
                    </dd>
                  </div>
                  <div className="flex justify-between gap-2 py-2">
                    <dt className="text-[var(--text-muted)]">Active Transport</dt>
                    <dd className="font-mono font-semibold text-[var(--accent)]">
                      {data.bot.webhook_info.transport_mode === 'webhook'
                        ? 'HTTPS Push Webhook'
                        : 'Live Polling Sync (getUpdates)'}
                    </dd>
                  </div>
                  <div className="flex justify-between gap-2 py-2">
                    <dt className="text-[var(--text-muted)]">Pending Telegram Updates</dt>
                    <dd className="font-mono font-bold tabular-nums text-[var(--text-primary)]">
                      {data.bot.webhook_info.pending_update_count}
                    </dd>
                  </div>
                </dl>

                <Button
                  type="button"
                  variant="primary"
                  className="min-h-11 w-full"
                  loading={syncing}
                  onClick={() => void handleSyncTelegram()}
                >
                  <RefreshCcw className="h-4 w-4" /> Sync Pending Replies from Telegram
                </Button>
              </div>
            </div>
          )}
        </main>

        {/* Sticky Bottom Bar: Live Reply Composer when inside a thread, OR 3-Tab Bottom Navigation */}
        {selectedConversation ? (
          <form
            onSubmit={(e) => void handleSendReply(e)}
            className="sticky bottom-0 z-30 flex items-center gap-2 border-t border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3"
          >
            <input
              value={replyText}
              onChange={(e) => setReplyText(e.target.value)}
              disabled={sendingReply}
              placeholder={`Reply live to ${selectedConversation.visitor_name ?? selectedConversation.short_ref}...`}
              aria-label="Send live admin reply"
              className="df-input min-h-10 flex-1 text-xs"
            />
            <Button type="submit" variant="primary" size="sm" loading={sendingReply} className="min-h-10 px-4">
              <Send className="h-3.5 w-3.5" /> Send
            </Button>
          </form>
        ) : (
          <nav
            aria-label="Telegram Mini App navigation"
            className="sticky bottom-0 z-30 grid grid-cols-3 border-t border-[var(--border-hairline)] bg-[var(--bg-surface)]/95 backdrop-blur-md"
          >
            {(
              [
                { id: 'inbox', label: 'Inbox', icon: MessageSquare, count: data.stats.human_handoffs },
                { id: 'brain', label: 'AI Brain', icon: BrainCircuit, count: data.brain_stats.pending_review },
                { id: 'status', label: 'Bot Status', icon: Headphones, count: data.bot.webhook_info.pending_update_count },
              ] as const
            ).map((item) => {
              const Icon = item.icon;
              const active = tab === item.id;
              return (
                <button
                  key={item.id}
                  type="button"
                  onClick={() => setTab(item.id)}
                  className={`flex min-h-14 cursor-pointer flex-col items-center justify-center gap-1 text-[11px] font-semibold transition-colors ${
                    active ? 'text-[var(--accent)]' : 'text-[var(--text-muted)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  <span className="relative">
                    <Icon className="h-4.5 w-4.5" />
                    {item.count > 0 && (
                      <span className="absolute -top-1.5 -right-2.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-[var(--accent)] px-1 font-mono text-[9px] font-bold tabular-nums text-[var(--accent-fg)]">
                        {item.count}
                      </span>
                    )}
                  </span>
                  <span>{item.label}</span>
                </button>
              );
            })}
          </nav>
        )}
      </div>
    </div>
  );
}
