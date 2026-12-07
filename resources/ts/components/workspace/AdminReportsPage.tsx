import { useCallback, useEffect, useState } from 'react';
import { BarChart3, CreditCard, Download, Package, RefreshCcw, TrendingUp } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  ButtonLink,
  EmptyState,
  PageLoader,
  SectionHeader,
  StatCard,
  formatDate,
  statusTone,
} from '@/design-system';
import { SplineAreaChart } from '@/components/workspace/AdminCharts';
import { PaymentGatewayIcon } from '@/components/icon/Icons';
import type { RevenueReportPayload } from '@/types/api';

export function AdminReportsPage() {
  useDocumentTitle('Revenue Reports & Analytics');
  const [selectedMonth, setSelectedMonth] = useState<string>('');
  const [metric, setMetric] = useState<'revenue' | 'orders'>('revenue');
  const [data, setData] = useState<RevenueReportPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async (monthParam?: string) => {
    setLoading(true);
    setError(null);
    try {
      const qs = monthParam ? `?month=${encodeURIComponent(monthParam)}` : '';
      const res = await api.get<RevenueReportPayload>(`/admin/reports/revenue${qs}`);
      setData(res);
      setSelectedMonth(res.selected_month);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load analytics report.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  if (loading && !data) return <PageLoader label="Loading 12-month revenue analytics..." />;
  if (error || !data) {
    return (
      <Alert tone="danger" title="Could not load revenue reports">
        <p>{error ?? 'Report data unavailable.'}</p>
        <Button size="sm" variant="secondary" className="mt-3" onClick={() => void load(selectedMonth)}>
          <RefreshCcw className="h-3.5 w-3.5" /> Retry
        </Button>
      </Alert>
    );
  }

  const activeMonthIdx = Math.max(
    0,
    data.monthly.findIndex((m) => m.month === data.selected_month),
  );
  const maxGatewayRev = Math.max(1, ...data.by_gateway.map((g) => g.revenue_cents));

  const chartPoints = data.monthly.map((m) => ({
    label: m.label,
    shortLabel: m.short_label,
    value: metric === 'revenue' ? m.revenue_cents : m.orders,
    formattedValue: metric === 'revenue' ? m.formatted_revenue : `${m.orders} orders`,
    secondaryLabel: metric === 'revenue' ? `${m.paid_orders} paid` : m.formatted_revenue,
  }));

  return (
    <div className="space-y-6">
      <SectionHeader
        as="h1"
        eyebrow="Financial Telemetry & Insights"
        icon={<BarChart3 className="h-3.5 w-3.5" />}
        title="12-Month Revenue & Order Analytics"
        description="Click any month on the interactive spline chart or table below to inspect settled invoices, payment gateway distribution, and top-performing packages."
        action={
          <div className="flex flex-wrap items-center gap-2">
            <div className="inline-flex rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-0.5">
              <button
                type="button"
                onClick={() => setMetric('revenue')}
                className={`cursor-pointer rounded-md px-2.5 py-1 font-mono text-xs transition-colors ${
                  metric === 'revenue'
                    ? 'bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                    : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                }`}
              >
                Revenue
              </button>
              <button
                type="button"
                onClick={() => setMetric('orders')}
                className={`cursor-pointer rounded-md px-2.5 py-1 font-mono text-xs transition-colors ${
                  metric === 'orders'
                    ? 'bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                    : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                }`}
              >
                Orders
              </button>
            </div>
            <ButtonLink href="/api/v1/admin/orders/export" external variant="secondary" size="sm">
              <Download className="h-3.5 w-3.5" /> Export CSV
            </ButtonLink>
          </div>
        }
      />

      {/* Top 4 Executive Summary KPIs */}
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <StatCard
          label="12-Month Settled Revenue"
          value={data.summary.formatted_total_revenue_12m}
          hint={`Currency: ${data.summary.currency}`}
          tone="emerald"
        />
        <StatCard
          label="Paid Orders (12M)"
          value={data.summary.total_paid_orders_12m}
          hint={`${data.summary.total_orders_12m} total orders created`}
        />
        <StatCard
          label="Average Order Value"
          value={data.summary.formatted_avg_order}
          hint="Across paid invoices"
        />
        <StatCard
          label="Active Drilldown Month"
          value={data.monthly[activeMonthIdx]?.label ?? data.selected_month}
          hint={`${data.drilldown_orders.length} order(s) shown below`}
          tone="amber"
        />
      </div>

      {/* Interactive 12-Month Clickable Spline Chart */}
      <SplineAreaChart
        title={metric === 'revenue' ? 'Trailing 12-Month Revenue Overview' : 'Trailing 12-Month Order Volume'}
        subtitle="Click any month node to filter the order drilldown ledger below"
        points={chartPoints}
        selectedIndex={activeMonthIdx}
        onSelectIndex={(idx) => {
          const picked = data.monthly[idx];
          if (picked && picked.month !== data.selected_month) {
            void load(picked.month);
          }
        }}
        height={230}
      />

      {/* Gateway Split + Top Packages */}
      <div className="grid gap-6 lg:grid-cols-2">
        <div className="df-card space-y-4 p-5">
          <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
            <CreditCard className="h-4 w-4 text-[var(--accent)]" /> Settled Revenue by Payment Gateway
          </h2>
          {data.by_gateway.length === 0 ? (
            <p className="text-xs text-[var(--text-muted)]">No settled gateway transactions recorded in the last 12 months.</p>
          ) : (
            <div className="space-y-3">
              {data.by_gateway.map((gw, idx) => {
                const pct = Math.max(8, Math.round((gw.revenue_cents / maxGatewayRev) * 100));
                return (
                  <div key={gw.driver} className="space-y-1.5">
                    <div className="flex items-center justify-between gap-2 text-xs">
                      <span className="inline-flex items-center gap-2 font-mono font-semibold uppercase text-[var(--text-primary)]">
                        <PaymentGatewayIcon driver={gw.driver} className="h-3.5 w-3.5 text-[var(--accent)]" />
                        {gw.driver}
                      </span>
                      <span className="font-mono tabular-nums text-[var(--text-secondary)]">
                        <strong className="text-[var(--text-primary)]">{gw.formatted_revenue}</strong> · {gw.paid_count} paid
                      </span>
                    </div>
                    <div className="h-2 w-full overflow-hidden rounded-full bg-[var(--bg-subtle)]">
                      <div
                        className="df-bar-grow h-full rounded-full bg-[var(--accent)]"
                        style={{ width: `${pct}%`, animationDelay: `${idx * 90}ms` }}
                      />
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>

        <div className="df-card space-y-4 p-5">
          <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
            <Package className="h-4 w-4 text-[var(--accent)]" /> Top Performing Packages (12M)
          </h2>
          {data.top_packages.length === 0 ? (
            <p className="text-xs text-[var(--text-muted)]">Package revenue breakdown populates automatically as paid orders complete.</p>
          ) : (
            <div className="divide-y divide-[var(--border-hairline)]">
              {data.top_packages.map((pkg) => (
                <div key={pkg.product_name} className="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                  <div className="min-w-0">
                    <p className="truncate text-sm font-semibold text-[var(--text-primary)]">{pkg.product_name}</p>
                    <p className="font-mono text-[11px] text-[var(--text-muted)]">{pkg.sales_count} verified license sale(s)</p>
                  </div>
                  <Badge tone="emerald" className="shrink-0">{pkg.formatted_gross}</Badge>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>

      {/* Monthly Summary Table + Selected Month Drilldown */}
      <div className="grid gap-6 lg:grid-cols-12">
        <div className="df-card min-w-0 overflow-x-auto lg:col-span-5">
          <div className="border-b border-[var(--border-hairline)] px-5 py-3.5">
            <h2 className="flex items-center gap-2 text-sm font-bold text-[var(--text-primary)]">
              <TrendingUp className="h-4 w-4 text-[var(--accent)]" /> Monthly Breakdown
            </h2>
          </div>
          <table className="w-full min-w-[320px] text-left text-xs">
            <thead>
              <tr className="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] font-mono text-[10px] uppercase text-[var(--text-muted)]">
                <th className="px-4 py-2.5">Month</th>
                <th className="px-4 py-2.5 text-right">Orders</th>
                <th className="px-4 py-2.5 text-right">Settled</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[var(--border-hairline)]">
              {[...data.monthly].reverse().map((m) => {
                const isSelected = m.month === data.selected_month;
                return (
                  <tr
                    key={m.month}
                    onClick={() => void load(m.month)}
                    className={`cursor-pointer transition-colors ${
                      isSelected ? 'bg-[var(--accent-soft)]/55' : 'hover:bg-[var(--bg-subtle)]/50'
                    }`}
                  >
                    <td className="px-4 py-2.5 font-mono font-semibold text-[var(--text-primary)]">{m.label}</td>
                    <td className="px-4 py-2.5 text-right font-mono tabular-nums text-[var(--text-secondary)]">
                      {m.paid_orders} / {m.orders}
                    </td>
                    <td className="px-4 py-2.5 text-right font-mono font-semibold tabular-nums text-[var(--accent-ink)]">
                      {m.formatted_revenue}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>

        <div className="df-card min-w-0 overflow-x-auto lg:col-span-7">
          <div className="flex items-center justify-between gap-2 border-b border-[var(--border-hairline)] px-5 py-3.5">
            <h2 className="text-sm font-bold text-[var(--text-primary)]">
              Orders in {data.monthly[activeMonthIdx]?.label ?? data.selected_month}
            </h2>
            <Badge>{data.drilldown_orders.length} record(s)</Badge>
          </div>
          {data.drilldown_orders.length === 0 ? (
            <div className="p-6">
              <EmptyState
                title="No orders in this month"
                description="Select another month from the chart or monthly breakdown table to inspect orders."
              />
            </div>
          ) : (
            <table className="w-full min-w-[460px] text-left text-xs">
              <thead>
                <tr className="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] font-mono text-[10px] uppercase text-[var(--text-muted)]">
                  <th className="px-4 py-2.5">Order</th>
                  <th className="px-4 py-2.5">Customer</th>
                  <th className="px-4 py-2.5">Status</th>
                  <th className="px-4 py-2.5 text-right">Amount</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--border-hairline)]">
                {data.drilldown_orders.map((ord) => (
                  <tr key={ord.id}>
                    <td className="px-4 py-2.5 font-mono font-semibold text-[var(--text-primary)]">
                      {ord.order_number}
                      <span className="block text-[10px] font-normal text-[var(--text-muted)]">
                        {formatDate(ord.created_at)}
                      </span>
                    </td>
                    <td className="px-4 py-2.5">
                      <span className="block font-medium text-[var(--text-primary)]">{ord.billing_name}</span>
                      <span className="font-mono text-[10px] text-[var(--text-muted)]">{ord.billing_email}</span>
                    </td>
                    <td className="px-4 py-2.5">
                      <Badge tone={statusTone(ord.status)}>{ord.status_label}</Badge>
                    </td>
                    <td className="px-4 py-2.5 text-right font-mono font-semibold tabular-nums text-[var(--text-primary)]">
                      {ord.formatted_total}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      </div>
    </div>
  );
}
