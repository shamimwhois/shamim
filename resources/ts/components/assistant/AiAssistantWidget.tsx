import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight,
  BrainCircuit,
  Building2,
  Calculator,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  ClipboardList,
  Compass,
  FileText,
  Headphones,
  LifeBuoy,
  Loader2,
  Mail,
  MessageSquare,
  Package,
  Paperclip,
  Pencil,
  Phone,
  RotateCcw,
  Send,
  ShieldCheck,
  Star,
  ThumbsDown,
  ThumbsUp,
  User,
  UserCheck,
  Wrench,
  X,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Alert, Badge, Button, CopyButton } from '@/design-system';
import { BrandIcon, resolveTechBrandKey } from '@/components/icon/Icons';
import type { AiConversationItem, AiMessageItem } from '@/types/api';

const STORAGE_KEY = 'devfolio_assistant_session_v2';
const CUSTOMER_PROFILE_KEY = 'devfolio_assistant_customer_v1';

interface StoredSession {
  publicId: string;
  token: string;
}

type TopicValue = 'consulting' | 'support' | 'hiring' | 'general';

interface SavedCustomerProfile {
  name: string;
  email: string;
  phone: string;
  company: string;
  topic: TopicValue;
}

const PRECHAT_TOPICS: Array<{
  value: TopicValue;
  mode: string;
  labelEn: string;
  labelBn: string;
}> = [
  { value: 'consulting', mode: 'discovery', labelEn: 'Plan Project', labelBn: 'প্রজেক্ট প্ল্যান' },
  { value: 'support', mode: 'support', labelEn: 'Client Support', labelBn: 'কাস্টমার সাপোর্ট' },
  { value: 'hiring', mode: 'hiring', labelEn: 'Hiring / Role', labelBn: 'হায়ারিং / রোল' },
  { value: 'general', mode: 'general', labelEn: 'General Chat', labelBn: 'সাধারণ প্রশ্ন' },
];

function readSavedCustomerProfile(): SavedCustomerProfile | null {
  try {
    const raw = localStorage.getItem(CUSTOMER_PROFILE_KEY);
    if (!raw) return null;
    const parsed = JSON.parse(raw) as Partial<SavedCustomerProfile>;
    if (typeof parsed.name === 'string' && typeof parsed.email === 'string') {
      const topic: TopicValue =
        parsed.topic === 'consulting' ||
        parsed.topic === 'support' ||
        parsed.topic === 'hiring' ||
        parsed.topic === 'general'
          ? parsed.topic
          : 'consulting';
      return {
        name: parsed.name,
        email: parsed.email,
        phone: typeof parsed.phone === 'string' ? parsed.phone : '',
        company: typeof parsed.company === 'string' ? parsed.company : '',
        topic,
      };
    }
    return null;
  } catch {
    return null;
  }
}

function writeSavedCustomerProfile(profile: SavedCustomerProfile): void {
  try {
    localStorage.setItem(CUSTOMER_PROFILE_KEY, JSON.stringify(profile));
  } catch {
    // Ignore storage quota / privacy mode errors
  }
}

type UiLocale = 'en' | 'bn';

interface QuickModeCard {
  id: string;
  titleEn: string;
  titleBn: string;
  subEn: string;
  subBn: string;
  promptEn: string;
  promptBn: string;
  icon: 'compass' | 'support' | 'package' | 'telegram';
}

const QUICK_MODES: QuickModeCard[] = [
  {
    id: 'discover',
    titleEn: 'Plan My Project',
    titleBn: 'প্রজেক্ট আইডিয়া ও প্ল্যান',
    subEn: 'Step-by-step guidance & estimate',
    subBn: 'ধাপে ধাপে রিকোয়ারমেন্ট ও বাজেট গাইড',
    promptEn: 'I want to plan a project for my business — could you guide me step by step?',
    promptBn: 'আমার ব্যবসার জন্য কোন প্রজেক্টটা সবচেয়ে ভালো হবে? একটু গাইড করবেন প্লিজ?',
    icon: 'compass',
  },
  {
    id: 'support',
    titleEn: '24/7 Client Support',
    titleBn: 'কাস্টমার সাপোর্ট',
    subEn: 'Orders, licenses & payments',
    subBn: 'অর্ডার, লাইসেন্স ও পেমেন্ট হেল্প',
    promptEn: 'I need a little help with my order, license, or payment.',
    promptBn: 'আমার অর্ডার, লাইসেন্স বা পেমেন্ট নিয়ে একটু সাহায্য দরকার।',
    icon: 'support',
  },
  {
    id: 'packages',
    titleEn: 'Packages & Budget',
    titleBn: 'প্যাকেজ ও বাজেট',
    subEn: 'Ready kits & transparent pricing',
    subBn: 'রেডিমেড প্যাকেজ ও খরচের ধারণা',
    promptEn: 'I’d like to see which marketplace packages are available and how pricing works.',
    promptBn: 'আমি মার্কেটপ্লেসের প্যাকেজগুলো দেখতে চাই আর প্রজেক্টের বাজেট কেমন হয় জানতে চাই।',
    icon: 'package',
  },
  {
    id: 'telegram',
    titleEn: 'Talk to Shamim',
    titleBn: 'লাইভ টেলিগ্রাম',
    subEn: 'Direct live human chat',
    subBn: 'সরাসরি শামীমের সাথে কথা',
    promptEn: 'I’d love to speak directly with Shamim on Telegram.',
    promptBn: 'আমি সরাসরি টেলিগ্রামে শামীমের সাথে কথা বলতে চাই।',
    icon: 'telegram',
  },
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

function isAwaitingPermissionStatus(status: string | undefined): boolean {
  return status === 'awaiting_handoff_permission' || status === 'awaiting_permission';
}

function containsBengali(text: string): boolean {
  return /[\u0980-\u09FF]/.test(text);
}

/**
 * Pure React inline markdown renderer supporting `**bold**` and `` `code` `` safely
 * without `dangerouslySetInnerHTML`.
 */
function renderSafeRichText(text: string): React.ReactNode {
  const parts = text.split(/(\*\*[^*]+\*\*|`[^`]+`)/g);
  return parts.map((segment, index) => {
    if (segment.startsWith('**') && segment.endsWith('**') && segment.length > 4) {
      return (
        <strong key={index} className="font-semibold text-[var(--text-primary)]">
          {segment.slice(2, -2)}
        </strong>
      );
    }
    if (segment.startsWith('`') && segment.endsWith('`') && segment.length > 2) {
      return (
        <code
          key={index}
          className="rounded border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-1 py-0.5 font-mono text-[11px] text-[var(--accent)]"
        >
          {segment.slice(1, -1)}
        </code>
      );
    }
    return <React.Fragment key={index}>{segment}</React.Fragment>;
  });
}

function buildCopyableBriefText(conv: AiConversationItem): string {
  const intake = conv.intake_data ?? {};
  const pricing = conv.pricing_estimate;
  const lines = [
    `Project Brief — ${conv.short_ref}`,
    intake.project_title ? `Title: ${intake.project_title}` : null,
    intake.project_category ? `Category: ${intake.project_category}` : null,
    intake.business_goal ? `Goal: ${intake.business_goal}` : null,
    intake.platform ? `Platform: ${intake.platform}` : null,
    intake.features?.length ? `Features: ${intake.features.join(', ')}` : null,
    intake.recommended_stack?.length ? `Recommended Stack: ${intake.recommended_stack.join(', ')}` : null,
    conv.timeline || pricing?.formatted_timeline || intake.estimated_timeline
      ? `Timeline: ${conv.timeline ?? pricing?.formatted_timeline ?? intake.estimated_timeline}`
      : null,
    pricing?.ready && pricing.formatted_usd
      ? `Estimated Investment: ${pricing.formatted_usd} (${pricing.formatted_bdt ?? ''})`
      : conv.budget_range || intake.estimated_range
        ? `Budget / Estimate: ${conv.budget_range ?? intake.estimated_range}`
        : null,
    conv.attachments?.length ? `Attached Docs: ${conv.attachments.map((a) => a.original_name).join(', ')}` : null,
    conv.visitor_name ? `Client: ${conv.visitor_name}${conv.visitor_email ? ` <${conv.visitor_email}>` : ''}` : null,
  ].filter(Boolean);

  return lines.join('\n');
}

export function AiAssistantWidget() {
  const { user, site, assistant, assistantLaunch, notify } = useApp();
  const [open, setOpen] = useState(false);
  const [uiLocale, setUiLocale] = useState<UiLocale>('en');
  const [session, setSession] = useState<StoredSession | null>(() => readStoredSession());
  const [conversation, setConversation] = useState<AiConversationItem | null>(null);
  const [messages, setMessages] = useState<AiMessageItem[]>([]);
  const [suggestedActions, setSuggestedActions] = useState<string[]>([]);
  const [input, setInput] = useState('');
  const [booting, setBooting] = useState(false);
  const [sending, setSending] = useState(false);
  const [uploadingDoc, setUploadingDoc] = useState(false);
  const [feedbackBusyId, setFeedbackBusyId] = useState<number | null>(null);
  const [showBriefCard, setShowBriefCard] = useState(false);

  // First-time Pre-Chat Customer Info Onboarding & inline Edit Info state
  const [customerName, setCustomerName] = useState(() => readSavedCustomerProfile()?.name ?? user?.name ?? '');
  const [customerEmail, setCustomerEmail] = useState(() => readSavedCustomerProfile()?.email ?? user?.email ?? '');
  const [customerPhone, setCustomerPhone] = useState(() => readSavedCustomerProfile()?.phone ?? '');
  const [customerCompany, setCustomerCompany] = useState(() => readSavedCustomerProfile()?.company ?? '');
  const [customerTopic, setCustomerTopic] = useState<TopicValue>(() => readSavedCustomerProfile()?.topic ?? 'consulting');
  const [editingCustomerInfo, setEditingCustomerInfo] = useState(false);
  const [savingCustomerInfo, setSavingCustomerInfo] = useState(false);
  const [pendingLaunch, setPendingLaunch] = useState<{ prompt: string; mode?: string; locale?: UiLocale } | null>(null);

  // Inline quick brief confirmation state (for 1-click submit from the live brief card)
  const [briefName, setBriefName] = useState(user?.name ?? '');
  const [briefEmail, setBriefEmail] = useState(user?.email ?? '');
  const [briefPhone, setBriefPhone] = useState('');
  const [submittingBrief, setSubmittingBrief] = useState(false);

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

  // Post-chat Customer Satisfaction (CSAT) quick review bar state
  const [csatOpen, setCsatOpen] = useState(false);
  const [csatDismissed, setCsatDismissed] = useState(false);
  const [csatSubmitted, setCsatSubmitted] = useState(false);
  const [csatRating, setCsatRating] = useState(5);
  const [csatName, setCsatName] = useState(user?.name ?? '');
  const [csatComment, setCsatComment] = useState('');
  const [csatSubmitting, setCsatSubmitting] = useState(false);

  const listEndRef = useRef<HTMLDivElement | null>(null);
  const fileInputRef = useRef<HTMLInputElement | null>(null);
  const lastMessageIdRef = useRef<number>(0);
  const lastLaunchNonceRef = useRef<number>(0);

  // Keep user & extracted conversation details synced into pre-chat, brief & handoff forms (zero double-typing)
  useEffect(() => {
    const nextName = conversation?.visitor_name || user?.name || '';
    const nextEmail = conversation?.visitor_email || user?.email || '';
    const nextPhone = conversation?.client_phone || conversation?.intake_data?.client_phone || '';
    if (nextName) {
      setCustomerName((prev) => prev || nextName);
      setHandoffName((prev) => prev || nextName);
      setBriefName((prev) => prev || nextName);
      setCsatName((prev) => prev || nextName);
    }
    if (nextEmail) {
      setCustomerEmail((prev) => prev || nextEmail);
      setHandoffEmail((prev) => prev || nextEmail);
      setBriefEmail((prev) => prev || nextEmail);
    }
    if (conversation?.visitor_company) {
      setCustomerCompany((prev) => prev || conversation.visitor_company || '');
      setHandoffCompany((prev) => prev || conversation.visitor_company || '');
    }
    if (conversation?.budget_range) {
      setHandoffBudget(conversation.budget_range);
    }
    if (conversation?.timeline) {
      setHandoffTimeline(conversation.timeline);
    }
    if (nextPhone) {
      setCustomerPhone((prev) => prev || nextPhone);
      setBriefPhone((prev) => prev || nextPhone);
    }
    if (conversation?.locale === 'bn') {
      setUiLocale('bn');
    }
  }, [user, conversation]);

  useEffect(() => {
    const lastId = messages[messages.length - 1]?.id ?? 0;
    lastMessageIdRef.current = lastId;
    if (open) {
      listEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }
  }, [messages, open, showHandoffForm, showBriefCard]);

  const startConversation = useCallback(
    async (opts?: {
      locale?: UiLocale;
      mode?: string;
      projectType?: TopicValue;
      visitorName?: string;
      visitorEmail?: string;
      visitorCompany?: string;
      clientPhone?: string;
      requireCustomerInfo?: boolean;
    }): Promise<StoredSession | null> => {
      setBooting(true);
      setErrorBanner(null);
      try {
        const selectedTopic = opts?.projectType ?? customerTopic;
        const matchedTopic = PRECHAT_TOPICS.find((t) => t.value === selectedTopic);
        const res = await api.post<{
          session_token: string;
          conversation: AiConversationItem;
          messages: AiMessageItem[];
        }>('/assistant/conversations', {
          visitor_name: (opts?.visitorName ?? customerName).trim() || user?.name || null,
          visitor_email: (opts?.visitorEmail ?? customerEmail).trim() || user?.email || null,
          visitor_company: (opts?.visitorCompany ?? customerCompany).trim() || null,
          client_phone: (opts?.clientPhone ?? customerPhone).trim() || null,
          project_type: selectedTopic,
          locale: opts?.locale ?? uiLocale,
          mode: opts?.mode ?? matchedTopic?.mode ?? 'general',
          require_customer_info: opts?.requireCustomerInfo ?? true,
        });

        const next: StoredSession = { publicId: res.conversation.public_id, token: res.session_token };
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(next));
        setSession(next);
        setConversation(res.conversation);
        setMessages(res.messages);
        return next;
      } catch (err) {
        setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not start AI Brain session.');
        return null;
      } finally {
        setBooting(false);
      }
    },
    [user, uiLocale, customerName, customerEmail, customerCompany, customerPhone, customerTopic],
  );

  // Restore existing stored session on open; if user is LOGGED IN, auto-start chat immediately without pre-chat form!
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
          if (isAwaitingPermissionStatus(res.conversation.status)) {
            setShowHandoffForm(true);
          }
        })
        .catch(() => {
          sessionStorage.removeItem(STORAGE_KEY);
          setSession(null);
          if (user) {
            void startConversation({ requireCustomerInfo: false });
          }
        })
        .finally(() => setBooting(false));
    } else if (user) {
      // Signed-in user skips customer info onboarding completely — uses verified account details!
      void startConversation({
        visitorName: user.name,
        visitorEmail: user.email,
        requireCustomerInfo: false,
      });
    }
  }, [open, conversation, session, user, startConversation]);

  // Sync live presence (`online` / `left`) so Admin Live Inbox & Telegram know if member is active in chat
  useEffect(() => {
    if (!session || !conversation) return;
    const notifyPresence = (state: 'online' | 'left') => {
      void api
        .post(
          `/assistant/conversations/${session.publicId}/presence`,
          { state },
          { 'X-Assistant-Token': session.token },
        )
        .catch(() => {
          // Non-blocking presence update
        });
    };

    if (open) {
      notifyPresence('online');
      const onPageHide = () => notifyPresence('left');
      window.addEventListener('pagehide', onPageHide);
      return () => {
        window.removeEventListener('pagehide', onPageHide);
      };
    }

    notifyPresence('left');
    return undefined;
  }, [open, session, conversation?.public_id]);

  const sendMessage = useCallback(
    async (textOverride?: string, explicitSession?: StoredSession | null) => {
      const body = (textOverride ?? input).trim();
      if (!body || sending) return;

      setSending(true);
      setErrorBanner(null);
      let activeSession = explicitSession ?? session;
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
          const seen = new Set(prev.map((m) => m.id));
          const next = [...prev];
          if (!seen.has(res.visitor_message.id)) next.push(res.visitor_message);
          if (res.reply_message && !seen.has(res.reply_message.id)) next.push(res.reply_message);
          return next;
        });

        if (res.conversation.intake_progress?.brief_submitted) {
          setShowBriefCard(true);
        }

        if (isAwaitingPermissionStatus(res.conversation.status) || res.reply_message?.suggests_human_handoff) {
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
    },
    [input, sending, session, startConversation],
  );

  // Listen for global AI Brain launch requests from Hero / Hire Me buttons
  useEffect(() => {
    if (!assistantLaunch || assistantLaunch.nonce === lastLaunchNonceRef.current) return;
    lastLaunchNonceRef.current = assistantLaunch.nonce;
    if (assistantLaunch.locale) {
      setUiLocale(assistantLaunch.locale);
    }
    if (assistantLaunch.mode === 'hiring') {
      setCustomerTopic('hiring');
    } else if (assistantLaunch.mode === 'support') {
      setCustomerTopic('support');
    } else if (assistantLaunch.mode === 'discovery' || assistantLaunch.mode === 'intake') {
      setCustomerTopic('consulting');
    }
    setOpen(true);

    if (assistantLaunch.prompt) {
      const promptText = assistantLaunch.prompt;
      const launchMode = assistantLaunch.mode;
      const launchLocale = assistantLaunch.locale;
      if (session && (conversation?.customer_info_completed || Boolean(user))) {
        void sendMessage(promptText, session);
      } else if (user) {
        void (async () => {
          const created = await startConversation({
            locale: launchLocale ?? uiLocale,
            mode: launchMode ?? 'discovery',
            visitorName: user.name,
            visitorEmail: user.email,
            requireCustomerInfo: false,
          });
          if (created) {
            await sendMessage(promptText, created);
          }
        })();
      } else {
        setPendingLaunch({
          prompt: promptText,
          mode: launchMode,
          locale: launchLocale,
        });
      }
    }
  }, [assistantLaunch, session, conversation?.customer_info_completed, user, startConversation, sendMessage, uiLocale]);

  const submitCustomerInfo = async (e: React.FormEvent) => {
    e.preventDefault();
    const cleanName = customerName.trim();
    const cleanEmail = customerEmail.trim();
    const cleanPhone = customerPhone.trim();
    const cleanCompany = customerCompany.trim();

    if (cleanName.length < 2 || !cleanEmail.includes('@')) {
      setErrorBanner(
        uiLocale === 'bn'
          ? 'চ্যাট শুরু করতে অনুগ্রহ করে আপনার নাম ও সঠিক ইমেইল দিন।'
          : 'Please enter your name and a valid email address to start chatting.',
      );
      return;
    }

    setSavingCustomerInfo(true);
    setErrorBanner(null);

    writeSavedCustomerProfile({
      name: cleanName,
      email: cleanEmail,
      phone: cleanPhone,
      company: cleanCompany,
      topic: customerTopic,
    });

    try {
      // Updating customer info on an existing active session
      if (session && conversation) {
        const res = await api.post<{ conversation: AiConversationItem }>(
          `/assistant/conversations/${session.publicId}/intake`,
          {
            visitor_name: cleanName,
            visitor_email: cleanEmail,
            visitor_company: cleanCompany || null,
            client_phone: cleanPhone || null,
            project_type: customerTopic,
            locale: uiLocale,
          },
          { 'X-Assistant-Token': session.token },
        );
        setConversation(res.conversation);
        setEditingCustomerInfo(false);
        notify(
          uiLocale === 'bn' ? 'আপনার তথ্য আপডেট করা হয়েছে!' : 'Your customer info has been updated.',
          'success',
        );

        if (pendingLaunch) {
          const queued = pendingLaunch;
          setPendingLaunch(null);
          await sendMessage(queued.prompt, session);
        }
        return;
      }

      // First-time start: create conversation with verified customer info upfront
      const matchedTopic = PRECHAT_TOPICS.find((t) => t.value === customerTopic);
      const created = await startConversation({
        locale: pendingLaunch?.locale ?? uiLocale,
        mode: pendingLaunch?.mode ?? matchedTopic?.mode ?? 'general',
        projectType: customerTopic,
        visitorName: cleanName,
        visitorEmail: cleanEmail,
        visitorCompany: cleanCompany,
        clientPhone: cleanPhone,
        requireCustomerInfo: true,
      });

      if (created) {
        setEditingCustomerInfo(false);
        if (pendingLaunch) {
          const queued = pendingLaunch;
          setPendingLaunch(null);
          await sendMessage(queued.prompt, created);
        }
      }
    } catch (err) {
      setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not save your details.');
    } finally {
      setSavingCustomerInfo(false);
    }
  };

  // Poll for live human replies from Telegram / Admin Inbox / Mini App (fast 3s in handoff, gentle 7s in active chat)
  useEffect(() => {
    const status = conversation?.status;
    if (!open || !session || !status || status === 'resolved' || status === 'closed') return;

    const intervalMs = status === 'human_handoff' ? 3000 : 7000;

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
    }, intervalMs);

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

  const submitStructuredBrief = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!session) return;
    setSubmittingBrief(true);
    setErrorBanner(null);
    try {
      const res = await api.post<{
        conversation: AiConversationItem;
        system_message: AiMessageItem | null;
      }>(
        `/assistant/conversations/${session.publicId}/intake`,
        {
          visitor_name: briefName.trim(),
          visitor_email: briefEmail.trim(),
          client_phone: briefPhone.trim() || null,
          submit_brief: true,
        },
        { 'X-Assistant-Token': session.token },
      );
      setConversation(res.conversation);
      if (res.system_message) {
        const sysMsg = res.system_message;
        setMessages((prev) => [...prev, sysMsg]);
      }
      notify(uiLocale === 'bn' ? 'আপনার প্রজেক্ট ব্রিফ CRM-এ সেভ হয়েছে!' : 'Project brief saved to Shamim’s CRM!', 'success');
    } catch (err) {
      setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not submit project brief.');
    } finally {
      setSubmittingBrief(false);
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

  const resetThread = (nextLocale?: UiLocale) => {
    if (nextLocale) {
      setUiLocale(nextLocale);
    }
    sessionStorage.removeItem(STORAGE_KEY);
    setSession(null);
    setConversation(null);
    setMessages([]);
    setSuggestedActions([]);
    setShowHandoffForm(false);
    setShowBriefCard(false);
    setEditingCustomerInfo(false);
    setPendingLaunch(null);
    setHandoffConsent(false);
    setCsatOpen(false);
    setCsatDismissed(false);
    setCsatSubmitted(false);
    setCsatComment('');
    setErrorBanner(null);
  };

  const handleLocaleSwitch = (nextLocale: UiLocale) => {
    setUiLocale(nextLocale);
    if (!conversation) return;
    if (messages.length <= 1 && conversation.customer_info_completed) {
      sessionStorage.removeItem(STORAGE_KEY);
      setSession(null);
      setConversation(null);
      setMessages([]);
      void startConversation({ locale: nextLocale });
    } else if (session) {
      void api
        .post<{ conversation: AiConversationItem }>(
          `/assistant/conversations/${session.publicId}/intake`,
          { locale: nextLocale },
          { 'X-Assistant-Token': session.token },
        )
        .then((res) => setConversation(res.conversation))
        .catch(() => {
          // Non-blocking locale hint sync
        });
    }
  };

  const handleDocumentUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file || uploadingDoc) return;

    setUploadingDoc(true);
    setErrorBanner(null);

    try {
      let activeSession = session;
      if (!activeSession) {
        activeSession = await startConversation({ mode: 'intake' });
        if (!activeSession) {
          setUploadingDoc(false);
          return;
        }
      }

      const formData = new FormData();
      formData.append('file', file);
      if (input.trim()) {
        formData.append('note', input.trim());
        setInput('');
      }

      const res = await api.upload<{
        message: string;
        conversation: AiConversationItem;
        visitor_message: AiMessageItem;
        reply_message: AiMessageItem | null;
        suggested_actions: string[];
      }>(`/assistant/conversations/${activeSession.publicId}/attachments`, formData, {
        'X-Assistant-Token': activeSession.token,
      });

      setConversation(res.conversation);
      setSuggestedActions(res.suggested_actions ?? []);
      setMessages((prev) => {
        const seen = new Set(prev.map((m) => m.id));
        const next = [...prev];
        if (!seen.has(res.visitor_message.id)) next.push(res.visitor_message);
        if (res.reply_message && !seen.has(res.reply_message.id)) next.push(res.reply_message);
        return next;
      });
      setShowBriefCard(true);
      notify(res.message, 'success');
    } catch (err) {
      setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not upload project document.');
    } finally {
      setUploadingDoc(false);
    }
  };

  const handleMessageFeedback = async (messageId: number, feedback: 'helpful' | 'unhelpful') => {
    if (!session || feedbackBusyId === messageId) return;
    setFeedbackBusyId(messageId);
    try {
      await api.post<{ message: string; feedback: 'helpful' | 'unhelpful' }>(
        `/assistant/conversations/${session.publicId}/messages/${messageId}/feedback`,
        { feedback },
        { 'X-Assistant-Token': session.token },
      );
      setMessages((prev) => prev.map((m) => (m.id === messageId ? { ...m, feedback } : m)));
      notify(
        feedback === 'helpful'
          ? uiLocale === 'bn'
            ? 'ধন্যবাদ! AI Brain এটি মনে রাখবে।'
            : 'Thanks! Reinforced into AI Brain self-learning.'
          : uiLocale === 'bn'
            ? 'ফিডব্যাক নোট করা হয়েছে — AI টিউন করা হবে।'
            : 'Feedback recorded for AI Brain tuning.',
        'info',
      );
    } catch (err) {
      setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not save feedback.');
    } finally {
      setFeedbackBusyId(null);
    }
  };

  const submitChatCsat = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!session || csatSubmitting) return;
    setCsatSubmitting(true);
    setErrorBanner(null);
    try {
      const displayName = csatName.trim() || conversation?.visitor_name || user?.name || 'Website Visitor';
      const note =
        csatComment.trim() ||
        (csatRating >= 4
          ? 'Helpful, responsive consultation and clear project guidance.'
          : 'Shared post-chat satisfaction feedback via the assistant.');

      const res = await api.post<{ message: string }>(
        '/reviews',
        {
          reviewer_name: displayName,
          reviewer_email: conversation?.visitor_email || user?.email || null,
          reviewer_company: conversation?.visitor_company || null,
          service_category: 'support',
          project_title: conversation?.intake_data?.project_title || 'AI Brain & Live Support Consultation',
          rating: csatRating,
          communication_rating: csatRating,
          would_recommend: csatRating >= 4,
          headline:
            csatRating >= 4
              ? `${csatRating}/5 satisfaction with AI & Live Support`
              : `${csatRating}/5 support experience feedback`,
          body: note.length >= 15 ? note : `${note} (Rated ${csatRating}/5 via Live Assistant)`,
          conversation_public_id: session.publicId,
        },
        { 'X-Assistant-Token': session.token },
      );

      setCsatSubmitted(true);
      setCsatOpen(false);
      notify(res.message, 'success');
    } catch (err) {
      setErrorBanner(err instanceof ApiError ? err.firstError() : 'Could not submit satisfaction rating.');
    } finally {
      setCsatSubmitting(false);
    }
  };

  const isHumanLive = conversation?.status === 'human_handoff';
  const progress = conversation?.intake_progress;
  const intakeData = conversation?.intake_data;
  const pricing = conversation?.pricing_estimate;
  const attachments = conversation?.attachments ?? [];
  const attachmentsLimit = conversation?.attachments_limit ?? 5;
  const hasCustomerInfo = Boolean(
    user ||
      conversation?.is_authenticated_member ||
      conversation?.customer_info_completed ||
      (conversation?.visitor_name && conversation?.visitor_email),
  );
  const showCustomerOnboarding = !booting && (editingCustomerInfo || (!user && (!conversation || !hasCustomerInfo)));
  const hasProjectSignals = Boolean(
    intakeData?.project_category ||
      (intakeData?.features && intakeData.features.length > 0) ||
      intakeData?.platform ||
      conversation?.budget_range ||
      conversation?.timeline,
  );
  const showProgressRibbon = Boolean(
    !showCustomerOnboarding &&
      !isHumanLive &&
      (conversation?.mode === 'discovery' ||
        conversation?.mode === 'intake' ||
        hasProjectSignals ||
        pricing?.ready ||
        attachments.length > 0),
  );
  const copyableBrief = useMemo(() => (conversation ? buildCopyableBriefText(conversation) : ''), [conversation]);

  return (
    <div className="no-print fixed right-4 bottom-4 z-40 sm:right-5 sm:bottom-5">
      {open ? (
        <div
          role="dialog"
          aria-modal="false"
          aria-label="Autonomous AI Brain & Client Support"
          className="df-card flex h-[39rem] max-h-[85vh] w-[26.5rem] max-w-[calc(100vw-2rem)] flex-col overflow-hidden shadow-2xl"
        >
          {/* Header */}
          <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-4 py-3">
            <div className="flex min-w-0 items-center gap-2.5">
              <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[var(--accent)] text-[var(--accent-fg)]">
                {isHumanLive ? <Headphones className="h-4 w-4" /> : <BrainCircuit className="h-4 w-4" />}
              </span>
              <div className="min-w-0">
                <p className="truncate text-xs font-bold text-[var(--text-primary)]">
                  {site?.brand_name ?? 'Shamim'} · AI Brain
                </p>
                <p className="flex items-center gap-1.5 font-mono text-[10px] text-[var(--text-muted)]">
                  <span
                    className={`h-1.5 w-1.5 shrink-0 rounded-full ${
                      isHumanLive ? 'bg-amber-500' : 'bg-emerald-500'
                    }`}
                  />
                  <span className="truncate">
                    {isHumanLive
                      ? `Live Telegram (${conversation?.short_ref ?? ''})`
                      : assistant?.ai_ready
                        ? 'Laravel AI SDK · Autonomous'
                        : 'Autonomous Intake & 24/7 Support'}
                  </span>
                </p>
              </div>
            </div>

            <div className="flex shrink-0 items-center gap-1">
              {/* Bilingual Toggle */}
              <div
                className="inline-flex rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-0.5 text-[10px] font-semibold"
                role="group"
                aria-label="Assistant language"
              >
                <button
                  type="button"
                  onClick={() => handleLocaleSwitch('en')}
                  aria-pressed={uiLocale === 'en'}
                  className={`cursor-pointer rounded px-1.5 py-0.5 transition-colors ${
                    uiLocale === 'en'
                      ? 'bg-[var(--accent)] text-[var(--accent-fg)]'
                      : 'text-[var(--text-muted)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  EN
                </button>
                <button
                  type="button"
                  onClick={() => handleLocaleSwitch('bn')}
                  aria-pressed={uiLocale === 'bn'}
                  title="Switch chat language to Bangla"
                  className={`cursor-pointer rounded px-1.5 py-0.5 transition-colors ${
                    uiLocale === 'bn'
                      ? 'bg-[var(--accent)] text-[var(--accent-fg)]'
                      : 'text-[var(--text-muted)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  BN
                </button>
              </div>

              <button
                type="button"
                onClick={() => resetThread()}
                aria-label="Start new conversation"
                title="New conversation"
                className="cursor-pointer rounded-md p-1.5 text-[var(--text-muted)] transition-colors hover:bg-[var(--bg-surface)] hover:text-[var(--text-primary)]"
              >
                <RotateCcw className="h-3.5 w-3.5" />
              </button>
              <button
                type="button"
                onClick={() => setOpen(false)}
                aria-label="Close AI Brain assistant"
                className="cursor-pointer rounded-md p-1.5 text-[var(--text-muted)] transition-colors hover:bg-[var(--bg-surface)] hover:text-[var(--text-primary)]"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
          </div>

          {/* Active Customer Identity Strip (with 1-click Edit Info) */}
          {!showCustomerOnboarding && conversation && hasCustomerInfo && (
            <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] bg-[var(--bg-surface)] px-4 py-1.5 text-[11px]">
              <div className="flex min-w-0 items-center gap-1.5 text-[var(--text-secondary)]">
                <User className="h-3 w-3 shrink-0 text-[var(--accent)]" />
                <span className="truncate font-medium text-[var(--text-primary)]">{conversation.visitor_name ?? user?.name}</span>
                {(conversation.is_authenticated_member || user) && (
                  <span className="shrink-0 rounded bg-[var(--accent-soft)] px-1.5 py-0.5 font-mono text-[9px] font-semibold text-[var(--accent-ink)]">
                    Member
                  </span>
                )}
                {(conversation.visitor_email ?? user?.email) && (
                  <span className="hidden truncate font-mono text-[10px] text-[var(--text-muted)] sm:inline">
                    · {conversation.visitor_email ?? user?.email}
                  </span>
                )}
              </div>
              <button
                type="button"
                onClick={() => {
                  setCustomerName(conversation.visitor_name ?? customerName);
                  setCustomerEmail(conversation.visitor_email ?? customerEmail);
                  setCustomerCompany(conversation.visitor_company ?? customerCompany);
                  setCustomerPhone(conversation.client_phone ?? conversation.intake_data?.client_phone ?? customerPhone);
                  setEditingCustomerInfo(true);
                }}
                className="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded px-1.5 py-0.5 font-mono text-[10px] font-medium text-[var(--text-muted)] transition-colors hover:bg-[var(--bg-subtle)] hover:text-[var(--accent)]"
              >
                <Pencil className="h-2.5 w-2.5" />
                {uiLocale === 'bn' ? 'তথ্য এডিট' : 'Edit Info'}
              </button>
            </div>
          )}

          {/* Live 5-Step Project Intake Progress Ribbon */}
          {showProgressRibbon && progress && (
            <div className="border-b border-[var(--border-hairline)] bg-[var(--bg-surface)] px-4 py-2.5">
              <div className="flex items-center justify-between gap-2 text-[11px]">
                <span className="flex items-center gap-1.5 font-medium text-[var(--text-primary)]">
                  <ClipboardList className="h-3.5 w-3.5 text-[var(--accent)]" />
                  <span className="truncate">{progress.stage_label}</span>
                </span>
                <div className="flex shrink-0 items-center gap-1.5">
                  {pricing?.ready && pricing.formatted_usd && (
                    <span className="rounded bg-[var(--accent-soft)] px-1.5 py-0.5 font-mono text-[10px] font-semibold tabular-nums text-[var(--accent-ink)]">
                      {pricing.formatted_usd}
                    </span>
                  )}
                  <span className="font-mono text-[10px] font-semibold tabular-nums text-[var(--accent)]">
                    {progress.completed_steps}/{progress.total_steps} · {progress.percent}%
                  </span>
                  <button
                    type="button"
                    onClick={() => setShowBriefCard((v) => !v)}
                    className="inline-flex cursor-pointer items-center gap-1 rounded border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-1.5 py-0.5 font-mono text-[10px] font-medium text-[var(--text-primary)] transition-colors hover:border-[var(--accent)]"
                  >
                    {uiLocale === 'bn' ? 'ব্রিফ' : 'Brief'}
                    {attachments.length > 0 ? ` (${attachments.length})` : ''}
                    {showBriefCard ? <ChevronUp className="h-3 w-3" /> : <ChevronDown className="h-3 w-3" />}
                  </button>
                </div>
              </div>
              <div className="mt-1.5 grid grid-cols-5 gap-1" aria-hidden="true">
                {[1, 2, 3, 4, 5].map((step) => (
                  <span
                    key={step}
                    className={`h-1 rounded-full transition-colors ${
                      step <= progress.completed_steps ? 'bg-[var(--accent)]' : 'bg-[var(--border-hairline)]'
                    }`}
                  />
                ))}
              </div>
            </div>
          )}

          {/* Expandable Live Project Brief & Blueprint Card */}
          {!showCustomerOnboarding && showBriefCard && conversation && (
            <div className="max-h-64 space-y-2.5 overflow-y-auto border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)]/75 px-4 py-3 text-xs">
              <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-1.5 font-semibold text-[var(--text-primary)]">
                  <CheckCircle2 className="h-3.5 w-3.5 text-[var(--accent)]" />
                  <span>
                    {intakeData?.project_title ?? (uiLocale === 'bn' ? 'প্রজেক্ট ব্রিফ সারাংশ' : 'Live Project Blueprint')}
                  </span>
                </div>
                <div className="flex items-center gap-1.5">
                  {progress?.brief_submitted ? (
                    <Badge tone="emerald">CRM Saved</Badge>
                  ) : (
                    <Badge tone="amber">Draft</Badge>
                  )}
                  <CopyButton text={copyableBrief} label="Copy" />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-2 text-[11px]">
                {intakeData?.platform && (
                  <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2">
                    <p className="font-mono text-[9px] uppercase text-[var(--text-muted)]">Platform</p>
                    <p className="mt-0.5 font-medium text-[var(--text-primary)]">{intakeData.platform}</p>
                  </div>
                )}
                {(conversation.timeline || intakeData?.estimated_timeline) && (
                  <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2">
                    <p className="font-mono text-[9px] uppercase text-[var(--text-muted)]">Timeline</p>
                    <p className="mt-0.5 font-medium text-[var(--text-primary)]">
                      {conversation.timeline ?? intakeData?.estimated_timeline}
                    </p>
                  </div>
                )}
                {(conversation.budget_range || intakeData?.estimated_range) && (
                  <div className="col-span-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2">
                    <p className="font-mono text-[9px] uppercase text-[var(--text-muted)]">Budget / Indicative Estimate</p>
                    <p className="mt-0.5 font-medium text-[var(--text-primary)]">
                      {conversation.budget_range ?? intakeData?.estimated_range}
                    </p>
                  </div>
                )}
              </div>

              {/* Live Requirement-Based Pricing Breakdown */}
              {pricing?.ready && pricing.formatted_usd && (
                <div className="space-y-1.5 rounded-lg border border-[var(--accent)]/35 bg-[var(--bg-surface)] p-2.5 text-[11px]">
                  <div className="flex items-center justify-between gap-2">
                    <span className="inline-flex items-center gap-1 font-mono text-[9.5px] font-semibold uppercase tracking-wider text-[var(--accent)]">
                      <Calculator className="h-3 w-3" />
                      {uiLocale === 'bn' ? 'অটো প্রাইস এস্টিমেট' : 'Dynamic Requirement Estimate'}
                    </span>
                    <Badge tone={pricing.confidence === 'high' ? 'emerald' : 'amber'}>
                      {pricing.confidence}
                    </Badge>
                  </div>
                  <div className="flex flex-wrap items-baseline justify-between gap-1">
                    <span className="font-mono text-sm font-bold tabular-nums text-[var(--text-primary)]">
                      {pricing.formatted_usd}
                    </span>
                    {pricing.formatted_bdt && (
                      <span className="font-mono text-[10.5px] tabular-nums text-[var(--text-secondary)]">
                        {pricing.formatted_bdt}
                      </span>
                    )}
                  </div>
                  {pricing.line_items.length > 0 && (
                    <div className="space-y-0.5 border-t border-[var(--border-hairline)] pt-1.5">
                      {pricing.line_items.slice(0, 6).map((item, idx) => (
                        <div key={`${item.label}-${idx}`} className="flex items-center justify-between gap-2 text-[10.5px]">
                          <span className="truncate text-[var(--text-secondary)]">{item.label}</span>
                          <span className="shrink-0 font-mono tabular-nums text-[var(--text-primary)]">
                            ~${item.usd.toLocaleString()}
                          </span>
                        </div>
                      ))}
                    </div>
                  )}
                  {pricing.multiplier_notes.length > 0 && (
                    <p className="border-t border-[var(--border-hairline)] pt-1 font-mono text-[9.5px] text-[var(--text-muted)]">
                      {pricing.multiplier_notes.join(' · ')}
                    </p>
                  )}
                </div>
              )}

              {/* Stored Private Project Documentation */}
              {attachments.length > 0 && (
                <div className="space-y-1.5">
                  <div className="flex items-center justify-between">
                    <p className="font-mono text-[9px] uppercase text-[var(--text-muted)]">
                      Stored Project Docs ({attachments.length}/{attachmentsLimit})
                    </p>
                    {attachments.length < attachmentsLimit && (
                      <button
                        type="button"
                        onClick={() => fileInputRef.current?.click()}
                        className="cursor-pointer font-mono text-[10px] font-semibold text-[var(--accent)] hover:underline"
                      >
                        + Attach
                      </button>
                    )}
                  </div>
                  <div className="space-y-1">
                    {attachments.map((att) => (
                      <div
                        key={att.public_id}
                        className="flex items-center justify-between gap-2 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2 py-1 text-[10.5px]"
                      >
                        <span className="inline-flex min-w-0 items-center gap-1.5 text-[var(--text-primary)]">
                          <FileText className="h-3 w-3 shrink-0 text-[var(--accent)]" />
                          <span className="truncate">{att.original_name}</span>
                        </span>
                        <div className="flex shrink-0 items-center gap-1.5 font-mono text-[9.5px]">
                          <span className="tabular-nums text-[var(--text-muted)]">
                            {Math.max(1, Math.round(att.size_bytes / 1024))}KB
                          </span>
                          <Badge tone={att.scan_status === 'clean' ? 'emerald' : 'danger'}>
                            {att.scan_status}
                          </Badge>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              )}

              {intakeData?.features && intakeData.features.length > 0 && (
                <div>
                  <p className="mb-1 font-mono text-[9px] uppercase text-[var(--text-muted)]">Captured Features</p>
                  <div className="flex flex-wrap gap-1">
                    {intakeData.features.slice(0, 6).map((feat) => (
                      <Badge key={feat} tone="neutral">
                        {feat}
                      </Badge>
                    ))}
                  </div>
                </div>
              )}

              {intakeData?.recommended_stack && intakeData.recommended_stack.length > 0 && (
                <div>
                  <p className="mb-1 font-mono text-[9px] uppercase text-[var(--text-muted)]">Recommended Stack</p>
                  <div className="flex flex-wrap gap-1">
                    {intakeData.recommended_stack.slice(0, 6).map((tech) => {
                      const brandKey = resolveTechBrandKey(tech);
                      return (
                        <Badge key={tech} tone="emerald">
                          {brandKey && <BrandIcon name={brandKey} className="h-3 w-3" />}
                          {tech}
                        </Badge>
                      );
                    })}
                  </div>
                </div>
              )}

              {!progress?.brief_submitted && (
                <form onSubmit={(e) => void submitStructuredBrief(e)} className="space-y-2 border-t border-[var(--border-hairline)] pt-2">
                  <p className="text-[11px] font-medium text-[var(--text-secondary)]">
                    {uiLocale === 'bn'
                      ? 'দ্রুত CRM-এ প্রজেক্ট ব্রিফ সেভ করতে নাম ও ইমেইল দিন:'
                      : 'Lock in your automated brief in CRM right now:'}
                  </p>
                  <div className="grid grid-cols-2 gap-1.5">
                    <input
                      required
                      value={briefName}
                      onChange={(e) => setBriefName(e.target.value)}
                      placeholder="Your name *"
                      aria-label="Client name for project brief"
                      className="df-input py-1 text-xs"
                    />
                    <input
                      required
                      type="email"
                      value={briefEmail}
                      onChange={(e) => setBriefEmail(e.target.value)}
                      placeholder="Email *"
                      aria-label="Client email for project brief"
                      className="df-input py-1 text-xs"
                    />
                  </div>
                  <div className="flex items-center gap-1.5">
                    <input
                      value={briefPhone}
                      onChange={(e) => setBriefPhone(e.target.value)}
                      placeholder="WhatsApp / Phone (optional)"
                      aria-label="WhatsApp or phone"
                      className="df-input flex-1 py-1 text-xs"
                    />
                    <Button type="submit" size="sm" variant="primary" loading={submittingBrief}>
                      Save Brief
                    </Button>
                  </div>
                </form>
              )}
            </div>
          )}

          {/* First-Time Pre-Chat Customer Information Gate (or Edit Customer Info) */}
          {showCustomerOnboarding ? (
            <div className="flex-1 overflow-y-auto px-4 py-4">
              {errorBanner && (
                <div className="mb-3">
                  <Alert tone="danger">{errorBanner}</Alert>
                </div>
              )}

              <div className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/70 p-3.5">
                <div className="flex items-start gap-2.5">
                  <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent-ink)]">
                    <UserCheck className="h-4 w-4" />
                  </span>
                  <div className="min-w-0">
                    <h3
                      className={`text-sm font-bold text-[var(--text-primary)] ${uiLocale === 'bn' ? 'bn-text' : ''}`}
                    >
                      {editingCustomerInfo && conversation
                        ? uiLocale === 'bn'
                          ? 'আপনার তথ্য আপডেট করুন'
                          : 'Update Your Details'
                        : uiLocale === 'bn'
                          ? 'শুরু করার আগে আপনার তথ্য দিন'
                          : 'Tell us a bit about you first'}
                    </h3>
                    <p
                      className={`mt-0.5 text-[11.5px] leading-relaxed text-[var(--text-secondary)] ${
                        uiLocale === 'bn' ? 'bn-text' : ''
                      }`}
                    >
                      {uiLocale === 'bn'
                        ? 'আপনার নাম ও যোগাযোগের তথ্য দিন যাতে AI Brain ও শামীম আপনাকে সঠিকভাবে গাইড ও ফলো-আপ করতে পারেন।'
                        : 'Share your contact info once so our AI Brain & Shamim can personalize your guidance and follow up cleanly.'}
                    </p>
                  </div>
                </div>

                {pendingLaunch && (
                  <div className="mt-3 rounded-lg border border-[var(--accent-border)] bg-[var(--accent-soft)] px-2.5 py-2 text-[11px] text-[var(--accent-ink)]">
                    <span className="font-mono text-[9.5px] font-semibold uppercase tracking-wider">
                      {uiLocale === 'bn' ? 'পরবর্তী প্রশ্ন প্রস্তুত · ' : 'Ready to ask · '}
                    </span>
                    <span className={containsBengali(pendingLaunch.prompt) ? 'bn-text' : ''}>
                      {pendingLaunch.prompt}
                    </span>
                  </div>
                )}

                <form onSubmit={(e) => void submitCustomerInfo(e)} className="mt-3.5 space-y-2.5 text-xs">
                  <div>
                    <label
                      htmlFor="chatbot-customer-name"
                      className={`mb-1 flex items-center gap-1 text-[11px] font-semibold text-[var(--text-primary)] ${
                        uiLocale === 'bn' ? 'bn-text' : ''
                      }`}
                    >
                      <User className="h-3 w-3 text-[var(--accent)]" />
                      {uiLocale === 'bn' ? 'আপনার নাম *' : 'Full Name *'}
                    </label>
                    <input
                      id="chatbot-customer-name"
                      required
                      minLength={2}
                      maxLength={120}
                      autoComplete="name"
                      value={customerName}
                      onChange={(e) => setCustomerName(e.target.value)}
                      placeholder={uiLocale === 'bn' ? 'যেমন: রাহাত হোসেন' : 'e.g. Rahat Hossain'}
                      className={`df-input py-2 text-xs ${uiLocale === 'bn' ? 'bn-text' : ''}`}
                    />
                  </div>

                  <div>
                    <label
                      htmlFor="chatbot-customer-email"
                      className={`mb-1 flex items-center gap-1 text-[11px] font-semibold text-[var(--text-primary)] ${
                        uiLocale === 'bn' ? 'bn-text' : ''
                      }`}
                    >
                      <Mail className="h-3 w-3 text-[var(--accent)]" />
                      {uiLocale === 'bn' ? 'ইমেইল ঠিকানা *' : 'Email Address *'}
                    </label>
                    <input
                      id="chatbot-customer-email"
                      required
                      type="email"
                      maxLength={160}
                      autoComplete="email"
                      value={customerEmail}
                      onChange={(e) => setCustomerEmail(e.target.value)}
                      placeholder="name@company.com"
                      className="df-input py-2 text-xs"
                    />
                  </div>

                  <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <div>
                      <label
                        htmlFor="chatbot-customer-phone"
                        className={`mb-1 flex items-center gap-1 text-[11px] font-semibold text-[var(--text-primary)] ${
                          uiLocale === 'bn' ? 'bn-text' : ''
                        }`}
                      >
                        <Phone className="h-3 w-3 text-[var(--text-muted)]" />
                        {uiLocale === 'bn' ? 'ফোন / হোয়াটসঅ্যাপ' : 'Phone / WhatsApp'}
                      </label>
                      <input
                        id="chatbot-customer-phone"
                        type="tel"
                        maxLength={40}
                        autoComplete="tel"
                        value={customerPhone}
                        onChange={(e) => setCustomerPhone(e.target.value)}
                        placeholder="+880 17XX-XXXXXX"
                        className="df-input py-2 text-xs"
                      />
                    </div>
                    <div>
                      <label
                        htmlFor="chatbot-customer-company"
                        className={`mb-1 flex items-center gap-1 text-[11px] font-semibold text-[var(--text-primary)] ${
                          uiLocale === 'bn' ? 'bn-text' : ''
                        }`}
                      >
                        <Building2 className="h-3 w-3 text-[var(--text-muted)]" />
                        {uiLocale === 'bn' ? 'কোম্পানি (ঐচ্ছিক)' : 'Company (Optional)'}
                      </label>
                      <input
                        id="chatbot-customer-company"
                        maxLength={140}
                        autoComplete="organization"
                        value={customerCompany}
                        onChange={(e) => setCustomerCompany(e.target.value)}
                        placeholder={uiLocale === 'bn' ? 'প্রতিষ্ঠানের নাম' : 'Company or startup'}
                        className={`df-input py-2 text-xs ${uiLocale === 'bn' ? 'bn-text' : ''}`}
                      />
                    </div>
                  </div>

                  <div>
                    <p
                      className={`mb-1.5 text-[11px] font-semibold text-[var(--text-primary)] ${
                        uiLocale === 'bn' ? 'bn-text' : ''
                      }`}
                    >
                      {uiLocale === 'bn' ? 'কী বিষয়ে সাহায্য দরকার?' : 'How can we help today?'}
                    </p>
                    <div className="grid grid-cols-2 gap-1.5">
                      {PRECHAT_TOPICS.map((item) => {
                        const active = customerTopic === item.value;
                        return (
                          <button
                            key={item.value}
                            type="button"
                            aria-pressed={active}
                            onClick={() => setCustomerTopic(item.value)}
                            className={`cursor-pointer rounded-lg border px-2.5 py-1.5 text-left text-[11px] font-medium transition-colors ${
                              uiLocale === 'bn' ? 'bn-text' : ''
                            } ${
                              active
                                ? 'border-[var(--accent)] bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                                : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
                            }`}
                          >
                            {uiLocale === 'bn' ? item.labelBn : item.labelEn}
                          </button>
                        );
                      })}
                    </div>
                  </div>

                  <div className="flex items-center gap-2 pt-1">
                    {editingCustomerInfo && conversation && hasCustomerInfo && (
                      <Button
                        type="button"
                        size="sm"
                        variant="secondary"
                        onClick={() => {
                          setEditingCustomerInfo(false);
                          setErrorBanner(null);
                        }}
                      >
                        {uiLocale === 'bn' ? 'বাতিল' : 'Cancel'}
                      </Button>
                    )}
                    <Button
                      type="submit"
                      size="sm"
                      variant="primary"
                      loading={savingCustomerInfo || booting}
                      className="flex-1"
                    >
                      <span className={uiLocale === 'bn' ? 'bn-text' : ''}>
                        {editingCustomerInfo && conversation
                          ? uiLocale === 'bn'
                            ? 'তথ্য সেভ করুন'
                            : 'Save Details'
                          : uiLocale === 'bn'
                            ? 'চ্যাট শুরু করুন'
                            : 'Start Chat'}
                      </span>
                      <ArrowRight className="h-3.5 w-3.5" />
                    </Button>
                  </div>

                  <p
                    className={`flex items-center justify-center gap-1 pt-0.5 text-center text-[10px] text-[var(--text-muted)] ${
                      uiLocale === 'bn' ? 'bn-text' : ''
                    }`}
                  >
                    <ShieldCheck className="h-3 w-3 text-[var(--accent)]" />
                    {uiLocale === 'bn'
                      ? 'আপনার তথ্য সম্পূর্ণ নিরাপদ এবং শুধুমাত্র আপনার সাপোর্টের জন্য ব্যবহৃত হয়।'
                      : 'Private & encrypted — used only to personalize your consultation.'}
                  </p>

                  {!user && !editingCustomerInfo && (
                    <p
                      className={`text-center text-[11px] text-[var(--text-secondary)] ${
                        uiLocale === 'bn' ? 'bn-text' : ''
                      }`}
                    >
                      {uiLocale === 'bn' ? 'আগে থেকেই অ্যাকাউন্ট আছে? ' : 'Already have an account? '}
                      <Link
                        to="/login"
                        onClick={() => setOpen(false)}
                        className="font-semibold text-[var(--accent)] hover:underline"
                      >
                        {uiLocale === 'bn' ? 'সাইন ইন করুন' : 'Sign in to skip'}
                      </Link>
                    </p>
                  )}
                </form>
              </div>
            </div>
          ) : (
            <>
              {/* Messages Stream */}
              <div className="flex-1 space-y-3 overflow-y-auto px-4 py-3.5 text-sm">
                {errorBanner && <Alert tone="danger">{errorBanner}</Alert>}

            {booting && messages.length === 0 ? (
              <p className="py-8 text-center font-mono text-xs text-[var(--text-muted)]">
                {uiLocale === 'bn' ? 'AI Brain চালু হচ্ছে...' : 'Connecting AI Brain...'}
              </p>
            ) : (
              messages.map((msg) => {
                const isVisitor = msg.sender_type === 'visitor';
                const isAdmin = msg.sender_type === 'human_admin' || msg.sender_type === 'admin';
                const isSystem = msg.sender_type === 'system';
                const isBnMsg = containsBengali(msg.body);

                if (isSystem) {
                  return (
                    <div
                      key={msg.id}
                      className={`rounded-lg border border-emerald-500/25 bg-[var(--accent-soft)] px-3 py-2 text-xs leading-relaxed text-[var(--accent-ink)] ${
                        isBnMsg ? 'bn-text' : ''
                      }`}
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
                      {isVisitor
                        ? uiLocale === 'bn'
                          ? 'আপনি'
                          : 'You'
                        : isAdmin
                          ? `${msg.sender_name ?? 'Shamim'} (Human)`
                          : msg.sender_name ?? 'AI Brain'}
                    </span>
                    <div
                      lang={isBnMsg ? 'bn' : undefined}
                      className={`max-w-[90%] rounded-xl px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-line ${
                        isBnMsg ? 'bn-text' : ''
                      } ${
                        isVisitor
                          ? 'bg-[var(--accent)] font-medium text-[var(--accent-fg)]'
                          : isAdmin
                            ? 'border border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--text-primary)]'
                            : 'border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-primary)]'
                      }`}
                    >
                      {isVisitor ? msg.body : renderSafeRichText(msg.body)}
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
                    {!isVisitor && !isAdmin && msg.sender_type === 'ai_agent' && (
                      <div className="mt-1 flex items-center gap-1 pl-0.5">
                        <button
                          type="button"
                          disabled={feedbackBusyId === msg.id}
                          onClick={() => void handleMessageFeedback(msg.id, 'helpful')}
                          aria-label="Mark response helpful"
                          aria-pressed={msg.feedback === 'helpful'}
                          className={`inline-flex cursor-pointer items-center gap-1 rounded px-1.5 py-0.5 font-mono text-[10px] transition-colors ${
                            msg.feedback === 'helpful'
                              ? 'bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                              : 'text-[var(--text-muted)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
                          }`}
                        >
                          <ThumbsUp className="h-2.5 w-2.5" />
                        </button>
                        <button
                          type="button"
                          disabled={feedbackBusyId === msg.id}
                          onClick={() => void handleMessageFeedback(msg.id, 'unhelpful')}
                          aria-label="Mark response needs tuning"
                          aria-pressed={msg.feedback === 'unhelpful'}
                          className={`inline-flex cursor-pointer items-center gap-1 rounded px-1.5 py-0.5 font-mono text-[10px] transition-colors ${
                            msg.feedback === 'unhelpful'
                              ? 'bg-[var(--danger-soft)] font-semibold text-[var(--danger-ink)]'
                              : 'text-[var(--text-muted)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
                          }`}
                        >
                          <ThumbsDown className="h-2.5 w-2.5" />
                        </button>
                      </div>
                    )}
                  </div>
                );
              })
            )}

            {/* 4-Mode Quick Launcher on fresh conversation */}
            {messages.length <= 1 && !booting && !showHandoffForm && (
              <div className="space-y-2 pt-1">
                <p className={`font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)] ${uiLocale === 'bn' ? 'bn-text' : ''}`}>
                  {uiLocale === 'bn' ? 'কীভাবে শুরু করতে চান?' : 'Choose how AI Brain can help'}
                </p>
                <div className="grid grid-cols-2 gap-2">
                  {QUICK_MODES.map((item) => (
                    <button
                      key={item.id}
                      type="button"
                      onClick={() => void sendMessage(uiLocale === 'bn' ? item.promptBn : item.promptEn)}
                      className={`flex cursor-pointer flex-col items-start gap-1 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2.5 text-left transition-colors hover:border-[var(--accent)] hover:bg-[var(--bg-subtle)] ${
                        uiLocale === 'bn' ? 'bn-text' : ''
                      }`}
                    >
                      <span className="flex h-6 w-6 items-center justify-center rounded-md bg-[var(--accent-soft)] text-[var(--accent)]">
                        {item.icon === 'compass' && <Compass className="h-3.5 w-3.5" />}
                        {item.icon === 'support' && <LifeBuoy className="h-3.5 w-3.5" />}
                        {item.icon === 'package' && <Package className="h-3.5 w-3.5" />}
                        {item.icon === 'telegram' && <BrandIcon name="telegram" className="h-3.5 w-3.5" />}
                      </span>
                      <span className="text-[11px] font-semibold leading-tight text-[var(--text-primary)]">
                        {uiLocale === 'bn' ? item.titleBn : item.titleEn}
                      </span>
                      <span className="text-[10px] leading-snug text-[var(--text-muted)]">
                        {uiLocale === 'bn' ? item.subBn : item.subEn}
                      </span>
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
                    className={`cursor-pointer rounded-full border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-2.5 py-1 text-left text-[11px] text-[var(--text-secondary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--text-primary)] ${
                      containsBengali(act) ? 'bn-text' : ''
                    }`}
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
                    <BrandIcon name="telegram" className="h-4 w-4 shrink-0 text-[var(--accent)]" />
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
                  With your explicit permission, your captured requirements brief and chat summary will go directly to
                  Shamim’s Telegram Bot so he can reply live right inside this window.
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
                    <option value="support">Package / Client Support</option>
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
                    I grant permission to send my project brief and chat transcript to Shamim via Telegram for live human support.
                  </span>
                </label>

                <Button type="submit" variant="primary" size="sm" loading={approvingHandoff} disabled={!handoffConsent} className="w-full">
                  <ShieldCheck className="h-3.5 w-3.5" /> Approve &amp; Escalate to Telegram
                </Button>
              </form>
            )}

            <div ref={listEndRef} />
          </div>

          {/* Post-Chat Customer Satisfaction (CSAT) Quick Rating Bar */}
          {session && !csatDismissed && !csatSubmitted && messages.length >= 3 && !showHandoffForm && (
            <div className="border-t border-[var(--border-hairline)] bg-[var(--bg-subtle)]/80 px-3.5 py-2">
              {!csatOpen ? (
                <div className="flex items-center justify-between gap-2">
                  <span className={`font-mono text-[10px] font-medium text-[var(--text-secondary)] ${uiLocale === 'bn' ? 'bn-text' : ''}`}>
                    {uiLocale === 'bn' ? 'অভিজ্ঞতা কেমন লাগলো?' : 'Rate your experience:'}
                  </span>
                  <div className="flex items-center gap-0.5">
                    {[1, 2, 3, 4, 5].map((star) => (
                      <button
                        key={star}
                        type="button"
                        aria-label={`Rate ${star} out of 5 stars`}
                        onClick={() => {
                          setCsatRating(star);
                          setCsatOpen(true);
                        }}
                        className="cursor-pointer rounded p-1 transition-transform hover:scale-110"
                      >
                        <Star className="h-3.5 w-3.5 text-amber-400 hover:fill-amber-400" />
                      </button>
                    ))}
                    <button
                      type="button"
                      onClick={() => setCsatDismissed(true)}
                      aria-label="Dismiss rating prompt"
                      className="ml-1 cursor-pointer rounded p-0.5 text-[var(--text-muted)] hover:text-[var(--text-primary)]"
                    >
                      <X className="h-3 w-3" />
                    </button>
                  </div>
                </div>
              ) : (
                <form onSubmit={(e) => void submitChatCsat(e)} className="space-y-2 text-xs">
                  <div className="flex items-center justify-between">
                    <div className="flex items-center gap-1">
                      {[1, 2, 3, 4, 5].map((star) => (
                        <button
                          key={star}
                          type="button"
                          onClick={() => setCsatRating(star)}
                          aria-label={`Select ${star} stars`}
                          className="cursor-pointer p-0.5"
                        >
                          <Star
                            className={`h-3.5 w-3.5 ${
                              star <= csatRating ? 'fill-amber-400 text-amber-400' : 'text-[var(--border-strong)]'
                            }`}
                          />
                        </button>
                      ))}
                      <span className="ml-1 font-mono text-[10px] font-semibold text-[var(--text-primary)]">
                        {csatRating}/5
                      </span>
                    </div>
                    <button
                      type="button"
                      onClick={() => setCsatOpen(false)}
                      aria-label="Collapse rating form"
                      className="cursor-pointer text-[var(--text-muted)] hover:text-[var(--text-primary)]"
                    >
                      <X className="h-3.5 w-3.5" />
                    </button>
                  </div>
                  <input
                    required
                    minLength={2}
                    value={csatName}
                    onChange={(e) => setCsatName(e.target.value)}
                    placeholder={uiLocale === 'bn' ? 'আপনার নাম *' : 'Your name *'}
                    aria-label="Your name for review"
                    className="df-input py-1.5 text-xs"
                  />
                  <input
                    required
                    minLength={15}
                    value={csatComment}
                    onChange={(e) => setCsatComment(e.target.value)}
                    placeholder={uiLocale === 'bn' ? 'এক লাইনে আপনার অভিজ্ঞতা লিখুন...' : 'One-line review of your experience...'}
                    aria-label="Short satisfaction review"
                    className="df-input py-1.5 text-xs"
                  />
                  <Button type="submit" size="sm" variant="primary" loading={csatSubmitting} className="w-full">
                    {uiLocale === 'bn' ? 'রিভিউ সাবমিট করুন' : 'Submit Satisfaction Review'}
                  </Button>
                </form>
              )}
            </div>
          )}

          {/* Human Handoff Trigger Bar */}
          {!isHumanLive && !showHandoffForm && (
            <div className="flex items-center justify-between border-t border-[var(--border-hairline)] bg-[var(--bg-subtle)]/60 px-3.5 py-1.5">
              <span className={`font-mono text-[10px] text-[var(--text-muted)] ${uiLocale === 'bn' ? 'bn-text' : ''}`}>
                {uiLocale === 'bn' ? 'সরাসরি মানুষের সাথে কথা?' : 'Need a human engineer?'}
              </span>
              <button
                type="button"
                onClick={() => setShowHandoffForm(true)}
                className="inline-flex cursor-pointer items-center gap-1 font-mono text-[11px] font-semibold text-[var(--accent)] hover:underline"
              >
                <BrandIcon name="telegram" className="h-3 w-3" />
                {uiLocale === 'bn' ? 'টেলিগ্রাম সাপোর্ট' : 'Telegram Handoff'}
              </button>
            </div>
          )}

          {/* Input Composer + Zero-Trust Client Document Upload */}
          <form
            onSubmit={(e) => {
              e.preventDefault();
              void sendMessage();
            }}
            className="flex items-center gap-1.5 border-t border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2.5"
          >
            <input
              ref={fileInputRef}
              type="file"
              accept=".pdf,.docx,.txt,.md,.png,.jpg,.jpeg,.webp"
              onChange={(e) => void handleDocumentUpload(e)}
              className="hidden"
              aria-label="Upload project requirements document"
            />
            <button
              type="button"
              disabled={uploadingDoc || sending || booting || attachments.length >= attachmentsLimit}
              onClick={() => fileInputRef.current?.click()}
              title={
                attachments.length >= attachmentsLimit
                  ? 'Maximum 5 documents attached'
                  : uiLocale === 'bn'
                    ? 'প্রজেক্ট ডকুমেন্ট আপলোড করুন (PDF, DOCX, TXT, Image)'
                    : 'Attach project document (PDF, DOCX, TXT, Image — max 5MB)'
              }
              aria-label="Attach project document"
              className="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--accent)] disabled:cursor-not-allowed disabled:opacity-45"
            >
              {uploadingDoc ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Paperclip className="h-3.5 w-3.5" />}
            </button>
            <input
              value={input}
              onChange={(e) => setInput(e.target.value)}
              disabled={sending || booting || uploadingDoc}
              placeholder={
                uploadingDoc
                  ? uiLocale === 'bn'
                    ? 'ডকুমেন্ট স্ক্যান ও বিশ্লেষণ হচ্ছে...'
                    : 'Scanning & analyzing document...'
                  : isHumanLive
                    ? 'Reply directly to Shamim on Telegram...'
                    : uiLocale === 'bn'
                      ? 'প্রজেক্ট বা ডকুমেন্ট নিয়ে লিখুন (বাংলা/English)...'
                      : 'Ask what project you need, attach docs, or request estimate...'
              }
              aria-label="Message AI Brain assistant"
              className={`df-input flex-1 py-2 text-xs ${uiLocale === 'bn' ? 'bn-text' : ''}`}
            />
                <Button type="submit" size="sm" variant="primary" loading={sending} aria-label="Send message">
                  <Send className="h-3.5 w-3.5" />
                </Button>
              </form>
            </>
          )}
        </div>
      ) : (
        <button
          type="button"
          onClick={() => setOpen(true)}
          aria-label="Open Autonomous AI Brain & Client Support"
          className="group inline-flex min-h-11 cursor-pointer items-center gap-2.5 rounded-full border border-[var(--border-strong)] bg-[var(--bg-surface)] px-4 py-2 text-xs font-semibold text-[var(--text-primary)] shadow-lg transition-transform hover:-translate-y-0.5 hover:border-[var(--accent)]"
        >
          <span className="flex h-7 w-7 items-center justify-center rounded-full bg-[var(--accent)] text-[var(--accent-fg)]">
            {isHumanLive ? <MessageSquare className="h-3.5 w-3.5" /> : <BrainCircuit className="h-3.5 w-3.5" />}
          </span>
          <span className="pr-0.5">{isHumanLive ? 'Live Human Chat' : 'AI Brain & Support'}</span>
          {assistant?.telegram_ready && (
            <Badge tone="emerald">
              <BrandIcon name="telegram" className="h-3 w-3" /> Live
            </Badge>
          )}
        </button>
      )}
    </div>
  );
}
