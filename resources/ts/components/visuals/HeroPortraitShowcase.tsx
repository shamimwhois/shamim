import { ShieldCheck, Sparkles, Terminal } from 'lucide-react';
import { BrandIcon } from '@/components/icon/Icons';
import { LivePulseDot } from '@/components/visuals/MotionPrimitives';
import { Badge } from '@/design-system';

export function HeroPortraitShowcase({
  imageUrl,
  authorName,
  phpVersion = '8.5',
  compact = false,
}: {
  imageUrl: string;
  authorName: string;
  phpVersion?: string;
  compact?: boolean;
}) {
  const safeSrc = imageUrl && imageUrl.trim() !== '' ? imageUrl : '/images/darkmode.webp';

  return (
    <div
      className={`df-card relative overflow-hidden border-[var(--border-strong)] ${compact ? 'p-3.5' : 'p-4 sm:p-5'}`}
      aria-label={`${authorName} portrait showcase`}
    >
      {/* Top Blueprint Telemetry Bar */}
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-2.5 font-mono text-[10.5px]">
        <span className="inline-flex items-center gap-1.5 font-semibold tracking-tight text-[var(--text-primary)]">
          <LivePulseDot />
          SHAMIM.ARCH · VISUAL IDENTITY
        </span>
        <Badge tone="neutral" className="shrink-0 whitespace-nowrap">PHP {phpVersion} · Laravel 13</Badge>
      </div>

      {/* Seamless Theme-Aware Studio Stage (Honors Transparent Portrait Alpha in Light & Dark Mode) */}
      <div className="relative overflow-hidden rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[radial-gradient(ellipse_82%_76%_at_44%_42%,#ffffff_0%,#f1efe8_70%,#e8e5dc_100%)] dark:border-white/10 dark:bg-[radial-gradient(ellipse_80%_74%_at_42%_42%,#283244_0%,#161c27_58%,#0d1118_100%)]">
        {/* Subtle Architectural Drafting Vignette */}
        <div
          aria-hidden="true"
          className="pointer-events-none absolute inset-0 opacity-40 dark:opacity-35"
          style={{
            backgroundImage:
              'linear-gradient(to right, rgba(148,163,184,0.10) 1px, transparent 1px), linear-gradient(to bottom, rgba(148,163,184,0.10) 1px, transparent 1px)',
            backgroundSize: '36px 36px',
            maskImage: 'radial-gradient(ellipse 75% 75% at 50% 45%, #000 15%, transparent 95%)',
            WebkitMaskImage: 'radial-gradient(ellipse 75% 75% at 50% 45%, #000 15%, transparent 95%)',
          }}
        />

        <img
          src={safeSrc}
          alt={`${authorName} — Principal Laravel Architect artistic portrait`}
          loading="eager"
          decoding="sync"
          fetchPriority="high"
          className={`relative z-[1] mx-auto w-full object-contain object-bottom drop-shadow-[0_12px_24px_rgba(15,23,42,0.12)] dark:drop-shadow-[0_14px_28px_rgba(0,0,0,0.5)] ${compact ? 'h-64 px-2 pt-2 sm:h-72' : 'h-80 px-2 pt-2 sm:h-96'}`}
        />

        {/* Soft Bottom Ground Scrim for High-Legibility Spec Strip */}
        <div
          aria-hidden="true"
          className="pointer-events-none absolute inset-x-0 bottom-0 z-[2] h-20 bg-gradient-to-t from-[#e8e5dc]/90 via-[#e8e5dc]/35 to-transparent dark:from-[#0d1118]/92 dark:via-[#0d1118]/45 dark:to-transparent"
        />

        {/* Refined Bottom Floating Spec Strip */}
        <div className="absolute inset-x-3 bottom-3 z-10 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)]/92 px-3 py-2 shadow-[var(--shadow-card)] backdrop-blur-md">
          <div className="flex items-center gap-2">
            <BrandIcon name="laravel" className="h-3.5 w-3.5 text-[var(--accent)]" />
            <span className="font-mono text-[11px] font-semibold text-[var(--text-primary)]">
              60M+ req/mo · 45+ shipped
            </span>
          </div>
          <span className="inline-flex items-center gap-1 font-mono text-[10.5px] font-semibold text-[var(--accent-ink)]">
            <ShieldCheck className="h-3.5 w-3.5 text-[var(--accent)]" /> Zero-Mock Core
          </span>
        </div>
      </div>

      {/* Bottom 3-Node Architecture Strip */}
      <div className="mt-3 grid grid-cols-3 gap-2 font-mono text-[10px]">
        <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-2">
          <p className="text-[var(--text-muted)]">BACKEND</p>
          <p className="mt-0.5 truncate font-semibold text-[var(--text-primary)]">Laravel 13</p>
        </div>
        <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-2">
          <p className="text-[var(--text-muted)]">AI BRAIN</p>
          <p className="mt-0.5 inline-flex items-center gap-1 truncate font-semibold text-[var(--accent)]">
            <Sparkles className="h-3 w-3 shrink-0" /> 2-Part Core
          </p>
        </div>
        <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-2">
          <p className="text-[var(--text-muted)]">QUALITY</p>
          <p className="mt-0.5 inline-flex items-center gap-1 truncate font-semibold text-[var(--text-primary)]">
            <Terminal className="h-3 w-3 shrink-0 text-[var(--accent)]" /> Lv7 · Pest
          </p>
        </div>
      </div>
    </div>
  );
}
