import React, { useState } from 'react';
import { AlertTriangle, Check, CheckCircle2, Copy, Info, Loader2 } from 'lucide-react';

export function Button({
  variant = 'primary',
  size = 'md',
  loading = false,
  className = '',
  children,
  disabled,
  ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: 'primary' | 'secondary' | 'ghost' | 'danger';
  size?: 'sm' | 'md' | 'lg';
  loading?: boolean;
}) {
  const sizes = { sm: 'px-3 py-1.5 text-xs', md: 'px-4 py-2 text-sm', lg: 'px-5 py-2.5 text-sm' }[size];
  const variants = {
    primary: 'bg-[var(--accent)] text-white hover:bg-[var(--accent-hover)] dark:text-slate-950 font-semibold',
    secondary:
      'border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-primary)] hover:border-[var(--border-strong)] hover:bg-[var(--bg-subtle)]',
    ghost: 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]',
    danger: 'border border-red-500/30 bg-[var(--danger-soft)] text-[var(--danger-ink)] hover:bg-red-500/20',
  }[variant];

  return (
    <button
      className={`inline-flex cursor-pointer items-center justify-center gap-2 rounded-lg font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)] disabled:cursor-not-allowed disabled:opacity-55 ${sizes} ${variants} ${className}`}
      disabled={disabled || loading}
      {...props}
    >
      {loading && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
      {children}
    </button>
  );
}

export function Badge({
  tone = 'neutral',
  className = '',
  children,
}: {
  tone?: 'neutral' | 'emerald' | 'amber' | 'danger';
  className?: string;
  children: React.ReactNode;
}) {
  const styles = {
    neutral: 'bg-[var(--bg-subtle)] text-[var(--text-secondary)] border-[var(--border-hairline)]',
    emerald: 'bg-[var(--accent-soft)] text-[var(--accent-ink)] border-emerald-500/25',
    amber: 'bg-[var(--amber-soft)] text-[var(--amber-ink)] border-amber-500/25',
    danger: 'bg-[var(--danger-soft)] text-[var(--danger-ink)] border-red-500/25',
  }[tone];

  return (
    <span
      className={`inline-flex items-center gap-1 rounded-md border px-2 py-0.5 font-mono text-[11px] font-medium ${styles} ${className}`}
    >
      {children}
    </span>
  );
}

export function StatCard({
  label,
  value,
  sub,
  hint,
  tone = 'neutral',
}: {
  label: string;
  value: React.ReactNode;
  sub?: string;
  hint?: string;
  tone?: 'neutral' | 'emerald' | 'amber' | 'danger';
}) {
  const caption = hint ?? sub;
  const valueTone = {
    neutral: 'text-[var(--text-primary)]',
    emerald: 'text-[var(--accent)]',
    amber: 'text-[var(--amber-ink)]',
    danger: 'text-[var(--danger-ink)]',
  }[tone];

  return (
    <div className="df-card p-5">
      <p className="font-mono text-[11px] uppercase tracking-wider text-[var(--text-muted)]">{label}</p>
      <p className={`mt-2 font-mono text-2xl font-bold ${valueTone}`}>{value}</p>
      {caption && <p className="mt-1 text-xs text-[var(--text-secondary)]">{caption}</p>}
    </div>
  );
}

export function Alert({
  tone = 'info',
  title,
  children,
  className = '',
}: {
  tone?: 'info' | 'success' | 'warning' | 'danger';
  title?: string;
  children: React.ReactNode;
  className?: string;
}) {
  const map = {
    info: { box: 'border-[var(--border-strong)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]', Icon: Info },
    success: { box: 'border-emerald-500/30 bg-[var(--accent-soft)] text-[var(--accent-ink)]', Icon: CheckCircle2 },
    warning: { box: 'border-amber-500/30 bg-[var(--amber-soft)] text-[var(--amber-ink)]', Icon: AlertTriangle },
    danger: { box: 'border-red-500/30 bg-[var(--danger-soft)] text-[var(--danger-ink)]', Icon: AlertTriangle },
  }[tone];
  const Icon = map.Icon;

  return (
    <div role="status" className={`flex items-start gap-2.5 rounded-lg border p-3.5 text-xs leading-relaxed ${map.box} ${className}`}>
      <Icon className="mt-0.5 h-4 w-4 shrink-0" />
      <div className="min-w-0 flex-1">
        {title && <p className="mb-0.5 font-semibold">{title}</p>}
        <div>{children}</div>
      </div>
    </div>
  );
}

export function CopyButton({ text, label = 'Copy', className = '' }: { text: string; label?: string; className?: string }) {
  const [copied, setCopied] = useState(false);

  const handleCopy = async () => {
    await navigator.clipboard.writeText(text);
    setCopied(true);
    window.setTimeout(() => setCopied(false), 1800);
  };

  return (
    <Button type="button" variant="secondary" size="sm" className={className} onClick={() => void handleCopy()}>
      {copied ? <Check className="h-3.5 w-3.5 text-[var(--accent)]" /> : <Copy className="h-3.5 w-3.5" />}
      {copied ? 'Copied' : label}
    </Button>
  );
}

export function SectionHeader({
  eyebrow,
  title,
  description,
  action,
}: {
  eyebrow?: string;
  title: string;
  description?: string;
  action?: React.ReactNode;
}) {
  return (
    <div className="mb-6 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
      <div>
        {eyebrow && (
          <p className="mb-1.5 font-mono text-xs font-medium tracking-wider uppercase text-[var(--accent)]">{eyebrow}</p>
        )}
        <h2 className="text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-3xl">{title}</h2>
        {description && <p className="mt-1.5 max-w-2xl text-sm text-[var(--text-secondary)]">{description}</p>}
      </div>
      {action && <div className="shrink-0">{action}</div>}
    </div>
  );
}

export function EmptyState({
  title,
  description,
  action,
}: {
  title: string;
  description: string;
  action?: React.ReactNode;
}) {
  return (
    <div className="df-card flex flex-col items-center justify-center px-6 py-14 text-center">
      <h3 className="text-base font-semibold text-[var(--text-primary)]">{title}</h3>
      <p className="mt-1.5 max-w-md text-sm text-[var(--text-secondary)]">{description}</p>
      {action && <div className="mt-5">{action}</div>}
    </div>
  );
}

export function PageLoader({ label = 'Loading...' }: { label?: string }) {
  return (
    <div className="flex min-h-[42vh] flex-col items-center justify-center gap-3 text-sm text-[var(--text-muted)]">
      <Loader2 className="h-5 w-5 animate-spin text-[var(--accent)]" />
      <span className="font-mono text-xs">{label}</span>
    </div>
  );
}

export function formatDate(iso: string | null | undefined): string {
  if (!iso) return '—';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '—';
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

export function statusTone(status: string): 'neutral' | 'emerald' | 'amber' | 'danger' {
  switch (status) {
    case 'published':
    case 'approved':
    case 'paid':
    case 'succeeded':
    case 'active':
    case 'replied':
      return 'emerald';
    case 'pending':
    case 'processing':
    case 'submitted':
    case 'pending_review':
    case 'initiated':
    case 'new':
    case 'draft':
      return 'amber';
    case 'failed':
    case 'rejected':
    case 'cancelled':
    case 'refunded':
    case 'revoked':
      return 'danger';
    default:
      return 'neutral';
  }
}
