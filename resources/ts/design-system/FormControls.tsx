import React, { useState } from 'react';
import { Eye, EyeOff } from 'lucide-react';

export function Field({
  label,
  htmlFor,
  hint,
  error,
  action,
  children,
}: {
  label: string;
  htmlFor?: string;
  hint?: string;
  error?: string;
  action?: React.ReactNode;
  children: React.ReactNode;
}) {
  return (
    <div>
      <div className="mb-1 flex items-center justify-between gap-2">
        <label htmlFor={htmlFor} className="block text-xs font-medium text-[var(--text-secondary)]">
          {label}
        </label>
        {action}
      </div>
      {children}
      {error ? (
        <p role="alert" className="mt-1 text-xs font-medium text-[var(--danger-ink)]">
          {error}
        </p>
      ) : (
        hint && <p className="mt-1 text-[11px] text-[var(--text-muted)]">{hint}</p>
      )}
    </div>
  );
}

export function passwordScore(value: string): { score: 0 | 1 | 2 | 3 | 4; label: string; color: string } {
  if (!value) return { score: 0, label: '', color: 'var(--border-hairline)' };
  let pts = 0;
  if (value.length >= 8) pts++;
  if (value.length >= 12) pts++;
  if (/[a-z]/.test(value) && /[A-Z]/.test(value)) pts++;
  if (/[0-9]/.test(value) && /[^A-Za-z0-9]/.test(value)) pts++;

  const levels = [
    { label: 'Weak', color: 'var(--danger-ink)' },
    { label: 'Fair', color: 'var(--amber-ink)' },
    { label: 'Good', color: 'var(--accent)' },
    { label: 'Strong', color: 'var(--accent)' },
  ] as const;

  const idx = Math.max(0, Math.min(3, pts - 1));
  const picked = levels[idx] ?? levels[0];
  return { score: Math.min(4, Math.max(1, pts)) as 1 | 2 | 3 | 4, label: picked.label, color: picked.color };
}

export function PasswordInput({
  showStrength = false,
  className = '',
  value = '',
  ...props
}: React.InputHTMLAttributes<HTMLInputElement> & { showStrength?: boolean }) {
  const [visible, setVisible] = useState(false);
  const strength = showStrength ? passwordScore(String(value)) : null;

  return (
    <div>
      <div className="relative">
        <input
          {...props}
          type={visible ? 'text' : 'password'}
          value={value}
          className={`df-input pr-10 ${className}`}
        />
        <button
          type="button"
          onClick={() => setVisible((v) => !v)}
          aria-label={visible ? 'Hide password' : 'Show password'}
          className="absolute top-1/2 right-2.5 -translate-y-1/2 cursor-pointer rounded p-1 text-[var(--text-muted)] hover:text-[var(--text-primary)]"
        >
          {visible ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
        </button>
      </div>
      {strength && strength.score > 0 && (
        <div className="mt-1.5 flex items-center gap-2">
          <div className="flex flex-1 gap-1">
            {[1, 2, 3, 4].map((step) => (
              <span
                key={step}
                className="h-1 flex-1 rounded-full transition-colors"
                style={{
                  backgroundColor: step <= strength.score ? strength.color : 'var(--border-hairline)',
                }}
              />
            ))}
          </div>
          <span className="font-mono text-[10px] font-medium" style={{ color: strength.color }}>
            {strength.label}
          </span>
        </div>
      )}
    </div>
  );
}
