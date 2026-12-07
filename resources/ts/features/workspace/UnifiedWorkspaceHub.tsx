import { Link } from 'react-router-dom';
import {
  AlertTriangle,
  ArrowRight,
  BarChart3,
  Bot,
  CheckCircle2,
  Clock,
  CreditCard,
  FilePlus2,
  FileText,
  History,
  Inbox,
  KeyRound,
  Layers,
  LayoutDashboard,
  Loader2,
  MessageSquare,
  Package,
  PackagePlus,
  Palette,
  Receipt,
  RefreshCcw,
  ShieldCheck,
  ShoppingBag,
  TrendingUp,
  Users,
  Wallet,
  XCircle,
} from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  ButtonLink,
  StatCard,
  StatGridSkeleton,
  TableSkeleton,
  formatDate,
  statusTone,
} from '@/design-system';
import { SplineAreaChart } from '@/components/workspace/AdminCharts';
import type { WorkspaceOverviewPayload } from '@/types/api';

export function UnifiedWorkspaceHub() {
  useDocumentTitle('Workspace Hub');
  const { user, hasPermission, hasAnyPermission } = useApp();
  const { data, loading, error, reload } = useResource<WorkspaceOverviewPayload>('/workspace/overview');

  if (loading) {
    return (
      <div className="space-y-6">
        <StatGridSkeleton count={4} />
        <TableSkeleton rows={4} />
      </div>
    );
  }

  if (error || !data) {
    return (
      <Alert tone="danger" title="Could not load workspace overview">
        <p>{error ?? 'An unexpected error occurred while loading workspace telemetry.'}</p>
        <Button size="sm" variant="secondary" className="mt-3" onClick={reload}>
          <RefreshCcw className="h-3.5 w-3.5" /> Retry
        </Button>
      </Alert>
    );
  }

  const { personal, commerce, platform } = data;
  const attentionItems: Array<{ label: string; to: string; tone: 'amber' | 'emerald' }> = [];

  if (personal.metrics.pending_comments > 0 && hasPermission('comment:moderate')) {
    attentionItems.push({
      label: `${personal.metrics.pending_comments} pending comment(s)`,
      to: '/dashboard/comments',
      tone: 'amber',
    });
  }
  if (commerce && commerce.metrics.pending_review_products > 0 && hasPermission('product:review')) {
    attentionItems.push({
      label: `${commerce.metrics.pending_review_products} package(s) awaiting review`,
      to: '/seller/products?scope=review',
      tone: 'amber',
    });
  }
  if (platform && platform.metrics.pending_manual_verifications > 0 && hasPermission('order:manage')) {
    attentionItems.push({
      label: `${platform.metrics.pending_manual_verifications} manual transfer(s) pending`,
      to: '/admin/orders?status=processing',
      tone: 'amber',
    });
  }
  if (platform && (platform.metrics.active_handoffs ?? 0) > 0 && hasPermission('settings:manage')) {
    attentionItems.push({
      label: `${platform.metrics.active_handoffs} active AI/Telegram handoff(s)`,
      to: '/admin/automation',
      tone: 'amber',
    });
  }
  if (platform && platform.metrics.unread_inquiries > 0 && hasPermission('inquiry:manage')) {
    attentionItems.push({
      label: `${platform.metrics.unread_inquiries} unread inquiry`,
      to: '/admin/inquiries',
      tone: 'emerald',
    });
  }

  const quickNavLinks: Array<{ to: string; label: string; icon: React.ComponentType<{ className?: string }> }> = [];
  if (hasPermission('settings:manage')) {
    quickNavLinks.push({ to: '/admin/portfolio', label: 'Portfolio CMS', icon: Layers });
    quickNavLinks.push({ to: '/admin/automation', label: 'AI Brain & Telegram', icon: Bot });
    quickNavLinks.push({ to: '/admin/settings', label: 'Website Builder', icon: Palette });
  }
  if (hasAnyPermission('user:manage', 'role:manage')) {
    quickNavLinks.push({ to: '/admin/users?tab=rules', label: 'Permission Rules', icon: ShieldCheck });
  }
  if (hasPermission('sale:view-any')) {
    quickNavLinks.push({ to: '/admin/reports', label: 'Revenue Reports', icon: BarChart3 });
  }

  return (
    <div className="min-w-0 space-y-7">
      {/* Flagship Responsive Workspace Command Banner */}
      <section className="df-card overflow-hidden p-5 sm:p-6">
        <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-4">
          <div className="flex min-w-0 flex-1 basis-[min(100%,24rem)] items-start gap-3.5">
            <span className="hidden h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent)] sm:flex">
              <LayoutDashboard className="h-5 w-5" />
            </span>
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center gap-2">
                <Badge tone={user?.role === 'admin' ? 'emerald' : 'neutral'}>
                  {user?.role_label ?? 'Member'} Control Center
                </Badge>
                {platform && (
                  <span className="rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2 py-0.5 font-mono text-[11px] tabular-nums text-[var(--text-muted)]">
                    PHP {platform.metrics.php_version} / Laravel {platform.metrics.laravel_version}
                  </span>
                )}
              </div>
              <h1 className="mt-2 text-balance break-words text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-3xl">
                Welcome back, {user?.name ?? 'Engineer'}
              </h1>
              <p className="mt-1.5 max-w-2xl text-sm leading-relaxed text-[var(--text-secondary)]">
                Role-scoped workspace for publishing, package operations, dynamic portfolio CMS, self-learning AI
                automation, and platform governance.
              </p>
            </div>
          </div>

          {/* Primary Creation CTAs — wrap naturally without crushing headline */}
          <div className="flex min-w-0 flex-wrap items-center gap-2">
            {hasPermission('post:create') && (
              <ButtonLink to="/dashboard/posts/new" variant="primary" size="sm" className="min-h-9">
                <FilePlus2 className="h-4 w-4" /> Write Article
              </ButtonLink>
            )}
            {hasPermission('product:create') && (
              <ButtonLink to="/seller/products/new" variant="secondary" size="sm" className="min-h-9">
                <PackagePlus className="h-4 w-4" /> New Package
              </ButtonLink>
            )}
          </div>
        </div>

        {/* Dedicated Secondary Workspace Shortcuts Dock */}
        {quickNavLinks.length > 0 && (
          <div className="mt-5 flex flex-wrap items-center gap-2 border-t border-[var(--border-hairline)] pt-4">
            {quickNavLinks.map((item) => {
              const Icon = item.icon;
              return (
                <Link
                  key={item.to}
                  to={item.to}
                  className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/75 px-3 py-1.5 text-xs font-medium text-[var(--text-secondary)] transition-colors hover:border-[var(--border-strong)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)]"
                >
                  <Icon className="h-3.5 w-3.5 shrink-0 text-[var(--accent)]" />
                  <span>{item.label}</span>
                </Link>
              );
            })}
          </div>
        )}
      </section>

      {/* Action Queue Strip */}
      {attentionItems.length > 0 && (
        <div className="df-card flex flex-col gap-3 border-amber-500/30 bg-[var(--amber-soft)]/50 px-4 py-3.5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-5">
          <div className="flex items-center gap-2 text-xs font-semibold text-[var(--text-primary)]">
            <AlertTriangle className="h-4 w-4 shrink-0 text-[var(--amber-ink)]" />
            <span>Action Queue</span>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {attentionItems.map((item) => (
              <Link
                key={item.to}
                to={item.to}
                className="focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)] rounded-md"
              >
                <Badge tone={item.tone} className="cursor-pointer transition-opacity hover:opacity-85">
                  {item.label}
                  <ArrowRight className="h-3 w-3" />
                </Badge>
              </Link>
            ))}
          </div>
        </div>
      )}

      {/* Platform Governance & Revenue */}
      {platform && (
        <section className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-sm font-semibold tracking-tight text-[var(--text-primary)]">
              Platform Governance &amp; Revenue
            </h2>
            <Link
              to="/admin/reports"
              className="inline-flex items-center gap-1.5 text-xs font-medium text-[var(--accent)] hover:underline"
            >
              <BarChart3 className="h-3.5 w-3.5" /> 12-Month Reports
            </Link>
          </div>

          {/* Security & Operations Posture Alerts */}
          {platform.analytics && platform.analytics.posture_alerts.length > 0 && (
            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
              {platform.analytics.posture_alerts.map((alert) => (
                <div
                  key={alert.code}
                  className={`df-card flex min-w-0 flex-wrap items-center justify-between gap-3 px-4 py-3.5 text-xs ${
                    alert.severity === 'warning'
                      ? 'border-amber-500/35 bg-[var(--amber-soft)]/50'
                      : 'border-[var(--accent-border)] bg-[var(--accent-soft)]/35'
                  }`}
                >
                  <div className="min-w-0 flex-1">
                    <p className="font-semibold text-[var(--text-primary)]">{alert.title}</p>
                    <p className="mt-0.5 leading-snug text-[var(--text-secondary)]">{alert.detail}</p>
                  </div>
                  <Link
                    to={alert.action_to}
                    className="inline-flex shrink-0 items-center gap-1 font-medium text-[var(--accent)] hover:underline"
                  >
                    {alert.action_label} <ArrowRight className="h-3 w-3" />
                  </Link>
                </div>
              ))}
            </div>
          )}

          {/* 4 Clickable Order Status Pipeline Tiles */}
          {platform.analytics && (
            <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
              {[
                {
                  label: 'Waiting Action',
                  count: platform.analytics.order_pipeline.pending,
                  to: '/admin/orders?status=pending',
                  icon: Clock,
                  tone: 'text-[var(--amber-ink)]',
                },
                {
                  label: 'In Process',
                  count: platform.analytics.order_pipeline.processing,
                  to: '/admin/orders?status=processing',
                  icon: Loader2,
                  tone: 'text-[var(--accent)]',
                },
                {
                  label: 'Paid / Settled',
                  count: platform.analytics.order_pipeline.paid,
                  to: '/admin/orders?status=paid',
                  icon: CheckCircle2,
                  tone: 'text-[var(--accent)]',
                },
                {
                  label: 'Cancelled / Refunded',
                  count: platform.analytics.order_pipeline.cancelled_or_refunded,
                  to: '/admin/orders?status=cancelled',
                  icon: XCircle,
                  tone: 'text-[var(--danger-ink)]',
                },
              ].map((tile) => {
                const Icon = tile.icon;
                return (
                  <Link
                    key={tile.label}
                    to={tile.to}
                    className="df-card df-card-hover flex min-w-0 items-center justify-between gap-2.5 overflow-hidden p-3.5 sm:p-4"
                  >
                    <div className="min-w-0">
                      <p className="text-xs font-medium leading-snug text-[var(--text-muted)]">{tile.label}</p>
                      <p className="mt-1 font-mono text-2xl font-bold tabular-nums text-[var(--text-primary)]">
                        {tile.count}
                      </p>
                    </div>
                    <span
                      className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] ${tile.tone}`}
                    >
                      <Icon className="h-4 w-4" />
                    </span>
                  </Link>
                );
              })}
            </div>
          )}

          {/* Primary KPI Row */}
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
              label="Paid Revenue"
              value={platform.metrics.formatted_revenue}
              hint={`${platform.metrics.paid_orders} of ${platform.metrics.total_orders} orders paid`}
              icon={<Wallet className="h-3.5 w-3.5 text-[var(--accent)]" />}
              tone="emerald"
            />
            <StatCard
              label="Platform Accounts"
              value={platform.metrics.total_users}
              hint={`${platform.metrics.users_by_role.admin ?? 0} admin, ${platform.metrics.users_by_role.seller ?? 0} seller, ${platform.metrics.users_by_role.user ?? 0} user`}
              icon={<Users className="h-3.5 w-3.5" />}
            />
            <StatCard
              label="Live Gateways"
              value={`${platform.metrics.enabled_gateways} / ${platform.metrics.total_gateways ?? 5}`}
              hint={`${platform.metrics.pending_manual_verifications} manual transfer(s) pending`}
              icon={<CreditCard className="h-3.5 w-3.5" />}
              tone={platform.metrics.enabled_gateways > 0 ? 'emerald' : 'amber'}
            />
            <StatCard
              label="Hiring & Concierge"
              value={platform.metrics.unread_inquiries}
              hint={`${platform.metrics.active_handoffs ?? 0} live handoff(s), ${platform.metrics.cv_downloads} CV downloads`}
              icon={<Inbox className="h-3.5 w-3.5" />}
              tone={platform.metrics.unread_inquiries > 0 ? 'amber' : 'neutral'}
            />
          </div>

          {/* 30-Day Interactive Animated Spline Charts */}
          {platform.analytics && (
            <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
              <SplineAreaChart
                title="Revenue — Last 30 Days"
                subtitle="Settled invoice volume by day"
                points={platform.analytics.daily_30d.map((d) => ({
                  label: d.label,
                  value: d.revenue_cents,
                  formattedValue: `$${(d.revenue_cents / 100).toFixed(2)}`,
                  secondaryLabel: `${d.paid_orders} paid`,
                }))}
              />
              <SplineAreaChart
                title="Orders — Last 30 Days"
                subtitle="Total checkout orders created per day"
                points={platform.analytics.daily_30d.map((d) => ({
                  label: d.label,
                  value: d.orders,
                  formattedValue: `${d.orders} order(s)`,
                  secondaryLabel: `${d.paid_orders} paid`,
                }))}
              />
            </div>
          )}

          {/* Multi-Currency Financial Summary + This Month Executive Breakdown */}
          {platform.analytics && (
            <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
              <div className="df-card min-w-0 overflow-hidden xl:col-span-7">
                <div className="border-b border-[var(--border-hairline)] px-5 py-3.5">
                  <h3 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
                    <CreditCard className="h-4 w-4 text-[var(--accent)]" /> Multi-Currency Financial Summary
                  </h3>
                </div>
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[380px] text-left text-xs">
                    <thead>
                      <tr className="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[11px] font-medium text-[var(--text-muted)]">
                        <th className="px-4 py-2.5">Currency</th>
                        <th className="px-4 py-2.5 text-right">Orders</th>
                        <th className="px-4 py-2.5 text-right">Settled Paid</th>
                        <th className="px-4 py-2.5 text-right">Pending / Due</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-[var(--border-hairline)]">
                      {platform.analytics.financial_by_currency.map((row) => (
                        <tr key={row.currency} className="hover:bg-[var(--bg-subtle)]/40">
                          <td className="px-4 py-3 font-mono font-bold text-[var(--text-primary)]">{row.currency}</td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums text-[var(--text-secondary)]">
                            {row.order_count}
                          </td>
                          <td className="px-4 py-3 text-right font-mono font-semibold tabular-nums text-[var(--accent-ink)]">
                            {row.formatted_paid}
                          </td>
                          <td className="px-4 py-3 text-right font-mono tabular-nums text-[var(--amber-ink)]">
                            {row.formatted_pending}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>

              <div className="df-card flex min-w-0 flex-col justify-between p-5 xl:col-span-5">
                <h3 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
                  <TrendingUp className="h-4 w-4 text-[var(--accent)]" /> This Month Snapshot
                </h3>
                <dl className="mt-4 divide-y divide-[var(--border-hairline)] text-xs">
                  {[
                    { label: 'Settled Revenue', value: platform.analytics.this_month.formatted_revenue, accent: true },
                    { label: 'Paid Invoices', value: String(platform.analytics.this_month.paid_orders) },
                    { label: 'New Accounts', value: String(platform.analytics.this_month.new_users) },
                    { label: 'Client Inquiries & Briefs', value: String(platform.analytics.this_month.inquiries) },
                    { label: 'Published Articles', value: String(platform.analytics.this_month.published_posts) },
                  ].map((item) => (
                    <div key={item.label} className="flex items-center justify-between gap-3 py-2.5">
                      <dt className="text-[var(--text-secondary)]">{item.label}</dt>
                      <dd
                        className={`font-mono font-bold tabular-nums ${item.accent ? 'text-[var(--accent)]' : 'text-[var(--text-primary)]'}`}
                      >
                        {item.value}
                      </dd>
                    </div>
                  ))}
                </dl>
              </div>
            </div>
          )}
        </section>
      )}

      {/* Marketplace Catalog & Seller Operations */}
      {commerce && (
        <section className="space-y-3.5">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-sm font-semibold tracking-tight text-[var(--text-primary)]">
              {commerce.scope === 'platform' ? 'Marketplace Catalog & Seller Operations' : 'Seller Storefront'}
            </h2>
            <Link
              to="/seller/products"
              className="inline-flex items-center gap-1 text-xs font-medium text-[var(--accent)] hover:underline"
            >
              Manage Packages <ArrowRight className="h-3.5 w-3.5" />
            </Link>
          </div>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard
              label="Packages"
              value={commerce.metrics.total_products}
              hint={`${commerce.metrics.published_products} published, ${commerce.metrics.pending_review_products} in review`}
              icon={<Package className="h-3.5 w-3.5" />}
            />
            <StatCard
              label="Completed Sales"
              value={commerce.metrics.total_sales}
              hint="Verified paid orders"
              icon={<Receipt className="h-3.5 w-3.5" />}
            />
            <StatCard
              label="Gross Volume"
              value={commerce.metrics.formatted_gross}
              hint={`Commission: ${commerce.metrics.formatted_commission}`}
              icon={<TrendingUp className="h-3.5 w-3.5" />}
            />
            <StatCard
              label="Net Payout"
              value={commerce.metrics.formatted_net}
              tone="emerald"
              hint="After platform fee"
              icon={<Wallet className="h-3.5 w-3.5 text-[var(--accent)]" />}
            />
          </div>
        </section>
      )}

      {/* Editorial & Account Activity */}
      <section className="space-y-3.5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-sm font-semibold tracking-tight text-[var(--text-primary)]">
            Editorial &amp; Account Activity
          </h2>
          <Link
            to="/dashboard/orders"
            className="inline-flex items-center gap-1 text-xs font-medium text-[var(--accent)] hover:underline"
          >
            My Orders &amp; Licenses <ArrowRight className="h-3.5 w-3.5" />
          </Link>
        </div>
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <StatCard
            label="Published Articles"
            value={personal.metrics.published_posts}
            hint={`${personal.metrics.draft_posts} drafts`}
            icon={<FileText className="h-3.5 w-3.5" />}
          />
          <StatCard
            label="Total Reads"
            value={personal.metrics.total_views.toLocaleString()}
            hint={`${personal.metrics.total_comments} comments`}
            icon={<TrendingUp className="h-3.5 w-3.5" />}
          />
          <StatCard
            label="My Orders"
            value={personal.metrics.buyer_orders}
            hint="Invoices & checkout history"
            icon={<ShoppingBag className="h-3.5 w-3.5" />}
          />
          <StatCard
            label="Active Licenses"
            value={personal.metrics.active_licenses}
            tone="emerald"
            hint="Entitled downloads"
            icon={<KeyRound className="h-3.5 w-3.5 text-[var(--accent)]" />}
          />
        </div>
      </section>

      {/* Recent Content & Packages */}
      <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
        <div className="df-card min-w-0 overflow-hidden p-5 sm:p-6">
          <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h3 className="text-base font-bold text-[var(--text-primary)]">Recent Articles</h3>
            <Link
              to="/dashboard/posts"
              className="inline-flex items-center gap-1 text-xs font-medium text-[var(--accent)] hover:underline"
            >
              All articles <ArrowRight className="h-3 w-3" />
            </Link>
          </div>
          {personal.recent_posts.length === 0 ? (
            <p className="text-sm text-[var(--text-muted)]">No articles drafted yet.</p>
          ) : (
            <div className="divide-y divide-[var(--border-hairline)]">
              {personal.recent_posts.map((post) => (
                <div key={post.id} className="flex min-w-0 items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                  <div className="min-w-0 flex-1">
                    <Link
                      to={`/dashboard/posts/${post.id}/edit`}
                      className="block truncate text-sm font-semibold text-[var(--text-primary)] hover:text-[var(--accent)]"
                    >
                      {post.title}
                    </Link>
                    <p className="mt-0.5 font-mono text-[11px] tabular-nums text-[var(--text-muted)]">
                      {post.view_count} views — {formatDate(post.updated_at)}
                    </p>
                  </div>
                  <Badge tone={statusTone(post.status)} className="shrink-0">
                    {post.status_label}
                  </Badge>
                </div>
              ))}
            </div>
          )}
        </div>

        {commerce ? (
          <div className="df-card min-w-0 overflow-hidden p-5 sm:p-6">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
              <h3 className="text-base font-bold text-[var(--text-primary)]">Recent Packages</h3>
              <Link
                to="/seller/products"
                className="inline-flex items-center gap-1 text-xs font-medium text-[var(--accent)] hover:underline"
              >
                All packages <ArrowRight className="h-3 w-3" />
              </Link>
            </div>
            {commerce.recent_products.length === 0 ? (
              <p className="text-sm text-[var(--text-muted)]">No packages listed yet.</p>
            ) : (
              <div className="divide-y divide-[var(--border-hairline)]">
                {commerce.recent_products.map((pkg) => (
                  <div key={pkg.id} className="flex min-w-0 items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                    <div className="min-w-0 flex-1">
                      <Link
                        to={`/seller/products/${pkg.id}/edit`}
                        className="block truncate text-sm font-semibold text-[var(--text-primary)] hover:text-[var(--accent)]"
                      >
                        {pkg.name}
                      </Link>
                      <p className="mt-0.5 font-mono text-[11px] tabular-nums text-[var(--text-muted)]">
                        v{pkg.version} / {pkg.formatted_price} / {pkg.downloads_count} downloads
                      </p>
                    </div>
                    <Badge tone={statusTone(pkg.status)} className="shrink-0">
                      {pkg.status_label}
                    </Badge>
                  </div>
                ))}
              </div>
            )}
          </div>
        ) : (
          <div className="df-card min-w-0 overflow-hidden p-5 sm:p-6">
            <h3 className="text-base font-bold text-[var(--text-primary)]">Quick Shortcuts</h3>
            <div className="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
              <Link
                to="/marketplace"
                className="flex min-h-10 items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] transition-colors hover:border-[var(--accent)]"
              >
                <Package className="h-4 w-4 shrink-0 text-[var(--accent)]" /> Explore Marketplace
              </Link>
              <Link
                to="/dashboard/orders"
                className="flex min-h-10 items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] transition-colors hover:border-[var(--accent)]"
              >
                <ShoppingBag className="h-4 w-4 shrink-0 text-[var(--accent)]" /> Licenses &amp; Invoices
              </Link>
              {hasPermission('payment:configure') && (
                <Link
                  to="/admin/payments"
                  className="flex min-h-10 items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] transition-colors hover:border-[var(--accent)]"
                >
                  <CreditCard className="h-4 w-4 shrink-0 text-[var(--accent)]" /> Payment Gateways
                </Link>
              )}
              {hasPermission('sale:view-any') && (
                <Link
                  to="/admin/orders"
                  className="flex min-h-10 items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] transition-colors hover:border-[var(--accent)]"
                >
                  <Receipt className="h-4 w-4 shrink-0 text-[var(--accent)]" /> Orders &amp; Refunds
                </Link>
              )}
              {hasPermission('inquiry:manage') && (
                <Link
                  to="/admin/inquiries"
                  className="flex min-h-10 items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] transition-colors hover:border-[var(--accent)]"
                >
                  <Inbox className="h-4 w-4 shrink-0 text-[var(--accent)]" /> Hire Inquiries
                </Link>
              )}
            </div>
          </div>
        )}
      </div>

      {/* Pending Comments Moderation & Recent Governance Audit Trail */}
      {(personal.pending_comments.length > 0 || (platform?.recent_audit && platform.recent_audit.length > 0)) && (
        <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
          {personal.pending_comments.length > 0 && hasPermission('comment:moderate') && (
            <div className="df-card min-w-0 overflow-hidden p-5 sm:p-6">
              <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h3 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
                  <MessageSquare className="h-4 w-4 text-[var(--accent)]" /> Pending Comments
                </h3>
                <Link
                  to="/dashboard/comments"
                  className="inline-flex items-center gap-1 text-xs font-medium text-[var(--accent)] hover:underline"
                >
                  Moderate queue <ArrowRight className="h-3 w-3" />
                </Link>
              </div>
              <div className="divide-y divide-[var(--border-hairline)]">
                {personal.pending_comments.map((c) => (
                  <div key={c.id} className="py-2.5 first:pt-0 last:pb-0">
                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                      <span className="font-semibold text-[var(--text-primary)]">{c.author_name}</span>
                      <span className="font-mono text-[11px] text-[var(--text-muted)]">{formatDate(c.created_at)}</span>
                    </div>
                    <p className="mt-1 line-clamp-2 text-xs leading-relaxed text-[var(--text-secondary)]">{c.body}</p>
                  </div>
                ))}
              </div>
            </div>
          )}

          {platform?.recent_audit && platform.recent_audit.length > 0 && (
            <div className="df-card min-w-0 overflow-hidden p-5 sm:p-6">
              <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h3 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
                  <History className="h-4 w-4 text-[var(--accent)]" /> Recent Governance Audit
                </h3>
                <Link
                  to="/admin/users?tab=audit"
                  className="inline-flex items-center gap-1 text-xs font-medium text-[var(--accent)] hover:underline"
                >
                  Full audit log <ArrowRight className="h-3 w-3" />
                </Link>
              </div>
              <div className="divide-y divide-[var(--border-hairline)]">
                {platform.recent_audit.map((ev) => (
                  <div
                    key={ev.id}
                    className="flex min-w-0 flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5 text-xs first:pt-0 last:pb-0"
                  >
                    <div className="flex min-w-0 flex-wrap items-center gap-1.5">
                      <Badge tone="emerald" className="max-w-full truncate">
                        {ev.action}
                      </Badge>
                      <span className="text-[var(--text-secondary)]">by {ev.actor_name}</span>
                    </div>
                    <span className="shrink-0 font-mono text-[11px] tabular-nums text-[var(--text-muted)]">
                      {formatDate(ev.created_at)}
                    </span>
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      )}
    </div>
  );
}
