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
  Package,
  Send,
  Tag as TagIcon,
  Trash2,
  X,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDebouncedValue, useDocumentTitle } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  ConfirmDialog,
  EmptyState,
  PageLoader,
  Pagination,
  SectionHeader,
  TableSkeleton,
  formatDate,
  statusTone,
} from '@/design-system';
import type { Category, CommentItem, PaginationMeta, PostDetail, PostSummary, ProductCategory, Tag } from '@/types/api';

export function PostsListPage() {
  useDocumentTitle('Articles');
  const { hasPermission, notify } = useApp();
  const [posts, setPosts] = useState<PostSummary[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const debouncedQ = useDebouncedValue(q, 250);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<PostSummary | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadPosts = useCallback(async () => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (debouncedQ.trim()) params.set('q', debouncedQ.trim());
    if (status) params.set('status', status);
    if (page > 1) params.set('page', String(page));

    try {
      const res = await api.get<{ data: PostSummary[]; meta: PaginationMeta }>(`/dashboard/posts?${params.toString()}`);
      setPosts(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load articles.');
    } finally {
      setLoading(false);
    }
  }, [debouncedQ, status, page]);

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

      {error ? (
        <Alert tone="danger" title="Could not load articles">{error}</Alert>
      ) : loading ? (
        <TableSkeleton rows={5} />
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

          <Pagination meta={meta} onPageChange={setPage} />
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
  useDocumentTitle(isEditing ? 'Edit Article' : 'New Article');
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
          {hasPermission('post:feature') && (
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
          )}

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
  useDocumentTitle('Comment Moderation');
  const { notify } = useApp();
  const [comments, setComments] = useState<CommentItem[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [status, setStatus] = useState('pending');
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<CommentItem | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadComments = useCallback(async () => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (status) params.set('status', status);
    if (page > 1) params.set('page', String(page));
    try {
      const qs = params.toString() ? `?${params.toString()}` : '';
      const res = await api.get<{ data: CommentItem[]; meta: PaginationMeta }>(`/dashboard/comments${qs}`);
      setComments(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load comments.');
    } finally {
      setLoading(false);
    }
  }, [status, page]);

  useEffect(() => {
    void loadComments();
  }, [loadComments]);

  const moderate = async (id: number, action: 'approve' | 'reject') => {
    try {
      const res = await api.post<{ message: string }>(`/dashboard/comments/${id}/${action}`);
      notify(res.message);
      await loadComments();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Moderation failed.', 'error');
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      await api.delete(`/dashboard/comments/${deleteTarget.id}`);
      notify('Comment deleted.', 'info');
      setDeleteTarget(null);
      await loadComments();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Delete failed.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div>
      <SectionHeader
        eyebrow="Discussion Moderation"
        title="Reader Comments"
        description="Approve, reject, or remove comments submitted on engineering articles."
        action={
          <select
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
            className="df-input w-44"
          >
            <option value="">All statuses</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
          </select>
        }
      />

      {error ? (
        <Alert tone="danger" title="Could not load comments">{error}</Alert>
      ) : loading ? (
        <TableSkeleton rows={5} />
      ) : comments.length === 0 ? (
        <EmptyState title="Queue is clear" description="No comments match the selected status filter." />
      ) : (
        <>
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
                    <Button
                      variant="danger"
                      size="sm"
                      aria-label={`Delete comment by ${comment.author_name}`}
                      onClick={() => setDeleteTarget(comment)}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  </div>
                </div>
                <p className="mt-3 text-sm leading-relaxed text-[var(--text-secondary)]">{comment.body}</p>
              </div>
            ))}
          </div>

          <Pagination meta={meta} onPageChange={setPage} />
        </>
      )}

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete reader comment?"
        description={deleteTarget ? `Permanently delete comment by "${deleteTarget.author_name}"?` : ''}
        confirmLabel="Delete Comment"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => !deleting && setDeleteTarget(null)}
      />
    </div>
  );
}

export function TaxonomyPage() {
  useDocumentTitle('Categories & Tags');
  const { notify } = useApp();
  const [categories, setCategories] = useState<Category[]>([]);
  const [tags, setTags] = useState<Tag[]>([]);
  const [productCategories, setProductCategories] = useState<ProductCategory[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [catName, setCatName] = useState('');
  const [catDesc, setCatDesc] = useState('');
  const [tagName, setTagName] = useState('');
  const [prodCatName, setProdCatName] = useState('');
  const [prodCatDesc, setProdCatDesc] = useState('');
  const [deleteTarget, setDeleteTarget] = useState<{
    kind: 'category' | 'tag' | 'product-category';
    id: number;
    name: string;
  } | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadTaxonomy = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<{
        categories: Category[];
        tags: Tag[];
        product_categories?: ProductCategory[];
      }>('/dashboard/taxonomy');
      setCategories(res.categories);
      setTags(res.tags);
      setProductCategories(res.product_categories ?? []);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load taxonomy.');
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

  const createProductCategory = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const res = await api.post<{ message: string }>('/dashboard/product-categories', {
        name: prodCatName,
        description: prodCatDesc || null,
      });
      setProdCatName('');
      setProdCatDesc('');
      notify(res.message);
      await loadTaxonomy();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not create marketplace category.', 'error');
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      const endpoint =
        deleteTarget.kind === 'category'
          ? `/dashboard/categories/${deleteTarget.id}`
          : deleteTarget.kind === 'tag'
            ? `/dashboard/tags/${deleteTarget.id}`
            : `/dashboard/product-categories/${deleteTarget.id}`;
      await api.delete(endpoint);
      notify(`Deleted "${deleteTarget.name}".`, 'info');
      setDeleteTarget(null);
      await loadTaxonomy();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Delete failed.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  if (loading) return <TableSkeleton rows={5} />;
  if (error) return <Alert tone="danger" title="Could not load taxonomy">{error}</Alert>;

  return (
    <div className="space-y-8">
      <SectionHeader
        eyebrow="Content & Catalog Architecture"
        title="Unified Taxonomy"
        description="Manage editorial blog categories, article tags, and marketplace package categories from one place."
      />

      <div className="grid gap-6 lg:grid-cols-2">
        <div className="df-card space-y-5 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <FolderPlus className="h-4 w-4 text-[var(--accent)]" /> Blog Categories ({categories.length})
          </h2>
          <form onSubmit={(e) => void createCategory(e)} className="space-y-3">
            <input required value={catName} onChange={(e) => setCatName(e.target.value)} placeholder="New category name" className="df-input" />
            <input value={catDesc} onChange={(e) => setCatDesc(e.target.value)} placeholder="Short description (optional)" className="df-input" />
            <Button type="submit" variant="primary" size="sm">Add Category</Button>
          </form>

          <div className="divide-y divide-[var(--border-hairline)]">
            {categories.map((cat) => (
              <div key={cat.id} className="flex items-center justify-between py-2.5">
                <div>
                  <p className="text-sm font-semibold text-[var(--text-primary)]">{cat.name}</p>
                  <p className="font-mono text-xs text-[var(--text-muted)]">
                    /{cat.slug} · {cat.posts_count ?? 0} posts
                  </p>
                </div>
                <Button
                  variant="ghost"
                  size="sm"
                  aria-label={`Delete category ${cat.name}`}
                  onClick={() => setDeleteTarget({ kind: 'category', id: cat.id, name: cat.name })}
                >
                  <Trash2 className="h-3.5 w-3.5 text-[var(--danger-ink)]" />
                </Button>
              </div>
            ))}
          </div>
        </div>

        <div className="df-card space-y-5 p-6">
          <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
            <TagIcon className="h-4 w-4 text-[var(--accent)]" /> Article Tags ({tags.length})
          </h2>
          <form onSubmit={(e) => void createTag(e)} className="flex gap-2">
            <input required value={tagName} onChange={(e) => setTagName(e.target.value)} placeholder="New tag name" className="df-input flex-1" />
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
                  onClick={() => setDeleteTarget({ kind: 'tag', id: tag.id, name: `#${tag.name}` })}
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

      {/* Marketplace Product Categories */}
      <div className="df-card space-y-5 p-6">
        <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
          <Package className="h-4 w-4 text-[var(--accent)]" /> Marketplace Package Categories ({productCategories.length})
        </h2>
        <form onSubmit={(e) => void createProductCategory(e)} className="grid gap-3 sm:grid-cols-3">
          <input required value={prodCatName} onChange={(e) => setProdCatName(e.target.value)} placeholder="e.g. Starter Kits" className="df-input" />
          <input value={prodCatDesc} onChange={(e) => setProdCatDesc(e.target.value)} placeholder="Short description (optional)" className="df-input" />
          <div>
            <Button type="submit" variant="primary" size="sm" className="h-full">Add Marketplace Category</Button>
          </div>
        </form>

        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {productCategories.map((pc) => (
            <div key={pc.id} className="flex items-center justify-between rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 px-3.5 py-2.5">
              <div className="min-w-0">
                <p className="truncate text-sm font-semibold text-[var(--text-primary)]">{pc.name}</p>
                <p className="font-mono text-xs text-[var(--text-muted)]">
                  /{pc.slug} · {pc.products_count ?? 0} packages
                </p>
              </div>
              <Button
                variant="ghost"
                size="sm"
                aria-label={`Delete marketplace category ${pc.name}`}
                onClick={() => setDeleteTarget({ kind: 'product-category', id: pc.id, name: pc.name })}
              >
                <Trash2 className="h-3.5 w-3.5 text-[var(--danger-ink)]" />
              </Button>
            </div>
          ))}
        </div>
      </div>

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete taxonomy term?"
        description={deleteTarget ? `Remove "${deleteTarget.name}"? Linked posts or packages will become uncategorized.` : ''}
        confirmLabel="Delete"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => !deleting && setDeleteTarget(null)}
      />
    </div>
  );
}
