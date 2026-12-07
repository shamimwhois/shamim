import { useCallback, useEffect, useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { CheckCircle2, Edit3, Eye, PackagePlus, RefreshCcw, RotateCcw, Trash2, Upload } from 'lucide-react';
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
  Modal,
  Pagination,
  SectionHeader,
  TableSkeleton,
  Tabs,
  statusTone,
} from '@/design-system';
import type { PaginationMeta, Product, ProductCategory } from '@/types/api';

type PackageScope = 'all' | 'review' | 'mine';

export function SellerProductsPage() {
  useDocumentTitle('Packages & Review Queue');
  const { notify, hasPermission, hasAnyPermission } = useApp();
  const [searchParams, setSearchParams] = useSearchParams();
  const canReview = hasPermission('product:review');
  const canManageAll = hasAnyPermission('product:manage-any', 'product:review');

  const initialScope = (searchParams.get('scope') as PackageScope | null) ?? (canManageAll ? 'all' : 'mine');
  const [scope, setScope] = useState<PackageScope>(canManageAll ? initialScope : 'mine');
  const [q, setQ] = useState('');
  const debouncedQ = useDebouncedValue(q, 250);
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);

  const [products, setProducts] = useState<Product[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [pendingReviewCount, setPendingReviewCount] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Product | null>(null);
  const [reviewTarget, setReviewTarget] = useState<{ product: Product; decision: 'approve' | 'reject' } | null>(null);
  const [reviewNotes, setReviewNotes] = useState('');
  const [mutating, setMutating] = useState(false);

  const loadProducts = useCallback(async () => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    params.set('scope', canManageAll ? scope : 'mine');
    if (debouncedQ.trim()) params.set('q', debouncedQ.trim());
    if (status) params.set('status', status);
    if (page > 1) params.set('page', String(page));

    try {
      const res = await api.get<{
        data: Product[];
        meta: PaginationMeta;
        pending_review_count?: number;
      }>(`/seller/products?${params.toString()}`);
      setProducts(res.data);
      setMeta(res.meta);
      setPendingReviewCount(res.pending_review_count ?? 0);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load packages.');
    } finally {
      setLoading(false);
    }
  }, [canManageAll, scope, debouncedQ, status, page]);

  useEffect(() => {
    void loadProducts();
  }, [loadProducts]);

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setMutating(true);
    try {
      const res = await api.delete<{ message: string }>(`/seller/products/${deleteTarget.id}`);
      notify(res.message, 'info');
      setDeleteTarget(null);
      await loadProducts();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Delete failed.', 'error');
    } finally {
      setMutating(false);
    }
  };

  const confirmReview = async () => {
    if (!reviewTarget) return;
    setMutating(true);
    try {
      const res = await api.post<{ message: string }>(`/seller/products/${reviewTarget.product.id}/review`, {
        decision: reviewTarget.decision,
        review_notes: reviewNotes.trim() || null,
      });
      notify(res.message);
      setReviewTarget(null);
      setReviewNotes('');
      await loadProducts();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Review action failed.', 'error');
    } finally {
      setMutating(false);
    }
  };

  const changeScope = (next: PackageScope) => {
    setScope(next);
    setPage(1);
    const params = new URLSearchParams(searchParams);
    params.set('scope', next);
    setSearchParams(params, { replace: true });
  };

  return (
    <div className="space-y-6">
      <SectionHeader
        as="h1"
        eyebrow={canManageAll ? 'Unified Storefront & Review Queue' : 'Seller Catalog'}
        title={canManageAll ? 'Packages & Review Queue' : 'My Packages'}
        description={
          canManageAll
            ? 'Manage all marketplace packages, approve seller submissions with review feedback, or update your own releases.'
            : 'Build, version, and submit Laravel packages and private artifacts for marketplace listing.'
        }
        action={
          hasPermission('product:create') && (
            <ButtonLink to="/seller/products/new" variant="primary">
              <PackagePlus className="h-4 w-4" /> Create Package
            </ButtonLink>
          )
        }
      />

      {canManageAll && (
        <Tabs<PackageScope>
          value={scope}
          onChange={changeScope}
          items={[
            { value: 'all', label: 'All Catalog' },
            { value: 'review', label: 'Review Queue', count: pendingReviewCount },
            { value: 'mine', label: 'My Packages' },
          ]}
        />
      )}

      <div className="df-card flex flex-col gap-3 p-4 sm:flex-row">
        <input
          type="search"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
          placeholder="Search package name, slug, or tagline..."
          aria-label="Search packages"
          className="df-input flex-1"
        />
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          aria-label="Filter packages by status"
          className="df-input sm:w-44"
        >
          <option value="">All statuses</option>
          <option value="published">Published</option>
          <option value="submitted">Submitted for Review</option>
          <option value="draft">Draft</option>
          <option value="archived">Archived</option>
        </select>
      </div>

      {error ? (
        <Alert tone="danger" title="Failed to load packages">
          <p>{error}</p>
          <Button size="sm" variant="secondary" className="mt-3" onClick={() => void loadProducts()}>
            <RefreshCcw className="h-3.5 w-3.5" /> Retry
          </Button>
        </Alert>
      ) : loading ? (
        <TableSkeleton rows={5} />
      ) : products.length === 0 ? (
        <EmptyState
          title={scope === 'review' ? 'Review queue is clear' : 'No packages found'}
          description={
            scope === 'review'
              ? 'No seller packages are currently awaiting review approval.'
              : 'Create your first Laravel package, CLI tool, or starter kit.'
          }
          action={
            hasPermission('product:create') && scope !== 'review' ? (
              <ButtonLink to="/seller/products/new" variant="primary">Create Package</ButtonLink>
            ) : undefined
          }
        />
      ) : (
        <>
          <div className="space-y-3">
            {products.map((product) => (
              <div key={product.id} className="df-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div className="min-w-0">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="truncate text-base font-bold text-[var(--text-primary)]">{product.name}</span>
                    <Badge tone={statusTone(product.status)}>{product.status_label}</Badge>
                    <Badge>{product.formatted_price}</Badge>
                    {product.is_featured && <Badge tone="emerald">Featured</Badge>}
                  </div>
                  <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                    /{product.slug} · v{product.version} · {product.downloads_count} downloads
                    {product.seller ? ` · by ${product.seller.name}` : ''} ·{' '}
                    {product.has_artifact ? `Artifact: ${product.artifact_name}` : 'No artifact uploaded'}
                  </p>
                  {product.review_notes && (
                    <p className="mt-1.5 rounded bg-[var(--amber-soft)] px-2.5 py-1 text-xs text-[var(--amber-ink)]">
                      Reviewer note: {product.review_notes}
                    </p>
                  )}
                </div>
                <div className="flex flex-wrap items-center gap-2">
                  {product.status === 'published' && (
                    <ButtonLink to={`/marketplace/${product.slug}`} variant="ghost" size="sm" ariaLabel={`View live ${product.name}`}>
                      <Eye className="h-3.5 w-3.5" />
                    </ButtonLink>
                  )}
                  {canReview && product.status !== 'published' && (
                    <Button
                      variant="primary"
                      size="sm"
                      onClick={() => {
                        setReviewNotes('');
                        setReviewTarget({ product, decision: 'approve' });
                      }}
                    >
                      <CheckCircle2 className="h-3.5 w-3.5" /> Approve &amp; Publish
                    </Button>
                  )}
                  {canReview && product.status === 'submitted' && (
                    <Button
                      variant="secondary"
                      size="sm"
                      onClick={() => {
                        setReviewNotes(product.review_notes ?? '');
                        setReviewTarget({ product, decision: 'reject' });
                      }}
                    >
                      <RotateCcw className="h-3.5 w-3.5" /> Return to Draft
                    </Button>
                  )}
                  <ButtonLink to={`/seller/products/${product.id}/edit`} variant="secondary" size="sm">
                    <Edit3 className="h-3.5 w-3.5" /> Edit
                  </ButtonLink>
                  <Button
                    variant="danger"
                    size="sm"
                    aria-label={`Delete ${product.name}`}
                    onClick={() => setDeleteTarget(product)}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </div>
            ))}
          </div>

          <Pagination meta={meta} onPageChange={setPage} />
        </>
      )}

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete package?"
        description={deleteTarget ? `Permanently delete "${deleteTarget.name}" from the catalog? This cannot be undone.` : ''}
        confirmLabel="Delete Package"
        loading={mutating}
        onConfirm={confirmDelete}
        onClose={() => !mutating && setDeleteTarget(null)}
      />

      <Modal
        open={reviewTarget !== null}
        title={reviewTarget?.decision === 'approve' ? 'Approve & Publish Package' : 'Return Package to Draft'}
        onClose={() => !mutating && setReviewTarget(null)}
      >
        {reviewTarget && (
          <div className="space-y-4 text-sm">
            <p className="text-[var(--text-secondary)]">
              {reviewTarget.decision === 'approve'
                ? `Publish "${reviewTarget.product.name}" (v${reviewTarget.product.version}) live to the public Marketplace?`
                : `Return "${reviewTarget.product.name}" to draft and share revision guidance with the seller?`}
            </p>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                Reviewer Notes {reviewTarget.decision === 'reject' ? '(recommended)' : '(optional)'}
              </label>
              <textarea
                rows={3}
                value={reviewNotes}
                onChange={(e) => setReviewNotes(e.target.value)}
                placeholder="Share verification checklist or requested changes..."
                className="df-input text-xs"
              />
            </div>
            <div className="flex justify-end gap-2">
              <Button variant="secondary" size="sm" onClick={() => setReviewTarget(null)}>Cancel</Button>
              <Button
                variant={reviewTarget.decision === 'approve' ? 'primary' : 'danger'}
                size="sm"
                loading={mutating}
                onClick={() => void confirmReview()}
              >
                {reviewTarget.decision === 'approve' ? 'Approve & Publish' : 'Return to Draft'}
              </Button>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}

export function SellerProductEditPage() {
  const { id } = useParams<{ id: string }>();
  const isEditing = Boolean(id);
  useDocumentTitle(isEditing ? 'Edit Package' : 'Create Package');
  const navigate = useNavigate();
  const { site, notify, hasPermission, hasAnyPermission } = useApp();

  const canPublishDirect = hasAnyPermission('product:review', 'product:manage-any');
  const canFeature = hasPermission('product:manage-any');

  const [categories, setCategories] = useState<ProductCategory[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [tagline, setTagline] = useState('');
  const [description, setDescription] = useState('');
  const [metaTitle, setMetaTitle] = useState('');
  const [metaDescription, setMetaDescription] = useState('');
  const [reviewNotes, setReviewNotes] = useState<string | null>(null);
  const [changelog, setChangelog] = useState('');
  const [categoryId, setCategoryId] = useState('');
  const [pricingModel, setPricingModel] = useState<'free' | 'one_time' | 'subscription'>('one_time');
  const [priceDollars, setPriceDollars] = useState('49');
  const [currency, setCurrency] = useState(site?.currency ?? 'USD');
  const [licenseType, setLicenseType] = useState<'personal' | 'commercial' | 'enterprise' | 'mit'>('commercial');
  const [version, setVersion] = useState('1.0.0');
  const [status, setStatus] = useState<'draft' | 'submitted' | 'published' | 'archived'>('draft');
  const [composerPackage, setComposerPackage] = useState('');
  const [demoUrl, setDemoUrl] = useState('');
  const [docsUrl, setDocsUrl] = useState('');
  const [repoUrl, setRepoUrl] = useState('');
  const [featuresText, setFeaturesText] = useState('');
  const [requirementsText, setRequirementsText] = useState('PHP 8.5+\nLaravel 13+');
  const [isFeatured, setIsFeatured] = useState(false);
  const [artifactFile, setArtifactFile] = useState<File | null>(null);
  const [existingArtifact, setExistingArtifact] = useState<string | null>(null);
  const [removeArtifact, setRemoveArtifact] = useState(false);

  const [previewMode, setPreviewMode] = useState(false);
  const [previewHtml, setPreviewHtml] = useState('');
  const [previewBusy, setPreviewBusy] = useState(false);

  useEffect(() => {
    const loaders: Promise<unknown>[] = [
      api.get<{ product_categories?: ProductCategory[] }>('/dashboard/taxonomy').then((res) => {
        setCategories(res.product_categories ?? []);
      }),
    ];

    if (id) {
      loaders.push(
        api.get<{ product: Product }>(`/seller/products/${id}`).then(({ product: p }) => {
          setName(p.name);
          setSlug(p.slug);
          setTagline(p.tagline);
          setDescription(p.description ?? '');
          setMetaTitle(p.meta_title ?? '');
          setMetaDescription(p.meta_description ?? '');
          setReviewNotes(p.review_notes ?? null);
          setChangelog(p.changelog ?? '');
          setCategoryId(p.product_category_id ? String(p.product_category_id) : '');
          setPricingModel(p.pricing_model);
          setPriceDollars((p.price_cents / 100).toFixed(2));
          setCurrency(p.currency);
          setLicenseType(p.license_type);
          setVersion(p.version);
          setStatus(p.status);
          setComposerPackage(p.composer_package ?? '');
          setDemoUrl(p.demo_url ?? '');
          setDocsUrl(p.docs_url ?? '');
          setRepoUrl(p.repo_url ?? '');
          setFeaturesText(p.features.join('\n'));
          setRequirementsText(p.requirements.join('\n'));
          setIsFeatured(p.is_featured);
          setExistingArtifact(p.artifact_name);
        }),
      );
    }

    Promise.all(loaders)
      .catch((err: unknown) => {
        setLoadError(err instanceof ApiError ? err.firstError() : 'Unable to load package editor.');
      })
      .finally(() => setLoading(false));
  }, [id]);

  const togglePreview = async () => {
    if (previewMode) {
      setPreviewMode(false);
      return;
    }
    setPreviewBusy(true);
    try {
      const res = await api.post<{ html: string }>('/dashboard/editor/preview', { markdown: description || 'Write a package overview first.' });
      setPreviewHtml(res.html);
      setPreviewMode(true);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Preview unavailable.', 'error');
    } finally {
      setPreviewBusy(false);
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const fd = new FormData();
      fd.append('name', name);
      if (slug.trim()) fd.append('slug', slug.trim());
      fd.append('tagline', tagline);
      fd.append('description', description);
      if (metaTitle.trim()) fd.append('meta_title', metaTitle.trim());
      if (metaDescription.trim()) fd.append('meta_description', metaDescription.trim());
      if (changelog.trim()) fd.append('changelog', changelog.trim());
      if (categoryId) fd.append('product_category_id', categoryId);
      fd.append('pricing_model', pricingModel);
      fd.append('price_cents', String(pricingModel === 'free' ? 0 : Math.round(Number(priceDollars || '0') * 100)));
      fd.append('currency', currency);
      fd.append('license_type', licenseType);
      fd.append('version', version);
      fd.append('status', status);
      if (composerPackage.trim()) fd.append('composer_package', composerPackage.trim());
      if (demoUrl.trim()) fd.append('demo_url', demoUrl.trim());
      if (docsUrl.trim()) fd.append('docs_url', docsUrl.trim());
      if (repoUrl.trim()) fd.append('repo_url', repoUrl.trim());
      if (canFeature) fd.append('is_featured', isFeatured ? '1' : '0');
      if (removeArtifact) fd.append('remove_artifact', '1');

      featuresText
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
        .forEach((f) => fd.append('features[]', f));

      requirementsText
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
        .forEach((r) => fd.append('requirements[]', r));

      if (artifactFile) {
        fd.append('artifact', artifactFile);
      }

      const path = isEditing && id ? `/seller/products/${id}` : '/seller/products';
      const res = await api.upload<{ message: string; product: Product }>(path, fd);
      notify(res.message);
      navigate('/seller/products');
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Unable to save package.', 'error');
    } finally {
      setSaving(false);
    }
  };

  if (loading) return <TableSkeleton rows={6} />;
  if (loadError) {
    return (
      <Alert tone="danger" title="Package unavailable">
        <p>{loadError}</p>
        <div className="mt-3">
          <ButtonLink to="/seller/products" variant="secondary" size="sm">Back to Packages</ButtonLink>
        </div>
      </Alert>
    );
  }

  return (
    <div className="space-y-6">
      <SectionHeader
        as="h1"
        eyebrow="Storefront Catalog"
        title={isEditing ? 'Edit Package' : 'Create Package'}
        description={
          canPublishDirect
            ? 'Configure package metadata, SEO, Markdown overview, pricing, changelog, and private downloadable artifacts.'
            : 'Draft your package and submit it for administrator review before public marketplace listing.'
        }
        action={<ButtonLink to="/seller/products" variant="ghost" size="sm">Back</ButtonLink>}
      />

      {reviewNotes && (
        <Alert tone="warning" title="Reviewer Feedback">{reviewNotes}</Alert>
      )}

      <form onSubmit={(e) => void handleSubmit(e)} className="df-card space-y-5 p-6">
        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Package Name *</label>
            <input required value={name} onChange={(e) => setName(e.target.value)} className="df-input" />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Slug</label>
            <input value={slug} onChange={(e) => setSlug(e.target.value)} placeholder="auto-slug" className="df-input font-mono text-xs" />
          </div>
        </div>

        <div>
          <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Tagline *</label>
          <input required value={tagline} onChange={(e) => setTagline(e.target.value)} className="df-input" />
        </div>

        <div>
          <div className="mb-1.5 flex items-center justify-between">
            <label className="text-xs font-medium text-[var(--text-secondary)]">Markdown Description *</label>
            <Button type="button" variant="ghost" size="sm" loading={previewBusy} onClick={() => void togglePreview()}>
              <Eye className="h-3.5 w-3.5" /> {previewMode ? 'Edit Markdown' : 'Live Preview'}
            </Button>
          </div>
          {previewMode ? (
            <div
              className="df-prose min-h-[12rem] rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-5"
              dangerouslySetInnerHTML={{ __html: previewHtml }}
            />
          ) : (
            <textarea required rows={7} value={description} onChange={(e) => setDescription(e.target.value)} className="df-input font-mono text-xs" />
          )}
        </div>

        <div className="grid gap-4 sm:grid-cols-3 lg:grid-cols-5">
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Category</label>
            <select value={categoryId} onChange={(e) => setCategoryId(e.target.value)} className="df-input">
              <option value="">None</option>
              {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Pricing</label>
            <select value={pricingModel} onChange={(e) => setPricingModel(e.target.value as 'free' | 'one_time' | 'subscription')} className="df-input">
              <option value="free">Free</option>
              <option value="one_time">One-Time</option>
              <option value="subscription">Subscription</option>
            </select>
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Price ({currency})</label>
            <input
              type="number"
              min="0"
              step="0.01"
              disabled={pricingModel === 'free'}
              value={pricingModel === 'free' ? '0' : priceDollars}
              onChange={(e) => setPriceDollars(e.target.value)}
              className="df-input font-mono"
            />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">License</label>
            <select value={licenseType} onChange={(e) => setLicenseType(e.target.value as 'personal' | 'commercial' | 'enterprise' | 'mit')} className="df-input">
              <option value="personal">Personal</option>
              <option value="commercial">Commercial</option>
              <option value="enterprise">Enterprise</option>
              <option value="mit">MIT Open Source</option>
            </select>
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Status</label>
            <select
              value={status}
              onChange={(e) => setStatus(e.target.value as 'draft' | 'submitted' | 'published' | 'archived')}
              className="df-input"
            >
              <option value="draft">Draft</option>
              <option value="submitted">Submit for Review</option>
              {canPublishDirect && <option value="published">Published</option>}
              <option value="archived">Archived</option>
            </select>
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Version *</label>
            <input required value={version} onChange={(e) => setVersion(e.target.value)} className="df-input font-mono text-xs" />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Currency</label>
            <select value={currency} onChange={(e) => setCurrency(e.target.value)} className="df-input">
              <option value="USD">USD</option>
              <option value="BDT">BDT</option>
              <option value="EUR">EUR</option>
              <option value="GBP">GBP</option>
            </select>
          </div>
          <div className="sm:col-span-2">
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Composer Package (`vendor/name`)</label>
            <input
              value={composerPackage}
              onChange={(e) => setComposerPackage(e.target.value)}
              placeholder="shamim/package-name"
              pattern="^[a-z0-9](?:[_.-]?[a-z0-9]+)*/[a-z0-9](?:[._-]?[a-z0-9]+)*$"
              className="df-input font-mono text-xs"
            />
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-3">
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Demo URL</label>
            <input type="url" value={demoUrl} onChange={(e) => setDemoUrl(e.target.value)} className="df-input" />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Docs URL</label>
            <input type="url" value={docsUrl} onChange={(e) => setDocsUrl(e.target.value)} className="df-input" />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Repo URL</label>
            <input type="url" value={repoUrl} onChange={(e) => setRepoUrl(e.target.value)} className="df-input" />
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">SEO Meta Title (optional)</label>
            <input value={metaTitle} onChange={(e) => setMetaTitle(e.target.value)} placeholder="Defaults to package name" className="df-input text-xs" />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">SEO Meta Description (optional)</label>
            <input value={metaDescription} onChange={(e) => setMetaDescription(e.target.value)} placeholder="Defaults to tagline" className="df-input text-xs" />
          </div>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Features (one per line)</label>
            <textarea rows={4} value={featuresText} onChange={(e) => setFeaturesText(e.target.value)} className="df-input text-xs" />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Requirements (one per line)</label>
            <textarea rows={4} value={requirementsText} onChange={(e) => setRequirementsText(e.target.value)} className="df-input font-mono text-xs" />
          </div>
        </div>

        <div>
          <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Release Changelog (optional)</label>
          <textarea
            rows={3}
            value={changelog}
            onChange={(e) => setChangelog(e.target.value)}
            placeholder="v1.0.0 — Initial PHP 8.5 + Laravel 13 release..."
            className="df-input font-mono text-xs"
          />
        </div>

        <div className="space-y-2 rounded-lg border border-dashed border-[var(--border-strong)] bg-[var(--bg-subtle)] p-4">
          <label className="flex cursor-pointer flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex items-center gap-2.5 text-sm text-[var(--text-primary)]">
              <Upload className="h-4 w-4 text-[var(--accent)]" />
              <span>
                {artifactFile
                  ? `Selected: ${artifactFile.name}`
                  : existingArtifact
                    ? `Current private artifact: ${existingArtifact}`
                    : 'Upload private downloadable artifact (.zip, .tar, .gz, .pdf — max 50MB)'}
              </span>
            </div>
            <input
              type="file"
              accept=".zip,.tar,.gz,.pdf"
              onChange={(e) => {
                setArtifactFile(e.target.files?.[0] ?? null);
                setRemoveArtifact(false);
              }}
              className="text-xs text-[var(--text-secondary)]"
            />
          </label>
          {existingArtifact && !artifactFile && (
            <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-[var(--danger-ink)]">
              <input type="checkbox" checked={removeArtifact} onChange={(e) => setRemoveArtifact(e.target.checked)} />
              Remove existing private artifact on save
            </label>
          )}
        </div>

        {canFeature && (
          <label className="flex cursor-pointer items-center gap-2 text-sm text-[var(--text-secondary)]">
            <input type="checkbox" checked={isFeatured} onChange={(e) => setIsFeatured(e.target.checked)} className="h-4 w-4 accent-[var(--accent)]" />
            Feature this package on homepage &amp; marketplace
          </label>
        )}

        <div className="flex justify-end gap-3 border-t border-[var(--border-hairline)] pt-4">
          <ButtonLink to="/seller/products" variant="secondary">Cancel</ButtonLink>
          <Button type="submit" variant="primary" loading={saving}>
            {isEditing ? 'Save Changes' : 'Create Package'}
          </Button>
        </div>
      </form>
    </div>
  );
}
