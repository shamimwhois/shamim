import { useState } from 'react';
import {
  ArrowRight,
  Bot,
  BrainCircuit,
  CheckCircle2,
  ClipboardCheck,
  CreditCard,
  Headphones,
  Languages,
  MessageSquare,
  Package,
  Send,
  ShieldCheck,
  Sparkles,
} from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { Badge, Button, SectionHeader } from '@/design-system';

interface IntakeStage {
  step: number;
  code: string;
  title: string;
  bnTitle: string;
  aiQuestionEn: string;
  aiQuestionBn: string;
  clientSample: string;
  extractedSlot: string;
  toolUsed: string;
}

const INTAKE_STAGES: IntakeStage[] = [
  {
    step: 1,
    code: 'STEP 01',
    title: 'Project Discovery',
    bnTitle: 'কী প্রজেক্ট লাগবে?',
    aiQuestionEn: 'What type of project do you need — SaaS, E-Commerce, ERP, API, or custom AI platform?',
    aiQuestionBn: 'আপনার কী ধরনের প্রজেক্ট লাগবে? ই-কমার্স, SaaS, ERP নাকি কাস্টম ওয়েব অ্যাপ?',
    clientSample: 'Amar ekta multi-vendor Laravel e-commerce + inventory system lagbe.',
    extractedSlot: '{ "project_type": "e-commerce", "stage": "requirements", "completion": 20 }',
    toolUsed: 'UpdateProjectIntakeTool',
  },
  {
    step: 2,
    code: 'STEP 02',
    title: 'Features & Scope',
    bnTitle: 'রিকোয়ারমেন্ট ও ফিচার',
    aiQuestionEn: 'Which core modules and user roles do you need (Auth, RBAC, Payments, Admin, Reports)?',
    aiQuestionBn: 'প্রজেক্টে কী কী ফিচার ও ইউজার রোল থাকবে (যেমন: পেমেন্ট গেটওয়ে, ড্যাশবোর্ড, রিপোর্ট)?',
    clientSample: 'Vendor dashboard, bKash + SSLCommerz payment, order tracking, and PDF invoice.',
    extractedSlot: '{ "features": ["vendor_portal", "payments", "invoices"], "completion": 45 }',
    toolUsed: 'UpdateProjectIntakeTool',
  },
  {
    step: 3,
    code: 'STEP 03',
    title: 'Platform & Stack',
    bnTitle: 'প্ল্যাটফর্ম ও টেক-স্ট্যাক',
    aiQuestionEn: 'Should this run as Web SPA, Mobile API, or Hybrid with Laravel 13 + React 19?',
    aiQuestionBn: 'এটি কি Web App, Mobile API নাকি Laravel + React ফুল-স্ট্যাক হিসেবে হবে?',
    clientSample: 'Laravel 13 API + React 19 SPA with REST endpoints ready for future mobile app.',
    extractedSlot: '{ "platform": "web_spa_api", "stack": ["Laravel 13", "React 19"], "completion": 65 }',
    toolUsed: 'UpdateProjectIntakeTool',
  },
  {
    step: 4,
    code: 'STEP 04',
    title: 'Budget & Timeline',
    bnTitle: 'বাজেট ও ডেডলাইন',
    aiQuestionEn: 'What target launch window and estimated budget range are you planning for?',
    aiQuestionBn: 'আপনার আনুমানিক বাজেট এবং কত দিনের মধ্যে লঞ্চ করতে চান?',
    clientSample: 'Timeline 6 weeks, budget around $3,500 USD.',
    extractedSlot: '{ "timeline": "6 weeks", "budget": "$3,500 USD", "completion": 85 }',
    toolUsed: 'UpdateProjectIntakeTool',
  },
  {
    step: 5,
    code: 'STEP 05',
    title: 'Blueprint & Auto CRM Brief',
    bnTitle: 'অটো প্রপোজাল ও কনফার্মেশন',
    aiQuestionEn: 'Structured scope blueprint generated & logged directly into Shamim’s tracked project inbox.',
    aiQuestionBn: 'সম্পূর্ণ আর্কিটেকচার ব্লুপ্রিন্ট তৈরি হয়ে সরাসরি Shamim-এর প্রজেক্ট ইনবক্সে সেভ হয়েছে।',
    clientSample: 'Confirmed! Name: Karim, email: karim@company.com — please start review.',
    extractedSlot: '{ "inquiry_created": true, "proposal_ready": true, "completion": 100 }',
    toolUsed: 'GenerateProjectProposalTool',
  },
];

interface SupportChannel {
  id: string;
  label: string;
  bnLabel: string;
  icon: React.ComponentType<{ className?: string }>;
  tool: string;
  guardrail: string;
  sampleAsk: string;
  sampleAnswer: string;
  prompt: string;
}

const SUPPORT_CHANNELS: SupportChannel[] = [
  {
    id: 'orders',
    label: 'Order & License Lookup',
    bnLabel: 'অর্ডার ও লাইসেন্স সাপোর্ট',
    icon: ShieldCheck,
    tool: 'LookupCustomerSupportTool',
    guardrail: 'IDOR-Safe: Requires BOTH Order # AND matching buyer email',
    sampleAsk: 'Can you check my order DF-2026-0042 for buyer@domain.com?',
    sampleAnswer: 'Verified PAID — Commercial license active with direct signed ZIP & PDF invoice access.',
    prompt: 'I need help checking my order status and license download.',
  },
  {
    id: 'payments',
    label: '5 Real Payment Gateways',
    bnLabel: 'পেমেন্ট গেটওয়ে হেল্প',
    icon: CreditCard,
    tool: 'PaymentGatewayCatalog',
    guardrail: 'Live DB-grounded status across Stripe, SSLCommerz, bKash, Nagad & Manual',
    sampleAsk: 'Which payment methods work for BDT or USD checkout right now?',
    sampleAnswer: 'Returns real enabled gateways, currencies, webhook verification flow, and manual review SLA.',
    prompt: 'Which payment gateways are currently active for USD and BDT?',
  },
  {
    id: 'marketplace',
    label: 'Packages & Docs',
    bnLabel: 'প্যাকেজ ও ডকুমেন্টেশন',
    icon: Package,
    tool: 'MarketplaceCatalogTool',
    guardrail: 'Reads live published products, pricing, versions & changelog notes',
    sampleAsk: 'Which Laravel starter kit includes multi-gateway checkout and RBAC?',
    sampleAnswer: 'Matches published storefront packages with exact version, price, license scope, and link.',
    prompt: 'Which marketplace packages are available and what do they include?',
  },
  {
    id: 'telegram',
    label: 'Two-Way Telegram Handoff',
    bnLabel: 'সরাসরি হিউম্যান হ্যান্ডঅফ',
    icon: Send,
    tool: 'TelegramHandoffBridge',
    guardrail: 'Explicit visitor consent — zero unsolicited pings; admin replies sync back live',
    sampleAsk: 'Connect me directly with Shamim for a custom enterprise architecture NDA.',
    sampleAnswer: 'Relays full structured brief to Telegram + Admin Live Inbox; Shamim’s reply appears live in chat.',
    prompt: 'I would like to escalate my project question directly to Shamim.',
  },
];

export function AiBrainArchitectureSection() {
  const { openAiBrain, assistant } = useApp();
  const [activeStageIdx, setActiveStageIdx] = useState(0);
  const [activeChannelId, setActiveChannelId] = useState<string>('orders');

  const stage = INTAKE_STAGES[activeStageIdx] ?? INTAKE_STAGES[0]!;
  const channel = SUPPORT_CHANNELS.find((c) => c.id === activeChannelId) ?? SUPPORT_CHANNELS[0]!;

  return (
    <section id="ai-brain" className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Autonomous Dual-Subject AI Engine"
        title="One AI Brain, Two Dedicated Operational Engines"
        description="Built directly into Laravel 13 with bilingual English & বাংলা understanding — cleanly split into Part 01 (Autonomous Client Project Intake) and Part 02 (24/7 Grounded Customer Support)."
        action={
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone="emerald">
              <Languages className="h-3 w-3" /> EN · বাংলা · Banglish
            </Badge>
            <Badge>
              <Bot className="h-3 w-3 text-[var(--accent)]" />
              {assistant?.ai_provider_name ?? 'Autonomous AI Core'}
            </Badge>
          </div>
        }
      />

      {/* Top Visual Split Mindmap Diagram (Core -> Part 01 & Part 02) */}
      <div className="mb-8 df-card overflow-hidden p-5 sm:p-6">
        <div className="flex flex-col items-center">
          <div className="inline-flex items-center gap-2.5 rounded-full border border-[var(--accent-border)] bg-[var(--accent-soft)] px-4 py-2 text-xs font-semibold text-[var(--accent-ink)]">
            <BrainCircuit className="h-4 w-4 text-[var(--accent)]" />
            <span>SHAMIMSTACK AUTONOMOUS AI BRAIN · INTENT ROUTER &amp; MULTI-LLM CORE</span>
          </div>

          {/* Crisp SVG Mindmap Fork Connecting Core to Both Subjects */}
          <svg
            viewBox="0 0 640 54"
            className="my-1 hidden h-12 w-full max-w-2xl md:block"
            aria-hidden="true"
          >
            <path
              d="M 320 2 L 320 20 C 320 34, 150 22, 150 50"
              fill="none"
              stroke="var(--accent)"
              strokeWidth="2.2"
              strokeLinecap="round"
            />
            <path
              d="M 320 2 L 320 20 C 320 34, 490 22, 490 50"
              fill="none"
              stroke="var(--border-strong)"
              strokeWidth="2.2"
              strokeLinecap="round"
            />
            <circle cx="320" cy="4" r="4" fill="var(--accent)" />
            <circle cx="150" cy="48" r="4.5" fill="var(--accent)" />
            <circle cx="490" cy="48" r="4.5" fill="var(--border-strong)" />
            <text x="150" y="24" textAnchor="middle" fill="var(--accent)" fontSize="9.5" fontFamily="var(--font-mono)" fontWeight="700">
              SUBJECT 01 · PROJECT INTAKE
            </text>
            <text x="490" y="24" textAnchor="middle" fill="var(--text-muted)" fontSize="9.5" fontFamily="var(--font-mono)" fontWeight="700">
              SUBJECT 02 · 24/7 CLIENT SUPPORT
            </text>
          </svg>

          <div className="mt-3 grid w-full gap-6 lg:grid-cols-2">
            {/* ============================================================== */}
            {/* PART 01: AUTONOMOUS CLIENT PROJECT INTAKE ENGINE               */}
            {/* ============================================================== */}
            <div className="flex flex-col justify-between rounded-[var(--radius-card)] border border-[var(--accent-border)] bg-[var(--bg-canvas)] p-5">
              <div>
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span className="inline-flex items-center gap-1.5 rounded-md bg-[var(--accent)] px-2.5 py-1 font-mono text-[11px] font-bold text-[var(--accent-fg)]">
                    <ClipboardCheck className="h-3.5 w-3.5" /> PART 01 · PROJECT INTAKE
                  </span>
                  <span className="bn-text font-mono text-xs font-medium text-[var(--accent)]">
                    অটোমেটিক প্রজেক্ট রিকোয়ারমেন্ট কালেকশন
                  </span>
                </div>

                <h3 className="mt-3 text-lg font-bold tracking-tight text-[var(--text-primary)]">
                  Client Discovery &amp; 5-Step Project Scoping Workflow
                </h3>
                <p className="mt-1 text-xs leading-relaxed text-[var(--text-secondary)]">
                  When a client asks &ldquo;What project do I need?&rdquo; or &ldquo;<span className="bn-text">আমার কী প্রজেক্ট লাগবে?</span>&rdquo;,
                  the brain automatically conducts a structured 5-step discovery interview, extracts every requirement, and generates a live architecture blueprint + CRM inquiry.
                </p>

                {/* Interactive 5-Step Pipeline Stepper */}
                <div className="mt-4 grid grid-cols-5 gap-1.5" role="tablist" aria-label="AI Brain 5-step intake pipeline">
                  {INTAKE_STAGES.map((item, idx) => {
                    const isActive = idx === activeStageIdx;
                    const isCompleted = idx < activeStageIdx;
                    return (
                      <button
                        key={item.code}
                        type="button"
                        role="tab"
                        aria-selected={isActive}
                        onClick={() => setActiveStageIdx(idx)}
                        className={`flex min-h-11 cursor-pointer flex-col items-center justify-center rounded-lg border px-1.5 py-2 text-center transition-colors ${
                          isActive
                            ? 'border-[var(--accent)] bg-[var(--accent)] text-[var(--accent-fg)]'
                            : isCompleted
                              ? 'border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                              : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
                        }`}
                      >
                        <span className="font-mono text-[10px] font-bold">0{item.step}</span>
                        <span className="mt-0.5 hidden truncate text-[10px] font-medium sm:block">
                          {item.title.split(' ')[0]}
                        </span>
                      </button>
                    );
                  })}
                </div>

                {/* Selected Stage Live Visual Inspector */}
                <div className="mt-4 space-y-2.5 rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                      <span className="font-mono text-[10px] font-bold uppercase text-[var(--accent)]">
                        {stage.code} · {stage.title}
                      </span>
                      <p className="bn-text text-xs font-semibold text-[var(--text-primary)]">{stage.bnTitle}</p>
                    </div>
                    <Badge tone="emerald">{stage.toolUsed}</Badge>
                  </div>

                  <div className="space-y-2 text-xs">
                    <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-2.5">
                      <p className="font-mono text-[10px] font-semibold uppercase text-[var(--accent)]">AI Brain Asks</p>
                      <p className="mt-0.5 text-[var(--text-primary)]">{stage.aiQuestionEn}</p>
                      <p className="bn-text mt-1 text-[11px] text-[var(--text-secondary)]">{stage.aiQuestionBn}</p>
                    </div>
                    <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-2.5">
                      <p className="font-mono text-[10px] font-semibold uppercase text-[var(--text-muted)]">Client Replies</p>
                      <p className="mt-0.5 text-[var(--text-secondary)]">&ldquo;{stage.clientSample}&rdquo;</p>
                    </div>
                    <div className="overflow-x-auto rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/70 px-3 py-2 font-mono text-[10.5px] text-[var(--accent-ink)]">
                      {stage.extractedSlot}
                    </div>
                  </div>
                </div>
              </div>

              <div className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-4">
                <Button
                  type="button"
                  size="sm"
                  variant="primary"
                  onClick={() =>
                    openAiBrain({
                      mode: 'discovery',
                      prompt: 'What project do I need? Guide me step by step from idea to requirements.',
                    })
                  }
                >
                  <Sparkles className="h-3.5 w-3.5" /> Start Intake (EN)
                </Button>
                <Button
                  type="button"
                  size="sm"
                  variant="secondary"
                  className="bn-text"
                  onClick={() =>
                    openAiBrain({
                      mode: 'discovery',
                      locale: 'bn',
                      prompt: 'আমার কী প্রজেক্ট লাগবে এবং রিকোয়ারমেন্ট কেমন হবে? ধাপে ধাপে বুঝিয়ে দিন।',
                    })
                  }
                >
                  <MessageSquare className="h-3.5 w-3.5 text-[var(--accent)]" /> বাংলায় শুরু করুন
                </Button>
              </div>
            </div>

            {/* ============================================================== */}
            {/* PART 02: 24/7 AUTONOMOUS CLIENT & CUSTOMER SUPPORT BRAIN       */}
            {/* ============================================================== */}
            <div className="flex flex-col justify-between rounded-[var(--radius-card)] border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-5">
              <div>
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span className="inline-flex items-center gap-1.5 rounded-md border border-[var(--border-strong)] bg-[var(--bg-surface)] px-2.5 py-1 font-mono text-[11px] font-bold text-[var(--text-primary)]">
                    <Headphones className="h-3.5 w-3.5 text-[var(--accent)]" /> PART 02 · 24/7 SUPPORT
                  </span>
                  <span className="bn-text font-mono text-xs font-medium text-[var(--text-muted)]">
                    অটোমেটিক ক্লায়েন্ট ও কাস্টমার সাপোর্ট
                  </span>
                </div>

                <h3 className="mt-3 text-lg font-bold tracking-tight text-[var(--text-primary)]">
                  Grounded Live Support, Payments &amp; Human Escalation
                </h3>
                <p className="mt-1 text-xs leading-relaxed text-[var(--text-secondary)]">
                  Answers client questions 24/7 directly from real database records — verifying orders securely without IDOR exposure, troubleshooting 5 live payment gateways, and handing off to Telegram only with visitor consent.
                </p>

                {/* Interactive 4-Spoke Support Routing Grid */}
                <div className="mt-4 grid grid-cols-2 gap-2" role="tablist" aria-label="AI Brain customer support channels">
                  {SUPPORT_CHANNELS.map((item) => {
                    const Icon = item.icon;
                    const isSelected = item.id === activeChannelId;
                    return (
                      <button
                        key={item.id}
                        type="button"
                        role="tab"
                        aria-selected={isSelected}
                        onClick={() => setActiveChannelId(item.id)}
                        className={`flex min-h-11 cursor-pointer items-start gap-2.5 rounded-lg border p-2.5 text-left transition-colors ${
                          isSelected
                            ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                            : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
                        }`}
                      >
                        <Icon className="mt-0.5 h-4 w-4 shrink-0 text-[var(--accent)]" />
                        <span className="min-w-0">
                          <span className="block truncate text-xs font-semibold text-[var(--text-primary)]">{item.label}</span>
                          <span className="bn-text block truncate text-[10.5px] text-[var(--text-muted)]">{item.bnLabel}</span>
                        </span>
                      </button>
                    );
                  })}
                </div>

                {/* Selected Support Channel Visual Inspector */}
                <div className="mt-4 space-y-2.5 rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-4">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="font-mono text-[10.5px] font-bold uppercase text-[var(--accent)]">
                      {channel.tool}
                    </span>
                    <span className="inline-flex items-center gap-1 font-mono text-[10px] text-[var(--text-muted)]">
                      <CheckCircle2 className="h-3 w-3 text-[var(--accent)]" /> Grounded DB Read
                    </span>
                  </div>

                  <p className="rounded-md border border-[var(--accent-border)] bg-[var(--accent-soft)]/60 px-2.5 py-1.5 font-mono text-[10.5px] text-[var(--accent-ink)]">
                    Guardrail: {channel.guardrail}
                  </p>

                  <div className="space-y-2 text-xs">
                    <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-2.5">
                      <p className="font-mono text-[10px] uppercase text-[var(--text-muted)]">Customer Query</p>
                      <p className="mt-0.5 text-[var(--text-secondary)]">&ldquo;{channel.sampleAsk}&rdquo;</p>
                    </div>
                    <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-2.5">
                      <p className="font-mono text-[10px] uppercase text-[var(--accent)]">Autonomous Resolution</p>
                      <p className="mt-0.5 text-[var(--text-primary)]">{channel.sampleAnswer}</p>
                    </div>
                  </div>
                </div>
              </div>

              <div className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-4">
                <Button
                  type="button"
                  size="sm"
                  variant="secondary"
                  onClick={() =>
                    openAiBrain({
                      mode: 'support',
                      prompt: channel.prompt,
                    })
                  }
                >
                  <Headphones className="h-3.5 w-3.5 text-[var(--accent)]" /> Test {channel.label.split(' ')[0]} Support
                  <ArrowRight className="h-3.5 w-3.5" />
                </Button>
                <span className="font-mono text-[10.5px] text-[var(--text-muted)]">
                  24/7 Live · Zero Mock
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
}
