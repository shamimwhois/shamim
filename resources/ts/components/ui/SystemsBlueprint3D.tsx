import { useState } from 'react';
import { BrainCircuit, ShieldCheck } from 'lucide-react';
import { BrandIcon } from '@/components/icon/Icons';

interface StackLayer {
  id: string;
  tier: string;
  title: string;
  tag: string;
  summary: string;
  invariants: string;
  icon: 'react' | 'laravel' | 'ai' | 'mysql';
  layerClass: string;
}

export function SystemsBlueprint3D({ phpVersion = '8.5' }: { phpVersion?: string }) {
  const [activeId, setActiveId] = useState<string>('api');

  const layers: StackLayer[] = [
    {
      id: 'ui',
      tier: 'L4 · PRESENTATION',
      title: 'React 19 + TypeScript SPA',
      tag: 'Vite 8',
      summary: 'Code-split SPA routes, typed Sanctum fetch client, 6 dual-axis theme presets, zero-FOUC dark/light switch.',
      invariants: 'Zero horizontal overflow · WCAG AA contrast · Lazy route chunks · Ctrl+K command palette',
      icon: 'react',
      layerClass: 'blueprint-layer-top',
    },
    {
      id: 'api',
      tier: 'L3 · APPLICATION CORE',
      title: `Laravel 13 · PHP ${phpVersion}`,
      tag: '/api/v1/*',
      summary: 'Sanctum stateful SPA + Bearer tokens, Action classes, PHPStan Level 7, Argon2id, live RBAC & audit logs.',
      invariants: 'Strict types · FormRequest validation · Policy gates · preventLazyLoading() · RFC 7807 errors',
      icon: 'laravel',
      layerClass: 'blueprint-layer-mid',
    },
    {
      id: 'ai',
      tier: 'L2 · AUTONOMOUS AI BRAIN',
      title: '2-Part Intake + Support · MCP',
      tag: 'Multi-LLM',
      summary: 'Autonomous 5-step project scoping, IDOR-safe order lookup, multi-LLM registry & two-way Telegram bridge.',
      invariants: 'Zero-key autonomous fallback · Explicit Telegram consent · JSON-RPC 2.0 MCP tools',
      icon: 'ai',
      layerClass: 'blueprint-layer-mid',
    },
    {
      id: 'data',
      tier: 'L1 · DATA & REAL PAYMENTS',
      title: 'MySQL + 5 Zero-Mock Gateways',
      tag: 'Zero Mock',
      summary: 'Stripe · SSLCommerz · bKash · Nagad · Manual (encrypted credentials), covering SQL indexes & atomic locks.',
      invariants: 'AES-256 credential vault · HMAC/RSA-2048 verify · Pessimistic row locking · Immutable invoices',
      icon: 'mysql',
      layerClass: '',
    },
  ];

  const activeLayer = layers.find((l) => l.id === activeId) ?? layers[0]!;

  return (
    <div className="mx-auto w-full max-w-md py-2" aria-label="Interactive 4-Layer 3D System Architecture Blueprint">
      <div className="blueprint-stage select-none">
        <div className="blueprint-stack space-y-2.5">
          {layers.map((layer) => {
            const isSelected = layer.id === activeLayer.id;
            return (
              <button
                key={layer.id}
                type="button"
                onClick={() => setActiveId(layer.id)}
                className={`blueprint-layer ${layer.layerClass} df-card block w-full cursor-pointer p-3.5 text-left transition-colors ${
                  isSelected
                    ? 'border-[var(--accent)] ring-1 ring-[var(--accent)]'
                    : 'hover:border-[var(--border-strong)]'
                }`}
              >
                <div className="flex items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    {layer.icon === 'ai' ? (
                      <BrainCircuit className="h-4 w-4 shrink-0 text-[var(--accent)]" />
                    ) : (
                      <BrandIcon name={layer.icon} className="h-4 w-4 shrink-0 text-[var(--accent)]" />
                    )}
                    <span className="font-mono text-[11px] font-bold tracking-wide uppercase text-[var(--text-primary)]">
                      {layer.title}
                    </span>
                  </div>
                  <span className="inline-flex items-center gap-1 font-mono text-[10.5px] font-semibold text-[var(--accent)]">
                    {layer.icon === 'mysql' && <ShieldCheck className="h-3 w-3" />}
                    {layer.tag}
                  </span>
                </div>
                <p className="mt-1 text-xs leading-snug text-[var(--text-secondary)]">{layer.summary}</p>
              </button>
            );
          })}
        </div>
      </div>

      {/* Live Selected Layer Invariant Inspector */}
      <div
        key={activeLayer.id}
        className="df-fade-slide mt-4 rounded-[var(--radius-control)] border border-[var(--accent-border)] bg-[var(--accent-soft)]/55 px-3.5 py-2.5 font-mono text-[11px]"
      >
        <div className="flex items-center justify-between gap-2">
          <span className="font-bold text-[var(--accent-ink)]">{activeLayer.tier}</span>
          <span className="text-[10px] text-[var(--text-muted)]">Click layers to inspect</span>
        </div>
        <p className="mt-1 leading-relaxed text-[var(--text-primary)]">{activeLayer.invariants}</p>
      </div>
    </div>
  );
}
