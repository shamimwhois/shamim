import { useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { CheckCircle2, CreditCard, Download, FileText, KeyRound, Package, Star, Trash2 } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  ButtonLink,
  ConfirmDialog,
  CopyButton,
  EmptyState,
  PageLoader,
  Pagination,
  SectionHeader,
  TableSkeleton,
  formatDate,
  statusTone,
} from '@/design-system';
import { ReviewSubmitModal, type ReviewModalPrefill } from '@/components/reviews/ReviewSubmitModal';
import { PaymentGatewayIcon } from '@/components/icon/Icons';
import type { CartResponse, OrderRecord, PaginationMeta, PublicGateway } from '@/types/api';

const CRYPTO_COIN_LABELS: Record<string, string> = {
  usdttrc20: 'USDT (TRC20)',
  usdterc20: 'USDT (ERC20)',
  usdtbsc: 'USDT (BEP20)',
  usdcsol: 'USDC (Solana)',
  usdcerc20: 'USDC (ERC20)',
  btc: 'Bitcoin (BTC)',
  eth: 'Ethereum (ETH)',
  sol: 'Solana (SOL)',
  ton: 'Toncoin (TON)',
  ltc: 'Litecoin (LTC)',
  bnbbsc: 'BNB (BSC)',
  trx: 'TRON (TRX)',
};

function isSafePaymentRedirect(url: string): boolean {
  try {
    const parsed = new URL(url, window.location.origin);
    if (parsed.protocol === 'https:') return true;
    if (parsed.origin === window.location.origin) return true;
    return parsed.protocol === 'http:' && parsed.hostname === 'sandbox.mynagad.com';
  } catch {
    return false;
  }
}

export function CartPage() {
  useDocumentTitle('Shopping Cart');
  const navigate = useNavigate();
  const { setCartCount, notify } = useApp();
  const { data: cart, loading, error, reload } = useResource<CartResponse>('/cart');
  const [busy, setBusy] = useState(false);
  const [clearOpen, setClearOpen] = useState(false);
  const [billingCompany, setBillingCompany] = useState('');
  const [billingAddress, setBillingAddress] = useState('');
  const [billingNotes, setBillingNotes] = useState('');

  useEffect(() => {
    if (cart) setCartCount(cart.summary.count);
  }, [cart, setCartCount]);

  const removeItem = async (productId: number) => {
    try {
      const res = await api.delete<{ message: string; cart_count: number }>(`/cart/${productId}`);
      setCartCount(res.cart_count);
      notify(res.message, 'info');
      reload();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not remove item.', 'error');
    }
  };

  const clearCart = async () => {
    setBusy(true);
    try {
      const res = await api.delete<{ message: string }>('/cart');
      setCartCount(0);
      setClearOpen(false);
      notify(res.message, 'info');
      reload();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not clear cart.', 'error');
    } finally {
      setBusy(false);
    }
  };

  const moveItem = async (productId: number, savedForLater: boolean) => {
    try {
      const res = await api.post<{ message: string; cart_count: number }>('/cart', {
        product_id: productId,
        saved_for_later: savedForLater,
      });
      setCartCount(res.cart_count);
      notify(res.message);
      reload();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not update cart.', 'error');
    }
  };

  const checkout = async (flow: 'cart' | 'pay_later') => {
    setBusy(true);
    try {
      const res = await api.post<{ message: string; order: OrderRecord }>('/orders', {
        flow,
        billing_company: billingCompany.trim() || null,
        billing_address: billingAddress.trim() || null,
        notes: billingNotes.trim() || null,
      });
      setCartCount(0);
      notify(res.message);
      navigate(`/checkout/${res.order.order_number}`);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Checkout failed.', 'error');
    } finally {
      setBusy(false);
    }
  };

  if (loading) return <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6"><TableSkeleton rows={4} /></div>;
  if (error || !cart) {
    return (
      <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6">
        <Alert tone="danger" title="Could not load cart">{error ?? 'Please try again.'}</Alert>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6">
      <SectionHeader
        as="h1"
        eyebrow="Commerce"
        title="Shopping Cart"
        description="Review selected packages, add optional B2B invoice billing details, or issue an official invoice."
        action={
          <div className="flex items-center gap-2">
            {cart.items.length > 0 && (
              <Button variant="ghost" size="sm" onClick={() => setClearOpen(true)}>
                <Trash2 className="h-3.5 w-3.5" /> Clear Cart
              </Button>
            )}
            <ButtonLink to="/marketplace" variant="secondary" size="sm">Continue Browsing</ButtonLink>
          </div>
        }
      />

      {cart.items.length === 0 ? (
        <EmptyState
          title="Your cart is empty"
          description="Explore Laravel packages and starter kits in the Marketplace."
          action={<ButtonLink to="/marketplace" variant="primary">Browse Marketplace</ButtonLink>}
        />
      ) : (
        <div className="grid gap-6 lg:grid-cols-12">
          <div className="space-y-3 lg:col-span-8">
            {cart.items.map((item) => (
              <div key={item.id} className="df-card flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                <div>
                  <Link to={`/marketplace/${item.product.slug}`} className="text-base font-bold text-[var(--text-primary)] hover:text-[var(--accent)]">
                    {item.product.name}
                  </Link>
                  <p className="mt-1 text-xs text-[var(--text-secondary)]">v{item.product.version} · {item.product.license_label}</p>
                </div>
                <div className="flex items-center gap-3">
                  <span className="font-mono text-sm font-bold text-[var(--text-primary)]">{item.product.formatted_price}</span>
                  <Button variant="ghost" size="sm" onClick={() => void moveItem(item.product_id, true)}>Save later</Button>
                  <Button variant="danger" size="sm" aria-label={`Remove ${item.product.name}`} onClick={() => void removeItem(item.product_id)}><Trash2 className="h-3.5 w-3.5" /></Button>
                </div>
              </div>
            ))}

            <div className="df-card space-y-3 p-5">
              <p className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                Optional B2B Invoice Details
              </p>
              <div className="grid gap-3 sm:grid-cols-2">
                <input
                  value={billingCompany}
                  onChange={(e) => setBillingCompany(e.target.value)}
                  placeholder="Company / Organization (optional)"
                  aria-label="Billing company"
                  className="df-input text-xs"
                />
                <input
                  value={billingAddress}
                  onChange={(e) => setBillingAddress(e.target.value)}
                  placeholder="Billing Address / Tax Ref (optional)"
                  aria-label="Billing address"
                  className="df-input text-xs"
                />
              </div>
              <input
                value={billingNotes}
                onChange={(e) => setBillingNotes(e.target.value)}
                placeholder="PO Number or Invoice Note (optional)"
                aria-label="Invoice note"
                className="df-input text-xs"
              />
            </div>
          </div>

          <div className="lg:col-span-4">
            <div className="df-card space-y-4 p-6">
              <h2 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">Order Summary</h2>
              <div className="space-y-2 text-sm">
                <div className="flex justify-between text-[var(--text-secondary)]"><span>Subtotal ({cart.summary.count})</span><span className="font-mono">{cart.summary.formatted_subtotal}</span></div>
                <div className="flex justify-between text-[var(--text-secondary)]"><span>Tax ({(cart.summary.tax_rate_bps / 100).toFixed(2)}%)</span><span className="font-mono">{cart.summary.formatted_tax}</span></div>
                <div className="flex justify-between border-t border-[var(--border-hairline)] pt-2.5 text-base font-bold text-[var(--text-primary)]"><span>Total</span><span className="font-mono">{cart.summary.formatted_total}</span></div>
              </div>
              <div className="space-y-2 pt-2">
                <Button variant="primary" className="w-full" loading={busy} onClick={() => void checkout('cart')}>Proceed to Checkout</Button>
                <Button variant="secondary" className="w-full" loading={busy} onClick={() => void checkout('pay_later')}>Create Pay-Later Invoice</Button>
              </div>
            </div>
          </div>
        </div>
      )}

      {cart.saved_items.length > 0 && (
        <div className="mt-10">
          <h2 className="mb-3 text-base font-bold text-[var(--text-primary)]">Saved for Later</h2>
          <div className="grid gap-3 sm:grid-cols-2">
            {cart.saved_items.map((item) => (
              <div key={item.id} className="df-card flex items-center justify-between gap-3 p-4">
                <div>
                  <p className="text-sm font-semibold text-[var(--text-primary)]">{item.product.name}</p>
                  <p className="font-mono text-xs text-[var(--text-muted)]">{item.product.formatted_price}</p>
                </div>
                <div className="flex gap-2">
                  <Button variant="secondary" size="sm" onClick={() => void moveItem(item.product_id, false)}>Move to Cart</Button>
                  <Button variant="ghost" size="sm" aria-label={`Remove ${item.product.name}`} onClick={() => void removeItem(item.product_id)}><Trash2 className="h-3.5 w-3.5" /></Button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      <ConfirmDialog
        open={clearOpen}
        title="Clear shopping cart?"
        description="Remove all active packages from your cart? Items in Saved for Later will not be affected."
        confirmLabel="Clear Cart"
        loading={busy}
        onConfirm={clearCart}
        onClose={() => !busy && setClearOpen(false)}
      />
    </div>
  );
}

export function CheckoutPage() {
  const { orderNumber } = useParams<{ orderNumber: string }>();
  useDocumentTitle(orderNumber ? `Order ${orderNumber}` : 'Checkout');
  const { notify } = useApp();

  const { data, setData, loading } = useResource<{ order: OrderRecord; available_gateways: PublicGateway[] }>(
    orderNumber ? `/orders/${orderNumber}` : null,
  );
  const order = data?.order ?? null;
  const gateways = data?.available_gateways ?? [];

  const [selectedDriver, setSelectedDriver] = useState('');
  const [manualRef, setManualRef] = useState('');
  const [manualSender, setManualSender] = useState('');
  const [billingPhone, setBillingPhone] = useState('');
  const [cryptoCurrency, setCryptoCurrency] = useState('');
  const [paying, setPaying] = useState(false);
  const [cancelOpen, setCancelOpen] = useState(false);

  useEffect(() => {
    const first = gateways[0];
    if (first && !selectedDriver) setSelectedDriver(first.driver);
  }, [gateways, selectedDriver]);

  if (loading) return <PageLoader label="Loading order & invoice..." />;
  if (!order) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-16">
        <EmptyState
          title="Order not found"
          description="You do not have access to this order or it does not exist."
          action={<ButtonLink to="/dashboard/orders" variant="secondary">My Orders</ButtonLink>}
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
      const res = await api.post<{ message: string; redirect_url: string | null; order: OrderRecord }>(
        `/orders/${order.order_number}/pay`,
        {
          gateway_driver: selectedDriver,
          manual_reference: manualRef || null,
          manual_sender: manualSender || null,
          billing_phone: billingPhone || null,
          crypto_currency: selectedDriver === 'crypto' ? cryptoCurrency || null : null,
        },
      );
      setData((prev) => (prev ? { ...prev, order: res.order } : prev));
      notify(res.message);
      if (res.redirect_url) {
        if (isSafePaymentRedirect(res.redirect_url)) {
          window.location.assign(res.redirect_url);
        } else {
          notify('Blocked unsafe payment redirect URL.', 'error');
        }
      }
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Payment initiation failed.', 'error');
    } finally {
      setPaying(false);
    }
  };

  const confirmCancel = async () => {
    try {
      const res = await api.post<{ message: string; order: OrderRecord }>(`/orders/${order.order_number}/cancel`, {});
      setData((prev) => (prev ? { ...prev, order: res.order } : prev));
      setCancelOpen(false);
      notify(res.message, 'info');
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not cancel order.', 'error');
    }
  };

  return (
    <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
          <p className="font-mono text-xs uppercase text-[var(--accent)]">Order &amp; Invoice</p>
          <h1 className="mt-1 font-mono text-2xl font-bold text-[var(--text-primary)]">{order.order_number}</h1>
          <p className="mt-1 text-xs text-[var(--text-muted)]">Invoice {order.invoice_number} · Issued {formatDate(order.created_at)}</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Badge tone={statusTone(order.status)}>{order.status_label}</Badge>
          <ButtonLink href={order.invoice_url} external variant="secondary" size="sm">
            <FileText className="h-3.5 w-3.5" /> Printable Invoice
          </ButtonLink>
          <ButtonLink href={order.invoice_download_url} variant="ghost" size="sm">
            <Download className="h-3.5 w-3.5" /> Download HTML
          </ButtonLink>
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
                    <p className="font-mono text-xs text-[var(--text-muted)]">v{item.product_version} · {item.license_type}</p>
                  </div>
                  <span className="font-mono text-sm font-semibold text-[var(--text-primary)]">{item.formatted_line_total}</span>
                </div>
              ))}
            </div>
            <div className="mt-4 space-y-1.5 border-t border-[var(--border-hairline)] pt-4 text-sm">
              <div className="flex justify-between text-[var(--text-secondary)]"><span>Subtotal</span><span className="font-mono">{order.formatted_subtotal}</span></div>
              <div className="flex justify-between text-[var(--text-secondary)]"><span>Tax</span><span className="font-mono">{order.formatted_tax}</span></div>
              <div className="flex justify-between text-base font-bold text-[var(--text-primary)]"><span>Total</span><span className="font-mono">{order.formatted_total}</span></div>
            </div>
          </div>

          {order.entitlements.length > 0 && (
            <div className="df-card p-6">
              <h2 className="mb-4 flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--accent-ink)]">
                <KeyRound className="h-4 w-4 text-[var(--accent)]" /> Issued Licenses &amp; Downloads
              </h2>
              <div className="space-y-3">
                {order.entitlements.map((ent) => (
                  <div key={ent.id} className="flex flex-col justify-between gap-3 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4 sm:flex-row sm:items-center">
                    <div className="min-w-0">
                      <p className="text-sm font-semibold text-[var(--text-primary)]">{ent.product_name}</p>
                      <code className="mt-1 block truncate font-mono text-xs text-[var(--accent-ink)]">{ent.license_key}</code>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                      <CopyButton text={ent.license_key} label="Key" />
                      {ent.status === 'active' ? (
                        <ButtonLink href={ent.download_url} size="sm" variant="primary">
                          <Download className="h-3.5 w-3.5" /> Download
                        </ButtonLink>
                      ) : (
                        <Badge tone="danger">{ent.status}</Badge>
                      )}
                    </div>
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
              <p className="text-sm text-[var(--text-secondary)]">Paid on {formatDate(order.paid_at)}. Your licenses are active in My Orders.</p>
              <ButtonLink to="/dashboard/orders" variant="secondary" className="w-full">Go to My Orders</ButtonLink>
            </div>
          ) : order.is_payable ? (
            <div className="df-card space-y-5 p-6">
              <div className="flex items-center gap-2">
                <CreditCard className="h-4 w-4 text-[var(--accent)]" />
                <h2 className="text-base font-bold text-[var(--text-primary)]">Complete Payment</h2>
              </div>

              {gateways.length === 0 ? (
                <Alert tone="warning" title="No live payment gateways are enabled yet">
                  Zero-simulation policy: mock checkouts are disabled. Your official invoice ({order.invoice_number}) is saved — pay once Admin configures Stripe, Binance Pay, Crypto, SSLCommerz, bKash, Nagad, or Manual transfer.
                </Alert>
              ) : (
                <form onSubmit={(e) => void handlePay(e)} className="space-y-4">
                  <div className="space-y-2">
                    {gateways.map((gw) => (
                      <label
                        key={gw.driver}
                        className={`flex cursor-pointer items-start gap-3 rounded-lg border p-3.5 transition-colors ${
                          selectedDriver === gw.driver ? 'border-[var(--accent)] bg-[var(--accent-soft)]' : 'border-[var(--border-hairline)] hover:border-[var(--border-strong)]'
                        }`}
                      >
                        <input type="radio" name="gateway_driver" value={gw.driver} checked={selectedDriver === gw.driver} onChange={() => setSelectedDriver(gw.driver)} className="mt-1 accent-[var(--accent)]" />
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center justify-between gap-2">
                            <span className="inline-flex items-center gap-1.5 text-sm font-semibold text-[var(--text-primary)]">
                              <PaymentGatewayIcon driver={gw.driver} className="h-4 w-4 text-[var(--accent)]" />
                              {gw.display_name}
                            </span>
                            <Badge tone={gw.mode === 'live' ? 'emerald' : 'amber'}>{gw.mode}</Badge>
                          </div>
                          {gw.description && <p className="mt-0.5 text-xs text-[var(--text-secondary)]">{gw.description}</p>}
                        </div>
                      </label>
                    ))}
                  </div>

                  {activeGateway?.driver === 'binance' && (
                    <div className="rounded-lg border border-[var(--accent-border)] bg-[var(--accent-soft)] p-3.5 text-xs text-[var(--accent-ink)]">
                      <p className="font-semibold">Instant Binance Pay Settlement (0% Pay Fee)</p>
                      <p className="mt-1 opacity-90">
                        Supported wallet assets:{' '}
                        <span className="font-mono font-semibold">
                          {activeGateway.supported_assets || 'USDT, USDC, BNB, BTC, ETH'}
                        </span>
                      </p>
                    </div>
                  )}

                  {activeGateway?.driver === 'crypto' && (
                    <div className="space-y-2.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4">
                      <div className="flex items-center justify-between gap-2">
                        <span className="text-xs font-semibold text-[var(--text-primary)]">
                          Preferred Coin / Network (Optional)
                        </span>
                        <span className="font-mono text-[10px] text-[var(--text-muted)]">Multi-Chain On-Chain</span>
                      </div>
                      <div className="flex flex-wrap gap-1.5">
                        <button
                          type="button"
                          onClick={() => setCryptoCurrency('')}
                          aria-pressed={cryptoCurrency === ''}
                          className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-[11px] font-medium transition-colors ${
                            cryptoCurrency === ''
                              ? 'border-[var(--accent)] bg-[var(--accent)] text-[var(--accent-fg)]'
                              : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
                          }`}
                        >
                          Choose on Invoice
                        </button>
                        {(activeGateway.accepted_coins?.length
                          ? activeGateway.accepted_coins
                          : ['usdttrc20', 'usdterc20', 'btc', 'eth', 'sol']
                        ).map((coin) => (
                          <button
                            key={coin}
                            type="button"
                            onClick={() => setCryptoCurrency(coin)}
                            aria-pressed={cryptoCurrency === coin}
                            className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-[11px] font-medium transition-colors ${
                              cryptoCurrency === coin
                                ? 'border-[var(--accent)] bg-[var(--accent)] text-[var(--accent-fg)]'
                                : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
                            }`}
                          >
                            {CRYPTO_COIN_LABELS[coin] ?? coin.toUpperCase()}
                          </button>
                        ))}
                      </div>
                    </div>
                  )}

                  {activeGateway?.driver === 'sslcommerz' && (
                    <div className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4">
                      <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Customer Phone (Required by SSLCommerz) *</label>
                      <input required type="tel" value={billingPhone} onChange={(e) => setBillingPhone(e.target.value)} placeholder="+88017XXXXXXXX" className="df-input font-mono text-xs" />
                    </div>
                  )}

                  {activeGateway?.requires_manual_reference && (
                    <div className="space-y-3 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4">
                      {activeGateway.instructions && <p className="text-xs whitespace-pre-line text-[var(--text-secondary)]">{activeGateway.instructions}</p>}
                      {activeGateway.account_details && <p className="font-mono text-xs text-[var(--text-primary)]">{activeGateway.account_details}</p>}
                      <input required value={manualRef} onChange={(e) => setManualRef(e.target.value)} placeholder="Transaction Reference / TrxID *" className="df-input" />
                      <input required value={manualSender} onChange={(e) => setManualSender(e.target.value)} placeholder="Sender Account / Phone *" className="df-input" />
                    </div>
                  )}

                  <Button type="submit" variant="primary" className="w-full" loading={paying}>
                    Pay {order.formatted_total} via {activeGateway?.display_name ?? 'Gateway'}
                  </Button>
                </form>
              )}

              <div className="border-t border-[var(--border-hairline)] pt-4">
                <Button variant="ghost" size="sm" className="w-full" onClick={() => setCancelOpen(true)}>Cancel Unpaid Order</Button>
              </div>
            </div>
          ) : (
            <div className="df-card p-6 text-sm text-[var(--text-secondary)]">
              This order is currently <strong className="text-[var(--text-primary)]">{order.status_label}</strong>.
            </div>
          )}
        </div>
      </div>

      <ConfirmDialog
        open={cancelOpen}
        title="Cancel Unpaid Order?"
        description={`Cancel order ${order.order_number}? You can create a fresh order anytime from the Marketplace.`}
        confirmLabel="Cancel Order"
        onConfirm={confirmCancel}
        onClose={() => setCancelOpen(false)}
      />
    </div>
  );
}

export function BuyerOrdersPage() {
  useDocumentTitle('My Orders & Licenses');
  const [page, setPage] = useState(1);
  const [reviewPrefill, setReviewPrefill] = useState<ReviewModalPrefill | null>(null);
  const { data, loading, error } = useResource<{ data: OrderRecord[]; meta: PaginationMeta }>(
    `/orders${page > 1 ? `?page=${page}` : ''}`,
  );
  const orders = data?.data ?? [];
  const meta = data?.meta ?? null;

  if (loading) return <TableSkeleton rows={4} />;
  if (error) return <Alert tone="danger" title="Could not load orders">{error}</Alert>;

  return (
    <div>
      <SectionHeader
        as="h1"
        eyebrow="Buyer Portal"
        title="My Orders & Licenses"
        description="Download purchased artifacts, copy license keys, view invoices, or settle pay-later orders."
        action={
          <ButtonLink to="/marketplace" variant="secondary" size="sm">
            <Package className="h-3.5 w-3.5" /> Marketplace
          </ButtonLink>
        }
      />

      {orders.length === 0 ? (
        <EmptyState
          title="No orders yet"
          description="Packages you claim or purchase will appear here with instant license keys and invoices."
          action={<ButtonLink to="/marketplace" variant="primary">Browse Packages</ButtonLink>}
        />
      ) : (
        <>
          <div className="space-y-4">
            {orders.map((order) => (
              <div key={order.id} className="df-card p-5">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-hairline)] pb-3.5">
                  <div>
                    <div className="flex items-center gap-2.5">
                      <Link to={`/checkout/${order.order_number}`} className="font-mono text-sm font-bold text-[var(--text-primary)] hover:text-[var(--accent)]">
                        {order.order_number}
                      </Link>
                      <Badge tone={statusTone(order.status)}>{order.status_label}</Badge>
                    </div>
                    <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                      {order.invoice_number} · {formatDate(order.created_at)} · {order.formatted_total}
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <ButtonLink href={order.invoice_url} external variant="secondary" size="sm">Invoice</ButtonLink>
                    <ButtonLink href={order.invoice_download_url} variant="ghost" size="sm" ariaLabel={`Download invoice ${order.invoice_number}`}>
                      <Download className="h-3.5 w-3.5" />
                    </ButtonLink>
                    {order.is_payable && (
                      <ButtonLink to={`/checkout/${order.order_number}`} variant="primary" size="sm">Pay Now</ButtonLink>
                    )}
                    {order.is_paid && (
                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() =>
                          setReviewPrefill({
                            orderNumber: order.order_number,
                            productId: order.items[0]?.product_id ?? undefined,
                            productName: order.items[0]?.product_name ?? undefined,
                            serviceCategory: 'marketplace_package',
                          })
                        }
                      >
                        <Star className="h-3.5 w-3.5 text-amber-400" /> Leave Verified Review
                      </Button>
                    )}
                  </div>
                </div>

                {order.entitlements.length > 0 ? (
                  <div className="mt-4 space-y-2">
                    {order.entitlements.map((ent) => (
                      <div key={ent.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-[var(--bg-subtle)] px-3.5 py-2.5">
                        <div>
                          <p className="text-sm font-medium text-[var(--text-primary)]">{ent.product_name}</p>
                          <code className="font-mono text-xs text-[var(--text-muted)]">{ent.license_key}</code>
                        </div>
                        <div className="flex items-center gap-2">
                          <CopyButton text={ent.license_key} label="Key" />
                          {ent.status === 'active' ? (
                            <ButtonLink href={ent.download_url} variant="secondary" size="sm">
                              <Download className="h-3.5 w-3.5" /> Download
                            </ButtonLink>
                          ) : (
                            <Badge tone="danger">{ent.status}</Badge>
                          )}
                        </div>
                      </div>
                    ))}
                  </div>
                ) : order.items.length > 0 ? (
                  <div className="mt-3 flex flex-wrap gap-2">
                    {order.items.map((item) => (
                      <Badge key={item.id}>
                        {item.product_name} (v{item.product_version}) · {item.formatted_line_total}
                      </Badge>
                    ))}
                  </div>
                ) : null}
              </div>
            ))}
          </div>

          <Pagination meta={meta} onPageChange={setPage} />
        </>
      )}

      <ReviewSubmitModal
        open={reviewPrefill !== null}
        onClose={() => setReviewPrefill(null)}
        prefill={reviewPrefill ?? undefined}
      />
    </div>
  );
}
