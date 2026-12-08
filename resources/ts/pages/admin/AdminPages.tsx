import { useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  AlertTriangle,
  Ban,
  CheckCircle2,
  CreditCard,
  Download,
  Eye,
  FileDown,
  FileText,
  Globe,
  Lock,
  Mail,
  Megaphone,
  Palette,
  Receipt,
  RefreshCcw,
  Save,
  Server,
  Settings,
  ShieldCheck,
  Trash2,
  Upload,
  UserCheck,
  UserPlus,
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
  CopyButton,
  EmptyState,
  Modal,
  PageLoader,
  Pagination,
  PasswordInput,
  SectionHeader,
  TableSkeleton,
  Tabs,
  formatDate,
  statusTone,
} from '@/design-system';
import { PermissionRulesPanel } from '@/features/workspace/PermissionRulesPanel';
import { AuditLogPanel } from '@/components/workspace/AuditLogPanel';
import { OrderDetailDrawer } from '@/components/workspace/OrderDetailDrawer';
import { WebsiteBuilderPanel } from '@/components/workspace/WebsiteBuilderPanel';
import { AnnouncementBannerPanel, SystemDiagnosticsPanel } from '@/components/workspace/SystemUtilitiesPanels';
import { PaymentGatewayIcon } from '@/components/icon/Icons';
import type {
  AccountRole,
  AdminGateway,
  AdminSettingsPayload,
  AuthUser,
  ContactInquiryRecord,
  OrderRecord,
  PaginationMeta,
} from '@/types/api';

type UsersTab = 'accounts' | 'rules' | 'audit';

export function AdminUsersPage() {
  useDocumentTitle('Users, RBAC & Audit Log');
  const { user: currentUser, hasPermission, notify } = useApp();
  const [searchParams, setSearchParams] = useSearchParams();
  const canManageUsers = hasPermission('user:manage');
  const canManageRoles = hasPermission('role:manage');

  const tabParam = searchParams.get('tab');
  const initialTab: UsersTab =
    tabParam === 'audit'
      ? 'audit'
      : tabParam === 'rules' && canManageRoles
        ? 'rules'
        : canManageUsers
          ? 'accounts'
          : 'rules';
  const [activeTab, setActiveTab] = useState<UsersTab>(initialTab);

  const [users, setUsers] = useState<AuthUser[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [q, setQ] = useState('');
  const debouncedQ = useDebouncedValue(q, 250);
  const [roleFilter, setRoleFilter] = useState('');
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<AuthUser | null>(null);
  const [deleting, setDeleting] = useState(false);

  // Create User Modal state
  const [createOpen, setCreateOpen] = useState(false);
  const [newUser, setNewUser] = useState({ name: '', email: '', password: '', role: 'user' as AccountRole });
  const [creating, setCreating] = useState(false);

  const loadUsers = useCallback(async () => {
    if (!canManageUsers) {
      setLoading(false);
      return;
    }
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (debouncedQ.trim()) params.set('q', debouncedQ.trim());
    if (roleFilter) params.set('role', roleFilter);
    if (page > 1) params.set('page', String(page));
    try {
      const res = await api.get<{ data: AuthUser[]; meta: PaginationMeta }>(`/admin/users?${params.toString()}`);
      setUsers(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load users.');
    } finally {
      setLoading(false);
    }
  }, [canManageUsers, debouncedQ, roleFilter, page]);

  useEffect(() => {
    if (activeTab === 'accounts') {
      void loadUsers();
    }
  }, [activeTab, loadUsers]);

  const switchTab = (tab: UsersTab) => {
    setActiveTab(tab);
    const next = new URLSearchParams(searchParams);
    if (tab === 'accounts') next.delete('tab');
    else next.set('tab', tab);
    setSearchParams(next, { replace: true });
  };

  const handleCreateUser = async (e: React.FormEvent) => {
    e.preventDefault();
    setCreating(true);
    try {
      const res = await api.post<{ message: string }>('/admin/users', newUser);
      notify(res.message);
      setCreateOpen(false);
      setNewUser({ name: '', email: '', password: '', role: 'user' });
      await loadUsers();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not create account.', 'error');
    } finally {
      setCreating(false);
    }
  };

  const updateRole = async (target: AuthUser, role: AccountRole) => {
    try {
      const res = await api.patch<{ message: string }>(`/admin/users/${target.id}/role`, { role });
      notify(res.message);
      await loadUsers();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Role update failed.', 'error');
    }
  };

  const toggleSuspend = async (target: AuthUser) => {
    try {
      const res = await api.post<{ message: string }>(`/admin/users/${target.id}/suspend`);
      notify(res.message, 'info');
      await loadUsers();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Suspend action failed.', 'error');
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

  const tabItems: Array<{ value: UsersTab; label: string }> = [];
  if (canManageUsers) tabItems.push({ value: 'accounts', label: 'Accounts & Roles' });
  if (canManageRoles) tabItems.push({ value: 'rules', label: 'Permission Rules Matrix' });
  tabItems.push({ value: 'audit', label: 'Governance Audit Log' });

  return (
    <div className="space-y-6">
      <SectionHeader
        as="h1"
        eyebrow="Access Control, RBAC & Compliance"
        title="Users, Permission Rules & Audit Log"
        description="Provision accounts, suspend access immediately, tune RBAC matrix rules, and review the immutable governance audit trail."
        action={
          canManageUsers && activeTab === 'accounts' ? (
            <Button variant="primary" size="sm" onClick={() => setCreateOpen(true)}>
              <UserPlus className="h-4 w-4" /> Create Account
            </Button>
          ) : undefined
        }
      />

      <Tabs<UsersTab> value={activeTab} onChange={switchTab} items={tabItems} />

      {activeTab === 'rules' && canManageRoles ? (
        <PermissionRulesPanel />
      ) : activeTab === 'audit' ? (
        <AuditLogPanel />
      ) : (
        <>
          <div className="df-card flex flex-col gap-3 p-4 sm:flex-row">
            <input
              type="search"
              value={q}
              onChange={(e) => {
                setQ(e.target.value);
                setPage(1);
              }}
              placeholder="Search name or email..."
              aria-label="Search accounts"
              className="df-input flex-1"
            />
            <select
              value={roleFilter}
              onChange={(e) => {
                setRoleFilter(e.target.value);
                setPage(1);
              }}
              aria-label="Filter by role"
              className="df-input sm:w-44"
            >
              <option value="">All roles</option>
              <option value="admin">Admin</option>
              <option value="seller">Seller</option>
              <option value="user">User</option>
            </select>
          </div>

          {error ? (
            <Alert tone="danger" title="Could not load users">{error}</Alert>
          ) : loading ? (
            <TableSkeleton rows={5} />
          ) : users.length === 0 ? (
            <EmptyState title="No matching accounts" description="Adjust your search term or role filter." />
          ) : (
            <>
              <div className="df-card w-full max-w-full overflow-x-auto">
                <table className="w-full min-w-[680px] text-left text-sm">
                  <thead>
                    <tr className="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] font-mono text-xs uppercase text-[var(--text-muted)]">
                      <th className="px-4 py-3">User</th>
                      <th className="px-4 py-3">Role</th>
                      <th className="px-4 py-3">Activity</th>
                      <th className="px-4 py-3">Joined</th>
                      <th className="px-4 py-3 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[var(--border-hairline)]">
                    {users.map((u) => {
                      const isSelf = u.id === currentUser?.id;
                      const isPeerAdmin = u.role === 'admin';
                      const lockedRow = isSelf || isPeerAdmin;
                      return (
                        <tr key={u.id}>
                          <td className="px-4 py-3">
                            <div className="flex items-center gap-2">
                              <p className="font-semibold text-[var(--text-primary)]">
                                {u.name} {isSelf && <span className="font-mono text-xs text-[var(--accent)]">(you)</span>}
                              </p>
                              {u.suspended && <Badge tone="danger">Suspended</Badge>}
                            </div>
                            <p className="font-mono text-xs text-[var(--text-muted)]">{u.email}</p>
                          </td>
                          <td className="px-4 py-3">
                            {lockedRow || !canManageRoles ? (
                              <Badge tone={u.role === 'admin' ? 'emerald' : u.role === 'seller' ? 'amber' : 'neutral'}>
                                {u.role_label}
                              </Badge>
                            ) : (
                              <select
                                value={u.role}
                                aria-label={`Role for ${u.name}`}
                                onChange={(e) => void updateRole(u, e.target.value as AccountRole)}
                                className="df-input w-36 py-1.5 text-xs"
                              >
                                <option value="user">User</option>
                                <option value="seller">Seller</option>
                              </select>
                            )}
                          </td>
                          <td className="px-4 py-3 font-mono text-xs text-[var(--text-muted)]">
                            {u.posts_count ?? 0} posts · {u.products_count ?? 0} pkgs · {u.orders_count ?? 0} orders
                          </td>
                          <td className="px-4 py-3 font-mono text-xs text-[var(--text-muted)]">{formatDate(u.created_at)}</td>
                          <td className="px-4 py-3 text-right">
                            <div className="inline-flex items-center gap-1.5">
                              <Button
                                variant="secondary"
                                size="sm"
                                disabled={lockedRow}
                                aria-label={u.suspended ? `Reactivate ${u.name}` : `Suspend ${u.name}`}
                                onClick={() => void toggleSuspend(u)}
                              >
                                {u.suspended ? <UserCheck className="h-3.5 w-3.5 text-[var(--accent)]" /> : <Ban className="h-3.5 w-3.5" />}
                              </Button>
                              <Button
                                variant="danger"
                                size="sm"
                                disabled={lockedRow}
                                aria-label={`Delete ${u.name}`}
                                onClick={() => setDeleteTarget(u)}
                              >
                                <Trash2 className="h-3.5 w-3.5" />
                              </Button>
                            </div>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              <Pagination meta={meta} onPageChange={setPage} />
            </>
          )}
        </>
      )}

      <Modal open={createOpen} onClose={() => setCreateOpen(false)} title="Provision User Account">
        <form onSubmit={(e) => void handleCreateUser(e)} className="space-y-3 text-xs">
          <div>
            <label className="mb-1 block font-medium text-[var(--text-secondary)]">Full Name *</label>
            <input required value={newUser.name} onChange={(e) => setNewUser({ ...newUser, name: e.target.value })} className="df-input" />
          </div>
          <div>
            <label className="mb-1 block font-medium text-[var(--text-secondary)]">Email Address *</label>
            <input required type="email" value={newUser.email} onChange={(e) => setNewUser({ ...newUser, email: e.target.value })} className="df-input" />
          </div>
          <div>
            <label className="mb-1 block font-medium text-[var(--text-secondary)]">Initial Password *</label>
            <PasswordInput required showStrength value={newUser.password} onChange={(e) => setNewUser({ ...newUser, password: e.target.value })} />
          </div>
          <div>
            <label className="mb-1 block font-medium text-[var(--text-secondary)]">Account Role</label>
            <select value={newUser.role} onChange={(e) => setNewUser({ ...newUser, role: e.target.value as AccountRole })} className="df-input">
              <option value="user">User</option>
              <option value="seller">Seller</option>
            </select>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" size="sm" variant="secondary" onClick={() => setCreateOpen(false)}>Cancel</Button>
            <Button type="submit" size="sm" variant="primary" loading={creating}>Create Account</Button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Archive user account?"
        description={
          deleteTarget
            ? `Soft-delete "${deleteTarget.name}" (${deleteTarget.email}) and revoke all active sessions and tokens? Financial order history is preserved.`
            : ''
        }
        confirmLabel="Remove User"
        loading={deleting}
        onConfirm={confirmDeleteUser}
        onClose={() => !deleting && setDeleteTarget(null)}
      />
    </div>
  );
}

export function AdminOrdersPage() {
  useDocumentTitle('Orders & Refunds');
  const { notify, hasPermission } = useApp();
  const [searchParams] = useSearchParams();
  const [orders, setOrders] = useState<OrderRecord[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [status, setStatus] = useState(searchParams.get('status') ?? '');
  const [gatewayFilter, setGatewayFilter] = useState('');
  const [q, setQ] = useState('');
  const debouncedQ = useDebouncedValue(q, 250);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [inspectOrder, setInspectOrder] = useState<OrderRecord | null>(null);
  const [pendingAction, setPendingAction] = useState<{
    order: OrderRecord;
    action: 'verify-manual' | 'refund' | 'cancel';
  } | null>(null);
  const [actionReason, setActionReason] = useState('');
  const [acting, setActing] = useState(false);

  const canManageOrders = hasPermission('order:manage');
  const canRefund = hasPermission('refund:process');

  const loadOrders = useCallback(async () => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (status) params.set('status', status);
    if (gatewayFilter) params.set('gateway', gatewayFilter);
    if (debouncedQ.trim()) params.set('q', debouncedQ.trim());
    if (page > 1) params.set('page', String(page));
    try {
      const res = await api.get<{ data: OrderRecord[]; meta: PaginationMeta }>(`/admin/orders?${params.toString()}`);
      setOrders(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load orders.');
    } finally {
      setLoading(false);
    }
  }, [status, gatewayFilter, debouncedQ, page]);

  useEffect(() => {
    void loadOrders();
  }, [loadOrders]);

  const confirmOrderAction = async () => {
    if (!pendingAction) return;
    setActing(true);
    try {
      const res = await api.post<{ message: string }>(
        `/admin/orders/${pendingAction.order.order_number}/${pendingAction.action}`,
        actionReason.trim() ? { reason: actionReason.trim() } : {},
      );
      notify(res.message);
      setPendingAction(null);
      setActionReason('');
      await loadOrders();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Order action failed.', 'error');
    } finally {
      setActing(false);
    }
  };

  const exportUrl = `/api/v1/admin/orders/export${status ? `?status=${encodeURIComponent(status)}` : ''}`;

  return (
    <div>
      <SectionHeader
        as="h1"
        eyebrow="Commerce Ledger"
        title="Orders, Manual Verification & Refunds"
        description="Verify bank/MFS transfer references, inspect full payment ledgers, export CSV reports, and issue refunds with automatic license revocation."
        action={
          <ButtonLink href={exportUrl} variant="secondary" size="sm">
            <Download className="h-3.5 w-3.5" /> Export CSV
          </ButtonLink>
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
          placeholder="Search order #, invoice #, or buyer..."
          aria-label="Search orders"
          className="df-input flex-1"
        />
        <select
          value={gatewayFilter}
          onChange={(e) => {
            setGatewayFilter(e.target.value);
            setPage(1);
          }}
          aria-label="Filter by payment gateway"
          className="df-input sm:w-40"
        >
          <option value="">All gateways</option>
          <option value="stripe">Stripe</option>
          <option value="binance">Binance Pay</option>
          <option value="crypto">Crypto Payments</option>
          <option value="sslcommerz">SSLCommerz</option>
          <option value="bkash">bKash</option>
          <option value="nagad">Nagad</option>
          <option value="manual">Manual Transfer</option>
        </select>
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          aria-label="Filter by status"
          className="df-input sm:w-40"
        >
          <option value="">All statuses</option>
          <option value="pending">Pending</option>
          <option value="processing">Processing</option>
          <option value="paid">Paid</option>
          <option value="refunded">Refunded</option>
          <option value="cancelled">Cancelled</option>
        </select>
      </div>

      {error ? (
        <Alert tone="danger" title="Could not load orders">{error}</Alert>
      ) : loading ? (
        <TableSkeleton rows={5} />
      ) : orders.length === 0 ? (
        <EmptyState title="No matching orders" description="Orders placed through the Marketplace will appear here." />
      ) : (
        <>
          <div className="space-y-3">
            {orders.map((order) => {
              const pendingManual = order.payments.find(
                (p) => p.gateway_driver === 'manual' && p.status === 'pending_review',
              );
              const cancellable = order.is_payable || order.status === 'processing';
              return (
                <div key={order.id} className="df-card p-5">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-sm font-bold text-[var(--text-primary)]">{order.order_number}</span>
                        <Badge tone={statusTone(order.status)}>{order.status_label}</Badge>
                        {order.gateway_driver && <Badge>{order.gateway_driver}</Badge>}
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
                      <Button variant="secondary" size="sm" onClick={() => setInspectOrder(order)}>
                        <Eye className="h-3.5 w-3.5" /> Inspect
                      </Button>
                      <ButtonLink href={order.invoice_url} external variant="ghost" size="sm">
                        <FileText className="h-3.5 w-3.5" /> Invoice
                      </ButtonLink>
                      {canManageOrders && pendingManual && (
                        <Button
                          variant="primary"
                          size="sm"
                          onClick={() => {
                            setActionReason('');
                            setPendingAction({ order, action: 'verify-manual' });
                          }}
                        >
                          <CheckCircle2 className="h-3.5 w-3.5" /> Verify Manual Transfer
                        </Button>
                      )}
                      {canRefund && order.is_paid && order.total_cents > 0 && (
                        <Button
                          variant="danger"
                          size="sm"
                          onClick={() => {
                            setActionReason('');
                            setPendingAction({ order, action: 'refund' });
                          }}
                        >
                          <RefreshCcw className="h-3.5 w-3.5" /> Refund
                        </Button>
                      )}
                      {canManageOrders && cancellable && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => {
                            setActionReason('');
                            setPendingAction({ order, action: 'cancel' });
                          }}
                        >
                          {order.status === 'processing' ? 'Reject & Cancel' : 'Cancel'}
                        </Button>
                      )}
                    </div>
                  </div>
                </div>
              );
            })}
          </div>

          <Pagination meta={meta} onPageChange={setPage} />
        </>
      )}

      <OrderDetailDrawer order={inspectOrder} onClose={() => setInspectOrder(null)} />

      <Modal
        open={pendingAction !== null}
        title={
          pendingAction?.action === 'refund'
            ? 'Issue Refund & Revoke Licenses'
            : pendingAction?.action === 'verify-manual'
              ? 'Verify Manual Transfer & Fulfill'
              : 'Cancel Order'
        }
        onClose={() => !acting && setPendingAction(null)}
      >
        {pendingAction && (
          <div className="space-y-4 text-sm">
            <p className="text-[var(--text-secondary)]">
              {pendingAction.action === 'refund'
                ? `Refund ${pendingAction.order.formatted_total} for ${pendingAction.order.order_number} and immediately revoke all granted licenses?`
                : pendingAction.action === 'verify-manual'
                  ? `Confirm receipt of manual transfer for ${pendingAction.order.order_number} (${pendingAction.order.formatted_total}) and issue license entitlements?`
                  : `Cancel order ${pendingAction.order.order_number} (${pendingAction.order.status_label})?`}
            </p>
            {(pendingAction.action === 'refund' || pendingAction.action === 'cancel') && (
              <div>
                <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                  Audit Reason (optional)
                </label>
                <input
                  value={actionReason}
                  onChange={(e) => setActionReason(e.target.value)}
                  placeholder="e.g. Customer requested refund / Unverified TrxID"
                  className="df-input text-xs"
                />
              </div>
            )}
            <div className="flex justify-end gap-2">
              <Button variant="secondary" size="sm" onClick={() => setPendingAction(null)}>Cancel</Button>
              <Button
                variant={pendingAction.action === 'verify-manual' ? 'primary' : 'danger'}
                size="sm"
                loading={acting}
                onClick={() => void confirmOrderAction()}
              >
                {pendingAction.action === 'refund'
                  ? 'Confirm Refund'
                  : pendingAction.action === 'verify-manual'
                    ? 'Verify & Fulfill'
                    : 'Cancel Order'}
              </Button>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}

interface GatewayFieldSpec {
  publicFields: Array<{ key: string; label: string; placeholder: string; multiline?: boolean }>;
  secretFields: Array<{ key: string; label: string; placeholder: string; multiline?: boolean }>;
}

const GATEWAY_SPECS: Record<string, GatewayFieldSpec> = {
  stripe: {
    publicFields: [{ key: 'publishable_key', label: 'Publishable Key', placeholder: 'pk_live_... or pk_test_...' }],
    secretFields: [
      { key: 'secret_key', label: 'Secret Key (Encrypted)', placeholder: 'sk_live_... or sk_test_...' },
      { key: 'webhook_secret', label: 'Webhook Signing Secret (Encrypted)', placeholder: 'whsec_...' },
    ],
  },
  binance: {
    publicFields: [
      { key: 'merchant_id', label: 'Binance Merchant ID (Optional)', placeholder: 'merchant_id' },
      { key: 'supported_assets', label: 'Supported Assets (Comma-Separated)', placeholder: 'USDT,USDC,BNB,BTC,ETH' },
    ],
    secretFields: [
      { key: 'api_key', label: 'Binance Pay API Key / Certificate SN (Encrypted)', placeholder: 'BinancePay API Key (min 16 chars)' },
      { key: 'api_secret', label: 'Binance Pay API Secret (Encrypted)', placeholder: 'HMAC-SHA512 Secret Key' },
      {
        key: 'webhook_public_key',
        label: 'Webhook RSA Public Key PEM (Optional — Auto-Fetched if Blank)',
        placeholder: '-----BEGIN PUBLIC KEY-----',
        multiline: true,
      },
    ],
  },
  crypto: {
    publicFields: [
      { key: 'provider_name', label: 'Provider Label', placeholder: 'NOWPayments' },
      {
        key: 'accepted_coins',
        label: 'Checkout Coins / Networks (Comma-Separated)',
        placeholder: 'usdttrc20,usdterc20,usdtbsc,usdcsol,btc,eth,sol,ton,ltc',
      },
      { key: 'default_coin', label: 'Default Coin Code (Optional)', placeholder: 'Leave blank so buyer chooses on invoice' },
    ],
    secretFields: [
      { key: 'api_key', label: 'NOWPayments API Key (Encrypted)', placeholder: 'NOWPayments x-api-key' },
      { key: 'ipn_secret', label: 'IPN Secret Key for HMAC-SHA512 (Encrypted)', placeholder: 'NOWPayments IPN Secret' },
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
  const [clearSecrets, setClearSecrets] = useState<string[]>([]);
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
        clear_secrets: clearSecrets,
      });
      setSecretConfig({});
      setClearSecrets([]);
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
            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--accent-soft)] text-[var(--accent)]">
              <PaymentGatewayIcon driver={gateway.driver} className="h-4 w-4" />
            </span>
            <h2 className="text-base font-bold text-[var(--text-primary)]">{gateway.display_name}</h2>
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
            aria-label={`${gateway.display_name} mode`}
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

      {gateway.driver !== 'manual' && (gateway.webhook_url || gateway.callback_url) && (
        <div className="grid gap-2.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/55 p-3 text-xs sm:grid-cols-2">
          {gateway.webhook_url && (
            <div className="min-w-0">
              <p className="mb-1 font-mono text-[10px] uppercase text-[var(--text-muted)]">Webhook URL (IPN)</p>
              <div className="flex items-center gap-1.5">
                <code className="flex-1 truncate font-mono text-[11px] text-[var(--text-primary)]">{gateway.webhook_url}</code>
                <CopyButton text={gateway.webhook_url} label="Copy" />
              </div>
            </div>
          )}
          {gateway.callback_url && (
            <div className="min-w-0">
              <p className="mb-1 font-mono text-[10px] uppercase text-[var(--text-muted)]">Return Callback URL</p>
              <div className="flex items-center gap-1.5">
                <code className="flex-1 truncate font-mono text-[11px] text-[var(--text-primary)]">{gateway.callback_url}</code>
                <CopyButton text={gateway.callback_url} label="Copy" />
              </div>
            </div>
          )}
        </div>
      )}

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
          const markedClear = clearSecrets.includes(field.key);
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
              {isSet && (
                <label className="mt-1 inline-flex cursor-pointer items-center gap-1.5 text-[11px] text-[var(--danger-ink)]">
                  <input
                    type="checkbox"
                    checked={markedClear}
                    onChange={(e) =>
                      setClearSecrets((prev) =>
                        e.target.checked ? [...prev, field.key] : prev.filter((k) => k !== field.key),
                      )
                    }
                  />
                  Clear stored secret on save
                </label>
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

const GATEWAY_GROUPS: Array<{ heading: string; drivers: string[] }> = [
  { heading: 'GLOBAL & CARDS', drivers: ['stripe'] },
  { heading: 'CRYPTO & WEB3', drivers: ['binance', 'crypto'] },
  { heading: 'BANGLADESH MFS', drivers: ['sslcommerz', 'bkash', 'nagad'] },
  { heading: 'OFFLINE / DIRECT', drivers: ['manual'] },
];

export function AdminPaymentsPage() {
  useDocumentTitle('Payment Gateways');
  const [gateways, setGateways] = useState<AdminGateway[]>([]);
  const [selectedDriver, setSelectedDriver] = useState<string>('stripe');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api
      .get<{ gateways: AdminGateway[] }>('/admin/payments')
      .then((res) => {
        setGateways(res.gateways);
        const firstDriver = res.gateways[0]?.driver;
        if (firstDriver) {
          setSelectedDriver((prev) =>
            res.gateways.some((g) => g.driver === prev) ? prev : firstDriver,
          );
        }
      })
      .catch((err: unknown) => setError(err instanceof ApiError ? err.firstError() : 'Could not load gateways.'))
      .finally(() => setLoading(false));
  }, []);

  if (loading) return <TableSkeleton rows={5} />;
  if (error) return <Alert tone="danger" title="Could not load payment gateways">{error}</Alert>;

  const activeGateway = gateways.find((g) => g.driver === selectedDriver) ?? gateways[0] ?? null;
  const enabledCount = gateways.filter((g) => g.is_enabled && g.is_ready).length;
  const cryptoReadyCount = gateways.filter(
    (g) => (g.driver === 'binance' || g.driver === 'crypto') && g.is_enabled && g.is_ready,
  ).length;

  return (
    <div className="space-y-6">
      {/* Top Summary Banner */}
      <div className="df-card flex flex-wrap items-center justify-between gap-4 p-5 sm:p-6">
        <div className="flex min-w-0 items-center gap-3.5">
          <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent)]">
            <CreditCard className="h-5 w-5" />
          </div>
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="text-xl font-bold tracking-tight text-[var(--text-primary)] sm:text-2xl">
                Payment Gateways
              </h1>
              <Badge tone={enabledCount > 0 ? 'emerald' : 'neutral'}>
                {enabledCount} / {gateways.length} Active
              </Badge>
              <Badge tone={cryptoReadyCount > 0 ? 'emerald' : 'neutral'}>
                Crypto &amp; Binance: {cryptoReadyCount}/2
              </Badge>
            </div>
            <p className="mt-0.5 text-xs text-[var(--text-secondary)]">
              Zero-simulation encrypted credentials for Stripe, Binance Pay, Multi-Chain Crypto, SSLCommerz, bKash, Nagad, and Manual Transfer.
            </p>
          </div>
        </div>
      </div>

      {/* Mobile Horizontal Pill Rail (< lg) */}
      <div className="flex gap-1.5 overflow-x-auto rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2 lg:hidden">
        {gateways.map((gw) => {
          const active = activeGateway?.driver === gw.driver;
          return (
            <button
              key={gw.driver}
              type="button"
              onClick={() => setSelectedDriver(gw.driver)}
              aria-pressed={active}
              className={`inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                active
                  ? 'bg-[var(--accent)] text-[var(--accent-fg)]'
                  : 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
              }`}
            >
              <PaymentGatewayIcon driver={gw.driver} className="h-3.5 w-3.5" />
              <span>{gw.display_name}</span>
              <span
                className={`h-2 w-2 rounded-full ${
                  gw.is_enabled && gw.is_ready ? 'bg-emerald-400' : 'bg-[var(--border-strong)]'
                }`}
              />
            </button>
          );
        })}
      </div>

      {/* Two-Column Categorized Sub-Sidebar Workspace */}
      <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
        <aside className="hidden w-64 shrink-0 lg:sticky lg:top-20 lg:block">
          <div className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3">
            {GATEWAY_GROUPS.map((group) => {
              const items = group.drivers
                .map((drv) => gateways.find((g) => g.driver === drv))
                .filter((g): g is AdminGateway => Boolean(g));
              if (items.length === 0) return null;
              return (
                <div key={group.heading} className="mb-3 last:mb-0">
                  <p className="mb-1.5 px-2.5 text-[10px] font-bold uppercase tracking-widest text-[var(--text-muted)]">
                    {group.heading}
                  </p>
                  <div className="space-y-1">
                    {items.map((gw) => {
                      const active = activeGateway?.driver === gw.driver;
                      const live = gw.is_enabled && gw.is_ready;
                      return (
                        <button
                          key={gw.driver}
                          type="button"
                          onClick={() => setSelectedDriver(gw.driver)}
                          aria-current={active ? 'page' : undefined}
                          className={`relative flex w-full cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-2 text-left transition-colors ${
                            active
                              ? 'bg-[var(--accent-soft)] text-[var(--text-primary)]'
                              : 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
                          }`}
                        >
                          {active && (
                            <span
                              className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r bg-[var(--accent)]"
                              aria-hidden="true"
                            />
                          )}
                          <PaymentGatewayIcon
                            driver={gw.driver}
                            className={`h-4 w-4 shrink-0 ${active ? 'text-[var(--accent)]' : 'text-[var(--text-muted)]'}`}
                          />
                          <div className="min-w-0 flex-1">
                            <p className="truncate text-xs font-semibold">{gw.display_name}</p>
                            <p className="truncate font-mono text-[10px] text-[var(--text-muted)]">
                              {gw.supported_currencies.join(' · ')}
                            </p>
                          </div>
                          <span
                            title={live ? 'Enabled & Ready' : 'Disabled'}
                            className={`h-2 w-2 shrink-0 rounded-full ${
                              live ? 'bg-emerald-500' : 'bg-[var(--border-strong)]'
                            }`}
                          />
                        </button>
                      );
                    })}
                  </div>
                </div>
              );
            })}
          </div>
        </aside>

        <div className="min-w-0 flex-1 space-y-5">
          <div className="df-card flex items-start gap-3 border-emerald-500/25 bg-[var(--accent-soft)] p-4 text-xs text-[var(--accent-ink)]">
            <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0" />
            <p>
              <strong>Production Security Guarantee:</strong> Secret keys are write-only, encrypted via AES-256-CBC at rest in
              the database, never returned by any API endpoint, and strictly verified before activation. Zero mock/simulator drivers exist.
            </p>
          </div>

          {activeGateway && (
            <GatewayConfigCard
              key={activeGateway.driver}
              gateway={activeGateway}
              onSaved={(updated) =>
                setGateways((prev) => prev.map((item) => (item.driver === updated.driver ? updated : item)))
              }
            />
          )}
        </div>
      </div>
    </div>
  );
}

export function AdminInquiriesPage() {
  useDocumentTitle('Hire Inquiries');
  const { notify } = useApp();
  const [inquiries, setInquiries] = useState<ContactInquiryRecord[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [status, setStatus] = useState('');
  const [typeFilter, setTypeFilter] = useState('');
  const [q, setQ] = useState('');
  const debouncedQ = useDebouncedValue(q, 250);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [noteDrafts, setNoteDrafts] = useState<Record<number, string>>({});
  const [savingNoteId, setSavingNoteId] = useState<number | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<ContactInquiryRecord | null>(null);
  const [deleting, setDeleting] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    const params = new URLSearchParams();
    if (status) params.set('status', status);
    if (typeFilter) params.set('type', typeFilter);
    if (debouncedQ.trim()) params.set('q', debouncedQ.trim());
    if (page > 1) params.set('page', String(page));
    try {
      const qs = params.toString() ? `?${params.toString()}` : '';
      const res = await api.get<{ data: ContactInquiryRecord[]; meta: PaginationMeta }>(`/admin/inquiries${qs}`);
      setInquiries(res.data);
      setMeta(res.meta);
      const drafts: Record<number, string> = {};
      res.data.forEach((inq) => {
        drafts[inq.id] = inq.admin_notes ?? '';
      });
      setNoteDrafts(drafts);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load inquiries.');
    } finally {
      setLoading(false);
    }
  }, [status, typeFilter, debouncedQ, page]);

  useEffect(() => {
    void load();
  }, [load]);

  const updateInquiry = async (id: number, payload: { status?: ContactInquiryRecord['status']; admin_notes?: string }) => {
    if (payload.admin_notes !== undefined) setSavingNoteId(id);
    try {
      const res = await api.patch<{ message: string }>(`/admin/inquiries/${id}`, payload);
      notify(res.message);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Update failed.', 'error');
    } finally {
      setSavingNoteId(null);
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      await api.delete(`/admin/inquiries/${deleteTarget.id}`);
      notify('Inquiry deleted.', 'info');
      setDeleteTarget(null);
      await load();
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
        eyebrow="Recruiter, Consulting & Concierge CRM"
        title="Hire Inquiries"
        description="Search briefs captured via the portfolio form or AI Concierge, track private CRM notes, and launch direct email replies."
      />

      <div className="df-card mb-6 flex flex-col gap-3 p-4 sm:flex-row">
        <input
          type="search"
          value={q}
          onChange={(e) => {
            setQ(e.target.value);
            setPage(1);
          }}
          placeholder="Search name, email, company, subject..."
          aria-label="Search inquiries"
          className="df-input flex-1"
        />
        <select
          value={typeFilter}
          onChange={(e) => {
            setTypeFilter(e.target.value);
            setPage(1);
          }}
          aria-label="Filter by inquiry type"
          className="df-input sm:w-40"
        >
          <option value="">All types</option>
          <option value="hiring">Hiring</option>
          <option value="consulting">Consulting</option>
          <option value="support">Support</option>
          <option value="general">General</option>
        </select>
        <select
          value={status}
          onChange={(e) => {
            setStatus(e.target.value);
            setPage(1);
          }}
          aria-label="Filter by inquiry status"
          className="df-input sm:w-36"
        >
          <option value="">All statuses</option>
          <option value="new">New</option>
          <option value="read">Read</option>
          <option value="replied">Replied</option>
          <option value="archived">Archived</option>
        </select>
      </div>

      {error ? (
        <Alert tone="danger" title="Could not load inquiries">{error}</Alert>
      ) : loading ? (
        <TableSkeleton rows={5} />
      ) : inquiries.length === 0 ? (
        <EmptyState title="Inbox clear" description="Hiring, custom project, and concierge inquiries appear here." />
      ) : (
        <>
          <div className="space-y-3">
            {inquiries.map((inq) => (
              <div key={inq.id} className="df-card space-y-3 p-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="text-sm font-bold text-[var(--text-primary)]">{inq.subject}</span>
                      <Badge tone={statusTone(inq.status)}>{inq.status_label}</Badge>
                      <Badge>{inq.type_label}</Badge>
                      {inq.hiring_role_label && <Badge tone="emerald">{inq.hiring_role_label}</Badge>}
                      {inq.engagement_model_label && <Badge tone="neutral">{inq.engagement_model_label}</Badge>}
                    </div>
                    <p className="mt-1 font-mono text-xs text-[var(--text-muted)]">
                      {inq.name} &lt;{inq.email}&gt; {inq.company ? `· ${inq.company}` : ''} · {formatDate(inq.created_at)}
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <ButtonLink
                      href={`mailto:${inq.email}?subject=${encodeURIComponent(`Re: ${inq.subject}`)}`}
                      variant="secondary"
                      size="sm"
                    >
                      <Mail className="h-3.5 w-3.5" /> Reply Email
                    </ButtonLink>
                    <select
                      value={inq.status}
                      aria-label={`Status for ${inq.subject}`}
                      onChange={(e) => void updateInquiry(inq.id, { status: e.target.value as ContactInquiryRecord['status'] })}
                      className="df-input w-28 py-1 text-xs"
                    >
                      <option value="new">New</option>
                      <option value="read">Read</option>
                      <option value="replied">Replied</option>
                      <option value="archived">Archived</option>
                    </select>
                    <Button
                      variant="danger"
                      size="sm"
                      aria-label={`Delete inquiry ${inq.subject}`}
                      onClick={() => setDeleteTarget(inq)}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  </div>
                </div>
                <p className="text-sm leading-relaxed whitespace-pre-line text-[var(--text-secondary)]">{inq.message}</p>

                <div className="flex flex-col gap-2 border-t border-[var(--border-hairline)] pt-3 sm:flex-row sm:items-center">
                  <input
                    value={noteDrafts[inq.id] ?? ''}
                    onChange={(e) => setNoteDrafts((prev) => ({ ...prev, [inq.id]: e.target.value }))}
                    placeholder="Private admin CRM notes (interview stage, rate, follow-up date)..."
                    aria-label={`Admin notes for ${inq.subject}`}
                    className="df-input flex-1 text-xs"
                  />
                  <Button
                    type="button"
                    size="sm"
                    variant="secondary"
                    loading={savingNoteId === inq.id}
                    onClick={() => void updateInquiry(inq.id, { admin_notes: noteDrafts[inq.id] ?? '' })}
                  >
                    <Save className="h-3.5 w-3.5" /> Save Note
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
        title="Delete inquiry?"
        description={deleteTarget ? `Permanently delete inquiry "${deleteTarget.subject}" from ${deleteTarget.name}?` : ''}
        confirmLabel="Delete Inquiry"
        loading={deleting}
        onConfirm={confirmDelete}
        onClose={() => !deleting && setDeleteTarget(null)}
      />
    </div>
  );
}

type SettingsSectionId = 'builder' | 'announcement' | 'brand' | 'cv' | 'commerce' | 'diagnostics';

const SETTINGS_NAV_GROUPS: Array<{
  category: string;
  items: Array<{
    id: SettingsSectionId;
    title: string;
    subtitle: string;
    icon: React.ComponentType<{ className?: string }>;
  }>;
}> = [
  {
    category: 'Experience & Design',
    items: [
      {
        id: 'builder',
        title: 'Website & Theme Builder',
        subtitle: '4 layouts · 6 color themes · sections',
        icon: Palette,
      },
      {
        id: 'announcement',
        title: 'Announcement Banner',
        subtitle: 'Public top bar message & CTA',
        icon: Megaphone,
      },
    ],
  },
  {
    category: 'Identity & Resume',
    items: [
      {
        id: 'brand',
        title: 'Brand & Availability',
        subtitle: 'Brand mark, hiring signal & SLA',
        icon: Globe,
      },
      {
        id: 'cv',
        title: 'Resume & 4-Mode CV',
        subtitle: 'PDF upload, external URL or web',
        icon: FileDown,
      },
    ],
  },
  {
    category: 'Commerce & Operations',
    items: [
      {
        id: 'commerce',
        title: 'Invoices & Tax Profile',
        subtitle: 'Currency, VAT bps & legal footer',
        icon: Receipt,
      },
      {
        id: 'diagnostics',
        title: 'Cron, Cache & Diagnostics',
        subtitle: 'Scheduler commands & health',
        icon: Server,
      },
    ],
  },
];

export function AdminSettingsPage() {
  useDocumentTitle('Website Builder & Platform Settings');
  const { refreshBootstrap, notify } = useApp();
  const [searchParams, setSearchParams] = useSearchParams();
  const rawTab = searchParams.get('section') as SettingsSectionId | null;
  const activeSection: SettingsSectionId =
    rawTab && ['builder', 'announcement', 'brand', 'cv', 'commerce', 'diagnostics'].includes(rawTab)
      ? rawTab
      : 'builder';

  const setActiveSection = (id: SettingsSectionId) => {
    setSearchParams({ section: id }, { replace: true });
  };

  const [form, setForm] = useState<AdminSettingsPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [flushing, setFlushing] = useState(false);
  const [uploadingCv, setUploadingCv] = useState(false);
  const [confirmRemoveCv, setConfirmRemoveCv] = useState(false);
  const [removingCv, setRemovingCv] = useState(false);

  const loadSettings = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<{ settings: AdminSettingsPayload }>('/admin/settings');
      setForm(res.settings);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load settings.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadSettings();
  }, [loadSettings]);

  if (loading) return <PageLoader label="Loading website builder & settings..." />;
  if (error || !form) return <Alert tone="danger" title="Could not load settings">{error ?? 'Unavailable.'}</Alert>;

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

  const handleFlushCache = async () => {
    setFlushing(true);
    try {
      const res = await api.post<{ message: string }>('/admin/cache/flush');
      notify(res.message);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Cache flush failed.', 'error');
    } finally {
      setFlushing(false);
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

  const confirmDeleteCv = async () => {
    setRemovingCv(true);
    try {
      const res = await api.delete<{ message: string }>('/admin/settings/cv');
      notify(res.message, 'info');
      setConfirmRemoveCv(false);
      await Promise.all([loadSettings(), refreshBootstrap()]);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not remove CV.', 'error');
    } finally {
      setRemovingCv(false);
    }
  };

  const allNavItems = SETTINGS_NAV_GROUPS.flatMap((g) => g.items);

  return (
    <div className="space-y-6">
      {/* Top Summary Banner */}
      <div className="df-card flex flex-wrap items-center justify-between gap-4 p-5 sm:p-6">
        <div className="flex items-start gap-3.5">
          <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent)]">
            <Settings className="h-5 w-5" />
          </span>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="text-xl font-bold tracking-tight text-[var(--text-primary)]">
                Website Builder &amp; Platform Settings
              </h1>
              <Badge tone="emerald">{form.appearance.layout_preset}</Badge>
              <Badge>{form.appearance.theme_preset}</Badge>
            </div>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">
              Switch landing page presets, dual-axis color themes, hero portrait visual, 4-mode CV delivery, and commerce billing defaults.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button type="button" variant="secondary" size="sm" loading={flushing} onClick={() => void handleFlushCache()}>
            <RefreshCcw className="h-3.5 w-3.5" /> Flush Content &amp; SEO Cache
          </Button>
        </div>
      </div>

      {/* Responsive < lg Horizontal Pill Rail */}
      <div className="no-scrollbar flex gap-1.5 overflow-x-auto pb-1 lg:hidden" role="tablist" aria-label="Settings sections">
        {allNavItems.map((item) => {
          const Icon = item.icon;
          const active = activeSection === item.id;
          return (
            <button
              key={item.id}
              type="button"
              role="tab"
              aria-selected={active}
              onClick={() => setActiveSection(item.id)}
              className={`inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs font-medium transition-colors ${
                active
                  ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)]'
              }`}
            >
              <Icon className="h-3.5 w-3.5 shrink-0" />
              {item.title}
            </button>
          );
        })}
      </div>

      {/* Two-Column Categorized Sub-Sidebar Workspace */}
      <div className="flex flex-col items-start gap-6 lg:flex-row">
        <aside className="hidden w-64 shrink-0 lg:sticky lg:top-20 lg:block">
          <div className="df-card space-y-5 p-3">
            {SETTINGS_NAV_GROUPS.map((group) => (
              <div key={group.category}>
                <p className="mb-1.5 px-2.5 text-[10px] font-bold tracking-widest uppercase text-[var(--text-muted)]">
                  {group.category}
                </p>
                <nav className="space-y-1" aria-label={group.category}>
                  {group.items.map((item) => {
                    const Icon = item.icon;
                    const active = activeSection === item.id;
                    return (
                      <button
                        key={item.id}
                        type="button"
                        aria-current={active ? 'page' : undefined}
                        onClick={() => setActiveSection(item.id)}
                        className={`relative flex w-full cursor-pointer items-start gap-2.5 rounded-lg px-3 py-2.5 text-left transition-colors ${
                          active
                            ? 'bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                            : 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
                        }`}
                      >
                        {active && (
                          <span className="absolute top-1.5 bottom-1.5 left-0 w-[3px] rounded-r-full bg-[var(--accent)]" />
                        )}
                        <Icon className={`mt-0.5 h-4 w-4 shrink-0 ${active ? 'text-[var(--accent)]' : 'text-[var(--text-muted)]'}`} />
                        <span className="min-w-0">
                          <span className="block truncate text-xs font-semibold text-[var(--text-primary)]">
                            {item.title}
                          </span>
                          <span className="block truncate text-[11px] text-[var(--text-muted)]">{item.subtitle}</span>
                        </span>
                      </button>
                    );
                  })}
                </nav>
              </div>
            ))}
          </div>
        </aside>

        {/* Fluid Right Content Canvas */}
        <div className="min-w-0 flex-1 space-y-6">
          {activeSection === 'builder' && (
            <WebsiteBuilderPanel
              initialAppearance={form.appearance}
              onSaved={async (saved) => {
                setForm((prev) => (prev ? { ...prev, appearance: saved } : prev));
                await refreshBootstrap();
              }}
            />
          )}

          {activeSection === 'announcement' && (
            <AnnouncementBannerPanel
              initial={form.announcement}
              onSaved={async (saved) => {
                setForm((prev) => (prev ? { ...prev, announcement: saved } : prev));
                await refreshBootstrap();
              }}
            />
          )}

          {activeSection === 'diagnostics' && <SystemDiagnosticsPanel />}

          {activeSection === 'cv' && (
            <div className="space-y-6">
              <div className="df-card space-y-4 p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h2 className="flex items-center gap-2 text-base font-bold text-[var(--text-primary)]">
                      <FileDown className="h-4 w-4 text-[var(--accent)]" /> Resume &amp; CV Manager
                    </h2>
                    <p className="mt-1 text-xs text-[var(--text-secondary)]">
                      Active CTA: <strong className="text-[var(--text-primary)]">{form.cv_action.label}</strong> ({form.cv_mode}) ·{' '}
                      {form.cv_downloads_count} tracked downloads
                    </p>
                  </div>
                  <div className="flex items-center gap-2">
                    {form.cv_mode === 'external' && form.cv_external_url && (
                      <ButtonLink href="/cv/download?preview=1" external variant="secondary" size="sm">
                        Test CV Link (Preview)
                      </ButtonLink>
                    )}
                    {form.has_uploaded_cv && (
                      <>
                        <ButtonLink href="/cv/download?preview=1" variant="secondary" size="sm">
                          Test PDF Download
                        </ButtonLink>
                        <Button variant="danger" size="sm" onClick={() => setConfirmRemoveCv(true)}>
                          Remove PDF
                        </Button>
                      </>
                    )}
                  </div>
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

              <form onSubmit={(e) => void handleSave(e)} className="df-card space-y-4 p-6">
                <h2 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
                  CV CTA Mode &amp; External Link
                </h2>
                <div className="grid gap-4 sm:grid-cols-2">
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
                <div className="flex justify-end border-t border-[var(--border-hairline)] pt-4">
                  <Button type="submit" variant="primary" loading={saving}>
                    <Save className="h-4 w-4" /> Save CV Mode
                  </Button>
                </div>
              </form>
            </div>
          )}

          {activeSection === 'brand' && (
            <form onSubmit={(e) => void handleSave(e)} className="df-card space-y-4 p-6">
              <h2 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
                Brand &amp; Hiring Availability
              </h2>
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
                  <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Timezone &amp; Response SLA</label>
                  <div className="grid grid-cols-2 gap-2">
                    <input value={form.timezone} onChange={(e) => setForm({ ...form, timezone: e.target.value })} className="df-input" />
                    <input value={form.response_sla} onChange={(e) => setForm({ ...form, response_sla: e.target.value })} className="df-input" />
                  </div>
                </div>
              </div>
              <div className="flex justify-end border-t border-[var(--border-hairline)] pt-4">
                <Button type="submit" variant="primary" loading={saving}>
                  <Save className="h-4 w-4" /> Save Brand &amp; Availability
                </Button>
              </div>
            </form>
          )}

          {activeSection === 'commerce' && (
            <form onSubmit={(e) => void handleSave(e)} className="df-card space-y-4 p-6">
              <h2 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
                Commerce &amp; Invoice Profile
              </h2>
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
              <div className="flex justify-end border-t border-[var(--border-hairline)] pt-4">
                <Button type="submit" variant="primary" loading={saving}>
                  <Save className="h-4 w-4" /> Save Commerce Profile
                </Button>
              </div>
            </form>
          )}
        </div>
      </div>

      <ConfirmDialog
        open={confirmRemoveCv}
        title="Remove uploaded PDF resume?"
        description="Delete the private CV PDF file from storage and revert public CV links to the interactive web Resume?"
        confirmLabel="Remove PDF"
        loading={removingCv}
        onConfirm={confirmDeleteCv}
        onClose={() => !removingCv && setConfirmRemoveCv(false)}
      />
    </div>
  );
}
