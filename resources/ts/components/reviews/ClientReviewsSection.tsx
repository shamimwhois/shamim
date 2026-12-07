import { useMemo, useState } from 'react';
import { ArrowRight, Award, BadgeCheck, BrainCircuit, MessageSquarePlus, Sparkles } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Badge, Button, ButtonLink } from '@/design-system';
import {
  REVIEW_CATEGORY_OPTIONS,
  RatingDistributionBars,
  ReviewCard,
  StarRatingDisplay,
  TrustPillarsBar,
} from './ReviewPrimitives';
import { ReviewSubmitModal } from './ReviewSubmitModal';
import type { CustomerReviewItem, CustomerReviewSummary, ReviewServiceCategory } from '@/types/api';

const EMPTY_SUMMARY: CustomerReviewSummary = {
  total_reviews: 0,
  verified_count: 0,
  average_rating: 0,
  recommend_rate: 0,
  sub_ratings: { quality: null, communication: null, timeliness: null },
  distribution: { '5': 0, '4': 0, '3': 0, '2': 0, '1': 0 },
  category_counts: {},
};

export function ClientReviewsSection({
  summary: initialSummary,
  reviews: initialReviews,
}: {
  summary?: CustomerReviewSummary;
  reviews?: CustomerReviewItem[];
}) {
  const { notify, openAiBrain } = useApp();
  const [summary, setSummary] = useState<CustomerReviewSummary>(initialSummary ?? EMPTY_SUMMARY);
  const [reviews, setReviews] = useState<CustomerReviewItem[]>(initialReviews ?? []);
  const [activeCategory, setActiveCategory] = useState<'all' | ReviewServiceCategory>('all');
  const [helpfulBusyId, setHelpfulBusyId] = useState<string | null>(null);
  const [modalOpen, setModalOpen] = useState(false);

  const visibleReviews = useMemo(() => {
    if (activeCategory === 'all') return reviews;
    return reviews.filter((r) => r.service_category === activeCategory);
  }, [reviews, activeCategory]);

  const availableCategories = useMemo(() => {
    const present = new Set(reviews.map((r) => r.service_category));
    return REVIEW_CATEGORY_OPTIONS.filter((opt) => present.has(opt.value));
  }, [reviews]);

  const handleToggleHelpful = async (publicId: string) => {
    if (helpfulBusyId) return;
    setHelpfulBusyId(publicId);
    try {
      const res = await api.post<{ public_id: string; helpful_count: number; viewer_voted: boolean }>(
        `/reviews/${publicId}/helpful`,
      );
      setReviews((prev) =>
        prev.map((item) =>
          item.public_id === res.public_id
            ? { ...item, helpful_count: res.helpful_count, viewer_voted: res.viewer_voted }
            : item,
        ),
      );
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not update vote.', 'error');
    } finally {
      setHelpfulBusyId(null);
    }
  };

  const handleSubmitted = (created: CustomerReviewItem, published: boolean) => {
    if (published) {
      setReviews((prev) => [created, ...prev.slice(0, 5)]);
      setSummary((prev) => {
        const nextTotal = prev.total_reviews + 1;
        const nextAvg =
          Math.round(((prev.average_rating * prev.total_reviews + created.rating) / nextTotal) * 10) / 10;
        const nextDist = { ...prev.distribution };
        nextDist[String(created.rating)] = Number(nextDist[String(created.rating)] ?? 0) + 1;
        return {
          ...prev,
          total_reviews: nextTotal,
          verified_count: prev.verified_count + (created.is_verified ? 1 : 0),
          average_rating: nextAvg,
          distribution: nextDist,
        };
      });
    }
  };

  return (
    <section
      id="client-reviews"
      aria-labelledby="client-reviews-heading"
      className="border-t border-[var(--border-hairline)] py-16 sm:py-20"
    >
      {/* Section Header */}
      <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div className="max-w-2xl">
          <div className="inline-flex items-center gap-2 font-mono text-[11px] font-semibold uppercase tracking-[0.14em] text-[var(--accent-ink)]">
            <Award className="h-3.5 w-3.5 text-[var(--accent)]" />
            <span>Verified Client Satisfaction</span>
          </div>
          <h2
            id="client-reviews-heading"
            className="mt-2 text-2xl font-bold tracking-tight text-[var(--text-primary)] sm:text-3xl"
          >
            Trusted by Founders, CTOs &amp; Product Teams
          </h2>
          <p className="mt-2 text-sm leading-relaxed text-[var(--text-secondary)]">
            Real post-delivery satisfaction ratings, measurable engineering outcomes, and direct client feedback across
            custom architecture builds, security audits, and marketplace kits.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button variant="primary" size="sm" onClick={() => setModalOpen(true)}>
            <MessageSquarePlus className="h-3.5 w-3.5" /> Write a Review
          </Button>
          <ButtonLink to="/reviews" variant="secondary" size="sm">
            All Reviews <ArrowRight className="h-3.5 w-3.5" />
          </ButtonLink>
        </div>
      </div>

      {/* Executive CSAT Trust Summary Card */}
      {summary.total_reviews > 0 && (
        <div className="df-card mt-8 grid gap-6 p-5 sm:p-6 lg:grid-cols-12 lg:items-center">
          {/* Score Column */}
          <div className="flex flex-col items-start gap-2 lg:col-span-4 lg:border-r lg:border-[var(--border-hairline)] lg:pr-6">
            <div className="flex items-baseline gap-2.5">
              <span className="text-4xl font-extrabold tracking-tight tabular-nums text-[var(--text-primary)] sm:text-5xl">
                {summary.average_rating.toFixed(1)}
              </span>
              <span className="font-mono text-sm text-[var(--text-muted)]">/ 5.0</span>
            </div>
            <StarRatingDisplay rating={summary.average_rating} size="md" />
            <div className="mt-1 flex flex-wrap items-center gap-2">
              <Badge tone="emerald">
                <BadgeCheck className="h-3 w-3" /> {summary.verified_count} Verified
              </Badge>
              <Badge tone="neutral">
                {summary.recommend_rate}% Would Recommend
              </Badge>
            </div>
            <p className="font-mono text-[11px] text-[var(--text-muted)]">
              Based on {summary.total_reviews} published client review{summary.total_reviews === 1 ? '' : 's'}
            </p>
          </div>

          {/* Distribution & Pillar Breakdown */}
          <div className="space-y-4 lg:col-span-8">
            <RatingDistributionBars summary={summary} />
            <TrustPillarsBar summary={summary} />
          </div>
        </div>
      )}

      {/* Category Filter Rail */}
      {availableCategories.length > 1 && (
        <div className="mt-6 flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter reviews by engagement type">
          <button
            type="button"
            onClick={() => setActiveCategory('all')}
            aria-pressed={activeCategory === 'all'}
            className={`min-h-9 cursor-pointer rounded-full border px-3.5 py-1 text-xs font-medium transition-colors ${
              activeCategory === 'all'
                ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
            }`}
          >
            All ({reviews.length})
          </button>
          {availableCategories.map((cat) => (
            <button
              key={cat.value}
              type="button"
              onClick={() => setActiveCategory(cat.value)}
              aria-pressed={activeCategory === cat.value}
              className={`min-h-9 cursor-pointer rounded-full border px-3.5 py-1 text-xs font-medium transition-colors ${
                activeCategory === cat.value
                  ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
              }`}
            >
              {cat.label}
            </button>
          ))}
        </div>
      )}

      {/* Verified Review Grid */}
      {visibleReviews.length > 0 ? (
        <div className="mt-6 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
          {visibleReviews.map((review) => (
            <ReviewCard
              key={review.public_id}
              review={review}
              onToggleHelpful={(id) => void handleToggleHelpful(id)}
              helpfulBusy={helpfulBusyId === review.public_id}
            />
          ))}
        </div>
      ) : (
        <div className="df-card mt-6 flex flex-col items-center justify-center gap-3 p-8 text-center">
          <Sparkles className="h-6 w-6 text-[var(--accent)]" />
          <p className="text-sm font-semibold text-[var(--text-primary)]">
            Be the first client to share a review in this category.
          </p>
          <Button variant="primary" size="sm" onClick={() => setModalOpen(true)}>
            <MessageSquarePlus className="h-3.5 w-3.5" /> Share Your Experience
          </Button>
        </div>
      )}

      {/* High-Trust Conversion Banner */}
      <div className="mt-8 flex flex-col items-start justify-between gap-4 rounded-2xl border border-[var(--accent-border)] bg-[var(--accent-soft)] px-5 py-5 sm:flex-row sm:items-center sm:px-6">
        <div className="max-w-xl">
          <p className="text-sm font-bold text-[var(--text-primary)]">
            Ready for the same engineering rigor on your next platform?
          </p>
          <p className="mt-0.5 text-xs leading-relaxed text-[var(--text-secondary)]">
            Get an instant project scope &amp; USD/BDT estimate from the AI Brain, or start a direct architectural brief
            with Shamim.
          </p>
        </div>
        <div className="flex shrink-0 flex-wrap items-center gap-2">
          <Button
            variant="primary"
            size="sm"
            onClick={() => openAiBrain({ mode: 'intake', prompt: 'Help me scope my next project and estimate timeline & budget.' })}
          >
            <BrainCircuit className="h-3.5 w-3.5" /> Plan With AI Brain
          </Button>
          <a
            href="#hire-me"
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-[var(--border-strong)] bg-[var(--bg-surface)] px-3.5 py-1.5 text-xs font-semibold text-[var(--text-primary)] transition-colors hover:border-[var(--accent)] hover:text-[var(--accent)]"
          >
            Direct Inquiry <ArrowRight className="h-3.5 w-3.5" />
          </a>
        </div>
      </div>

      <ReviewSubmitModal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        onSubmitted={handleSubmitted}
      />
    </section>
  );
}
