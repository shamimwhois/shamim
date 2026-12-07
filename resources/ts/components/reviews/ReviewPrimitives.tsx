import { useState } from 'react';
import { Link } from 'react-router-dom';
import {
  BadgeCheck,
  CheckCircle2,
  MapPin,
  MessageSquareQuote,
  Sparkles,
  Star,
  ThumbsUp,
  TrendingUp,
} from 'lucide-react';
import { Badge, formatDate } from '@/design-system';
import type { CustomerReviewItem, CustomerReviewSummary, ReviewServiceCategory } from '@/types/api';

export const REVIEW_CATEGORY_OPTIONS: Array<{ value: ReviewServiceCategory; label: string }> = [
  { value: 'architecture', label: 'System Architecture' },
  { value: 'custom_build', label: 'Custom Build & SaaS' },
  { value: 'marketplace_package', label: 'Marketplace Package' },
  { value: 'security_audit', label: 'Security & Performance' },
  { value: 'consultation', label: 'Technical Advisory' },
  { value: 'support', label: 'AI & Live Support' },
];

const RATING_LABELS: Record<number, string> = {
  1: 'Needs improvement',
  2: 'Below expectations',
  3: 'Good experience',
  4: 'Great delivery',
  5: 'Exceptional craft',
};

export function StarRatingDisplay({
  rating,
  size = 'sm',
  showNumeric = false,
}: {
  rating: number;
  size?: 'xs' | 'sm' | 'md' | 'lg';
  showNumeric?: boolean;
}) {
  const iconCls =
    size === 'xs'
      ? 'h-3 w-3'
      : size === 'md'
        ? 'h-4 w-4'
        : size === 'lg'
          ? 'h-5 w-5'
          : 'h-3.5 w-3.5';

  const rounded = Math.round(rating);

  return (
    <span className="inline-flex items-center gap-0.5" aria-label={`Rated ${rating} out of 5 stars`}>
      {[1, 2, 3, 4, 5].map((star) => {
        const filled = star <= rounded;
        return (
          <Star
            key={star}
            className={`${iconCls} ${
              filled
                ? 'fill-amber-400 text-amber-400'
                : 'fill-transparent text-[var(--border-strong)]'
            }`}
            aria-hidden="true"
          />
        );
      })}
      {showNumeric && (
        <span className="ml-1 font-mono text-xs font-semibold tabular-nums text-[var(--text-primary)]">
          {rating.toFixed(1)}
        </span>
      )}
    </span>
  );
}

export function StarRatingInput({
  value,
  onChange,
  label = 'Overall satisfaction',
  size = 'md',
}: {
  value: number;
  onChange: (next: number) => void;
  label?: string;
  size?: 'sm' | 'md';
}) {
  const [hover, setHover] = useState<number>(0);
  const active = hover || value;
  const iconCls = size === 'sm' ? 'h-4 w-4' : 'h-6 w-6';

  return (
    <div className="flex flex-wrap items-center gap-2">
      <div
        className="inline-flex items-center gap-1"
        role="radiogroup"
        aria-label={label}
        onMouseLeave={() => setHover(0)}
      >
        {[1, 2, 3, 4, 5].map((star) => {
          const filled = star <= active;
          return (
            <button
              key={star}
              type="button"
              role="radio"
              aria-checked={value === star}
              aria-label={`${star} out of 5 stars — ${RATING_LABELS[star]}`}
              onMouseEnter={() => setHover(star)}
              onClick={() => onChange(star)}
              className="inline-flex min-h-9 min-w-9 cursor-pointer items-center justify-center rounded-lg transition-transform hover:scale-110 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[var(--accent)]"
            >
              <Star
                className={`${iconCls} transition-colors ${
                  filled
                    ? 'fill-amber-400 text-amber-400'
                    : 'fill-transparent text-[var(--border-strong)] hover:text-amber-400/70'
                }`}
              />
            </button>
          );
        })}
      </div>
      <span className="font-mono text-xs font-medium text-[var(--text-secondary)]">
        {active > 0 ? `${active}.0 · ${RATING_LABELS[active]}` : 'Select rating'}
      </span>
    </div>
  );
}

export function RatingDistributionBars({ summary }: { summary: CustomerReviewSummary }) {
  const total = Math.max(1, summary.total_reviews);

  return (
    <div className="space-y-1.5">
      {[5, 4, 3, 2, 1].map((star) => {
        const count = Number(summary.distribution[String(star)] ?? 0);
        const pct = summary.total_reviews > 0 ? Math.round((count / total) * 100) : 0;
        return (
          <div key={star} className="flex items-center gap-2.5 text-xs">
            <span className="inline-flex w-8 shrink-0 items-center justify-end gap-0.5 font-mono text-[11px] font-medium tabular-nums text-[var(--text-secondary)]">
              {star}
              <Star className="h-2.5 w-2.5 fill-amber-400 text-amber-400" aria-hidden="true" />
            </span>
            <div className="h-2 flex-1 overflow-hidden rounded-full bg-[var(--bg-subtle)]">
              <div
                className="h-full rounded-full bg-[var(--accent)] transition-[width] duration-500 ease-out"
                style={{ width: `${pct}%` }}
              />
            </div>
            <span className="w-10 shrink-0 text-right font-mono text-[11px] tabular-nums text-[var(--text-muted)]">
              {pct}%
            </span>
          </div>
        );
      })}
    </div>
  );
}

export function ReviewCard({
  review,
  onToggleHelpful,
  helpfulBusy = false,
}: {
  review: CustomerReviewItem;
  onToggleHelpful?: (publicId: string) => void;
  helpfulBusy?: boolean;
}) {
  return (
    <article className="df-card flex h-full flex-col justify-between p-5 transition-colors hover:border-[var(--border-strong)] sm:p-6">
      <div>
        {/* Top Row: Stars + Verification + Category */}
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <StarRatingDisplay rating={review.rating} size="sm" showNumeric />
            {review.would_recommend && (
              <span className="inline-flex items-center gap-1 font-mono text-[10px] font-medium text-[var(--accent-ink)]">
                <CheckCircle2 className="h-3 w-3 text-[var(--accent)]" /> Recommends
              </span>
            )}
          </div>
          <div className="flex flex-wrap items-center gap-1.5">
            {review.is_verified && (
              <Badge tone="emerald">
                <BadgeCheck className="h-3 w-3" /> {review.verification_label ?? 'Verified Client'}
              </Badge>
            )}
            <Badge tone="neutral">{review.service_category_label}</Badge>
          </div>
        </div>

        {/* Measurable Outcome Pill */}
        {review.outcome_highlight && (
          <div className="mt-3 inline-flex max-w-full items-start gap-1.5 rounded-md border border-[var(--accent-border)] bg-[var(--accent-soft)] px-2.5 py-1 font-mono text-[11px] font-medium leading-snug text-[var(--accent-ink)]">
            <TrendingUp className="mt-0.5 h-3.5 w-3.5 shrink-0 text-[var(--accent)]" />
            <span className="whitespace-normal">{review.outcome_highlight}</span>
          </div>
        )}

        {/* Headline & Body */}
        <h3 className="mt-3.5 text-base font-bold leading-snug tracking-tight text-[var(--text-primary)]">
          “{review.headline}”
        </h3>
        <p className="mt-2 text-sm leading-relaxed text-[var(--text-secondary)]">
          {review.body}
        </p>

        {/* Sub-rating micro pills if present */}
        {(review.quality_rating || review.communication_rating || review.timeliness_rating) && (
          <div className="mt-3.5 flex flex-wrap gap-1.5">
            {review.quality_rating && (
              <span className="rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2 py-0.5 font-mono text-[10px] tabular-nums text-[var(--text-secondary)]">
                Quality {review.quality_rating}/5
              </span>
            )}
            {review.communication_rating && (
              <span className="rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2 py-0.5 font-mono text-[10px] tabular-nums text-[var(--text-secondary)]">
                Communication {review.communication_rating}/5
              </span>
            )}
            {review.timeliness_rating && (
              <span className="rounded-md border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-2 py-0.5 font-mono text-[10px] tabular-nums text-[var(--text-secondary)]">
                Delivery {review.timeliness_rating}/5
              </span>
            )}
          </div>
        )}

        {/* Linked Project / Package */}
        {(review.project_title || review.product) && (
          <div className="mt-3 text-xs text-[var(--text-muted)]">
            <span className="font-mono text-[10px] uppercase tracking-wider">Engagement: </span>
            {review.product ? (
              <Link
                to={`/marketplace/${review.product.slug}`}
                className="font-medium text-[var(--accent)] hover:underline"
              >
                {review.product.name}
              </Link>
            ) : (
              <span className="font-medium text-[var(--text-secondary)]">{review.project_title}</span>
            )}
          </div>
        )}

        {/* Founder Public Reply */}
        {review.admin_reply && (
          <div className="mt-4 rounded-lg border-l-2 border-[var(--accent)] bg-[var(--bg-subtle)] px-3.5 py-2.5">
            <div className="flex items-center justify-between gap-2">
              <span className="inline-flex items-center gap-1 font-mono text-[10px] font-semibold uppercase tracking-wider text-[var(--accent-ink)]">
                <MessageSquareQuote className="h-3 w-3 text-[var(--accent)]" /> Shamim Hossain · Founder Reply
              </span>
              {review.admin_replied_at && (
                <span className="font-mono text-[10px] text-[var(--text-muted)]">
                  {formatDate(review.admin_replied_at)}
                </span>
              )}
            </div>
            <p className="mt-1 text-xs leading-relaxed text-[var(--text-secondary)]">{review.admin_reply}</p>
          </div>
        )}
      </div>

      {/* Footer: Client Identity + Helpful Vote */}
      <div className="mt-5 flex items-center justify-between gap-3 border-t border-[var(--border-hairline)] pt-4">
        <div className="flex min-w-0 items-center gap-2.5">
          <div
            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-[var(--accent-border)] bg-[var(--accent-soft)] font-mono text-xs font-bold text-[var(--accent-ink)]"
            aria-hidden="true"
          >
            {review.reviewer_initials}
          </div>
          <div className="min-w-0">
            <p className="truncate text-sm font-semibold text-[var(--text-primary)]">{review.reviewer_name}</p>
            <p className="truncate text-xs text-[var(--text-muted)]">
              {[review.reviewer_role, review.reviewer_company].filter(Boolean).join(' · ') || 'Verified Client'}
            </p>
            {(review.reviewer_location || review.published_at) && (
              <p className="mt-0.5 flex items-center gap-1.5 font-mono text-[10px] text-[var(--text-muted)]">
                {review.reviewer_location && (
                  <span className="inline-flex items-center gap-0.5">
                    <MapPin className="h-2.5 w-2.5" /> {review.reviewer_location}
                  </span>
                )}
                {review.published_at && <span>· {formatDate(review.published_at)}</span>}
              </p>
            )}
          </div>
        </div>

        {onToggleHelpful && (
          <button
            type="button"
            disabled={helpfulBusy}
            onClick={() => onToggleHelpful(review.public_id)}
            aria-pressed={review.viewer_voted}
            aria-label={`Mark review by ${review.reviewer_name} as helpful`}
            className={`inline-flex min-h-9 shrink-0 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1.5 font-mono text-[11px] font-medium tabular-nums transition-colors ${
              review.viewer_voted
                ? 'border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
            }`}
          >
            <ThumbsUp className="h-3 w-3" />
            <span>{review.helpful_count}</span>
          </button>
        )}
      </div>
    </article>
  );
}

export function TrustPillarsBar({ summary }: { summary: CustomerReviewSummary }) {
  const items = [
    { label: 'Code & Architecture', value: summary.sub_ratings.quality },
    { label: 'Communication', value: summary.sub_ratings.communication },
    { label: 'On-Time Delivery', value: summary.sub_ratings.timeliness },
  ].filter((item): item is { label: string; value: number } => item.value !== null);

  if (items.length === 0) return null;

  return (
    <div className="grid grid-cols-1 gap-2 sm:grid-cols-3">
      {items.map((item) => (
        <div
          key={item.label}
          className="flex items-center justify-between rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3 py-2"
        >
          <span className="text-xs font-medium text-[var(--text-secondary)]">{item.label}</span>
          <span className="inline-flex items-center gap-1 font-mono text-xs font-bold tabular-nums text-[var(--text-primary)]">
            <Sparkles className="h-3 w-3 text-[var(--accent)]" /> {item.value.toFixed(1)}
          </span>
        </div>
      ))}
    </div>
  );
}
