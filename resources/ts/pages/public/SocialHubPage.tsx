import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ExternalLink, Package, Rss } from 'lucide-react';
import { api } from '@/lib/api';
import type { PostSummary, Product, SocialLink } from '@/types/api';
import { Badge, PageLoader, formatDate } from '@/components/ui/Primitives';

interface SocialPayload {
  profile: {
    name: string;
    role: string;
    bio: string;
    location: string;
    availability_text: string;
    links: Record<string, SocialLink>;
    feed_url: string;
  };
  dispatches: PostSummary[];
  recent_releases: Product[];
}

export function SocialHubPage() {
  const [data, setData] = useState<SocialPayload | null>(null);

  useEffect(() => {
    api.get<SocialPayload>('/social').then(setData);
  }, []);

  if (!data) return <PageLoader label="Loading Social Hub..." />;

  const { profile, dispatches, recent_releases } = data;
  const channels = Object.entries(profile.links);

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <div className="grid gap-8 lg:grid-cols-12">
        <aside className="space-y-5 lg:col-span-4">
          <div className="df-card p-6">
            <Badge tone="emerald">{profile.availability_text}</Badge>
            <h1 className="mt-3 text-2xl font-bold tracking-tight text-[var(--text-primary)]">{profile.name}</h1>
            <p className="mt-0.5 font-mono text-xs text-[var(--accent)]">{profile.role}</p>
            <p className="mt-3 text-sm leading-relaxed text-[var(--text-secondary)]">{profile.bio}</p>

            <div className="mt-5 space-y-2 border-t border-[var(--border-hairline)] pt-4">
              {channels.map(([key, link]) => (
                <a
                  key={key}
                  href={link.url}
                  target={link.url.startsWith('http') ? '_blank' : undefined}
                  rel={link.url.startsWith('http') ? 'noopener noreferrer' : undefined}
                  className="flex items-center justify-between rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 px-3 py-2 text-sm font-medium text-[var(--text-primary)] hover:border-[var(--accent)]"
                >
                  <span>{link.label}</span>
                  <span className="inline-flex items-center gap-1 font-mono text-xs text-[var(--text-muted)]">
                    {link.handle ?? 'Open'}
                    {key === 'rss' ? <Rss className="h-3.5 w-3.5" /> : <ExternalLink className="h-3.5 w-3.5" />}
                  </span>
                </a>
              ))}
            </div>
          </div>

          {recent_releases.length > 0 && (
            <div className="df-card p-5">
              <p className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                Latest Shipped Packages
              </p>
              <div className="mt-3 space-y-3">
                {recent_releases.map((pkg) => (
                  <Link
                    key={pkg.id}
                    to={`/marketplace/${pkg.slug}`}
                    className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] pb-2.5 last:border-0 last:pb-0"
                  >
                    <div className="min-w-0">
                      <p className="truncate text-sm font-semibold text-[var(--text-primary)]">{pkg.name}</p>
                      <p className="font-mono text-[11px] text-[var(--text-muted)]">
                        <Package className="mr-1 inline h-3 w-3" />v{pkg.version}
                      </p>
                    </div>
                    <Badge tone={pkg.is_free ? 'emerald' : 'amber'}>{pkg.formatted_price}</Badge>
                  </Link>
                ))}
              </div>
            </div>
          )}
        </aside>

        <section className="space-y-4 lg:col-span-8">
          <div className="flex items-center justify-between">
            <h2 className="text-xl font-bold tracking-tight text-[var(--text-primary)]">Engineering Dispatches</h2>
            <a href={profile.feed_url} className="inline-flex items-center gap-1.5 font-mono text-xs text-[var(--accent)] hover:underline">
              <Rss className="h-3.5 w-3.5" /> Subscribe RSS
            </a>
          </div>

          {dispatches.map((post) => (
            <Link key={post.id} to={`/blog/${post.slug}`} className="df-card df-card-hover block p-5">
              <div className="flex items-center justify-between gap-2 font-mono text-xs text-[var(--text-muted)]">
                <span>{post.category?.name ?? 'Dispatch'}</span>
                <span>{formatDate(post.published_at)} · {post.reading_time} min</span>
              </div>
              <h3 className="mt-2 text-lg font-bold text-[var(--text-primary)]">{post.title}</h3>
              {post.excerpt && <p className="mt-1.5 text-sm text-[var(--text-secondary)]">{post.excerpt}</p>}
            </Link>
          ))}
        </section>
      </div>
    </div>
  );
}
