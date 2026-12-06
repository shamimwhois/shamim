import React, { useEffect, useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { ArrowLeft, Clock, Eye, MessageSquare, Search, Send } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import type { Category, CommentItem, PaginationMeta, PostDetail, PostSummary, Tag, TocHeading } from '@/types/api';
import { Badge, Button, EmptyState, PageLoader, formatDate } from '@/design-system';

interface PostsIndexResponse {
  data: PostSummary[];
  meta: PaginationMeta;
  facets: { categories: Category[]; tags: Tag[] };
}

export function BlogIndexPage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [res, setRes] = useState<PostsIndexResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [queryInput, setQueryInput] = useState(searchParams.get('q') ?? '');

  const q = searchParams.get('q') ?? '';
  const category = searchParams.get('category') ?? '';
  const tag = searchParams.get('tag') ?? '';
  const page = Number(searchParams.get('page') ?? '1');

  useEffect(() => {
    setLoading(true);
    const params = new URLSearchParams();
    if (q) params.set('q', q);
    if (category) params.set('category', category);
    if (tag) params.set('tag', tag);
    if (page > 1) params.set('page', String(page));

    api
      .get<PostsIndexResponse>(`/posts?${params.toString()}`)
      .then(setRes)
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

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <div className="mb-8 flex flex-col justify-between gap-4 md:flex-row md:items-end">
        <div>
          <p className="font-mono text-xs uppercase tracking-wider text-[var(--accent)]">Engineering Writing</p>
          <h1 className="mt-1.5 text-3xl font-bold tracking-tight text-[var(--text-primary)] sm:text-4xl">
            Articles & Architecture Notes
          </h1>
          <p className="mt-1.5 text-sm text-[var(--text-secondary)]">
            Deep dives into PHP 8.5, Laravel internals, query plans, security hardening, and TypeScript systems.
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
              className="df-input pl-9"
            />
          </div>
          <Button type="submit" variant="secondary">Search</Button>
        </form>
      </div>

      {res?.facets && (
        <div className="mb-8 flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={() => applyFilter({ category: '', tag: '' })}
            className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-xs ${
              !category && !tag
                ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)]'
            }`}
          >
            All Topics
          </button>
          {res.facets.categories.map((cat) => (
            <button
              key={cat.id}
              type="button"
              onClick={() => applyFilter({ category: cat.slug, tag: '' })}
              className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-xs ${
                category === cat.slug
                  ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)]'
              }`}
            >
              {cat.name} ({cat.posts_count})
            </button>
          ))}
        </div>
      )}

      {loading ? (
        <PageLoader label="Fetching articles from /api/v1/posts..." />
      ) : !res || res.data.length === 0 ? (
        <EmptyState
          title="No matching articles"
          description="Try clearing your search or selecting another category."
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
              <Link key={post.id} to={`/blog/${post.slug}`} className="df-card df-card-hover flex flex-col justify-between p-6">
                <div>
                  <div className="flex items-center justify-between gap-2 font-mono text-[11px] text-[var(--text-muted)]">
                    <span>{post.category?.name ?? 'Article'}</span>
                    <span className="inline-flex items-center gap-1">
                      <Clock className="h-3 w-3" /> {post.reading_time} min
                    </span>
                  </div>
                  <h2 className="mt-2.5 text-lg font-bold leading-snug text-[var(--text-primary)]">{post.title}</h2>
                  {post.excerpt && <p className="mt-2 line-clamp-3 text-sm text-[var(--text-secondary)]">{post.excerpt}</p>}
                </div>
                <div className="mt-5 flex items-center justify-between border-t border-[var(--border-hairline)] pt-3 text-xs text-[var(--text-muted)]">
                  <span className="font-mono">{formatDate(post.published_at)}</span>
                  <span className="inline-flex items-center gap-1 font-mono">
                    <Eye className="h-3.5 w-3.5" /> {post.view_count}
                  </span>
                </div>
              </Link>
            ))}
          </div>

          {res.meta.last_page > 1 && (
            <div className="mt-8 flex items-center justify-center gap-2">
              <Button
                variant="secondary"
                size="sm"
                disabled={page <= 1}
                onClick={() => {
                  const next = new URLSearchParams(searchParams);
                  next.set('page', String(page - 1));
                  setSearchParams(next);
                }}
              >
                Previous
              </Button>
              <span className="font-mono text-xs text-[var(--text-muted)]">
                Page {res.meta.current_page} / {res.meta.last_page}
              </span>
              <Button
                variant="secondary"
                size="sm"
                disabled={page >= res.meta.last_page}
                onClick={() => {
                  const next = new URLSearchParams(searchParams);
                  next.set('page', String(page + 1));
                  setSearchParams(next);
                }}
              >
                Next
              </Button>
            </div>
          )}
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
  const { user, notify } = useApp();
  const [data, setData] = useState<PostShowResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [notFound, setNotFound] = useState(false);
  const [commentBody, setCommentBody] = useState('');
  const [posting, setPosting] = useState(false);
  const [readProgress, setReadProgress] = useState(0);

  useEffect(() => {
    if (!slug) return;
    setLoading(true);
    setNotFound(false);
    api
      .get<PostShowResponse>(`/posts/${slug}`)
      .then(setData)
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

  if (loading) return <PageLoader label="Loading article..." />;
  if (notFound || !data) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-16">
        <EmptyState
          title="Article not found"
          description="The article you requested does not exist or is no longer published."
          action={<Link to="/blog"><Button variant="secondary">Back to Blog</Button></Link>}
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
        className="fixed inset-x-0 top-0 z-50 h-0.5 bg-transparent pointer-events-none"
      >
        <div
          className="h-full bg-[var(--accent)] transition-[width] duration-75 ease-out"
          style={{ width: `${readProgress}%` }}
        />
      </div>

      <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
        <Link to="/blog" className="inline-flex items-center gap-1.5 font-mono text-xs text-[var(--text-muted)] hover:text-[var(--accent)]">
          <ArrowLeft className="h-3.5 w-3.5" /> Back to all articles
        </Link>

      <div className="mt-6 grid gap-10 lg:grid-cols-12">
        <article className="lg:col-span-8">
          <div className="flex flex-wrap items-center gap-2 font-mono text-xs text-[var(--text-muted)]">
            {post.category && <Badge tone="emerald">{post.category.name}</Badge>}
            <span>{formatDate(post.published_at)}</span>
            <span>·</span>
            <span>{post.reading_time} min read</span>
            <span>·</span>
            <span>{post.view_count} views</span>
          </div>

          <h1 className="mt-4 text-3xl font-bold tracking-tight text-[var(--text-primary)] sm:text-4xl">{post.title}</h1>
          {post.excerpt && <p className="mt-3 text-base text-[var(--text-secondary)]">{post.excerpt}</p>}

          <div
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

          {/* Comments */}
          <section className="mt-12 border-t border-[var(--border-hairline)] pt-8">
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
                <Link to="/login">
                  <Button size="sm" variant="secondary">Sign in</Button>
                </Link>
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
        <aside className="space-y-6 lg:col-span-4">
          {toc.length > 0 && (
            <div className="df-card sticky top-20 p-5">
              <p className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                On This Page
              </p>
              <nav className="mt-3 space-y-2 text-xs">
                {toc.map((heading) => (
                  <a
                    key={heading.id}
                    href={`#${heading.id}`}
                    className={`block text-[var(--text-secondary)] hover:text-[var(--accent)] ${
                      heading.level > 2 ? 'pl-3' : ''
                    }`}
                  >
                    {heading.text}
                  </a>
                ))}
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
                  <Link key={item.id} to={`/blog/${item.slug}`} className="block border-b border-[var(--border-hairline)] pb-3 last:border-0 last:pb-0">
                    <p className="text-sm font-semibold text-[var(--text-primary)] hover:text-[var(--accent)]">{item.title}</p>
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
