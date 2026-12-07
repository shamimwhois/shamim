import React, { useState } from 'react';
import { Link, type LinkProps } from 'react-router-dom';
import { AlertTriangle, Check, CheckCircle2, Copy, Info, Loader2 } from 'lucide-react';

export type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger';
export type ButtonSize = 'sm' | 'md' | 'lg';

export function buttonClasses(
  variant: ButtonVariant = 'primary',
  size: ButtonSize = 'md',
  className = '',
): string {
  const sizes = { sm: 'px-3 py-1.5 text-xs', md: 'px-4 py-2 text-sm', lg: 'px-5 py-2.5 text-sm' }[size];
  const variants = {
    primary: 'bg-[var(--accent)] text-[var(--accent-fg)] hover:bg-[var(--accent-hover)] font-semibold',
    secondary:
      'border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-primary)] hover:border-[var(--border-strong)] hover:bg-[var(--bg-subtle)]',
    ghost: 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]',
    danger: 'border border-red-500/30 bg-[var(--danger-soft)] text-[var(--danger-ink)] hover:bg-red-500/20',
  }[variant];

  const display = /\bhidden\b/.test(className) ? '' : 'inline-flex';

  return `${display} cursor-pointer items-center justify-center gap-2 whitespace-nowrap rounded-lg font-medium transition-[background-color,border-color,color,transform] duration-150 ease-out active:scale-[0.97] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent)] disabled:cursor-not-allowed disabled:opacity-55 ${sizes} ${variants} ${className}`.trim();
}

export function Button({
  variant = 'primary',
  size = 'md',
  loading = false,
  className = '',
  children,
  disabled,
  ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement> & {
  variant?: ButtonVariant;
  size?: ButtonSize;
  loading?: boolean;
}) {
  return (
    <button
      className={buttonClasses(variant, size, className)}
      disabled={disabled || loading}
      {...props}
    >
      {loading && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
      {children}
    </button>
  );
}

/**
 * Accessible link styled identically to `<Button>` — eliminates invalid nested `<a><button>` HTML.
 */
export function ButtonLink({
  to,
  href,
  external = false,
  variant = 'primary',
  size = 'md',
  className = '',
  children,
  onClick,
  state,
  ariaLabel,
}: {
  to?: LinkProps['to'];
  href?: string;
  external?: boolean;
  variant?: ButtonVariant;
  size?: ButtonSize;
  className?: string;
  children: React.ReactNode;
  onClick?: () => void;
  state?: unknown;
  ariaLabel?: string;
}) {
  const cls = buttonClasses(variant, size, className);

  if (to !== undefined) {
    return (
      <Link to={to} state={state} onClick={onClick} aria-label={ariaLabel} className={cls}>
        {children}
      </Link>
    );
  }

  return (
    <a
      href={href ?? '#'}
      target={external ? '_blank' : undefined}
      rel={external ? 'noopener noreferrer' : undefined}
      onClick={onClick}
      aria-label={ariaLabel}
      className={cls}
    >
      {children}
    </a>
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
    emerald: 'bg-[var(--accent-soft)] text-[var(--accent-ink)] border-[var(--accent-border)]',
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
  icon,
  tone = 'neutral',
}: {
  label: string;
  value: React.ReactNode;
  sub?: string;
  hint?: string;
  icon?: React.ReactNode;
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
    <div className="df-card min-w-0 overflow-hidden p-4 transition-[border-color,box-shadow] duration-150 hover:border-[var(--border-strong)] sm:p-5">
      <div className="flex items-start justify-between gap-2">
        <p className="text-xs font-medium text-[var(--text-muted)]">{label}</p>
        {icon && (
          <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]">
            {icon}
          </span>
        )}
      </div>
      <p className={`mt-2 font-mono text-2xl font-bold tracking-tight tabular-nums ${valueTone}`}>{value}</p>
      {caption && <p className="mt-1.5 text-xs leading-snug text-[var(--text-secondary)]">{caption}</p>}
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
    try {
      if (navigator.clipboard?.writeText) {
        await navigator.clipboard.writeText(text);
      } else {
        const area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        document.execCommand('copy');
        document.body.removeChild(area);
      }
      setCopied(true);
      window.setTimeout(() => setCopied(false), 1800);
    } catch {
      // Fallback ignored silently if browser blocks clipboard in insecure context
    }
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
  icon,
  title,
  description,
  action,
  as = 'h2',
}: {
  eyebrow?: string;
  icon?: React.ReactNode;
  title: string;
  description?: string;
  action?: React.ReactNode;
  as?: 'h1' | 'h2';
}) {
  const Heading = as;
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
      <div className="min-w-0 flex-1 basis-[min(100%,24rem)]">
        {eyebrow && (
          <p className="mb-1.5 inline-flex items-center gap-1.5 font-mono text-xs font-medium tracking-wider uppercase text-[var(--accent)]">
            {icon && <span className="inline-flex shrink-0 text-[var(--accent)]">{icon}</span>}
            <span>{eyebrow}</span>
          </p>
        )}
        <Heading className="text-balance break-words text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-3xl">
          {title}
        </Heading>
        {description && (
          <p className="mt-1.5 max-w-2xl text-sm leading-relaxed text-[var(--text-secondary)]">{description}</p>
        )}
      </div>
      {action && <div className="flex min-w-0 max-w-full flex-wrap items-center gap-2">{action}</div>}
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
    case 'ai_active':
    case 'resolved':
      return 'emerald';
    case 'pending':
    case 'processing':
    case 'submitted':
    case 'pending_review':
    case 'initiated':
    case 'new':
    case 'draft':
    case 'awaiting_permission':
    case 'awaiting_handoff_permission':
    case 'human_handoff':
      return 'amber';
    case 'failed':
    case 'rejected':
    case 'cancelled':
    case 'refunded':
    case 'revoked':
    case 'suspended':
      return 'danger';
    default:
      return 'neutral';
  }
}
