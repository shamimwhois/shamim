import { Link } from 'react-router-dom';
import { ArrowRight, Briefcase, FileDown, MapPin, RefreshCcw } from 'lucide-react';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import type { PortfolioPayload } from '@/types/api';
import {
  Alert,
  Badge,
  Breadcrumbs,
  Button,
  SectionHeader,
  StatCard,
  StatGridSkeleton,
  TableSkeleton,
} from '@/design-system';

export function AboutPage() {
  useDocumentTitle('About & Experience');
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

  const { author, experience, expertise, stats } = data;

  return (
    <div className="mx-auto max-w-5xl px-4 py-14 sm:px-6">
      <Breadcrumbs items={[{ label: 'Portfolio', to: '/' }, { label: 'About' }]} className="mb-8" />

      <div className="max-w-3xl">
        <p className="font-mono text-xs uppercase tracking-wider text-[var(--accent)]">Engineering Profile</p>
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
            <a
              href={author.cv_action.url}
              target={author.cv_action.external ? '_blank' : undefined}
              rel={author.cv_action.external ? 'noopener noreferrer' : undefined}
            >
              <Button variant="primary">
                <FileDown className="h-4 w-4" /> {author.cv_action.label}
              </Button>
            </a>
          )}
          <Link to="/resume">
            <Button variant={author.cv_action.visible && author.cv_action.mode !== 'resume' ? 'secondary' : 'primary'}>
              View ATS Resume
            </Button>
          </Link>
          <Link to="/#hire-me">
            <Button variant="secondary">
              Contact Directly <ArrowRight className="h-4 w-4" />
            </Button>
          </Link>
        </div>
      </div>

      <div className="mt-12 grid grid-cols-2 gap-4 sm:grid-cols-4">
        {stats.map((stat) => (
          <StatCard key={stat.label} label={stat.label} value={stat.value} />
        ))}
      </div>

      <section className="mt-16">
        <SectionHeader
          eyebrow="Career History"
          title="Engineering Experience"
          description="Production systems built, scaled, and hardened across backend teams."
        />
        <div className="relative space-y-6 before:absolute before:top-6 before:bottom-6 before:left-5 before:hidden before:w-px before:bg-[var(--border-hairline)] sm:before:block">
          {experience.map((exp) => (
            <div key={exp.company} className="relative sm:pl-14">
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
            <div key={item.title} className="df-card p-5">
              <p className="font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">{item.domain}</p>
              <h3 className="mt-1 font-semibold text-[var(--text-primary)]">{item.title}</h3>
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
