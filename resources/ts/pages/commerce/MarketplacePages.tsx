import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import {
  AlertTriangle,
  ArrowLeft,
  ArrowRight,
  Bookmark,
  Check,
  CheckCircle2,
  Clock,
  CreditCard,
  Download,
  ExternalLink,
  FileText,
  KeyRound,
  Package,
  Search,
  ShieldCheck,
  ShoppingCart,
  Trash2,
} from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { useApp } from '@/context/AppContext';
import { Badge, Button, EmptyState, formatDate, PageLoader, SectionHeader, statusTone } from '@/components/ui/Primitives';
import type { CartResponse, OrderRecord, PaginationMeta, Product, ProductCategory, PublicGateway } from '@/types/api';

interface MarketplaceIndexResponse {
  data: Product[];
  meta: PaginationMeta;
  categories: ProductCategory[];
}

export function MarketplacePage() {
  const [searchParams, setSearchParams] = useSearchParams();
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<ProductCategory[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [loading, setLoading] = useState(true);
  const [qInput, setQInput] = useState(searchParams.get('q') ?? '');

  const q = searchParams.get('q') ?? '';
  const category = searchParams.get('category') ?? '';
  const pricing = searchParams.get('pricing') ?? '';
  const sort = searchParams.get('sort') ?? 'featured';
  const page = Number(searchParams.get('page') ?? '1');

  useEffect(() => {
    setLoading(true);
    const params = new URLSearchParams();
    if (q) params.set('q', q);
    if (category) params.set('category', category);
    if (pricing) params.set('pricing', pricing);
    if (sort) params.set('sort', sort);
    if (page > 1) params.set('page', String(page));

    api
      .get<MarketplaceIndexResponse>(`/products?${params.toString()}`)
      .then((res) => {
        setProducts(res.data);
        setCategories(res.categories);
        setMeta(res.meta);
      })
      .finally(() => setLoading(false));
  }, [q, category, pricing, sort, page]);

  const updateParam = (key: string, value: string) => {
    const next = new URLSearchParams(searchParams);
    if (value) next.set(key, value);
    else next.delete(key);
    next.delete('page');
    setSearchParams(next);
  };

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <SectionHeader
        eyebrow="Engineering Packages"
        title="Marketplace"
        description="Production Laravel packages, API starter kits, and commerce modules built for real PHP 8.5 deployments — with verified licenses and private artifact downloads."
      />

      <div className="df-card mb-8 p-4">
        <div className="grid gap-3 md:grid-cols-12">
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

          <div className="md:col-span-3">
            <select
              value={category}
              onChange={(e) => updateParam('category', e.target.value)}
              aria-label="Filter by category"
              className="df-input"
            >
              <option value="">All categories</option>
              {categories.map((cat) => (
                <option key={cat.id} value={cat.slug}>
                  {cat.name}
                </option>
              ))}
            </select>
          </div>

          <div className="md:col-span-2">
            <select
              value={pricing}
              onChange={(e) => updateParam('pricing', e.target.value)}
              aria-label="Filter by pricing"
              className="df-input"
            >
              <option value="">All pricing</option>
              <option value="free">Free ($0)</option>
              <option value="paid">Commercial</option>
            </select>
          </div>

          <div className="md:col-span-2">
            <select
              value={sort}
              onChange={(e) => updateParam('sort', e.target.value)}
              aria-label="Sort packages"
              className="df-input"
            >
              <option value="featured">Featured</option>
              <option value="newest">Newest</option>
              <option value="popular">Popular</option>
              <option value="price_asc">Price: Low</option>
              <option value="price_desc">Price: High</option>
            </select>
          </div>
        </div>
      </div>

      {loading ? (
        <PageLoader label="Loading catalog..." />
      ) : products.length === 0 ? (
        <EmptyState
          title="No matching packages"
          description="Try clearing a filter or searching with another term."
          action={
            <Button
              variant="secondary"
              onClick={() => {
                setQInput('');
                setSearchParams({});
              }}
            >
              Reset filters
            </Button>
          }
        />
      ) : (
        <>
          <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            {products.map((product) => (
              <Link
                key={product.id}
                to={`/marketplace/${product.slug}`}
                className="df-card df-card-hover flex flex-col p-6"
              >
                <div className="mb-3 flex items-center justify-between gap-2">
                  <Badge tone={product.is_free ? 'emerald' : 'neutral'}>
                    {product.category?.name ?? 'Package'}
                  </Badge>
                  <span className="font-mono text-sm font-bold text-[var(--text-primary)]">
                    {product.formatted_price}
                  </span>
                </div>

                <h3 className="text-lg font-bold tracking-tight text-[var(--text-primary)]">{product.name}</h3>
                <p className="mt-1.5 flex-1 text-sm leading-relaxed text-[var(--text-secondary)]">
                  {product.tagline}
                </p>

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
            ))}
          </div>

          {meta && meta.last_page > 1 && (
            <div className="mt-8 flex items-center justify-center gap-3">
              <Button
                variant="secondary"
                size="sm"
                disabled={meta.current_page <= 1}
                onClick={() => updateParam('page', String(meta.current_page - 1))}
              >
                Previous
              </Button>
              <span className="font-mono text-xs text-[var(--text-muted)]">
                Page {meta.current_page} / {meta.last_page}
              </span>
              <Button
                variant="secondary"
                size="sm"
                disabled={meta.current_page >= meta.last_page}
                onClick={() => updateParam('page', String(meta.current_page + 1))}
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

export function ProductDetailPage() {
  const { slug } = useParams<{ slug: string }>();
  const navigate = useNavigate();
  const { user, setCartCount, notify } = useApp();
  const [product, setProduct] = useState<Product | null>(null);
  const [gateways, setGateways] = useState<PublicGateway[]>([]);
  const [loading, setLoading] = useState(true);
  const [busyAction, setBusyAction] = useState<string | null>(null);

  useEffect(() => {
    if (!slug) return;
    setLoading(true);
    api
      .get<{ product: Product; available_gateways: PublicGateway[] }>(`/products/${slug}`)
      .then((res) => {
        setProduct(res.product);
        setGateways(res.available_gateways);
      })
      .catch(() => setProduct(null))
      .finally(() => setLoading(false));
  }, [slug]);

  if (loading) return <PageLoader label="Loading package..." />;
  if (!product) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-16">
        <EmptyState
          title="Package not found"
          description="This package may be unpublished or moved."
          action={<Link to="/marketplace"><Button variant="secondary">Back to Marketplace</Button></Link>}
        />
      </div>
    );
  }

  const requireAuthOr = (action: () => Promise<void>) => {
    if (!user) {
      navigate('/login', { state: { from: `/marketplace/${product.slug}` } });
      return;
    }
    void action();
  };

  const handleCart = (savedForLater: boolean) =>
    requireAuthOr(async () => {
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
    requireAuthOr(async () => {
      setBusyAction(flow);
      try {
        const res = await api.post<{ message: string; order: OrderRecord }>('/orders', {
          flow,
          product_ids: [product.id],
        });
        notify(res.message);
        navigate(`/checkout/${res.order.order_number}`);
      } catch (err) {
        notify(err instanceof ApiError ? err.firstError() : 'Could not create order.', 'error');
      } finally {
        setBusyAction(null);
      }
    });

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6">
      <Link
        to="/marketplace"
        className="mb-6 inline-flex items-center gap-1.5 text-sm font-medium text-[var(--text-secondary)] hover:text-[var(--text-primary)]"
      >
        <ArrowLeft className="h-4 w-4" /> Back to Marketplace
      </Link>

      <div className="grid gap-8 lg:grid-cols-12">
        <div className="space-y-6 lg:col-span-8">
          <div className="df-card p-6 sm:p-8">
            <div className="mb-3 flex flex-wrap items-center gap-2">
              {product.category && <Badge tone="emerald">{product.category.name}</Badge>}
              <Badge>v{product.version}</Badge>
              <Badge>{product.license_label}</Badge>
            </div>
            <h1 className="text-3xl font-bold tracking-tight text-[var(--text-primary)]">{product.name}</h1>
            <p className="mt-2 text-base text-[var(--text-secondary)]">{product.tagline}</p>

            {product.composer_package && (
              <div className="mt-5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3 font-mono text-xs text-[var(--text-primary)]">
                composer require {product.composer_package}
              </div>
            )}

            <div className="mt-6 flex flex-wrap gap-3">
              {product.demo_url && (
                <a href={product.demo_url} target="_blank" rel="noopener noreferrer">
                  <Button variant="secondary" size="sm">
                    Live Demo <ExternalLink className="h-3.5 w-3.5" />
                  </Button>
                </a>
              )}
              {product.docs_url && (
                <a href={product.docs_url} target="_blank" rel="noopener noreferrer">
                  <Button variant="secondary" size="sm">
                    Documentation <ExternalLink className="h-3.5 w-3.5" />
                  </Button>
                </a>
              )}
              {product.repo_url && (
                <a href={product.repo_url} target="_blank" rel="noopener noreferrer">
                  <Button variant="secondary" size="sm">
                    Source Repository <ExternalLink className="h-3.5 w-3.5" />
                  </Button>
                </a>
              )}
            </div>
          </div>

          <div className="df-card p-6 sm:p-8">
            <h2 className="mb-4 text-lg font-bold text-[var(--text-primary)]">Technical Overview</h2>
            <div className="df-prose" dangerouslySetInnerHTML={{ __html: product.description_html }} />
          </div>

          {(product.features.length > 0 || product.requirements.length > 0) && (
            <div className="grid gap-5 sm:grid-cols-2">
              {product.features.length > 0 && (
                <div className="df-card p-6">
                  <h3 className="mb-3 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
                    Included Capabilities
                  </h3>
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
                  <h3 className="mb-3 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
                    Runtime Requirements
                  </h3>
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
        </div>

        <aside className="lg:col-span-4">
          <div className="df-card sticky top-24 space-y-5 p-6">
            <div className="flex items-baseline justify-between border-b border-[var(--border-hairline)] pb-4">
              <div>
                <p className="font-mono text-xs uppercase text-[var(--text-muted)]">{product.license_label}</p>
                <p className="mt-1 text-3xl font-bold tracking-tight text-[var(--text-primary)]">
                  {product.formatted_price}
                </p>
              </div>
              <Badge tone={product.is_free ? 'emerald' : 'neutral'}>{product.currency}</Badge>
            </div>

            {product.owned ? (
              <div className="space-y-3 rounded-lg border border-emerald-500/30 bg-[var(--accent-soft)] p-4">
                <p className="flex items-center gap-2 text-sm font-semibold text-[var(--accent-ink)]">
                  <CheckCircle2 className="h-4 w-4" /> Active license in your account
                </p>
                <Link to="/dashboard/orders" className="block">
                  <Button variant="primary" className="w-full">
                    <Download className="h-4 w-4" /> View License & Download
                  </Button>
                </Link>
              </div>
            ) : product.is_free ? (
              <div className="space-y-2.5">
                <Button
                  variant="primary"
                  className="w-full"
                  loading={busyAction === 'free'}
                  onClick={() => handleQuickOrder('free')}
                >
                  Claim Free License ($0)
                </Button>
                <Button
                  variant="secondary"
                  className="w-full"
                  loading={busyAction === 'cart'}
                  onClick={() => handleCart(false)}
                >
                  <ShoppingCart className="h-4 w-4" /> Add to Cart
                </Button>
              </div>
            ) : (
              <div className="space-y-2.5">
                <Button
                  variant="primary"
                  className="w-full"
                  loading={busyAction === 'direct'}
                  onClick={() => handleQuickOrder('direct')}
                >
                  Buy Now & Generate Invoice
                </Button>
                <Button
                  variant="secondary"
                  className="w-full"
                  loading={busyAction === 'cart'}
                  onClick={() => handleCart(false)}
                >
                  <ShoppingCart className="h-4 w-4" /> Add to Cart
                </Button>
                <div className="grid grid-cols-2 gap-2">
                  <Button
                    variant="secondary"
                    size="sm"
                    loading={busyAction === 'pay_later'}
                    onClick={() => handleQuickOrder('pay_later')}
                  >
                    <Clock className="h-3.5 w-3.5" /> Pay Later
                  </Button>
                  <Button
                    variant="ghost"
                    size="sm"
                    loading={busyAction === 'save'}
                    onClick={() => handleCart(true)}
                  >
                    <Bookmark className="h-3.5 w-3.5" /> Save
                  </Button>
                </div>
              </div>
            )}

            <div className="space-y-2 border-t border-[var(--border-hairline)] pt-4 text-xs text-[var(--text-secondary)]">
              <div className="flex items-center justify-between">
                <span className="text-[var(--text-muted)]">Author</span>
                <span className="font-medium text-[var(--text-primary)]">{product.seller?.name ?? 'Shamim'}</span>
              </div>
              <div className="flex items-center justify-between">
                <span className="text-[var(--text-muted)]">Downloads</span>
                <span className="font-mono">{product.downloads_count}</span>
              </div>
              <div className="flex items-center justify-between">
                <span className="text-[var(--text-muted)]">Private Artifact</span>
                <span className="font-mono">{product.has_artifact ? product.artifact_name ?? 'Ready' : 'Packaged'}</span>
              </div>
            </div>

            {!product.is_free && (
              <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-3 text-xs text-[var(--text-secondary)]">
                {gateways.length > 0 ? (
                  <p className="flex items-center gap-1.5">
                    <ShieldCheck className="h-4 w-4 shrink-0 text-[var(--accent)]" />
                    <span>
                      Verified gateways ready: {gateways.map((g) => g.display_name).join(', ')}
                    </span>
                  </p>
                ) : (
                  <p className="flex items-start gap-2">
                    <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-[var(--amber-ink)]" />
                    <span>
                      Online payment gateways are disabled until configured by Admin. You can still generate an official Pay-Later invoice.
                    </span>
                  </p>
                )}
              </div>
            )}
          </div>
        </aside>
      </div>
    </div>
  );
}

export function CartPage() {
  const navigate = useNavigate();
  const { setCartCount, notify } = useApp();
  const [cart, setCart] = useState<CartResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);

  const loadCart = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<CartResponse>('/cart');
      setCart(res);
      setCartCount(res.summary.count);
    } finally {
      setLoading(false);
    }
  }, [setCartCount]);

  useEffect(() => {
    void loadCart();
  }, [loadCart]);

  const removeItem = async (productId: number) => {
    const res = await api.delete<{ message: string; cart_count: number }>(`/cart/${productId}`);
    setCartCount(res.cart_count);
    notify(res.message, 'info');
    await loadCart();
  };

  const moveItem = async (productId: number, savedForLater: boolean) => {
    const res = await api.post<{ message: string; cart_count: number }>('/cart', {
      product_id: productId,
      saved_for_later: savedForLater,
    });
    setCartCount(res.cart_count);
    notify(res.message);
    await loadCart();
  };

  const checkout = async (flow: 'cart' | 'pay_later') => {
    setBusy(true);
    try {
      const res = await api.post<{ message: string; order: OrderRecord }>('/orders', { flow });
      setCartCount(0);
      notify(res.message);
      navigate(`/checkout/${res.order.order_number}`);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Checkout failed.', 'error');
    } finally {
      setBusy(false);
    }
  };

  if (loading || !cart) return <PageLoader label="Loading cart..." />;

  return (
    <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6">
      <SectionHeader
        eyebrow="Commerce"
        title="Shopping Cart"
        description="Review selected packages, move items to Saved for Later, or issue an invoice."
        action={
          <Link to="/marketplace">
            <Button variant="secondary" size="sm">Continue Browsing</Button>
          </Link>
        }
      />

      {cart.items.length === 0 ? (
        <EmptyState
          title="Your cart is empty"
          description="Explore Laravel packages and starter kits in the Marketplace."
          action={<Link to="/marketplace"><Button variant="primary">Browse Marketplace</Button></Link>}
        />
      ) : (
        <div className="grid gap-6 lg:grid-cols-12">
          <div className="space-y-3 lg:col-span-8">
            {cart.items.map((item) => (
              <div key={item.id} className="df-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div>
                  <Link
                    to={`/marketplace/${item.product.slug}`}
                    className="text-base font-bold text-[var(--text-primary)] hover:text-[var(--accent)]"
                  >
                    {item.product.name}
                  </Link>
                  <p className="mt-1 text-xs text-[var(--text-secondary)]">
                    v{item.product.version} · {item.product.license_label}
                  </p>
                </div>
                <div className="flex items-center gap-3">
                  <span className="font-mono text-sm font-bold text-[var(--text-primary)]">
                    {item.product.formatted_price}
                  </span>
                  <Button variant="ghost" size="sm" onClick={() => void moveItem(item.product_id, true)}>
                    Save later
                  </Button>
                  <Button variant="danger" size="sm" onClick={() => void removeItem(item.product_id)}>
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </div>
            ))}
          </div>

          <div className="lg:col-span-4">
            <div className="df-card space-y-4 p-6">
              <h3 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">Order Summary</h3>
              <div className="space-y-2 text-sm">
                <div className="flex justify-between text-[var(--text-secondary)]">
                  <span>Subtotal ({cart.summary.count})</span>
                  <span className="font-mono">{cart.summary.formatted_subtotal}</span>
                </div>
                <div className="flex justify-between text-[var(--text-secondary)]">
                  <span>Tax ({(cart.summary.tax_rate_bps / 100).toFixed(2)}%)</span>
                  <span className="font-mono">{cart.summary.formatted_tax}</span>
                </div>
                <div className="flex justify-between border-t border-[var(--border-hairline)] pt-2.5 text-base font-bold text-[var(--text-primary)]">
                  <span>Total</span>
                  <span className="font-mono">{cart.summary.formatted_total}</span>
                </div>
              </div>

              <div className="space-y-2 pt-2">
                <Button
                  variant="primary"
                  className="w-full"
                  loading={busy}
                  onClick={() => void checkout('cart')}
                >
                  Proceed to Checkout
                </Button>
                <Button
                  variant="secondary"
                  className="w-full"
                  loading={busy}
                  onClick={() => void checkout('pay_later')}
                >
                  Create Pay-Later Invoice
                </Button>
              </div>
            </div>
          </div>
        </div>
      )}

      {cart.saved_items.length > 0 && (
        <div className="mt-10">
          <h3 className="mb-3 text-base font-bold text-[var(--text-primary)]">Saved for Later</h3>
          <div className="grid gap-3 sm:grid-cols-2">
            {cart.saved_items.map((item) => (
              <div key={item.id} className="df-card flex items-center justify-between gap-3 p-4">
                <div>
                  <p className="text-sm font-semibold text-[var(--text-primary)]">{item.product.name}</p>
                  <p className="font-mono text-xs text-[var(--text-muted)]">{item.product.formatted_price}</p>
                </div>
                <div className="flex gap-2">
                  <Button variant="secondary" size="sm" onClick={() => void moveItem(item.product_id, false)}>
                    Move to Cart
                  </Button>
                  <Button variant="ghost" size="sm" onClick={() => void removeItem(item.product_id)}>
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  );
}

export function CheckoutPage() {
  const { orderNumber } = useParams<{ orderNumber: string }>();
  const { notify } = useApp();
  const [order, setOrder] = useState<OrderRecord | null>(null);
  const [gateways, setGateways] = useState<PublicGateway[]>([]);
  const [selectedDriver, setSelectedDriver] = useState<string>('');
  const [manualRef, setManualRef] = useState('');
  const [manualSender, setManualSender] = useState('');
  const [billingPhone, setBillingPhone] = useState('');
  const [loading, setLoading] = useState(true);
  const [paying, setPaying] = useState(false);

  const loadOrder = useCallback(async () => {
    if (!orderNumber) return;
    setLoading(true);
    try {
      const res = await api.get<{ order: OrderRecord; available_gateways: PublicGateway[] }>(`/orders/${orderNumber}`);
      setOrder(res.order);
      setGateways(res.available_gateways);
      const firstGateway = res.available_gateways[0];
      if (firstGateway) {
        setSelectedDriver((prev) => prev || firstGateway.driver);
      }
    } finally {
      setLoading(false);
    }
  }, [orderNumber]);

  useEffect(() => {
    void loadOrder();
  }, [loadOrder]);

  if (loading) return <PageLoader label="Loading order & invoice..." />;
  if (!order) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-16">
        <EmptyState
          title="Order not found"
          description="You do not have access to this order or it does not exist."
          action={<Link to="/dashboard/orders"><Button variant="secondary">My Orders</Button></Link>}
        />
      </div>
    );
  }

  const activeGateway = gateways.find((g) => g.driver === selectedDriver) ?? null;

  const handlePay = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!selectedDriver) return;
    setPaying(true);
    try {
      const res = await api.post<{
        message: string;
        redirect_url: string | null;
        awaiting_manual_review: boolean;
        order: OrderRecord;
      }>(`/orders/${order.order_number}/pay`, {
        gateway_driver: selectedDriver,
        manual_reference: manualRef || null,
        manual_sender: manualSender || null,
        billing_phone: billingPhone || null,
      });
      setOrder(res.order);
      notify(res.message);
      if (res.redirect_url) {
        window.location.assign(res.redirect_url);
      }
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Payment initiation failed.', 'error');
    } finally {
      setPaying(false);
    }
  };

  const handleCancel = async () => {
    try {
      const res = await api.post<{ message: string; order: OrderRecord }>(`/orders/${order.order_number}/cancel`, {});
      setOrder(res.order);
      notify(res.message, 'info');
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not cancel order.', 'error');
    }
  };

  return (
    <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
          <p className="font-mono text-xs uppercase text-[var(--accent)]">Order & Invoice</p>
          <h1 className="mt-1 font-mono text-2xl font-bold text-[var(--text-primary)]">{order.order_number}</h1>
          <p className="mt-1 text-xs text-[var(--text-muted)]">
            Invoice {order.invoice_number} · Issued {formatDate(order.created_at)}
          </p>
        </div>
        <div className="flex items-center gap-2">
          <Badge tone={statusTone(order.status)}>{order.status_label}</Badge>
          <a href={order.invoice_url} target="_blank" rel="noopener noreferrer">
            <Button variant="secondary" size="sm">
              <FileText className="h-3.5 w-3.5" /> Printable Invoice
            </Button>
          </a>
        </div>
      </div>

      <div className="grid gap-6 lg:grid-cols-12">
        <div className="space-y-6 lg:col-span-7">
          <div className="df-card p-6">
            <h2 className="mb-4 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">Line Items</h2>
            <div className="divide-y divide-[var(--border-hairline)]">
              {order.items.map((item) => (
                <div key={item.id} className="flex items-center justify-between py-3">
                  <div>
                    <p className="text-sm font-semibold text-[var(--text-primary)]">{item.product_name}</p>
                    <p className="font-mono text-xs text-[var(--text-muted)]">
                      v{item.product_version} · {item.license_type}
                    </p>
                  </div>
                  <span className="font-mono text-sm font-semibold text-[var(--text-primary)]">
                    {item.formatted_line_total}
                  </span>
                </div>
              ))}
            </div>
            <div className="mt-4 space-y-1.5 border-t border-[var(--border-hairline)] pt-4 text-sm">
              <div className="flex justify-between text-[var(--text-secondary)]">
                <span>Subtotal</span>
                <span className="font-mono">{order.formatted_subtotal}</span>
              </div>
              <div className="flex justify-between text-[var(--text-secondary)]">
                <span>Tax</span>
                <span className="font-mono">{order.formatted_tax}</span>
              </div>
              <div className="flex justify-between text-base font-bold text-[var(--text-primary)]">
                <span>Total</span>
                <span className="font-mono">{order.formatted_total}</span>
              </div>
            </div>
          </div>

          {order.entitlements.length > 0 && (
            <div className="df-card p-6">
              <h2 className="mb-4 flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--accent-ink)]">
                <KeyRound className="h-4 w-4 text-[var(--accent)]" /> Issued Licenses & Downloads
              </h2>
              <div className="space-y-3">
                {order.entitlements.map((ent) => (
                  <div
                    key={ent.id}
                    className="flex flex-col justify-between gap-3 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4 sm:flex-row sm:items-center"
                  >
                    <div>
                      <p className="text-sm font-semibold text-[var(--text-primary)]">{ent.product_name}</p>
                      <code className="mt-1 block font-mono text-xs text-[var(--accent-ink)]">{ent.license_key}</code>
                    </div>
                    {ent.status === 'active' ? (
                      <a href={ent.download_url}>
                        <Button size="sm" variant="primary">
                          <Download className="h-3.5 w-3.5" /> Download Package
                        </Button>
                      </a>
                    ) : (
                      <Badge tone="danger">{ent.status}</Badge>
                    )}
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>

        <div className="lg:col-span-5">
          {order.is_paid ? (
            <div className="df-card space-y-3 p-6">
              <div className="flex items-center gap-2 text-[var(--accent)]">
                <CheckCircle2 className="h-5 w-5" />
                <h2 className="text-base font-bold text-[var(--text-primary)]">Payment Settled</h2>
              </div>
              <p className="text-sm text-[var(--text-secondary)]">
                Paid on {formatDate(order.paid_at)}. Your licenses are active in your Orders dashboard.
              </p>
              <Link to="/dashboard/orders" className="block pt-2">
                <Button variant="secondary" className="w-full">Go to My Orders</Button>
              </Link>
            </div>
          ) : order.is_payable ? (
            <div className="df-card space-y-5 p-6">
              <div className="flex items-center gap-2">
                <CreditCard className="h-4 w-4 text-[var(--accent)]" />
                <h2 className="text-base font-bold text-[var(--text-primary)]">Complete Payment</h2>
              </div>

              {gateways.length === 0 ? (
                <div className="space-y-3 rounded-lg border border-amber-500/30 bg-[var(--amber-soft)] p-4 text-sm text-[var(--amber-ink)]">
                  <p className="font-semibold">No live payment gateways are enabled yet.</p>
                  <p className="text-xs leading-relaxed">
                    Zero-simulation policy: mock checkouts are disabled. Your official invoice ({order.invoice_number}) is
                    saved — pay as soon as the platform administrator configures Stripe, SSLCommerz, bKash, Nagad, or Manual
                    Bank/MFS transfer.
                  </p>
                </div>
              ) : (
                <form onSubmit={(e) => void handlePay(e)} className="space-y-4">
                  <div className="space-y-2">
                    {gateways.map((gw) => (
                      <label
                        key={gw.driver}
                        className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition-colors ${
                          selectedDriver === gw.driver
                            ? 'border-[var(--accent)] bg-[var(--accent-soft)]'
                            : 'border-[var(--border-hairline)] hover:border-[var(--border-strong)]'
                        }`}
                      >
                        <input
                          type="radio"
                          name="gateway_driver"
                          value={gw.driver}
                          checked={selectedDriver === gw.driver}
                          onChange={() => setSelectedDriver(gw.driver)}
                          className="mt-1 accent-[var(--accent)]"
                        />
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center justify-between gap-2">
                            <span className="text-sm font-semibold text-[var(--text-primary)]">{gw.display_name}</span>
                            <Badge tone={gw.mode === 'live' ? 'emerald' : 'amber'}>{gw.mode}</Badge>
                          </div>
                          {gw.description && <p className="mt-0.5 text-xs text-[var(--text-secondary)]">{gw.description}</p>}
                        </div>
                      </label>
                    ))}
                  </div>

                  {activeGateway?.driver === 'sslcommerz' && (
                    <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4">
                      <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                        Customer Phone Number (Required by SSLCommerz) *
                      </label>
                      <input
                        required
                        type="tel"
                        value={billingPhone}
                        onChange={(e) => setBillingPhone(e.target.value)}
                        placeholder="+88017XXXXXXXX"
                        className="df-input font-mono text-xs"
                      />
                    </div>
                  )}

                  {activeGateway?.requires_manual_reference && (
                    <div className="space-y-3 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4">
                      {activeGateway.instructions && (
                        <p className="text-xs leading-relaxed whitespace-pre-line text-[var(--text-secondary)]">
                          {activeGateway.instructions}
                        </p>
                      )}
                      {activeGateway.account_details && (
                        <p className="font-mono text-xs text-[var(--text-primary)]">{activeGateway.account_details}</p>
                      )}
                      <div>
                        <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                          Transaction Reference / TrxID *
                        </label>
                        <input
                          required
                          value={manualRef}
                          onChange={(e) => setManualRef(e.target.value)}
                          placeholder="e.g. TRX9A8B7C6D"
                          className="df-input"
                        />
                      </div>
                      <div>
                        <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                          Sender Account / Phone *
                        </label>
                        <input
                          required
                          value={manualSender}
                          onChange={(e) => setManualSender(e.target.value)}
                          placeholder="e.g. +88017..."
                          className="df-input"
                        />
                      </div>
                    </div>
                  )}

                  <Button type="submit" variant="primary" className="w-full" loading={paying}>
                    Pay {order.formatted_total} via {activeGateway?.display_name ?? 'Gateway'}
                  </Button>
                </form>
              )}

              <div className="border-t border-[var(--border-hairline)] pt-4">
                <Button variant="ghost" size="sm" className="w-full" onClick={() => void handleCancel()}>
                  Cancel Unpaid Order
                </Button>
              </div>
            </div>
          ) : (
            <div className="df-card p-6 text-sm text-[var(--text-secondary)]">
              This order is currently <strong className="text-[var(--text-primary)]">{order.status_label}</strong>.
            </div>
          )}
        </div>
      </div>
    </div>
  );
}

export function BuyerOrdersPage() {
  const [orders, setOrders] = useState<OrderRecord[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get<{ data: OrderRecord[] }>('/orders')
      .then((res) => setOrders(res.data))
      .finally(() => setLoading(false));
  }, []);

  if (loading) return <PageLoader label="Loading your orders..." />;

  return (
    <div>
      <SectionHeader
        eyebrow="Buyer Portal"
        title="My Orders & Licenses"
        description="Download purchased artifacts, copy license keys, view invoices, or settle pay-later orders."
        action={<Link to="/marketplace"><Button variant="secondary" size="sm"><Package className="h-3.5 w-3.5" /> Marketplace</Button></Link>}
      />

      {orders.length === 0 ? (
        <EmptyState
          title="No orders yet"
          description="Packages you claim or purchase will appear here with instant license keys and invoices."
          action={<Link to="/marketplace"><Button variant="primary">Browse Packages</Button></Link>}
        />
      ) : (
        <div className="space-y-4">
          {orders.map((order) => (
            <div key={order.id} className="df-card p-5">
              <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-hairline)] pb-3.5">
                <div>
                  <div className="flex items-center gap-2.5">
                    <Link
                      to={`/checkout/${order.order_number}`}
                      className="font-mono text-sm font-bold text-[var(--text-primary)] hover:text-[var(--accent)]"
                    >
                      {order.order_number}
                    </Link>
                    <Badge tone={statusTone(order.status)}>{order.status_label}</Badge>
                  </div>
                  <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                    {order.invoice_number} · {formatDate(order.created_at)} · {order.formatted_total}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  <a href={order.invoice_url} target="_blank" rel="noopener noreferrer">
                    <Button variant="secondary" size="sm">Invoice</Button>
                  </a>
                  {order.is_payable && (
                    <Link to={`/checkout/${order.order_number}`}>
                      <Button variant="primary" size="sm">Pay Now</Button>
                    </Link>
                  )}
                </div>
              </div>

              {order.entitlements.length > 0 && (
                <div className="mt-4 space-y-2">
                  {order.entitlements.map((ent) => (
                    <div
                      key={ent.id}
                      className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[var(--bg-subtle)] px-3.5 py-2.5"
                    >
                      <div>
                        <p className="text-sm font-medium text-[var(--text-primary)]">{ent.product_name}</p>
                        <code className="font-mono text-xs text-[var(--text-muted)]">{ent.license_key}</code>
                      </div>
                      {ent.status === 'active' ? (
                        <a href={ent.download_url}>
                          <Button variant="secondary" size="sm">
                            <Download className="h-3.5 w-3.5" /> Download
                          </Button>
                        </a>
                      ) : (
                        <Badge tone="danger">{ent.status}</Badge>
                      )}
                    </div>
                  ))}
                </div>
              )}
            </div>
          ))}
        </div>
      )}
    </div>
  );
}
