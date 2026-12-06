import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight,
  CheckCircle2,
  Clock,
  FileDown,
  Globe,
  Mail,
  MapPin,
  Package,
  Send,
  ShieldCheck,
} from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { useApp } from '@/context/AppContext';
import type { PortfolioPayload } from '@/types/api';
import { Badge, Button, PageLoader, SectionHeader, formatDate } from '@/components/ui/Primitives';
import { SystemsBlueprint3D } from '@/components/ui/SystemsBlueprint3D';

export function HomePage() {
  const { site, notify } = useApp();
  const [data, setData] = useState<PortfolioPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [domainFilter, setDomainFilter] = useState<string>('all');

  // Hire / Contact inquiry form state
  const [inquiry, setInquiry] = useState({
    name: '',
    email: '',
    company: '',
    type: 'hiring',
    subject: '',
    message: '',
  });
  const [submitting, setSubmitting] = useState(false);
  const [submitted, setSubmitted] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);

  useEffect(() => {
    api
      .get<PortfolioPayload>('/portfolio')
      .then(setData)
      .finally(() => setLoading(false));
  }, []);

  if (loading || !data) {
    return <PageLoader label="Loading portfolio telemetry..." />;
  }

  const { author, engineering_standards, expertise, projects, stats, featured_posts, featured_products } = data;
  const domains = ['all', ...Array.from(new Set(expertise.map((item) => item.domain)))];
  const filteredExpertise = domainFilter === 'all' ? expertise : expertise.filter((item) => item.domain === domainFilter);

  const handleInquirySubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    setFormError(null);
    try {
      const res = await api.post<{ message: string }>('/inquiries', inquiry);
      setSubmitted(true);
      setInquiry({ name: '', email: '', company: '', type: 'hiring', subject: '', message: '' });
      notify(res.message, 'success');
    } catch (err) {
      setFormError(err instanceof ApiError ? err.firstError() : 'Could not send inquiry. Please check all fields.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="mx-auto max-w-6xl px-4 sm:px-6">
      {/* Hero */}
      <section className="grid items-center gap-10 py-14 lg:grid-cols-12 lg:py-20">
        <div className="lg:col-span-7">
          <div className="mb-5 flex flex-wrap items-center gap-2.5 text-xs font-medium text-[var(--text-secondary)]">
            <Badge tone="emerald">{author.availability_text}</Badge>
            <span className="inline-flex items-center gap-1 font-mono text-[11px] text-[var(--text-muted)]">
              <MapPin className="h-3.5 w-3.5" /> {author.location}
            </span>
            <span className="inline-flex items-center gap-1 font-mono text-[11px] text-[var(--text-muted)]">
              <Globe className="h-3.5 w-3.5" /> {author.work_preference}
            </span>
          </div>

          <h1 className="text-4xl font-bold tracking-tight text-[var(--text-primary)] sm:text-5xl lg:text-[3.25rem] lg:leading-[1.08]">
            {author.name}
          </h1>
          <p className="mt-2 font-mono text-sm font-medium text-[var(--accent)]">{author.role}</p>
          <p className="mt-5 max-w-2xl text-base leading-relaxed text-[var(--text-secondary)] sm:text-lg">
            {author.tagline}
          </p>

          <div className="mt-8 flex flex-wrap items-center gap-3">
            <a href="#hire-me">
              <Button size="lg" variant="primary">
                <Mail className="h-4 w-4" /> Discuss a Senior Role
              </Button>
            </a>

            {author.cv_action.visible && (
              author.cv_action.mode === 'resume' ? (
                <Link to="/resume">
                  <Button size="lg" variant="secondary">
                    <FileDown className="h-4 w-4" /> {author.cv_action.label}
                  </Button>
                </Link>
              ) : (
                <a
                  href={author.cv_action.url}
                  target={author.cv_action.external ? '_blank' : undefined}
                  rel={author.cv_action.external ? 'noopener noreferrer' : undefined}
                >
                  <Button size="lg" variant="secondary">
                    <FileDown className="h-4 w-4" /> {author.cv_action.label}
                  </Button>
                </a>
              )
            )}

            <Link to="/marketplace">
              <Button size="lg" variant="ghost">
                Explore Packages <ArrowRight className="h-4 w-4" />
              </Button>
            </Link>
          </div>

          {/* Crisp Telemetry Strip */}
          <div className="mt-10 grid grid-cols-2 gap-4 border-t border-[var(--border-hairline)] pt-6 sm:grid-cols-4">
            {stats.map((stat) => (
              <div key={stat.label}>
                <p className="font-mono text-2xl font-bold tracking-tight text-[var(--text-primary)]">{stat.value}</p>
                <p className="mt-0.5 text-xs text-[var(--text-muted)]">{stat.label}</p>
              </div>
            ))}
          </div>
        </div>

        <div className="lg:col-span-5">
          <SystemsBlueprint3D phpVersion={site?.php_version ?? '8.5'} />
        </div>
      </section>

      {/* Verifiable Production Standards */}
      <section className="border-t border-[var(--border-hairline)] py-14">
        <SectionHeader
          eyebrow="Live Proof in This Codebase"
          title="Production Engineering Standards"
          description="Every architectural claim below is verified continuously in CI on PHP 8.5, Larastan Level 7, strict TypeScript, and Pest."
        />
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {engineering_standards.map((std) => (
            <div key={std.label} className="df-card p-5">
              <p className="font-mono text-[11px] uppercase tracking-wider text-[var(--text-muted)]">{std.label}</p>
              <p className="mt-1.5 text-base font-bold tracking-tight text-[var(--text-primary)]">{std.value}</p>
              <p className="mt-2 text-xs leading-relaxed text-[var(--text-secondary)]">{std.detail}</p>
            </div>
          ))}
        </div>
      </section>

      {/* Production Case Studies */}
      <section className="border-t border-[var(--border-hairline)] py-14">
        <SectionHeader
          eyebrow="Selected Systems"
          title="Production Architecture Case Studies"
          description="Outcome first, mechanism second — real throughput, latency, and reliability work."
          action={
            <Link to="/about">
              <Button variant="secondary" size="sm">
                Full Experience <ArrowRight className="h-3.5 w-3.5" />
              </Button>
            </Link>
          }
        />
        <div className="grid gap-5 md:grid-cols-2">
          {projects.map((project) => (
            <article key={project.name} className="df-card df-card-hover flex flex-col justify-between p-6">
              <div>
                <div className="flex items-start justify-between gap-3">
                  <div>
                    <h3 className="text-lg font-bold tracking-tight text-[var(--text-primary)]">{project.name}</h3>
                    <p className="mt-0.5 font-mono text-xs text-[var(--text-muted)]">
                      {project.role} · {project.scale}
                    </p>
                  </div>
                  <Badge tone="emerald">{project.metric}</Badge>
                </div>
                <p className="mt-4 text-sm font-medium text-[var(--text-primary)]">{project.outcome}</p>
                <p className="mt-2.5 text-xs leading-relaxed text-[var(--text-secondary)]">{project.architecture_notes}</p>
              </div>
              <div className="mt-5 flex flex-wrap gap-1.5 border-t border-[var(--border-hairline)] pt-4">
                {project.stack.map((tech) => (
                  <Badge key={tech}>{tech}</Badge>
                ))}
              </div>
            </article>
          ))}
        </div>
      </section>

      {/* Capabilities Matrix */}
      <section className="border-t border-[var(--border-hairline)] py-14">
        <SectionHeader
          eyebrow="Technical Depth"
          title="Core Engineering Capabilities"
          action={
            <div className="flex flex-wrap gap-1.5">
              {domains.map((domain) => (
                <button
                  key={domain}
                  type="button"
                  onClick={() => setDomainFilter(domain)}
                  className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-xs capitalize transition-colors ${
                    domainFilter === domain
                      ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                      : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  {domain}
                </button>
              ))}
            </div>
          }
        />
        <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
          {filteredExpertise.map((item) => (
            <div key={item.title} className="df-card p-5">
              <h3 className="text-base font-semibold text-[var(--text-primary)]">{item.title}</h3>
              <p className="mt-2 text-sm leading-relaxed text-[var(--text-secondary)]">{item.description}</p>
              <div className="mt-4 flex flex-wrap gap-1.5">
                {item.tags.map((tag) => (
                  <Badge key={tag}>{tag}</Badge>
                ))}
              </div>
            </div>
          ))}
        </div>
      </section>

      {/* Featured Marketplace Packages */}
      {featured_products.length > 0 && (
        <section className="border-t border-[var(--border-hairline)] py-14">
          <SectionHeader
            eyebrow="Digital Storefront"
            title="Production Packages & Kits"
            description="Downloadable Laravel architectures and kits backed by real invoice generation and zero-simulation payment drivers."
            action={
              <Link to="/marketplace">
                <Button variant="secondary" size="sm">
                  All Packages <ArrowRight className="h-3.5 w-3.5" />
                </Button>
              </Link>
            }
          />
          <div className="grid gap-5 md:grid-cols-2">
            {featured_products.map((product) => (
              <Link
                key={product.id}
                to={`/marketplace/${product.slug}`}
                className="df-card df-card-hover flex flex-col justify-between p-6"
              >
                <div>
                  <div className="flex items-center justify-between gap-2">
                    <span className="inline-flex items-center gap-1.5 font-mono text-xs text-[var(--text-muted)]">
                      <Package className="h-3.5 w-3.5 text-[var(--accent)]" />
                      {product.category?.name ?? 'Laravel Package'} · v{product.version}
                    </span>
                    <Badge tone={product.is_free ? 'emerald' : 'amber'}>{product.formatted_price}</Badge>
                  </div>
                  <h3 className="mt-3 text-lg font-bold text-[var(--text-primary)]">{product.name}</h3>
                  <p className="mt-1.5 text-sm text-[var(--text-secondary)]">{product.tagline}</p>
                </div>
                <div className="mt-5 flex items-center justify-between border-t border-[var(--border-hairline)] pt-3 text-xs text-[var(--text-muted)]">
                  <span>{product.license_label}</span>
                  <span className="font-mono text-[var(--accent)]">Inspect package →</span>
                </div>
              </Link>
            ))}
          </div>
        </section>
      )}

      {/* Recent Engineering Articles */}
      {featured_posts.length > 0 && (
        <section className="border-t border-[var(--border-hairline)] py-14">
          <SectionHeader
            eyebrow="Technical Writing"
            title="Recent Engineering Notes"
            action={
              <Link to="/blog">
                <Button variant="secondary" size="sm">
                  All Articles <ArrowRight className="h-3.5 w-3.5" />
                </Button>
              </Link>
            }
          />
          <div className="grid gap-5 md:grid-cols-3">
            {featured_posts.slice(0, 3).map((post) => (
              <Link key={post.id} to={`/blog/${post.slug}`} className="df-card df-card-hover flex flex-col justify-between p-5">
                <div>
                  <div className="flex items-center justify-between gap-2 text-xs text-[var(--text-muted)]">
                    <span className="font-mono">{post.category?.name ?? 'Engineering'}</span>
                    <span className="inline-flex items-center gap-1 font-mono">
                      <Clock className="h-3 w-3" /> {post.reading_time}m
                    </span>
                  </div>
                  <h3 className="mt-2.5 text-base font-bold leading-snug text-[var(--text-primary)]">{post.title}</h3>
                  {post.excerpt && (
                    <p className="mt-2 line-clamp-3 text-sm text-[var(--text-secondary)]">{post.excerpt}</p>
                  )}
                </div>
                <p className="mt-4 font-mono text-[11px] text-[var(--text-muted)]">{formatDate(post.published_at)}</p>
              </Link>
            ))}
          </div>
        </section>
      )}

      {/* Direct Recruiter / Architecture Inquiry */}
      <section id="hire-me" className="border-t border-[var(--border-hairline)] py-14">
        <div className="grid gap-8 lg:grid-cols-12">
          <div className="lg:col-span-5">
            <p className="font-mono text-xs font-medium uppercase tracking-wider text-[var(--accent)]">Direct Contact</p>
            <h2 className="mt-1.5 text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-3xl">
              Hiring for a Senior or Staff Laravel Role?
            </h2>
            <p className="mt-3 text-sm leading-relaxed text-[var(--text-secondary)]">
              Send role details, architecture consulting scope, or interview scheduling notes directly into my tracked inbox.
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
            <div className="mt-6 flex items-center gap-2 text-xs text-[var(--text-muted)]">
              <ShieldCheck className="h-4 w-4 text-[var(--accent)]" />
              <span>Submitted via rate-limited REST endpoint <code>POST /api/v1/inquiries</code>.</span>
            </div>
          </div>

          <div className="df-card p-6 lg:col-span-7">
            {submitted ? (
              <div className="flex flex-col items-center justify-center py-10 text-center">
                <CheckCircle2 className="h-10 w-10 text-[var(--accent)]" />
                <h3 className="mt-3 text-lg font-bold text-[var(--text-primary)]">Inquiry Logged</h3>
                <p className="mt-1 max-w-md text-sm text-[var(--text-secondary)]">
                  Thank you for reaching out. Your note is recorded in the admin inquiry queue and I will reply promptly.
                </p>
                <Button className="mt-5" variant="secondary" onClick={() => setSubmitted(false)}>
                  Send Another Message
                </Button>
              </div>
            ) : (
              <form onSubmit={(e) => void handleInquirySubmit(e)} className="space-y-4">
                {formError && (
                  <div className="rounded-lg border border-red-500/30 bg-[var(--danger-soft)] px-3.5 py-2.5 text-xs text-[var(--danger-ink)]">
                    {formError}
                  </div>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]" htmlFor="inq-name">
                      Your Name *
                    </label>
                    <input
                      id="inq-name"
                      required
                      className="df-input"
                      value={inquiry.name}
                      onChange={(e) => setInquiry({ ...inquiry, name: e.target.value })}
                      placeholder="Alex Rivera"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]" htmlFor="inq-email">
                      Work Email *
                    </label>
                    <input
                      id="inq-email"
                      type="email"
                      required
                      className="df-input"
                      value={inquiry.email}
                      onChange={(e) => setInquiry({ ...inquiry, email: e.target.value })}
                      placeholder="alex@company.com"
                    />
                  </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]" htmlFor="inq-company">
                      Company / Team
                    </label>
                    <input
                      id="inq-company"
                      className="df-input"
                      value={inquiry.company}
                      onChange={(e) => setInquiry({ ...inquiry, company: e.target.value })}
                      placeholder="Acme Cloud"
                    />
                  </div>
                  <div>
                    <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]" htmlFor="inq-type">
                      Inquiry Type
                    </label>
                    <select
                      id="inq-type"
                      className="df-input"
                      value={inquiry.type}
                      onChange={(e) => setInquiry({ ...inquiry, type: e.target.value })}
                    >
                      <option value="hiring">Full-Time Senior / Staff Role</option>
                      <option value="consulting">Architecture / Audit Consulting</option>
                      <option value="support">Package / Commercial License</option>
                      <option value="general">General Engineering Inquiry</option>
                    </select>
                  </div>
                </div>

                <div>
                  <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]" htmlFor="inq-subject">
                    Subject *
                  </label>
                  <input
                    id="inq-subject"
                    required
                    className="df-input"
                    value={inquiry.subject}
                    onChange={(e) => setInquiry({ ...inquiry, subject: e.target.value })}
                    placeholder="Senior Laravel Backend Engineer — Remote"
                  />
                </div>

                <div>
                  <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]" htmlFor="inq-message">
                    Details *
                  </label>
                  <textarea
                    id="inq-message"
                    required
                    rows={4}
                    className="df-input"
                    value={inquiry.message}
                    onChange={(e) => setInquiry({ ...inquiry, message: e.target.value })}
                    placeholder="Share role scope, stack, team size, or timeline..."
                  />
                </div>

                <Button type="submit" loading={submitting} className="w-full sm:w-auto">
                  <Send className="h-4 w-4" /> Send Inquiry
                </Button>
              </form>
            )}
          </div>
        </div>
      </section>
    </div>
  );
}
