import { useCallback, useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  Award,
  BadgeCheck,
  Filter,
  MessageSquarePlus,
  Search,
  Sparkles,
  Star,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  CardGridSkeleton,
  EmptyState,
  Pagination,
} from '@/design-system';
import {
  REVIEW_CATEGORY_OPTIONS,
  RatingDistributionBars,
  ReviewCard,
  StarRatingDisplay,
  TrustPillarsBar,
} from '@/components/reviews/ReviewPrimitives';
import { ReviewSubmitModal, type ReviewModalPrefill } from '@/components/reviews/ReviewSubmitModal';
import type {
  CustomerReviewItem,
  CustomerReviewSummary,
  PaginationMeta,
  ReviewInvitePublicInfo,
  ReviewServiceCategory,
} from '@/types/api';

interface ReviewsResponse {
  summary: CustomerReviewSummary;
  data: CustomerReviewItem[];
  meta: PaginationMeta;
}

export function ReviewsPage() {
  useDocumentTitle('Verified Client Reviews & Satisfaction Score');
  const { notify } = useApp();
  const [searchParams, setSearchParams] = useSearchParams();
  const inviteToken = searchParams.get('invite') ?? '';

  const [summary, setSummary] = useState<CustomerReviewSummary | null>(null);
  const [reviews, setReviews] = useState<CustomerReviewItem[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const [search, setSearch] = useState('');
  const [category, setCategory] = useState<'' | ReviewServiceCategory>('');
  const [ratingFilter, setRatingFilter] = useState<number | null>(null);
  const [verifiedOnly, setVerifiedOnly] = useState(false);
  const [sort, setSort] = useState<'featured' | 'highest' | 'newest' | 'helpful'>('featured');
  const [page, setPage] = useState(1);

  const [modalOpen, setModalOpen] = useState(false);
  const [modalPrefill, setModalPrefill] = useState<ReviewModalPrefill | undefined>(undefined);
  const [inviteBanner, setInviteBanner] = useState<{ tone: 'success' | 'warning'; message: string } | null>(null);
  const [helpfulBusyId, setHelpfulBusyId] = useState<string | null>(null);

  const loadReviews = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params = new URLSearchParams();
      params.set('sort', sort);
      params.set('page', String(page));
      if (category) params.set('category', category);
      if (ratingFilter) params.set('rating', String(ratingFilter));
      if (verifiedOnly) params.set('verified', '1');
      if (search.trim()) params.set('q', search.trim());

      const res = await api.get<ReviewsResponse>(`/reviews?${params.toString()}`);
      setSummary(res.summary);
      setReviews(res.data);
      setMeta(res.meta);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load client reviews.');
    } finally {
      setLoading(false);
    }
  }, [sort, page, category, ratingFilter, verifiedOnly, search]);

  useEffect(() => {
    void loadReviews();
  }, [loadReviews]);

  // Resolve signed post-delivery Client Invite Token automatically if present in URL
  useEffect(() => {
    if (!inviteToken) return;
    let active = true;
    api
      .get<{ valid: boolean; invite?: ReviewInvitePublicInfo; message?: string }>(`/reviews/invite/${encodeURIComponent(inviteToken)}`)
      .then((res) => {
        if (!active) return;
        if (res.valid && res.invite) {
          setModalPrefill({ inviteToken, inviteInfo: res.invite });
          setModalOpen(true);
          setInviteBanner({
            tone: 'success',
            message: `Welcome ${res.invite.client_name}! Your verified client review invitation is ready.`,
          });
        }
      })
      .catch((err) => {
        if (!active) return;
        const msg = err instanceof ApiError ? err.firstError() : 'This review invitation link is expired or already used.';
        setInviteBanner({ tone: 'warning', message: msg });
      });

    return () => {
      active = false;
    };
  }, [inviteToken]);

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
      notify(err instanceof ApiError ? err.firstError() : 'Could not record vote.', 'error');
    } finally {
      setHelpfulBusyId(null);
    }
  };

  const openBlankModal = () => {
    setModalPrefill(undefined);
    setModalOpen(true);
  };

  const clearInviteParam = () => {
    if (inviteToken) {
      const next = new URLSearchParams(searchParams);
      next.delete('invite');
      setSearchParams(next, { replace: true });
    }
  };

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16">
      {/* Page Hero */}
      <div className="flex flex-col justify-between gap-4 border-b border-[var(--border-hairline)] pb-8 sm:flex-row sm:items-end">
        <div className="max-w-2xl">
          <div className="inline-flex items-center gap-2 font-mono text-[11px] font-semibold uppercase tracking-[0.14em] text-[var(--accent-ink)]">
            <Award className="h-3.5 w-3.5 text-[var(--accent)]" />
            <span>Client Satisfaction &amp; Proof Wall</span>
          </div>
          <h1 className="mt-2 text-3xl font-extrabold tracking-tight text-[var(--text-primary)] sm:text-4xl">
            Verified Client Reviews
          </h1>
          <p className="mt-2.5 text-sm leading-relaxed text-[var(--text-secondary)]">
            Transparent post-delivery ratings, real architectural outcomes, and verified buyer feedback. Every
            submission is spam-guarded and linked to real engagements.
          </p>
        </div>

        <Button variant="primary" onClick={openBlankModal}>
          <MessageSquarePlus className="h-4 w-4" /> Write a Review
        </Button>
      </div>

      {inviteBanner && (
        <div className="mt-6">
          <Alert tone={inviteBanner.tone} title="Client Review Invitation">
            {inviteBanner.message}
          </Alert>
        </div>
      )}

      {/* Aggregate CSAT Scoreboard */}
      {summary && summary.total_reviews > 0 && (
        <div className="df-card mt-8 grid gap-6 p-6 lg:grid-cols-12 lg:items-center">
          <div className="space-y-2 lg:col-span-4 lg:border-r lg:border-[var(--border-hairline)] lg:pr-6">
            <div className="flex items-baseline gap-2.5">
              <span className="text-5xl font-extrabold tracking-tight tabular-nums text-[var(--text-primary)]">
                {summary.average_rating.toFixed(1)}
              </span>
              <span className="font-mono text-sm text-[var(--text-muted)]">out of 5.0</span>
            </div>
            <StarRatingDisplay rating={summary.average_rating} size="lg" />
            <div className="flex flex-wrap items-center gap-2 pt-1">
              <Badge tone="emerald">
                <BadgeCheck className="h-3 w-3" /> {summary.verified_count} Verified
              </Badge>
              <Badge tone="neutral">{summary.recommend_rate}% Would Recommend</Badge>
            </div>
            <p className="font-mono text-xs text-[var(--text-muted)]">
              {summary.total_reviews} published client review{summary.total_reviews === 1 ? '' : 's'}
            </p>
          </div>
          <div className="space-y-4 lg:col-span-8">
            <RatingDistributionBars summary={summary} />
            <TrustPillarsBar summary={summary} />
          </div>
        </div>
      )}

      {/* Filter & Search Bar */}
      <div className="df-card mt-8 space-y-4 p-4 sm:p-5">
        <div className="grid gap-3 md:grid-cols-12">
          <div className="relative md:col-span-5">
            <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-[var(--text-muted)]" />
            <input
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
              placeholder="Search client, company, or project..."
              aria-label="Search client reviews"
              className="df-input pl-9 text-sm"
            />
          </div>

          <div className="md:col-span-3">
            <select
              value={category}
              onChange={(e) => {
                setCategory(e.target.value as '' | ReviewServiceCategory);
                setPage(1);
              }}
              aria-label="Filter by engagement category"
              className="df-input text-sm"
            >
              <option value="">All Engagement Types</option>
              {REVIEW_CATEGORY_OPTIONS.map((opt) => (
                <option key={opt.value} value={opt.value}>
                  {opt.label}
                </option>
              ))}
            </select>
          </div>

          <div className="md:col-span-2">
            <select
              value={sort}
              onChange={(e) => {
                setSort(e.target.value as typeof sort);
                setPage(1);
              }}
              aria-label="Sort reviews"
              className="df-input text-sm"
            >
              <option value="featured">Featured First</option>
              <option value="highest">Highest Rated</option>
              <option value="newest">Most Recent</option>
              <option value="helpful">Most Helpful</option>
            </select>
          </div>

          <div className="flex items-center md:col-span-2">
            <button
              type="button"
              onClick={() => {
                setVerifiedOnly((v) => !v);
                setPage(1);
              }}
              aria-pressed={verifiedOnly}
              className={`flex min-h-10 w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border px-3 text-xs font-semibold transition-colors ${
                verifiedOnly
                  ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
              }`}
            >
              <BadgeCheck className="h-3.5 w-3.5" /> Verified Only
            </button>
          </div>
        </div>

        {/* Star Filter Pills */}
        <div className="flex flex-wrap items-center gap-1.5 border-t border-[var(--border-hairline)] pt-3">
          <span className="mr-1 inline-flex items-center gap-1 font-mono text-[11px] text-[var(--text-muted)]">
            <Filter className="h-3 w-3" /> Stars:
          </span>
          <button
            type="button"
            onClick={() => {
              setRatingFilter(null);
              setPage(1);
            }}
            className={`cursor-pointer rounded-full border px-2.5 py-1 font-mono text-[11px] transition-colors ${
              ratingFilter === null
                ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]'
            }`}
          >
            Any
          </button>
          {[5, 4, 3, 2, 1].map((s) => (
            <button
              key={s}
              type="button"
              onClick={() => {
                setRatingFilter(ratingFilter === s ? null : s);
                setPage(1);
              }}
              className={`inline-flex cursor-pointer items-center gap-1 rounded-full border px-2.5 py-1 font-mono text-[11px] transition-colors ${
                ratingFilter === s
                  ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:border-[var(--border-strong)]'
              }`}
            >
              {s} <Star className="h-2.5 w-2.5 fill-amber-400 text-amber-400" />
            </button>
          ))}
        </div>
      </div>

      {/* Results Grid */}
      <div className="mt-8">
        {loading ? (
          <CardGridSkeleton count={6} />
        ) : error ? (
          <Alert tone="danger" title="Could not load reviews">
            {error}
          </Alert>
        ) : reviews.length === 0 ? (
          <EmptyState
            title="No matching client reviews"
            description="Try clearing a filter or be the first to share feedback for this engagement category."
            action={
              <Button variant="primary" onClick={openBlankModal}>
                <Sparkles className="h-3.5 w-3.5" /> Write a Review
              </Button>
            }
          />
        ) : (
          <>
            <div className="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
              {reviews.map((review) => (
                <ReviewCard
                  key={review.public_id}
                  review={review}
                  onToggleHelpful={(id) => void handleToggleHelpful(id)}
                  helpfulBusy={helpfulBusyId === review.public_id}
                />
              ))}
            </div>
            {meta && meta.last_page > 1 && (
              <div className="mt-8">
                <Pagination meta={meta} onPageChange={setPage} />
              </div>
            )}
          </>
        )}
      </div>

      <ReviewSubmitModal
        open={modalOpen}
        onClose={() => {
          setModalOpen(false);
          clearInviteParam();
        }}
        prefill={modalPrefill}
        onSubmitted={(_created, published) => {
          clearInviteParam();
          if (published) {
            void loadReviews();
          }
        }}
      />
    </div>
  );
}
