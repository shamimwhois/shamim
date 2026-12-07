import { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { ArrowRight, Bookmark, Check, CheckCircle2, Clock, Download, ExternalLink, MessageSquarePlus, Search, ShoppingCart } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Breadcrumbs,
  Button,
  ButtonLink,
  CardGridSkeleton,
  CopyButton,
  EmptyState,
  PageLoader,
  Pagination,
  SectionHeader,
} from '@/design-system';
import { ReviewCard, StarRatingDisplay } from '@/components/reviews/ReviewPrimitives';
import { ReviewSubmitModal } from '@/components/reviews/ReviewSubmitModal';
import type {
  CustomerReviewItem,
  CustomerReviewSummary,
  OrderRecord,
  PaginationMeta,
  Product,
  ProductCategory,
  PublicGateway,
} from '@/types/api';

function ProductCard({ product }: { product: Product }) {
  return (
    <Link to={`/marketplace/${product.slug}`} className="df-card df-card-hover flex min-w-0 flex-col p-6">
      <div className="mb-3 flex items-center justify-between gap-2">
        <Badge tone={product.is_free ? 'emerald' : 'neutral'}>{product.category?.name ?? 'Package'}</Badge>
        <span className="font-mono text-sm font-bold text-[var(--text-primary)]">{product.formatted_price}</span>
      </div>
      <h2 className="text-lg font-bold tracking-tight text-[var(--text-primary)]">{product.name}</h2>
      <p className="mt-1.5 flex-1 text-sm leading-relaxed text-[var(--text-secondary)]">{product.tagline}</p>
      {product.composer_package && (
        <code className="mt-4 block truncate rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2.5 py-1.5 font-mono text-[11px] text-[var(--text-secondary)]">
          composer require {product.composer_package}
        </code>
      )}
      <div className="mt-5 flex items-center justify-between border-t border-[var(--border-hairline)] pt-3.5 text-xs text-[var(--text-muted)]">
        <span className="font-mono">v{product.version} · {product.license_label}</span>
        {product.owned ? (
          <Badge tone="emerald">Owned</Badge>
        ) : (
          <span className="inline-flex items-center gap-1 font-medium text-[var(--accent)]">
            Inspect <ArrowRight className="h-3.5 w-3.5" />
          </span>
        )}
      </div>
    </Link>
  );
}

export function MarketplacePage() {
  useDocumentTitle('Marketplace');
  const [searchParams, setSearchParams] = useSearchParams();
  const [qInput, setQInput] = useState(searchParams.get('q') ?? '');

  const qs = searchParams.toString();
  const { data, loading } = useResource<{ data: Product[]; meta: PaginationMeta; categories: ProductCategory[] }>(
    `/products${qs ? `?${qs}` : ''}`,
  );

  const updateParam = (key: string, value: string) => {
    const next = new URLSearchParams(searchParams);
    if (value) next.set(key, value);
    else next.delete(key);
    if (key !== 'page') next.delete('page');
    setSearchParams(next);
  };

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <SectionHeader
        as="h1"
        eyebrow="Engineering Packages"
        title="Marketplace"
        description="Production Laravel packages, API starter kits, and commerce modules built for PHP 8.5 deployments with verified licenses."
      />

      <div className="df-card mb-8 grid gap-3 p-4 md:grid-cols-12">
        <form
          className="flex gap-2 md:col-span-5"
          onSubmit={(e) => {
            e.preventDefault();
            updateParam('q', qInput.trim());
          }}
        >
          <div className="relative flex-1">
            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-[var(--text-muted)]" />
            <input
              type="search"
              value={qInput}
              onChange={(e) => setQInput(e.target.value)}
              placeholder="Search packages, composer names..."
              className="df-input pl-9"
            />
          </div>
          <Button type="submit" variant="secondary">Search</Button>
        </form>

        <select
          value={searchParams.get('category') ?? ''}
          onChange={(e) => updateParam('category', e.target.value)}
          aria-label="Filter by category"
          className="df-input md:col-span-3"
        >
          <option value="">All categories</option>
          {(data?.categories ?? []).map((cat) => (
            <option key={cat.id} value={cat.slug}>{cat.name}</option>
          ))}
        </select>

        <select
          value={searchParams.get('pricing') ?? ''}
          onChange={(e) => updateParam('pricing', e.target.value)}
          aria-label="Filter by pricing"
          className="df-input md:col-span-2"
        >
          <option value="">All pricing</option>
          <option value="free">Free ($0)</option>
          <option value="paid">Commercial</option>
        </select>

        <select
          value={searchParams.get('sort') ?? 'featured'}
          onChange={(e) => updateParam('sort', e.target.value)}
          aria-label="Sort packages"
          className="df-input md:col-span-2"
        >
          <option value="featured">Featured</option>
          <option value="newest">Newest</option>
          <option value="popular">Popular</option>
          <option value="price_asc">Price: Low</option>
          <option value="price_desc">Price: High</option>
        </select>
      </div>

      {loading ? (
        <CardGridSkeleton count={6} />
      ) : !data || data.data.length === 0 ? (
        <EmptyState
          title="No matching packages"
          description="Try clearing a filter or searching with another term."
          action={<Button variant="secondary" onClick={() => { setQInput(''); setSearchParams({}); }}>Reset filters</Button>}
        />
      ) : (
        <>
          <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            {data.data.map((product) => <ProductCard key={product.id} product={product} />)}
          </div>
          <Pagination meta={data.meta} onPageChange={(page) => updateParam('page', String(page))} />
        </>
      )}
    </div>
  );
}

export function ProductDetailPage() {
  const { slug } = useParams<{ slug: string }>();
  const navigate = useNavigate();
  const { user, setCartCount, notify } = useApp();
  const [busyAction, setBusyAction] = useState<string | null>(null);
  const [reviewModalOpen, setReviewModalOpen] = useState(false);

  const { data, loading, reload } = useResource<{
    product: Product;
    available_gateways: PublicGateway[];
    reviews_summary?: CustomerReviewSummary;
    reviews?: CustomerReviewItem[];
  }>(slug ? `/products/${slug}` : null);
  const product = data?.product ?? null;
  const gateways = data?.available_gateways ?? [];
  const reviewSummary = data?.reviews_summary ?? null;
  const packageReviews = data?.reviews ?? [];
  useDocumentTitle(product ? `${product.name} · Marketplace` : 'Package');

  if (loading) return <PageLoader label="Loading package..." />;
  if (!product) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-16">
        <EmptyState
          title="Package not found"
          description="This package may be unpublished or moved."
          action={<ButtonLink to="/marketplace" variant="secondary">Back to Marketplace</ButtonLink>}
        />
      </div>
    );
  }

  const withAuth = (fn: () => Promise<void>) => {
    if (!user) {
      navigate('/login', { state: { from: `/marketplace/${product.slug}` } });
      return;
    }
    void fn();
  };

  const handleCart = (savedForLater: boolean) =>
    withAuth(async () => {
      setBusyAction(savedForLater ? 'save' : 'cart');
      try {
        const res = await api.post<{ message: string; cart_count: number }>('/cart', {
          product_id: product.id,
          saved_for_later: savedForLater,
        });
        setCartCount(res.cart_count);
        notify(res.message);
      } catch (err) {
        notify(err instanceof ApiError ? err.firstError() : 'Unable to update cart.', 'error');
      } finally {
        setBusyAction(null);
      }
    });

  const handleQuickOrder = (flow: 'free' | 'direct' | 'pay_later') =>
    withAuth(async () => {
      setBusyAction(flow);
      try {
        const res = await api.post<{ message: string; order: OrderRecord }>('/orders', { flow, product_ids: [product.id] });
        notify(res.message);
        navigate(`/checkout/${res.order.order_number}`);
      } catch (err) {
        notify(err instanceof ApiError ? err.firstError() : 'Could not create order.', 'error');
      } finally {
        setBusyAction(null);
      }
    });

  const safeComposerPackage =
    product.composer_package &&
    /^[a-z0-9](?:[_.-]?[a-z0-9]+)*\/[a-z0-9](?:[._-]?[a-z0-9]+)*$/.test(product.composer_package)
      ? product.composer_package
      : null;

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <Breadcrumbs
        className="mb-6"
        items={[
          { label: 'Portfolio', to: '/' },
          { label: 'Marketplace', to: '/marketplace' },
          { label: product.name },
        ]}
      />

      <div className="grid gap-8 lg:grid-cols-12">
        <div className="min-w-0 space-y-6 lg:col-span-8">
          <div className="df-card min-w-0 p-6 sm:p-8">
            <div className="mb-3 flex flex-wrap items-center gap-2">
              {product.category && <Badge tone="emerald">{product.category.name}</Badge>}
              <Badge>v{product.version}</Badge>
              <Badge>{product.license_label}</Badge>
            </div>
            <h1 className="break-words text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-3xl">{product.name}</h1>
            <p className="mt-2 text-base text-[var(--text-secondary)]">{product.tagline}</p>

            {safeComposerPackage && (
              <div className="mt-5 flex min-w-0 items-center justify-between gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-2.5 pl-3.5">
                <code className="min-w-0 flex-1 truncate font-mono text-xs text-[var(--text-primary)]">
                  composer require {safeComposerPackage}
                </code>
                <CopyButton text={`composer require ${safeComposerPackage}`} />
              </div>
            )}

            <div className="mt-6 flex flex-wrap gap-3">
              {product.demo_url && (
                <ButtonLink href={product.demo_url} external variant="secondary" size="sm">
                  Live Demo <ExternalLink className="h-3.5 w-3.5" />
                </ButtonLink>
              )}
              {product.docs_url && (
                <ButtonLink href={product.docs_url} external variant="secondary" size="sm">
                  Documentation <ExternalLink className="h-3.5 w-3.5" />
                </ButtonLink>
              )}
              {product.repo_url && (
                <ButtonLink href={product.repo_url} external variant="secondary" size="sm">
                  Source Repository <ExternalLink className="h-3.5 w-3.5" />
                </ButtonLink>
              )}
            </div>
          </div>

          <div className="df-card p-6 sm:p-8">
            <h2 className="mb-4 text-lg font-bold text-[var(--text-primary)]">Technical Overview</h2>
            <div className="df-prose" dangerouslySetInnerHTML={{ __html: product.description_html ?? '' }} />
          </div>

          {product.changelog && (
            <div className="df-card p-6 sm:p-8">
              <h2 className="mb-3 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
                Release Changelog
              </h2>
              <p className="whitespace-pre-line font-mono text-xs leading-relaxed text-[var(--text-secondary)]">
                {product.changelog}
              </p>
            </div>
          )}

          {(product.features.length > 0 || product.requirements.length > 0) && (
            <div className="grid gap-5 sm:grid-cols-2">
              {product.features.length > 0 && (
                <div className="df-card p-6">
                  <h3 className="mb-3 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">Included Capabilities</h3>
                  <ul className="space-y-2 text-sm text-[var(--text-secondary)]">
                    {product.features.map((feat, idx) => (
                      <li key={idx} className="flex items-start gap-2">
                        <Check className="mt-0.5 h-4 w-4 shrink-0 text-[var(--accent)]" />
                        <span>{feat}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              )}

              {product.requirements.length > 0 && (
                <div className="df-card p-6">
                  <h3 className="mb-3 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">Runtime Requirements</h3>
                  <ul className="space-y-2 font-mono text-xs text-[var(--text-secondary)]">
                    {product.requirements.map((req, idx) => (
                      <li key={idx} className="flex items-center gap-2">
                        <span className="h-1.5 w-1.5 rounded-full bg-[var(--accent)]" />
                        <span>{req}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              )}
            </div>
          )}

          {/* Verified Package Customer Reviews */}
          <div className="df-card space-y-5 p-6 sm:p-8">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
                  Verified Customer Reviews
                </h2>
                {reviewSummary && reviewSummary.total_reviews > 0 ? (
                  <div className="mt-1.5 flex items-center gap-2">
                    <StarRatingDisplay rating={reviewSummary.average_rating} size="sm" showNumeric />
                    <span className="font-mono text-xs text-[var(--text-muted)]">
                      ({reviewSummary.total_reviews} review{reviewSummary.total_reviews === 1 ? '' : 's'} · {reviewSummary.recommend_rate}% recommend)
                    </span>
                  </div>
                ) : (
                  <p className="mt-1 text-xs text-[var(--text-muted)]">
                    No package reviews yet — share how this kit performed in production.
                  </p>
                )}
              </div>
              <Button variant="secondary" size="sm" onClick={() => setReviewModalOpen(true)}>
                <MessageSquarePlus className="h-3.5 w-3.5" /> Review Package
              </Button>
            </div>

            {packageReviews.length > 0 && (
              <div className="grid gap-4">
                {packageReviews.map((rev) => (
                  <ReviewCard key={rev.public_id} review={rev} />
                ))}
              </div>
            )}
          </div>
        </div>

        <aside className="min-w-0 lg:col-span-4">
          <div className="df-card sticky top-24 space-y-5 p-6">
            <div className="flex items-baseline justify-between border-b border-[var(--border-hairline)] pb-4">
              <div>
                <p className="font-mono text-xs uppercase text-[var(--text-muted)]">{product.license_label}</p>
                <p className="mt-1 text-3xl font-bold tracking-tight text-[var(--text-primary)]">{product.formatted_price}</p>
              </div>
              <Badge tone={product.is_free ? 'emerald' : 'neutral'}>{product.currency}</Badge>
            </div>

            {product.owned ? (
              <div className="space-y-3 rounded-lg border border-emerald-500/30 bg-[var(--accent-soft)] p-4">
                <p className="flex items-center gap-2 text-sm font-semibold text-[var(--accent-ink)]">
                  <CheckCircle2 className="h-4 w-4" /> Active license in your account
                </p>
                <ButtonLink to="/dashboard/orders" variant="primary" className="w-full">
                  <Download className="h-4 w-4" /> View License &amp; Download
                </ButtonLink>
              </div>
            ) : product.is_free ? (
              <div className="space-y-2.5">
                <Button variant="primary" className="w-full" loading={busyAction === 'free'} onClick={() => handleQuickOrder('free')}>
                  Claim Free License ($0)
                </Button>
                <Button variant="secondary" className="w-full" loading={busyAction === 'cart'} onClick={() => handleCart(false)}>
                  <ShoppingCart className="h-4 w-4" /> Add to Cart
                </Button>
              </div>
            ) : (
              <div className="space-y-2.5">
                <Button variant="primary" className="w-full" loading={busyAction === 'direct'} onClick={() => handleQuickOrder('direct')}>
                  Buy Now & Generate Invoice
                </Button>
                <Button variant="secondary" className="w-full" loading={busyAction === 'cart'} onClick={() => handleCart(false)}>
                  <ShoppingCart className="h-4 w-4" /> Add to Cart
                </Button>
                <div className="grid grid-cols-2 gap-2">
                  <Button variant="secondary" size="sm" loading={busyAction === 'pay_later'} onClick={() => handleQuickOrder('pay_later')}>
                    <Clock className="h-3.5 w-3.5" /> Pay Later
                  </Button>
                  <Button variant="ghost" size="sm" loading={busyAction === 'save'} onClick={() => handleCart(true)}>
                    <Bookmark className="h-3.5 w-3.5" /> Save
                  </Button>
                </div>
              </div>
            )}

            <div className="space-y-2 border-t border-[var(--border-hairline)] pt-4 text-xs text-[var(--text-secondary)]">
              <div className="flex justify-between"><span className="text-[var(--text-muted)]">Author</span><span className="font-medium text-[var(--text-primary)]">{product.seller?.name ?? 'Shamim'}</span></div>
              <div className="flex justify-between"><span className="text-[var(--text-muted)]">Downloads</span><span className="font-mono">{product.downloads_count}</span></div>
              <div className="flex justify-between"><span className="text-[var(--text-muted)]">Private Artifact</span><span className="font-mono">{product.has_artifact ? product.artifact_name ?? 'Ready' : 'Packaged'}</span></div>
            </div>

            {!product.is_free && (
              gateways.length > 0 ? (
                <Alert tone="success">Verified gateways ready: {gateways.map((g) => g.display_name).join(', ')}</Alert>
              ) : (
                <Alert tone="warning">
                  Online payment gateways are disabled until configured by Admin. You can still generate an official Pay-Later invoice.
                </Alert>
              )
            )}
          </div>
        </aside>
      </div>

      <ReviewSubmitModal
        open={reviewModalOpen}
        onClose={() => setReviewModalOpen(false)}
        prefill={{
          productId: product.id,
          productName: product.name,
          serviceCategory: 'marketplace_package',
        }}
        onSubmitted={(_r, published) => {
          if (published) reload();
        }}
      />
    </div>
  );
}
