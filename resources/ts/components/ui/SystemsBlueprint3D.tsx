import { Cpu, Database, Layers, ShieldCheck } from 'lucide-react';

export function SystemsBlueprint3D({ phpVersion = '8.5' }: { phpVersion?: string }) {
  return (
    <div className="blueprint-stage mx-auto w-full max-w-md py-4 select-none" aria-label="v3 System Architecture Blueprint">
      <div className="blueprint-stack space-y-3.5">
        {/* Layer 1: React 19 + TypeScript SPA */}
        <div className="blueprint-layer blueprint-layer-top df-card p-4">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2">
              <Layers className="h-4 w-4 text-[var(--accent)]" />
              <span className="font-mono text-xs font-semibold tracking-wide uppercase text-[var(--text-primary)]">
                Presentation · React 19 + TS
              </span>
            </div>
            <span className="font-mono text-[11px] text-[var(--accent)]">strict · Vite 8</span>
          </div>
          <p className="mt-1.5 text-xs text-[var(--text-secondary)]">
            Code-split SPA routes, typed Sanctum fetch client, Tailwind CSS v4 design tokens, zero-FOUC dark/light theme.
          </p>
        </div>

        {/* Layer 2: Laravel 13 + PHP 8.5 JSON REST API */}
        <div className="blueprint-layer blueprint-layer-mid df-card p-4">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2">
              <Cpu className="h-4 w-4 text-[var(--accent)]" />
              <span className="font-mono text-xs font-semibold tracking-wide uppercase text-[var(--text-primary)]">
                API Core · Laravel 13 / PHP {phpVersion}
              </span>
            </div>
            <span className="font-mono text-[11px] text-[var(--amber-ink)]">/api/v1/*</span>
          </div>
          <p className="mt-1.5 text-xs text-[var(--text-secondary)]">
            Sanctum stateful SPA + Bearer tokens, Action classes, PHPStan Level 7, Argon2id, enum RBAC, CSP headers.
          </p>
        </div>

        {/* Layer 3: Real Payments, Indexed Data & Atomic CD */}
        <div className="blueprint-layer df-card p-4">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2">
              <Database className="h-4 w-4 text-[var(--accent)]" />
              <span className="font-mono text-xs font-semibold tracking-wide uppercase text-[var(--text-primary)]">
                Data · Payments · Atomic CD
              </span>
            </div>
            <span className="inline-flex items-center gap-1 font-mono text-[11px] text-[var(--text-muted)]">
              <ShieldCheck className="h-3.5 w-3.5 text-[var(--accent)]" />
              Zero Mock
            </span>
          </div>
          <p className="mt-1.5 text-xs text-[var(--text-secondary)]">
            Stripe · SSLCommerz · bKash · Nagad · Manual (encrypted live credentials), composite SQL indexes, Hostinger atomic swap.
          </p>
        </div>
      </div>
    </div>
  );
}
