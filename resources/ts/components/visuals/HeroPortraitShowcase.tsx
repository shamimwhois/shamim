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
        <span className="inline-flex items-center gap-1.5 font-semibold text-[var(--text-primary)]">
          <LivePulseDot />
          SHAMIM.ARCH · VISUAL IDENTITY
        </span>
        <Badge tone="emerald" className="shrink-0 whitespace-nowrap">PHP {phpVersion} · Laravel 13</Badge>
      </div>

      {/* Layered Studio Art Frame (Vibrant & Clean in Both Light & Dark Modes) */}
      <div className="relative overflow-hidden rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[#f4f3ef] dark:border-[var(--border-strong)]">
        {/* Corner Registration Marks */}
        <span className="pointer-events-none absolute top-2.5 left-2.5 z-10 h-3.5 w-3.5 border-t-2 border-l-2 border-[var(--accent)]" />
        <span className="pointer-events-none absolute top-2.5 right-2.5 z-10 h-3.5 w-3.5 border-t-2 border-r-2 border-[var(--accent)]" />
        <span className="pointer-events-none absolute bottom-2.5 left-2.5 z-10 h-3.5 w-3.5 border-b-2 border-l-2 border-[var(--accent)]" />
        <span className="pointer-events-none absolute right-2.5 bottom-2.5 z-10 h-3.5 w-3.5 border-r-2 border-b-2 border-[var(--accent)]" />

        <img
          src={safeSrc}
          alt={`${authorName} — Principal Laravel Architect artistic portrait`}
          loading="eager"
          decoding="sync"
          fetchPriority="high"
          className={`mx-auto w-full object-cover object-top ${compact ? 'h-64 sm:h-72' : 'h-80 sm:h-96'}`}
        />

        {/* Subtle Bottom Floating Spec Strip (Semantic Surface, High Contrast) */}
        <div className="absolute inset-x-3 bottom-3 z-10 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)]/95 px-3 py-2 shadow-[var(--shadow-card)] backdrop-blur-sm">
          <div className="flex items-center gap-2">
            <BrandIcon name="laravel" className="h-3.5 w-3.5 text-[var(--accent)]" />
            <span className="font-mono text-[11px] font-semibold text-[var(--text-primary)]">
              60M+ req/mo · 45+ shipped
            </span>
          </div>
          <span className="inline-flex items-center gap-1 font-mono text-[10.5px] font-semibold text-[var(--accent)]">
            <ShieldCheck className="h-3.5 w-3.5" /> Zero-Mock Core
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
