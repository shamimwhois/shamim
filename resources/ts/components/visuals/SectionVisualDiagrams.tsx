/**
 * Animated, data-grounded visual micro-diagrams for portfolio sections so every
 * engineering discipline (Architecture ROI, 30/60/90 Workflow, CI Standards)
 * communicates visually at a glance with real-life GPU-friendly motion.
 */

export function RoiMiniDiagram({ variant }: { variant: number }) {
  const mode = variant % 4;

  // 0: Layered Domain Architecture Schematic with Flowing Signal Dashes
  if (mode === 0) {
    return (
      <svg viewBox="0 0 280 62" className="h-14 w-full" aria-hidden="true">
        <rect x="2" y="10" width="76" height="42" rx="6" fill="var(--bg-surface)" stroke="var(--accent)" strokeWidth="1.4" />
        <text x="40" y="29" textAnchor="middle" fill="var(--text-primary)" fontSize="8.5" fontFamily="var(--font-mono)" fontWeight="600">API / SPA</text>
        <text x="40" y="42" textAnchor="middle" fill="var(--text-muted)" fontSize="7" fontFamily="var(--font-mono)">DTO + Auth</text>

        <path d="M 78 31 L 100 31" stroke="var(--accent)" strokeWidth="1.8" className="df-signal-flow" />
        <polygon points="97,27 103,31 97,35" fill="var(--accent)" />

        <rect x="104" y="10" width="76" height="42" rx="6" fill="var(--accent-soft)" stroke="var(--accent)" strokeWidth="1.4" />
        <text x="142" y="29" textAnchor="middle" fill="var(--accent-ink)" fontSize="8.5" fontFamily="var(--font-mono)" fontWeight="700">ACTIONS</text>
        <text x="142" y="42" textAnchor="middle" fill="var(--accent-ink)" fontSize="7" fontFamily="var(--font-mono)">Domain Rules</text>

        <path d="M 180 31 L 202 31" stroke="var(--accent)" strokeWidth="1.8" className="df-signal-flow" />
        <polygon points="199,27 205,31 199,35" fill="var(--accent)" />

        <rect x="206" y="10" width="72" height="42" rx="6" fill="var(--bg-surface)" stroke="var(--border-strong)" strokeWidth="1.2" />
        <text x="242" y="29" textAnchor="middle" fill="var(--text-primary)" fontSize="8.5" fontFamily="var(--font-mono)" fontWeight="600">INDEXED DB</text>
        <text x="242" y="42" textAnchor="middle" fill="var(--text-muted)" fontSize="7" fontFamily="var(--font-mono)">Zero N+1</text>
      </svg>
    );
  }

  // 1: Animated Latency Reduction Telemetry Bar Chart (840ms -> 190ms)
  if (mode === 1) {
    return (
      <svg viewBox="0 0 280 62" className="h-14 w-full" aria-hidden="true">
        <text x="2" y="18" fill="var(--text-muted)" fontSize="8" fontFamily="var(--font-mono)">BEFORE · LEGACY p95</text>
        <text x="278" y="18" textAnchor="end" fill="var(--text-muted)" fontSize="8" fontFamily="var(--font-mono)">840 ms</text>
        <rect x="2" y="23" width="276" height="8" rx="4" fill="var(--bg-surface)" />
        <rect x="2" y="23" width="236" height="8" rx="4" fill="var(--border-strong)" className="df-bar-grow" />

        <text x="2" y="45" fill="var(--accent)" fontSize="8" fontFamily="var(--font-mono)" fontWeight="700">AFTER · COVERING INDEX</text>
        <text x="278" y="45" textAnchor="end" fill="var(--accent)" fontSize="8" fontFamily="var(--font-mono)" fontWeight="700">190 ms (-77%)</text>
        <rect x="2" y="50" width="276" height="8" rx="4" fill="var(--bg-surface)" />
        <rect x="2" y="50" width="64" height="8" rx="4" fill="var(--accent)" className="df-bar-grow" style={{ animationDelay: '180ms' }} />
      </svg>
    );
  }

  // 2: Animated Payment & Zero-Trust Verification Pipeline
  if (mode === 2) {
    return (
      <svg viewBox="0 0 280 62" className="h-14 w-full" aria-hidden="true">
        {[
          { x: 2, t: 'HMAC/RSA', sub: 'Verify' },
          { x: 74, t: 'ROW LOCK', sub: 'TX Safe' },
          { x: 146, t: 'LEDGER', sub: 'Idempotent' },
          { x: 218, t: 'INVOICE', sub: 'Signed PDF' },
        ].map((box, i) => (
          <g key={box.t}>
            <rect
              x={box.x}
              y="12"
              width="60"
              height="38"
              rx="6"
              fill={i === 2 ? 'var(--accent-soft)' : 'var(--bg-surface)'}
              stroke={i === 2 ? 'var(--accent)' : 'var(--border-strong)'}
              strokeWidth="1.2"
            />
            <text
              x={box.x + 30}
              y="28"
              textAnchor="middle"
              fill={i === 2 ? 'var(--accent-ink)' : 'var(--text-primary)'}
              fontSize="7.5"
              fontFamily="var(--font-mono)"
              fontWeight="700"
            >
              {box.t}
            </text>
            <text
              x={box.x + 30}
              y="40"
              textAnchor="middle"
              fill="var(--text-muted)"
              fontSize="6.8"
              fontFamily="var(--font-mono)"
            >
              {box.sub}
            </text>
            {i < 3 && (
              <line
                x1={box.x + 60}
                y1="31"
                x2={box.x + 74}
                y2="31"
                stroke="var(--accent)"
                strokeWidth="1.6"
                className="df-signal-flow"
              />
            )}
          </g>
        ))}
      </svg>
    );
  }

  // 3: Animated CI Quality & Static Analysis Gate Pipeline
  return (
    <svg viewBox="0 0 280 62" className="h-14 w-full" aria-hidden="true">
      <path id="ci-gate-track" d="M 36 31 L 244 31" stroke="var(--border-strong)" strokeWidth="2" className="df-signal-flow" />
      <circle r="3" fill="var(--accent)">
        <animateMotion dur="2.6s" repeatCount="indefinite">
          <mpath href="#ci-gate-track" />
        </animateMotion>
      </circle>
      {[
        { cx: 36, label: 'PINT' },
        { cx: 106, label: 'STAN Lv7' },
        { cx: 176, label: 'PEST CI' },
        { cx: 244, label: 'DEPLOY' },
      ].map((gate, idx) => (
        <g key={gate.label}>
          <circle
            cx={gate.cx}
            cy="31"
            r="14"
            fill={idx === 3 ? 'var(--accent)' : 'var(--bg-surface)'}
            stroke="var(--accent)"
            strokeWidth="1.8"
          />
          <text
            x={gate.cx}
            y="34"
            textAnchor="middle"
            fill={idx === 3 ? 'var(--accent-fg)' : 'var(--text-primary)'}
            fontSize="7"
            fontFamily="var(--font-mono)"
            fontWeight="700"
          >
            0{idx + 1}
          </text>
          <text
            x={gate.cx}
            y="57"
            textAnchor="middle"
            fill="var(--text-muted)"
            fontSize="7.5"
            fontFamily="var(--font-mono)"
            fontWeight="600"
          >
            {gate.label}
          </text>
        </g>
      ))}
    </svg>
  );
}

export function WorkflowProgressionBar({ count }: { count: number }) {
  const steps = Math.max(2, Math.min(count, 4));
  return (
    <div className="mb-6 hidden items-center lg:flex" aria-hidden="true">
      {Array.from({ length: steps }).map((_, idx) => (
        <div key={idx} className="flex flex-1 items-center">
          <div className="flex items-center gap-2 rounded-full border border-[var(--accent-border)] bg-[var(--accent-soft)] px-3 py-1 font-mono text-[11px] font-bold text-[var(--accent-ink)]">
            <span className="h-2 w-2 rounded-full bg-[var(--accent)]" />
            DAY {idx === 0 ? '01–30' : idx === 1 ? '31–60' : '61–90'}
          </div>
          {idx < steps - 1 && (
            <div className="mx-3 h-0.5 flex-1 overflow-hidden bg-[var(--border-hairline)]">
              <div className="df-bar-grow h-full w-full bg-[var(--accent)]/65" style={{ animationDelay: `${idx * 180}ms` }} />
            </div>
          )}
        </div>
      ))}
    </div>
  );
}

export function StandardsPipelineHeader() {
  return (
    <div className="mb-5 hidden overflow-hidden rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-5 py-3 lg:block">
      <div className="flex items-center justify-between gap-2 font-mono text-[11px]">
        {[
          { code: 'GATE 01', label: 'PHP 8.5 + Laravel 13 Strict Types' },
          { code: 'GATE 02', label: 'PHPStan Lv7 + Pint + Strict TS' },
          { code: 'GATE 03', label: 'Zero-Trust CSP / RBAC / SSRF' },
          { code: 'GATE 04', label: 'Zero-N+1 SQL + Pest Verified' },
        ].map((g, i) => (
          <div key={g.code} className="flex items-center gap-2">
            <span className="inline-flex h-5 w-5 items-center justify-center rounded-full bg-[var(--accent)] text-[10px] font-bold text-[var(--accent-fg)]">
              {i + 1}
            </span>
            <div>
              <span className="text-[9.5px] text-[var(--accent)]">{g.code}</span>
              <p className="text-[11px] font-semibold text-[var(--text-primary)]">{g.label}</p>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
