import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Briefcase, MapPin } from 'lucide-react';
import { api } from '@/lib/api';
import type { PortfolioPayload } from '@/types/api';
import { Badge, Button, PageLoader, SectionHeader } from '@/components/ui/Primitives';

export function AboutPage() {
  const [data, setData] = useState<PortfolioPayload | null>(null);

  useEffect(() => {
    api.get<PortfolioPayload>('/portfolio').then(setData);
  }, []);

  if (!data) return <PageLoader label="Loading engineering profile..." />;

  const { author, experience, expertise, stats } = data;

  return (
    <div className="mx-auto max-w-5xl px-4 py-14 sm:px-6">
      <div className="max-w-3xl">
        <p className="font-mono text-xs uppercase tracking-wider text-[var(--accent)]">About</p>
        <h1 className="mt-2 text-4xl font-bold tracking-tight text-[var(--text-primary)]">{author.name}</h1>
        <p className="mt-1 font-mono text-sm text-[var(--text-muted)]">
          {author.role} · <MapPin className="inline h-3.5 w-3.5" /> {author.location}
        </p>
        <div className="mt-6 space-y-4 text-base leading-relaxed text-[var(--text-secondary)]">
          {author.long_bio.split('\n\n').map((para, idx) => (
            <p key={idx}>{para}</p>
          ))}
        </div>
        <div className="mt-7 flex flex-wrap gap-3">
          <Link to="/resume">
            <Button variant="primary">View ATS Resume</Button>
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
          <div key={stat.label} className="df-card p-4">
            <p className="font-mono text-2xl font-bold text-[var(--text-primary)]">{stat.value}</p>
            <p className="mt-1 text-xs text-[var(--text-muted)]">{stat.label}</p>
          </div>
        ))}
      </div>

      <section className="mt-16">
        <SectionHeader eyebrow="Career History" title="Engineering Experience" />
        <div className="space-y-6">
          {experience.map((exp) => (
            <div key={exp.company} className="df-card p-6">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-4">
                <div className="flex items-center gap-2.5">
                  <Briefcase className="h-4 w-4 text-[var(--accent)]" />
                  <h3 className="text-lg font-bold text-[var(--text-primary)]">{exp.company}</h3>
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
                    <ul className="mt-3 space-y-3">
                      {role.highlights.map((hl, i) => (
                        <li key={i} className="text-sm leading-relaxed text-[var(--text-secondary)]">
                          <p>{hl.text}</p>
                          <div className="mt-1.5 flex flex-wrap gap-1.5">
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
          ))}
        </div>
      </section>

      <section className="mt-16">
        <SectionHeader eyebrow="Stack Depth" title="Focus Areas" />
        <div className="grid gap-4 md:grid-cols-2">
          {expertise.map((item) => (
            <div key={item.title} className="df-card p-5">
              <h3 className="font-semibold text-[var(--text-primary)]">{item.title}</h3>
              <p className="mt-1.5 text-sm text-[var(--text-secondary)]">{item.description}</p>
              <div className="mt-3 flex flex-wrap gap-1.5">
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
