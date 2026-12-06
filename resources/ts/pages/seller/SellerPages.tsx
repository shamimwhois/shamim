import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Edit3, PackagePlus, Trash2, Upload } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Badge, Button, ConfirmDialog, EmptyState, PageLoader, SectionHeader, statusTone } from '@/design-system';
import type { Product, ProductCategory } from '@/types/api';

interface SellerOverviewPayload {
  metrics: {
    total_products: number;
    published_products: number;
    total_sales: number;
    formatted_gross: string;
    formatted_commission: string;
    formatted_net: string;
  };
  recent_products: Product[];
}

export function SellerDashboardPage() {
  const [data, setData] = useState<SellerOverviewPayload | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get<SellerOverviewPayload>('/seller/overview')
      .then(setData)
      .finally(() => setLoading(false));
  }, []);

  if (loading || !data) return <PageLoader label="Loading Seller Studio..." />;

  const stats = [
    { label: 'Published Packages', value: `${data.metrics.published_products} / ${data.metrics.total_products}` },
    { label: 'Completed Sales', value: data.metrics.total_sales },
    { label: 'Gross Revenue', value: data.metrics.formatted_gross },
    { label: 'Platform Fee', value: data.metrics.formatted_commission },
    { label: 'Net Earnings', value: data.metrics.formatted_net },
  ];

  return (
    <div className="space-y-8">
      <SectionHeader
        eyebrow="Seller Studio"
        title="Revenue & Packages"
        description="Track paid package settlements, release new versions, and upload private downloadable artifacts."
        action={
          <Link to="/seller/products/new">
            <Button variant="primary">
              <PackagePlus className="h-4 w-4" /> New Package
            </Button>
          </Link>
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

      <div className="df-card p-6">
        <div className="mb-4 flex items-center justify-between">
          <h2 className="text-base font-bold text-[var(--text-primary)]">Recent Packages</h2>
          <Link to="/seller/products" className="text-xs font-medium text-[var(--accent)] hover:underline">
            Manage all
          </Link>
        </div>
        {data.recent_products.length === 0 ? (
          <p className="text-sm text-[var(--text-muted)]">No packages listed yet.</p>
        ) : (
          <div className="divide-y divide-[var(--border-hairline)]">
            {data.recent_products.map((product) => (
              <div key={product.id} className="flex items-center justify-between gap-4 py-3">
                <div>
                  <Link
                    to={`/seller/products/${product.id}/edit`}
                    className="text-sm font-semibold text-[var(--text-primary)] hover:text-[var(--accent)]"
                  >
                    {product.name}
                  </Link>
                  <p className="font-mono text-xs text-[var(--text-muted)]">
                    v{product.version} · {product.formatted_price} · {product.sales_count} sales ·{' '}
                    {product.has_artifact ? product.artifact_name ?? 'Artifact attached' : 'No ZIP uploaded'}
                  </p>
                </div>
                <Badge tone={statusTone(product.status)}>{product.status_label}</Badge>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}

export function SellerProductsPage() {
  const { notify } = useApp();
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(true);
  const [deleteTarget, setDeleteTarget] = useState<Product | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadProducts = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{ data: Product[] }>('/seller/products');
      setProducts(res.data);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadProducts();
  }, [loadProducts]);

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      const res = await api.delete<{ message: string }>(`/seller/products/${deleteTarget.id}`);
      notify(res.message, 'info');
      setDeleteTarget(null);
      await loadProducts();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Delete failed.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  if (loading) return <PageLoader label="Loading packages..." />;

  return (
    <div>
      <SectionHeader
        eyebrow="Catalog Management"
        title="My Packages"
        action={
          <Link to="/seller/products/new">
            <Button variant="primary">
              <PackagePlus className="h-4 w-4" /> Create Package
            </Button>
          </Link>
        }
      />

      {products.length === 0 ? (
        <EmptyState
          title="No packages yet"
          description="Publish your first Laravel package, CLI tool, or starter kit."
          action={<Link to="/seller/products/new"><Button variant="primary">Create Package</Button></Link>}
        />
      ) : (
        <div className="space-y-3">
          {products.map((product) => (
            <div key={product.id} className="df-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
              <div>
                <div className="flex flex-wrap items-center gap-2">
                  <span className="text-base font-bold text-[var(--text-primary)]">{product.name}</span>
                  <Badge tone={statusTone(product.status)}>{product.status_label}</Badge>
                  <Badge>{product.formatted_price}</Badge>
                </div>
                <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                  /{product.slug} · v{product.version} · {product.downloads_count} downloads ·{' '}
                  {product.has_artifact ? `Artifact: ${product.artifact_name}` : 'No artifact uploaded'}
                </p>
              </div>
              <div className="flex items-center gap-2">
                <Link to={`/seller/products/${product.id}/edit`}>
                  <Button variant="secondary" size="sm"><Edit3 className="h-3.5 w-3.5" /> Edit</Button>
                </Link>
                <Button variant="danger" size="sm" aria-label={`Delete ${product.name}`} onClick={() => setDeleteTarget(product)}>
                  <Trash2 className="h-3.5 w-3.5" />
                </Button>
              </div>
            </div>
          ))}
        </div>
      )}

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete package?"
        description={deleteTarget ? `Permanently delete "${deleteTarget.name}" from your catalog? This cannot be undone.` : ''}
        confirmLabel="Delete Package"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => !deleting && setDeleteTarget(null)}
      />
    </div>
  );
}

export function SellerProductEditPage() {
  const { id } = useParams<{ id: string }>();
  const isEditing = Boolean(id);
  const navigate = useNavigate();
  const { user, notify } = useApp();

  const [categories, setCategories] = useState<ProductCategory[]>([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  const [name, setName] = useState('');
  const [slug, setSlug] = useState('');
  const [tagline, setTagline] = useState('');
  const [description, setDescription] = useState('');
  const [categoryId, setCategoryId] = useState('');
  const [pricingModel, setPricingModel] = useState<'free' | 'one_time' | 'subscription'>('one_time');
  const [priceDollars, setPriceDollars] = useState('49');
  const [currency, setCurrency] = useState('USD');
  const [licenseType, setLicenseType] = useState<'personal' | 'commercial' | 'enterprise' | 'mit'>('commercial');
  const [version, setVersion] = useState('1.0.0');
  const [status, setStatus] = useState<'draft' | 'pending_review' | 'published' | 'archived'>('draft');
  const [composerPackage, setComposerPackage] = useState('');
  const [demoUrl, setDemoUrl] = useState('');
  const [docsUrl, setDocsUrl] = useState('');
  const [repoUrl, setRepoUrl] = useState('');
  const [featuresText, setFeaturesText] = useState('');
  const [requirementsText, setRequirementsText] = useState('PHP ^8.5\nLaravel ^13.0');
  const [isFeatured, setIsFeatured] = useState(false);
  const [artifactFile, setArtifactFile] = useState<File | null>(null);
  const [existingArtifact, setExistingArtifact] = useState<string | null>(null);

  useEffect(() => {
    const loaders: Promise<unknown>[] = [
      api.get<{ categories: ProductCategory[] }>('/seller/products').then((res) => setCategories(res.categories)),
    ];

    if (id) {
      loaders.push(
        api.get<{ product: Product }>(`/seller/products/${id}`).then((res) => {
          const p = res.product;
          setName(p.name);
          setSlug(p.slug);
          setTagline(p.tagline);
          setDescription(p.description);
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

    Promise.all(loaders).finally(() => setLoading(false));
  }, [id]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const fd = new FormData();
      fd.append('name', name);
      if (slug.trim()) fd.append('slug', slug.trim());
      fd.append('tagline', tagline);
      fd.append('description', description);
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
      if (user?.role === 'admin') fd.append('is_featured', isFeatured ? '1' : '0');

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

  if (loading) return <PageLoader label="Loading package editor..." />;

  return (
    <div>
      <SectionHeader
        eyebrow="Seller Studio"
        title={isEditing ? 'Edit Package' : 'Create Package'}
        action={<Link to="/seller/products"><Button variant="ghost" size="sm">Back</Button></Link>}
      />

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
          <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Markdown Description *</label>
          <textarea required rows={7} value={description} onChange={(e) => setDescription(e.target.value)} className="df-input font-mono text-xs" />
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
            <select value={status} onChange={(e) => setStatus(e.target.value as 'draft' | 'pending_review' | 'published' | 'archived')} className="df-input">
              <option value="draft">Draft</option>
              <option value="pending_review">Pending Review</option>
              <option value="published">Published</option>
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
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Composer Package</label>
            <input value={composerPackage} onChange={(e) => setComposerPackage(e.target.value)} placeholder="shamim/package-name" className="df-input font-mono text-xs" />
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
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Features (one per line)</label>
            <textarea rows={4} value={featuresText} onChange={(e) => setFeaturesText(e.target.value)} className="df-input text-xs" />
          </div>
          <div>
            <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Requirements (one per line)</label>
            <textarea rows={4} value={requirementsText} onChange={(e) => setRequirementsText(e.target.value)} className="df-input font-mono text-xs" />
          </div>
        </div>

        <div className="rounded-lg border border-dashed border-[var(--border-strong)] bg-[var(--bg-subtle)] p-4">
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
              onChange={(e) => setArtifactFile(e.target.files?.[0] ?? null)}
              className="text-xs text-[var(--text-secondary)]"
            />
          </label>
        </div>

        {user?.role === 'admin' && (
          <label className="flex cursor-pointer items-center gap-2 text-sm text-[var(--text-secondary)]">
            <input type="checkbox" checked={isFeatured} onChange={(e) => setIsFeatured(e.target.checked)} className="h-4 w-4 accent-[var(--accent)]" />
            Feature this package on homepage & marketplace
          </label>
        )}

        <div className="flex justify-end gap-3 border-t border-[var(--border-hairline)] pt-4">
          <Link to="/seller/products"><Button variant="secondary" type="button">Cancel</Button></Link>
          <Button type="submit" variant="primary" loading={saving}>
            {isEditing ? 'Save Changes' : 'Create Package'}
          </Button>
        </div>
      </form>
    </div>
  );
}
