import { ArrowRight, Briefcase, FileDown, MapPin, RefreshCcw, Smartphone } from 'lucide-react';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import type { PortfolioPayload } from '@/types/api';
import { EcosystemSection } from '@/components/portfolio/PortfolioSections';
import { CapabilityIcon } from '@/components/icon/Icons';
import {
  Alert,
  Badge,
  Breadcrumbs,
  Button,
  ButtonLink,
  SectionHeader,
  StatCard,
  StatGridSkeleton,
  TableSkeleton,
} from '@/design-system';

export function AboutPage() {
  useDocumentTitle('About & 15+ Years Engineering Leadership');
  const { data, loading, error, reload } = useResource<PortfolioPayload>('/portfolio');

  if (loading) {
    return (
      <div className="mx-auto max-w-5xl space-y-10 px-4 py-14 sm:px-6">
        <StatGridSkeleton count={4} />
        <TableSkeleton rows={4} />
      </div>
    );
  }

  if (error || !data) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-20 sm:px-6">
        <Alert tone="danger" title="Could not load engineering profile">
          <p>{error ?? 'Please try again.'}</p>
          <Button size="sm" variant="secondary" className="mt-3" onClick={reload}>
            <RefreshCcw className="h-3.5 w-3.5" /> Retry
          </Button>
        </Alert>
      </div>
    );
  }

  const { author, experience, expertise, stats, principles = [], ecosystem = [] } = data;

  return (
    <div className="mx-auto max-w-5xl px-4 py-14 sm:px-6">
      <Breadcrumbs items={[{ label: 'Portfolio', to: '/' }, { label: 'About' }]} className="mb-8" />

      <div className="max-w-3xl">
        <p className="font-mono text-xs uppercase tracking-wider text-[var(--accent)]">
          Principal Engineering Profile · {author.years_of_experience}+ Years
        </p>
        <h1 className="mt-2 text-4xl font-bold tracking-[-0.03em] text-[var(--text-primary)]">{author.name}</h1>
        <p className="mt-1.5 font-mono text-sm text-[var(--text-muted)]">
          {author.role} · <MapPin className="inline h-3.5 w-3.5" /> {author.location}
        </p>
        <div className="mt-6 space-y-4 text-base leading-relaxed text-[var(--text-secondary)]">
          {author.long_bio.split('\n\n').map((para, idx) => (
            <p key={idx}>{para}</p>
          ))}
        </div>
        <div className="mt-7 flex flex-wrap gap-3">
          {author.cv_action.visible && author.cv_action.mode !== 'resume' && (
            <ButtonLink href={author.cv_action.url} external={author.cv_action.external} variant="primary">
              <FileDown className="h-4 w-4" /> {author.cv_action.label}
            </ButtonLink>
          )}
          <ButtonLink
            to="/resume"
            variant={author.cv_action.visible && author.cv_action.mode !== 'resume' ? 'secondary' : 'primary'}
          >
            View ATS Resume
          </ButtonLink>
          <ButtonLink to="/download" variant="secondary">
            <Smartphone className="h-4 w-4 text-[var(--accent)]" /> Download App
          </ButtonLink>
          <ButtonLink to="/#hire-me" variant="secondary">
            Contact Directly <ArrowRight className="h-4 w-4" />
          </ButtonLink>
        </div>
      </div>

      <div className="mt-12 grid grid-cols-2 gap-4 sm:grid-cols-4">
        {stats.map((stat) => (
          <StatCard key={stat.label} label={stat.label} value={stat.value} />
        ))}
      </div>

      {principles.length > 0 && (
        <section className="mt-16">
          <SectionHeader
            eyebrow="Architectural Philosophy"
            title="Engineering Principles"
            description="Operating tenets developed over fifteen years of shipping revenue-critical PHP, Laravel, and TypeScript systems."
          />
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            {principles.map((pr, idx) => (
              <div key={pr.id} className="df-card p-5">
                <span className="font-mono text-[11px] font-semibold text-[var(--accent)]">
                  {pr.badge ?? `0${idx + 1}`}
                </span>
                <h3 className="mt-2 text-base font-bold text-[var(--text-primary)]">{pr.title}</h3>
                <p className="mt-2 text-sm leading-relaxed text-[var(--text-secondary)]">{pr.summary}</p>
              </div>
            ))}
          </div>
        </section>
      )}

      {ecosystem.length > 0 && (
        <div className="mt-16">
          <EcosystemSection items={ecosystem} />
        </div>
      )}

      <section className="mt-16">
        <SectionHeader
          eyebrow="Career History"
          title="Engineering Experience"
          description="Production systems built, scaled, and hardened across backend teams."
        />
        <div className="relative space-y-6 before:absolute before:top-6 before:bottom-6 before:left-5 before:hidden before:w-px before:bg-[var(--border-hairline)] sm:before:block">
          {experience.map((exp) => (
            <div key={exp.id ?? exp.company} className="relative sm:pl-14">
              <span
                aria-hidden="true"
                className="absolute top-6 left-[15px] hidden h-2.5 w-2.5 rounded-full border-2 border-[var(--bg-canvas)] bg-[var(--accent)] sm:block"
              />
              <div className="df-card p-6">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-4">
                  <div className="flex items-center gap-2.5">
                    <Briefcase className="h-4 w-4 text-[var(--accent)]" />
                    <h3 className="text-lg font-bold tracking-tight text-[var(--text-primary)]">{exp.company}</h3>
                  </div>
                  <span className="font-mono text-xs text-[var(--text-muted)]">{exp.period}</span>
                </div>
                <div className="mt-5 space-y-6">
                  {exp.roles.map((role) => (
                    <div key={role.title}>
                      <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <h4 className="font-semibold text-[var(--text-primary)]">{role.title}</h4>
                        <span className="font-mono text-xs text-[var(--text-muted)]">{role.period}</span>
                      </div>
                      <ul className="mt-3 space-y-3.5">
                        {role.highlights.map((hl, i) => (
                          <li key={i} className="text-sm leading-relaxed text-[var(--text-secondary)]">
                            <p>{hl.text}</p>
                            <div className="mt-2 flex flex-wrap gap-1.5">
                              {hl.stack.map((tech) => (
                                <Badge key={tech}>{tech}</Badge>
                              ))}
                            </div>
                          </li>
                        ))}
                      </ul>
                    </div>
                  ))}
                </div>
              </div>
            </div>
          ))}
        </div>
      </section>

      <section className="mt-16">
        <SectionHeader eyebrow="Stack Depth" title="Focus Areas" />
        <div className="grid gap-4 md:grid-cols-2">
          {expertise.map((item) => (
            <div key={item.id ?? item.title} className="df-card p-5">
              <div className="flex items-center gap-2.5">
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--accent-soft)] text-[var(--accent)]">
                  <CapabilityIcon name={item.icon} className="h-4 w-4" />
                </span>
                <p className="font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">{item.domain}</p>
              </div>
              <h3 className="mt-2.5 font-semibold text-[var(--text-primary)]">{item.title}</h3>
              <p className="mt-1.5 text-sm leading-relaxed text-[var(--text-secondary)]">{item.description}</p>
              <div className="mt-3.5 flex flex-wrap gap-1.5">
                {item.tags.map((t) => (
                  <Badge key={t}>{t}</Badge>
                ))}
              </div>
            </div>
          ))}
        </div>
      </section>
    </div>
  );
}
