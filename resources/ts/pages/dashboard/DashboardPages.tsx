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
  RefreshCcw,
  RotateCcw,
  Save,
  Send,
  Sparkles,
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
  ButtonLink,
  ConfirmDialog,
  EmptyState,
  PageLoader,
  Pagination,
  SectionHeader,
  TableSkeleton,
  formatDate,
  statusTone,
} from '@/design-system';
import { PostAiDrawer } from '@/components/workspace/PostAiDrawer';
import { PostSeoPanel } from '@/components/workspace/PostSeoPanel';
import type { Category, CommentItem, PaginationMeta, PostDetail, PostSummary, ProductCategory, Tag } from '@/types/api';

export function PostsListPage() {
  useDocumentTitle('Articles');
  const { hasPermission, notify } = useApp();
  const [posts, setPosts] = useState<PostSummary[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [status, setStatus] = useState('');
  const [categoryFilter, setCategoryFilter] = useState('');
  const [q, setQ] = useState('');
  const debouncedQ = useDebouncedValue(q, 250);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<PostSummary | null>(null);
  const [deleting, setDeleting] = useState(false);

  useEffect(() => {
    api
      .get<{ categories: Category[] }>('/dashboard/taxonomy')
      .then((res) => setCategories(res.categories))
      .catch(() => {});
  }, []);

  const loadPosts = useCallback(async () => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (debouncedQ.trim()) params.set('q', debouncedQ.trim());
    if (status) params.set('status', status);
    if (categoryFilter) params.set('category_id', categoryFilter);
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
  }, [debouncedQ, status, categoryFilter, page]);

  useEffect(() => {
    void loadPosts();
  }, [loadPosts]);

  const mutatePost = async (action: 'publish' | 'unpublish' | 'archive' | 'restore', post: PostSummary) => {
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
        as="h1"
        eyebrow="Editorial"
        title="Articles"
        description="Draft, schedule, publish, archive, or restore engineering articles."
        action={
          hasPermission('post:create') && (
            <ButtonLink to="/dashboard/posts/new" variant="primary">
              <FilePlus2 className="h-4 w-4" /> Write Article
            </ButtonLink>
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
          aria-label="Search articles"
          className="df-input flex-1"
        />
        <select
          value={categoryFilter}
          onChange={(e) => {
            setCategoryFilter(e.target.value);
            setPage(1);
          }}
          aria-label="Filter by category"
          className="df-input sm:w-44"
        >
          <option value="">All categories</option>
          {categories.map((cat) => (
            <option key={cat.id} value={cat.id}>{cat.name}</option>
          ))}
        </select>
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          aria-label="Filter by status"
          className="df-input sm:w-44"
        >
          <option value="">All active</option>
          <option value="published">Published</option>
          <option value="draft">Draft</option>
          <option value="archived">Archived</option>
          <option value="trashed">Trash (Soft-Deleted)</option>
        </select>
      </div>

      {error ? (
        <Alert tone="danger" title="Could not load articles">{error}</Alert>
      ) : loading ? (
        <TableSkeleton rows={5} />
      ) : posts.length === 0 ? (
        <EmptyState
          title={status === 'trashed' ? 'Trash is empty' : 'No articles found'}
          description={status === 'trashed' ? 'Soft-deleted articles appear here for recovery.' : 'Create a new Markdown article to publish on the engineering blog.'}
          action={
            hasPermission('post:create') && status !== 'trashed' ? (
              <ButtonLink to="/dashboard/posts/new" variant="primary">New Article</ButtonLink>
            ) : undefined
          }
        />
      ) : (
        <div className="space-y-3">
          {posts.map((post) => {
            const isTrashed = Boolean(post.deleted_at) || status === 'trashed';
            return (
              <div key={post.id} className="df-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    {isTrashed ? (
                      <span className="truncate text-base font-bold text-[var(--text-muted)] line-through">{post.title}</span>
                    ) : (
                      <Link
                        to={`/dashboard/posts/${post.id}/edit`}
                        className="truncate text-base font-bold text-[var(--text-primary)] hover:text-[var(--accent)]"
                      >
                        {post.title}
                      </Link>
                    )}
                    <Badge tone={isTrashed ? 'danger' : statusTone(post.status)}>
                      {isTrashed ? 'Trashed' : post.status_label}
                    </Badge>
                    {post.is_featured && <Badge tone="emerald">Featured</Badge>}
                  </div>
                  <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                    /{post.slug} · {post.category?.name ?? 'Uncategorized'} · {post.view_count} views · {formatDate(post.updated_at)}
                  </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  {isTrashed ? (
                    <Button variant="primary" size="sm" onClick={() => void mutatePost('restore', post)}>
                      <RotateCcw className="h-3.5 w-3.5" /> Restore
                    </Button>
                  ) : (
                    <>
                      {post.status === 'published' && (
                        <ButtonLink to={`/blog/${post.slug}`} variant="ghost" size="sm" ariaLabel={`View ${post.title}`}>
                          <Eye className="h-3.5 w-3.5" />
                        </ButtonLink>
                      )}
                      <ButtonLink to={`/dashboard/posts/${post.id}/edit`} variant="secondary" size="sm">
                        <Edit3 className="h-3.5 w-3.5" /> Edit
                      </ButtonLink>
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
                        <Button
                          variant="ghost"
                          size="sm"
                          aria-label={`Archive ${post.title}`}
                          onClick={() => void mutatePost('archive', post)}
                        >
                          <Archive className="h-3.5 w-3.5" />
                        </Button>
                      )}
                      <Button
                        variant="danger"
                        size="sm"
                        aria-label={`Move ${post.title} to trash`}
                        onClick={() => setDeleteTarget(post)}
                      >
                        <Trash2 className="h-3.5 w-3.5" />
                      </Button>
                    </>
                  )}
                </div>
              </div>
            );
          })}

          <Pagination meta={meta} onPageChange={setPage} />
        </div>
      )}

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Move article to trash?"
        description={deleteTarget ? `Move "${deleteTarget.title}" to Trash? You can restore it anytime from the Trash filter.` : ''}
        confirmLabel="Move to Trash"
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

  // SEO & Schedule fields
  const [metaTitle, setMetaTitle] = useState('');
  const [metaDescription, setMetaDescription] = useState('');
  const [ogImageUrl, setOgImageUrl] = useState('');
  const [canonicalUrl, setCanonicalUrl] = useState('');
  const [publishedAt, setPublishedAt] = useState('');

  const [aiDrawerOpen, setAiDrawerOpen] = useState(false);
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
          setMetaTitle(p.meta_title ?? '');
          setMetaDescription(p.meta_description ?? '');
          setOgImageUrl(p.og_image_url ?? '');
          setCanonicalUrl(p.canonical_url ?? '');
          if (p.published_at) {
            setPublishedAt(p.published_at.slice(0, 16));
          }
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
        meta_title: metaTitle.trim() || null,
        meta_description: metaDescription.trim() || null,
        og_image_url: ogImageUrl.trim() || null,
        canonical_url: canonicalUrl.trim() || null,
        published_at: publishedAt ? new Date(publishedAt).toISOString() : null,
        body,
        category_id: categoryId ? Number(categoryId) : null,
        tag_ids: selectedTags,
        is_featured: isFeatured,
        status,
      };

      if (isEditing && id) {
        const res = await api.put<{ message: string; post: PostDetail }>(`/dashboard/posts/${id}`, payload);
        notify(res.message);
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
        as="h1"
        eyebrow="Markdown Studio"
        title={isEditing ? 'Edit Article' : 'New Article'}
        action={
          <div className="flex flex-wrap gap-2">
            <ButtonLink to="/dashboard/posts" variant="ghost" size="sm">Back</ButtonLink>
            {hasPermission('post:create') && (
              <Button variant="secondary" size="sm" onClick={() => setAiDrawerOpen(true)}>
                <Sparkles className="h-3.5 w-3.5 text-[var(--accent)]" /> AI Co-Author
              </Button>
            )}
            <Button variant="secondary" size="sm" loading={previewLoading} onClick={() => void togglePreview()}>
              <Eye className="h-3.5 w-3.5" /> {previewMode ? 'Edit Markdown' : 'Live Preview'}
            </Button>
            <Button variant="secondary" size="sm" loading={saving} onClick={() => void handleSave('draft')}>
              Save Draft
            </Button>
            {hasPermission('post:publish') && (
              <Button variant="primary" size="sm" loading={saving} onClick={() => void handleSave('published')}>
                <Send className="h-3.5 w-3.5" /> Save &amp; Publish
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
              <h2 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
                <FileText className="h-4 w-4 text-[var(--accent)]" /> Publishing Options
              </h2>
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

          <PostSeoPanel
            title={title}
            slug={slug}
            excerpt={excerpt}
            metaTitle={metaTitle}
            metaDescription={metaDescription}
            ogImageUrl={ogImageUrl}
            canonicalUrl={canonicalUrl}
            publishedAt={publishedAt}
            onChange={(patch) => {
              if (patch.metaTitle !== undefined) setMetaTitle(patch.metaTitle);
              if (patch.metaDescription !== undefined) setMetaDescription(patch.metaDescription);
              if (patch.ogImageUrl !== undefined) setOgImageUrl(patch.ogImageUrl);
              if (patch.canonicalUrl !== undefined) setCanonicalUrl(patch.canonicalUrl);
              if (patch.publishedAt !== undefined) setPublishedAt(patch.publishedAt);
            }}
          />

          <div className="df-card space-y-3 p-5">
            <h2 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
              <TagIcon className="h-4 w-4 text-[var(--accent)]" /> Tags ({selectedTags.length})
            </h2>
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

      <PostAiDrawer
        open={aiDrawerOpen}
        onClose={() => setAiDrawerOpen(false)}
        title={title}
        body={body}
        onApplyDraft={(draft) => {
          if (draft.title) setTitle(draft.title);
          if (draft.excerpt) setExcerpt(draft.excerpt);
          if (draft.body) setBody(draft.body);
        }}
        onApplyCorrection={(nextBody) => setBody(nextBody)}
        onInsertMarkdown={(snippet) => setBody((prev) => `${prev}${snippet}`)}
      />
    </div>
  );
}

export function CommentsModerationPage() {
  useDocumentTitle('Comment Moderation');
  const { notify } = useApp();
  const [comments, setComments] = useState<CommentItem[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [status, setStatus] = useState('pending');
  const [q, setQ] = useState('');
  const debouncedQ = useDebouncedValue(q, 250);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [bulking, setBulking] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState<CommentItem | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadComments = useCallback(async () => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (status) params.set('status', status);
    if (debouncedQ.trim()) params.set('q', debouncedQ.trim());
    if (page > 1) params.set('page', String(page));
    try {
      const qs = params.toString() ? `?${params.toString()}` : '';
      const res = await api.get<{ data: CommentItem[]; meta: PaginationMeta }>(`/dashboard/comments${qs}`);
      setComments(res.data);
      setMeta(res.meta);
      setSelectedIds([]);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load comments.');
    } finally {
      setLoading(false);
    }
  }, [status, debouncedQ, page]);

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

  const runBulk = async (action: 'approve' | 'reject' | 'delete') => {
    if (selectedIds.length === 0) return;
    setBulking(true);
    try {
      const res = await api.post<{ message: string }>('/dashboard/comments/bulk', {
        ids: selectedIds,
        action,
      });
      notify(res.message);
      await loadComments();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Bulk moderation failed.', 'error');
    } finally {
      setBulking(false);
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

  const allSelected = comments.length > 0 && selectedIds.length === comments.length;

  return (
    <div>
      <SectionHeader
        as="h1"
        eyebrow="Discussion Moderation"
        title="Reader Comments"
        description="Search, approve, reject, or bulk-moderate comments submitted on engineering articles."
      />

      <div className="df-card mb-5 flex flex-col gap-3 p-4 sm:flex-row sm:items-center">
        <input
          type="search"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
          placeholder="Search comment body or author..."
          aria-label="Search comments"
          className="df-input flex-1"
        />
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          aria-label="Filter comments by status"
          className="df-input sm:w-44"
        >
          <option value="">All statuses</option>
          <option value="pending">Pending</option>
          <option value="approved">Approved</option>
          <option value="rejected">Rejected</option>
        </select>
      </div>

      {comments.length > 0 && (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-4 py-2.5 text-xs">
          <label className="flex cursor-pointer items-center gap-2 font-medium text-[var(--text-primary)]">
            <input
              type="checkbox"
              checked={allSelected}
              onChange={(e) => setSelectedIds(e.target.checked ? comments.map((c) => c.id) : [])}
              className="h-4 w-4 accent-[var(--accent)]"
            />
            Select all ({selectedIds.length} selected)
          </label>
          {selectedIds.length > 0 && (
            <div className="flex flex-wrap items-center gap-2">
              <Button size="sm" variant="primary" loading={bulking} onClick={() => void runBulk('approve')}>
                Bulk Approve
              </Button>
              <Button size="sm" variant="secondary" loading={bulking} onClick={() => void runBulk('reject')}>
                Bulk Reject
              </Button>
              <Button size="sm" variant="danger" loading={bulking} onClick={() => void runBulk('delete')}>
                Bulk Delete
              </Button>
            </div>
          )}
        </div>
      )}

      {error ? (
        <Alert tone="danger" title="Could not load comments">{error}</Alert>
      ) : loading ? (
        <TableSkeleton rows={5} />
      ) : comments.length === 0 ? (
        <EmptyState title="Queue is clear" description="No comments match the selected status or search filter." />
      ) : (
        <>
          <div className="space-y-3">
            {comments.map((comment) => {
              const checked = selectedIds.includes(comment.id);
              return (
                <div key={comment.id} className="df-card p-5">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-start gap-3">
                      <input
                        type="checkbox"
                        checked={checked}
                        aria-label={`Select comment by ${comment.author_name}`}
                        onChange={(e) =>
                          setSelectedIds((prev) =>
                            e.target.checked ? [...prev, comment.id] : prev.filter((id) => id !== comment.id),
                          )
                        }
                        className="mt-1 h-4 w-4 accent-[var(--accent)]"
                      />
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
                  <p className="mt-3 pl-7 text-sm leading-relaxed text-[var(--text-secondary)]">{comment.body}</p>
                </div>
              );
            })}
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
  const [recounting, setRecounting] = useState(false);

  const [catName, setCatName] = useState('');
  const [catDesc, setCatDesc] = useState('');
  const [tagName, setTagName] = useState('');
  const [prodCatName, setProdCatName] = useState('');
  const [prodCatDesc, setProdCatDesc] = useState('');

  const [editing, setEditing] = useState<{
    kind: 'category' | 'tag' | 'product-category';
    id: number;
    name: string;
    description: string;
  } | null>(null);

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

  const handleRecount = async () => {
    setRecounting(true);
    try {
      const res = await api.post<{ message: string }>('/dashboard/taxonomy/recount');
      notify(res.message);
      await loadTaxonomy();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Recount failed.', 'error');
    } finally {
      setRecounting(false);
    }
  };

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

  const saveEdit = async () => {
    if (!editing) return;
    try {
      const endpoint =
        editing.kind === 'category'
          ? `/dashboard/categories/${editing.id}`
          : editing.kind === 'tag'
            ? `/dashboard/tags/${editing.id}`
            : `/dashboard/product-categories/${editing.id}`;
      const body = editing.kind === 'tag' ? { name: editing.name } : { name: editing.name, description: editing.description || null };
      const res = await api.put<{ message: string }>(endpoint, body);
      notify(res.message);
      setEditing(null);
      await loadTaxonomy();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Update failed.', 'error');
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
        as="h1"
        eyebrow="Content & Catalog Architecture"
        title="Unified Taxonomy"
        description="Create, rename, and recount editorial blog categories, article tags, and marketplace package categories."
        action={
          <Button type="button" variant="secondary" size="sm" loading={recounting} onClick={() => void handleRecount()}>
            <RefreshCcw className="h-3.5 w-3.5" /> Recount Totals
          </Button>
        }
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
            {categories.map((cat) => {
              const isEdit = editing?.kind === 'category' && editing.id === cat.id;
              return (
                <div key={cat.id} className="flex items-center justify-between gap-2 py-2.5">
                  {isEdit && editing ? (
                    <div className="flex flex-1 flex-wrap items-center gap-2">
                      <input
                        value={editing.name}
                        onChange={(e) => setEditing({ ...editing, name: e.target.value })}
                        className="df-input flex-1 py-1 text-xs"
                      />
                      <Button type="button" size="sm" variant="primary" onClick={() => void saveEdit()} aria-label="Save category">
                        <Save className="h-3.5 w-3.5" />
                      </Button>
                      <Button type="button" size="sm" variant="ghost" onClick={() => setEditing(null)} aria-label="Cancel edit">
                        <X className="h-3.5 w-3.5" />
                      </Button>
                    </div>
                  ) : (
                    <>
                      <div>
                        <p className="text-sm font-semibold text-[var(--text-primary)]">{cat.name}</p>
                        <p className="font-mono text-xs text-[var(--text-muted)]">
                          /{cat.slug} · {cat.posts_count ?? 0} posts
                        </p>
                      </div>
                      <div className="flex items-center gap-1">
                        <Button
                          variant="ghost"
                          size="sm"
                          aria-label={`Edit category ${cat.name}`}
                          onClick={() => setEditing({ kind: 'category', id: cat.id, name: cat.name, description: cat.description ?? '' })}
                        >
                          <Edit3 className="h-3.5 w-3.5" />
                        </Button>
                        <Button
                          variant="ghost"
                          size="sm"
                          aria-label={`Delete category ${cat.name}`}
                          onClick={() => setDeleteTarget({ kind: 'category', id: cat.id, name: cat.name })}
                        >
                          <Trash2 className="h-3.5 w-3.5 text-[var(--danger-ink)]" />
                        </Button>
                      </div>
                    </>
                  )}
                </div>
              );
            })}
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
            {tags.map((tag) => {
              const isEdit = editing?.kind === 'tag' && editing.id === tag.id;
              return isEdit && editing ? (
                <div key={tag.id} className="inline-flex items-center gap-1">
                  <input
                    value={editing.name}
                    onChange={(e) => setEditing({ ...editing, name: e.target.value })}
                    className="df-input w-28 py-0.5 font-mono text-xs"
                  />
                  <Button type="button" size="sm" variant="primary" onClick={() => void saveEdit()} aria-label="Save tag">
                    <Check className="h-3 w-3" />
                  </Button>
                  <Button type="button" size="sm" variant="ghost" onClick={() => setEditing(null)} aria-label="Cancel tag edit">
                    <X className="h-3 w-3" />
                  </Button>
                </div>
              ) : (
                <span
                  key={tag.id}
                  className="inline-flex items-center gap-1.5 rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-1 font-mono text-xs text-[var(--text-secondary)]"
                >
                  #{tag.name} ({tag.posts_count ?? 0})
                  <button
                    type="button"
                    onClick={() => setEditing({ kind: 'tag', id: tag.id, name: tag.name, description: '' })}
                    className="cursor-pointer text-[var(--text-muted)] hover:text-[var(--accent)]"
                    aria-label={`Edit tag ${tag.name}`}
                  >
                    <Edit3 className="h-3 w-3" />
                  </button>
                  <button
                    type="button"
                    onClick={() => setDeleteTarget({ kind: 'tag', id: tag.id, name: `#${tag.name}` })}
                    className="cursor-pointer text-[var(--text-muted)] hover:text-[var(--danger-ink)]"
                    aria-label={`Delete tag ${tag.name}`}
                  >
                    <X className="h-3 w-3" />
                  </button>
                </span>
              );
            })}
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
          {productCategories.map((pc) => {
            const isEdit = editing?.kind === 'product-category' && editing.id === pc.id;
            return (
              <div key={pc.id} className="flex items-center justify-between gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 px-3.5 py-2.5">
                {isEdit && editing ? (
                  <div className="flex flex-1 items-center gap-1.5">
                    <input
                      value={editing.name}
                      onChange={(e) => setEditing({ ...editing, name: e.target.value })}
                      className="df-input flex-1 py-1 text-xs"
                    />
                    <Button type="button" size="sm" variant="primary" onClick={() => void saveEdit()} aria-label="Save package category">
                      <Check className="h-3 w-3" />
                    </Button>
                    <Button type="button" size="sm" variant="ghost" onClick={() => setEditing(null)} aria-label="Cancel">
                      <X className="h-3 w-3" />
                    </Button>
                  </div>
                ) : (
                  <>
                    <div className="min-w-0">
                      <p className="truncate text-sm font-semibold text-[var(--text-primary)]">{pc.name}</p>
                      <p className="font-mono text-xs text-[var(--text-muted)]">
                        /{pc.slug} · {pc.products_count ?? 0} packages
                      </p>
                    </div>
                    <div className="flex items-center gap-1">
                      <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Edit marketplace category ${pc.name}`}
                        onClick={() => setEditing({ kind: 'product-category', id: pc.id, name: pc.name, description: pc.description ?? '' })}
                      >
                        <Edit3 className="h-3.5 w-3.5" />
                      </Button>
                      <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Delete marketplace category ${pc.name}`}
                        onClick={() => setDeleteTarget({ kind: 'product-category', id: pc.id, name: pc.name })}
                      >
                        <Trash2 className="h-3.5 w-3.5 text-[var(--danger-ink)]" />
                      </Button>
                    </div>
                  </>
                )}
              </div>
            );
          })}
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
