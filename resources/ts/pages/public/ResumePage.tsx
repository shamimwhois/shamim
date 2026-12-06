import { useEffect, useState } from 'react';
import { FileDown, Printer } from 'lucide-react';
import { api } from '@/lib/api';
import type { PortfolioPayload } from '@/types/api';
import { Badge, Button, PageLoader } from '@/components/ui/Primitives';

export function ResumePage() {
  const [data, setData] = useState<PortfolioPayload | null>(null);

  useEffect(() => {
    api.get<PortfolioPayload>('/portfolio').then(setData);
  }, []);

  if (!data) return <PageLoader label="Loading ATS resume..." />;

  const { author, experience, projects, expertise } = data;
  const cv = author.cv_action;

  return (
    <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6">
      <div className="no-print mb-6 flex flex-wrap items-center justify-between gap-3">
        <p className="font-mono text-xs text-[var(--text-muted)]">ATS-Structured Engineering Curriculum Vitae</p>
        <div className="flex flex-wrap gap-2">
          {cv.visible && cv.mode !== 'resume' && (
            <a
              href={cv.url}
              target={cv.external ? '_blank' : undefined}
              rel={cv.external ? 'noopener noreferrer' : undefined}
            >
              <Button variant="primary" size="sm">
                <FileDown className="h-4 w-4" /> {cv.label}
              </Button>
            </a>
          )}
          <Button variant="secondary" size="sm" onClick={() => window.print()}>
            <Printer className="h-4 w-4" /> Print / Save PDF
          </Button>
        </div>
      </div>

      <article className="df-card p-8 sm:p-10">
        <header className="border-b border-[var(--border-hairline)] pb-6">
          <div className="flex flex-wrap items-start justify-between gap-4">
            <div>
              <h1 className="text-3xl font-bold tracking-tight text-[var(--text-primary)]">{author.name}</h1>
              <p className="mt-1 font-mono text-sm font-medium text-[var(--accent)]">{author.role}</p>
            </div>
            <div className="text-left font-mono text-xs text-[var(--text-secondary)] sm:text-right">
              <p>{author.location}</p>
              <p>{author.work_preference} · {author.timezone}</p>
              <p>{author.links.github?.url?.replace('https://', '')}</p>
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
              <div key={area.title} className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 p-3">
                <p className="text-xs font-semibold text-[var(--text-primary)]">{area.title}</p>
                <p className="mt-1 font-mono text-[11px] text-[var(--text-secondary)]">{area.tags.join(' · ')}</p>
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
              <div key={exp.company}>
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                  <h3 className="text-base font-bold text-[var(--text-primary)]">{exp.company}</h3>
                  <span className="font-mono text-xs text-[var(--text-muted)]">{exp.period}</span>
                </div>
                {exp.roles.map((role) => (
                  <div key={role.title} className="mt-2">
                    <p className="text-sm font-medium text-[var(--text-secondary)]">
                      {role.title} <span className="font-mono text-xs text-[var(--text-muted)]">({role.period})</span>
                    </p>
                    <ul className="mt-2 list-disc space-y-1.5 pl-5 text-sm text-[var(--text-secondary)]">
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
            Selected Architecture Impact
          </h2>
          <div className="mt-3 space-y-3">
            {projects.map((p) => (
              <div key={p.name} className="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                <div>
                  <span className="font-semibold text-[var(--text-primary)]">{p.name}</span>
                  <span className="text-sm text-[var(--text-secondary)]"> — {p.outcome}</span>
                </div>
                <Badge tone="emerald" className="shrink-0">{p.metric}</Badge>
              </div>
            ))}
          </div>
        </section>
      </article>
    </div>
  );
}
