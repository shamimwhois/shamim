import { CreditCard, FileText, KeyRound, Package } from 'lucide-react';
import { Badge, ButtonLink, CopyButton, Modal, formatDate, statusTone } from '@/design-system';
import type { OrderRecord } from '@/types/api';

export function OrderDetailDrawer({
  order,
  onClose,
}: {
  order: OrderRecord | null;
  onClose: () => void;
}) {
  if (!order) return null;

  return (
    <Modal open={order !== null} onClose={onClose} title={`Order ${order.order_number}`} maxWidth="2xl">
      <div className="space-y-5 text-sm">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-hairline)] pb-4">
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone={statusTone(order.status)}>{order.status_label}</Badge>
            <Badge>{order.invoice_number}</Badge>
            <Badge>{order.purchase_flow}</Badge>
          </div>
          <div className="flex items-center gap-2">
            <ButtonLink href={order.invoice_url} external variant="secondary" size="sm">
              <FileText className="h-3.5 w-3.5" /> Printable Invoice
            </ButtonLink>
          </div>
        </div>

        <div className="grid gap-4 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/55 p-4 text-xs sm:grid-cols-2">
          <div>
            <p className="font-mono text-[10px] uppercase text-[var(--text-muted)]">Billing Contact</p>
            <p className="mt-1 font-semibold text-[var(--text-primary)]">{order.billing_name}</p>
            <p className="font-mono text-[var(--text-secondary)]">{order.billing_email}</p>
            {order.billing_company && <p className="mt-0.5 text-[var(--text-secondary)]">{order.billing_company}</p>}
            {order.billing_address && <p className="mt-0.5 text-[var(--text-muted)]">{order.billing_address}</p>}
          </div>
          <div className="space-y-1 font-mono">
            <p className="text-[10px] uppercase text-[var(--text-muted)]">Ledger Dates</p>
            <p>Created: {formatDate(order.created_at)}</p>
            {order.paid_at && <p className="text-[var(--accent)]">Paid: {formatDate(order.paid_at)}</p>}
            {order.refunded_at && <p className="text-[var(--danger-ink)]">Refunded: {formatDate(order.refunded_at)}</p>}
            {order.cancelled_at && <p className="text-[var(--danger-ink)]">Cancelled: {formatDate(order.cancelled_at)}</p>}
          </div>
        </div>

        {order.notes && (
          <div className="rounded-lg border border-[var(--border-hairline)] p-3 text-xs text-[var(--text-secondary)]">
            <span className="font-semibold text-[var(--text-primary)]">Notes: </span>
            {order.notes}
          </div>
        )}

        <div>
          <h4 className="mb-2 flex items-center gap-1.5 font-mono text-xs font-semibold uppercase text-[var(--text-muted)]">
            <Package className="h-3.5 w-3.5 text-[var(--accent)]" /> Line Items ({order.items.length})
          </h4>
          <div className="divide-y divide-[var(--border-hairline)] rounded-lg border border-[var(--border-hairline)]">
            {order.items.map((item) => (
              <div key={item.id} className="flex items-center justify-between px-3.5 py-2.5 text-xs">
                <div>
                  <p className="font-semibold text-[var(--text-primary)]">{item.product_name}</p>
                  <p className="font-mono text-[var(--text-muted)]">
                    v{item.product_version} · {item.license_type} · qty {item.quantity}
                  </p>
                </div>
                <span className="font-mono font-semibold text-[var(--text-primary)]">{item.formatted_line_total}</span>
              </div>
            ))}
          </div>
          <div className="mt-2.5 flex justify-end gap-6 font-mono text-xs text-[var(--text-secondary)]">
            <span>Subtotal: {order.formatted_subtotal}</span>
            <span>Tax: {order.formatted_tax}</span>
            <strong className="text-[var(--text-primary)]">Total: {order.formatted_total}</strong>
          </div>
        </div>

        {order.payments.length > 0 && (
          <div>
            <h4 className="mb-2 flex items-center gap-1.5 font-mono text-xs font-semibold uppercase text-[var(--text-muted)]">
              <CreditCard className="h-3.5 w-3.5 text-[var(--accent)]" /> Payment Attempts ({order.payments.length})
            </h4>
            <div className="space-y-2">
              {order.payments.map((pay) => (
                <div key={pay.id} className="rounded-lg border border-[var(--border-hairline)] p-3 text-xs">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                      <span className="font-mono font-semibold uppercase">{pay.gateway_driver}</span>
                      <Badge tone={statusTone(pay.status)}>{pay.status_label}</Badge>
                      <Badge>{pay.mode}</Badge>
                    </div>
                    <span className="font-mono font-semibold">{pay.formatted_amount}</span>
                  </div>
                  {pay.provider_reference && (
                    <p className="mt-1 font-mono text-[11px] text-[var(--text-muted)]">Ref: {pay.provider_reference}</p>
                  )}
                  {pay.manual_reference && (
                    <p className="mt-1 font-mono text-[11px] text-[var(--amber-ink)]">
                      Manual Ref: {pay.manual_reference} · Sender: {pay.manual_sender}
                    </p>
                  )}
                  {pay.failure_reason && (
                    <p className="mt-1 text-[11px] text-[var(--danger-ink)]">Reason: {pay.failure_reason}</p>
                  )}
                </div>
              ))}
            </div>
          </div>
        )}

        {order.entitlements.length > 0 && (
          <div>
            <h4 className="mb-2 flex items-center gap-1.5 font-mono text-xs font-semibold uppercase text-[var(--text-muted)]">
              <KeyRound className="h-3.5 w-3.5 text-[var(--accent)]" /> License Entitlements ({order.entitlements.length})
            </h4>
            <div className="space-y-2">
              {order.entitlements.map((ent) => (
                <div key={ent.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 px-3 py-2 text-xs">
                  <div>
                    <p className="font-semibold text-[var(--text-primary)]">{ent.product_name}</p>
                    <code className="font-mono text-[11px] text-[var(--text-muted)]">{ent.license_key}</code>
                  </div>
                  <div className="flex items-center gap-2">
                    <Badge tone={statusTone(ent.status)}>{ent.status}</Badge>
                    <CopyButton text={ent.license_key} label="Key" />
                  </div>
                </div>
              ))}
            </div>
          </div>
        )}
      </div>
    </Modal>
  );
}
