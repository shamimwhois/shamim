import { useId, useMemo, useState } from 'react';

export interface SplineChartPoint {
  label: string;
  shortLabel?: string;
  value: number;
  formattedValue: string;
  secondaryLabel?: string;
}

/**
 * Theme-aware, zero-dependency animated SVG area spline chart with interactive hover
 * inspection and clickable drilldown points. Honors Light & Dark semantic tokens natively.
 */
export function SplineAreaChart({
  points,
  title,
  subtitle,
  selectedIndex,
  onSelectIndex,
  height = 210,
}: {
  points: SplineChartPoint[];
  title: string;
  subtitle?: string;
  selectedIndex?: number | null;
  onSelectIndex?: (index: number) => void;
  height?: number;
}) {
  const uid = useId().replace(/:/g, '');
  const [hoverIdx, setHoverIdx] = useState<number | null>(null);

  const width = 640;
  const padX = 28;
  const padTop = 18;
  const padBottom = 30;
  const plotW = width - padX * 2;
  const plotH = height - padTop - padBottom;

  const { coords, linePath, areaPath, maxValue } = useMemo(() => {
    const safePoints = points.length > 0 ? points : [{ label: 'Now', value: 0, formattedValue: '0' }];
    const peak = Math.max(1, ...safePoints.map((p) => p.value));
    const stepX = safePoints.length > 1 ? plotW / (safePoints.length - 1) : 0;

    const computed = safePoints.map((pt, i) => ({
      x: padX + i * stepX,
      y: padTop + plotH - (pt.value / peak) * (plotH - 6),
      pt,
    }));

    if (computed.length === 1) {
      const only = computed[0]!;
      const line = `M ${padX} ${only.y.toFixed(1)} L ${(padX + plotW).toFixed(1)} ${only.y.toFixed(1)}`;
      const area = `${line} L ${(padX + plotW).toFixed(1)} ${(padTop + plotH).toFixed(1)} L ${padX} ${(padTop + plotH).toFixed(1)} Z`;
      return { coords: computed, linePath: line, areaPath: area, maxValue: peak };
    }

    // Smooth monotonic cubic Bezier spline
    let d = `M ${computed[0]!.x.toFixed(1)} ${computed[0]!.y.toFixed(1)}`;
    for (let i = 0; i < computed.length - 1; i++) {
      const curr = computed[i]!;
      const next = computed[i + 1]!;
      const midX = (curr.x + next.x) / 2;
      d += ` C ${midX.toFixed(1)} ${curr.y.toFixed(1)}, ${midX.toFixed(1)} ${next.y.toFixed(1)}, ${next.x.toFixed(1)} ${next.y.toFixed(1)}`;
    }

    const first = computed[0]!;
    const last = computed[computed.length - 1]!;
    const baseline = padTop + plotH;
    const area = `${d} L ${last.x.toFixed(1)} ${baseline.toFixed(1)} L ${first.x.toFixed(1)} ${baseline.toFixed(1)} Z`;

    return { coords: computed, linePath: d, areaPath: area, maxValue: peak };
  }, [points, plotH, plotW]);

  const activeIdx = hoverIdx ?? (typeof selectedIndex === 'number' && selectedIndex >= 0 ? selectedIndex : coords.length - 1);
  const activeCoord = coords[activeIdx] ?? coords[coords.length - 1];
  const labelInterval = points.length > 14 ? 5 : points.length > 8 ? 2 : 1;

  return (
    <div className="df-card flex min-w-0 flex-col justify-between overflow-hidden p-4 sm:p-5">
      <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0 flex-1 basis-[min(100%,14rem)]">
          <h3 className="text-sm font-bold tracking-tight text-[var(--text-primary)]">{title}</h3>
          {subtitle && <p className="mt-0.5 text-xs text-[var(--text-muted)]">{subtitle}</p>}
        </div>
        {activeCoord && (
          <div className="shrink-0 rounded-lg border border-[var(--accent-border)] bg-[var(--accent-soft)]/55 px-2.5 py-1 text-right font-mono">
            <p className="text-[10px] uppercase text-[var(--text-muted)]">{activeCoord.pt.label}</p>
            <p className="text-xs font-bold tabular-nums text-[var(--accent-ink)]">
              {activeCoord.pt.formattedValue}
              {activeCoord.pt.secondaryLabel ? (
                <span className="ml-1.5 font-normal text-[var(--text-secondary)]">({activeCoord.pt.secondaryLabel})</span>
              ) : null}
            </p>
          </div>
        )}
      </div>

      <div className="relative w-full overflow-hidden">
        <svg
          viewBox={`0 0 ${width} ${height}`}
          className="h-auto w-full select-none"
          role="img"
          aria-label={title}
          onMouseLeave={() => setHoverIdx(null)}
        >
          <defs>
            <linearGradient id={`area-${uid}`} x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stopColor="var(--accent)" stopOpacity="0.28" />
              <stop offset="100%" stopColor="var(--accent)" stopOpacity="0.01" />
            </linearGradient>
          </defs>

          {/* Subtle Horizontal Reference Lines */}
          {[0, 0.33, 0.66, 1].map((ratio) => {
            const y = padTop + plotH * ratio;
            return (
              <line
                key={ratio}
                x1={padX}
                y1={y}
                x2={width - padX}
                y2={y}
                stroke="var(--border-hairline)"
                strokeWidth="1"
                strokeDasharray={ratio === 1 ? undefined : '3 4'}
              />
            );
          })}

          {/* Translucent Gradient Area */}
          <path d={areaPath} fill={`url(#area-${uid})`} />

          {/* Animated Draw-In Spline Line */}
          <path
            d={linePath}
            fill="none"
            stroke="var(--accent)"
            strokeWidth="2.4"
            strokeLinecap="round"
            strokeLinejoin="round"
            className="df-chart-line"
          />

          {/* Active Crosshair */}
          {activeCoord && (
            <line
              x1={activeCoord.x}
              y1={padTop}
              x2={activeCoord.x}
              y2={padTop + plotH}
              stroke="var(--accent)"
              strokeOpacity="0.32"
              strokeWidth="1"
              strokeDasharray="3 3"
            />
          )}

          {/* Interactive Data Nodes */}
          {coords.map((c, idx) => {
            const isSelected = selectedIndex === idx;
            const isHovered = activeIdx === idx;
            const showDot = isSelected || isHovered || points.length <= 12;
            return (
              <g
                key={`${c.pt.label}-${idx}`}
                className={onSelectIndex ? 'cursor-pointer' : undefined}
                onMouseEnter={() => setHoverIdx(idx)}
                onClick={() => onSelectIndex?.(idx)}
              >
                {/* Generous invisible hit area */}
                <rect
                  x={c.x - Math.max(8, plotW / Math.max(1, coords.length) / 2)}
                  y={padTop}
                  width={Math.max(16, plotW / Math.max(1, coords.length))}
                  height={plotH + 14}
                  fill="transparent"
                />
                {showDot && (
                  <>
                    {(isHovered || isSelected) && (
                      <circle cx={c.x} cy={c.y} r="7" fill="var(--accent)" fillOpacity="0.2" />
                    )}
                    <circle
                      cx={c.x}
                      cy={c.y}
                      r={isHovered || isSelected ? '4.2' : '2.8'}
                      fill={isSelected || isHovered ? 'var(--accent)' : 'var(--bg-surface)'}
                      stroke="var(--accent)"
                      strokeWidth="2"
                    />
                  </>
                )}
                {(idx % labelInterval === 0 || idx === coords.length - 1) && (
                  <text
                    x={c.x}
                    y={height - 8}
                    textAnchor={idx === 0 ? 'start' : idx === coords.length - 1 ? 'end' : 'middle'}
                    fill={isHovered || isSelected ? 'var(--accent)' : 'var(--text-muted)'}
                    fontSize="9.5"
                    fontFamily="var(--font-mono)"
                    fontWeight={isHovered || isSelected ? '700' : '400'}
                  >
                    {c.pt.shortLabel ?? c.pt.label}
                  </text>
                )}
              </g>
            );
          })}

          {maxValue <= 1 && points.every((p) => p.value === 0) && (
            <text
              x={width / 2}
              y={padTop + plotH / 2}
              textAnchor="middle"
              fill="var(--text-muted)"
              fontSize="10.5"
              fontFamily="var(--font-mono)"
            >
              No settled activity in this window yet — chart updates live on payment settlement
            </text>
          )}
        </svg>
      </div>
    </div>
  );
}
