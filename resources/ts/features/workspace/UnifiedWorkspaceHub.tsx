import { Link } from 'react-router-dom';
import {
  AlertTriangle,
  ArrowRight,
  CreditCard,
  FilePlus2,
  Inbox,
  Package,
  PackagePlus,
  Receipt,
  RefreshCcw,
  ShieldCheck,
  ShoppingBag,
} from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  SectionHeader,
  StatCard,
  StatGridSkeleton,
  TableSkeleton,
  formatDate,
  statusTone,
} from '@/design-system';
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

  if (commerce && commerce.metrics.pending_review_products > 0 && hasPermission('product:review')) {
    attentionItems.push({
      label: `${commerce.metrics.pending_review_products} package(s) awaiting review`,
      to: '/seller/products?scope=review',
      tone: 'amber',
    });
  }
  if (platform && platform.metrics.pending_manual_verifications > 0 && hasPermission('order:manage')) {
    attentionItems.push({
      label: `${platform.metrics.pending_manual_verifications} manual transfer(s) awaiting verification`,
      to: '/admin/orders?status=processing',
      tone: 'amber',
    });
  }
  if (platform && platform.metrics.unread_inquiries > 0 && hasPermission('inquiry:manage')) {
    attentionItems.push({
      label: `${platform.metrics.unread_inquiries} unread hire/consulting inquiry`,
      to: '/admin/inquiries',
      tone: 'emerald',
    });
  }

  return (
    <div className="space-y-8">
      <SectionHeader
        eyebrow={`${user?.role_label ?? 'Member'} Control Center`}
        title={`Welcome back, ${user?.name ?? 'Engineer'}`}
        description="Unified role & permission-driven workspace for publishing, package operations, commerce, and platform governance."
        action={
          <div className="flex flex-wrap gap-2">
            {hasPermission('post:create') && (
              <Link to="/dashboard/posts/new">
                <Button variant="primary" size="sm">
                  <FilePlus2 className="h-4 w-4" /> Write Article
                </Button>
              </Link>
            )}
            {hasPermission('product:create') && (
              <Link to="/seller/products/new">
                <Button variant="secondary" size="sm">
                  <PackagePlus className="h-4 w-4" /> New Package
                </Button>
              </Link>
            )}
            {hasAnyPermission('user:manage', 'role:manage') && (
              <Link to="/admin/users?tab=rules">
                <Button variant="secondary" size="sm">
                  <ShieldCheck className="h-4 w-4" /> Permission Rules
                </Button>
              </Link>
            )}
          </div>
        }
      />

      {/* Actionable Operational Alerts */}
      {attentionItems.length > 0 && (
        <div className="df-card flex flex-wrap items-center justify-between gap-3 border-amber-500/30 bg-[var(--amber-soft)]/50 px-5 py-3.5">
          <div className="flex items-center gap-2 text-xs font-semibold text-[var(--text-primary)]">
            <AlertTriangle className="h-4 w-4 shrink-0 text-[var(--amber-ink)]" />
            <span>Action Queue</span>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {attentionItems.map((item) => (
              <Link key={item.to} to={item.to}>
                <Badge tone={item.tone} className="cursor-pointer transition-opacity hover:opacity-85">
                  {item.label} →
                </Badge>
              </Link>
            ))}
          </div>
        </div>
      )}

      {/* Platform Governance Telemetry (Admin / Governance Permissions) */}
      {platform && (
        <section className="space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
              Platform Governance & Revenue
            </h2>
            <span className="font-mono text-[11px] text-[var(--text-muted)]">
              PHP {platform.metrics.php_version} · Laravel {platform.metrics.laravel_version}
            </span>
          </div>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
              label="Paid Revenue"
              value={platform.metrics.formatted_revenue}
              hint={`${platform.metrics.paid_orders} / ${platform.metrics.total_orders} orders paid`}
              tone="emerald"
            />
            <StatCard
              label="Accounts"
              value={platform.metrics.total_users}
              hint={`${platform.metrics.users_by_role.admin ?? 0} admin · ${platform.metrics.users_by_role.seller ?? 0} seller · ${platform.metrics.users_by_role.user ?? 0} user`}
            />
            <StatCard
              label="Live Gateways"
              value={`${platform.metrics.enabled_gateways} / 5`}
              hint={`${platform.metrics.pending_manual_verifications} manual transfer(s) pending`}
              tone={platform.metrics.enabled_gateways > 0 ? 'emerald' : 'amber'}
            />
            <StatCard
              label="Hiring Pipeline"
              value={platform.metrics.unread_inquiries}
              hint={`${platform.metrics.cv_downloads} tracked CV downloads`}
              tone={platform.metrics.unread_inquiries > 0 ? 'amber' : 'neutral'}
            />
          </div>
        </section>
      )}

      {/* Storefront & Seller Telemetry (Unified Seller + Admin Catalog) */}
      {commerce && (
        <section className="space-y-3">
          <div className="flex items-center justify-between">
            <h2 className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
              {commerce.scope === 'platform' ? 'Marketplace Catalog & Seller Operations' : 'Seller Storefront'}
            </h2>
            <Link to="/seller/products" className="inline-flex items-center gap-1 font-mono text-xs text-[var(--accent)] hover:underline">
              Manage Packages <ArrowRight className="h-3.5 w-3.5" />
            </Link>
          </div>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatCard
              label="Packages"
              value={commerce.metrics.total_products}
              hint={`${commerce.metrics.published_products} published · ${commerce.metrics.pending_review_products} in review`}
            />
            <StatCard label="Completed Sales" value={commerce.metrics.total_sales} hint="Verified paid orders" />
            <StatCard label="Gross Volume" value={commerce.metrics.formatted_gross} hint={`Commission: ${commerce.metrics.formatted_commission}`} />
            <StatCard label="Net Payout" value={commerce.metrics.formatted_net} tone="emerald" hint="After platform fee" />
          </div>
        </section>
      )}

      {/* Personal Publishing & Buyer Telemetry */}
      <section className="space-y-3">
        <div className="flex items-center justify-between">
          <h2 className="font-mono text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
            Editorial & Account Activity
          </h2>
          <Link to="/dashboard/orders" className="inline-flex items-center gap-1 font-mono text-xs text-[var(--accent)] hover:underline">
            My Orders & Licenses <ArrowRight className="h-3.5 w-3.5" />
          </Link>
        </div>
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <StatCard label="Published Articles" value={personal.metrics.published_posts} hint={`${personal.metrics.draft_posts} drafts`} />
          <StatCard label="Total Reads" value={personal.metrics.total_views.toLocaleString()} hint={`${personal.metrics.total_comments} comments`} />
          <StatCard label="My Orders" value={personal.metrics.buyer_orders} hint="Invoices & checkout history" />
          <StatCard label="Active Licenses" value={personal.metrics.active_licenses} tone="emerald" hint="Entitled downloads" />
        </div>
      </section>

      {/* Dual Feed: Recent Articles + Recent Packages / Quick Governance Links */}
      <div className="grid gap-6 lg:grid-cols-2">
        <div className="df-card p-6">
          <div className="mb-4 flex items-center justify-between">
            <h3 className="text-base font-bold text-[var(--text-primary)]">Recent Articles</h3>
            <Link to="/dashboard/posts" className="font-mono text-xs text-[var(--accent)] hover:underline">
              All articles →
            </Link>
          </div>
          {personal.recent_posts.length === 0 ? (
            <p className="text-sm text-[var(--text-muted)]">No articles drafted yet.</p>
          ) : (
            <div className="divide-y divide-[var(--border-hairline)]">
              {personal.recent_posts.map((post) => (
                <div key={post.id} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                  <div className="min-w-0">
                    <Link
                      to={`/dashboard/posts/${post.id}/edit`}
                      className="block truncate text-sm font-semibold text-[var(--text-primary)] hover:text-[var(--accent)]"
                    >
                      {post.title}
                    </Link>
                    <p className="mt-0.5 font-mono text-[11px] text-[var(--text-muted)]">
                      {post.view_count} views · {formatDate(post.updated_at)}
                    </p>
                  </div>
                  <Badge tone={statusTone(post.status)}>{post.status_label}</Badge>
                </div>
              ))}
            </div>
          )}
        </div>

        {commerce ? (
          <div className="df-card p-6">
            <div className="mb-4 flex items-center justify-between">
              <h3 className="text-base font-bold text-[var(--text-primary)]">Recent Packages</h3>
              <Link to="/seller/products" className="font-mono text-xs text-[var(--accent)] hover:underline">
                All packages →
              </Link>
            </div>
            {commerce.recent_products.length === 0 ? (
              <p className="text-sm text-[var(--text-muted)]">No packages listed yet.</p>
            ) : (
              <div className="divide-y divide-[var(--border-hairline)]">
                {commerce.recent_products.map((pkg) => (
                  <div key={pkg.id} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                    <div className="min-w-0">
                      <Link
                        to={`/seller/products/${pkg.id}/edit`}
                        className="block truncate text-sm font-semibold text-[var(--text-primary)] hover:text-[var(--accent)]"
                      >
                        {pkg.name}
                      </Link>
                      <p className="mt-0.5 font-mono text-[11px] text-[var(--text-muted)]">
                        v{pkg.version} · {pkg.formatted_price} · {pkg.downloads_count} downloads
                      </p>
                    </div>
                    <Badge tone={statusTone(pkg.status)}>{pkg.status_label}</Badge>
                  </div>
                ))}
              </div>
            )}
          </div>
        ) : (
          <div className="df-card p-6">
            <h3 className="text-base font-bold text-[var(--text-primary)]">Quick Shortcuts</h3>
            <div className="mt-4 grid gap-2.5 sm:grid-cols-2">
              <Link to="/marketplace" className="flex items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] hover:border-[var(--accent)]">
                <Package className="h-4 w-4 text-[var(--accent)]" /> Explore Marketplace
              </Link>
              <Link to="/dashboard/orders" className="flex items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] hover:border-[var(--accent)]">
                <ShoppingBag className="h-4 w-4 text-[var(--accent)]" /> Licenses & Invoices
              </Link>
              {hasPermission('payment:configure') && (
                <Link to="/admin/payments" className="flex items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] hover:border-[var(--accent)]">
                  <CreditCard className="h-4 w-4 text-[var(--accent)]" /> Payment Gateways
                </Link>
              )}
              {hasPermission('sale:view-any') && (
                <Link to="/admin/orders" className="flex items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] hover:border-[var(--accent)]">
                  <Receipt className="h-4 w-4 text-[var(--accent)]" /> Orders & Refunds
                </Link>
              )}
              {hasPermission('inquiry:manage') && (
                <Link to="/admin/inquiries" className="flex items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] p-3 text-sm font-medium text-[var(--text-primary)] hover:border-[var(--accent)]">
                  <Inbox className="h-4 w-4 text-[var(--accent)]" /> Hire Inquiries
                </Link>
              )}
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
