import {
  ArrowRight,
  BrainCircuit,
  ClipboardCheck,
  FileDown,
  Globe,
  Headphones,
  Layers,
  Mail,
  MapPin,
  Radio,
} from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { Badge, Button, ButtonLink, SystemsBlueprint3D } from '@/design-system';
import { HeroPortraitShowcase } from '@/components/visuals/HeroPortraitShowcase';
import { AnimatedCounter, LivePulseDot } from '@/components/visuals/MotionPrimitives';
import type { PortfolioPayload } from '@/types/api';

interface HeroVariantProps {
  author: PortfolioPayload['author'];
  stats: PortfolioPayload['stats'];
  phpVersion: string;
  heroImageUrl: string;
}

function HeroMetaStrip({ author }: { author: PortfolioPayload['author'] }) {
  return (
    <div className="mb-5 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-[var(--border-hairline)] pb-4 text-xs text-[var(--text-secondary)]">
      <span className="inline-flex items-center gap-2 font-mono font-semibold text-[var(--accent)]">
        <LivePulseDot />
        {author.availability_text}
      </span>
      <span className="text-[var(--border-strong)]" aria-hidden="true">/</span>
      <span className="inline-flex items-center gap-1 font-mono text-[11px] text-[var(--text-muted)]">
        <MapPin className="h-3.5 w-3.5" /> {author.location}
      </span>
      <span className="inline-flex items-center gap-1 font-mono text-[11px] text-[var(--text-muted)]">
        <Globe className="h-3.5 w-3.5" /> {author.work_preference}
      </span>
    </div>
  );
}

function HeroActionRow({ author }: { author: PortfolioPayload['author'] }) {
  const { openAiBrain } = useApp();

  return (
    <div className="mt-7 flex flex-wrap items-center gap-3">
      <Button
        type="button"
        size="lg"
        variant="primary"
        onClick={() =>
          openAiBrain({
            mode: 'discovery',
            prompt: 'What project do I need? Help me plan my project step by step.',
          })
        }
      >
        <BrainCircuit className="h-4 w-4" /> Plan Project with AI Brain
      </Button>

      <ButtonLink href="#hire-me" size="lg" variant="secondary">
        <Mail className="h-4 w-4" /> Direct Inquiry
      </ButtonLink>

      {author.cv_action.visible && (
        author.cv_action.mode === 'resume' ? (
          <ButtonLink to="/resume" size="lg" variant="secondary">
            <FileDown className="h-4 w-4" /> {author.cv_action.label}
          </ButtonLink>
        ) : (
          <ButtonLink href={author.cv_action.url} external={author.cv_action.external} size="lg" variant="secondary">
            <FileDown className="h-4 w-4" /> {author.cv_action.label}
          </ButtonLink>
        )
      )}

      <ButtonLink to="/marketplace" size="lg" variant="ghost">
        Explore Packages <ArrowRight className="h-4 w-4" />
      </ButtonLink>
    </div>
  );
}

/**
 * Layout 1 & Layout 2 Hero: Executive Identity + Shamim's Restored Polygonal Portrait Showcase.
 * `compact` tunes height for Patch-Bay Studio so the interactive mindmap begins immediately below the fold.
 */
export function PortraitHeroSection({
  author,
  stats,
  phpVersion,
  heroImageUrl,
  compact = false,
}: HeroVariantProps & { compact?: boolean }) {
  return (
    <section className={`grid items-center gap-10 lg:grid-cols-12 ${compact ? 'py-12 lg:py-16' : 'py-14 lg:py-22'}`}>
      <div className="lg:col-span-7">
        <HeroMetaStrip author={author} />

        <h1 className="text-4xl font-bold tracking-[-0.03em] text-[var(--text-primary)] sm:text-5xl lg:text-[3.4rem] lg:leading-[1.06]">
          {author.name}
        </h1>
        <p className="mt-3 font-mono text-sm font-medium tracking-tight text-[var(--text-secondary)]">
          <span className="text-[var(--text-primary)]">{author.role}</span>
          <span className="mx-2 text-[var(--border-strong)]">·</span>
          <span className="text-[var(--accent)]">{author.years_of_experience}+ Years</span>
        </p>
        <p className="mt-4 max-w-2xl text-base leading-relaxed text-[var(--text-secondary)] sm:text-lg">
          {author.tagline}
        </p>

        <HeroActionRow author={author} />

        <div className="mt-10 grid grid-cols-2 gap-5 border-t border-[var(--border-hairline)] pt-6 sm:grid-cols-4">
          {stats.map((stat) => (
            <div key={stat.label}>
              <p className="font-mono text-2xl font-bold tracking-tight text-[var(--text-primary)]">
                <AnimatedCounter value={stat.value} />
              </p>
              <p className="mt-1 text-xs leading-snug text-[var(--text-muted)]">{stat.label}</p>
            </div>
          ))}
        </div>
      </div>

      <div className="lg:col-span-5">
        <HeroPortraitShowcase
          imageUrl={heroImageUrl}
          authorName={author.name}
          phpVersion={phpVersion}
          compact={compact}
        />
      </div>
    </section>
  );
}

/**
 * Layout 4 Hero: Asymmetric Bento Command Matrix combining Portrait Identity, Live KPIs,
 * Interactive 4-Layer 3D Stack, and Direct 2-Part AI Brain Launchers.
 */
export function BentoCommandHero({ author, stats, phpVersion, heroImageUrl }: HeroVariantProps) {
  const { openAiBrain } = useApp();

  return (
    <section className="space-y-4 py-10 lg:py-14">
      <div className="grid gap-4 lg:grid-cols-12">
        {/* Main Identity Command Card */}
        <div className="df-card flex flex-col justify-between p-6 sm:p-8 lg:col-span-7">
          <div>
            <HeroMetaStrip author={author} />
            <div className="flex flex-wrap items-center gap-2">
              <Badge tone="emerald">
                <Radio className="h-3 w-3" /> Bento Command Studio
              </Badge>
              <Badge>
                <Layers className="h-3 w-3 text-[var(--accent)]" /> PHP {phpVersion} · Laravel 13
              </Badge>
            </div>
            <h1 className="mt-4 text-3xl font-bold tracking-[-0.03em] text-[var(--text-primary)] sm:text-5xl lg:leading-[1.06]">
              {author.name}
            </h1>
            <p className="mt-2 font-mono text-sm font-medium text-[var(--text-secondary)]">
              <span className="text-[var(--text-primary)]">{author.role}</span>
              <span className="mx-2 text-[var(--border-strong)]">·</span>
              <span className="text-[var(--accent)]">{author.years_of_experience}+ Years</span>
            </p>
            <p className="mt-3.5 max-w-xl text-sm leading-relaxed text-[var(--text-secondary)] sm:text-base">
              {author.tagline}
            </p>
          </div>
          <HeroActionRow author={author} />
        </div>

        {/* Visual Portrait Showcase Bento Tile */}
        <div className="lg:col-span-5">
          <HeroPortraitShowcase
            imageUrl={heroImageUrl}
            authorName={author.name}
            phpVersion={phpVersion}
            compact
          />
        </div>
      </div>

      {/* Bottom Asymmetric Bento Row: KPI Matrix + 2-Part AI Brain Quick Cards + 3D Stack */}
      <div className="grid gap-4 lg:grid-cols-12">
        <div className="grid grid-cols-2 gap-3 lg:col-span-5">
          {stats.slice(0, 4).map((stat) => (
            <div key={stat.label} className="df-card flex flex-col justify-between p-4">
              <span className="font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">Telemetry</span>
              <div className="mt-3">
                <p className="font-mono text-2xl font-bold text-[var(--text-primary)]">
                  <AnimatedCounter value={stat.value} />
                </p>
                <p className="mt-1 text-xs leading-snug text-[var(--text-secondary)]">{stat.label}</p>
              </div>
            </div>
          ))}

          {/* Direct 2-Part AI Brain Launchers */}
          <button
            type="button"
            onClick={() =>
              openAiBrain({
                mode: 'discovery',
                prompt: 'What project do I need? Guide me step by step.',
              })
            }
            className="df-card df-card-hover col-span-1 flex cursor-pointer flex-col justify-between border-[var(--accent-border)] bg-[var(--accent-soft)]/50 p-4 text-left"
          >
            <ClipboardCheck className="h-4 w-4 text-[var(--accent)]" />
            <div className="mt-3">
              <p className="font-mono text-[10px] font-bold uppercase text-[var(--accent)]">Brain Part 01</p>
              <p className="mt-0.5 text-xs font-bold text-[var(--text-primary)]">Auto Project Intake</p>
            </div>
          </button>

          <button
            type="button"
            onClick={() =>
              openAiBrain({
                mode: 'support',
                prompt: 'I need customer support with orders, payments, or packages.',
              })
            }
            className="df-card df-card-hover col-span-1 flex cursor-pointer flex-col justify-between p-4 text-left"
          >
            <Headphones className="h-4 w-4 text-[var(--accent)]" />
            <div className="mt-3">
              <p className="font-mono text-[10px] font-bold uppercase text-[var(--text-muted)]">Brain Part 02</p>
              <p className="mt-0.5 text-xs font-bold text-[var(--text-primary)]">24/7 Client Support</p>
            </div>
          </button>
        </div>

        <div className="df-card p-5 lg:col-span-7">
          <div className="mb-2 flex items-center justify-between">
            <span className="font-mono text-[10.5px] font-bold uppercase tracking-wider text-[var(--accent)]">
              Interactive 4-Layer Architecture Stack
            </span>
            <span className="font-mono text-[10px] text-[var(--text-muted)]">Click any tier</span>
          </div>
          <SystemsBlueprint3D phpVersion={phpVersion} />
        </div>
      </div>
    </section>
  );
}
