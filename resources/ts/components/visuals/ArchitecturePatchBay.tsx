import React, { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import {
  ArrowUpRight,
  BrainCircuit,
  Keyboard,
  Minus,
  Plus,
  Radio,
  RotateCcw,
  Sparkles,
  Workflow,
  X,
} from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { BrandIcon, resolveTechBrandKey } from '@/components/icon/Icons';
import { LivePulseDot } from '@/components/visuals/MotionPrimitives';
import { Badge, Button, SectionHeader } from '@/design-system';
import type { PortfolioPayload } from '@/types/api';

interface CapabilityNode {
  id: string;
  code: string;
  port: string;
  title: string;
  subtitle: string;
  color: string;
}

type MonitorPreviewTab = 'settings' | 'checkout' | 'dashboard' | 'ai';

interface SystemNode {
  id: string;
  shortName: string;
  badge: string;
  name: string;
  tagline: string;
  metric: string;
  capabilities: string[];
  color: string;
  stack: string[];
  scale: string;
  repoUrl?: string | null;
  liveUrl?: string | null;
  architectureSummary: string;
  defaultPrompt: string;
  defaultTab: MonitorPreviewTab;
  specLines: string[];
  parseMs: string;
}

interface PatchLink {
  id: string;
  capId: string;
  sysId: string;
}

interface CablePath {
  id: string;
  kind: 'src' | 'cap-sys' | 'monitor';
  d: string;
  color: string;
  active: boolean;
  pulled?: boolean;
  patchId?: string;
}

interface DragWire {
  sourceKind: 'cap' | 'sys';
  sourceId: string;
  color: string;
  startX: number;
  startY: number;
  currX: number;
  currY: number;
}

const CAPABILITIES: CapabilityNode[] = [
  {
    id: 'cap-laravel',
    code: 'CAP 01',
    port: 'API',
    title: 'Laravel & APIs',
    subtitle: 'Modular PHP 8.5 domains & Sanctum',
    color: '#f59e0b',
  },
  {
    id: 'cap-sql',
    code: 'CAP 02',
    port: 'SQL',
    title: 'SQL & Indexing',
    subtitle: 'Composite indexes & zero N+1 queries',
    color: '#10b981',
  },
  {
    id: 'cap-security',
    code: 'CAP 03',
    port: 'SEC',
    title: 'Payments & Security',
    subtitle: 'Idempotent ledgers & RSA/HMAC verify',
    color: '#ef4444',
  },
  {
    id: 'cap-ai',
    code: 'CAP 04',
    port: 'AI',
    title: 'AI Brain & MCP',
    subtitle: 'Self-learning intake, docs & multi-LLM',
    color: '#8b5cf6',
  },
  {
    id: 'cap-frontend',
    code: 'CAP 05',
    port: 'UI',
    title: 'React 19 & Motion',
    subtitle: 'Typed SPAs, semantic tokens & Pest CI',
    color: '#ec4899',
  },
];

function buildSystemNodes(projects: PortfolioPayload['projects']): SystemNode[] {
  const findByKeyword = (kw: string) =>
    projects.find((p) => `${p.name} ${p.outcome} ${p.stack.join(' ')}`.toLowerCase().includes(kw));

  const devfolio = findByKeyword('devfolio') ?? projects[0];
  const storix = findByKeyword('storix') ?? projects[1];
  const wwwpay = findByKeyword('wwwpay') ?? findByKeyword('pay') ?? projects[2];
  const breach = findByKeyword('breach') ?? findByKeyword('security') ?? projects[3];
  const llm = findByKeyword('llm') ?? findByKeyword('ai') ?? projects[4];
  const auth = findByKeyword('auth') ?? projects[5];

  return [
    {
      id: 'sys-devfolio',
      shortName: 'devfolio',
      badge: 'PROD · 2025-NOW',
      name: devfolio?.name ?? 'DevFolio v3 & AI Brain',
      tagline: 'Portfolio, digital storefront & self-learning AI concierge',
      metric: devfolio?.metric ?? '180+ Pest Tests',
      capabilities: ['cap-laravel', 'cap-ai', 'cap-frontend'],
      color: '#10b981',
      stack: devfolio?.stack?.slice(0, 5) ?? ['Laravel 13', 'PHP 8.5', 'React 19', 'TypeScript', 'MCP'],
      scale: devfolio?.scale ?? 'Full-Stack Production Platform',
      repoUrl: devfolio?.repo_url ?? 'https://github.com/shamimstack/shamim-devfolio',
      liveUrl: devfolio?.live_url ?? null,
      architectureSummary:
        devfolio?.outcome ??
        'Unified Laravel 13 API + React 19 SPA with 5 real payment gateways, self-learning bilingual AI concierge, and private document analysis.',
      defaultPrompt: 'Self-learning AI concierge with doc upload, dynamic USD/BDT pricing, and Telegram handoff',
      defaultTab: 'ai',
      specLines: [
        'Frame "AI Brain" · laravel-13',
        '  ├─ Guard · OWASP ASI06 + finfo',
        '  ├─ Pricing · USD + BDT live engine',
        '  ├─ Storage · private local ULID',
        '  └─ Handoff · 2-way Telegram Bot',
      ],
      parseMs: '0.38 ms',
    },
    {
      id: 'sys-storix',
      shortName: 'storix',
      badge: 'OSS · HIGH-SCALE',
      name: storix?.name ?? 'Storix Commerce Engine',
      tagline: 'Multi-tenant ERP, row locks & sub-200ms SQL catalog',
      metric: storix?.metric ?? '840ms → 190ms p95',
      capabilities: ['cap-laravel', 'cap-sql'],
      color: '#f59e0b',
      stack: storix?.stack?.slice(0, 5) ?? ['Laravel', 'MySQL 8', 'Redis', 'Horizon', 'Docker'],
      scale: storix?.scale ?? '60M+ req/month architecture',
      repoUrl: storix?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: storix?.live_url ?? null,
      architectureSummary:
        storix?.outcome ??
        'High-concurrency commerce and inventory platform backed by covering composite indexes, lockForUpdate() stock transitions, and async Redis queues.',
      defaultPrompt: 'Multi-tenant ERP dashboard with zero-N+1 queries, Redis locks, and p95 latency telemetry',
      defaultTab: 'dashboard',
      specLines: [
        'Frame "Storix ERP" · mysql-8',
        '  ├─ Index · (tenant_id, status, id)',
        '  ├─ Lock  · SELECT ... FOR UPDATE',
        '  ├─ Queue · Horizon tagged workers',
        '  └─ Cache · SWR tagged invalidation',
      ],
      parseMs: '0.42 ms',
    },
    {
      id: 'sys-wwwpay',
      shortName: 'wwwpay',
      badge: 'PKG · FINTECH',
      name: wwwpay?.name ?? 'WwwPay Multi-Gateway',
      tagline: 'Zero-mock Stripe, SSLCommerz, bKash & Nagad hub',
      metric: wwwpay?.metric ?? '5 Real Gateways',
      capabilities: ['cap-security', 'cap-laravel'],
      color: '#ef4444',
      stack: wwwpay?.stack?.slice(0, 5) ?? ['PHP 8.5', 'Stripe', 'bKash', 'Nagad', 'SSLCommerz'],
      scale: wwwpay?.scale ?? 'Zero-Simulation Payment Core',
      repoUrl: wwwpay?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: wwwpay?.live_url ?? null,
      architectureSummary:
        wwwpay?.outcome ??
        'Cryptographically verified payment orchestration with HMAC-SHA256 / RSA-2048 webhook signatures, idempotent replay guards, and encrypted gateway vaults.',
      defaultPrompt: 'Idempotent multi-gateway checkout with Stripe, bKash, Nagad, and RSA-2048 webhook verification',
      defaultTab: 'checkout',
      specLines: [
        'Frame "Checkout" · fintech-core',
        '  ├─ Vault  · AES-256-CBC encrypted',
        '  ├─ Verify · hash_equals + RSA-2048',
        '  ├─ Ledger · idempotent webhook key',
        '  └─ Audit  · immutable PaymentEvent',
      ],
      parseMs: '0.31 ms',
    },
    {
      id: 'sys-breach',
      shortName: 'breach',
      badge: 'SEC · ZERO-TRUST',
      name: breach?.name ?? 'BreachPHP Security',
      tagline: 'Anti-polyglot uploads, SSRF guard, CSP & IDOR audit',
      metric: breach?.metric ?? '19 Guardrails',
      capabilities: ['cap-security', 'cap-sql'],
      color: '#f43f5e',
      stack: breach?.stack?.slice(0, 5) ?? ['PHP 8.5', 'CSP', 'Argon2id', 'SSRF Guard', 'Pest'],
      scale: breach?.scale ?? 'Application Security Suite',
      repoUrl: breach?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: breach?.live_url ?? null,
      architectureSummary:
        breach?.outcome ??
        'Automated application security posture covering magic-byte upload inspection, Zip-Slip/XXE/PDF-JS blocking, DNS-rebinding SSRF blocking, and strict RBAC.',
      defaultPrompt: 'Zero-trust settings screen with RBAC toggles, SSRF IP guard, and strict CSP headers',
      defaultTab: 'settings',
      specLines: [
        'Frame "Zero-Trust" · security-v3',
        '  ├─ Upload · finfo + ZipSlip + XXE',
        '  ├─ SSRF   · DNS A/AAAA + IPv6 map',
        '  ├─ Auth   · Argon2id + Sanctum SPA',
        '  └─ Policy · scoped binding RBAC',
      ],
      parseMs: '0.29 ms',
    },
    {
      id: 'sys-llm',
      shortName: 'llm-mcp',
      badge: 'AI · SDK / MCP',
      name: llm?.name ?? 'Laravel Local LLM & MCP',
      tagline: 'Multi-provider AI routing with River AI, Gemini & Ollama',
      metric: llm?.metric ?? '6+ LLM Drivers',
      capabilities: ['cap-ai', 'cap-laravel'],
      color: '#8b5cf6',
      stack: llm?.stack?.slice(0, 5) ?? ['Laravel AI SDK', 'River AI', 'Gemini', 'OpenAI', 'MCP JSON-RPC'],
      scale: llm?.scale ?? 'Autonomous AI Orchestration',
      repoUrl: llm?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: llm?.live_url ?? null,
      architectureSummary:
        llm?.outcome ??
        'Database-configured LLM provider registry with AES-256 encrypted keys, MCP tool exposure, self-learning memory distillation, and zero-key fallback.',
      defaultPrompt: 'Multi-LLM routing with River AI DeepSeek-V4.1, MCP JSON-RPC tools, and self-training cron',
      defaultTab: 'ai',
      specLines: [
        'Frame "LLM Router" · mcp-2.0',
        '  ├─ Registry · River AI / Gemini / Ollama',
        '  ├─ Memory   · Approved-only RAG',
        '  ├─ Safety   · Injection risk score',
        '  └─ Schedule · ai:self-train daily',
      ],
      parseMs: '0.44 ms',
    },
    {
      id: 'sys-auth',
      shortName: 'ui-studio',
      badge: 'UI · DESIGN SYS',
      name: auth?.name ?? 'ShamimStack UI Studio',
      tagline: 'Dual-axis theme studio, typed React 19 & accessible RBAC',
      metric: auth?.metric ?? 'WCAG AA · 0-FOUC',
      capabilities: ['cap-frontend', 'cap-security'],
      color: '#ec4899',
      stack: auth?.stack?.slice(0, 5) ?? ['React 19', 'Tailwind v4', 'TypeScript', 'Sanctum', 'Vite 8'],
      scale: auth?.scale ?? 'Enterprise Workspace UI',
      repoUrl: auth?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: auth?.live_url ?? null,
      architectureSummary:
        auth?.outcome ??
        'Capability-driven workspace shell with 6 semantic theme presets, 4 website builder layouts, command palette (Ctrl+K), and zero-flash dark/light switching.',
      defaultPrompt: 'A settings screen with zero-FOUC theme tokens, three RBAC toggles, and a save action',
      defaultTab: 'settings',
      specLines: [
        'Frame "Settings" · react-19',
        '  ├─ Tokens · 6 dual-axis presets',
        '  ├─ Toggle ×3 · live RBAC state',
        '  ├─ Motion · spring + reduced-motion',
        '  └─ Contrast · WCAG AA verified',
      ],
      parseMs: '0.40 ms',
    },
  ];
}

function InteractiveDeviceFrame({
  tab,
  accentColor,
  toggles,
  onToggle,
  savedPulse,
  onSaveClick,
}: {
  tab: MonitorPreviewTab;
  accentColor: string;
  toggles: [boolean, boolean, boolean];
  onToggle: (idx: 0 | 1 | 2) => void;
  savedPulse: boolean;
  onSaveClick: () => void;
}) {
  if (tab === 'settings') {
    const labels = ['Zero-Trust SSRF Guard', 'Auto Self-Learning', 'Strict CSP + HSTS'];
    return (
      <div className="mx-auto flex h-full w-full max-w-[168px] flex-col justify-between rounded-xl border border-[var(--border-strong)] bg-[var(--bg-surface)] p-3 shadow-md">
        <div className="space-y-2">
          <div className="flex items-center justify-between border-b border-[var(--border-hairline)] pb-1.5">
            <span className="font-mono text-[9.5px] font-bold text-[var(--text-primary)]">Settings</span>
            <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: accentColor }} />
          </div>
          <div className="flex items-center gap-2 rounded-md bg-[var(--bg-subtle)] p-1.5">
            <span
              className="flex h-6 w-6 shrink-0 items-center justify-center rounded-full font-mono text-[9px] font-bold text-white"
              style={{ backgroundColor: accentColor }}
            >
              SH
            </span>
            <div className="min-w-0">
              <p className="truncate text-[9px] font-bold text-[var(--text-primary)]">Shamim Arch</p>
              <p className="truncate font-mono text-[7.5px] text-[var(--text-muted)]">principal@devfolio</p>
            </div>
          </div>
          <div className="space-y-1.5 pt-0.5">
            {labels.map((lbl, i) => {
              const idx = i as 0 | 1 | 2;
              const on = toggles[idx];
              return (
                <button
                  key={lbl}
                  type="button"
                  onClick={() => onToggle(idx)}
                  aria-pressed={on}
                  className="flex w-full cursor-pointer items-center justify-between gap-1.5 rounded px-1 py-0.5 text-left hover:bg-[var(--bg-subtle)]"
                >
                  <span className="truncate text-[8.5px] font-medium text-[var(--text-secondary)]">{lbl}</span>
                  <span
                    className="relative inline-flex h-3.5 w-6 shrink-0 items-center rounded-full transition-colors"
                    style={{ backgroundColor: on ? accentColor : 'var(--border-strong)' }}
                  >
                    <span
                      className={`inline-block h-2.5 w-2.5 rounded-full bg-white shadow transition-transform ${
                        on ? 'translate-x-3' : 'translate-x-0.5'
                      }`}
                    />
                  </span>
                </button>
              );
            })}
          </div>
        </div>
        <button
          type="button"
          onClick={onSaveClick}
          className="mt-2.5 w-full cursor-pointer rounded-md py-1.5 font-mono text-[9px] font-bold text-white transition-opacity hover:opacity-90"
          style={{ backgroundColor: accentColor }}
        >
          {savedPulse ? 'SAVED ✓' : 'SAVE CONFIG'}
        </button>
      </div>
    );
  }

  if (tab === 'checkout') {
    return (
      <div className="mx-auto flex h-full w-full max-w-[168px] flex-col justify-between rounded-xl border border-[var(--border-strong)] bg-[var(--bg-surface)] p-3 shadow-md">
        <div className="space-y-2">
          <div className="flex items-center justify-between border-b border-[var(--border-hairline)] pb-1.5">
            <span className="font-mono text-[9.5px] font-bold text-[var(--text-primary)]">Checkout</span>
            <span className="font-mono text-[8px] font-semibold" style={{ color: accentColor }}>
              TLS 1.3
            </span>
          </div>
          <div className="rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-2">
            <p className="font-mono text-[7.5px] uppercase text-[var(--text-muted)]">Order Total</p>
            <p className="font-mono text-sm font-bold tabular-nums text-[var(--text-primary)]">$2,800.00</p>
            <p className="font-mono text-[7.5px] tabular-nums text-[var(--text-muted)]">≈ ৳336,000 BDT</p>
          </div>
          <div className="space-y-1">
            {['Stripe (HMAC)', 'bKash (OAuth2)', 'Nagad (RSA-2048)'].map((gw, i) => (
              <div
                key={gw}
                className="flex items-center justify-between rounded border border-[var(--border-hairline)] px-2 py-1 font-mono text-[8px]"
              >
                <span className="text-[var(--text-primary)]">{gw}</span>
                <span
                  className="h-1.5 w-1.5 rounded-full"
                  style={{ backgroundColor: i === 0 ? accentColor : '#10b981' }}
                />
              </div>
            ))}
          </div>
        </div>
        <button
          type="button"
          onClick={onSaveClick}
          className="mt-2 w-full cursor-pointer rounded-md py-1.5 font-mono text-[9px] font-bold text-white"
          style={{ backgroundColor: accentColor }}
        >
          {savedPulse ? 'VERIFIED ✓' : 'VERIFY & PAY'}
        </button>
      </div>
    );
  }

  if (tab === 'dashboard') {
    const bars = [42, 68, 55, 86, 74, 94, 88];
    return (
      <div className="mx-auto flex h-full w-full max-w-[168px] flex-col justify-between rounded-xl border border-[var(--border-strong)] bg-[var(--bg-surface)] p-3 shadow-md">
        <div className="space-y-2">
          <div className="flex items-center justify-between border-b border-[var(--border-hairline)] pb-1.5">
            <span className="font-mono text-[9.5px] font-bold text-[var(--text-primary)]">Telemetry</span>
            <span className="font-mono text-[8px] font-semibold text-emerald-500">99.98%</span>
          </div>
          <div className="grid grid-cols-2 gap-1.5">
            <div className="rounded bg-[var(--bg-subtle)] p-1.5">
              <p className="font-mono text-[7px] text-[var(--text-muted)]">P95 SQL</p>
              <p className="font-mono text-[11px] font-bold tabular-nums text-[var(--text-primary)]">190ms</p>
            </div>
            <div className="rounded bg-[var(--bg-subtle)] p-1.5">
              <p className="font-mono text-[7px] text-[var(--text-muted)]">N+1 COUNT</p>
              <p className="font-mono text-[11px] font-bold tabular-nums text-emerald-500">0</p>
            </div>
          </div>
          <svg viewBox="0 0 120 44" className="h-12 w-full" aria-hidden="true">
            {bars.map((h, i) => (
              <rect
                key={i}
                x={4 + i * 16}
                y={44 - Math.round((h / 100) * 38)}
                width="10"
                height={Math.round((h / 100) * 38)}
                rx="2"
                fill={accentColor}
                fillOpacity={0.35 + i * 0.1}
              />
            ))}
          </svg>
        </div>
        <div className="flex items-center justify-between border-t border-[var(--border-hairline)] pt-1.5 font-mono text-[8px] text-[var(--text-muted)]">
          <span>LOCKED TX</span>
          <span style={{ color: accentColor }}>LIVE</span>
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto flex h-full w-full max-w-[168px] flex-col justify-between rounded-xl border border-[var(--border-strong)] bg-[var(--bg-surface)] p-3 shadow-md">
      <div className="space-y-2">
        <div className="flex items-center justify-between border-b border-[var(--border-hairline)] pb-1.5">
          <span className="font-mono text-[9.5px] font-bold text-[var(--text-primary)]">AI Brain</span>
          <span className="font-mono text-[8px] font-semibold" style={{ color: accentColor }}>
            RIVER AI
          </span>
        </div>
        <div className="rounded-md bg-[var(--bg-subtle)] p-1.5 text-[8px] leading-snug text-[var(--text-secondary)]">
          “Uploaded spec.pdf — parsed 4 modules. Want multi-vendor payout?”
        </div>
        <div
          className="rounded-md border px-2 py-1.5 font-mono text-[8px]"
          style={{ borderColor: accentColor, backgroundColor: 'var(--bg-subtle)' }}
        >
          <p className="text-[7px] uppercase text-[var(--text-muted)]">Live Estimate</p>
          <p className="font-bold tabular-nums text-[var(--text-primary)]">$2,400 – $3,600</p>
          <p className="tabular-nums text-[var(--text-muted)]">৳288k – ৳432k · 4-6w</p>
        </div>
      </div>
      <div className="flex items-center justify-between border-t border-[var(--border-hairline)] pt-1.5 font-mono text-[8px] text-[var(--text-muted)]">
        <span>ASI06 SAFE</span>
        <span className="text-emerald-500">LEARNED</span>
      </div>
    </div>
  );
}

export function ArchitecturePatchBay({
  author,
  stats,
  projects,
}: {
  author: PortfolioPayload['author'];
  stats: PortfolioPayload['stats'];
  projects: PortfolioPayload['projects'];
}) {
  const { openAiBrain } = useApp();
  const systems = useMemo(() => buildSystemNodes(projects), [projects]);

  const initialLinks = useMemo<PatchLink[]>(() => {
    const list: PatchLink[] = [];
    for (const sys of systems) {
      for (const capId of sys.capabilities) {
        list.push({ id: `${capId}::${sys.id}`, capId, sysId: sys.id });
      }
    }
    return list;
  }, [systems]);

  const [selectedSystemId, setSelectedSystemId] = useState<string>(systems[0]?.id ?? 'sys-devfolio');
  const [selectedCapId, setSelectedCapId] = useState<string | null>(null);
  const [patchLinks, setPatchLinks] = useState<PatchLink[]>(initialLinks);
  const [pulledIds, setPulledIds] = useState<string[]>([]);
  const [dragWire, setDragWire] = useState<DragWire | null>(null);
  const [zoom, setZoom] = useState<number>(1);
  const [showKeyHelp, setShowKeyHelp] = useState<boolean>(false);

  // OUT MONITOR interactive state
  const [monitorTab, setMonitorTab] = useState<MonitorPreviewTab>(systems[0]?.defaultTab ?? 'ai');
  const [promptDraft, setPromptDraft] = useState<string>(systems[0]?.defaultPrompt ?? '');
  const [toggles, setToggles] = useState<[boolean, boolean, boolean]>([true, true, false]);
  const [savedPulse, setSavedPulse] = useState(false);

  const [cables, setCables] = useState<CablePath[]>([]);
  const [svgSize, setSvgSize] = useState({ width: 0, height: 0 });
  const stageRef = useRef<HTMLDivElement | null>(null);
  const innerRef = useRef<HTMLDivElement | null>(null);

  const activeSystem = useMemo(
    () => systems.find((s) => s.id === selectedSystemId) ?? systems[0],
    [systems, selectedSystemId],
  );

  // Sync default monitor prompt & tab when system changes
  useEffect(() => {
    if (!activeSystem) return;
    setPromptDraft(activeSystem.defaultPrompt);
    setMonitorTab(activeSystem.defaultTab);
  }, [activeSystem]);

  const activeLinks = useMemo(
    () => patchLinks.filter((l) => !pulledIds.includes(l.id)),
    [patchLinks, pulledIds],
  );

  const activeCapIds = useMemo(() => {
    if (selectedCapId) return new Set([selectedCapId]);
    if (!activeSystem) return new Set<string>();
    return new Set(activeLinks.filter((l) => l.sysId === activeSystem.id).map((l) => l.capId));
  }, [selectedCapId, activeSystem, activeLinks]);

  const capFeedCounts = useMemo(() => {
    const counts: Record<string, number> = {};
    for (const cap of CAPABILITIES) {
      counts[cap.id] = activeLinks.filter((l) => l.capId === cap.id).length;
    }
    return counts;
  }, [activeLinks]);

  const computeCables = useCallback(() => {
    const container = innerRef.current;
    if (!container) return;

    const rect = container.getBoundingClientRect();
    if (rect.width < 100 || rect.height < 100) return;

    const scaleX = rect.width / Math.max(1, container.offsetWidth);
    const scaleY = rect.height / Math.max(1, container.offsetHeight);

    setSvgSize({ width: container.offsetWidth, height: container.offsetHeight });

    const portPos = (id: string): { x: number; y: number } | null => {
      const el = container.querySelector<HTMLElement>(`[data-port-id="${id}"]`);
      if (!el) return null;
      const r = el.getBoundingClientRect();
      return {
        x: (r.left - rect.left + r.width / 2) / Math.max(0.01, scaleX),
        y: (r.top - rect.top + r.height / 2) / Math.max(0.01, scaleY),
      };
    };

    const bezier = (a: { x: number; y: number }, b: { x: number; y: number }): string => {
      const dx = Math.max(30, Math.abs(b.x - a.x) * 0.54);
      return `M ${a.x.toFixed(1)} ${a.y.toFixed(1)} C ${(a.x + dx).toFixed(1)} ${a.y.toFixed(1)}, ${(b.x - dx).toFixed(1)} ${b.y.toFixed(1)}, ${b.x.toFixed(1)} ${b.y.toFixed(1)}`;
    };

    const nextCables: CablePath[] = [];

    // 1. Source Identity ports -> Capability input jacks
    for (const cap of CAPABILITIES) {
      const src = portPos(`src-${cap.id}`);
      const dst = portPos(`cap-in-${cap.id}`);
      if (src && dst) {
        nextCables.push({
          id: `cable-src-${cap.id}`,
          kind: 'src',
          d: bezier(src, dst),
          color: cap.color,
          active: activeCapIds.has(cap.id),
        });
      }
    }

    // 2. Capability output jacks -> Shipped System input jacks (interactive!)
    for (const link of patchLinks) {
      const capOut = portPos(`cap-out-${link.capId}`);
      const sysIn = portPos(`sys-in-${link.sysId}`);
      const cap = CAPABILITIES.find((c) => c.id === link.capId);
      if (capOut && sysIn && cap) {
        const isPulled = pulledIds.includes(link.id);
        const isLit = !isPulled && (selectedCapId ? link.capId === selectedCapId : link.sysId === activeSystem?.id);
        nextCables.push({
          id: `cable-${link.id}`,
          kind: 'cap-sys',
          patchId: link.id,
          d: bezier(capOut, sysIn),
          color: cap.color,
          active: isLit,
          pulled: isPulled,
        });
      }
    }

    // 3. Active Shipped System output jack -> OUT Monitor input jack
    if (activeSystem) {
      const sysOut = portPos(`sys-out-${activeSystem.id}`);
      const monIn = portPos('monitor-in');
      if (sysOut && monIn) {
        nextCables.push({
          id: `cable-monitor-${activeSystem.id}`,
          kind: 'monitor',
          d: bezier(sysOut, monIn),
          color: activeSystem.color,
          active: true,
        });
      }
    }

    setCables(nextCables);
  }, [activeCapIds, activeSystem, patchLinks, pulledIds, selectedCapId]);

  useLayoutEffect(() => {
    computeCables();
  }, [computeCables, zoom]);

  useEffect(() => {
    const el = innerRef.current;
    if (!el) return;
    const ro = new ResizeObserver(() => computeCables());
    ro.observe(el);
    window.addEventListener('resize', computeCables);
    return () => {
      ro.disconnect();
      window.removeEventListener('resize', computeCables);
    };
  }, [computeCables]);

  const handleResetPatch = useCallback(() => {
    setPatchLinks(initialLinks);
    setPulledIds([]);
    setSelectedCapId(null);
    setZoom(1);
  }, [initialLinks]);

  // Keyboard shortcuts (`1-6`, `R`, `+/-`, `0`, `?`, `Esc`)
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      const tag = (e.target as HTMLElement | null)?.tagName;
      if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;

      if (e.key === '?') {
        e.preventDefault();
        setShowKeyHelp((v) => !v);
      } else if (e.key === 'Escape') {
        setShowKeyHelp(false);
        setDragWire(null);
      } else if (e.key.toLowerCase() === 'r') {
        handleResetPatch();
      } else if (e.key === '+' || e.key === '=') {
        setZoom((z) => Math.min(1.2, Number((z + 0.1).toFixed(2))));
      } else if (e.key === '-') {
        setZoom((z) => Math.max(0.8, Number((z - 0.1).toFixed(2))));
      } else if (e.key === '0') {
        setZoom(1);
      } else if (/^[1-6]$/.test(e.key)) {
        const idx = Number(e.key) - 1;
        if (systems[idx]) {
          setSelectedCapId(null);
          setSelectedSystemId(systems[idx].id);
        }
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [handleResetPatch, systems]);

  // Ctrl / Cmd + Wheel zoom on stage
  const handleStageWheel = (e: React.WheelEvent<HTMLDivElement>) => {
    if (!e.ctrlKey && !e.metaKey) return;
    e.preventDefault();
    const delta = e.deltaY < 0 ? 0.06 : -0.06;
    setZoom((z) => Math.min(1.2, Math.max(0.8, Number((z + delta).toFixed(2)))));
  };

  // Drag-a-jack pointer tracking
  const startJackDrag = (
    e: React.MouseEvent<HTMLElement>,
    sourceKind: 'cap' | 'sys',
    sourceId: string,
    color: string,
  ) => {
    e.stopPropagation();
    e.preventDefault();
    const container = innerRef.current;
    if (!container) return;
    const rect = container.getBoundingClientRect();
    const scaleX = rect.width / Math.max(1, container.offsetWidth);
    const scaleY = rect.height / Math.max(1, container.offsetHeight);
    const x = (e.clientX - rect.left) / Math.max(0.01, scaleX);
    const y = (e.clientY - rect.top) / Math.max(0.01, scaleY);
    setDragWire({ sourceKind, sourceId, color, startX: x, startY: y, currX: x, currY: y });
  };

  useEffect(() => {
    if (!dragWire) return;

    const onMove = (e: MouseEvent) => {
      const container = innerRef.current;
      if (!container) return;
      const rect = container.getBoundingClientRect();
      const scaleX = rect.width / Math.max(1, container.offsetWidth);
      const scaleY = rect.height / Math.max(1, container.offsetHeight);
      setDragWire((prev) =>
        prev
          ? {
              ...prev,
              currX: (e.clientX - rect.left) / Math.max(0.01, scaleX),
              currY: (e.clientY - rect.top) / Math.max(0.01, scaleY),
            }
          : null,
      );
    };

    const onUp = (e: MouseEvent) => {
      const targetEl = document.elementFromPoint(e.clientX, e.clientY) as HTMLElement | null;
      const dropNode = targetEl?.closest<HTMLElement>('[data-drop-sys],[data-drop-monitor]');
      if (dropNode) {
        const dropSys = dropNode.getAttribute('data-drop-sys');
        const dropMon = dropNode.getAttribute('data-drop-monitor');

        if (dragWire.sourceKind === 'cap' && dropSys) {
          const id = `${dragWire.sourceId}::${dropSys}`;
          setPatchLinks((prev) =>
            prev.some((l) => l.id === id) ? prev : [...prev, { id, capId: dragWire.sourceId, sysId: dropSys }],
          );
          setPulledIds((prev) => prev.filter((p) => p !== id));
          setSelectedCapId(null);
          setSelectedSystemId(dropSys);
        } else if (dragWire.sourceKind === 'sys' && dropMon === 'true') {
          setSelectedCapId(null);
          setSelectedSystemId(dragWire.sourceId);
        }
      }
      setDragWire(null);
    };

    window.addEventListener('mousemove', onMove);
    window.addEventListener('mouseup', onUp);
    return () => {
      window.removeEventListener('mousemove', onMove);
      window.removeEventListener('mouseup', onUp);
    };
  }, [dragWire]);

  const handleToggleCablePull = (patchId: string) => {
    setPulledIds((prev) => (prev.includes(patchId) ? prev.filter((x) => x !== patchId) : [...prev, patchId]));
  };

  const handleCapabilityClick = (capId: string) => {
    if (selectedCapId === capId) {
      setSelectedCapId(null);
      return;
    }
    setSelectedCapId(capId);
    const matchingLink = activeLinks.find((l) => l.capId === capId);
    if (matchingLink) {
      setSelectedSystemId(matchingLink.sysId);
    }
  };

  const handleSystemClick = (sysId: string) => {
    setSelectedCapId(null);
    setSelectedSystemId(sysId);
  };

  const handleFrameIt = (e: React.FormEvent) => {
    e.preventDefault();
    const lower = promptDraft.toLowerCase();
    if (/(checkout|payment|stripe|bkash|nagad|pay|order)/.test(lower)) {
      setMonitorTab('checkout');
    } else if (/(dashboard|metric|sql|analytics|telemetry|erp)/.test(lower)) {
      setMonitorTab('dashboard');
    } else if (/(ai|brain|chat|llm|concierge|price|doc)/.test(lower)) {
      setMonitorTab('ai');
    } else {
      setMonitorTab('settings');
    }
    setSavedPulse(true);
    window.setTimeout(() => setSavedPulse(false), 1200);
  };

  const handleToggleSwitch = (idx: 0 | 1 | 2) => {
    setToggles((prev) => {
      const next: [boolean, boolean, boolean] = [...prev];
      next[idx] = !next[idx];
      return next;
    });
  };

  if (!activeSystem) return null;

  const activeCapabilityTitles = activeLinks
    .filter((l) => l.sysId === activeSystem.id)
    .map((l) => CAPABILITIES.find((c) => c.id === l.capId)?.title)
    .filter(Boolean)
    .join(' + ');

  const enabledToggleCount = toggles.filter(Boolean).length;
  const isModifiedPatch = pulledIds.length > 0 || patchLinks.length !== initialLinks.length || zoom !== 1;

  return (
    <section id="patch-bay" className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Interactive Signal Patch-Bay & Live Monitor"
        icon={<Workflow className="h-3.5 w-3.5" />}
        title="Trace Every Capability to Shipped Production Systems"
        description="Drag any output jack to patch new wires, click any cable to pull or reconnect it, or inspect live interactive screens and architecture specs in the right-hand monitor."
        action={
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone="emerald">
              <Radio className="h-3 w-3" /> Interactive Patch-Bay
            </Badge>
            {isModifiedPatch && (
              <Button type="button" size="sm" variant="secondary" onClick={handleResetPatch}>
                <RotateCcw className="h-3.5 w-3.5" /> Reset Patch
              </Button>
            )}
            <Button
              type="button"
              size="sm"
              variant="secondary"
              onClick={() =>
                openAiBrain({
                  mode: 'discovery',
                  prompt: `I want to build a system similar to ${activeSystem.name}: ${promptDraft}`,
                })
              }
            >
              <BrainCircuit className="h-3.5 w-3.5 text-[var(--accent)]" /> Scope with AI Brain
            </Button>
          </div>
        }
      />

      {/* Desktop XL Interactive Eurorack Patch-Bay Canvas */}
      <div
        ref={stageRef}
        onWheel={handleStageWheel}
        className="relative hidden overflow-hidden rounded-[var(--radius-card)] border border-[var(--border-strong)] bg-[var(--bg-subtle)] p-5 pb-14 shadow-[var(--shadow-lift)] dark:bg-[#0d1016] xl:block"
        style={{
          backgroundImage:
            'radial-gradient(color-mix(in srgb, var(--text-muted) 22%, transparent) 1px, transparent 1px)',
          backgroundSize: '20px 20px',
        }}
      >
        <div
          ref={innerRef}
          className="relative origin-center transition-transform duration-150"
          style={{ transform: `scale(${zoom})` }}
        >
          {/* Luminous Multi-Strand Interactive SVG Patch Cables */}
          <svg
            width={svgSize.width}
            height={svgSize.height}
            className="pointer-events-none absolute inset-0 z-10 overflow-visible"
            aria-hidden="true"
          >
            {cables.map((cable, idx) => {
              const pathDomId = `pb-path-${cable.id}`;
              const isPullable = cable.kind === 'cap-sys' && Boolean(cable.patchId);
              return (
                <g key={cable.id}>
                  {/* Outer Synth Glow Halo */}
                  {cable.active && !cable.pulled && (
                    <path
                      d={cable.d}
                      fill="none"
                      stroke={cable.color}
                      strokeWidth="8"
                      strokeOpacity="0.2"
                      strokeLinecap="round"
                    />
                  )}
                  {/* Primary Cable Core */}
                  <path
                    id={pathDomId}
                    d={cable.d}
                    fill="none"
                    stroke={cable.color}
                    strokeWidth={cable.pulled ? '1.2' : cable.active ? '2.6' : '1.5'}
                    strokeOpacity={cable.pulled ? '0.12' : cable.active ? '0.96' : '0.24'}
                    strokeDasharray={cable.pulled ? '4 5' : undefined}
                    strokeLinecap="round"
                  />
                  {/* Traveling Signal Bead */}
                  {cable.active && !cable.pulled && (
                    <circle r="3.2" fill="#ffffff" stroke={cable.color} strokeWidth="1.6">
                      <animateMotion
                        dur={`${1.85 + (idx % 4) * 0.25}s`}
                        begin={`${(idx % 3) * 0.3}s`}
                        repeatCount="indefinite"
                        rotate="auto"
                      >
                        <mpath href={`#${pathDomId}`} />
                      </animateMotion>
                    </circle>
                  )}
                  {/* Wide Click Target to Pull / Re-Patch Cable */}
                  {isPullable && cable.patchId && (
                    <path
                      d={cable.d}
                      fill="none"
                      stroke="transparent"
                      strokeWidth="14"
                      className="pointer-events-auto cursor-pointer"
                      onClick={() => handleToggleCablePull(cable.patchId!)}
                    >
                      <title>{cable.pulled ? 'Click to reconnect patch cable' : 'Click to pull patch cable'}</title>
                    </path>
                  )}
                </g>
              );
            })}

            {/* Live Rubber-Band Drag Patch Cord */}
            {dragWire && (
              <g>
                <path
                  d={`M ${dragWire.startX.toFixed(1)} ${dragWire.startY.toFixed(1)} C ${(dragWire.startX + Math.max(40, (dragWire.currX - dragWire.startX) * 0.5)).toFixed(1)} ${dragWire.startY.toFixed(1)}, ${(dragWire.currX - Math.max(40, (dragWire.currX - dragWire.startX) * 0.5)).toFixed(1)} ${dragWire.currY.toFixed(1)}, ${dragWire.currX.toFixed(1)} ${dragWire.currY.toFixed(1)}`}
                  fill="none"
                  stroke={dragWire.color}
                  strokeWidth="7"
                  strokeOpacity="0.25"
                  strokeLinecap="round"
                />
                <path
                  d={`M ${dragWire.startX.toFixed(1)} ${dragWire.startY.toFixed(1)} C ${(dragWire.startX + Math.max(40, (dragWire.currX - dragWire.startX) * 0.5)).toFixed(1)} ${dragWire.startY.toFixed(1)}, ${(dragWire.currX - Math.max(40, (dragWire.currX - dragWire.startX) * 0.5)).toFixed(1)} ${dragWire.currY.toFixed(1)}, ${dragWire.currX.toFixed(1)} ${dragWire.currY.toFixed(1)}`}
                  fill="none"
                  stroke={dragWire.color}
                  strokeWidth="2.8"
                  strokeDasharray="6 4"
                  strokeLinecap="round"
                />
                <circle cx={dragWire.currX} cy={dragWire.currY} r="4.5" fill={dragWire.color} />
              </g>
            )}
          </svg>

          <div className="relative z-20 grid grid-cols-12 items-center gap-6">
            {/* COL 1: SRC 00 · ALWAYS ON IDENTITY MODULE */}
            <div className="col-span-3">
              <div className="rounded-xl border border-[var(--border-strong)] bg-[var(--bg-surface)]/95 p-4 shadow-lg backdrop-blur-sm">
                <div className="flex items-center justify-between font-mono text-[9.5px] uppercase tracking-widest text-[var(--text-muted)]">
                  <span className="inline-flex items-center gap-1.5 font-semibold text-[var(--accent)]">
                    <LivePulseDot />
                    SRC 00 · ALWAYS ON
                  </span>
                  <span>DHAKA</span>
                </div>

                <h3 className="mt-2.5 text-lg font-bold tracking-tight text-[var(--text-primary)]">{author.name}</h3>
                <p className="mt-1 text-[11.5px] leading-relaxed text-[var(--text-secondary)]">
                  Principal Laravel &amp; Systems Architect. Wiring domain APIs, SQL indexing, fintech ledgers &amp; AI.
                </p>

                {/* Live Oscilloscope Waveform Scope */}
                <div className="mt-3 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-2.5 py-2">
                  <svg viewBox="0 0 180 34" className="h-7 w-full" aria-hidden="true">
                    <line x1="0" y1="17" x2="180" y2="17" stroke="var(--border-hairline)" strokeDasharray="3 3" />
                    <path
                      d="M 2,18 Q 10,16 18,19 T 34,11 T 50,23 T 66,14 T 82,9 T 98,22 T 114,15 T 130,18 T 146,10 T 162,20 T 178,13"
                      fill="none"
                      stroke="#10b981"
                      strokeWidth="4"
                      strokeOpacity="0.18"
                      strokeLinecap="round"
                    />
                    <path
                      d="M 2,18 Q 10,16 18,19 T 34,11 T 50,23 T 66,14 T 82,9 T 98,22 T 114,15 T 130,18 T 146,10 T 162,20 T 178,13"
                      fill="none"
                      stroke="#10b981"
                      strokeWidth="1.9"
                      strokeLinecap="round"
                      className="df-signal-flow"
                    />
                  </svg>
                </div>

                {/* 2×2 Engineering Metrics */}
                <div className="mt-3 grid grid-cols-2 gap-2 border-t border-[var(--border-hairline)] pt-3">
                  {stats.slice(0, 4).map((stat) => (
                    <div key={stat.label}>
                      <p className="font-mono text-sm font-bold tabular-nums text-[var(--text-primary)]">{stat.value}</p>
                      <p className="truncate text-[9.5px] text-[var(--text-muted)]">{stat.label}</p>
                    </div>
                  ))}
                </div>

                {/* Right-Edge Eurorack Output Jacks */}
                <div className="mt-3 space-y-1 border-t border-[var(--border-hairline)] pt-2.5">
                  {CAPABILITIES.map((cap) => {
                    const isLit = activeCapIds.has(cap.id);
                    return (
                      <button
                        key={cap.id}
                        type="button"
                        onClick={() => handleCapabilityClick(cap.id)}
                        className={`flex w-full cursor-pointer items-center justify-between rounded-md px-2 py-1 font-mono text-[10px] transition-colors ${
                          isLit
                            ? 'bg-[var(--bg-subtle)] font-semibold text-[var(--text-primary)]'
                            : 'text-[var(--text-muted)] hover:text-[var(--text-primary)]'
                        }`}
                      >
                        <span className="truncate">{cap.title}</span>
                        <span className="inline-flex shrink-0 items-center gap-1.5">
                          <span className="text-[9px] tracking-wider">{cap.port}</span>
                          <span
                            data-port-id={`src-${cap.id}`}
                            className="h-3 w-3 rounded-full border-2 border-[var(--bg-surface)] shadow-sm"
                            style={{
                              backgroundColor: cap.color,
                              boxShadow: isLit ? `0 0 8px ${cap.color}` : undefined,
                            }}
                          />
                        </span>
                      </button>
                    );
                  })}
                </div>
              </div>
            </div>

            {/* COL 2: CAP 01..05 MODULAR CAPABILITY RACK */}
            <div className="col-span-2 space-y-2.5">
              {CAPABILITIES.map((cap) => {
                const isLit = activeCapIds.has(cap.id);
                const feeds = capFeedCounts[cap.id] ?? 0;
                return (
                  <div
                    key={cap.id}
                    role="button"
                    tabIndex={0}
                    onClick={() => handleCapabilityClick(cap.id)}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        handleCapabilityClick(cap.id);
                      }
                    }}
                    className={`relative block w-full cursor-pointer rounded-xl border bg-[var(--bg-surface)]/95 p-3 text-left transition-colors ${
                      isLit
                        ? 'border-[var(--border-strong)] shadow-md'
                        : 'border-[var(--border-hairline)] opacity-75 hover:opacity-100'
                    }`}
                  >
                    <span
                      className="absolute inset-x-0 top-0 h-[2.5px] rounded-t-xl"
                      style={{ backgroundColor: cap.color }}
                    />
                    {/* Left Input Socket */}
                    <span
                      data-port-id={`cap-in-${cap.id}`}
                      className="absolute top-1/2 -left-2 h-3.5 w-3.5 -translate-y-1/2 rounded-full border-2 border-[var(--bg-surface)] ring-1 ring-[var(--border-strong)]"
                      style={{ backgroundColor: cap.color }}
                    />
                    {/* Right Draggable Output Jack */}
                    <span
                      data-port-id={`cap-out-${cap.id}`}
                      onMouseDown={(e) => startJackDrag(e, 'cap', cap.id, cap.color)}
                      title={`Drag from ${cap.title} jack to any system card to patch`}
                      className="absolute top-1/2 -right-2 z-30 h-4 w-4 -translate-y-1/2 cursor-grab rounded-full border-2 border-[var(--bg-surface)] ring-2 ring-[var(--border-strong)] transition-transform hover:scale-125 active:cursor-grabbing"
                      style={{
                        backgroundColor: cap.color,
                        boxShadow: isLit ? `0 0 10px ${cap.color}` : undefined,
                      }}
                    />

                    <p className="font-mono text-[9px] uppercase tracking-widest text-[var(--text-muted)]">{cap.code}</p>
                    <p className="mt-0.5 text-xs font-bold text-[var(--text-primary)]">{cap.title}</p>
                    <p className="mt-0.5 line-clamp-2 text-[10.5px] leading-snug text-[var(--text-secondary)]">
                      {cap.subtitle}
                    </p>
                    <div className="mt-2 flex items-center justify-between font-mono text-[9px]">
                      <span className="font-semibold tabular-nums" style={{ color: cap.color }}>
                        feeds {feeds}
                      </span>
                      <span className="text-[var(--text-muted)]">signal</span>
                    </div>
                  </div>
                );
              })}
            </div>

            {/* COL 3: 6 SHIPPED PRODUCTION SYSTEM NODES */}
            <div className="col-span-3 space-y-2.5">
              {systems.map((sys, idx) => {
                const isSelected = sys.id === activeSystem.id;
                const matchesCap = !selectedCapId || activeLinks.some((l) => l.capId === selectedCapId && l.sysId === sys.id);
                return (
                  <div
                    key={sys.id}
                    data-drop-sys={sys.id}
                    role="button"
                    tabIndex={0}
                    onClick={() => handleSystemClick(sys.id)}
                    onKeyDown={(e) => {
                      if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        handleSystemClick(sys.id);
                      }
                    }}
                    className={`relative block w-full cursor-pointer rounded-xl border bg-[var(--bg-surface)]/95 p-3 text-left transition-colors ${
                      isSelected
                        ? 'border-[var(--accent)] shadow-lg'
                        : matchesCap
                          ? 'border-[var(--border-hairline)] hover:border-[var(--border-strong)]'
                          : 'border-[var(--border-hairline)] opacity-55 hover:opacity-100'
                    }`}
                  >
                    <span
                      className="absolute inset-x-0 top-0 h-[2.5px] rounded-t-xl"
                      style={{ backgroundColor: sys.color }}
                    />
                    {/* Left Input Jack (drop target for capability wires) */}
                    <span
                      data-port-id={`sys-in-${sys.id}`}
                      className="absolute top-1/2 -left-2 h-3.5 w-3.5 -translate-y-1/2 rounded-full border-2 border-[var(--bg-surface)] ring-1 ring-[var(--border-strong)]"
                      style={{ backgroundColor: sys.color }}
                    />
                    {/* Right Draggable Output Jack (drag to Monitor) */}
                    <span
                      data-port-id={`sys-out-${sys.id}`}
                      onMouseDown={(e) => startJackDrag(e, 'sys', sys.id, sys.color)}
                      title={`Drag ${sys.name} jack to OUT MONITOR`}
                      className="absolute top-1/2 -right-2 z-30 h-4 w-4 -translate-y-1/2 cursor-grab rounded-full border-2 border-[var(--bg-surface)] ring-2 ring-[var(--border-strong)] transition-transform hover:scale-125 active:cursor-grabbing"
                      style={{
                        backgroundColor: isSelected ? sys.color : 'var(--bg-subtle)',
                        boxShadow: isSelected ? `0 0 10px ${sys.color}` : undefined,
                      }}
                    />

                    <div className="flex items-center justify-between gap-2 font-mono text-[9px] uppercase tracking-wider text-[var(--text-muted)]">
                      <span>{sys.badge}</span>
                      <span className="opacity-60">[{idx + 1}]</span>
                    </div>
                    <p className="mt-0.5 truncate text-xs font-bold text-[var(--text-primary)]">{sys.name}</p>
                    <p className="mt-0.5 truncate text-[10.5px] text-[var(--text-secondary)]">{sys.tagline}</p>
                    <div className="mt-1.5 flex items-center justify-between font-mono text-[9.5px]">
                      <span className="font-semibold tabular-nums" style={{ color: sys.color }}>
                        {sys.metric}
                      </span>
                      <span className="text-[var(--text-muted)]">{isSelected ? 'MONITOR' : 'signal'}</span>
                    </div>
                  </div>
                );
              })}
            </div>

            {/* COL 4: OUT · INTERACTIVE DUAL-PANE MONITOR */}
            <div className="col-span-4" data-drop-monitor="true">
              <div className="relative rounded-xl border border-[var(--border-strong)] bg-[var(--bg-surface)]/95 p-4 shadow-xl backdrop-blur-sm">
                {/* Left Input Socket */}
                <span
                  data-port-id="monitor-in"
                  className="absolute top-28 -left-2 h-4 w-4 rounded-full border-2 border-[var(--bg-surface)] ring-2 ring-[var(--border-strong)]"
                  style={{
                    backgroundColor: activeSystem.color,
                    boxShadow: `0 0 12px ${activeSystem.color}`,
                  }}
                />

                {/* Monitor Header */}
                <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-2.5">
                  <div className="flex min-w-0 items-center gap-2 font-mono text-[10px]">
                    <span className="shrink-0 uppercase tracking-widest text-[var(--text-muted)]">OUT · MONITOR</span>
                    <span className="truncate font-bold text-[var(--text-primary)]">{activeSystem.name}</span>
                  </div>
                  <Badge tone="emerald" className="max-w-[126px] shrink-0 overflow-hidden">
                    <span className="truncate">{activeSystem.metric}</span>
                  </Badge>
                </div>

                {/* Live Prompt / Frame-It Command Input */}
                <form onSubmit={handleFrameIt} className="mt-3 flex items-center gap-1.5">
                  <input
                    value={promptDraft}
                    onChange={(e) => setPromptDraft(e.target.value)}
                    aria-label="Describe a screen or architecture to frame"
                    className="df-input flex-1 py-1.5 font-mono text-[10.5px]"
                  />
                  <button
                    type="submit"
                    className="shrink-0 cursor-pointer rounded-lg border border-[var(--border-strong)] bg-[var(--bg-subtle)] px-2.5 py-1.5 font-mono text-[10px] font-bold tracking-wider text-[var(--text-primary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--accent)]"
                  >
                    FRAME IT
                  </button>
                </form>

                {/* Interactive Preview Mode Tabs */}
                <div className="mt-2.5 flex flex-wrap gap-1">
                  {(
                    [
                      { id: 'settings', label: 'Settings' },
                      { id: 'checkout', label: 'Checkout' },
                      { id: 'dashboard', label: 'Dashboard' },
                      { id: 'ai', label: 'AI Brain' },
                    ] as const
                  ).map((t) => (
                    <button
                      key={t.id}
                      type="button"
                      onClick={() => setMonitorTab(t.id)}
                      className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-[10px] font-semibold transition-colors ${
                        monitorTab === t.id
                          ? 'border-[var(--text-primary)] bg-[var(--text-primary)] text-[var(--bg-canvas)]'
                          : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                      }`}
                    >
                      {t.label}
                    </button>
                  ))}
                </div>

                {/* Split Dual-Pane Screen: Interactive Device Frame (Left) + Live Spec AST (Right) */}
                <div className="mt-3 grid grid-cols-12 gap-2.5 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-2.5">
                  <div className="col-span-6">
                    <InteractiveDeviceFrame
                      tab={monitorTab}
                      accentColor={activeSystem.color}
                      toggles={toggles}
                      onToggle={handleToggleSwitch}
                      savedPulse={savedPulse}
                      onSaveClick={() => {
                        setSavedPulse(true);
                        window.setTimeout(() => setSavedPulse(false), 1200);
                      }}
                    />
                  </div>
                  <div className="col-span-6 flex flex-col justify-between rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-2.5 font-mono text-[9.5px] leading-relaxed">
                    <div className="space-y-1">
                      {activeSystem.specLines.map((line, i) => (
                        <p
                          key={line}
                          className={`truncate ${i === 0 ? 'font-bold text-[var(--text-primary)]' : 'text-[var(--text-secondary)]'}`}
                        >
                          {line}
                        </p>
                      ))}
                    </div>
                    <div className="mt-2 space-y-0.5 border-t border-[var(--border-hairline)] pt-2 text-[9px] text-[var(--text-muted)] tabular-nums">
                      <p>
                        {activeSystem.stack.length} layers · {enabledToggleCount}/3 guards active
                      </p>
                      <p className="text-[var(--accent)]">
                        strict typed 100% · parsed in {activeSystem.parseMs}
                      </p>
                    </div>
                  </div>
                </div>

                {/* Quick-Switch Pill Dock */}
                <div className="mt-3 flex flex-wrap gap-1.5">
                  {systems.map((s) => {
                    const isActive = s.id === activeSystem.id;
                    return (
                      <button
                        key={s.id}
                        type="button"
                        onClick={() => handleSystemClick(s.id)}
                        className={`inline-flex cursor-pointer items-center gap-1.5 rounded-md border px-2.5 py-1 font-mono text-[10px] font-semibold transition-colors ${
                          isActive
                            ? 'border-[var(--text-primary)] bg-[var(--text-primary)] text-[var(--bg-canvas)]'
                            : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
                        }`}
                      >
                        <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: s.color }} />
                        {s.shortName}
                      </button>
                    );
                  })}
                </div>

                {/* Stack & Signal Footer */}
                <div className="mt-3 flex flex-wrap gap-1">
                  {activeSystem.stack.slice(0, 4).map((tech) => {
                    const brand = resolveTechBrandKey(tech);
                    return (
                      <Badge key={tech} tone="neutral">
                        {brand && <BrandIcon name={brand} className="h-2.5 w-2.5 text-[var(--accent)]" />}
                        {tech}
                      </Badge>
                    );
                  })}
                </div>

                <div className="mt-3 flex items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-2.5 font-mono text-[10px]">
                  <span className="truncate text-[var(--text-muted)]">
                    Signal via <strong className="text-[var(--text-primary)]">{activeCapabilityTitles || 'Direct patch'}</strong>
                  </span>
                  {activeSystem.repoUrl && (
                    <a
                      href={activeSystem.repoUrl}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex shrink-0 items-center gap-1 font-semibold text-[var(--accent)] hover:underline"
                    >
                      Case Study <ArrowUpRight className="h-3 w-3" />
                    </a>
                  )}
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Bottom-Left Hardware Minimap (MAP) */}
        <div
          aria-hidden="true"
          className="pointer-events-none absolute bottom-3 left-4 z-30 w-28 rounded-lg border border-[var(--border-strong)] bg-[var(--bg-surface)]/90 p-1.5 shadow-md backdrop-blur-sm"
        >
          <p className="mb-1 font-mono text-[7.5px] font-bold uppercase tracking-widest text-[var(--text-muted)]">MAP</p>
          <svg viewBox="0 0 112 46" className="h-10 w-full">
            <rect x="2" y="10" width="18" height="26" rx="2" fill="var(--bg-subtle)" stroke="var(--border-strong)" />
            {CAPABILITIES.map((c, i) => (
              <g key={c.id}>
                <line
                  x1="20"
                  y1={14 + i * 4.5}
                  x2="30"
                  y2={6 + i * 8.5}
                  stroke={c.color}
                  strokeWidth={activeCapIds.has(c.id) ? '1.3' : '0.6'}
                  strokeOpacity={activeCapIds.has(c.id) ? '0.95' : '0.35'}
                />
                <rect x="30" y={3 + i * 8.5} width="14" height="6" rx="1" fill="var(--bg-subtle)" stroke={c.color} strokeWidth="0.8" />
              </g>
            ))}
            {systems.map((s, i) => (
              <g key={s.id}>
                <rect
                  x="56"
                  y={2 + i * 7.2}
                  width="18"
                  height="5.2"
                  rx="1"
                  fill={s.id === activeSystem.id ? s.color : 'var(--bg-subtle)'}
                  fillOpacity={s.id === activeSystem.id ? '0.35' : '1'}
                  stroke={s.color}
                  strokeWidth={s.id === activeSystem.id ? '1.1' : '0.6'}
                />
                {s.id === activeSystem.id && (
                  <line x1="74" y1={4.6 + i * 7.2} x2="84" y2="23" stroke={s.color} strokeWidth="1.4" />
                )}
              </g>
            ))}
            <rect x="84" y="6" width="26" height="34" rx="2" fill="var(--bg-subtle)" stroke={activeSystem.color} strokeWidth="1" />
          </svg>
        </div>

        {/* Bottom-Center Tactile Control HUD */}
        <div className="absolute bottom-3 left-1/2 z-30 flex -translate-x-1/2 items-center gap-2.5 whitespace-nowrap rounded-full border border-[var(--border-strong)] bg-[var(--bg-surface)]/95 px-4 py-1.5 font-mono text-[10.5px] text-[var(--text-secondary)] shadow-lg backdrop-blur-sm">
          <span>Drag a jack to patch</span>
          <span className="opacity-35">·</span>
          <span>Click a cable to pull it</span>
          <span className="opacity-35">·</span>
          <span>Ctrl/⌘ + wheel to zoom</span>
          <span className="opacity-35">·</span>
          <span className="inline-flex items-center gap-1">
            <button
              type="button"
              onClick={() => setZoom((z) => Math.max(0.8, Number((z - 0.1).toFixed(2))))}
              aria-label="Zoom out patch bay"
              className="cursor-pointer rounded p-0.5 hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]"
            >
              <Minus className="h-3 w-3" />
            </button>
            <span className="w-9 text-center tabular-nums text-[var(--text-primary)]">{Math.round(zoom * 100)}%</span>
            <button
              type="button"
              onClick={() => setZoom((z) => Math.min(1.2, Number((z + 0.1).toFixed(2))))}
              aria-label="Zoom in patch bay"
              className="cursor-pointer rounded p-0.5 hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]"
            >
              <Plus className="h-3 w-3" />
            </button>
          </span>
          <span className="opacity-35">·</span>
          <button
            type="button"
            onClick={() => setShowKeyHelp((v) => !v)}
            className="inline-flex cursor-pointer items-center gap-1 font-semibold text-[var(--accent)] hover:underline"
          >
            <Keyboard className="h-3 w-3" /> ? for keys
          </button>
        </div>

        {/* Keyboard Shortcuts Overlay */}
        {showKeyHelp && (
          <div className="absolute right-4 bottom-14 z-40 w-64 rounded-xl border border-[var(--border-strong)] bg-[var(--bg-surface)] p-3.5 font-mono text-[11px] shadow-2xl">
            <div className="mb-2 flex items-center justify-between border-b border-[var(--border-hairline)] pb-1.5">
              <span className="font-bold text-[var(--text-primary)]">Patch-Bay Keys</span>
              <button
                type="button"
                onClick={() => setShowKeyHelp(false)}
                aria-label="Close shortcuts"
                className="cursor-pointer text-[var(--text-muted)] hover:text-[var(--text-primary)]"
              >
                <X className="h-3.5 w-3.5" />
              </button>
            </div>
            <div className="space-y-1.5 text-[10.5px] text-[var(--text-secondary)]">
              <div className="flex justify-between">
                <span>Switch system</span>
                <kbd className="rounded bg-[var(--bg-subtle)] px-1.5 py-0.5 text-[var(--text-primary)]">1 – 6</kbd>
              </div>
              <div className="flex justify-between">
                <span>Zoom canvas</span>
                <kbd className="rounded bg-[var(--bg-subtle)] px-1.5 py-0.5 text-[var(--text-primary)]">+ / - / 0</kbd>
              </div>
              <div className="flex justify-between">
                <span>Reset patch wires</span>
                <kbd className="rounded bg-[var(--bg-subtle)] px-1.5 py-0.5 text-[var(--text-primary)]">R</kbd>
              </div>
              <div className="flex justify-between">
                <span>Toggle help</span>
                <kbd className="rounded bg-[var(--bg-subtle)] px-1.5 py-0.5 text-[var(--text-primary)]">?</kbd>
              </div>
            </div>
          </div>
        )}
      </div>

      {/* Responsive Mobile & Tablet Interactive Patch-Bay (< xl) */}
      <div className="space-y-4 overflow-hidden xl:hidden">
        <div className="df-card overflow-hidden p-4">
          <p className="font-mono text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">
            1. Filter by Engineering Capability
          </p>
          <div className="mt-2.5 flex gap-1.5 overflow-x-auto pb-1">
            <button
              type="button"
              onClick={() => setSelectedCapId(null)}
              className={`min-h-10 shrink-0 cursor-pointer rounded-lg border px-3 py-1.5 font-mono text-xs transition-colors ${
                selectedCapId === null
                  ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]'
              }`}
            >
              All Signals
            </button>
            {CAPABILITIES.map((cap) => (
              <button
                key={cap.id}
                type="button"
                onClick={() => handleCapabilityClick(cap.id)}
                className={`inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border px-3 py-1.5 font-mono text-xs transition-colors ${
                  selectedCapId === cap.id
                    ? 'border-[var(--accent)] bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]'
                }`}
              >
                <span className="h-2 w-2 rounded-full" style={{ backgroundColor: cap.color }} />
                {cap.title}
              </button>
            ))}
          </div>

          <p className="mt-4 font-mono text-[10px] font-bold uppercase tracking-wider text-[var(--text-muted)]">
            2. Select Wired Production System
          </p>
          <div className="mt-2 grid grid-cols-1 min-w-0 gap-2 sm:grid-cols-2 lg:grid-cols-3">
            {systems
              .filter((s) => !selectedCapId || activeLinks.some((l) => l.capId === selectedCapId && l.sysId === s.id))
              .map((sys) => (
                <button
                  key={sys.id}
                  type="button"
                  onClick={() => handleSystemClick(sys.id)}
                  className={`min-w-0 w-full cursor-pointer overflow-hidden rounded-lg border p-3 text-left transition-colors ${
                    sys.id === activeSystem.id
                      ? 'border-[var(--accent)] bg-[var(--accent-soft)]/50'
                      : 'border-[var(--border-hairline)] bg-[var(--bg-surface)]'
                  }`}
                >
                  <div className="flex min-w-0 items-center justify-between gap-2">
                    <span className="min-w-0 flex-1 truncate text-xs font-bold text-[var(--text-primary)]">{sys.name}</span>
                    <span className="h-2 w-2 shrink-0 rounded-full" style={{ backgroundColor: sys.color }} />
                  </div>
                  <p className="mt-1 truncate text-[11px] text-[var(--text-secondary)]">{sys.tagline}</p>
                </button>
              ))}
          </div>
        </div>

        <div className="df-card p-4 sm:p-5">
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-3">
            <div>
              <p className="font-mono text-[10px] uppercase tracking-wider text-[var(--accent)]">
                3. OUT · LIVE MONITOR
              </p>
              <h3 className="text-base font-bold text-[var(--text-primary)]">{activeSystem.name}</h3>
            </div>
            <Badge tone="emerald">{activeSystem.metric}</Badge>
          </div>
          <div className="mt-3 flex flex-wrap gap-1.5">
            {(
              [
                { id: 'settings', label: 'Settings' },
                { id: 'checkout', label: 'Checkout' },
                { id: 'dashboard', label: 'Dashboard' },
                { id: 'ai', label: 'AI Brain' },
              ] as const
            ).map((t) => (
              <button
                key={t.id}
                type="button"
                onClick={() => setMonitorTab(t.id)}
                className={`min-h-10 cursor-pointer rounded-lg border px-3 py-1.5 font-mono text-xs transition-colors ${
                  monitorTab === t.id
                    ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]'
                }`}
              >
                {t.label}
              </button>
            ))}
          </div>
          <div className="mt-3 grid gap-3 sm:grid-cols-2">
            <InteractiveDeviceFrame
              tab={monitorTab}
              accentColor={activeSystem.color}
              toggles={toggles}
              onToggle={handleToggleSwitch}
              savedPulse={savedPulse}
              onSaveClick={() => {
                setSavedPulse(true);
                window.setTimeout(() => setSavedPulse(false), 1200);
              }}
            />
            <div className="flex flex-col justify-between rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3 font-mono text-[11px] leading-relaxed">
              <div className="space-y-1">
                {activeSystem.specLines.map((line) => (
                  <p key={line} className="truncate text-[var(--text-secondary)]">
                    {line}
                  </p>
                ))}
              </div>
              <p className="mt-2 border-t border-[var(--border-hairline)] pt-2 text-[10px] text-[var(--accent)]">
                <Sparkles className="mr-1 inline h-3 w-3" />
                parsed in {activeSystem.parseMs}
              </p>
            </div>
          </div>
          <p className="mt-3 text-xs leading-relaxed text-[var(--text-secondary)]">
            {activeSystem.architectureSummary}
          </p>
        </div>
      </div>
    </section>
  );
}
