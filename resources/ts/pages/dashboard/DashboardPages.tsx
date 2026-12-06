import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  Archive,
  Check,
  Edit3,
  Eye,
  FilePlus2,
  FileText,
  FolderPlus,
  MessageSquare,
  Send,
  Tag as TagIcon,
  Trash2,
  X,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Badge, Button, ConfirmDialog, EmptyState, formatDate, PageLoader, SectionHeader, statusTone } from '@/design-system';
import type { Category, CommentItem, PaginationMeta, PostDetail, PostSummary, Tag } from '@/types/api';

interface OverviewPayload {
  metrics: {
    total_posts: number;
    published_posts: number;
    draft_posts: number;
    archived_posts: number;
    total_views: number;
    total_comments: number;
    pending_comments: number;
  };
  recent_posts: PostSummary[];
  pending_comments: CommentItem[];
}

export function DashboardOverviewPage() {
  const { hasPermission } = useApp();
  const [data, setData] = useState<OverviewPayload | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get<OverviewPayload>('/dashboard/overview')
      .then(setData)
      .finally(() => setLoading(false));
  }, []);

  if (loading || !data) return <PageLoader label="Loading dashboard..." />;

  const stats = [
    { label: 'Total Articles', value: data.metrics.total_posts },
    { label: 'Published', value: data.metrics.published_posts },
    { label: 'Drafts', value: data.metrics.draft_posts },
    { label: 'Total Views', value: data.metrics.total_views.toLocaleString() },
    { label: 'Pending Comments', value: data.metrics.pending_comments },
  ];

  return (
    <div className="space-y-8">
      <SectionHeader
        eyebrow="Author Workspace"
        title="Editorial Overview"
        description="Manage engineering articles, review reader discussions, and track readership metrics."
        action={
          hasPermission('post:create') && (
            <Link to="/dashboard/posts/new">
              <Button variant="primary">
                <FilePlus2 className="h-4 w-4" /> New Article
              </Button>
            </Link>
          )
        }
      />

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        {stats.map((s) => (
          <div key={s.label} className="df-card p-5">
            <p className="font-mono text-[11px] uppercase text-[var(--text-muted)]">{s.label}</p>
            <p className="mt-2 font-mono text-2xl font-bold text-[var(--text-primary)]">{s.value}</p>
          </div>
        ))}
      </div>

      <div className="grid gap-6 lg:grid-cols-12">
        <div className="df-card p-6 lg:col-span-7">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="text-base font-bold text-[var(--text-primary)]">Recent Articles</h2>
            <Link to="/dashboard/posts" className="text-xs font-medium text-[var(--accent)] hover:underline">
              View all
            </Link>
          </div>
          {data.recent_posts.length === 0 ? (
            <p className="text-sm text-[var(--text-muted)]">No articles authored yet.</p>
          ) : (
            <div className="divide-y divide-[var(--border-hairline)]">
              {data.recent_posts.map((post) => (
                <div key={post.id} className="flex items-center justify-between gap-3 py-3">
                  <div className="min-w-0">
                    <Link
                      to={`/dashboard/posts/${post.id}/edit`}
                      className="block truncate text-sm font-semibold text-[var(--text-primary)] hover:text-[var(--accent)]"
                    >
                      {post.title}
                    </Link>
                    <p className="mt-0.5 font-mono text-xs text-[var(--text-muted)]">
                      {post.reading_time} min · {post.view_count} views · {formatDate(post.updated_at)}
                    </p>
                  </div>
                  <Badge tone={statusTone(post.status)}>{post.status_label}</Badge>
                </div>
              ))}
            </div>
          )}
        </div>

        <div className="df-card p-6 lg:col-span-5">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="text-base font-bold text-[var(--text-primary)]">Pending Moderation</h2>
            {hasPermission('comment:moderate') && (
              <Link to="/dashboard/comments" className="text-xs font-medium text-[var(--accent)] hover:underline">
                Open queue
              </Link>
            )}
          </div>
          {data.pending_comments.length === 0 ? (
            <p className="text-sm text-[var(--text-muted)]">All reader comments have been reviewed.</p>
          ) : (
            <div className="space-y-3">
              {data.pending_comments.map((comment) => (
                <div key={comment.id} className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3.5">
                  <p className="text-xs font-semibold text-[var(--text-primary)]">{comment.author_name}</p>
                  <p className="mt-1 line-clamp-2 text-xs text-[var(--text-secondary)]">{comment.body}</p>
                  {comment.post_title && (
                    <p className="mt-1.5 font-mono text-[11px] text-[var(--text-muted)]">on {comment.post_title}</p>
                  )}
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

export function PostsListPage() {
  const { hasPermission, notify } = useApp();
  const [posts, setPosts] = useState<PostSummary[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [deleteTarget, setDeleteTarget] = useState<PostSummary | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadPosts = useCallback(async () => {
    setLoading(true);
    const params = new URLSearchParams();
    if (q.trim()) params.set('q', q.trim());
    if (status) params.set('status', status);
    if (page > 1) params.set('page', String(page));

    try {
      const res = await api.get<{ data: PostSummary[]; meta: PaginationMeta }>(`/dashboard/posts?${params.toString()}`);
      setPosts(res.data);
      setMeta(res.meta);
    } finally {
      setLoading(false);
    }
  }, [q, status, page]);

  useEffect(() => {
    void loadPosts();
  }, [loadPosts]);

  const mutatePost = async (action: 'publish' | 'unpublish' | 'archive', post: PostSummary) => {
    try {
      const res = await api.post<{ message: string }>(`/dashboard/posts/${post.id}/${action}`);
      notify(res.message);
      await loadPosts();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Action failed.', 'error');
    }
  };

  const confirmDeletePost = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      const res = await api.delete<{ message: string }>(`/dashboard/posts/${deleteTarget.id}`);
      notify(res.message, 'info');
      setDeleteTarget(null);
      await loadPosts();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Delete failed.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div>
      <SectionHeader
        eyebrow="Editorial"
        title="Articles"
        description="Draft, publish, archive, or update engineering articles."
        action={
          hasPermission('post:create') && (
            <Link to="/dashboard/posts/new">
              <Button variant="primary">
                <FilePlus2 className="h-4 w-4" /> Write Article
              </Button>
            </Link>
          )
        }
      />

      <div className="df-card mb-6 flex flex-col gap-3 p-4 sm:flex-row">
        <input
          type="search"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
          placeholder="Search title or slug..."
          className="df-input flex-1"
        />
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          className="df-input sm:w-44"
        >
          <option value="">All statuses</option>
          <option value="published">Published</option>
          <option value="draft">Draft</option>
          <option value="archived">Archived</option>
        </select>
      </div>

      {loading ? (
        <PageLoader label="Loading articles..." />
      ) : posts.length === 0 ? (
        <EmptyState
          title="No articles found"
          description="Create a new Markdown article to publish on the engineering blog."
          action={
            hasPermission('post:create') && (
              <Link to="/dashboard/posts/new"><Button variant="primary">New Article</Button></Link>
            )
          }
        />
      ) : (
        <div className="space-y-3">
          {posts.map((post) => (
            <div key={post.id} className="df-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
              <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-2">
                  <Link
                    to={`/dashboard/posts/${post.id}/edit`}
                    className="truncate text-base font-bold text-[var(--text-primary)] hover:text-[var(--accent)]"
                  >
                    {post.title}
                  </Link>
                  <Badge tone={statusTone(post.status)}>{post.status_label}</Badge>
                  {post.is_featured && <Badge tone="emerald">Featured</Badge>}
                </div>
                <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                  /{post.slug} · {post.category?.name ?? 'Uncategorized'} · {post.view_count} views · {formatDate(post.updated_at)}
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                {post.status === 'published' && (
                  <Link to={`/blog/${post.slug}`}>
                    <Button variant="ghost" size="sm"><Eye className="h-3.5 w-3.5" /></Button>
                  </Link>
                )}
                <Link to={`/dashboard/posts/${post.id}/edit`}>
                  <Button variant="secondary" size="sm"><Edit3 className="h-3.5 w-3.5" /> Edit</Button>
                </Link>
                {hasPermission('post:publish') && post.status !== 'published' && (
                  <Button variant="primary" size="sm" onClick={() => void mutatePost('publish', post)}>
                    <Send className="h-3.5 w-3.5" /> Publish
                  </Button>
                )}
                {hasPermission('post:publish') && post.status === 'published' && (
                  <Button variant="secondary" size="sm" onClick={() => void mutatePost('unpublish', post)}>
                    Unpublish
                  </Button>
                )}
                {post.status !== 'archived' && (
                  <Button variant="ghost" size="sm" onClick={() => void mutatePost('archive', post)}>
                    <Archive className="h-3.5 w-3.5" />
                  </Button>
                )}
                <Button
                  variant="danger"
                  size="sm"
                  aria-label={`Delete ${post.title}`}
                  onClick={() => setDeleteTarget(post)}
                >
                  <Trash2 className="h-3.5 w-3.5" />
                </Button>
              </div>
            </div>
          ))}

          {meta && meta.last_page > 1 && (
            <div className="flex justify-center gap-3 pt-4">
              <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
                Previous
              </Button>
              <span className="self-center font-mono text-xs text-[var(--text-muted)]">
                {meta.current_page} / {meta.last_page}
              </span>
              <Button variant="secondary" size="sm" disabled={page >= meta.last_page} onClick={() => setPage((p) => p + 1)}>
                Next
              </Button>
            </div>
          )}
        </div>
      )}

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete article?"
        description={deleteTarget ? `Permanently delete "${deleteTarget.title}"? This action cannot be undone.` : ''}
        confirmLabel="Delete Article"
        loading={deleting}
        onConfirm={confirmDeletePost}
        onClose={() => !deleting && setDeleteTarget(null)}
      />
    </div>
  );
}

export function PostEditorPage() {
  const { id } = useParams<{ id: string }>();
  const isEditing = Boolean(id);
  const navigate = useNavigate();
  const { hasPermission, notify } = useApp();

  const [categories, setCategories] = useState<Category[]>([]);
  const [tags, setTags] = useState<Tag[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  const [title, setTitle] = useState('');
  const [slug, setSlug] = useState('');
  const [excerpt, setExcerpt] = useState('');
  const [body, setBody] = useState('');
  const [categoryId, setCategoryId] = useState<string>('');
  const [selectedTags, setSelectedTags] = useState<number[]>([]);
  const [isFeatured, setIsFeatured] = useState(false);

  const [previewMode, setPreviewMode] = useState(false);
  const [previewHtml, setPreviewHtml] = useState('');
  const [previewStats, setPreviewStats] = useState<{ words: number; reading_time: number } | null>(null);
  const [previewLoading, setPreviewLoading] = useState(false);

  useEffect(() => {
    const loaders: Promise<unknown>[] = [
      api.get<{ categories: Category[]; tags: Tag[] }>('/dashboard/taxonomy').then((res) => {
        setCategories(res.categories);
        setTags(res.tags);
      }),
    ];

    if (id) {
      loaders.push(
        api.get<{ post: PostDetail }>(`/dashboard/posts/${id}`).then((res) => {
          const p = res.post;
          setTitle(p.title);
          setSlug(p.slug);
          setExcerpt(p.excerpt ?? '');
          setBody(p.body ?? '');
          setCategoryId(p.category_id ? String(p.category_id) : '');
          setSelectedTags(p.tag_ids ?? p.tags.map((t) => t.id));
          setIsFeatured(p.is_featured);
        }),
      );
    }

    Promise.all(loaders).finally(() => setLoading(false));
  }, [id]);

  const togglePreview = async () => {
    if (previewMode) {
      setPreviewMode(false);
      return;
    }
    if (!body.trim()) {
      setPreviewHtml('<p>Write some Markdown content first.</p>');
      setPreviewMode(true);
      return;
    }
    setPreviewLoading(true);
    try {
      const res = await api.post<{ html: string; words: number; reading_time: number }>('/dashboard/editor/preview', {
        markdown: body,
      });
      setPreviewHtml(res.html);
      setPreviewStats({ words: res.words, reading_time: res.reading_time });
      setPreviewMode(true);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Preview failed.', 'error');
    } finally {
      setPreviewLoading(false);
    }
  };

  const handleSave = async (status: 'draft' | 'published') => {
    setSaving(true);
    try {
      const payload = {
        title,
        slug: slug.trim() || null,
        excerpt: excerpt.trim() || null,
        body,
        category_id: categoryId ? Number(categoryId) : null,
        tag_ids: selectedTags,
        is_featured: isFeatured,
        status,
      };

      if (isEditing && id) {
        const res = await api.put<{ message: string; post: PostDetail }>(`/dashboard/posts/${id}`, payload);
        notify(res.message);
        if (status === 'published' && res.post.status !== 'published' && hasPermission('post:publish')) {
          await api.post(`/dashboard/posts/${id}/publish`);
          notify('Article published.');
        }
      } else {
        const res = await api.post<{ message: string; post: PostDetail }>('/dashboard/posts', payload);
        notify(res.message);
        navigate(`/dashboard/posts/${res.post.id}/edit`, { replace: true });
      }
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Unable to save article.', 'error');
    } finally {
      setSaving(false);
    }
  };

  if (loading) return <PageLoader label="Preparing editor..." />;

  return (
    <div className="space-y-6">
      <SectionHeader
        eyebrow="Markdown Studio"
        title={isEditing ? 'Edit Article' : 'New Article'}
        action={
          <div className="flex flex-wrap gap-2">
            <Link to="/dashboard/posts"><Button variant="ghost" size="sm">Back</Button></Link>
            <Button variant="secondary" size="sm" loading={previewLoading} onClick={() => void togglePreview()}>
              <Eye className="h-3.5 w-3.5" /> {previewMode ? 'Edit Markdown' : 'Live Preview'}
            </Button>
            <Button variant="secondary" size="sm" loading={saving} onClick={() => void handleSave('draft')}>
              Save Draft
            </Button>
            {hasPermission('post:publish') && (
              <Button variant="primary" size="sm" loading={saving} onClick={() => void handleSave('published')}>
                <Send className="h-3.5 w-3.5" /> Save & Publish
              </Button>
            )}
          </div>
        }
      />

      <div className="grid gap-6 lg:grid-cols-12">
        <div className="space-y-4 lg:col-span-8">
          <div className="df-card space-y-4 p-6">
            <div>
              <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Article Title *</label>
              <input
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                placeholder="Designing Zero-Downtime Laravel 13 API Deployments"
                className="df-input text-base font-semibold"
              />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">URL Slug (optional)</label>
                <input
                  value={slug}
                  onChange={(e) => setSlug(e.target.value)}
                  placeholder="auto-generated-from-title"
                  className="df-input font-mono text-xs"
                />
              </div>
              <div>
                <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Category</label>
                <select value={categoryId} onChange={(e) => setCategoryId(e.target.value)} className="df-input">
                  <option value="">Uncategorized</option>
                  {categories.map((cat) => (
                    <option key={cat.id} value={cat.id}>{cat.name}</option>
                  ))}
                </select>
              </div>
            </div>

            <div>
              <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Excerpt</label>
              <textarea
                rows={2}
                value={excerpt}
                onChange={(e) => setExcerpt(e.target.value)}
                placeholder="Concise summary for cards, RSS feed, and SEO meta tags..."
                className="df-input"
              />
            </div>

            <div>
              <div className="mb-1.5 flex items-center justify-between">
                <label className="text-xs font-medium text-[var(--text-secondary)]">Markdown Body *</label>
                {previewStats && (
                  <span className="font-mono text-[11px] text-[var(--text-muted)]">
                    {previewStats.words} words · {previewStats.reading_time} min read
                  </span>
                )}
              </div>

              {previewMode ? (
                <div
                  className="df-prose min-h-[22rem] rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-6"
                  dangerouslySetInnerHTML={{ __html: previewHtml }}
                />
              ) : (
                <textarea
                  rows={18}
                  value={body}
                  onChange={(e) => setBody(e.target.value)}
                  placeholder="## Architecture Overview&#10;&#10;Write technical Markdown with fenced code blocks..."
                  className="df-input font-mono text-xs leading-relaxed"
                />
              )}
            </div>
          </div>
        </div>

        <aside className="space-y-4 lg:col-span-4">
          <div className="df-card space-y-4 p-5">
            <h3 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
              <FileText className="h-4 w-4 text-[var(--accent)]" /> Publishing Options
            </h3>
            <label className="flex cursor-pointer items-center gap-2.5 text-sm text-[var(--text-secondary)]">
              <input
                type="checkbox"
                checked={isFeatured}
                onChange={(e) => setIsFeatured(e.target.checked)}
                className="h-4 w-4 accent-[var(--accent)]"
              />
              Feature on Portfolio homepage
            </label>
          </div>

          <div className="df-card space-y-3 p-5">
            <h3 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
              <TagIcon className="h-4 w-4 text-[var(--accent)]" /> Tags ({selectedTags.length})
            </h3>
            <div className="flex max-h-64 flex-wrap gap-1.5 overflow-y-auto">
              {tags.map((tag) => {
                const active = selectedTags.includes(tag.id);
                return (
                  <button
                    key={tag.id}
                    type="button"
                    onClick={() =>
                      setSelectedTags((prev) =>
                        active ? prev.filter((t) => t !== tag.id) : [...prev, tag.id],
                      )
                    }
                    className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-xs transition-colors ${
                      active
                        ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                        : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
                    }`}
                  >
                    #{tag.name}
                  </button>
                );
              })}
            </div>
          </div>
        </aside>
      </div>
    </div>
  );
}

export function CommentsModerationPage() {
  const { notify } = useApp();
  const [comments, setComments] = useState<CommentItem[]>([]);
  const [status, setStatus] = useState('pending');
  const [loading, setLoading] = useState(true);

  const loadComments = useCallback(async () => {
    setLoading(true);
    try {
      const qs = status ? `?status=${status}` : '';
      const res = await api.get<{ data: CommentItem[] }>(`/dashboard/comments${qs}`);
      setComments(res.data);
    } finally {
      setLoading(false);
    }
  }, [status]);

  useEffect(() => {
    void loadComments();
  }, [loadComments]);

  const moderate = async (id: number, action: 'approve' | 'reject' | 'delete') => {
    try {
      if (action === 'delete') {
        await api.delete(`/dashboard/comments/${id}`);
        notify('Comment deleted.', 'info');
      } else {
        const res = await api.post<{ message: string }>(`/dashboard/comments/${id}/${action}`);
        notify(res.message);
      }
      await loadComments();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Moderation failed.', 'error');
    }
  };

  return (
    <div>
      <SectionHeader
        eyebrow="Discussion Moderation"
        title="Reader Comments"
        description="Approve, reject, or remove comments submitted on engineering articles."
        action={
          <select value={status} onChange={(e) => setStatus(e.target.value)} className="df-input w-44">
            <option value="">All statuses</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
          </select>
        }
      />

      {loading ? (
        <PageLoader label="Loading comments..." />
      ) : comments.length === 0 ? (
        <EmptyState title="Queue is clear" description="No comments match the selected status filter." />
      ) : (
        <div className="space-y-3">
          {comments.map((comment) => (
            <div key={comment.id} className="df-card p-5">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <div className="flex items-center gap-2">
                    <MessageSquare className="h-4 w-4 text-[var(--accent)]" />
                    <span className="text-sm font-semibold text-[var(--text-primary)]">{comment.author_name}</span>
                    <Badge tone={statusTone(comment.status)}>{comment.status_label}</Badge>
                  </div>
                  {comment.post_title && (
                    <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                      Article: {comment.post_title} · {formatDate(comment.created_at)}
                    </p>
                  )}
                </div>
                <div className="flex items-center gap-2">
                  {comment.status !== 'approved' && (
                    <Button variant="primary" size="sm" onClick={() => void moderate(comment.id, 'approve')}>
                      <Check className="h-3.5 w-3.5" /> Approve
                    </Button>
                  )}
                  {comment.status !== 'rejected' && (
                    <Button variant="secondary" size="sm" onClick={() => void moderate(comment.id, 'reject')}>
                      <X className="h-3.5 w-3.5" /> Reject
                    </Button>
                  )}
                  <Button variant="danger" size="sm" onClick={() => void moderate(comment.id, 'delete')}>
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </div>
              <p className="mt-3 text-sm leading-relaxed text-[var(--text-secondary)]">{comment.body}</p>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}

export function TaxonomyPage() {
  const { notify } = useApp();
  const [categories, setCategories] = useState<Category[]>([]);
  const [tags, setTags] = useState<Tag[]>([]);
  const [loading, setLoading] = useState(true);
  const [catName, setCatName] = useState('');
  const [catDesc, setCatDesc] = useState('');
  const [tagName, setTagName] = useState('');

  const loadTaxonomy = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{ categories: Category[]; tags: Tag[] }>('/dashboard/taxonomy');
      setCategories(res.categories);
      setTags(res.tags);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadTaxonomy();
  }, [loadTaxonomy]);

  const createCategory = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await api.post<{ message: string }>('/dashboard/categories', {
        name: catName,
        description: catDesc || null,
      });
      setCatName('');
      setCatDesc('');
      notify(res.message);
      await loadTaxonomy();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not create category.', 'error');
    }
  };

  const createTag = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await api.post<{ message: string }>('/dashboard/tags', { name: tagName });
      setTagName('');
      notify(res.message);
      await loadTaxonomy();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not create tag.', 'error');
    }
  };

  if (loading) return <PageLoader label="Loading taxonomy..." />;

  return (
    <div className="space-y-8">
      <SectionHeader
        eyebrow="Content Architecture"
        title="Categories & Tags"
        description="Maintain clean editorial taxonomy for filtering, RSS feeds, and sitemaps."
      />

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="df-card space-y-5 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <FolderPlus className="h-4 w-4 text-[var(--accent)]" /> Categories ({categories.length})
          </h2>
          <form onSubmit={(e) => void createCategory(e)} className="space-y-3">
            <input
              required
              value={catName}
              onChange={(e) => setCatName(e.target.value)}
              placeholder="New category name"
              className="df-input"
            />
            <input
              value={catDesc}
              onChange={(e) => setCatDesc(e.target.value)}
              placeholder="Short description (optional)"
              className="df-input"
            />
            <Button type="submit" variant="primary" size="sm">Add Category</Button>
          </form>

          <div className="divide-y divide-[var(--border-hairline)]">
            {categories.map((cat) => (
              <div key={cat.id} className="flex items-center justify-between py-2.5">
                <div>
                  <p className="text-sm font-semibold text-[var(--text-primary)]">{cat.name}</p>
                  <p className="font-mono text-xs text-[var(--text-muted)]">/{cat.slug}</p>
                </div>
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={async () => {
                    await api.delete(`/dashboard/categories/${cat.id}`);
                    notify('Category deleted.', 'info');
                    await loadTaxonomy();
                  }}
                >
                  <Trash2 className="h-3.5 w-3.5 text-[var(--danger-ink)]" />
                </Button>
              </div>
            ))}
          </div>
        </div>

        <div className="df-card space-y-5 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <TagIcon className="h-4 w-4 text-[var(--accent)]" /> Tags ({tags.length})
          </h2>
          <form onSubmit={(e) => void createTag(e)} className="flex gap-2">
            <input
              required
              value={tagName}
              onChange={(e) => setTagName(e.target.value)}
              placeholder="New tag name"
              className="df-input flex-1"
            />
            <Button type="submit" variant="primary" size="sm">Add Tag</Button>
          </form>

          <div className="flex flex-wrap gap-2">
            {tags.map((tag) => (
              <span
                key={tag.id}
                className="inline-flex items-center gap-1.5 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-1 font-mono text-xs text-[var(--text-secondary)]"
              >
                #{tag.name}
                <button
                  type="button"
                  onClick={async () => {
                    await api.delete(`/dashboard/tags/${tag.id}`);
                    notify('Tag deleted.', 'info');
                    await loadTaxonomy();
                  }}
                  className="cursor-pointer text-[var(--text-muted)] hover:text-[var(--danger-ink)]"
                  aria-label={`Delete tag ${tag.name}`}
                >
                  <X className="h-3 w-3" />
                </button>
              </span>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
