import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  Bot,
  CheckCircle2,
  Headphones,
  MessageSquare,
  RotateCcw,
  Send,
  ShieldCheck,
  Sparkles,
  UserCheck,
  Wrench,
  X,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Alert, Badge, Button } from '@/design-system';
import type { AiConversationItem, AiMessageItem } from '@/types/api';

const STORAGE_KEY = 'devfolio_assistant_session_v1';

interface StoredSession {
  publicId: string;
  token: string;
}

const QUICK_PROMPTS = [
  'Tell me about Shamim’s 15+ years Laravel architecture experience',
  'I want to build a custom Laravel + React project — how do we start?',
  'Which Marketplace packages are available?',
  'I would like to speak with Shamim directly on Telegram',
];

function readStoredSession(): StoredSession | null {
  try {
    const raw = sessionStorage.getItem(STORAGE_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw) as Partial<StoredSession>;
    if (typeof parsed.publicId === 'string' && typeof parsed.token === 'string') {
      return { publicId: parsed.publicId, token: parsed.token };
    }
    return null;
  } catch {
    return null;
  }
}

export function AiAssistantWidget() {
  const { user, site, assistant, notify } = useApp();
  const [open, setOpen] = useState(false);
  const [session, setSession] = useState<StoredSession | null>(() => readStoredSession());
  const [conversation, setConversation] = useState<AiConversationItem | null>(null);
  const [messages, setMessages] = useState<AiMessageItem[]>([]);
  const [suggestedActions, setSuggestedActions] = useState<string[]>([]);
  const [input, setInput] = useState('');
  const [booting, setBooting] = useState(false);
  const [sending, setSending] = useState(false);

  // Explicit Telegram Handoff Consent Panel state
  const [showHandoffForm, setShowHandoffForm] = useState(false);
  const [handoffConsent, setHandoffConsent] = useState(false);
  const [handoffName, setHandoffName] = useState(user?.name ?? '');
  const [handoffEmail, setHandoffEmail] = useState(user?.email ?? '');
  const [handoffCompany, setHandoffCompany] = useState('');
  const [handoffType, setHandoffType] = useState<'hiring' | 'consulting' | 'support' | 'general'>('consulting');
  const [handoffBudget, setHandoffBudget] = useState('');
  const [handoffTimeline, setHandoffTimeline] = useState('');
  const [handoffReason, setHandoffReason] = useState('');
  const [approvingHandoff, setApprovingHandoff] = useState(false);
  const [errorBanner, setErrorBanner] = useState<string | null>(null);

  const listEndRef = useRef<HTMLDivElement | null>(null);
  const lastMessageIdRef = useRef<number>(0);

  useEffect(() => {
    if (user) {
      setHandoffName((prev) => prev || user.name);
      setHandoffEmail((prev) => prev || user.email);
    }
  }, [user]);

  useEffect(() => {
    const lastId = messages[messages.length - 1]?.id ?? 0;
    lastMessageIdRef.current = lastId;
    if (open) {
      listEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }
  }, [messages, open, showHandoffForm]);

  const startConversation = useCallback(async (): Promise<StoredSession | null> => {
    setBooting(true);
    setErrorBanner(null);
    try {
      const res = await api.post<{
        session_token: string;
        conversation: AiConversationItem;
        messages: AiMessageItem[];
      }>('/assistant/conversations', {
        visitor_name: user?.name ?? null,
        visitor_email: user?.email ?? null,
      });

      const next: StoredSession = { publicId: res.conversation.public_id, token: res.session_token };
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify(next));
      setSession(next);
      setConversation(res.conversation);
      setMessages(res.messages);
      return next;
    } catch (err) {
      setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not start assistant session.');
      return null;
    } finally {
      setBooting(false);
    }
  }, [user]);

  // Restore stored session on first open
  useEffect(() => {
    if (!open || conversation) return;
    if (session) {
      setBooting(true);
      api
        .get<{ conversation: AiConversationItem; messages: AiMessageItem[] }>(
          `/assistant/conversations/${session.publicId}`,
          undefined,
          { 'X-Assistant-Token': session.token },
        )
        .then((res) => {
          setConversation(res.conversation);
          setMessages(res.messages);
          if (res.conversation.status === 'awaiting_permission') {
            setShowHandoffForm(true);
          }
        })
        .catch(() => {
          sessionStorage.removeItem(STORAGE_KEY);
          setSession(null);
          void startConversation();
        })
        .finally(() => setBooting(false));
    } else {
      void startConversation();
    }
  }, [open, conversation, session, startConversation]);

  // Poll for live human replies from Telegram / Admin Inbox when handed off
  useEffect(() => {
    if (!open || !session || conversation?.status !== 'human_handoff') return;

    const timer = window.setInterval(() => {
      if (document.hidden) return;
      const afterId = lastMessageIdRef.current;
      api
        .get<{ conversation: AiConversationItem; messages: AiMessageItem[] }>(
          `/assistant/conversations/${session.publicId}?after_id=${afterId}`,
          undefined,
          { 'X-Assistant-Token': session.token },
        )
        .then((res) => {
          setConversation(res.conversation);
          if (res.messages.length > 0) {
            setMessages((prev) => {
              const seen = new Set(prev.map((m) => m.id));
              const appended = res.messages.filter((m) => !seen.has(m.id));
              return appended.length > 0 ? [...prev, ...appended] : prev;
            });
          }
        })
        .catch(() => {
          // Ignore transient polling interruptions cleanly
        });
    }, 6000);

    return () => window.clearInterval(timer);
  }, [open, session, conversation?.status]);

  // Close on Escape
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') setOpen(false);
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open]);

  const sendMessage = async (textOverride?: string) => {
    const body = (textOverride ?? input).trim();
    if (!body || sending) return;

    setSending(true);
    setErrorBanner(null);
    let activeSession = session;
    if (!activeSession) {
      activeSession = await startConversation();
      if (!activeSession) {
        setSending(false);
        return;
      }
    }

    if (!textOverride) setInput('');

    try {
      const res = await api.post<{
        conversation: AiConversationItem;
        visitor_message: AiMessageItem;
        reply_message: AiMessageItem | null;
        suggested_actions: string[];
        telegram_forwarded: boolean;
      }>(
        `/assistant/conversations/${activeSession.publicId}/messages`,
        { body },
        { 'X-Assistant-Token': activeSession.token },
      );

      setConversation(res.conversation);
      setSuggestedActions(res.suggested_actions ?? []);
      setMessages((prev) => {
        const next = [...prev, res.visitor_message];
        if (res.reply_message) next.push(res.reply_message);
        return next;
      });

      if (res.conversation.status === 'awaiting_permission' || res.reply_message?.suggests_human_handoff) {
        setShowHandoffForm(true);
        if (res.conversation.handoff_reason) {
          setHandoffReason(res.conversation.handoff_reason);
        }
      }
    } catch (err) {
      setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not send message.');
    } finally {
      setSending(false);
    }
  };

  const approveTelegramHandoff = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!session || !handoffConsent) return;

    setApprovingHandoff(true);
    setErrorBanner(null);
    try {
      const res = await api.post<{
        conversation: AiConversationItem;
        system_message: AiMessageItem;
        telegram_delivered: boolean;
      }>(
        `/assistant/conversations/${session.publicId}/handoff`,
        {
          consent: handoffConsent,
          visitor_name: handoffName.trim(),
          visitor_email: handoffEmail.trim(),
          visitor_company: handoffCompany.trim() || null,
          project_type: handoffType,
          budget_range: handoffBudget.trim() || null,
          timeline: handoffTimeline.trim() || null,
          reason: handoffReason.trim() || 'Requested direct human engineer consultation.',
        },
        { 'X-Assistant-Token': session.token },
      );

      setConversation(res.conversation);
      setMessages((prev) => [...prev, res.system_message]);
      setShowHandoffForm(false);
      notify(
        res.telegram_delivered
          ? 'Connected to Shamim on Telegram. Live replies will appear here.'
          : 'Brief logged with priority for direct human response.',
        'success',
      );
    } catch (err) {
      setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not complete handoff request.');
    } finally {
      setApprovingHandoff(false);
    }
  };

  const resetThread = () => {
    sessionStorage.removeItem(STORAGE_KEY);
    setSession(null);
    setConversation(null);
    setMessages([]);
    setSuggestedActions([]);
    setShowHandoffForm(false);
    setHandoffConsent(false);
    void startConversation();
  };

  const isHumanLive = conversation?.status === 'human_handoff';

  return (
    <div className="no-print fixed right-5 bottom-5 z-40">
      {open ? (
        <div
          role="dialog"
          aria-modal="false"
          aria-label="AI Project Concierge & Human Support"
          className="df-card flex h-[34rem] max-h-[82vh] w-[24rem] max-w-[calc(100vw-2rem)] flex-col overflow-hidden shadow-2xl"
        >
          {/* Header */}
          <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-4 py-3">
            <div className="flex items-center gap-2.5 min-w-0">
              <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[var(--accent)] text-white dark:text-slate-950">
                {isHumanLive ? <Headphones className="h-4 w-4" /> : <Bot className="h-4 w-4" />}
              </span>
              <div className="min-w-0">
                <p className="truncate text-xs font-bold text-[var(--text-primary)]">
                  {site?.brand_name ?? 'Shamim'} · Project Concierge
                </p>
                <p className="flex items-center gap-1.5 font-mono text-[10px] text-[var(--text-muted)]">
                  <span
                    className={`h-1.5 w-1.5 rounded-full ${
                      isHumanLive ? 'bg-amber-500' : assistant?.ai_ready ? 'bg-emerald-500' : 'bg-[var(--text-muted)]'
                    }`}
                  />
                  {isHumanLive
                    ? `Live Human Support (${conversation?.short_ref ?? ''})`
                    : assistant?.ai_ready
                      ? 'Laravel AI SDK · Tools Active'
                      : 'Guided Concierge + Telegram Handoff'}
                </p>
              </div>
            </div>
            <div className="flex items-center gap-1">
              <button
                type="button"
                onClick={resetThread}
                aria-label="Start new conversation"
                title="New conversation"
                className="cursor-pointer rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--bg-surface)] hover:text-[var(--text-primary)]"
              >
                <RotateCcw className="h-3.5 w-3.5" />
              </button>
              <button
                type="button"
                onClick={() => setOpen(false)}
                aria-label="Close project concierge"
                className="cursor-pointer rounded-md p-1.5 text-[var(--text-muted)] hover:bg-[var(--bg-surface)] hover:text-[var(--text-primary)]"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
          </div>

          {/* Messages Stream */}
          <div className="flex-1 space-y-3 overflow-y-auto px-4 py-3.5 text-sm">
            {errorBanner && <Alert tone="danger">{errorBanner}</Alert>}

            {booting && messages.length === 0 ? (
              <p className="py-8 text-center font-mono text-xs text-[var(--text-muted)]">Connecting concierge...</p>
            ) : (
              messages.map((msg) => {
                const isVisitor = msg.sender_type === 'visitor';
                const isAdmin = msg.sender_type === 'admin';
                const isSystem = msg.sender_type === 'system';

                if (isSystem) {
                  return (
                    <div
                      key={msg.id}
                      className="rounded-lg border border-emerald-500/25 bg-[var(--accent-soft)] px-3 py-2 text-xs leading-relaxed text-[var(--accent-ink)]"
                    >
                      <span className="font-mono text-[10px] font-semibold uppercase">Status · </span>
                      {msg.body}
                    </div>
                  );
                }

                return (
                  <div key={msg.id} className={`flex flex-col ${isVisitor ? 'items-end' : 'items-start'}`}>
                    <span className="mb-1 flex items-center gap-1 font-mono text-[10px] text-[var(--text-muted)]">
                      {isAdmin && <UserCheck className="h-3 w-3 text-[var(--accent)]" />}
                      {isVisitor ? 'You' : isAdmin ? `${msg.sender_name ?? 'Shamim'} (Human)` : msg.sender_name ?? 'AI Concierge'}
                    </span>
                    <div
                      className={`max-w-[88%] rounded-xl px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-line ${
                        isVisitor
                          ? 'bg-[var(--accent)] text-white dark:text-slate-950 font-medium'
                          : isAdmin
                            ? 'border border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--text-primary)]'
                            : 'border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-primary)]'
                      }`}
                    >
                      {msg.body}
                      {msg.tool_calls && msg.tool_calls.length > 0 && (
                        <div className="mt-2 flex flex-wrap gap-1 border-t border-[var(--border-hairline)] pt-1.5">
                          {msg.tool_calls.map((tc, idx) => (
                            <span
                              key={`${tc.tool}-${idx}`}
                              className="inline-flex items-center gap-1 rounded bg-[var(--bg-surface)] px-1.5 py-0.5 font-mono text-[10px] text-[var(--text-muted)]"
                            >
                              <Wrench className="h-2.5 w-2.5 text-[var(--accent)]" />
                              {tc.tool}
                            </span>
                          ))}
                        </div>
                      )}
                    </div>
                  </div>
                );
              })
            )}

            {/* Quick Starter Chips on fresh conversation */}
            {messages.length <= 1 && !booting && !showHandoffForm && (
              <div className="space-y-1.5 pt-1">
                <p className="font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">Suggested topics</p>
                <div className="flex flex-wrap gap-1.5">
                  {QUICK_PROMPTS.map((q) => (
                    <button
                      key={q}
                      type="button"
                      onClick={() => void sendMessage(q)}
                      className="cursor-pointer rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1.5 text-left text-[11px] text-[var(--text-secondary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--text-primary)]"
                    >
                      {q}
                    </button>
                  ))}
                </div>
              </div>
            )}

            {/* Dynamic Follow-up Suggestions */}
            {suggestedActions.length > 0 && !showHandoffForm && !isHumanLive && (
              <div className="flex flex-wrap gap-1.5 pt-1">
                {suggestedActions.map((act) => (
                  <button
                    key={act}
                    type="button"
                    onClick={() => void sendMessage(act)}
                    className="cursor-pointer rounded-full border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1 text-[11px] text-[var(--text-secondary)] hover:border-[var(--accent)] hover:text-[var(--text-primary)]"
                  >
                    {act}
                  </button>
                ))}
              </div>
            )}

            {/* Explicit-Permission Telegram Human Handoff Card */}
            {showHandoffForm && !isHumanLive && (
              <form
                onSubmit={(e) => void approveTelegramHandoff(e)}
                className="space-y-2.5 rounded-xl border border-amber-500/35 bg-[var(--amber-soft)]/45 p-3.5 text-xs"
              >
                <div className="flex items-start justify-between gap-2">
                  <div className="flex items-center gap-1.5 font-semibold text-[var(--text-primary)]">
                    <ShieldCheck className="h-4 w-4 shrink-0 text-[var(--accent)]" />
                    <span>Connect Directly with Shamim on Telegram</span>
                  </div>
                  <button
                    type="button"
                    onClick={() => setShowHandoffForm(false)}
                    aria-label="Cancel Telegram handoff"
                    className="cursor-pointer rounded p-0.5 text-[var(--text-muted)] hover:text-[var(--text-primary)]"
                  >
                    <X className="h-3.5 w-3.5" />
                  </button>
                </div>

                <p className="leading-relaxed text-[var(--text-secondary)]">
                  With your explicit permission, your contact details and chat summary will be sent directly to Shamim’s
                  Telegram Bot so he can reply right inside this chat window.
                </p>

                <div className="grid gap-2 sm:grid-cols-2">
                  <input
                    required
                    value={handoffName}
                    onChange={(e) => setHandoffName(e.target.value)}
                    placeholder="Your name *"
                    aria-label="Your name"
                    className="df-input py-1.5 text-xs"
                  />
                  <input
                    required
                    type="email"
                    value={handoffEmail}
                    onChange={(e) => setHandoffEmail(e.target.value)}
                    placeholder="Work email *"
                    aria-label="Work email"
                    className="df-input py-1.5 text-xs"
                  />
                </div>

                <div className="grid gap-2 sm:grid-cols-2">
                  <input
                    value={handoffCompany}
                    onChange={(e) => setHandoffCompany(e.target.value)}
                    placeholder="Company (optional)"
                    aria-label="Company"
                    className="df-input py-1.5 text-xs"
                  />
                  <select
                    value={handoffType}
                    onChange={(e) => setHandoffType(e.target.value as typeof handoffType)}
                    aria-label="Inquiry category"
                    className="df-input py-1.5 text-xs"
                  >
                    <option value="consulting">Custom Project / Architecture</option>
                    <option value="hiring">Senior / Principal Role</option>
                    <option value="support">Package / License Support</option>
                    <option value="general">General Inquiry</option>
                  </select>
                </div>

                <div className="grid gap-2 sm:grid-cols-2">
                  <input
                    value={handoffBudget}
                    onChange={(e) => setHandoffBudget(e.target.value)}
                    placeholder="Budget range (optional)"
                    aria-label="Budget range"
                    className="df-input py-1.5 text-xs"
                  />
                  <input
                    value={handoffTimeline}
                    onChange={(e) => setHandoffTimeline(e.target.value)}
                    placeholder="Timeline (e.g. 4 weeks)"
                    aria-label="Timeline"
                    className="df-input py-1.5 text-xs"
                  />
                </div>

                <label className="flex cursor-pointer items-start gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2 text-[11px] leading-snug text-[var(--text-primary)]">
                  <input
                    type="checkbox"
                    required
                    checked={handoffConsent}
                    onChange={(e) => setHandoffConsent(e.target.checked)}
                    className="mt-0.5 h-3.5 w-3.5 shrink-0 accent-[var(--accent)]"
                  />
                  <span>
                    I grant permission to send my brief and chat transcript to Shamim via Telegram for live human support.
                  </span>
                </label>

                <Button type="submit" variant="primary" size="sm" loading={approvingHandoff} disabled={!handoffConsent} className="w-full">
                  <CheckCircle2 className="h-3.5 w-3.5" /> Approve & Escalate to Telegram
                </Button>
              </form>
            )}

            <div ref={listEndRef} />
          </div>

          {/* Human Handoff Trigger Bar */}
          {!isHumanLive && !showHandoffForm && (
            <div className="flex items-center justify-between border-t border-[var(--border-hairline)] bg-[var(--bg-subtle)]/60 px-3.5 py-1.5">
              <span className="font-mono text-[10px] text-[var(--text-muted)]">Need a human engineer?</span>
              <button
                type="button"
                onClick={() => setShowHandoffForm(true)}
                className="inline-flex cursor-pointer items-center gap-1 font-mono text-[11px] font-semibold text-[var(--accent)] hover:underline"
              >
                <Headphones className="h-3 w-3" /> Request Telegram Support
              </button>
            </div>
          )}

          {/* Input Composer */}
          <form
            onSubmit={(e) => {
              e.preventDefault();
              void sendMessage();
            }}
            className="flex items-center gap-2 border-t border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2.5"
          >
            <input
              value={input}
              onChange={(e) => setInput(e.target.value)}
              disabled={sending || booting}
              placeholder={isHumanLive ? 'Reply directly to Shamim on Telegram...' : 'Ask about hiring, projects, or packages...'}
              aria-label="Message project concierge"
              className="df-input flex-1 py-2 text-xs"
            />
            <Button type="submit" size="sm" variant="primary" loading={sending} aria-label="Send message">
              <Send className="h-3.5 w-3.5" />
            </Button>
          </form>
        </div>
      ) : (
        <button
          type="button"
          onClick={() => setOpen(true)}
          aria-label="Open AI Project Concierge"
          className="group inline-flex cursor-pointer items-center gap-2.5 rounded-full border border-[var(--border-strong)] bg-[var(--bg-surface)] px-4 py-2.5 text-xs font-semibold text-[var(--text-primary)] shadow-lg transition-all hover:-translate-y-0.5 hover:border-[var(--accent)]"
        >
          <span className="flex h-7 w-7 items-center justify-center rounded-full bg-[var(--accent)] text-white dark:text-slate-950">
            {isHumanLive ? <MessageSquare className="h-3.5 w-3.5" /> : <Sparkles className="h-3.5 w-3.5" />}
          </span>
          <span className="pr-1">
            {isHumanLive ? 'Live Human Chat' : 'Project Assistant'}
          </span>
          {assistant?.telegram_ready && <Badge tone="emerald">Telegram</Badge>}
        </button>
      )}
    </div>
  );
}
