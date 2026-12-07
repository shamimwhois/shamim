import React, { useEffect, useRef, useState } from 'react';
import { Link, useLocation, useParams, useSearchParams } from 'react-router-dom';
import { ArrowLeft, ArrowUpRight, Clock, Eye, Hash, MessageSquare, Search, Send, X } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import type { Category, CommentItem, PaginationMeta, PostDetail, PostSummary, Tag, TocHeading } from '@/types/api';
import {
  Alert,
  ArticleSkeleton,
  Badge,
  Breadcrumbs,
  Button,
  ButtonLink,
  CardGridSkeleton,
  EmptyState,
  Pagination,
  formatDate,
} from '@/design-system';
import { SocialShareBar } from '@/components/blog/SocialShareBar';

interface PostsIndexResponse {
  data: PostSummary[];
  meta: PaginationMeta;
  facets: { categories: Category[]; tags: Tag[] };
}

export function BlogIndexPage() {
  useDocumentTitle('Engineering Writing');
  const [searchParams, setSearchParams] = useSearchParams();
  const [res, setRes] = useState<PostsIndexResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [queryInput, setQueryInput] = useState(searchParams.get('q') ?? '');

  const q = searchParams.get('q') ?? '';
  const category = searchParams.get('category') ?? '';
  const tag = searchParams.get('tag') ?? '';
  const page = Number(searchParams.get('page') ?? '1');

  useEffect(() => {
    setQueryInput(q);
  }, [q]);

  useEffect(() => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (q) params.set('q', q);
    if (category) params.set('category', category);
    if (tag) params.set('tag', tag);
    if (page > 1) params.set('page', String(page));

    api
      .get<PostsIndexResponse>(`/posts?${params.toString()}`)
      .then(setRes)
      .catch((err) => setError(err instanceof ApiError ? err.firstError() : 'Could not load articles.'))
      .finally(() => setLoading(false));
  }, [q, category, tag, page]);

  const applyFilter = (next: Record<string, string>) => {
    const merged = new URLSearchParams(searchParams);
    merged.delete('page');
    for (const [k, v] of Object.entries(next)) {
      if (v) merged.set(k, v);
      else merged.delete(k);
    }
    setSearchParams(merged);
  };

  const hasActiveFilter = Boolean(q || category || tag);

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <Breadcrumbs items={[{ label: 'Portfolio', to: '/' }, { label: 'Engineering Writing' }]} className="mb-6" />

      <div className="mb-8 flex flex-col justify-between gap-6 border-b border-[var(--border-hairline)] pb-8 md:flex-row md:items-end">
        <div className="max-w-2xl">
          <p className="font-mono text-xs uppercase tracking-wider text-[var(--accent)]">Engineering Writing</p>
          <h1 className="mt-1.5 text-3xl font-bold tracking-tight text-[var(--text-primary)] sm:text-4xl">
            Articles & Architecture Notes
          </h1>
          <p className="mt-2 text-sm leading-relaxed text-[var(--text-secondary)]">
            Deep dives into PHP 8.5, Laravel internals, MySQL query plans, payment gateway resilience, and TypeScript systems.
          </p>
        </div>

        <form
          onSubmit={(e) => {
            e.preventDefault();
            applyFilter({ q: queryInput.trim() });
          }}
          className="flex w-full gap-2 md:w-80"
        >
          <div className="relative flex-1">
            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-[var(--text-muted)]" />
            <input
              type="search"
              value={queryInput}
              onChange={(e) => setQueryInput(e.target.value)}
              placeholder="Search articles..."
              aria-label="Search articles"
              className="df-input pl-9"
            />
          </div>
          <Button type="submit" variant="secondary">Search</Button>
        </form>
      </div>

      {res?.facets && (
        <div className="mb-8 space-y-3">
          <div className="flex flex-wrap items-center gap-2">
            <button
              type="button"
              onClick={() => applyFilter({ category: '', tag: '' })}
              className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-xs transition-colors ${
                !category && !tag
                  ? 'border-[var(--accent)] bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
              }`}
            >
              All Topics
            </button>
            {res.facets.categories.map((cat) => (
              <button
                key={cat.id}
                type="button"
                onClick={() => applyFilter({ category: category === cat.slug ? '' : cat.slug, tag: '' })}
                className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-xs transition-colors ${
                  category === cat.slug
                    ? 'border-[var(--accent)] bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
                }`}
              >
                {cat.name} <span className="opacity-70">({cat.posts_count ?? 0})</span>
              </button>
            ))}
          </div>

          {res.facets.tags.length > 0 && (
            <div className="flex flex-wrap items-center gap-1.5">
              <span className="mr-1 inline-flex items-center gap-1 font-mono text-[11px] uppercase tracking-wider text-[var(--text-muted)]">
                <Hash className="h-3 w-3" /> Tags
              </span>
              {res.facets.tags.map((t) => {
                const active = tag === t.slug;
                return (
                  <button
                    key={t.id}
                    type="button"
                    onClick={() => applyFilter({ tag: active ? '' : t.slug })}
                    className={`cursor-pointer rounded-full border px-2.5 py-0.5 font-mono text-[11px] transition-colors ${
                      active
                        ? 'border-[var(--accent)] bg-[var(--accent-soft)] font-semibold text-[var(--accent-ink)]'
                        : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
                    }`}
                  >
                    #{t.name}
                  </button>
                );
              })}
            </div>
          )}

          {hasActiveFilter && (
            <div className="flex flex-wrap items-center gap-2 pt-1 text-xs">
              <span className="font-mono text-[var(--text-muted)]">Active filters:</span>
              {q && <Badge tone="emerald">q: &ldquo;{q}&rdquo;</Badge>}
              {category && <Badge tone="emerald">topic: {category}</Badge>}
              {tag && <Badge tone="emerald">#{tag}</Badge>}
              <button
                type="button"
                onClick={() => {
                  setQueryInput('');
                  setSearchParams({});
                }}
                className="inline-flex cursor-pointer items-center gap-1 font-mono text-xs text-[var(--text-muted)] underline-offset-2 hover:text-[var(--accent)] hover:underline"
              >
                <X className="h-3 w-3" /> Clear all
              </button>
            </div>
          )}
        </div>
      )}

      {error ? (
        <Alert tone="danger" title="Could not load articles">{error}</Alert>
      ) : loading ? (
        <CardGridSkeleton count={6} />
      ) : !res || res.data.length === 0 ? (
        <EmptyState
          title="No matching articles"
          description="Try clearing your search or selecting another topic or tag."
          action={
            <Button variant="secondary" onClick={() => { setQueryInput(''); setSearchParams({}); }}>
              Reset Filters
            </Button>
          }
        />
      ) : (
        <>
          <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            {res.data.map((post) => (
              <Link
                key={post.id}
                to={`/blog/${post.slug}`}
                className="df-card df-card-hover group flex flex-col justify-between p-6"
              >
                <div>
                  <div className="flex items-center justify-between gap-2 font-mono text-[11px] text-[var(--text-muted)]">
                    <span className="uppercase tracking-wider text-[var(--accent)]">{post.category?.name ?? 'Article'}</span>
                    <span className="inline-flex items-center gap-1">
                      <Clock className="h-3 w-3" /> {post.reading_time} min
                    </span>
                  </div>
                  <h2 className="mt-2.5 text-lg font-bold leading-snug text-[var(--text-primary)] transition-colors group-hover:text-[var(--accent)]">
                    {post.title}
                  </h2>
                  {post.excerpt && (
                    <p className="mt-2 line-clamp-3 text-sm leading-relaxed text-[var(--text-secondary)]">{post.excerpt}</p>
                  )}
                  {post.tags && post.tags.length > 0 && (
                    <div className="mt-3.5 flex flex-wrap gap-1.5">
                      {post.tags.slice(0, 3).map((t) => (
                        <span key={t.id} className="font-mono text-[11px] text-[var(--text-muted)]">
                          #{t.name}
                        </span>
                      ))}
                    </div>
                  )}
                </div>
                <div className="mt-5 flex items-center justify-between border-t border-[var(--border-hairline)] pt-3 text-xs text-[var(--text-muted)]">
                  <span className="font-mono">{formatDate(post.published_at)}</span>
                  <span className="inline-flex items-center gap-2 font-mono">
                    <span className="inline-flex items-center gap-1">
                      <Eye className="h-3.5 w-3.5" /> {post.view_count}
                    </span>
                    <ArrowUpRight className="h-3.5 w-3.5 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-[var(--accent)]" />
                  </span>
                </div>
              </Link>
            ))}
          </div>

          <Pagination
            meta={res.meta}
            onPageChange={(nextPage) => {
              const next = new URLSearchParams(searchParams);
              next.set('page', String(nextPage));
              setSearchParams(next);
            }}
          />
        </>
      )}
    </div>
  );
}

interface PostShowResponse {
  post: PostDetail;
  toc: TocHeading[];
  comments: CommentItem[];
  related: PostSummary[];
}

export function BlogShowPage() {
  const { slug } = useParams();
  const location = useLocation();
  const { user, notify } = useApp();
  const proseRef = useRef<HTMLDivElement | null>(null);
  const [data, setData] = useState<PostShowResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [notFound, setNotFound] = useState(false);
  const [commentBody, setCommentBody] = useState('');
  const [posting, setPosting] = useState(false);
  const [readProgress, setReadProgress] = useState(0);
  const [activeHeading, setActiveHeading] = useState<string>('');

  useDocumentTitle(data ? data.post.title : notFound ? 'Article Not Found' : 'Article');

  useEffect(() => {
    if (!slug) return;
    setLoading(true);
    setNotFound(false);
    setActiveHeading('');
    api
      .get<PostShowResponse>(`/posts/${slug}`)
      .then((res) => {
        setData(res);
        setActiveHeading(res.toc[0]?.id ?? '');
      })
      .catch(() => setNotFound(true))
      .finally(() => setLoading(false));
  }, [slug]);

  useEffect(() => {
    const updateProgress = () => {
      const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
      if (maxScroll <= 0) {
        setReadProgress(0);
        return;
      }
      setReadProgress(Math.min(100, Math.max(0, Math.round((window.scrollY / maxScroll) * 100))));
    };

    updateProgress();
    window.addEventListener('scroll', updateProgress, { passive: true });
    window.addEventListener('resize', updateProgress, { passive: true });
    return () => {
      window.removeEventListener('scroll', updateProgress);
      window.removeEventListener('resize', updateProgress);
    };
  }, [slug, loading]);

  // Active TOC scroll-spy via IntersectionObserver
  useEffect(() => {
    if (!data || data.toc.length === 0) return;

    const headings = data.toc
      .map((h) => document.getElementById(h.id))
      .filter((el): el is HTMLElement => el !== null);

    if (headings.length === 0) return;

    const observer = new IntersectionObserver(
      (entries) => {
        const visible = entries
          .filter((entry) => entry.isIntersecting)
          .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
        if (visible[0]?.target.id) {
          setActiveHeading(visible[0].target.id);
        }
      },
      { rootMargin: '-88px 0px -65% 0px', threshold: 0 },
    );

    headings.forEach((el) => observer.observe(el));
    return () => observer.disconnect();
  }, [data]);

  // Enhance Markdown <pre> blocks with language bar + Copy button
  useEffect(() => {
    const container = proseRef.current;
    if (!container || !data?.post.body_html) return;

    const cleanups: Array<() => void> = [];
    const pres = Array.from(container.querySelectorAll('pre'));

    pres.forEach((pre) => {
      if (pre.parentElement?.classList.contains('df-code-wrap')) return;

      const codeEl = pre.querySelector('code');
      const langMatch = codeEl?.className.match(/language-([\w-]+)/i);
      const language = langMatch?.[1] ?? 'code';

      const wrapper = document.createElement('div');
      wrapper.className = 'df-code-wrap';

      const bar = document.createElement('div');
      bar.className = 'df-code-bar';

      const label = document.createElement('span');
      label.textContent = language;

      const copyBtn = document.createElement('button');
      copyBtn.type = 'button';
      copyBtn.className = 'df-code-copy';
      copyBtn.textContent = 'Copy';
      copyBtn.setAttribute('aria-label', `Copy ${language} code block`);

      let resetTimer: number | undefined;
      const onCopy = () => {
        const raw = codeEl?.textContent ?? pre.textContent ?? '';
        const markCopied = () => {
          copyBtn.textContent = 'Copied';
          notify('Code copied to clipboard.', 'success');
          window.clearTimeout(resetTimer);
          resetTimer = window.setTimeout(() => {
            copyBtn.textContent = 'Copy';
          }, 1800);
        };

        if (navigator.clipboard?.writeText) {
          void navigator.clipboard.writeText(raw).then(markCopied).catch(() => {
            notify('Could not access clipboard.', 'error');
          });
        } else {
          const area = document.createElement('textarea');
          area.value = raw;
          area.style.position = 'fixed';
          area.style.opacity = '0';
          document.body.appendChild(area);
          area.select();
          document.execCommand('copy');
          document.body.removeChild(area);
          markCopied();
        }
      };

      copyBtn.addEventListener('click', onCopy);
      cleanups.push(() => {
        window.clearTimeout(resetTimer);
        copyBtn.removeEventListener('click', onCopy);
      });

      bar.appendChild(label);
      bar.appendChild(copyBtn);

      pre.parentNode?.insertBefore(wrapper, pre);
      wrapper.appendChild(bar);
      wrapper.appendChild(pre);
    });

    return () => {
      cleanups.forEach((fn) => fn());
    };
  }, [data?.post.body_html, notify]);

  const handleCommentSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!slug || !commentBody.trim()) return;
    setPosting(true);
    try {
      const res = await api.post<{ message: string; comment: CommentItem }>(`/posts/${slug}/comments`, {
        body: commentBody,
      });
      setCommentBody('');
      notify(res.message, 'success');
      if (res.comment.status === 'approved' && data) {
        setData({ ...data, comments: [res.comment, ...data.comments] });
      }
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not post comment.', 'error');
    } finally {
      setPosting(false);
    }
  };

  if (loading) return <ArticleSkeleton />;
  if (notFound || !data) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-16">
        <EmptyState
          title="Article not found"
          description="The article you requested does not exist or is no longer published."
          action={<ButtonLink to="/blog" variant="secondary">Back to Blog</ButtonLink>}
        />
      </div>
    );
  }

  const { post, toc, comments, related } = data;

  return (
    <>
      <div
        role="progressbar"
        aria-label="Article reading progress"
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={readProgress}
        data-testid="reading-progress"
        className="pointer-events-none fixed inset-x-0 top-0 z-50 h-0.5 bg-transparent"
      >
        <div
          className="h-full bg-[var(--accent)] transition-[width] duration-75 ease-out"
          style={{ width: `${readProgress}%` }}
        />
      </div>

      <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <Breadcrumbs
            items={[
              { label: 'Portfolio', to: '/' },
              { label: 'Blog', to: '/blog' },
              ...(post.category ? [{ label: post.category.name, to: `/blog?category=${post.category.slug}` }] : []),
              { label: post.title },
            ]}
          />
          <Link
            to="/blog"
            className="inline-flex items-center gap-1.5 font-mono text-xs text-[var(--text-muted)] transition-colors hover:text-[var(--accent)]"
          >
            <ArrowLeft className="h-3.5 w-3.5" /> All articles
          </Link>
        </div>

        <div className="mt-8 grid gap-10 lg:grid-cols-12">
          <article className="min-w-0 lg:col-span-8">
            <div className="flex flex-wrap items-center gap-2 font-mono text-xs text-[var(--text-muted)]">
              {post.category && <Badge tone="emerald">{post.category.name}</Badge>}
              {post.is_featured && <Badge tone="amber">Featured</Badge>}
              <span>{formatDate(post.published_at)}</span>
              <span>·</span>
              <span>{post.reading_time} min read</span>
              <span>·</span>
              <span>{post.view_count} views</span>
            </div>

            <h1 className="mt-4 text-3xl font-bold tracking-tight text-[var(--text-primary)] sm:text-4xl">{post.title}</h1>
            {post.excerpt && (
              <p className="mt-3 text-base leading-relaxed text-[var(--text-secondary)]">{post.excerpt}</p>
            )}

            <div
              ref={proseRef}
              className="df-prose mt-8 border-t border-[var(--border-hairline)] pt-8"
              dangerouslySetInnerHTML={{ __html: post.body_html }}
            />

            {post.tags.length > 0 && (
              <div className="mt-10 flex flex-wrap gap-2 border-t border-[var(--border-hairline)] pt-6">
                {post.tags.map((t) => (
                  <Link key={t.id} to={`/blog?tag=${t.slug}`}>
                    <Badge>#{t.name}</Badge>
                  </Link>
                ))}
              </div>
            )}

            <div className="mt-8">
              <SocialShareBar title={post.title} url={typeof window !== 'undefined' ? window.location.href : `/blog/${post.slug}`} />
            </div>

            {/* Comments */}
            <section className="mt-10 border-t border-[var(--border-hairline)] pt-8">
              <h2 className="flex items-center gap-2 text-lg font-bold text-[var(--text-primary)]">
                <MessageSquare className="h-4 w-4 text-[var(--accent)]" />
                Discussion ({comments.length})
              </h2>

              {user ? (
                <form onSubmit={(e) => void handleCommentSubmit(e)} className="mt-4 space-y-3">
                  <textarea
                    rows={3}
                    required
                    className="df-input"
                    value={commentBody}
                    onChange={(e) => setCommentBody(e.target.value)}
                    placeholder="Share a technical observation or question..."
                  />
                  <Button type="submit" size="sm" loading={posting}>
                    <Send className="h-3.5 w-3.5" /> Post Comment
                  </Button>
                </form>
              ) : (
                <div className="df-card mt-4 flex items-center justify-between gap-4 p-4">
                  <p className="text-sm text-[var(--text-secondary)]">Sign in to join the technical discussion.</p>
                  <ButtonLink to="/login" state={{ from: location.pathname }} size="sm" variant="secondary">
                    Sign in
                  </ButtonLink>
                </div>
              )}

              <div className="mt-6 space-y-3">
                {comments.map((comment) => (
                  <div key={comment.id} className="df-card p-4">
                    <div className="flex items-center justify-between text-xs">
                      <span className="font-semibold text-[var(--text-primary)]">{comment.author_name}</span>
                      <span className="font-mono text-[var(--text-muted)]">{formatDate(comment.created_at)}</span>
                    </div>
                    <p className="mt-2 whitespace-pre-line text-sm text-[var(--text-secondary)]">{comment.body}</p>
                  </div>
                ))}
              </div>
            </section>
          </article>

          {/* Sidebar TOC + Related */}
          <aside className="min-w-0 space-y-6 lg:col-span-4">
            {toc.length > 0 && (
              <div className="df-card sticky top-20 p-5">
                <p className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                  On This Page
                </p>
                <nav aria-label="Table of contents" className="mt-3 space-y-1.5 border-l border-[var(--border-hairline)] text-xs">
                  {toc.map((heading) => {
                    const isActive = activeHeading === heading.id;
                    return (
                      <a
                        key={heading.id}
                        href={`#${heading.id}`}
                        aria-current={isActive ? 'location' : undefined}
                        onClick={() => setActiveHeading(heading.id)}
                        className={`-ml-px block border-l-2 py-0.5 transition-colors ${
                          heading.level > 2 ? 'pl-5' : 'pl-3'
                        } ${
                          isActive
                            ? 'border-[var(--accent)] font-semibold text-[var(--accent)]'
                            : 'border-transparent text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
                        }`}
                      >
                        {heading.text}
                      </a>
                    );
                  })}
                </nav>
              </div>
            )}

            {related.length > 0 && (
              <div className="df-card p-5">
                <p className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                  Related Reading
                </p>
                <div className="mt-3 space-y-3">
                  {related.map((item) => (
                    <Link
                      key={item.id}
                      to={`/blog/${item.slug}`}
                      className="block border-b border-[var(--border-hairline)] pb-3 last:border-0 last:pb-0"
                    >
                      <p className="text-sm font-semibold text-[var(--text-primary)] transition-colors hover:text-[var(--accent)]">
                        {item.title}
                      </p>
                      <p className="mt-1 font-mono text-[11px] text-[var(--text-muted)]">{item.reading_time} min read</p>
                    </Link>
                  ))}
                </div>
              </div>
            )}
          </aside>
        </div>
      </div>
    </>
  );
}
