import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import {
  Activity,
  ArrowUpRight,
  BrainCircuit,
  Cpu,
  Database,
  Layers,
  Lock,
  Radio,
  Server,
  ShieldCheck,
  Terminal,
  Workflow,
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
  feeds: number;
}

interface SystemNode {
  id: string;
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
  flowSteps: [string, string, string, string];
  specLines: string[];
  monitorKind: 'architecture' | 'flow' | 'ledger' | 'ai';
}

const CAPABILITIES: CapabilityNode[] = [
  {
    id: 'cap-laravel',
    code: 'CAP 01',
    port: 'API',
    title: 'Laravel & APIs',
    subtitle: 'Modular PHP 8.5 domains & Sanctum',
    color: '#f59e0b',
    feeds: 4,
  },
  {
    id: 'cap-sql',
    code: 'CAP 02',
    port: 'SQL',
    title: 'SQL & Indexing',
    subtitle: 'Composite indexes & zero N+1 queries',
    color: '#10b981',
    feeds: 3,
  },
  {
    id: 'cap-security',
    code: 'CAP 03',
    port: 'SEC',
    title: 'Payments & Zero-Trust',
    subtitle: 'Idempotent ledgers & RSA/HMAC verify',
    color: '#ef4444',
    feeds: 3,
  },
  {
    id: 'cap-ai',
    code: 'CAP 04',
    port: 'AI',
    title: 'AI Brain & MCP',
    subtitle: 'Autonomous intake, support & multi-LLM',
    color: '#8b5cf6',
    feeds: 2,
  },
  {
    id: 'cap-frontend',
    code: 'CAP 05',
    port: 'UI',
    title: 'React 19 & CI/CD',
    subtitle: 'Typed SPAs, design tokens & Pest CI',
    color: '#0ea5e9',
    feeds: 3,
  },
];

interface CablePath {
  id: string;
  d: string;
  color: string;
  active: boolean;
}

type MonitorTab = 'blueprint' | 'flow' | 'security' | 'spec';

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
      badge: 'PROD · 2025-NOW',
      name: devfolio?.name ?? 'DevFolio v3 & AI Brain',
      tagline: 'Portfolio, digital storefront, RBAC & autonomous AI concierge',
      metric: devfolio?.metric ?? '156+ Pest Tests · Lv7',
      capabilities: ['cap-laravel', 'cap-ai', 'cap-frontend'],
      color: '#10b981',
      stack: devfolio?.stack?.slice(0, 5) ?? ['Laravel 13', 'PHP 8.5', 'React 19', 'TypeScript', 'MCP'],
      scale: devfolio?.scale ?? 'Full-Stack Production Platform',
      repoUrl: devfolio?.repo_url ?? 'https://github.com/shamimstack/shamim-devfolio',
      liveUrl: devfolio?.live_url ?? null,
      architectureSummary:
        devfolio?.outcome ??
        'Unified Laravel 13 API + React 19 SPA with 5 real payment gateways, bilingual AI project intake, and two-way Telegram escalation.',
      flowSteps: ['React 19 SPA', 'Laravel 13 API', 'AI Brain + Tools', 'MySQL / Telegram'],
      specLines: [
        'Layer: Presentation -> API v1 -> AI Brain -> SQL',
        'Auth: Sanctum Stateful SPA + Bearer Tokens',
        'AI: 5-Step Bilingual Intake + IDOR-Safe Support',
        'CI: Pint + PHPStan Lv7 + Strict TS + Pest',
      ],
      monitorKind: 'ai',
    },
    {
      id: 'sys-storix',
      badge: 'OSS · HIGH-SCALE',
      name: storix?.name ?? 'Storix Commerce Engine',
      tagline: 'Multi-tenant ERP, ledger locks & sub-200ms SQL catalog',
      metric: storix?.metric ?? '840ms -> 190ms p95',
      capabilities: ['cap-laravel', 'cap-sql'],
      color: '#f59e0b',
      stack: storix?.stack?.slice(0, 5) ?? ['Laravel', 'MySQL 8', 'Redis', 'Horizon', 'Docker'],
      scale: storix?.scale ?? '60M+ req/month architecture',
      repoUrl: storix?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: storix?.live_url ?? null,
      architectureSummary:
        storix?.outcome ??
        'High-concurrency commerce and inventory platform backed by covering composite indexes, lockForUpdate() stock transitions, and async Redis queues.',
      flowSteps: ['Edge Cache', 'Action Pipeline', 'Row-Locked TX', 'Read Replicas'],
      specLines: [
        'Query Budget: Zero N+1 (preventLazyLoading)',
        'Locking: Pessimistic SELECT ... FOR UPDATE',
        'Indexes: Covering composite (tenant_id, status, created_at)',
        'Throughput: 4.4x faster checkout p95 latency',
      ],
      monitorKind: 'architecture',
    },
    {
      id: 'sys-wwwpay',
      badge: 'PKG · FINTECH',
      name: wwwpay?.name ?? 'WwwPay Multi-Gateway',
      tagline: 'Zero-mock Stripe, SSLCommerz, bKash & Nagad checkout hub',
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
      flowSteps: ['Order Lock', 'Gateway Redirect', 'HMAC / RSA Verify', 'Idempotent Paid'],
      specLines: [
        'Vault: AES-256-CBC encrypted live credentials',
        'Integrity: hash_equals() + SHA-256 RSA verify',
        'Safety: Idempotent webhook ledger deduplication',
        'Audit: Immutable Order + PaymentEvent trail',
      ],
      monitorKind: 'ledger',
    },
    {
      id: 'sys-breach',
      badge: 'SEC · ZERO-TRUST',
      name: breach?.name ?? 'BreachPHP Security Suite',
      tagline: 'Static & runtime credential, CSP, SSRF & IDOR hardening',
      metric: breach?.metric ?? 'Zero-Trust Defense',
      capabilities: ['cap-security', 'cap-sql'],
      color: '#f43f5e',
      stack: breach?.stack?.slice(0, 5) ?? ['PHP 8.5', 'CSP', 'Argon2id', 'SSRF Guard', 'Pest'],
      scale: breach?.scale ?? 'Application Security Tooling',
      repoUrl: breach?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: breach?.live_url ?? null,
      architectureSummary:
        breach?.outcome ??
        'Automated application security posture checks covering CSP headers, DNS-rebinding SSRF blocking, strict RBAC policies, and audit telemetry.',
      flowSteps: ['Request Gate', 'RBAC Policy', 'SSRF / Input Guard', 'Audit Ledger'],
      specLines: [
        'Headers: Strict CSP + HSTS + X-Frame-Options: DENY',
        'Passwords: Argon2id + timing-safe token checks',
        'SSRF: Private/loopback/metadata IP rejection',
        'Access: Route-scoped bindings + Policy gates',
      ],
      monitorKind: 'flow',
    },
    {
      id: 'sys-llm',
      badge: 'AI · SDK / MCP',
      name: llm?.name ?? 'Laravel Local LLM & MCP',
      tagline: 'Multi-provider AI routing with Ollama, Gemini & OpenAI',
      metric: llm?.metric ?? '4+ LLM Providers',
      capabilities: ['cap-ai', 'cap-laravel'],
      color: '#8b5cf6',
      stack: llm?.stack?.slice(0, 5) ?? ['Laravel AI SDK', 'Ollama', 'Gemini', 'OpenAI', 'MCP JSON-RPC'],
      scale: llm?.scale ?? 'Autonomous AI Orchestration',
      repoUrl: llm?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: llm?.live_url ?? null,
      architectureSummary:
        llm?.outcome ??
        'Database-configured LLM provider registry with encrypted keys, MCP tool exposure, bilingual state machines, and zero-key autonomous fallback.',
      flowSteps: ['User Prompt', 'Slot Extractor', 'Laravel AI Tools', 'Structured Reply'],
      specLines: [
        'Providers: Gemini, OpenAI, Anthropic, Ollama, OpenRouter',
        'Protocol: JSON-RPC 2.0 MCP Server (/api/v1/mcp)',
        'Tools: Intake, Proposal, Order Support, Catalog',
        'Fallback: Deterministic bilingual engine when offline',
      ],
      monitorKind: 'ai',
    },
    {
      id: 'sys-auth',
      badge: 'UI · DESIGN SYS',
      name: auth?.name ?? 'ShamimStack UI & Auth',
      tagline: 'Dual-axis theme studio, typed React 19 & accessible RBAC',
      metric: auth?.metric ?? 'WCAG AA · 0-FOUC',
      capabilities: ['cap-frontend', 'cap-security'],
      color: '#0ea5e9',
      stack: auth?.stack?.slice(0, 5) ?? ['React 19', 'Tailwind v4', 'TypeScript', 'Sanctum', 'Vite 8'],
      scale: auth?.scale ?? 'Enterprise Workspace UI',
      repoUrl: auth?.repo_url ?? 'https://github.com/shamimstack',
      liveUrl: auth?.live_url ?? null,
      architectureSummary:
        auth?.outcome ??
        'Capability-driven workspace shell with 6 semantic theme presets, 4 website builder layouts, command palette (Ctrl+K), and zero-flash dark/light switching.',
      flowSteps: ['0-FOUC Head', 'Token Bridge', 'Capability Nav', 'Typed API Client'],
      specLines: [
        'Themes: 6 dual-axis palettes (Light + Dark AA)',
        'Layouts: 4 switchable website builder presets',
        'Bundle: Route-level React.lazy code splitting',
        'A11y: Keyboard nav, ARIA roles & reduced-motion',
      ],
      monitorKind: 'flow',
    },
  ];
}

function MonitorWireframe({ system, tab }: { system: SystemNode; tab: MonitorTab }) {
  if (tab === 'blueprint') {
    return (
      <svg viewBox="0 0 360 176" className="h-44 w-full" role="img" aria-label={`${system.name} layered architecture blueprint`}>
        <defs>
          <pattern id="mon-grid" width="16" height="16" patternUnits="userSpaceOnUse">
            <path d="M 16 0 L 0 0 0 16" fill="none" stroke="currentColor" strokeOpacity="0.09" strokeWidth="0.8" />
          </pattern>
        </defs>
        <rect x="0" y="0" width="360" height="176" rx="10" fill="url(#mon-grid)" className="text-[var(--text-muted)]" />
        {/* Layered isometric blueprint cards */}
        <g transform="translate(22, 18)">
          <rect x="0" y="0" width="316" height="32" rx="7" fill="var(--bg-surface)" stroke={system.color} strokeWidth="1.5" />
          <circle cx="16" cy="16" r="4" fill={system.color} />
          <text x="28" y="14" fill="var(--text-primary)" fontSize="9.5" fontFamily="var(--font-mono)" fontWeight="600">
            01 · {system.flowSteps[0]}
          </text>
          <text x="28" y="25" fill="var(--text-muted)" fontSize="7.5" fontFamily="var(--font-mono)">
            Edge entry · typed schema · zero-FOUC boundary
          </text>

          <path d="M 158 32 L 158 44" stroke={system.color} strokeWidth="1.6" className="df-signal-flow" />
          <polygon points="154,42 162,42 158,47" fill={system.color} />

          <rect x="14" y="48" width="288" height="32" rx="7" fill="var(--bg-surface)" stroke="var(--border-strong)" strokeWidth="1.2" />
          <circle cx="30" cy="64" r="4" fill="var(--accent)" />
          <text x="42" y="62" fill="var(--text-primary)" fontSize="9.5" fontFamily="var(--font-mono)" fontWeight="600">
            02 · {system.flowSteps[1]}
          </text>
          <text x="42" y="73" fill="var(--text-muted)" fontSize="7.5" fontFamily="var(--font-mono)">
            Domain Actions · RBAC policies · strict PHPStan Lv7
          </text>

          <path d="M 158 80 L 158 92" stroke="var(--accent)" strokeWidth="1.6" className="df-signal-flow" />
          <polygon points="154,90 162,90 158,95" fill="var(--accent)" />

          <rect x="0" y="96" width="152" height="40" rx="7" fill="var(--bg-surface)" stroke="var(--border-strong)" strokeWidth="1.2" />
          <text x="12" y="113" fill="var(--text-primary)" fontSize="9" fontFamily="var(--font-mono)" fontWeight="600">
            03 · {system.flowSteps[2]}
          </text>
          <text x="12" y="126" fill="var(--text-muted)" fontSize="7.5" fontFamily="var(--font-mono)">
            Verified execution
          </text>

          <rect x="164" y="96" width="152" height="40" rx="7" fill="var(--bg-surface)" stroke="var(--border-strong)" strokeWidth="1.2" />
          <text x="176" y="113" fill="var(--text-primary)" fontSize="9" fontFamily="var(--font-mono)" fontWeight="600">
            04 · {system.flowSteps[3]}
          </text>
          <text x="176" y="126" fill="var(--text-muted)" fontSize="7.5" fontFamily="var(--font-mono)">
            Durable telemetry
          </text>
        </g>
      </svg>
    );
  }

  if (tab === 'flow') {
    return (
      <svg viewBox="0 0 360 176" className="h-44 w-full" role="img" aria-label={`${system.name} request signal flow`}>
        <rect x="0" y="0" width="360" height="176" rx="10" fill="var(--bg-subtle)" fillOpacity="0.6" />
        {system.flowSteps.map((step, i) => {
          const x = 14 + i * 86;
          return (
            <g key={step}>
              <rect
                x={x}
                y="46"
                width="74"
                height="72"
                rx="8"
                fill="var(--bg-surface)"
                stroke={i === 0 || i === 3 ? system.color : 'var(--border-strong)'}
                strokeWidth={i === 0 || i === 3 ? '1.6' : '1.1'}
              />
              <text x={x + 10} y="65" fill={system.color} fontSize="8.5" fontFamily="var(--font-mono)" fontWeight="700">
                STAGE 0{i + 1}
              </text>
              <text x={x + 10} y="85" fill="var(--text-primary)" fontSize="8.5" fontFamily="var(--font-sans)" fontWeight="600">
                {step.length > 13 ? `${step.slice(0, 12)}…` : step}
              </text>
              <rect x={x + 10} y="96" width="54" height="6" rx="3" fill={system.color} fillOpacity={0.22 + i * 0.16} />
              {i < 3 && (
                <>
                  <path
                    d={`M ${x + 74} 82 L ${x + 86} 82`}
                    stroke={system.color}
                    strokeWidth="2"
                    className="df-signal-flow"
                  />
                  <circle cx={x + 80} cy="82" r="2.6" fill={system.color} />
                </>
              )}
            </g>
          );
        })}
        <text x="16" y="148" fill="var(--text-muted)" fontSize="8" fontFamily="var(--font-mono)">
          SIGNAL TRACE · DETERMINISTIC END-TO-END EXECUTION · ZERO SILENT FAILURES
        </text>
      </svg>
    );
  }

  if (tab === 'security') {
    return (
      <svg viewBox="0 0 360 176" className="h-44 w-full" role="img" aria-label={`${system.name} security & ledger verification`}>
        <rect x="0" y="0" width="360" height="176" rx="10" fill="var(--bg-subtle)" fillOpacity="0.6" />
        {[
          { label: 'HMAC / RSA Signature Verify', pct: 98, tag: 'PASS' },
          { label: 'RBAC & Scoped IDOR Policy', pct: 100, tag: 'ENFORCED' },
          { label: 'Row-Level DB Lock / Zero N+1', pct: 96, tag: 'LOCKED' },
          { label: 'CSP + Audit Trail Telemetry', pct: 100, tag: 'ACTIVE' },
        ].map((row, idx) => (
          <g key={row.label} transform={`translate(18, ${20 + idx * 36})`}>
            <text x="0" y="11" fill="var(--text-primary)" fontSize="9" fontFamily="var(--font-mono)" fontWeight="600">
              {row.label}
            </text>
            <text x="324" y="11" textAnchor="end" fill={system.color} fontSize="8.5" fontFamily="var(--font-mono)" fontWeight="700">
              {row.tag}
            </text>
            <rect x="0" y="18" width="324" height="7" rx="3.5" fill="var(--border-hairline)" />
            <rect
              x="0"
              y="18"
              width={Math.round((324 * row.pct) / 100)}
              height="7"
              rx="3.5"
              fill={system.color}
              className="df-bar-grow"
              style={{ animationDelay: `${idx * 90}ms` }}
            />
          </g>
        ))}
      </svg>
    );
  }

  return (
    <div className="flex min-h-44 flex-col justify-between rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-3.5 font-mono text-[11px] leading-relaxed">
      <div className="flex flex-wrap items-center justify-between gap-1.5 border-b border-[var(--border-hairline)] pb-2 text-[10px] text-[var(--text-muted)]">
        <span className="inline-flex items-center gap-1.5">
          <Terminal className="h-3 w-3 shrink-0 text-[var(--accent)]" />
          spec://{system.id}
        </span>
        <span className="truncate font-semibold" style={{ color: system.color }}>{system.metric}</span>
      </div>
      <div className="space-y-1.5 py-2">
        {system.specLines.map((line) => (
          <p key={line} className="truncate text-[var(--text-secondary)]">
            <span className="mr-1.5 text-[var(--accent)]">&gt;</span>
            {line}
          </p>
        ))}
      </div>
      <div className="flex items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-2 text-[10px] text-[var(--text-muted)]">
        <span className="truncate">{system.scale}</span>
        <span className="shrink-0 font-semibold text-[var(--accent)]">VERIFIED</span>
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

  const [selectedSystemId, setSelectedSystemId] = useState<string>(systems[0]?.id ?? 'sys-devfolio');
  const [selectedCapId, setSelectedCapId] = useState<string | null>(null);
  const [monitorTab, setMonitorTab] = useState<MonitorTab>('blueprint');
  const [cables, setCables] = useState<CablePath[]>([]);
  const [svgSize, setSvgSize] = useState({ width: 0, height: 0 });

  const stageRef = useRef<HTMLDivElement | null>(null);

  const activeSystem = useMemo(
    () => systems.find((s) => s.id === selectedSystemId) ?? systems[0],
    [systems, selectedSystemId],
  );

  const activeCapIds = useMemo(() => {
    if (selectedCapId) return new Set([selectedCapId]);
    return new Set(activeSystem?.capabilities ?? []);
  }, [selectedCapId, activeSystem]);

  const computeCables = useCallback(() => {
    const container = stageRef.current;
    if (!container) return;

    const rect = container.getBoundingClientRect();
    if (rect.width < 100 || rect.height < 100) return;

    setSvgSize({ width: rect.width, height: rect.height });

    const portPos = (id: string): { x: number; y: number } | null => {
      const el = container.querySelector<HTMLElement>(`[data-port-id="${id}"]`);
      if (!el) return null;
      const r = el.getBoundingClientRect();
      return {
        x: r.left - rect.left + r.width / 2,
        y: r.top - rect.top + r.height / 2,
      };
    };

    const bezier = (a: { x: number; y: number }, b: { x: number; y: number }): string => {
      const dx = Math.max(28, (b.x - a.x) * 0.52);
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
          d: bezier(src, dst),
          color: cap.color,
          active: activeCapIds.has(cap.id),
        });
      }
    }

    // 2. Capability output jacks -> Shipped System input jacks
    for (const sys of systems) {
      const sysIn = portPos(`sys-in-${sys.id}`);
      if (!sysIn) continue;
      for (const capId of sys.capabilities) {
        const capOut = portPos(`cap-out-${capId}`);
        const cap = CAPABILITIES.find((c) => c.id === capId);
        if (capOut && cap) {
          const isLit = selectedCapId ? capId === selectedCapId : sys.id === activeSystem?.id;
          nextCables.push({
            id: `cable-${capId}-${sys.id}`,
            d: bezier(capOut, sysIn),
            color: cap.color,
            active: isLit,
          });
        }
      }
    }

    // 3. Active Shipped System output jack -> OUT Monitor input jack
    if (activeSystem) {
      const sysOut = portPos(`sys-out-${activeSystem.id}`);
      const monIn = portPos('monitor-in');
      if (sysOut && monIn) {
        nextCables.push({
          id: `cable-monitor-${activeSystem.id}`,
          d: bezier(sysOut, monIn),
          color: activeSystem.color,
          active: true,
        });
      }
    }

    setCables(nextCables);
  }, [activeCapIds, activeSystem, selectedCapId, systems]);

  useLayoutEffect(() => {
    computeCables();
  }, [computeCables]);

  useEffect(() => {
    const el = stageRef.current;
    if (!el) return;
    const ro = new ResizeObserver(() => {
      computeCables();
    });
    ro.observe(el);
    window.addEventListener('resize', computeCables);
    return () => {
      ro.disconnect();
      window.removeEventListener('resize', computeCables);
    };
  }, [computeCables]);

  const handleCapabilityClick = (capId: string) => {
    if (selectedCapId === capId) {
      setSelectedCapId(null);
      return;
    }
    setSelectedCapId(capId);
    const matching = systems.find((s) => s.capabilities.includes(capId));
    if (matching) {
      setSelectedSystemId(matching.id);
    }
  };

  const handleSystemClick = (sysId: string) => {
    setSelectedCapId(null);
    setSelectedSystemId(sysId);
  };

  if (!activeSystem) return null;

  const activeCapabilityTitles = activeSystem.capabilities
    .map((id) => CAPABILITIES.find((c) => c.id === id)?.title)
    .filter(Boolean)
    .join(' + ');

  return (
    <section id="patch-bay" className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Interactive Architecture Mindmap & Signal Patch-Bay"
        icon={<Workflow className="h-3.5 w-3.5" />}
        title="Trace Every Capability to Shipped Production Systems"
        description="Click any engineering capability or production system node to trace live signal wiring, inspect architectural layers, and preview real implementation invariants."
        action={
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone="emerald">
              <Radio className="h-3 w-3" /> Interactive Graph
            </Badge>
            <Button
              type="button"
              size="sm"
              variant="secondary"
              onClick={() =>
                openAiBrain({
                  mode: 'discovery',
                  prompt: `I want to build a system similar to ${activeSystem.name}. Can you help scope my project requirements?`,
                })
              }
            >
              <BrainCircuit className="h-3.5 w-3.5 text-[var(--accent)]" /> Scope Similar System
            </Button>
          </div>
        }
      />

      {/* Desktop XL Interactive Patch-Bay Node Graph with Live SVG Bézier Cables */}
      <div
        ref={stageRef}
        className="relative hidden overflow-hidden rounded-[var(--radius-card)] border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/75 p-5 shadow-[var(--shadow-card)] xl:block"
      >
        {/* Dynamic Precision SVG Cable Overlay with Real Traveling Signal Pulses */}
        <svg
          width={svgSize.width}
          height={svgSize.height}
          className="pointer-events-none absolute inset-0 z-10"
          aria-hidden="true"
        >
          {cables.map((cable, idx) => {
            const pathDomId = `pb-path-${cable.id}`;
            return (
              <g key={cable.id}>
                {cable.active && (
                  <path
                    d={cable.d}
                    fill="none"
                    stroke={cable.color}
                    strokeWidth="6"
                    strokeOpacity="0.16"
                    strokeLinecap="round"
                  />
                )}
                <path
                  id={pathDomId}
                  d={cable.d}
                  fill="none"
                  stroke={cable.color}
                  strokeWidth={cable.active ? '2.4' : '1.4'}
                  strokeOpacity={cable.active ? '0.92' : '0.2'}
                  strokeLinecap="round"
                />
                {cable.active && (
                  <circle r="3.4" fill={cable.color} fillOpacity="0.95">
                    <animateMotion
                      dur={`${1.9 + (idx % 4) * 0.25}s`}
                      begin={`${(idx % 3) * 0.35}s`}
                      repeatCount="indefinite"
                      rotate="auto"
                    >
                      <mpath href={`#${pathDomId}`} />
                    </animateMotion>
                  </circle>
                )}
              </g>
            );
          })}
        </svg>

        <div className="relative z-20 grid grid-cols-12 items-center gap-7">
          {/* COL 1: SRC 00 · IDENTITY NODE */}
          <div className="col-span-3">
            <div className="df-card overflow-hidden border-[var(--border-strong)] p-4">
              <div className="flex items-center justify-between font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">
                <span className="inline-flex items-center gap-1.5 text-[var(--accent)]">
                  <LivePulseDot />
                  SRC 00 · ALWAYS ON
                </span>
                <span>UTC+6</span>
              </div>

              <h3 className="mt-2.5 text-lg font-bold tracking-tight text-[var(--text-primary)]">{author.name}</h3>
              <p className="mt-1 text-xs leading-relaxed text-[var(--text-secondary)]">
                Principal Laravel &amp; Systems Architect. Wiring domain APIs, SQL performance, real payments, and autonomous AI.
              </p>

              {/* Signal Sparkline */}
              <div className="mt-3 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-2.5 py-2">
                <svg viewBox="0 0 180 34" className="h-7 w-full" aria-hidden="true">
                  <polyline
                    fill="none"
                    stroke="var(--accent)"
                    strokeWidth="2"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    points="2,22 16,20 26,12 38,24 52,16 64,8 78,22 92,15 106,18 118,9 132,21 146,13 160,17 178,10"
                  />
                </svg>
              </div>

              {/* 4 Live KPI Metrics */}
              <div className="mt-3 grid grid-cols-2 gap-2.5 border-t border-[var(--border-hairline)] pt-3">
                {stats.slice(0, 4).map((stat) => (
                  <div key={stat.label}>
                    <p className="font-mono text-sm font-bold tabular-nums text-[var(--text-primary)]">{stat.value}</p>
                    <p className="truncate text-[10px] text-[var(--text-muted)]">{stat.label}</p>
                  </div>
                ))}
              </div>

              {/* Output Ports Wired to Capabilities */}
              <div className="mt-3 space-y-1.5 border-t border-[var(--border-hairline)] pt-3">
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
                      <span>{cap.title}</span>
                      <span className="inline-flex items-center gap-1.5">
                        <span>{cap.port}</span>
                        <span
                          data-port-id={`src-${cap.id}`}
                          className="h-2.5 w-2.5 rounded-full border-2 border-[var(--bg-surface)]"
                          style={{ backgroundColor: cap.color }}
                        />
                      </span>
                    </button>
                  );
                })}
              </div>
            </div>
          </div>

          {/* COL 2: CAP 01..05 CAPABILITY NODES */}
          <div className="col-span-2 space-y-2.5">
            {CAPABILITIES.map((cap) => {
              const isLit = activeCapIds.has(cap.id);
              return (
                <button
                  key={cap.id}
                  type="button"
                  onClick={() => handleCapabilityClick(cap.id)}
                  className={`relative block w-full cursor-pointer rounded-[var(--radius-control)] border bg-[var(--bg-surface)] p-3 text-left transition-colors ${
                    isLit
                      ? 'border-[var(--border-strong)] shadow-[var(--shadow-card)]'
                      : 'border-[var(--border-hairline)] opacity-75 hover:opacity-100'
                  }`}
                >
                  <span
                    className="absolute inset-x-0 top-0 h-[2px] rounded-t-[var(--radius-control)]"
                    style={{ backgroundColor: cap.color }}
                  />
                  {/* Left Input Jack */}
                  <span
                    data-port-id={`cap-in-${cap.id}`}
                    className="absolute top-1/2 -left-1.5 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-[var(--bg-surface)]"
                    style={{ backgroundColor: cap.color }}
                  />
                  {/* Right Output Jack */}
                  <span
                    data-port-id={`cap-out-${cap.id}`}
                    className="absolute top-1/2 -right-1.5 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-[var(--bg-surface)]"
                    style={{ backgroundColor: cap.color }}
                  />

                  <p className="font-mono text-[9.5px] uppercase tracking-wider text-[var(--text-muted)]">{cap.code}</p>
                  <p className="mt-0.5 text-xs font-bold text-[var(--text-primary)]">{cap.title}</p>
                  <p className="mt-0.5 line-clamp-2 text-[11px] leading-snug text-[var(--text-secondary)]">{cap.subtitle}</p>
                  <div className="mt-2 flex items-center justify-between font-mono text-[9.5px]">
                    <span style={{ color: cap.color }}>feeds {cap.feeds}</span>
                    <span className="text-[var(--text-muted)]">signal</span>
                  </div>
                </button>
              );
            })}
          </div>

          {/* COL 3: SHIPPED SYSTEMS / OSS NODES */}
          <div className="col-span-3 space-y-2.5">
            {systems.map((sys) => {
              const isSelected = sys.id === activeSystem.id;
              const matchesCap = !selectedCapId || sys.capabilities.includes(selectedCapId);
              return (
                <button
                  key={sys.id}
                  type="button"
                  onClick={() => handleSystemClick(sys.id)}
                  className={`relative block w-full cursor-pointer rounded-[var(--radius-control)] border bg-[var(--bg-surface)] p-3 text-left transition-colors ${
                    isSelected
                      ? 'border-[var(--accent)] shadow-[var(--shadow-lift)] ring-1 ring-[var(--accent)]'
                      : matchesCap
                        ? 'border-[var(--border-hairline)] hover:border-[var(--border-strong)]'
                        : 'border-[var(--border-hairline)] opacity-55 hover:opacity-100'
                  }`}
                >
                  <span
                    className="absolute inset-x-0 top-0 h-[2px] rounded-t-[var(--radius-control)]"
                    style={{ backgroundColor: sys.color }}
                  />
                  <span
                    data-port-id={`sys-in-${sys.id}`}
                    className="absolute top-1/2 -left-1.5 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-[var(--bg-surface)]"
                    style={{ backgroundColor: sys.color }}
                  />
                  <span
                    data-port-id={`sys-out-${sys.id}`}
                    className="absolute top-1/2 -right-1.5 h-3 w-3 -translate-y-1/2 rounded-full border-2 border-[var(--bg-surface)]"
                    style={{ backgroundColor: isSelected ? sys.color : 'var(--border-strong)' }}
                  />
                  <p className="font-mono text-[9.5px] uppercase tracking-wider text-[var(--text-muted)]">{sys.badge}</p>
                  <p className="mt-0.5 truncate text-xs font-bold text-[var(--text-primary)]">{sys.name}</p>
                  <p className="mt-0.5 truncate text-[11px] text-[var(--text-secondary)]">{sys.tagline}</p>
                  <div className="mt-1.5 flex items-center justify-between font-mono text-[9.5px]">
                    <span style={{ color: sys.color }}>{sys.metric}</span>
                    <span className="text-[var(--text-muted)]">{isSelected ? 'PATCHED' : 'signal'}</span>
                  </div>
                </button>
              );
            })}
          </div>

          {/* COL 4: OUT · LIVE ARCHITECTURE MONITOR */}
          <div className="col-span-4">
            <div className="relative df-card border-[var(--border-strong)] p-4">
              <span
                data-port-id="monitor-in"
                className="absolute top-24 -left-1.5 h-3.5 w-3.5 rounded-full border-2 border-[var(--bg-surface)]"
                style={{ backgroundColor: activeSystem.color }}
              />

              <div className="space-y-1.5 border-b border-[var(--border-hairline)] pb-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">
                    OUT · MONITOR
                  </p>
                  <Badge tone="emerald" className="max-w-full truncate">
                    {activeSystem.metric}
                  </Badge>
                </div>
                <h3 className="line-clamp-2 text-sm font-bold leading-snug text-[var(--text-primary)]">
                  {activeSystem.name}
                </h3>
              </div>

              {/* Monitor Inspector Mode Tabs */}
              <div className="mt-3 flex flex-wrap gap-1">
                {(
                  [
                    { id: 'blueprint', label: 'Blueprint', icon: Layers },
                    { id: 'flow', label: 'Signal Flow', icon: Workflow },
                    { id: 'security', label: 'Invariants', icon: ShieldCheck },
                    { id: 'spec', label: 'Live Spec', icon: Terminal },
                  ] as const
                ).map(({ id, label, icon: Icon }) => (
                  <button
                    key={id}
                    type="button"
                    onClick={() => setMonitorTab(id)}
                    className={`inline-flex cursor-pointer items-center gap-1 rounded-md border px-2 py-1 font-mono text-[10.5px] transition-colors ${
                      monitorTab === id
                        ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                        : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                    }`}
                  >
                    <Icon className="h-3 w-3" /> {label}
                  </button>
                ))}
              </div>

              {/* Live SVG / Spec Monitor Screen */}
              <div key={`${activeSystem.id}-${monitorTab}`} className="df-fade-slide mt-3">
                <MonitorWireframe system={activeSystem} tab={monitorTab} />
              </div>

              <p className="mt-3 text-xs leading-relaxed text-[var(--text-secondary)]">
                {activeSystem.architectureSummary}
              </p>

              {/* Stack Chips */}
              <div className="mt-3 flex flex-wrap gap-1.5">
                {activeSystem.stack.map((tech) => {
                  const brand = resolveTechBrandKey(tech);
                  return (
                    <Badge key={tech}>
                      {brand && <BrandIcon name={brand} className="h-3 w-3 text-[var(--accent)]" />}
                      {tech}
                    </Badge>
                  );
                })}
              </div>

              {/* Quick Switcher Pill Dock */}
              <div className="mt-3.5 flex flex-wrap gap-1.5 border-t border-[var(--border-hairline)] pt-3">
                {systems.map((s) => (
                  <button
                    key={s.id}
                    type="button"
                    onClick={() => handleSystemClick(s.id)}
                    className={`inline-flex cursor-pointer items-center gap-1.5 rounded-md border px-2 py-1 font-mono text-[10px] transition-colors ${
                      s.id === activeSystem.id
                        ? 'border-[var(--accent)] bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                        : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-muted)] hover:text-[var(--text-primary)]'
                    }`}
                  >
                    <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: s.color }} />
                    {s.name.split(' ')[0]}
                  </button>
                ))}
              </div>

              {/* Bottom Signal Caption & Repo Action */}
              <div className="mt-3 flex items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-3 font-mono text-[10.5px]">
                <span className="truncate text-[var(--text-muted)]">
                  Signal via <strong className="text-[var(--text-primary)]">{activeCapabilityTitles}</strong>
                </span>
                {activeSystem.repoUrl && (
                  <a
                    href={activeSystem.repoUrl}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex shrink-0 items-center gap-1 font-semibold text-[var(--accent)] hover:underline"
                  >
                    Inspect <ArrowUpRight className="h-3 w-3" />
                  </a>
                )}
              </div>
            </div>
          </div>
        </div>

        {/* Patch-Bay Footer Status Legend */}
        <div className="relative z-20 mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-3 font-mono text-[11px] text-[var(--text-muted)]">
          <span className="inline-flex items-center gap-1.5">
            <Activity className="h-3.5 w-3.5 text-[var(--accent)]" />
            Click any capability jack or system node to re-patch the live architecture monitor
          </span>
          <span className="inline-flex items-center gap-3">
            <span className="inline-flex items-center gap-1"><Server className="h-3 w-3 text-[#f59e0b]" /> API</span>
            <span className="inline-flex items-center gap-1"><Database className="h-3 w-3 text-[#10b981]" /> SQL</span>
            <span className="inline-flex items-center gap-1"><Lock className="h-3 w-3 text-[#ef4444]" /> SEC</span>
            <span className="inline-flex items-center gap-1"><Cpu className="h-3 w-3 text-[#8b5cf6]" /> AI</span>
          </span>
        </div>
      </div>

      {/* Responsive Mobile & Tablet Interactive Patch-Bay (< xl) */}
      <div className="space-y-4 xl:hidden">
        <div className="df-card p-4">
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
          <div className="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            {systems
              .filter((s) => !selectedCapId || s.capabilities.includes(selectedCapId))
              .map((sys) => (
                <button
                  key={sys.id}
                  type="button"
                  onClick={() => handleSystemClick(sys.id)}
                  className={`cursor-pointer rounded-lg border p-3 text-left transition-colors ${
                    sys.id === activeSystem.id
                      ? 'border-[var(--accent)] bg-[var(--accent-soft)]/50'
                      : 'border-[var(--border-hairline)] bg-[var(--bg-surface)]'
                  }`}
                >
                  <div className="flex items-center justify-between gap-2">
                    <span className="truncate text-xs font-bold text-[var(--text-primary)]">{sys.name}</span>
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
                3. OUT · LIVE ARCHITECTURE MONITOR
              </p>
              <h3 className="text-base font-bold text-[var(--text-primary)]">{activeSystem.name}</h3>
            </div>
            <Badge tone="emerald">{activeSystem.metric}</Badge>
          </div>
          <div className="mt-3 flex flex-wrap gap-1.5">
            {(
              [
                { id: 'blueprint', label: 'Blueprint' },
                { id: 'flow', label: 'Signal Flow' },
                { id: 'security', label: 'Invariants' },
                { id: 'spec', label: 'Live Spec' },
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
          <div className="mt-3">
            <MonitorWireframe system={activeSystem} tab={monitorTab} />
          </div>
          <p className="mt-3 text-xs leading-relaxed text-[var(--text-secondary)]">
            {activeSystem.architectureSummary}
          </p>
        </div>
      </div>
    </section>
  );
}
