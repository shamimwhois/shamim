import React, { useEffect, useState } from 'react';
import { BadgeCheck, CheckCircle2, Send, ShieldCheck } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Alert, Badge, Button, Field, Modal } from '@/design-system';
import { REVIEW_CATEGORY_OPTIONS, StarRatingInput } from './ReviewPrimitives';
import type { CustomerReviewItem, ReviewInvitePublicInfo, ReviewServiceCategory } from '@/types/api';

export interface ReviewModalPrefill {
  inviteToken?: string;
  inviteInfo?: ReviewInvitePublicInfo | null;
  orderNumber?: string;
  productId?: number;
  productName?: string;
  serviceCategory?: ReviewServiceCategory;
}

export function ReviewSubmitModal({
  open,
  onClose,
  prefill,
  onSubmitted,
}: {
  open: boolean;
  onClose: () => void;
  prefill?: ReviewModalPrefill;
  onSubmitted?: (review: CustomerReviewItem, published: boolean) => void;
}) {
  const { user, notify } = useApp();

  const [reviewerName, setReviewerName] = useState('');
  const [reviewerEmail, setReviewerEmail] = useState('');
  const [reviewerRole, setReviewerRole] = useState('');
  const [reviewerCompany, setReviewerCompany] = useState('');
  const [reviewerLocation, setReviewerLocation] = useState('');
  const [serviceCategory, setServiceCategory] = useState<ReviewServiceCategory>('custom_build');
  const [projectTitle, setProjectTitle] = useState('');
  const [outcomeHighlight, setOutcomeHighlight] = useState('');
  const [rating, setRating] = useState(5);
  const [qualityRating, setQualityRating] = useState(5);
  const [communicationRating, setCommunicationRating] = useState(5);
  const [timelinessRating, setTimelinessRating] = useState(5);
  const [wouldRecommend, setWouldRecommend] = useState(true);
  const [headline, setHeadline] = useState('');
  const [body, setBody] = useState('');
  const [websiteUrl, setWebsiteUrl] = useState(''); // Honeypot
  const [submitting, setSubmitting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);
  const [successMsg, setSuccessMsg] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    setErrorMsg(null);
    setSuccessMsg(null);

    const inv = prefill?.inviteInfo;
    setReviewerName(inv?.client_name ?? user?.name ?? '');
    setReviewerEmail(inv ? '' : (user?.email ?? ''));
    setReviewerRole(inv?.client_role ?? '');
    setReviewerCompany(inv?.client_company ?? '');
    setServiceCategory(
      prefill?.serviceCategory ??
        inv?.service_category ??
        (prefill?.productId ? 'marketplace_package' : 'custom_build'),
    );
    setProjectTitle(inv?.project_title ?? prefill?.productName ?? '');
    setOutcomeHighlight('');
    setRating(5);
    setQualityRating(5);
    setCommunicationRating(5);
    setTimelinessRating(5);
    setWouldRecommend(true);
    setHeadline('');
    setBody('');
    setWebsiteUrl('');
  }, [open, prefill, user]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    setErrorMsg(null);
    try {
      const payload: Record<string, unknown> = {
        reviewer_name: reviewerName.trim(),
        reviewer_email: reviewerEmail.trim() || null,
        reviewer_role: reviewerRole.trim() || null,
        reviewer_company: reviewerCompany.trim() || null,
        reviewer_location: reviewerLocation.trim() || null,
        service_category: serviceCategory,
        project_title: projectTitle.trim() || null,
        outcome_highlight: outcomeHighlight.trim() || null,
        rating,
        quality_rating: qualityRating,
        communication_rating: communicationRating,
        timeliness_rating: timelinessRating,
        would_recommend: wouldRecommend,
        headline: headline.trim(),
        body: body.trim(),
        website_url: websiteUrl,
      };

      if (prefill?.inviteToken) {
        payload.invite_token = prefill.inviteToken;
      }
      if (prefill?.orderNumber) {
        payload.order_number = prefill.orderNumber;
      }
      if (prefill?.productId) {
        payload.product_id = prefill.productId;
      }

      const res = await api.post<{
        message: string;
        published: boolean;
        review: CustomerReviewItem;
      }>('/reviews', payload);

      setSuccessMsg(res.message);
      notify(res.message, 'success');
      onSubmitted?.(res.review, res.published);
    } catch (err) {
      setErrorMsg(err instanceof ApiError ? err.firstError() : 'Could not submit your review right now.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Modal
      open={open}
      onClose={onClose}
      maxWidth="2xl"
      title={
        prefill?.inviteInfo
          ? `Verified Client Feedback — ${prefill.inviteInfo.client_name}`
          : prefill?.orderNumber
            ? `Verified Purchase Review (${prefill.orderNumber})`
            : 'Share Your Client Experience'
      }
    >
      <p className="mb-4 text-xs leading-relaxed text-[var(--text-secondary)]">
        Honest client satisfaction ratings help future founders and engineering leaders evaluate real production results.
      </p>
      {successMsg ? (
        <div className="space-y-4 py-4 text-center">
          <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full border border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent)]">
            <CheckCircle2 className="h-6 w-6" />
          </div>
          <div>
            <h3 className="text-lg font-bold text-[var(--text-primary)]">Thank You for Your Review!</h3>
            <p className="mx-auto mt-1.5 max-w-md text-sm text-[var(--text-secondary)]">{successMsg}</p>
          </div>
          <Button variant="primary" onClick={onClose}>
            Done
          </Button>
        </div>
      ) : (
        <form onSubmit={(e) => void handleSubmit(e)} className="space-y-5">
          {/* Verified Context Banner */}
          {(prefill?.inviteInfo || prefill?.orderNumber) && (
            <div className="flex items-start gap-2.5 rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] p-3.5 text-xs text-[var(--accent-ink)]">
              <BadgeCheck className="mt-0.5 h-4 w-4 shrink-0 text-[var(--accent)]" />
              <div className="space-y-0.5">
                <p className="font-semibold">
                  {prefill.inviteInfo
                    ? 'Cryptographically Verified Client Invitation'
                    : `Verified Purchase Badge · Order ${prefill.orderNumber}`}
                </p>
                <p className="opacity-90">
                  Your review will automatically display a verified badge
                  {prefill.inviteInfo?.auto_approve ? ' and publish immediately upon submission.' : ' after a quick check.'}
                </p>
              </div>
            </div>
          )}

          {errorMsg && (
            <Alert tone="danger" title="Submission could not be completed">
              {errorMsg}
            </Alert>
          )}

          {/* Hidden Honeypot Anti-Spam Field */}
          <div className="hidden" aria-hidden="true">
            <label htmlFor="review-website-hp">Website</label>
            <input
              id="review-website-hp"
              tabIndex={-1}
              autoComplete="off"
              value={websiteUrl}
              onChange={(e) => setWebsiteUrl(e.target.value)}
            />
          </div>

          {/* Primary Satisfaction Score */}
          <div className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4">
            <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
              Overall Satisfaction *
            </p>
            <StarRatingInput value={rating} onChange={setRating} label="Overall satisfaction rating" />

            <div className="mt-4 grid gap-3 border-t border-[var(--border-hairline)] pt-3.5 sm:grid-cols-3">
              {[
                { label: 'Code & Quality', val: qualityRating, set: setQualityRating },
                { label: 'Communication', val: communicationRating, set: setCommunicationRating },
                { label: 'On-Time Delivery', val: timelinessRating, set: setTimelinessRating },
              ].map((axis) => (
                <div key={axis.label} className="space-y-1">
                  <div className="flex items-center justify-between text-[11px]">
                    <span className="font-medium text-[var(--text-secondary)]">{axis.label}</span>
                    <span className="font-mono font-semibold tabular-nums text-[var(--text-primary)]">{axis.val}/5</span>
                  </div>
                  <div className="flex gap-1">
                    {[1, 2, 3, 4, 5].map((n) => (
                      <button
                        key={n}
                        type="button"
                        onClick={() => axis.set(n)}
                        aria-label={`${axis.label}: ${n} out of 5`}
                        className={`h-6 flex-1 cursor-pointer rounded font-mono text-[11px] font-semibold transition-colors ${
                          n <= axis.val
                            ? 'bg-[var(--accent)] text-[var(--accent-fg)]'
                            : 'border border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-muted)] hover:border-[var(--border-strong)]'
                        }`}
                      >
                        {n}
                      </button>
                    ))}
                  </div>
                </div>
              ))}
            </div>
          </div>

          {/* Client Identity */}
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Your Name *">
              <input
                required
                minLength={2}
                maxLength={120}
                value={reviewerName}
                onChange={(e) => setReviewerName(e.target.value)}
                placeholder="e.g. Alex Carter"
                className="df-input"
              />
            </Field>
            <Field label="Work Email" hint="Kept private — never displayed publicly">
              <input
                type="email"
                value={reviewerEmail}
                onChange={(e) => setReviewerEmail(e.target.value)}
                placeholder="you@shamimstack.com"
                className="df-input"
              />
            </Field>
          </div>

          <div className="grid gap-4 sm:grid-cols-3">
            <Field label="Role / Title">
              <input
                maxLength={120}
                value={reviewerRole}
                onChange={(e) => setReviewerRole(e.target.value)}
                placeholder="CTO / Founder"
                className="df-input"
              />
            </Field>
            <Field label="Company / Team">
              <input
                maxLength={140}
                value={reviewerCompany}
                onChange={(e) => setReviewerCompany(e.target.value)}
                placeholder="Your company or startup"
                className="df-input"
              />
            </Field>
            <Field label="Location (Optional)">
              <input
                maxLength={100}
                value={reviewerLocation}
                onChange={(e) => setReviewerLocation(e.target.value)}
                placeholder="London, UK"
                className="df-input"
              />
            </Field>
          </div>

          {/* Service Category & Project Context */}
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Engagement Type *">
              <select
                value={serviceCategory}
                onChange={(e) => setServiceCategory(e.target.value as ReviewServiceCategory)}
                className="df-input"
              >
                {REVIEW_CATEGORY_OPTIONS.map((opt) => (
                  <option key={opt.value} value={opt.value}>
                    {opt.label}
                  </option>
                ))}
              </select>
            </Field>
            <Field label="Project or Package Name">
              <input
                maxLength={160}
                value={projectTitle}
                onChange={(e) => setProjectTitle(e.target.value)}
                placeholder="e.g. Multi-Tenant Billing Platform"
                className="df-input"
              />
            </Field>
          </div>

          {/* Review Content */}
          <Field label="Review Headline *" hint="Summarize your experience in one crisp sentence">
            <input
              required
              minLength={4}
              maxLength={160}
              value={headline}
              onChange={(e) => setHeadline(e.target.value)}
              placeholder="e.g. Zero-downtime Laravel migration delivered ahead of schedule"
              className="df-input"
            />
          </Field>

          <Field label="Your Detailed Feedback *" hint="Share what worked well, engineering quality, and impact">
            <textarea
              required
              minLength={15}
              maxLength={2500}
              rows={4}
              value={body}
              onChange={(e) => setBody(e.target.value)}
              placeholder="Describe the problem solved, communication quality, and production results..."
              className="df-input resize-y"
            />
          </Field>

          <Field label="Key Measurable Outcome (Optional)" hint="Displayed as an impact highlight badge">
            <input
              maxLength={140}
              value={outcomeHighlight}
              onChange={(e) => setOutcomeHighlight(e.target.value)}
              placeholder="e.g. Cut checkout latency by 60% · Shipped 2 weeks early"
              className="df-input"
            />
          </Field>

          {/* Recommend Toggle */}
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-4 py-3">
            <div>
              <p className="text-sm font-semibold text-[var(--text-primary)]">
                Would you recommend working with Shamim?
              </p>
              <p className="text-xs text-[var(--text-muted)]">Feeds into the verified CSAT recommend score.</p>
            </div>
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={() => setWouldRecommend(true)}
                aria-pressed={wouldRecommend}
                className={`min-h-9 cursor-pointer rounded-lg border px-3 text-xs font-semibold transition-colors ${
                  wouldRecommend
                    ? 'border-[var(--accent)] bg-[var(--accent)] text-[var(--accent-fg)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)]'
                }`}
              >
                Yes, definitely
              </button>
              <button
                type="button"
                onClick={() => setWouldRecommend(false)}
                aria-pressed={!wouldRecommend}
                className={`min-h-9 cursor-pointer rounded-lg border px-3 text-xs font-semibold transition-colors ${
                  !wouldRecommend
                    ? 'border-[var(--border-strong)] bg-[var(--bg-elevated)] text-[var(--text-primary)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)]'
                }`}
              >
                Not sure
              </button>
            </div>
          </div>

          <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--border-hairline)] pt-4">
            <span className="inline-flex items-center gap-1.5 text-xs text-[var(--text-muted)]">
              <ShieldCheck className="h-3.5 w-3.5 text-[var(--accent)]" />
              <Badge tone="neutral">Spam-guarded</Badge> Email stays private
            </span>
            <div className="flex items-center gap-2">
              <Button type="button" variant="ghost" onClick={onClose}>
                Cancel
              </Button>
              <Button type="submit" variant="primary" loading={submitting}>
                <Send className="h-3.5 w-3.5" /> Submit Review
              </Button>
            </div>
          </div>
        </form>
      )}
    </Modal>
  );
}
