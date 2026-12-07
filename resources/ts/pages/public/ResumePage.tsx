import { FileDown, Printer, RefreshCcw } from 'lucide-react';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import type { PortfolioPayload } from '@/types/api';
import { Alert, Badge, Breadcrumbs, Button, ButtonLink, TableSkeleton } from '@/design-system';

export function ResumePage() {
  useDocumentTitle('ATS Resume & CV');
  const { data, loading, error, reload } = useResource<PortfolioPayload>('/portfolio');

  if (loading) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6">
        <TableSkeleton rows={6} />
      </div>
    );
  }

  if (error || !data) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-20 sm:px-6">
        <Alert tone="danger" title="Could not load resume">
          <p>{error ?? 'Please try again.'}</p>
          <Button size="sm" variant="secondary" className="mt-3" onClick={reload}>
            <RefreshCcw className="h-3.5 w-3.5" /> Retry
          </Button>
        </Alert>
      </div>
    );
  }

  const { author, experience, projects, expertise } = data;
  const cv = author.cv_action;

  return (
    <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6">
      <div className="no-print mb-6 flex flex-wrap items-center justify-between gap-3">
        <Breadcrumbs items={[{ label: 'Portfolio', to: '/' }, { label: 'ATS Resume' }]} />
        <div className="flex flex-wrap gap-2">
          {cv.visible && cv.mode !== 'resume' && (
            <ButtonLink href={cv.url} external={cv.external} variant="primary" size="sm">
              <FileDown className="h-4 w-4" /> {cv.label}
            </ButtonLink>
          )}
          <Button variant="secondary" size="sm" onClick={() => window.print()}>
            <Printer className="h-4 w-4" /> Print / Save PDF
          </Button>
        </div>
      </div>

      <article className="df-card overflow-hidden">
        <div className="h-1 w-full bg-[var(--accent)]" />
        <div className="p-8 sm:p-11">
          <header className="border-b border-[var(--border-hairline)] pb-6">
            <div className="flex flex-wrap items-start justify-between gap-4">
              <div>
                <h1 className="text-3xl font-bold tracking-[-0.025em] text-[var(--text-primary)]">{author.name}</h1>
                <p className="mt-1 font-mono text-sm font-medium text-[var(--accent)]">
                  {author.role} · {author.years_of_experience}+ Years
                </p>
              </div>
              <div className="space-y-0.5 text-left font-mono text-xs text-[var(--text-secondary)] sm:text-right">
                <p>{author.location}</p>
                <p>{author.work_preference} · {author.timezone}</p>
                {author.links.email && <p>{author.links.email.handle ?? author.links.email.url.replace('mailto:', '')}</p>}
                {author.links.github && <p>{author.links.github.url.replace('https://', '')}</p>}
                {author.links.linkedin && <p>{author.links.linkedin.url.replace('https://', '')}</p>}
              </div>
            </div>
            <p className="mt-4 text-sm leading-relaxed text-[var(--text-secondary)]">{author.bio}</p>
          </header>

          <section className="mt-7">
            <h2 className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--accent)]">
              Technical Core
            </h2>
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
              {expertise.map((area) => (
                <div key={area.id ?? area.title} className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/55 p-3.5">
                  <p className="text-xs font-semibold text-[var(--text-primary)]">{area.title}</p>
                  <p className="mt-1 font-mono text-[11px] leading-relaxed text-[var(--text-secondary)]">
                    {area.tags.join(' · ')}
                  </p>
                </div>
              ))}
            </div>
          </section>

          <section className="mt-8">
            <h2 className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--accent)]">
              Professional Experience
            </h2>
            <div className="mt-4 space-y-6">
              {experience.map((exp) => (
                <div key={exp.id ?? exp.company}>
                  <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 className="text-base font-bold text-[var(--text-primary)]">{exp.company}</h3>
                    <span className="font-mono text-xs text-[var(--text-muted)]">{exp.period}</span>
                  </div>
                  {exp.roles.map((role) => (
                    <div key={role.title} className="mt-2">
                      <p className="text-sm font-medium text-[var(--text-secondary)]">
                        {role.title} <span className="font-mono text-xs text-[var(--text-muted)]">({role.period})</span>
                      </p>
                      <ul className="mt-2 list-disc space-y-1.5 pl-5 text-sm leading-relaxed text-[var(--text-secondary)]">
                        {role.highlights.map((h, i) => (
                          <li key={i}>{h.text}</li>
                        ))}
                      </ul>
                    </div>
                  ))}
                </div>
              ))}
            </div>
          </section>

          <section className="mt-8 border-t border-[var(--border-hairline)] pt-6">
            <h2 className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--accent)]">
              Selected Open-Source &amp; Production Systems
            </h2>
            <div className="mt-3 space-y-3">
              {(projects.filter((p) => p.is_featured !== false).length > 0
                ? projects.filter((p) => p.is_featured !== false)
                : projects
              ).map((p) => (
                <div key={p.id ?? p.name} className="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                  <div>
                    {p.repo_url ? (
                      <a
                        href={p.repo_url}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-semibold text-[var(--text-primary)] underline-offset-2 hover:text-[var(--accent)] hover:underline"
                      >
                        {p.name}
                      </a>
                    ) : (
                      <span className="font-semibold text-[var(--text-primary)]">{p.name}</span>
                    )}
                    <span className="text-sm text-[var(--text-secondary)]"> — {p.outcome}</span>
                  </div>
                  <Badge tone="emerald" className="shrink-0">{p.metric}</Badge>
                </div>
              ))}
            </div>
          </section>
        </div>
      </article>
    </div>
  );
}
