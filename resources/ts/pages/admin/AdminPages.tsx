import { useCallback, useEffect, useState } from 'react';
import {
  AlertTriangle,
  CheckCircle2,
  CreditCard,
  FileDown,
  FileText,
  Lock,
  RefreshCcw,
  Save,
  ShieldCheck,
  Trash2,
  Upload,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Badge, Button, ConfirmDialog, EmptyState, formatDate, PageLoader, SectionHeader, statusTone } from '@/design-system';
import type {
  AccountRole,
  AdminGateway,
  AdminSettingsPayload,
  AuthUser,
  ContactInquiryRecord,
  OrderRecord,
} from '@/types/api';

interface AdminOverviewPayload {
  metrics: {
    total_users: number;
    users_by_role: Record<string, number>;
    total_posts: number;
    published_posts: number;
    total_products: number;
    total_orders: number;
    pending_orders: number;
    formatted_revenue: string;
    unread_inquiries: number;
    enabled_gateways: number;
    total_gateways: number;
    cv_downloads: number;
    php_version: string;
    laravel_version: string;
  };
}

export function AdminDashboardPage() {
  const [data, setData] = useState<AdminOverviewPayload | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get<AdminOverviewPayload>('/admin/overview')
      .then(setData)
      .finally(() => setLoading(false));
  }, []);

  if (loading || !data) return <PageLoader label="Loading platform telemetry..." />;

  const m = data.metrics;
  const tiles = [
    { label: 'Paid Revenue', value: m.formatted_revenue, sub: `${m.total_orders} total · ${m.pending_orders} pending` },
    { label: 'Active Gateways', value: `${m.enabled_gateways} / ${m.total_gateways}`, sub: 'Zero simulation policy' },
    { label: 'Users', value: m.total_users, sub: `${m.users_by_role.admin ?? 0} admin · ${m.users_by_role.seller ?? 0} seller` },
    { label: 'Published Posts', value: `${m.published_posts} / ${m.total_posts}`, sub: 'Editorial catalog' },
    { label: 'Marketplace Packages', value: m.total_products, sub: 'Digital licenses' },
    { label: 'Unread Inquiries', value: m.unread_inquiries, sub: 'Recruiter & consulting leads' },
    { label: 'CV Downloads', value: m.cv_downloads, sub: 'Tracked PDF downloads' },
    { label: 'Runtime', value: `PHP ${m.php_version}`, sub: `Laravel ${m.laravel_version}` },
  ];

  return (
    <div className="space-y-8">
      <SectionHeader
        eyebrow="Platform Governance"
        title="Admin Console"
        description="Monitor live PHP 8.5 runtime health, real payment gateway readiness, RBAC roles, commerce revenue, and recruiter leads."
      />

      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {tiles.map((t) => (
          <div key={t.label} className="df-card p-5">
            <p className="font-mono text-[11px] uppercase text-[var(--text-muted)]">{t.label}</p>
            <p className="mt-2 font-mono text-2xl font-bold text-[var(--text-primary)]">{t.value}</p>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">{t.sub}</p>
          </div>
        ))}
      </div>
    </div>
  );
}

export function AdminUsersPage() {
  const { user: currentUser, notify } = useApp();
  const [users, setUsers] = useState<AuthUser[]>([]);
  const [q, setQ] = useState('');
  const [roleFilter, setRoleFilter] = useState('');
  const [loading, setLoading] = useState(true);
  const [deleteTarget, setDeleteTarget] = useState<AuthUser | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadUsers = useCallback(async () => {
    setLoading(true);
    const params = new URLSearchParams();
    if (q.trim()) params.set('q', q.trim());
    if (roleFilter) params.set('role', roleFilter);
    try {
      const res = await api.get<{ data: AuthUser[] }>(`/admin/users?${params.toString()}`);
      setUsers(res.data);
    } finally {
      setLoading(false);
    }
  }, [q, roleFilter]);

  useEffect(() => {
    void loadUsers();
  }, [loadUsers]);

  const updateRole = async (target: AuthUser, role: AccountRole) => {
    try {
      const res = await api.patch<{ message: string }>(`/admin/users/${target.id}/role`, { role });
      notify(res.message);
      await loadUsers();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Role update failed.', 'error');
    }
  };

  const confirmDeleteUser = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      const res = await api.delete<{ message: string }>(`/admin/users/${deleteTarget.id}`);
      notify(res.message, 'info');
      setDeleteTarget(null);
      await loadUsers();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Delete failed.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div>
      <SectionHeader
        eyebrow="Access Control"
        title="Users & RBAC Roles"
        description="Assign User, Seller, or Administrator permissions with built-in last-administrator protection."
      />

      <div className="df-card mb-6 flex flex-col gap-3 p-4 sm:flex-row">
        <input
          type="search"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Search name or email..."
          className="df-input flex-1"
        />
        <select value={roleFilter} onChange={(e) => setRoleFilter(e.target.value)} className="df-input sm:w-44">
          <option value="">All roles</option>
          <option value="admin">Admin</option>
          <option value="seller">Seller</option>
          <option value="user">User</option>
        </select>
      </div>

      {loading ? (
        <PageLoader label="Loading users..." />
      ) : (
        <div className="df-card overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] font-mono text-xs uppercase text-[var(--text-muted)]">
                <th className="px-4 py-3">User</th>
                <th className="px-4 py-3">Role</th>
                <th className="px-4 py-3">Joined</th>
                <th className="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[var(--border-hairline)]">
              {users.map((u) => {
                const isSelf = u.id === currentUser?.id;
                return (
                  <tr key={u.id}>
                    <td className="px-4 py-3">
                      <p className="font-semibold text-[var(--text-primary)]">
                        {u.name} {isSelf && <span className="font-mono text-xs text-[var(--accent)]">(you)</span>}
                      </p>
                      <p className="font-mono text-xs text-[var(--text-muted)]">{u.email}</p>
                    </td>
                    <td className="px-4 py-3">
                      <select
                        value={u.role}
                        disabled={isSelf}
                        onChange={(e) => void updateRole(u, e.target.value as AccountRole)}
                        className="df-input w-36 py-1.5 text-xs"
                      >
                        <option value="user">User</option>
                        <option value="seller">Seller</option>
                        <option value="admin">Admin</option>
                      </select>
                    </td>
                    <td className="px-4 py-3 font-mono text-xs text-[var(--text-muted)]">{formatDate(u.created_at)}</td>
                    <td className="px-4 py-3 text-right">
                      <Button
                        variant="danger"
                        size="sm"
                        disabled={isSelf}
                        aria-label={`Delete ${u.name}`}
                        onClick={() => setDeleteTarget(u)}
                      >
                        <Trash2 className="h-3.5 w-3.5" />
                      </Button>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete user account?"
        description={
          deleteTarget
            ? `Permanently remove "${deleteTarget.name}" (${deleteTarget.email}) and revoke all active sessions and tokens?`
            : ''
        }
        confirmLabel="Delete User"
        loading={deleting}
        onConfirm={confirmDeleteUser}
        onClose={() => !deleting && setDeleteTarget(null)}
      />
    </div>
  );
}

export function AdminOrdersPage() {
  const { notify } = useApp();
  const [orders, setOrders] = useState<OrderRecord[]>([]);
  const [status, setStatus] = useState('');
  const [q, setQ] = useState('');
  const [loading, setLoading] = useState(true);

  const loadOrders = useCallback(async () => {
    setLoading(true);
    const params = new URLSearchParams();
    if (status) params.set('status', status);
    if (q.trim()) params.set('q', q.trim());
    try {
      const res = await api.get<{ data: OrderRecord[] }>(`/admin/orders?${params.toString()}`);
      setOrders(res.data);
    } finally {
      setLoading(false);
    }
  }, [status, q]);

  useEffect(() => {
    void loadOrders();
  }, [loadOrders]);

  const act = async (orderNumber: string, action: 'verify-manual' | 'refund' | 'cancel') => {
    try {
      const res = await api.post<{ message: string }>(`/admin/orders/${orderNumber}/${action}`, {});
      notify(res.message);
      await loadOrders();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Order action failed.', 'error');
    }
  };

  return (
    <div>
      <SectionHeader
        eyebrow="Commerce Ledger"
        title="Orders, Manual Verification & Refunds"
        description="Verify bank/MFS transfer references, issue refunds with automatic license revocation, and audit invoices."
      />

      <div className="df-card mb-6 flex flex-col gap-3 p-4 sm:flex-row">
        <input
          type="search"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Search order #, invoice #, or buyer..."
          className="df-input flex-1"
        />
        <select value={status} onChange={(e) => setStatus(e.target.value)} className="df-input sm:w-44">
          <option value="">All statuses</option>
          <option value="pending">Pending</option>
          <option value="processing">Processing</option>
          <option value="paid">Paid</option>
          <option value="refunded">Refunded</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>

      {loading ? (
        <PageLoader label="Loading orders..." />
      ) : orders.length === 0 ? (
        <EmptyState title="No matching orders" description="Orders placed through the Marketplace will appear here." />
      ) : (
        <div className="space-y-3">
          {orders.map((order) => {
            const pendingManual = order.payments.find(
              (p) => p.gateway_driver === 'manual' && p.status === 'pending_review',
            );
            return (
              <div key={order.id} className="df-card p-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="font-mono text-sm font-bold text-[var(--text-primary)]">{order.order_number}</span>
                      <Badge tone={statusTone(order.status)}>{order.status_label}</Badge>
                      <span className="font-mono text-sm font-semibold text-[var(--text-primary)]">{order.formatted_total}</span>
                    </div>
                    <p className="mt-1 text-xs text-[var(--text-secondary)]">
                      {order.billing_name} ({order.billing_email}) · {order.invoice_number} · {formatDate(order.created_at)}
                    </p>
                    {pendingManual && (
                      <p className="mt-2 rounded-md border border-amber-500/30 bg-[var(--amber-soft)] px-2.5 py-1.5 font-mono text-xs text-[var(--amber-ink)]">
                        Manual Ref: {pendingManual.manual_reference} · Sender: {pendingManual.manual_sender}
                      </p>
                    )}
                  </div>

                  <div className="flex flex-wrap items-center gap-2">
                    <a href={order.invoice_url} target="_blank" rel="noopener noreferrer">
                      <Button variant="secondary" size="sm"><FileText className="h-3.5 w-3.5" /> Invoice</Button>
                    </a>
                    {pendingManual && (
                      <Button variant="primary" size="sm" onClick={() => void act(order.order_number, 'verify-manual')}>
                        <CheckCircle2 className="h-3.5 w-3.5" /> Verify Manual Transfer
                      </Button>
                    )}
                    {order.is_paid && order.total_cents > 0 && (
                      <Button variant="danger" size="sm" onClick={() => void act(order.order_number, 'refund')}>
                        <RefreshCcw className="h-3.5 w-3.5" /> Refund
                      </Button>
                    )}
                    {order.is_payable && (
                      <Button variant="ghost" size="sm" onClick={() => void act(order.order_number, 'cancel')}>
                        Cancel
                      </Button>
                    )}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}

interface GatewayFieldSpec {
  publicFields: Array<{ key: string; label: string; placeholder: string; multiline?: boolean }>;
  secretFields: Array<{ key: string; label: string; placeholder: string; multiline?: boolean }>;
}

const GATEWAY_SPECS: Record<string, GatewayFieldSpec> = {
  stripe: {
    publicFields: [
      { key: 'publishable_key', label: 'Publishable Key', placeholder: 'pk_live_... or pk_test_...' },
    ],
    secretFields: [
      { key: 'secret_key', label: 'Secret Key (Encrypted)', placeholder: 'sk_live_... or sk_test_...' },
      { key: 'webhook_secret', label: 'Webhook Signing Secret (Encrypted)', placeholder: 'whsec_...' },
    ],
  },
  sslcommerz: {
    publicFields: [{ key: 'store_id', label: 'Store ID', placeholder: 'your_store_id' }],
    secretFields: [{ key: 'store_password', label: 'Store Password (Encrypted)', placeholder: 'store_password' }],
  },
  bkash: {
    publicFields: [
      { key: 'app_key', label: 'bKash App Key', placeholder: 'app_key' },
      { key: 'username', label: 'Merchant Username', placeholder: 'merchant_username' },
    ],
    secretFields: [
      { key: 'app_secret', label: 'App Secret (Encrypted)', placeholder: 'app_secret' },
      { key: 'password', label: 'Merchant Password (Encrypted)', placeholder: 'merchant_password' },
    ],
  },
  nagad: {
    publicFields: [
      { key: 'merchant_id', label: 'Merchant ID', placeholder: 'merchant_id' },
      { key: 'merchant_number', label: 'Merchant Number', placeholder: '017...' },
    ],
    secretFields: [
      { key: 'merchant_private_key', label: 'Merchant RSA Private Key PEM (Encrypted)', placeholder: '-----BEGIN PRIVATE KEY-----', multiline: true },
      { key: 'nagad_public_key', label: 'Nagad RSA Public Key PEM (Encrypted)', placeholder: '-----BEGIN PUBLIC KEY-----', multiline: true },
    ],
  },
  manual: {
    publicFields: [
      { key: 'instructions', label: 'Transfer Instructions (min 15 chars)', placeholder: 'Send to Bank / bKash Merchant and paste your TrxID...', multiline: true },
      { key: 'account_details', label: 'Bank / MFS Account Details', placeholder: 'Account Name, Number, Routing / Branch' },
    ],
    secretFields: [],
  },
};

function GatewayConfigCard({
  gateway,
  onSaved,
}: {
  gateway: AdminGateway;
  onSaved: (updated: AdminGateway) => void;
}) {
  const { notify } = useApp();
  const spec = GATEWAY_SPECS[gateway.driver] ?? { publicFields: [], secretFields: [] };

  const [isEnabled, setIsEnabled] = useState(gateway.is_enabled);
  const [mode, setMode] = useState<'live' | 'sandbox'>(gateway.mode);
  const [publicConfig, setPublicConfig] = useState<Record<string, string>>(gateway.public_config ?? {});
  const [secretConfig, setSecretConfig] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const res = await api.put<{ message: string; gateway: AdminGateway }>(`/admin/payments/${gateway.driver}`, {
        is_enabled: isEnabled,
        mode,
        public_config: publicConfig,
        secret_config: secretConfig,
      });
      setSecretConfig({});
      onSaved(res.gateway);
      notify(res.message);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Gateway validation failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  return (
    <form onSubmit={(e) => void handleSave(e)} className="df-card space-y-4 p-6">
      <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[var(--border-hairline)] pb-4">
        <div>
          <div className="flex items-center gap-2">
            <CreditCard className="h-4 w-4 text-[var(--accent)]" />
            <h3 className="text-base font-bold text-[var(--text-primary)]">{gateway.display_name}</h3>
            <Badge tone={gateway.is_enabled && gateway.is_ready ? 'emerald' : 'neutral'}>
              {gateway.is_enabled && gateway.is_ready ? 'Live Ready' : 'Disabled'}
            </Badge>
            <Badge tone={mode === 'live' ? 'emerald' : 'amber'}>{mode}</Badge>
          </div>
          {gateway.description && <p className="mt-1 text-xs text-[var(--text-secondary)]">{gateway.description}</p>}
          <p className="mt-1 font-mono text-[11px] text-[var(--text-muted)]">
            Driver: {gateway.driver} · Currencies: {gateway.supported_currencies.join(', ')}
          </p>
        </div>

        <div className="flex items-center gap-3">
          <select
            value={mode}
            onChange={(e) => setMode(e.target.value as 'live' | 'sandbox')}
            className="df-input w-28 py-1.5 text-xs"
          >
            <option value="live">Live</option>
            <option value="sandbox">Sandbox</option>
          </select>
          <label className="flex cursor-pointer items-center gap-2 text-xs font-semibold text-[var(--text-primary)]">
            <input
              type="checkbox"
              checked={isEnabled}
              onChange={(e) => setIsEnabled(e.target.checked)}
              className="h-4 w-4 accent-[var(--accent)]"
            />
            Enabled
          </label>
        </div>
      </div>

      {gateway.readiness_errors.length > 0 && (
        <div className="rounded-lg border border-amber-500/30 bg-[var(--amber-soft)] p-3 text-xs text-[var(--amber-ink)]">
          <p className="mb-1 flex items-center gap-1.5 font-semibold">
            <AlertTriangle className="h-3.5 w-3.5" /> Configuration required before enabling:
          </p>
          <ul className="list-disc space-y-0.5 pl-4">
            {gateway.readiness_errors.map((err, idx) => (
              <li key={idx}>{err}</li>
            ))}
          </ul>
        </div>
      )}

      <div className="grid gap-4 sm:grid-cols-2">
        {spec.publicFields.map((field) => (
          <div key={field.key} className={field.multiline ? 'sm:col-span-2' : ''}>
            <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">{field.label}</label>
            {field.multiline ? (
              <textarea
                rows={3}
                value={publicConfig[field.key] ?? ''}
                onChange={(e) => setPublicConfig((prev) => ({ ...prev, [field.key]: e.target.value }))}
                placeholder={field.placeholder}
                className="df-input text-xs"
              />
            ) : (
              <input
                value={publicConfig[field.key] ?? ''}
                onChange={(e) => setPublicConfig((prev) => ({ ...prev, [field.key]: e.target.value }))}
                placeholder={field.placeholder}
                className="df-input font-mono text-xs"
              />
            )}
          </div>
        ))}

        {spec.secretFields.map((field) => {
          const isSet = Boolean(gateway.secret_status[field.key]);
          return (
            <div key={field.key} className={field.multiline ? 'sm:col-span-2' : ''}>
              <div className="mb-1 flex items-center justify-between">
                <label className="flex items-center gap-1 text-xs font-medium text-[var(--text-secondary)]">
                  <Lock className="h-3 w-3 text-[var(--accent)]" /> {field.label}
                </label>
                <Badge tone={isSet ? 'emerald' : 'neutral'}>{isSet ? 'Stored (Encrypted)' : 'Not Set'}</Badge>
              </div>
              {field.multiline ? (
                <textarea
                  rows={3}
                  value={secretConfig[field.key] ?? ''}
                  onChange={(e) => setSecretConfig((prev) => ({ ...prev, [field.key]: e.target.value }))}
                  placeholder={isSet ? 'Leave blank to keep stored encrypted PEM key' : field.placeholder}
                  className="df-input font-mono text-xs"
                />
              ) : (
                <input
                  type="password"
                  autoComplete="new-password"
                  value={secretConfig[field.key] ?? ''}
                  onChange={(e) => setSecretConfig((prev) => ({ ...prev, [field.key]: e.target.value }))}
                  placeholder={isSet ? '•••••••• (leave blank to keep stored secret)' : field.placeholder}
                  className="df-input font-mono text-xs"
                />
              )}
            </div>
          );
        })}
      </div>

      <div className="flex justify-end">
        <Button type="submit" variant="primary" size="sm" loading={saving}>
          <Save className="h-3.5 w-3.5" /> Save {gateway.display_name}
        </Button>
      </div>
    </form>
  );
}

export function AdminPaymentsPage() {
  const [gateways, setGateways] = useState<AdminGateway[]>([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get<{ gateways: AdminGateway[] }>('/admin/payments')
      .then((res) => setGateways(res.gateways))
      .finally(() => setLoading(false));
  }, []);

  if (loading) return <PageLoader label="Loading real payment gateways..." />;

  return (
    <div className="space-y-6">
      <SectionHeader
        eyebrow="Zero-Simulation Payments"
        title="Payment Gateways"
        description="Configure real production credentials encrypted at rest via Laravel APP_KEY. Gateways stay strictly disabled until all required secrets pass readiness checks."
      />

      <div className="df-card flex items-start gap-3 border-emerald-500/25 bg-[var(--accent-soft)] p-4 text-xs text-[var(--accent-ink)]">
        <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0" />
        <p>
          <strong>Production Security Guarantee:</strong> Secret keys are write-only, encrypted via AES-256-CBC at rest in
          the database, never returned by any API endpoint, and strictly verified against live/sandbox prefixes before
          activation. Zero fake/sandbox simulation drivers exist in this codebase.
        </p>
      </div>

      <div className="space-y-5">
        {gateways.map((gw) => (
          <GatewayConfigCard
            key={gw.driver}
            gateway={gw}
            onSaved={(updated) =>
              setGateways((prev) => prev.map((item) => (item.driver === updated.driver ? updated : item)))
            }
          />
        ))}
      </div>
    </div>
  );
}

export function AdminInquiriesPage() {
  const { notify } = useApp();
  const [inquiries, setInquiries] = useState<ContactInquiryRecord[]>([]);
  const [status, setStatus] = useState('');
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const qs = status ? `?status=${status}` : '';
      const res = await api.get<{ data: ContactInquiryRecord[] }>(`/admin/inquiries${qs}`);
      setInquiries(res.data);
    } finally {
      setLoading(false);
    }
  }, [status]);

  useEffect(() => {
    void load();
  }, [load]);

  const setInquiryStatus = async (id: number, nextStatus: ContactInquiryRecord['status']) => {
    try {
      const res = await api.patch<{ message: string }>(`/admin/inquiries/${id}`, { status: nextStatus });
      notify(res.message);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Update failed.', 'error');
    }
  };

  return (
    <div>
      <SectionHeader
        eyebrow="Recruiter & Consulting Inbox"
        title="Hire Inquiries"
        action={
          <select value={status} onChange={(e) => setStatus(e.target.value)} className="df-input w-44">
            <option value="">All statuses</option>
            <option value="new">New</option>
            <option value="read">Read</option>
            <option value="replied">Replied</option>
            <option value="archived">Archived</option>
          </select>
        }
      />

      {loading ? (
        <PageLoader label="Loading inquiries..." />
      ) : inquiries.length === 0 ? (
        <EmptyState title="Inbox clear" description="Hiring and consulting inquiries submitted on the portfolio appear here." />
      ) : (
        <div className="space-y-3">
          {inquiries.map((inq) => (
            <div key={inq.id} className="df-card p-5">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm font-bold text-[var(--text-primary)]">{inq.subject}</span>
                    <Badge tone={statusTone(inq.status)}>{inq.status_label}</Badge>
                    <Badge>{inq.type_label}</Badge>
                  </div>
                  <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                    {inq.name} &lt;{inq.email}&gt; {inq.company ? `· ${inq.company}` : ''} · {formatDate(inq.created_at)}
                  </p>
                </div>
                <div className="flex items-center gap-2">
                  <select
                    value={inq.status}
                    onChange={(e) => void setInquiryStatus(inq.id, e.target.value as ContactInquiryRecord['status'])}
                    className="df-input w-32 py-1 text-xs"
                  >
                    <option value="new">New</option>
                    <option value="read">Read</option>
                    <option value="replied">Replied</option>
                    <option value="archived">Archived</option>
                  </select>
                  <Button
                    variant="danger"
                    size="sm"
                    onClick={async () => {
                      await api.delete(`/admin/inquiries/${inq.id}`);
                      notify('Inquiry deleted.', 'info');
                      await load();
                    }}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </div>
              <p className="mt-3 text-sm leading-relaxed whitespace-pre-line text-[var(--text-secondary)]">{inq.message}</p>
            </div>
          ))}
        </div>
      )}
    </div>
  );
}

export function AdminSettingsPage() {
  const { refreshBootstrap, notify } = useApp();
  const [form, setForm] = useState<AdminSettingsPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [uploadingCv, setUploadingCv] = useState(false);

  const loadSettings = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{ settings: AdminSettingsPayload }>('/admin/settings');
      setForm(res.settings);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadSettings();
  }, [loadSettings]);

  if (loading || !form) return <PageLoader label="Loading platform settings..." />;

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const res = await api.put<{ message: string }>('/admin/settings', {
        brand_name: form.brand_name,
        brand_mark: form.brand_mark,
        availability_status: form.availability_status,
        availability_text: form.availability_text,
        work_preference: form.work_preference,
        timezone: form.timezone,
        response_sla: form.response_sla,
        cv_mode: form.cv_mode,
        cv_external_url: form.cv_external_url || null,
        currency: form.currency,
        tax_rate_bps: Number(form.tax_rate_bps),
        business_name: form.business_name,
        billing_email: form.billing_email,
        business_address: form.business_address,
        tax_id: form.tax_id,
        invoice_footer: form.invoice_footer,
      });
      notify(res.message);
      await Promise.all([loadSettings(), refreshBootstrap()]);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not save settings.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const handleUploadCv = async (file: File) => {
    setUploadingCv(true);
    try {
      const fd = new FormData();
      fd.append('cv_pdf', file);
      const res = await api.upload<{ message: string }>('/admin/settings/cv', fd);
      notify(res.message);
      await Promise.all([loadSettings(), refreshBootstrap()]);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'CV upload failed.', 'error');
    } finally {
      setUploadingCv(false);
    }
  };

  const handleDeleteCv = async () => {
    try {
      const res = await api.delete<{ message: string }>('/admin/settings/cv');
      notify(res.message, 'info');
      await Promise.all([loadSettings(), refreshBootstrap()]);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not remove CV.', 'error');
    }
  };

  return (
    <div className="space-y-8">
      <SectionHeader
        eyebrow="Platform Configuration"
        title="Site Settings & 3-Mode CV Manager"
        description="Control portfolio branding, recruiter availability signals, uploaded PDF/external/web CV modes, and invoice billing defaults."
      />

      {/* CV Manager Card */}
      <div className="df-card space-y-4 p-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
              <FileDown className="h-4 w-4 text-[var(--accent)]" /> Resume & CV Manager
            </h2>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">
              Active CTA: <strong className="text-[var(--text-primary)]">{form.cv_action.label}</strong> ({form.cv_mode}) ·{' '}
              {form.cv_downloads_count} tracked downloads
            </p>
          </div>
          {form.has_uploaded_cv && (
            <div className="flex items-center gap-2">
              <a href="/cv/download">
                <Button variant="secondary" size="sm">Test PDF Download</Button>
              </a>
              <Button variant="danger" size="sm" onClick={() => void handleDeleteCv()}>
                Remove PDF
              </Button>
            </div>
          )}
        </div>

        <div className="rounded-lg border border-dashed border-[var(--border-strong)] bg-[var(--bg-subtle)] p-4">
          <label className="flex cursor-pointer flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex items-center gap-2 text-sm text-[var(--text-primary)]">
              <Upload className="h-4 w-4 text-[var(--accent)]" />
              <span>
                {uploadingCv
                  ? 'Uploading PDF...'
                  : form.has_uploaded_cv
                    ? `Uploaded PDF: ${form.cv_file_name} (choose a new PDF to replace)`
                    : 'Upload Resume PDF (max 10MB) — stored privately & served with download telemetry'}
              </span>
            </div>
            <input
              type="file"
              accept="application/pdf,.pdf"
              disabled={uploadingCv}
              onChange={(e) => {
                const f = e.target.files?.[0];
                if (f) void handleUploadCv(f);
              }}
              className="text-xs text-[var(--text-secondary)]"
            />
          </label>
        </div>
      </div>

      {/* Unified Settings Form */}
      <form onSubmit={(e) => void handleSave(e)} className="space-y-6">
        <div className="df-card space-y-4 p-6">
          <h3 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">Brand & Hiring Availability</h3>
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Brand Name</label>
              <input value={form.brand_name} onChange={(e) => setForm({ ...form, brand_name: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Brand Mark</label>
              <input value={form.brand_mark} onChange={(e) => setForm({ ...form, brand_mark: e.target.value })} className="df-input font-mono" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Availability Status</label>
              <select
                value={form.availability_status}
                onChange={(e) => setForm({ ...form, availability_status: e.target.value })}
                className="df-input"
              >
                <option value="open">Open to Roles</option>
                <option value="consulting">Consulting Only</option>
                <option value="unavailable">Unavailable</option>
              </select>
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Availability Headline</label>
              <input value={form.availability_text} onChange={(e) => setForm({ ...form, availability_text: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Work Preference</label>
              <input value={form.work_preference} onChange={(e) => setForm({ ...form, work_preference: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Timezone & Response SLA</label>
              <div className="grid grid-cols-2 gap-2">
                <input value={form.timezone} onChange={(e) => setForm({ ...form, timezone: e.target.value })} className="df-input" />
                <input value={form.response_sla} onChange={(e) => setForm({ ...form, response_sla: e.target.value })} className="df-input" />
              </div>
            </div>
          </div>

          <div className="grid gap-4 border-t border-[var(--border-hairline)] pt-4 sm:grid-cols-2">
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Active CV CTA Mode</label>
              <select
                value={form.cv_mode}
                onChange={(e) => setForm({ ...form, cv_mode: e.target.value as AdminSettingsPayload['cv_mode'] })}
                className="df-input"
              >
                <option value="resume">Interactive Web Resume (/resume)</option>
                <option value="uploaded" disabled={!form.has_uploaded_cv}>
                  Uploaded Private PDF {form.has_uploaded_cv ? '' : '(upload PDF first)'}
                </option>
                <option value="external">External HTTPS Link</option>
                <option value="hidden">Hidden</option>
              </select>
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">External CV HTTPS URL</label>
              <input
                type="url"
                value={form.cv_external_url ?? ''}
                onChange={(e) => setForm({ ...form, cv_external_url: e.target.value })}
                placeholder="https://drive.google.com/..."
                className="df-input"
              />
            </div>
          </div>
        </div>

        <div className="df-card space-y-4 p-6">
          <h3 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">Commerce & Invoice Profile</h3>
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Default Currency</label>
              <select value={form.currency} onChange={(e) => setForm({ ...form, currency: e.target.value })} className="df-input">
                <option value="USD">USD</option>
                <option value="BDT">BDT</option>
                <option value="EUR">EUR</option>
                <option value="GBP">GBP</option>
              </select>
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Tax Rate (Basis Points — 500 = 5%)</label>
              <input
                type="number"
                min={0}
                max={5000}
                value={form.tax_rate_bps}
                onChange={(e) => setForm({ ...form, tax_rate_bps: Number(e.target.value) })}
                className="df-input font-mono"
              />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Business / Legal Name</label>
              <input value={form.business_name} onChange={(e) => setForm({ ...form, business_name: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Billing Email</label>
              <input type="email" value={form.billing_email} onChange={(e) => setForm({ ...form, billing_email: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Business Address</label>
              <input value={form.business_address} onChange={(e) => setForm({ ...form, business_address: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Tax / VAT ID</label>
              <input value={form.tax_id} onChange={(e) => setForm({ ...form, tax_id: e.target.value })} className="df-input font-mono" />
            </div>
            <div className="sm:col-span-2">
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Invoice Footer Note</label>
              <input value={form.invoice_footer} onChange={(e) => setForm({ ...form, invoice_footer: e.target.value })} className="df-input" />
            </div>
          </div>
        </div>

        <div className="flex justify-end">
          <Button type="submit" variant="primary" loading={saving}>
            <Save className="h-4 w-4" /> Save All Settings
          </Button>
        </div>
      </form>
    </div>
  );
}
