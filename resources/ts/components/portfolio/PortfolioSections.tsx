import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight,
  ArrowUpRight,
  BookOpen,
  BrainCircuit,
  Briefcase,
  CheckCircle2,
  Clock,
  Compass,
  Cpu,
  Download,
  ExternalLink,
  FileDown,
  FolderGit2,
  Globe,
  HelpCircle,
  Mail,
  MapPin,
  Minus,
  Package,
  Plus,
  Send,
  ShieldCheck,
  Smartphone,
  TrendingUp,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useResource } from '@/shared/hooks/useAsync';
import { BrandIcon, CapabilityIcon, resolveTechBrandKey } from '@/components/icon/Icons';
import { AnimatedCounter, LivePulseDot, ScrollReveal } from '@/components/visuals/MotionPrimitives';
import {
  RoiMiniDiagram,
  StandardsPipelineHeader,
  WorkflowProgressionBar,
} from '@/components/visuals/SectionVisualDiagrams';
import {
  Alert,
  Badge,
  Button,
  ButtonLink,
  Field,
  SectionHeader,
  SystemsBlueprint3D,
  formatDate,
} from '@/design-system';
import type {
  EngagementModelItem,
  HiringRoleItem,
  MobileReleaseCatalog,
  PortfolioHighlightItem,
  PortfolioPayload,
  PostSummary,
  Product,
} from '@/types/api';

export function HeroSection({
  author,
  stats,
  phpVersion,
}: {
  author: PortfolioPayload['author'];
  stats: PortfolioPayload['stats'];
  phpVersion: string;
}) {
  const { openAiBrain } = useApp();

  return (
    <section className="grid items-center gap-12 py-16 lg:grid-cols-12 lg:py-24">
      <div className="lg:col-span-7">
        <div className="mb-6 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-[var(--border-hairline)] pb-4 text-xs text-[var(--text-secondary)]">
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

        <h1 className="text-4xl font-bold tracking-[-0.03em] text-[var(--text-primary)] sm:text-5xl lg:text-[3.5rem] lg:leading-[1.06]">
          {author.name}
        </h1>
        <p className="mt-3 font-mono text-sm font-medium tracking-tight text-[var(--text-secondary)]">
          <span className="text-[var(--text-primary)]">{author.role}</span>
          <span className="mx-2 text-[var(--border-strong)]">·</span>
          <span className="text-[var(--accent)]">{author.years_of_experience}+ Years</span>
        </p>
        <p className="mt-5 max-w-2xl text-base leading-relaxed text-[var(--text-secondary)] sm:text-lg">
          {author.tagline}
        </p>

        <div className="mt-8 flex flex-wrap items-center gap-3">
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

        <div className="mt-12 grid grid-cols-2 gap-6 border-t border-[var(--border-hairline)] pt-7 sm:grid-cols-4">
          {stats.map((stat) => (
            <div key={stat.label}>
              <p className="font-mono text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-[1.7rem]">
                <AnimatedCounter value={stat.value} />
              </p>
              <p className="mt-1 text-xs leading-snug text-[var(--text-muted)]">{stat.label}</p>
            </div>
          ))}
        </div>
      </div>

      <div className="lg:col-span-5">
        <SystemsBlueprint3D phpVersion={phpVersion} />
      </div>
    </section>
  );
}

export function WhyHireMeSection({ items }: { items: PortfolioHighlightItem[] }) {
  if (items.length === 0) return null;

  return (
    <section className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Executive Engineering ROI"
        icon={<TrendingUp className="h-3.5 w-3.5" />}
        title="Why Engineering Leaders Hire Me"
        description="Fifteen years of hands-on Laravel, PHP, MySQL, and TypeScript systems architecture focused on measurable delivery speed and risk elimination."
      />
      <div className="grid gap-5 md:grid-cols-2">
        {items.map((item, idx) => (
          <ScrollReveal key={item.id} delayMs={idx * 70} className="h-full">
            <div className="df-card df-card-hover flex h-full flex-col justify-between p-6">
              <div>
                <div className="flex items-center justify-between gap-2">
                  {item.badge && <Badge tone="emerald">{item.badge}</Badge>}
                  {item.metric && <span className="font-mono text-xs font-semibold text-[var(--accent)]">{item.metric}</span>}
                </div>
                <div className="mt-4 rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/75 px-3 py-2">
                  <RoiMiniDiagram variant={idx} />
                </div>
                <h3 className="mt-4 text-lg font-bold tracking-tight text-[var(--text-primary)]">{item.title}</h3>
                {item.subtitle && <p className="mt-0.5 font-mono text-xs text-[var(--text-muted)]">{item.subtitle}</p>}
                <p className="mt-2.5 text-sm leading-relaxed text-[var(--text-secondary)]">{item.summary}</p>
              </div>
              {item.details && (
                <p className="mt-4 border-t border-[var(--border-hairline)] pt-3 text-xs leading-relaxed text-[var(--text-muted)]">
                  {item.details}
                </p>
              )}
            </div>
          </ScrollReveal>
        ))}
      </div>
    </section>
  );
}

export function ImpactBlueprintSection({ items }: { items: PortfolioHighlightItem[] }) {
  if (items.length === 0) return null;

  return (
    <section className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Onboarding Execution"
        icon={<Compass className="h-3.5 w-3.5" />}
        title="First 30 / 60 / 90 Days Impact Blueprint"
        description="Predictable, transparent technical leadership from initial codebase audit to sustained throughput and team velocity."
      />
      <WorkflowProgressionBar count={items.length} />
      <div className="grid gap-5 lg:grid-cols-3">
        {items.map((step, idx) => (
          <ScrollReveal key={step.id} delayMs={idx * 80} className="h-full">
            <div className="df-card df-card-hover flex h-full flex-col justify-between p-6">
              <div>
                <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-3">
                  <span className="inline-flex items-center gap-2 font-mono text-xs font-bold uppercase tracking-wider text-[var(--accent)]">
                    <span className="inline-flex h-5 w-5 items-center justify-center rounded-full bg-[var(--accent)] text-[10px] font-bold text-[var(--accent-fg)]">
                      {idx + 1}
                    </span>
                    {step.badge ?? `Phase 0${idx + 1}`}
                  </span>
                  {step.metric && <Badge>{step.metric}</Badge>}
                </div>
                <h3 className="mt-4 text-base font-bold tracking-tight text-[var(--text-primary)]">{step.title}</h3>
                {step.subtitle && <p className="mt-1 font-mono text-[11px] text-[var(--text-muted)]">{step.subtitle}</p>}
                <p className="mt-3 text-sm leading-relaxed text-[var(--text-secondary)]">{step.summary}</p>
              </div>
              {step.details && (
                <p className="mt-4 border-t border-[var(--border-hairline)] pt-3 font-mono text-[11px] leading-relaxed text-[var(--text-muted)]">
                  {step.details}
                </p>
              )}
            </div>
          </ScrollReveal>
        ))}
      </div>
    </section>
  );
}

export function EngineeringStandardsSection({ items }: { items: PortfolioHighlightItem[] }) {
  if (items.length === 0) return null;

  return (
    <section className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Live Proof in This Codebase"
        icon={<ShieldCheck className="h-3.5 w-3.5" />}
        title="Production Engineering Standards"
        description="Every architectural invariant below is enforced continuously in CI on PHP 8.5, Larastan Level 7, strict TypeScript, and Pest."
      />
      <StandardsPipelineHeader />
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {items.map((std, idx) => (
          <div key={std.id ?? std.label} className="df-card df-card-hover flex flex-col justify-between p-5">
            <div>
              <div className="flex items-center justify-between gap-2">
                <p className="font-mono text-[11px] uppercase tracking-wider text-[var(--text-muted)]">{std.label}</p>
                <span className="inline-flex h-5 w-5 items-center justify-center rounded-md bg-[var(--accent-soft)] font-mono text-[10px] font-bold text-[var(--accent-ink)]">
                  0{idx + 1}
                </span>
              </div>
              <p className="mt-2.5 text-base font-bold tracking-tight text-[var(--text-primary)]">{std.value}</p>
              <p className="mt-2 text-xs leading-relaxed text-[var(--text-secondary)]">{std.detail}</p>
            </div>
            <div className="mt-4 h-1 w-full overflow-hidden rounded-full bg-[var(--bg-subtle)]">
              <div className="h-full w-full rounded-full bg-[var(--accent)]/75" />
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}

export function CaseStudiesSection({ projects }: { projects: PortfolioPayload['projects'] }) {
  const [view, setView] = useState<'featured' | 'all'>('featured');
  if (projects.length === 0) return null;

  const featured = projects.filter((p) => p.is_featured !== false);
  const hasMore = featured.length > 0 && featured.length < projects.length;
  const visible = view === 'featured' && hasMore ? featured : projects;

  return (
    <section id="projects" className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Verified GitHub Systems & Open Source"
        icon={<FolderGit2 className="h-3.5 w-3.5" />}
        title="Production Architecture & Shipped Repositories"
        description="Complete, test-verified repositories across PHP 8.5, Laravel 13, security libraries, multi-gateway payments, AI SDKs, and systems tooling."
        action={
          <div className="flex flex-wrap items-center gap-2">
            {hasMore && (
              <div className="inline-flex rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-0.5">
                <button
                  type="button"
                  onClick={() => setView('featured')}
                  className={`cursor-pointer rounded-md px-2.5 py-1 font-mono text-xs transition-colors ${
                    view === 'featured'
                      ? 'bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                      : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  Flagship ({featured.length})
                </button>
                <button
                  type="button"
                  onClick={() => setView('all')}
                  className={`cursor-pointer rounded-md px-2.5 py-1 font-mono text-xs transition-colors ${
                    view === 'all'
                      ? 'bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                      : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  All Verified ({projects.length})
                </button>
              </div>
            )}
            <ButtonLink to="/about" variant="secondary" size="sm">
              Full Experience <ArrowRight className="h-3.5 w-3.5" />
            </ButtonLink>
          </div>
        }
      />
      <div className="grid gap-6 md:grid-cols-2">
        {visible.map((project, idx) => (
          <article key={project.id ?? project.name} className="df-card df-card-hover flex flex-col justify-between p-6 sm:p-7">
            <div>
              <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-mono text-[10px] uppercase tracking-widest text-[var(--text-muted)]">
                    Project {String(idx + 1).padStart(2, '0')} · {project.scale}
                  </p>
                  <h3 className="mt-1 text-lg font-bold tracking-tight text-[var(--text-primary)]">{project.name}</h3>
                  <p className="mt-0.5 font-mono text-xs text-[var(--accent)]">{project.role}</p>
                </div>
                <Badge tone="emerald" className="shrink-0">{project.metric}</Badge>
              </div>

              <div className="mt-5 space-y-3 border-t border-[var(--border-hairline)] pt-4">
                <p className="text-sm font-medium leading-relaxed text-[var(--text-primary)]">{project.outcome}</p>
                {project.architecture_notes && (
                  <p className="text-xs leading-relaxed text-[var(--text-secondary)]">{project.architecture_notes}</p>
                )}
              </div>
            </div>

            <div className="mt-5 space-y-3 border-t border-[var(--border-hairline)] pt-4">
              <div className="flex flex-wrap gap-1.5">
                {project.stack.map((tech) => {
                  const techIcon = resolveTechBrandKey(tech);
                  return (
                    <Badge key={tech}>
                      {techIcon && <BrandIcon name={techIcon} className="h-3 w-3 text-[var(--accent)]" />}
                      {tech}
                    </Badge>
                  );
                })}
              </div>
              {(project.repo_url || project.live_url) && (
                <div className="flex flex-wrap items-center gap-3 pt-1 font-mono text-xs">
                  {project.repo_url && (
                    <a
                      href={project.repo_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1.5 text-[var(--text-primary)] transition-colors hover:text-[var(--accent)]"
                    >
                      <BrandIcon name="github" className="h-3.5 w-3.5 text-[var(--accent)]" />
                      Source Code
                      <ArrowUpRight className="h-3 w-3 opacity-70" />
                    </a>
                  )}
                  {project.live_url && (
                    <a
                      href={project.live_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1.5 text-[var(--text-secondary)] transition-colors hover:text-[var(--accent)]"
                    >
                      <ExternalLink className="h-3.5 w-3.5 text-[var(--accent)]" />
                      Live / Docs
                      <ArrowUpRight className="h-3 w-3 opacity-70" />
                    </a>
                  )}
                </div>
              )}
            </div>
          </article>
        ))}
      </div>
    </section>
  );
}

export function EcosystemSection({ items }: { items: PortfolioHighlightItem[] }) {
  if (items.length === 0) return null;

  return (
    <section className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Verified Accounts & Open Source"
        icon={<Globe className="h-3.5 w-3.5" />}
        title="GitHub Ecosystem & Upstream Contributions"
        description="Active GitHub identities, package organizations, developer brands, and verified upstream security work across the PHP/Laravel community."
        action={
          <ButtonLink to="/social" variant="secondary" size="sm">
            Social Hub <ArrowRight className="h-3.5 w-3.5" />
          </ButtonLink>
        }
      />
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {items.map((item) => {
          const href = item.subtitle?.startsWith('http') ? item.subtitle : null;
          const card = (
            <div className="df-card df-card-hover flex h-full min-w-0 flex-col justify-between overflow-hidden p-5">
              <div className="min-w-0">
                <div className="flex items-center justify-between gap-2">
                  <span className="truncate font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">
                    {item.badge ?? 'Account'}
                  </span>
                  {item.metric && <Badge tone="emerald" className="shrink-0">{item.metric}</Badge>}
                </div>
                <div className="mt-2.5 flex min-w-0 items-start justify-between gap-2">
                  <h3 className="flex min-w-0 items-start gap-2 text-sm font-bold leading-snug text-[var(--text-primary)]">
                    <BrandIcon
                      name={href?.includes('github.com') ? 'github' : href?.includes('linkedin.com') ? 'linkedin' : 'web'}
                      className="mt-0.5 h-3.5 w-3.5 shrink-0 text-[var(--accent)]"
                    />
                    <span className="break-words">{item.title}</span>
                  </h3>
                  {href && <ArrowUpRight className="mt-0.5 h-3.5 w-3.5 shrink-0 text-[var(--text-muted)]" />}
                </div>
                <p className="mt-2 text-xs leading-relaxed text-[var(--text-secondary)]">{item.summary}</p>
              </div>
              {href && (
                <p className="mt-3 truncate border-t border-[var(--border-hairline)] pt-2.5 font-mono text-[10px] text-[var(--accent)]">
                  {href.replace(/^https?:\/\//, '')}
                </p>
              )}
            </div>
          );

          return href ? (
            <a key={item.id ?? item.title} href={href} target="_blank" rel="noopener noreferrer" className="block min-w-0">
              {card}
            </a>
          ) : (
            <div key={item.id ?? item.title} className="min-w-0">{card}</div>
          );
        })}
      </div>
    </section>
  );
}

export function CapabilitiesSection({ expertise }: { expertise: PortfolioPayload['expertise'] }) {
  const [domainFilter, setDomainFilter] = useState<string>('all');
  if (expertise.length === 0) return null;

  const domains = ['all', ...Array.from(new Set(expertise.map((item) => item.domain)))];
  const filtered = domainFilter === 'all' ? expertise : expertise.filter((item) => item.domain === domainFilter);

  return (
    <section className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Technical Depth"
        icon={<Cpu className="h-3.5 w-3.5" />}
        title="Core Engineering Capabilities"
        description="Filter by domain to inspect backend, database, security, DevOps, and TypeScript architecture fluency."
        action={
          <div className="flex flex-wrap gap-1.5">
            {domains.map((domain) => {
              const count = domain === 'all' ? expertise.length : expertise.filter((e) => e.domain === domain).length;
              return (
                <button
                  key={domain}
                  type="button"
                  onClick={() => setDomainFilter(domain)}
                  className={`cursor-pointer rounded-lg border px-2.5 py-1 font-mono text-xs capitalize transition-colors ${
                    domainFilter === domain
                      ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                      : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  {domain} ({count})
                </button>
              );
            })}
          </div>
        }
      />
      <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        {filtered.map((item) => (
          <div key={item.id ?? item.title} className="df-card flex flex-col justify-between p-5">
            <div>
              <div className="flex items-center justify-between gap-2">
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--accent-soft)] text-[var(--accent)]">
                  <CapabilityIcon name={item.icon} className="h-4 w-4" />
                </span>
                <p className="font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">{item.domain}</p>
              </div>
              <h3 className="mt-3 text-base font-semibold text-[var(--text-primary)]">{item.title}</h3>
              <p className="mt-2 text-sm leading-relaxed text-[var(--text-secondary)]">{item.description}</p>
            </div>
            <div className="mt-4 flex flex-wrap gap-1.5 border-t border-[var(--border-hairline)] pt-3.5">
              {item.tags.map((tag) => {
                const techIcon = resolveTechBrandKey(tag);
                return (
                  <Badge key={tag}>
                    {techIcon && <BrandIcon name={techIcon} className="h-3 w-3 text-[var(--accent)]" />}
                    {tag}
                  </Badge>
                );
              })}
            </div>
          </div>
        ))}
      </div>
    </section>
  );
}

export function HiringFaqSection({ faqs }: { faqs: PortfolioHighlightItem[] }) {
  const [openId, setOpenId] = useState<number | null>(faqs[0]?.id ?? null);
  if (faqs.length === 0) return null;

  return (
    <section className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Hiring & Consulting Clarity"
        icon={<HelpCircle className="h-3.5 w-3.5" />}
        title="Frequently Asked Questions"
        description="Direct answers on engagement models, timezone overlap, architecture audits, and custom Laravel delivery."
      />
      <div className="divide-y divide-[var(--border-hairline)] df-card overflow-hidden">
        {faqs.map((faq) => {
          const isOpen = openId === faq.id;
          return (
            <div key={faq.id}>
              <button
                type="button"
                aria-expanded={isOpen}
                onClick={() => setOpenId(isOpen ? null : faq.id)}
                className="flex w-full cursor-pointer items-center justify-between gap-4 px-6 py-4 text-left transition-colors hover:bg-[var(--bg-subtle)]/50"
              >
                <span className="text-sm font-semibold text-[var(--text-primary)]">{faq.title}</span>
                {isOpen ? (
                  <Minus className="h-4 w-4 shrink-0 text-[var(--accent)]" />
                ) : (
                  <Plus className="h-4 w-4 shrink-0 text-[var(--text-muted)]" />
                )}
              </button>
              {isOpen && (
                <div className="df-fade-slide px-6 pb-5 text-sm leading-relaxed text-[var(--text-secondary)]">
                  {faq.summary}
                </div>
              )}
            </div>
          );
        })}
      </div>
    </section>
  );
}

export function FeaturedPackagesStrip({ products }: { products: Product[] }) {
  if (products.length === 0) return null;

  return (
    <section className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Digital Storefront"
        icon={<Package className="h-3.5 w-3.5" />}
        title="Production Packages & Kits"
        description="Downloadable Laravel architectures and modules backed by real invoice generation and zero-simulation payment drivers."
        action={
          <ButtonLink to="/marketplace" variant="secondary" size="sm">
            All Packages <ArrowRight className="h-3.5 w-3.5" />
          </ButtonLink>
        }
      />
      <div className="grid gap-5 md:grid-cols-2">
        {products.map((product) => (
          <Link
            key={product.id}
            to={`/marketplace/${product.slug}`}
            className="df-card df-card-hover group flex flex-col justify-between p-6"
          >
            <div>
              <div className="flex items-center justify-between gap-2">
                <span className="inline-flex items-center gap-1.5 font-mono text-xs text-[var(--text-muted)]">
                  <Package className="h-3.5 w-3.5 text-[var(--accent)]" />
                  {product.category?.name ?? 'Laravel Package'} · v{product.version}
                </span>
                <Badge tone={product.is_free ? 'emerald' : 'amber'}>{product.formatted_price}</Badge>
              </div>
              <h3 className="mt-3 text-lg font-bold tracking-tight text-[var(--text-primary)] transition-colors group-hover:text-[var(--accent)]">
                {product.name}
              </h3>
              <p className="mt-1.5 text-sm leading-relaxed text-[var(--text-secondary)]">{product.tagline}</p>
            </div>
            <div className="mt-5 flex items-center justify-between border-t border-[var(--border-hairline)] pt-3.5 text-xs text-[var(--text-muted)]">
              <span>{product.license_label}</span>
              <span className="inline-flex items-center gap-1 font-mono text-[var(--accent)]">
                Inspect package <ArrowUpRight className="h-3.5 w-3.5" />
              </span>
            </div>
          </Link>
        ))}
      </div>
    </section>
  );
}

export function LatestArticlesStrip({ posts }: { posts: PostSummary[] }) {
  if (posts.length === 0) return null;

  return (
    <section className="border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Technical Writing"
        icon={<BookOpen className="h-3.5 w-3.5" />}
        title="Recent Engineering Notes"
        description="Deep dives into query performance, Sanctum security, payment ledger safety, and PHP 8.5 architecture."
        action={
          <ButtonLink to="/blog" variant="secondary" size="sm">
            All Articles <ArrowRight className="h-3.5 w-3.5" />
          </ButtonLink>
        }
      />
      <div className="grid gap-5 md:grid-cols-3">
        {posts.slice(0, 3).map((post) => (
          <Link key={post.id} to={`/blog/${post.slug}`} className="df-card df-card-hover group flex flex-col justify-between p-5">
            <div>
              <div className="flex items-center justify-between gap-2 text-xs text-[var(--text-muted)]">
                <span className="font-mono text-[var(--accent)]">{post.category?.name ?? 'Engineering'}</span>
                <span className="inline-flex items-center gap-1 font-mono">
                  <Clock className="h-3 w-3" /> {post.reading_time}m
                </span>
              </div>
              <h3 className="mt-2.5 text-base font-bold leading-snug text-[var(--text-primary)] transition-colors group-hover:text-[var(--accent)]">
                {post.title}
              </h3>
              {post.excerpt && (
                <p className="mt-2 line-clamp-3 text-sm leading-relaxed text-[var(--text-secondary)]">{post.excerpt}</p>
              )}
            </div>
            <p className="mt-4 border-t border-[var(--border-hairline)] pt-3 font-mono text-[11px] text-[var(--text-muted)]">
              {formatDate(post.published_at)}
            </p>
          </Link>
        ))}
      </div>
    </section>
  );
}

const FALLBACK_HIRING_ROLES: HiringRoleItem[] = [
  {
    value: 'junior_developer',
    label: 'Junior Developer',
    label_bn: 'জুনিয়র ডেভেলপার',
    track: 'Engineering Level',
    summary: 'Fast feature delivery, bug fixes, CRUD APIs, Blade/React UI components, and writing Pest tests inside existing engineering teams.',
    skills: ['Laravel', 'PHP 8.5', 'React', 'MySQL', 'Pest'],
    default_subject: 'Hiring Inquiry — Junior Developer Role',
  },
  {
    value: 'mid_level_developer',
    label: 'Mid-Level Developer',
    label_bn: 'মিড-লেভেল ডেভেলপার',
    track: 'Engineering Level',
    summary: 'Independent end-to-end feature ownership, REST API integrations, payment flows, database tuning, and clean PR reviews.',
    skills: ['Laravel 13', 'TypeScript', 'PostgreSQL', 'Redis', 'REST API'],
    default_subject: 'Hiring Inquiry — Mid-Level Developer Role',
  },
  {
    value: 'senior_developer',
    label: 'Senior Developer',
    label_bn: 'সিনিয়র ডেভেলপার',
    track: 'Engineering Level',
    summary: 'Production architecture ownership, security hardening, performance rescue, CI/CD leadership, and mentoring teams.',
    skills: ['Laravel 13', 'PHP 8.5', 'Distributed Systems', 'Security', 'CI/CD'],
    default_subject: 'Hiring Inquiry — Senior Developer Role',
  },
  {
    value: 'backend_developer',
    label: 'Backend Engineer',
    label_bn: 'ব্যাকএন্ড ইঞ্জিনিয়ার',
    track: 'Domain Specialty',
    summary: 'High-throughput Laravel & PHP APIs, multi-gateway payment ledgers, Sanctum/OAuth auth, queues, webhooks, and database engineering.',
    skills: ['Laravel', 'PHP 8.5', 'MySQL / PostgreSQL', 'Queues', 'API Security'],
    default_subject: 'Hiring Inquiry — Backend Engineer Role',
  },
  {
    value: 'frontend_developer',
    label: 'Frontend Engineer',
    label_bn: 'ফ্রন্টএন্ড ইঞ্জিনিয়ার',
    track: 'Domain Specialty',
    summary: 'Modern React 19, TypeScript, Tailwind CSS v4 design systems, responsive dashboards, smooth UX polish, and strict WCAG AA accessibility.',
    skills: ['React 19', 'TypeScript', 'Tailwind v4', 'Design Systems', 'A11y'],
    default_subject: 'Hiring Inquiry — Frontend Engineer Role',
  },
  {
    value: 'system_design',
    label: 'System Design & Architecture',
    label_bn: 'সিস্টেম ডিজাইন ও আর্কিটেকচার',
    track: 'Architecture Track',
    summary: 'Scalable SaaS blueprints, multi-tenant data isolation, caching/queue topologies, zero-downtime migrations, and technical audits.',
    skills: ['System Design', 'Multi-Tenant SaaS', 'Caching & Queues', 'Zero-Downtime', 'Audits'],
    default_subject: 'Hiring Inquiry — System Design & Architecture',
  },
];

const FALLBACK_ENGAGEMENT_MODELS: EngagementModelItem[] = [
  { value: 'full_time', label: 'Full-Time', label_bn: 'ফুল-টাইম' },
  { value: 'part_time', label: 'Part-Time', label_bn: 'পার্ট-টাইম' },
  { value: 'contract', label: 'Contract / Project', label_bn: 'কন্ট্রাক্ট / প্রজেক্ট' },
  { value: 'advisory', label: 'Technical Advisory', label_bn: 'টেকনিক্যাল অ্যাডভাইজরি' },
];

export function MobileAppPromoSection() {
  const { data } = useResource<MobileReleaseCatalog>('/mobile/release');
  const latest = data?.latest;
  const versionLabel = latest?.version ? `v${latest.version}` : 'v4.1.0';
  const sizeLabel = latest?.size_label && latest.size_label !== 'GitHub Release' ? latest.size_label : null;
  const minAndroid = latest?.min_android ?? 'Android 8.0+';
  const totalDownloads = (data?.site_download_count ?? 0) + (latest?.github_download_count ?? 0);

  return (
    <section className="border-t border-[var(--border-hairline)] py-14">
      <div className="df-card overflow-hidden p-6 sm:p-8">
        <div className="grid items-center gap-6 lg:grid-cols-12">
          <div className="lg:col-span-8">
            <div className="flex flex-wrap items-center gap-2">
              <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent)]">
                <Smartphone className="h-5 w-5" />
              </span>
              <Badge tone="emerald">Native Android App · {versionLabel}</Badge>
              <Badge>{minAndroid}</Badge>
              {sizeLabel && <Badge>{sizeLabel}</Badge>}
              {totalDownloads > 0 && (
                <span className="font-mono text-[11px] text-[var(--text-muted)]">
                  {totalDownloads.toLocaleString()} downloads
                </span>
              )}
            </div>
            <h2 className="mt-4 text-xl font-bold tracking-tight text-[var(--text-primary)] sm:text-2xl">
              Download the Native Android App Directly
            </h2>
            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-[var(--text-secondary)]">
              Browse the portfolio, hire across engineering roles, shop digital packages, track orders, and chat
              instantly with the AI Concierge from your Android device — signed, verified via SHA-256, and hosted on
              versioned GitHub Releases.
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2.5 lg:col-span-4 lg:justify-end">
            <a
              href="/download/android"
              className="inline-flex min-h-10 items-center justify-center gap-2 rounded-[var(--radius-control)] bg-[var(--accent)] px-4 py-2.5 text-sm font-semibold text-[var(--accent-fg)] transition-opacity hover:opacity-90"
            >
              <Download className="h-4 w-4" />
              Download APK ({versionLabel})
            </a>
            <ButtonLink to="/download" variant="secondary" size="md">
              Versions &amp; SHA-256 <ArrowRight className="h-3.5 w-3.5" />
            </ButtonLink>
          </div>
        </div>
      </div>
    </section>
  );
}

export function HireMeFormSection({
  author,
  hiringRoles,
  engagementModels,
}: {
  author: PortfolioPayload['author'];
  hiringRoles?: HiringRoleItem[];
  engagementModels?: EngagementModelItem[];
}) {
  const { notify, openAiBrain, user } = useApp();
  const roles = hiringRoles && hiringRoles.length > 0 ? hiringRoles : FALLBACK_HIRING_ROLES;
  const models = engagementModels && engagementModels.length > 0 ? engagementModels : FALLBACK_ENGAGEMENT_MODELS;

  const [inquiry, setInquiry] = useState({
    name: user?.name ?? '',
    email: user?.email ?? '',
    company: '',
    type: 'hiring',
    hiring_role: 'senior_developer',
    engagement_model: 'full_time',
    subject: '',
    message: '',
  });
  const [submitting, setSubmitting] = useState(false);
  const [submitted, setSubmitted] = useState(false);
  const [formErrors, setFormErrors] = useState<Record<string, string>>({});
  const [formBanner, setFormBanner] = useState<string | null>(null);

  useEffect(() => {
    if (!user) return;
    setInquiry((prev) => ({
      ...prev,
      name: prev.name || user.name,
      email: prev.email || user.email,
    }));
  }, [user]);

  const activeRole = roles.find((r) => r.value === inquiry.hiring_role) ?? roles[0];
  const activeEngagement = models.find((m) => m.value === inquiry.engagement_model) ?? models[0];

  const selectRole = (role: HiringRoleItem) => {
    setInquiry((prev) => {
      const wasDefaultSubject =
        !prev.subject.trim() || roles.some((r) => r.default_subject === prev.subject.trim());
      return {
        ...prev,
        type: 'hiring',
        hiring_role: role.value,
        subject: wasDefaultSubject ? role.default_subject : prev.subject,
      };
    });
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    setFormErrors({});
    setFormBanner(null);
    try {
      const payload = {
        ...inquiry,
        hiring_role: inquiry.hiring_role || null,
        engagement_model: inquiry.engagement_model || null,
      };
      const res = await api.post<{ message: string }>('/inquiries', payload);
      setSubmitted(true);
      setInquiry({
        name: user?.name ?? '',
        email: user?.email ?? '',
        company: '',
        type: 'hiring',
        hiring_role: activeRole?.value ?? 'senior_developer',
        engagement_model: 'full_time',
        subject: '',
        message: '',
      });
      notify(res.message, 'success');
    } catch (err) {
      if (err instanceof ApiError) {
        setFormErrors(err.fieldMap());
        setFormBanner(err.firstError());
      } else {
        setFormBanner('Could not send inquiry. Please check all fields.');
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <section id="hire-me" className="scroll-mt-20 border-t border-[var(--border-hairline)] py-16">
      <SectionHeader
        eyebrow="Flexible Role-Based Hiring"
        icon={<Briefcase className="h-3.5 w-3.5" />}
        title="Hire Me for the Exact Engineering Role You Need"
        description="Whether you need hands-on Junior/Mid-Level feature velocity, Senior ownership, dedicated Backend or Frontend craftsmanship, or high-scale System Design — select a role below to tailor your inquiry."
      />

      {/* Interactive 6-Role Selector Grid */}
      <div className="mb-10 grid gap-3.5 sm:grid-cols-2 lg:grid-cols-3" role="radiogroup" aria-label="Select hiring role">
        {roles.map((role) => {
          const isSelected = inquiry.hiring_role === role.value;
          return (
            <button
              key={role.value}
              type="button"
              role="radio"
              aria-checked={isSelected}
              onClick={() => selectRole(role)}
              className={`df-card flex h-full cursor-pointer flex-col justify-between p-4 text-left transition-colors ${
                isSelected
                  ? 'border-[var(--accent)] bg-[var(--accent-soft)]/50 ring-1 ring-[var(--accent)]'
                  : 'hover:border-[var(--border-strong)]'
              }`}
            >
              <div>
                <div className="flex items-center justify-between gap-2">
                  <span className="font-mono text-[10px] font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                    {role.track}
                  </span>
                  {isSelected ? (
                    <span className="inline-flex items-center gap-1 rounded-full bg-[var(--accent)] px-2 py-0.5 font-mono text-[10px] font-semibold text-[var(--accent-fg)]">
                      Selected
                    </span>
                  ) : (
                    <span className="font-mono text-[10px] text-[var(--text-muted)]">{role.label_bn}</span>
                  )}
                </div>
                <h3 className="mt-2 text-base font-bold tracking-tight text-[var(--text-primary)]">{role.label}</h3>
                <p className="mt-1.5 text-xs leading-relaxed text-[var(--text-secondary)]">{role.summary}</p>
              </div>
              <div className="mt-3 flex flex-wrap gap-1 border-t border-[var(--border-hairline)] pt-2.5">
                {role.skills.slice(0, 4).map((skill) => (
                  <span
                    key={skill}
                    className="rounded-md border border-[var(--border-hairline)] bg-[var(--bg-surface)] px-1.5 py-0.5 font-mono text-[10px] text-[var(--text-secondary)]"
                  >
                    {skill}
                  </span>
                ))}
              </div>
            </button>
          );
        })}
      </div>

      <div className="grid gap-10 lg:grid-cols-12">
        <div className="lg:col-span-5">
          <p className="font-mono text-xs font-medium uppercase tracking-wider text-[var(--accent)]">Direct Contact</p>
          <h3 className="mt-1.5 text-xl font-bold tracking-tight text-[var(--text-primary)] sm:text-2xl">
            Selected Role: {activeRole?.label ?? 'Engineering Role'}
          </h3>
          <p className="mt-2.5 text-sm leading-relaxed text-[var(--text-secondary)]">
            {activeRole?.summary ??
              'Send role details, architecture consulting scope, or custom Laravel + React project requirements directly into my tracked inbox.'}
          </p>
          <dl className="mt-6 space-y-3 text-sm">
            <div className="flex items-center justify-between border-b border-[var(--border-hairline)] pb-2.5">
              <dt className="text-[var(--text-muted)]">Status</dt>
              <dd className="font-medium text-[var(--text-primary)]">{author.availability_text}</dd>
            </div>
            <div className="flex items-center justify-between border-b border-[var(--border-hairline)] pb-2.5">
              <dt className="text-[var(--text-muted)]">Timezone</dt>
              <dd className="font-mono text-xs text-[var(--text-primary)]">{author.timezone}</dd>
            </div>
            <div className="flex items-center justify-between border-b border-[var(--border-hairline)] pb-2.5">
              <dt className="text-[var(--text-muted)]">Response SLA</dt>
              <dd className="font-medium text-[var(--text-primary)]">{author.response_sla}</dd>
            </div>
          </dl>
          <div className="mt-6 flex flex-wrap items-center gap-3">
            <Button
              type="button"
              size="sm"
              variant="secondary"
              onClick={() =>
                openAiBrain({
                  mode: 'discovery',
                  prompt: `I want to hire Shamim as a ${activeRole?.label ?? 'Developer'} (${activeEngagement?.label ?? 'Full-Time'}). Can we discuss role fit, availability, and next steps?`,
                })
              }
            >
              <BrainCircuit className="h-4 w-4 text-[var(--accent)]" /> Discuss {activeRole?.label ?? 'Role'} in AI Chat
            </Button>
          </div>
          <div className="mt-4 flex items-center gap-2 text-xs text-[var(--text-muted)]">
            <ShieldCheck className="h-4 w-4 shrink-0 text-[var(--accent)]" />
            <span>Submitted via rate-limited REST endpoint <code className="font-mono">POST /api/v1/inquiries</code>.</span>
          </div>
        </div>

        <div className="df-card p-6 sm:p-7 lg:col-span-7">
          {submitted ? (
            <div className="flex flex-col items-center justify-center py-10 text-center">
              <CheckCircle2 className="h-10 w-10 text-[var(--accent)]" />
              <h3 className="mt-3 text-lg font-bold text-[var(--text-primary)]">Inquiry Logged</h3>
              <p className="mt-1 max-w-md text-sm text-[var(--text-secondary)]">
                Thank you for reaching out. Your role inquiry is recorded in the tracked queue and forwarded for prompt follow-up.
              </p>
              <Button className="mt-5" variant="secondary" onClick={() => setSubmitted(false)}>
                Send Another Message
              </Button>
            </div>
          ) : (
            <form onSubmit={(e) => void handleSubmit(e)} className="space-y-4">
              {formBanner && <Alert tone="danger">{formBanner}</Alert>}
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Your Name *" htmlFor="inq-name" error={formErrors.name}>
                  <input
                    id="inq-name"
                    required
                    className="df-input"
                    value={inquiry.name}
                    onChange={(e) => setInquiry({ ...inquiry, name: e.target.value })}
                    placeholder="Alex Rivera"
                  />
                </Field>
                <Field label="Work Email *" htmlFor="inq-email" error={formErrors.email}>
                  <input
                    id="inq-email"
                    type="email"
                    required
                    className="df-input"
                    value={inquiry.email}
                    onChange={(e) => setInquiry({ ...inquiry, email: e.target.value })}
                    placeholder="you@shamimstack.com"
                  />
                </Field>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Hiring Role" htmlFor="inq-role" error={formErrors.hiring_role}>
                  <select
                    id="inq-role"
                    className="df-input"
                    value={inquiry.hiring_role}
                    onChange={(e) => {
                      const picked = roles.find((r) => r.value === e.target.value);
                      if (picked) {
                        selectRole(picked);
                      } else {
                        setInquiry({ ...inquiry, hiring_role: e.target.value });
                      }
                    }}
                  >
                    <option value="">General / Not Role-Specific</option>
                    {roles.map((role) => (
                      <option key={role.value} value={role.value}>
                        {role.label} ({role.label_bn})
                      </option>
                    ))}
                  </select>
                </Field>
                <Field label="Engagement Model" htmlFor="inq-engagement" error={formErrors.engagement_model}>
                  <select
                    id="inq-engagement"
                    className="df-input"
                    value={inquiry.engagement_model}
                    onChange={(e) => setInquiry({ ...inquiry, engagement_model: e.target.value })}
                  >
                    {models.map((m) => (
                      <option key={m.value} value={m.value}>
                        {m.label} ({m.label_bn})
                      </option>
                    ))}
                  </select>
                </Field>
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Company / Team" htmlFor="inq-company" error={formErrors.company}>
                  <input
                    id="inq-company"
                    className="df-input"
                    value={inquiry.company}
                    onChange={(e) => setInquiry({ ...inquiry, company: e.target.value })}
                    placeholder="Your company or team"
                  />
                </Field>
                <Field label="Inquiry Type" htmlFor="inq-type" error={formErrors.type}>
                  <select
                    id="inq-type"
                    className="df-input"
                    value={inquiry.type}
                    onChange={(e) => setInquiry({ ...inquiry, type: e.target.value })}
                  >
                    <option value="hiring">Engineering Role Hiring (Junior / Mid / Senior / Specialist)</option>
                    <option value="consulting">Custom Project / Architecture Consulting</option>
                    <option value="advisory">Technical Advisory / Code Review</option>
                    <option value="support">Package / Client Support</option>
                    <option value="other">General Engineering Inquiry</option>
                  </select>
                </Field>
              </div>

              <Field label="Subject *" htmlFor="inq-subject" error={formErrors.subject}>
                <input
                  id="inq-subject"
                  required
                  className="df-input"
                  value={inquiry.subject}
                  onChange={(e) => setInquiry({ ...inquiry, subject: e.target.value })}
                  placeholder={activeRole?.default_subject ?? 'Hiring Inquiry — Role & Scope'}
                />
              </Field>

              <Field label="Details *" htmlFor="inq-message" error={formErrors.message}>
                <textarea
                  id="inq-message"
                  required
                  rows={4}
                  className="df-input"
                  value={inquiry.message}
                  onChange={(e) => setInquiry({ ...inquiry, message: e.target.value })}
                  placeholder="Share role level, tech stack, team workflow, target timeline, or compensation/budget range..."
                />
              </Field>

              <Button type="submit" loading={submitting} className="w-full sm:w-auto">
                <Send className="h-4 w-4" /> Send Inquiry
              </Button>
            </form>
          )}
        </div>
      </div>
    </section>
  );
}
