import React, { useEffect, useRef, useState } from 'react';

function prefersReducedMotion(): boolean {
  if (typeof window === 'undefined' || !window.matchMedia) return false;
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Hardware-accelerated GPU scroll-entry reveal (opacity + translateY only).
 * Uses IntersectionObserver, triggers once, and resolves immediately under
 * `prefers-reduced-motion: reduce`.
 */
export function ScrollReveal({
  children,
  delayMs = 0,
  className = '',
}: {
  children: React.ReactNode;
  delayMs?: number;
  className?: string;
}) {
  const ref = useRef<HTMLDivElement | null>(null);
  const [visible, setVisible] = useState<boolean>(() => prefersReducedMotion());

  useEffect(() => {
    if (visible) return;
    const node = ref.current;
    if (!node || typeof IntersectionObserver === 'undefined') {
      setVisible(true);
      return;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          setVisible(true);
          observer.disconnect();
        }
      },
      { threshold: 0.08, rootMargin: '0px 0px -28px 0px' },
    );

    observer.observe(node);
    return () => observer.disconnect();
  }, [visible]);

  return (
    <div
      ref={ref}
      className={className}
      style={{
        opacity: visible ? 1 : 0,
        transform: visible ? 'translate3d(0, 0, 0)' : 'translate3d(0, 12px, 0)',
        transition: `opacity 480ms var(--ease-out) ${delayMs}ms, transform 480ms var(--ease-out) ${delayMs}ms`,
      }}
    >
      {children}
    </div>
  );
}

/**
 * Smooth cubic ease-out number counter for executive KPI telemetry (e.g. "15+", "60M+").
 * Parses numeric prefix cleanly and preserves unit/suffix without layout jitter (`tabular-nums`).
 */
export function AnimatedCounter({ value, className = '' }: { value: string; className?: string }) {
  const ref = useRef<HTMLSpanElement | null>(null);
  const match = value.match(/^(\d+(?:\.\d+)?)(.*)$/);
  const numericTarget = match ? Number(match[1]) : null;
  const suffix = match ? (match[2] ?? '') : '';

  const [display, setDisplay] = useState<string>(value);
  const animatedRef = useRef(false);

  useEffect(() => {
    if (numericTarget === null || Number.isNaN(numericTarget) || prefersReducedMotion()) {
      setDisplay(value);
      return;
    }

    const node = ref.current;
    if (!node || typeof IntersectionObserver === 'undefined') {
      setDisplay(value);
      return;
    }

    const runAnimation = () => {
      if (animatedRef.current) return;
      animatedRef.current = true;
      const durationMs = 760;
      const start = performance.now();
      const decimals = match?.[1]?.includes('.') ? (match[1].split('.')[1]?.length ?? 0) : 0;

      const tick = (now: number) => {
        const progress = Math.min(1, (now - start) / durationMs);
        const eased = 1 - Math.pow(1 - progress, 3);
        const current = numericTarget * eased;
        const formatted = decimals > 0 ? current.toFixed(decimals) : String(Math.round(current));
        setDisplay(`${formatted}${suffix}`);
        if (progress < 1) {
          window.requestAnimationFrame(tick);
        } else {
          setDisplay(value);
        }
      };

      window.requestAnimationFrame(tick);
    };

    const observer = new IntersectionObserver(
      (entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
          runAnimation();
          observer.disconnect();
        }
      },
      { threshold: 0.25 },
    );

    observer.observe(node);
    return () => observer.disconnect();
  }, [numericTarget, suffix, value]);

  return (
    <span ref={ref} className={`tabular-nums ${className}`}>
      {display}
    </span>
  );
}

/**
 * Tactile real-time telemetry indicator with GPU-only pulse ring.
 */
export function LivePulseDot({ color = 'var(--accent)', size = 'sm' }: { color?: string; size?: 'sm' | 'md' }) {
  const dim = size === 'md' ? 'h-2.5 w-2.5' : 'h-2 w-2';
  return (
    <span className={`relative inline-flex ${dim} shrink-0 items-center justify-center`} aria-hidden="true">
      <span
        className="df-pulse-ring absolute inset-0 rounded-full"
        style={{ backgroundColor: color }}
      />
      <span className={`relative ${dim} rounded-full`} style={{ backgroundColor: color }} />
    </span>
  );
}
