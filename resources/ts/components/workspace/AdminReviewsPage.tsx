import React, { useCallback, useEffect, useState } from 'react';
import {
  Award,
  BadgeCheck,
  BarChart3,
  Check,
  CheckCircle2,
  Eye,
  EyeOff,
  Link2,
  Mail,
  MessageSquareQuote,
  PlusCircle,
  RefreshCcw,
  Search,
  Send,
  ShieldCheck,
  Sparkles,
  Star,
  Trash2,
  XCircle,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  ButtonLink,
  ConfirmDialog,
  CopyButton,
  EmptyState,
  Field,
  Modal,
  Pagination,
  StatCard,
  TableSkeleton,
  formatDate,
} from '@/design-system';
import {
  REVIEW_CATEGORY_OPTIONS,
  RatingDistributionBars,
  StarRatingDisplay,
  StarRatingInput,
  TrustPillarsBar,
} from '@/components/reviews/ReviewPrimitives';
import type {
  AdminCustomerReviewItem,
  AdminReviewInviteRecord,
  CustomerReviewSummary,
  PaginationMeta,
  ReviewServiceCategory,
} from '@/types/api';

type AdminReviewTab = 'queue' | 'invites' | 'manual' | 'analytics';

interface AdminReviewsResponse {
  summary: CustomerReviewSummary;
  counts: {
    all: number;
    pending: number;
    approved: number;
    rejected: number;
    hidden: number;
    featured: number;
    active_invites: number;
  };
  data: AdminCustomerReviewItem[];
  meta: PaginationMeta;
}

function reviewStatusTone(status: AdminCustomerReviewItem['status']): 'emerald' | 'amber' | 'danger' | 'neutral' {
  switch (status) {
    case 'approved':
      return 'emerald';
    case 'pending':
      return 'amber';
    case 'rejected':
      return 'danger';
    default:
      return 'neutral';
  }
}

function inviteStatusTone(status: AdminReviewInviteRecord['status']): 'emerald' | 'amber' | 'neutral' {
  switch (status) {
    case 'active':
      return 'emerald';
    case 'completed':
      return 'neutral';
    default:
      return 'amber';
  }
}

export function AdminReviewsPage() {
  useDocumentTitle('Client Reviews & CSAT Governance');
  const { notify } = useApp();

  const [tab, setTab] = useState<AdminReviewTab>('queue');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [summary, setSummary] = useState<CustomerReviewSummary | null>(null);
  const [counts, setCounts] = useState<AdminReviewsResponse['counts']>({
    all: 0,
    pending: 0,
    approved: 0,
    rejected: 0,
    hidden: 0,
    featured: 0,
    active_invites: 0,
  });
  const [reviews, setReviews] = useState<AdminCustomerReviewItem[]>([]);
  const [meta, setMeta] = useState<PaginationMeta | null>(null);

  // Filters
  const [statusFilter, setStatusFilter] = useState<string>('all');
  const [categoryFilter, setCategoryFilter] = useState<string>('all');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);

  // Bulk selection
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [bulkBusy, setBulkBusy] = useState(false);

  // Review Inspector / Founder Reply Modal
  const [activeReview, setActiveReview] = useState<AdminCustomerReviewItem | null>(null);
  const [replyDraft, setReplyDraft] = useState('');
  const [outcomeDraft, setOutcomeDraft] = useState('');
  const [noteDraft, setNoteDraft] = useState('');
  const [statusDraft, setStatusDraft] = useState<AdminCustomerReviewItem['status']>('approved');
  const [verifiedDraft, setVerifiedDraft] = useState(true);
  const [featuredDraft, setFeaturedDraft] = useState(false);
  const [savingReview, setSavingReview] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState<AdminCustomerReviewItem | null>(null);

  // Signed Client Review Invites state
  const [invites, setInvites] = useState<AdminReviewInviteRecord[]>([]);
  const [invitesLoading, setInvitesLoading] = useState(false);
  const [inviteName, setInviteName] = useState('');
  const [inviteEmail, setInviteEmail] = useState('');
  const [inviteCompany, setInviteCompany] = useState('');
  const [inviteRole, setInviteRole] = useState('');
  const [inviteCategory, setInviteCategory] = useState<ReviewServiceCategory>('custom_build');
  const [inviteProject, setInviteProject] = useState('');
  const [inviteAutoApprove, setInviteAutoApprove] = useState(true);
  const [inviteDays, setInviteDays] = useState(30);
  const [creatingInvite, setCreatingInvite] = useState(false);
  const [revokeTarget, setRevokeTarget] = useState<AdminReviewInviteRecord | null>(null);

  // Manual Verified Testimonial state
  const [manualName, setManualName] = useState('');
  const [manualEmail, setManualEmail] = useState('');
  const [manualRole, setManualRole] = useState('');
  const [manualCompany, setManualCompany] = useState('');
  const [manualLocation, setManualLocation] = useState('');
  const [manualCategory, setManualCategory] = useState<ReviewServiceCategory>('architecture');
  const [manualProject, setManualProject] = useState('');
  const [manualOutcome, setManualOutcome] = useState('');
  const [manualRating, setManualRating] = useState(5);
  const [manualHeadline, setManualHeadline] = useState('');
  const [manualBody, setManualBody] = useState('');
  const [manualReply, setManualReply] = useState('');
  const [manualFeatured, setManualFeatured] = useState(true);
  const [creatingManual, setCreatingManual] = useState(false);

  const loadReviews = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params = new URLSearchParams();
      params.set('status', statusFilter);
      params.set('category', categoryFilter);
      params.set('page', String(page));
      if (search.trim()) params.set('q', search.trim());

      const res = await api.get<AdminReviewsResponse>(`/admin/reviews?${params.toString()}`);
      setSummary(res.summary);
      setCounts(res.counts);
      setReviews(res.data);
      setMeta(res.meta);
      setSelectedIds([]);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load customer reviews.');
    } finally {
      setLoading(false);
    }
  }, [statusFilter, categoryFilter, search, page]);

  const loadInvites = useCallback(async () => {
    setInvitesLoading(true);
    try {
      const res = await api.get<{ data: AdminReviewInviteRecord[] }>('/admin/reviews/invites');
      setInvites(res.data);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not load review invitations.', 'error');
    } finally {
      setInvitesLoading(false);
    }
  }, [notify]);

  useEffect(() => {
    void loadReviews();
  }, [loadReviews]);

  useEffect(() => {
    if (tab === 'invites') {
      void loadInvites();
    }
  }, [tab, loadInvites]);

  const openInspector = (item: AdminCustomerReviewItem) => {
    setActiveReview(item);
    setStatusDraft(item.status);
    setVerifiedDraft(item.is_verified);
    setFeaturedDraft(item.is_featured);
    setReplyDraft(item.admin_reply ?? '');
    setOutcomeDraft(item.outcome_highlight ?? '');
    setNoteDraft(item.moderation_note ?? '');
  };

  const quickPatch = async (
    item: AdminCustomerReviewItem,
    patch: Record<string, unknown>,
    successText: string,
  ) => {
    try {
      await api.patch(`/admin/reviews/${item.id}`, patch);
      notify(successText, 'success');
      void loadReviews();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Update failed.', 'error');
    }
  };

  const saveInspector = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!activeReview) return;
    setSavingReview(true);
    try {
      await api.patch(`/admin/reviews/${activeReview.id}`, {
        status: statusDraft,
        is_verified: verifiedDraft,
        is_featured: featuredDraft,
        outcome_highlight: outcomeDraft.trim() || null,
        admin_reply: replyDraft.trim() || null,
        moderation_note: noteDraft.trim() || null,
      });
      notify('Review updated & live cache refreshed.', 'success');
      setActiveReview(null);
      void loadReviews();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not save review changes.', 'error');
    } finally {
      setSavingReview(false);
    }
  };

  const handleBulk = async (action: 'approve' | 'reject' | 'hide' | 'feature' | 'unfeature' | 'delete') => {
    if (selectedIds.length === 0 || bulkBusy) return;
    setBulkBusy(true);
    try {
      const res = await api.post<{ message: string }>('/admin/reviews/bulk', {
        ids: selectedIds,
        action,
      });
      notify(res.message, 'success');
      void loadReviews();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Bulk update failed.', 'error');
    } finally {
      setBulkBusy(false);
    }
  };

  const confirmDeleteReview = async () => {
    if (!deleteTarget) return;
    try {
      await api.delete(`/admin/reviews/${deleteTarget.id}`);
      notify('Customer review deleted.', 'info');
      setDeleteTarget(null);
      if (activeReview?.id === deleteTarget.id) setActiveReview(null);
      void loadReviews();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not delete review.', 'error');
    }
  };

  const handleCreateInvite = async (e: React.FormEvent) => {
    e.preventDefault();
    setCreatingInvite(true);
    try {
      const res = await api.post<{ message: string; invite: AdminReviewInviteRecord }>('/admin/reviews/invites', {
        client_name: inviteName.trim(),
        client_email: inviteEmail.trim(),
        client_company: inviteCompany.trim() || null,
        client_role: inviteRole.trim() || null,
        service_category: inviteCategory,
        project_title: inviteProject.trim() || null,
        auto_approve: inviteAutoApprove,
        expires_in_days: inviteDays,
      });
      notify(res.message, 'success');
      setInviteName('');
      setInviteEmail('');
      setInviteCompany('');
      setInviteRole('');
      setInviteProject('');
      void loadInvites();
      void loadReviews();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not create invite link.', 'error');
    } finally {
      setCreatingInvite(false);
    }
  };

  const confirmRevokeInvite = async () => {
    if (!revokeTarget) return;
    try {
      await api.delete(`/admin/reviews/invites/${revokeTarget.id}`);
      notify('Review invite link removed.', 'info');
      setRevokeTarget(null);
      void loadInvites();
      void loadReviews();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not revoke invite.', 'error');
    }
  };

  const handleCreateManual = async (e: React.FormEvent) => {
    e.preventDefault();
    setCreatingManual(true);
    try {
      const res = await api.post<{ message: string }>('/admin/reviews', {
        reviewer_name: manualName.trim(),
        reviewer_email: manualEmail.trim() || null,
        reviewer_role: manualRole.trim() || null,
        reviewer_company: manualCompany.trim() || null,
        reviewer_location: manualLocation.trim() || null,
        service_category: manualCategory,
        project_title: manualProject.trim() || null,
        outcome_highlight: manualOutcome.trim() || null,
        rating: manualRating,
        quality_rating: manualRating,
        communication_rating: manualRating,
        timeliness_rating: manualRating,
        would_recommend: manualRating >= 4,
        headline: manualHeadline.trim(),
        body: manualBody.trim(),
        admin_reply: manualReply.trim() || null,
        is_verified: true,
        is_featured: manualFeatured,
      });
      notify(res.message, 'success');
      setManualName('');
      setManualEmail('');
      setManualRole('');
      setManualCompany('');
      setManualLocation('');
      setManualProject('');
      setManualOutcome('');
      setManualHeadline('');
      setManualBody('');
      setManualReply('');
      setTab('queue');
      void loadReviews();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not record testimonial.', 'error');
    } finally {
      setCreatingManual(false);
    }
  };

  const buildOutreachText = (inv: AdminReviewInviteRecord): string => {
    const projectPart = inv.project_title ? ` on "${inv.project_title}"` : '';
    return `Hi ${inv.client_name}, it was a pleasure working together${projectPart}! If you have 60 seconds, I would really appreciate your honest satisfaction rating & feedback via your verified client link: ${inv.invite_url}`;
  };

  const navItems: Array<{
    id: AdminReviewTab;
    group: string;
    label: string;
    subtitle: string;
    icon: React.ComponentType<{ className?: string }>;
    badge?: number;
    badgeTone?: 'amber' | 'neutral';
  }> = [
    {
      id: 'queue',
      group: 'MODERATION',
      label: 'Reviews & Replies',
      subtitle: 'Approve, feature & respond',
      icon: Star,
      badge: counts.pending > 0 ? counts.pending : counts.all,
      badgeTone: counts.pending > 0 ? 'amber' : 'neutral',
    },
    {
      id: 'invites',
      group: 'COLLECTION',
      label: 'Client Invite Links',
      subtitle: 'Signed post-delivery URLs',
      icon: Link2,
      badge: counts.active_invites,
      badgeTone: 'neutral',
    },
    {
      id: 'manual',
      group: 'COLLECTION',
      label: 'Add Testimonial',
      subtitle: 'Record verified offline proof',
      icon: PlusCircle,
    },
    {
      id: 'analytics',
      group: 'INSIGHTS',
      label: 'CSAT & Playbook',
      subtitle: 'Score breakdown & SOP',
      icon: BarChart3,
    },
  ];

  const toggleSelect = (id: number) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const allSelected = reviews.length > 0 && selectedIds.length === reviews.length;

  return (
    <div className="space-y-6">
      {/* Top Summary Banner (Two-Column Categorized Workspace Standard) */}
      <div className="df-card flex flex-wrap items-center justify-between gap-4 p-5 sm:p-6">
        <div className="flex min-w-0 items-center gap-3.5">
          <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent)]">
            <Award className="h-5 w-5" />
          </div>
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="text-xl font-bold tracking-tight text-[var(--text-primary)] sm:text-2xl">
                Client Reviews &amp; CSAT Governance
              </h1>
              {counts.pending > 0 ? (
                <Badge tone="amber">{counts.pending} Pending</Badge>
              ) : (
                <Badge tone="emerald">Queue Clear</Badge>
              )}
            </div>
            <p className="mt-0.5 text-xs text-[var(--text-secondary)]">
              Moderate submissions, publish Founder replies, issue verified post-delivery invite links, and monitor CSAT.
            </p>
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {summary && summary.total_reviews > 0 && (
            <div className="inline-flex items-center gap-1.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3 py-1.5 font-mono text-xs font-semibold tabular-nums text-[var(--text-primary)]">
              <Star className="h-3.5 w-3.5 fill-amber-400 text-amber-400" />
              {summary.average_rating.toFixed(1)} / 5.0 · {summary.recommend_rate}% CSAT
            </div>
          )}
          <ButtonLink to="/reviews" variant="secondary" size="sm">
            <Eye className="h-3.5 w-3.5" /> Public Wall
          </ButtonLink>
          <Button variant="primary" size="sm" onClick={() => setTab('invites')}>
            <Link2 className="h-3.5 w-3.5" /> New Invite Link
          </Button>
        </div>
      </div>

      {/* Responsive Mobile Horizontal Pill Rail (< lg) */}
      <div className="flex gap-1.5 overflow-x-auto rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-2 lg:hidden">
        {navItems.map((item) => {
          const Icon = item.icon;
          const active = tab === item.id;
          return (
            <button
              key={item.id}
              type="button"
              onClick={() => setTab(item.id)}
              aria-pressed={active}
              className={`inline-flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                active
                  ? 'bg-[var(--accent)] text-[var(--accent-fg)]'
                  : 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
              }`}
            >
              <Icon className="h-3.5 w-3.5" />
              <span>{item.label}</span>
              {typeof item.badge === 'number' && item.badge > 0 && (
                <span className="rounded-full bg-[var(--bg-canvas)]/20 px-1.5 py-0.5 font-mono text-[10px]">
                  {item.badge}
                </span>
              )}
            </button>
          );
        })}
      </div>

      {/* Two-Column Categorized Sub-Sidebar Layout */}
      <div className="flex flex-col gap-6 lg:flex-row lg:items-start">
        {/* Sticky Left Sub-Sidebar (Desktop) */}
        <aside className="hidden w-64 shrink-0 lg:sticky lg:top-20 lg:block">
          <div className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-surface)] p-3">
            {(['MODERATION', 'COLLECTION', 'INSIGHTS'] as const).map((groupName) => (
              <div key={groupName} className="mb-3 last:mb-0">
                <p className="mb-1.5 px-2.5 text-[10px] font-bold uppercase tracking-widest text-[var(--text-muted)]">
                  {groupName}
                </p>
                <div className="space-y-1">
                  {navItems
                    .filter((item) => item.group === groupName)
                    .map((item) => {
                      const Icon = item.icon;
                      const active = tab === item.id;
                      return (
                        <button
                          key={item.id}
                          type="button"
                          onClick={() => setTab(item.id)}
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
                          <Icon className={`h-4 w-4 shrink-0 ${active ? 'text-[var(--accent)]' : 'text-[var(--text-muted)]'}`} />
                          <div className="min-w-0 flex-1">
                            <p className="truncate text-xs font-semibold">{item.label}</p>
                            <p className="truncate text-[11px] text-[var(--text-muted)]">{item.subtitle}</p>
                          </div>
                          {typeof item.badge === 'number' && item.badge > 0 && (
                            <Badge tone={item.badgeTone === 'amber' ? 'amber' : 'neutral'}>{item.badge}</Badge>
                          )}
                        </button>
                      );
                    })}
                </div>
              </div>
            ))}
          </div>
        </aside>

        {/* Fluid Right Content Canvas */}
        <div className="min-w-0 flex-1 space-y-6">
          {/* TAB 1: MODERATION QUEUE & ALL REVIEWS */}
          {tab === 'queue' && (
            <>
              <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                  label="Average Rating"
                  value={summary && summary.total_reviews > 0 ? `${summary.average_rating.toFixed(1)} / 5` : '—'}
                  hint={`${counts.approved} published reviews`}
                  tone="emerald"
                />
                <StatCard
                  label="Recommend (CSAT)"
                  value={summary && summary.total_reviews > 0 ? `${summary.recommend_rate}%` : '—'}
                  hint={`${summary?.verified_count ?? 0} verified clients`}
                />
                <StatCard
                  label="Pending Queue"
                  value={counts.pending}
                  hint={counts.pending > 0 ? 'Awaiting approval' : 'All moderated'}
                />
                <StatCard
                  label="Featured on Home"
                  value={counts.featured}
                  hint={`${counts.active_invites} active invite link(s)`}
                />
              </div>

              {/* Filters & Bulk Actions */}
              <div className="df-card space-y-3 p-4">
                <div className="grid gap-3 md:grid-cols-12">
                  <div className="relative md:col-span-5">
                    <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-[var(--text-muted)]" />
                    <input
                      value={search}
                      onChange={(e) => {
                        setSearch(e.target.value);
                        setPage(1);
                      }}
                      placeholder="Search reviewer, email, company, headline..."
                      aria-label="Search reviews"
                      className="df-input pl-9 text-sm"
                    />
                  </div>
                  <div className="md:col-span-3">
                    <select
                      value={statusFilter}
                      onChange={(e) => {
                        setStatusFilter(e.target.value);
                        setPage(1);
                      }}
                      aria-label="Filter by status"
                      className="df-input text-sm"
                    >
                      <option value="all">All Statuses ({counts.all})</option>
                      <option value="pending">Pending ({counts.pending})</option>
                      <option value="approved">Approved ({counts.approved})</option>
                      <option value="hidden">Hidden ({counts.hidden})</option>
                      <option value="rejected">Rejected ({counts.rejected})</option>
                    </select>
                  </div>
                  <div className="md:col-span-3">
                    <select
                      value={categoryFilter}
                      onChange={(e) => {
                        setCategoryFilter(e.target.value);
                        setPage(1);
                      }}
                      aria-label="Filter by category"
                      className="df-input text-sm"
                    >
                      <option value="all">All Categories</option>
                      {REVIEW_CATEGORY_OPTIONS.map((opt) => (
                        <option key={opt.value} value={opt.value}>
                          {opt.label}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="flex items-center justify-end md:col-span-1">
                    <Button variant="ghost" size="sm" onClick={() => void loadReviews()} aria-label="Reload reviews">
                      <RefreshCcw className="h-4 w-4" />
                    </Button>
                  </div>
                </div>

                {selectedIds.length > 0 && (
                  <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-[var(--accent-border)] bg-[var(--accent-soft)] px-3.5 py-2 text-xs">
                    <span className="font-semibold text-[var(--accent-ink)]">
                      {selectedIds.length} review(s) selected
                    </span>
                    <div className="flex flex-wrap items-center gap-1.5">
                      <Button size="sm" variant="primary" loading={bulkBusy} onClick={() => void handleBulk('approve')}>
                        Approve
                      </Button>
                      <Button size="sm" variant="secondary" loading={bulkBusy} onClick={() => void handleBulk('feature')}>
                        Feature
                      </Button>
                      <Button size="sm" variant="secondary" loading={bulkBusy} onClick={() => void handleBulk('hide')}>
                        Hide
                      </Button>
                      <Button size="sm" variant="ghost" loading={bulkBusy} onClick={() => void handleBulk('reject')}>
                        Reject
                      </Button>
                    </div>
                  </div>
                )}
              </div>

              {loading ? (
                <TableSkeleton rows={5} />
              ) : error ? (
                <Alert tone="danger" title="Could not load reviews">
                  {error}
                </Alert>
              ) : reviews.length === 0 ? (
                <EmptyState
                  title="No customer reviews match these filters"
                  description="Generate a verified client review invite link or add an existing client testimonial."
                  action={
                    <Button variant="primary" size="sm" onClick={() => setTab('invites')}>
                      <Link2 className="h-3.5 w-3.5" /> Create Invite Link
                    </Button>
                  }
                />
              ) : (
                <div className="space-y-3">
                  <div className="flex items-center gap-2 px-1 text-xs text-[var(--text-muted)]">
                    <input
                      type="checkbox"
                      checked={allSelected}
                      onChange={(e) => setSelectedIds(e.target.checked ? reviews.map((r) => r.id) : [])}
                      aria-label="Select all reviews on page"
                      className="h-4 w-4 accent-[var(--accent)]"
                    />
                    <span>Select all on page</span>
                  </div>

                  {reviews.map((item) => (
                    <div key={item.id} className="df-card p-5">
                      <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex min-w-0 flex-1 items-start gap-3">
                          <input
                            type="checkbox"
                            checked={selectedIds.includes(item.id)}
                            onChange={() => toggleSelect(item.id)}
                            aria-label={`Select review by ${item.reviewer_name}`}
                            className="mt-1 h-4 w-4 shrink-0 accent-[var(--accent)]"
                          />
                          <div className="min-w-0 flex-1 space-y-1.5">
                            <div className="flex flex-wrap items-center gap-2">
                              <StarRatingDisplay rating={item.rating} size="sm" showNumeric />
                              <Badge tone={reviewStatusTone(item.status)}>{item.status}</Badge>
                              {item.is_verified && (
                                <Badge tone="emerald">
                                  <BadgeCheck className="h-3 w-3" /> Verified
                                </Badge>
                              )}
                              {item.is_featured && (
                                <Badge tone="emerald">
                                  <Sparkles className="h-3 w-3" /> Featured
                                </Badge>
                              )}
                              <Badge tone="neutral">{item.service_category_label}</Badge>
                              <span className="font-mono text-[10px] uppercase text-[var(--text-muted)]">
                                via {item.source}
                              </span>
                            </div>

                            <h3 className="text-sm font-bold text-[var(--text-primary)]">“{item.headline}”</h3>
                            <p className="text-xs leading-relaxed text-[var(--text-secondary)]">{item.body}</p>

                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 pt-1 text-xs text-[var(--text-muted)]">
                              <span className="font-semibold text-[var(--text-primary)]">{item.reviewer_name}</span>
                              {item.reviewer_company && <span>{item.reviewer_company}</span>}
                              {item.reviewer_email && (
                                <span className="inline-flex items-center gap-1 font-mono text-[11px]">
                                  <Mail className="h-3 w-3" /> {item.reviewer_email}
                                </span>
                              )}
                              {item.order_number && (
                                <span className="font-mono text-[11px] text-[var(--accent-ink)]">
                                  Order {item.order_number}
                                </span>
                              )}
                              {item.created_at && <span>· {formatDate(item.created_at)}</span>}
                            </div>

                            {item.moderation_note && (
                              <div className="rounded-lg border border-amber-500/30 bg-[var(--amber-soft)] px-3 py-1.5 text-[11px] text-[var(--amber-ink)]">
                                <strong>Safety / Moderation Note:</strong> {item.moderation_note}
                              </div>
                            )}

                            {item.admin_reply && (
                              <div className="rounded-lg border-l-2 border-[var(--accent)] bg-[var(--bg-subtle)] px-3 py-2 text-xs text-[var(--text-secondary)]">
                                <span className="font-mono text-[10px] font-semibold uppercase text-[var(--accent-ink)]">
                                  Founder Reply:
                                </span>{' '}
                                {item.admin_reply}
                              </div>
                            )}
                          </div>
                        </div>

                        <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                          {item.status !== 'approved' && (
                            <Button
                              size="sm"
                              variant="primary"
                              onClick={() => void quickPatch(item, { status: 'approved' }, 'Review approved and live!')}
                            >
                              <Check className="h-3.5 w-3.5" /> Approve
                            </Button>
                          )}
                          <Button size="sm" variant="secondary" onClick={() => openInspector(item)}>
                            <MessageSquareQuote className="h-3.5 w-3.5" /> Reply / Edit
                          </Button>
                          {item.status === 'approved' && (
                            <Button
                              size="sm"
                              variant="ghost"
                              onClick={() =>
                                void quickPatch(
                                  item,
                                  { is_featured: !item.is_featured },
                                  item.is_featured ? 'Unpinned from homepage.' : 'Featured on homepage!',
                                )
                              }
                            >
                              {item.is_featured ? 'Unfeature' : 'Feature'}
                            </Button>
                          )}
                          <Button
                            size="sm"
                            variant="ghost"
                            aria-label={`Delete review by ${item.reviewer_name}`}
                            onClick={() => setDeleteTarget(item)}
                          >
                            <Trash2 className="h-3.5 w-3.5 text-[var(--danger)]" />
                          </Button>
                        </div>
                      </div>
                    </div>
                  ))}

                  {meta && meta.last_page > 1 && <Pagination meta={meta} onPageChange={setPage} />}
                </div>
              )}
            </>
          )}

          {/* TAB 2: SIGNED CLIENT REVIEW INVITE LINKS */}
          {tab === 'invites' && (
            <div className="space-y-6">
              <div className="df-card p-5 sm:p-6">
                <div className="mb-4">
                  <h2 className="text-base font-bold text-[var(--text-primary)]">
                    Generate Signed Client Review Invite Link
                  </h2>
                  <p className="mt-1 text-xs text-[var(--text-secondary)]">
                    Send a personalized, one-time link to a client right after project delivery. Their name, company,
                    and project are pre-filled and their review earns the emerald <strong>Verified Client</strong> badge automatically.
                  </p>
                </div>

                <form onSubmit={(e) => void handleCreateInvite(e)} className="space-y-4">
                  <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Client Name *">
                      <input
                        required
                        value={inviteName}
                        onChange={(e) => setInviteName(e.target.value)}
                        placeholder="e.g. Sarah Jenkins"
                        className="df-input"
                      />
                    </Field>
                    <Field label="Client Email *">
                      <input
                        required
                        type="email"
                        value={inviteEmail}
                        onChange={(e) => setInviteEmail(e.target.value)}
                        placeholder="sarah@clientcorp.com"
                        className="df-input"
                      />
                    </Field>
                  </div>

                  <div className="grid gap-4 sm:grid-cols-3">
                    <Field label="Company">
                      <input
                        value={inviteCompany}
                        onChange={(e) => setInviteCompany(e.target.value)}
                        placeholder="ClientCorp Ltd"
                        className="df-input"
                      />
                    </Field>
                    <Field label="Role / Title">
                      <input
                        value={inviteRole}
                        onChange={(e) => setInviteRole(e.target.value)}
                        placeholder="CTO / Product Lead"
                        className="df-input"
                      />
                    </Field>
                    <Field label="Engagement Category *">
                      <select
                        value={inviteCategory}
                        onChange={(e) => setInviteCategory(e.target.value as ReviewServiceCategory)}
                        className="df-input"
                      >
                        {REVIEW_CATEGORY_OPTIONS.map((opt) => (
                          <option key={opt.value} value={opt.value}>
                            {opt.label}
                          </option>
                        ))}
                      </select>
                    </Field>
                  </div>

                  <div className="grid gap-4 sm:grid-cols-3">
                    <div className="sm:col-span-2">
                      <Field label="Delivered Project / Package Title">
                        <input
                          value={inviteProject}
                          onChange={(e) => setInviteProject(e.target.value)}
                          placeholder="e.g. Laravel 13 Multi-Tenant API Platform"
                          className="df-input"
                        />
                      </Field>
                    </div>
                    <Field label="Expires In (Days)">
                      <input
                        type="number"
                        min={1}
                        max={90}
                        value={inviteDays}
                        onChange={(e) => setInviteDays(Number(e.target.value) || 30)}
                        className="df-input font-mono"
                      />
                    </Field>
                  </div>

                  <label className="flex cursor-pointer items-center gap-2.5 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3.5 py-2.5 text-xs text-[var(--text-primary)]">
                    <input
                      type="checkbox"
                      checked={inviteAutoApprove}
                      onChange={(e) => setInviteAutoApprove(e.target.checked)}
                      className="h-4 w-4 accent-[var(--accent)]"
                    />
                    <span>
                      <strong>Auto-publish upon submission</strong> (still scanned by prompt/XSS safety guard)
                    </span>
                  </label>

                  <Button type="submit" variant="primary" loading={creatingInvite}>
                    <Link2 className="h-4 w-4" /> Generate Verified Invite Link
                  </Button>
                </form>
              </div>

              <div className="df-card p-5 sm:p-6">
                <div className="mb-4 flex items-center justify-between gap-2">
                  <h2 className="text-base font-bold text-[var(--text-primary)]">Issued Review Invitations</h2>
                  <Button variant="ghost" size="sm" onClick={() => void loadInvites()}>
                    <RefreshCcw className="h-3.5 w-3.5" /> Refresh
                  </Button>
                </div>

                {invitesLoading ? (
                  <TableSkeleton rows={3} />
                ) : invites.length === 0 ? (
                  <EmptyState
                    title="No invite links issued yet"
                    description="Create a signed invitation link above right after completing a client milestone."
                  />
                ) : (
                  <div className="space-y-3">
                    {invites.map((inv) => (
                      <div
                        key={inv.id}
                        className="flex flex-col justify-between gap-3 rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4 sm:flex-row sm:items-center"
                      >
                        <div className="min-w-0 flex-1 space-y-1">
                          <div className="flex flex-wrap items-center gap-2">
                            <span className="text-sm font-semibold text-[var(--text-primary)]">{inv.client_name}</span>
                            {inv.client_company && (
                              <span className="text-xs text-[var(--text-muted)]">· {inv.client_company}</span>
                            )}
                            <Badge tone={inviteStatusTone(inv.status)}>{inv.status}</Badge>
                            {inv.auto_approve && <Badge tone="neutral">Auto-publish</Badge>}
                          </div>
                          <p className="font-mono text-[11px] text-[var(--text-muted)]">
                            {inv.client_email}
                            {inv.project_title ? ` · ${inv.project_title}` : ''}
                            {inv.expires_at ? ` · Expires ${formatDate(inv.expires_at)}` : ''}
                          </p>
                          <code className="block truncate rounded bg-[var(--bg-surface)] px-2 py-1 font-mono text-[11px] text-[var(--accent-ink)]">
                            {inv.invite_url}
                          </code>
                        </div>

                        <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                          <CopyButton text={inv.invite_url} label="Link" />
                          <CopyButton text={buildOutreachText(inv)} label="Message" />
                          <Button
                            size="sm"
                            variant="ghost"
                            aria-label={`Revoke invite for ${inv.client_name}`}
                            onClick={() => setRevokeTarget(inv)}
                          >
                            <Trash2 className="h-3.5 w-3.5 text-[var(--danger)]" />
                          </Button>
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            </div>
          )}

          {/* TAB 3: ADD VERIFIED TESTIMONIAL MANUALLY */}
          {tab === 'manual' && (
            <div className="df-card p-5 sm:p-6">
              <div className="mb-5">
                <h2 className="text-base font-bold text-[var(--text-primary)]">
                  Record Verified Client Testimonial
                </h2>
                <p className="mt-1 text-xs text-[var(--text-secondary)]">
                  Import authentic feedback received via Email, Telegram, LinkedIn, or Upwork directly into the verified
                  review showcase with full audit logging.
                </p>
              </div>

              <form onSubmit={(e) => void handleCreateManual(e)} className="space-y-4">
                <div className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4">
                  <p className="mb-2 text-xs font-semibold uppercase tracking-wider text-[var(--text-muted)]">
                    Client Rating *
                  </p>
                  <StarRatingInput value={manualRating} onChange={setManualRating} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                  <Field label="Client Name *">
                    <input required value={manualName} onChange={(e) => setManualName(e.target.value)} className="df-input" />
                  </Field>
                  <Field label="Client Email (Private)">
                    <input type="email" value={manualEmail} onChange={(e) => setManualEmail(e.target.value)} className="df-input" />
                  </Field>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                  <Field label="Role / Title">
                    <input value={manualRole} onChange={(e) => setManualRole(e.target.value)} placeholder="Founder / CTO" className="df-input" />
                  </Field>
                  <Field label="Company">
                    <input value={manualCompany} onChange={(e) => setManualCompany(e.target.value)} className="df-input" />
                  </Field>
                  <Field label="Location">
                    <input value={manualLocation} onChange={(e) => setManualLocation(e.target.value)} placeholder="New York, US" className="df-input" />
                  </Field>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                  <Field label="Engagement Category *">
                    <select
                      value={manualCategory}
                      onChange={(e) => setManualCategory(e.target.value as ReviewServiceCategory)}
                      className="df-input"
                    >
                      {REVIEW_CATEGORY_OPTIONS.map((opt) => (
                        <option key={opt.value} value={opt.value}>
                          {opt.label}
                        </option>
                      ))}
                    </select>
                  </Field>
                  <Field label="Project Title">
                    <input value={manualProject} onChange={(e) => setManualProject(e.target.value)} className="df-input" />
                  </Field>
                </div>

                <Field label="Headline *">
                  <input required minLength={4} value={manualHeadline} onChange={(e) => setManualHeadline(e.target.value)} className="df-input" />
                </Field>

                <Field label="Client Quote / Review Body *">
                  <textarea required minLength={15} rows={4} value={manualBody} onChange={(e) => setManualBody(e.target.value)} className="df-input resize-y" />
                </Field>

                <div className="grid gap-4 sm:grid-cols-2">
                  <Field label="Outcome Highlight Badge">
                    <input value={manualOutcome} onChange={(e) => setManualOutcome(e.target.value)} placeholder="e.g. Zero-downtime cutover · 3x throughput" className="df-input" />
                  </Field>
                  <Field label="Optional Founder Reply">
                    <input value={manualReply} onChange={(e) => setManualReply(e.target.value)} placeholder="Thank you note shown publicly..." className="df-input" />
                  </Field>
                </div>

                <label className="flex cursor-pointer items-center gap-2 text-xs text-[var(--text-primary)]">
                  <input
                    type="checkbox"
                    checked={manualFeatured}
                    onChange={(e) => setManualFeatured(e.target.checked)}
                    className="h-4 w-4 accent-[var(--accent)]"
                  />
                  <span>Pin immediately to Homepage Featured Reviews</span>
                </label>

                <Button type="submit" variant="primary" loading={creatingManual}>
                  <Send className="h-4 w-4" /> Publish Verified Testimonial
                </Button>
              </form>
            </div>
          )}

          {/* TAB 4: CSAT ANALYTICS & MAINTENANCE PLAYBOOK */}
          {tab === 'analytics' && (
            <div className="space-y-6">
              {summary && (
                <div className="df-card space-y-5 p-6">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                      <h2 className="text-base font-bold text-[var(--text-primary)]">Live CSAT Score Breakdown</h2>
                      <p className="text-xs text-[var(--text-secondary)]">
                        Aggregated from {summary.total_reviews} approved review(s) · Automatically exposed as Schema.org
                        `AggregateRating` JSON-LD and AI Brain social proof.
                      </p>
                    </div>
                    <Badge tone="emerald">{summary.average_rating.toFixed(1)} ★ ({summary.recommend_rate}% CSAT)</Badge>
                  </div>
                  <RatingDistributionBars summary={summary} />
                  <TrustPillarsBar summary={summary} />
                </div>
              )}

              <div className="df-card space-y-4 p-6">
                <div className="flex items-center gap-2">
                  <ShieldCheck className="h-5 w-5 text-[var(--accent)]" />
                  <h2 className="text-base font-bold text-[var(--text-primary)]">
                    Client Review Maintenance &amp; Conversion SOP
                  </h2>
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                  {[
                    {
                      step: '01 · Post-Delivery Trigger',
                      title: 'Issue a Signed Invite Link Within 24h',
                      body: 'Right after production launch or milestone sign-off, create a one-time invite link in the Invite tab and paste the pre-formatted message into Telegram or Email.',
                    },
                    {
                      step: '02 · Verified Purchase Loop',
                      title: 'Capture Marketplace Buyer Reviews',
                      body: 'Buyers with paid orders automatically see a "Leave Verified Review" button in My Orders, attaching a Verified Purchase badge to both the package and homepage.',
                    },
                    {
                      step: '03 · Active Founder Replies',
                      title: 'Reply to Every Review Within 48h',
                      body: 'Posting a brief, technical Founder Reply proves active ownership and directly increases prospective client trust and inquiry conversion.',
                    },
                    {
                      step: '04 · AI Brain & SEO Sync',
                      title: 'Zero-Touch Rich Snippets & AI Grounding',
                      body: 'Approved reviews automatically feed Schema.org AggregateRating JSON-LD, the MCP `client_reviews` tool, and the AI Brain concierge responses.',
                    },
                  ].map((card) => (
                    <div
                      key={card.step}
                      className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4"
                    >
                      <p className="font-mono text-[10px] font-semibold uppercase tracking-wider text-[var(--accent-ink)]">
                        {card.step}
                      </p>
                      <h3 className="mt-1 text-sm font-bold text-[var(--text-primary)]">{card.title}</h3>
                      <p className="mt-1 text-xs leading-relaxed text-[var(--text-secondary)]">{card.body}</p>
                    </div>
                  ))}
                </div>
              </div>
            </div>
          )}
        </div>
      </div>

      {/* Review Moderation & Founder Reply Modal */}
      <Modal
        open={activeReview !== null}
        onClose={() => setActiveReview(null)}
        maxWidth="2xl"
        title={activeReview ? `Moderate & Reply — ${activeReview.reviewer_name}` : 'Moderate Review'}
      >
        <p className="mb-4 text-xs text-[var(--text-secondary)]">
          Update visibility, verification badges, measurable outcome pill, and publish an official Founder response.
        </p>
        {activeReview && (
          <form onSubmit={(e) => void saveInspector(e)} className="space-y-4">
            <div className="rounded-xl border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-4">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <StarRatingDisplay rating={activeReview.rating} size="sm" showNumeric />
                <span className="font-mono text-[11px] text-[var(--text-muted)]">
                  {activeReview.service_category_label} · via {activeReview.source}
                </span>
              </div>
              <p className="mt-2 text-sm font-bold text-[var(--text-primary)]">“{activeReview.headline}”</p>
              <p className="mt-1 text-xs leading-relaxed text-[var(--text-secondary)]">{activeReview.body}</p>
            </div>

            <div className="grid gap-4 sm:grid-cols-3">
              <Field label="Moderation Status">
                <select
                  value={statusDraft}
                  onChange={(e) => setStatusDraft(e.target.value as AdminCustomerReviewItem['status'])}
                  className="df-input"
                >
                  <option value="approved">Approved (Public)</option>
                  <option value="pending">Pending Review</option>
                  <option value="hidden">Hidden (Archived)</option>
                  <option value="rejected">Rejected</option>
                </select>
              </Field>
              <div className="flex items-end">
                <label className="flex min-h-10 w-full cursor-pointer items-center gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3 text-xs font-medium text-[var(--text-primary)]">
                  <input
                    type="checkbox"
                    checked={verifiedDraft}
                    onChange={(e) => setVerifiedDraft(e.target.checked)}
                    className="h-4 w-4 accent-[var(--accent)]"
                  />
                  Verified Badge
                </label>
              </div>
              <div className="flex items-end">
                <label className="flex min-h-10 w-full cursor-pointer items-center gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-3 text-xs font-medium text-[var(--text-primary)]">
                  <input
                    type="checkbox"
                    checked={featuredDraft}
                    onChange={(e) => setFeaturedDraft(e.target.checked)}
                    className="h-4 w-4 accent-[var(--accent)]"
                  />
                  Feature on Home
                </label>
              </div>
            </div>

            <Field label="Measurable Outcome Pill" hint="Optional concise result highlight displayed on the public card">
              <input
                maxLength={140}
                value={outcomeDraft}
                onChange={(e) => setOutcomeDraft(e.target.value)}
                placeholder="e.g. Zero downtime migration · 2.5x faster API"
                className="df-input"
              />
            </Field>

            <Field label="Official Founder Public Reply" hint="Shown publicly beneath the client's review — leave blank to clear">
              <textarea
                rows={3}
                maxLength={1500}
                value={replyDraft}
                onChange={(e) => setReplyDraft(e.target.value)}
                placeholder="Thank the client and highlight a concrete collaboration detail..."
                className="df-input resize-y"
              />
            </Field>

            <Field label="Private Moderation Note" hint="Admin-only internal note (never exposed publicly)">
              <input
                maxLength={500}
                value={noteDraft}
                onChange={(e) => setNoteDraft(e.target.value)}
                placeholder="Internal audit note..."
                className="df-input"
              />
            </Field>

            <div className="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-4">
              <div className="flex items-center gap-1.5">
                <Button
                  type="button"
                  size="sm"
                  variant="ghost"
                  onClick={() => setStatusDraft('hidden')}
                >
                  <EyeOff className="h-3.5 w-3.5" /> Hide
                </Button>
                <Button
                  type="button"
                  size="sm"
                  variant="ghost"
                  onClick={() => setStatusDraft('rejected')}
                >
                  <XCircle className="h-3.5 w-3.5" /> Reject
                </Button>
              </div>
              <div className="flex items-center gap-2">
                <Button type="button" variant="ghost" onClick={() => setActiveReview(null)}>
                  Cancel
                </Button>
                <Button type="submit" variant="primary" loading={savingReview}>
                  <CheckCircle2 className="h-3.5 w-3.5" /> Save Changes
                </Button>
              </div>
            </div>
          </form>
        )}
      </Modal>

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete Customer Review?"
        description={
          deleteTarget
            ? `Permanently delete the ${deleteTarget.rating}/5 review from ${deleteTarget.reviewer_name}? This action is recorded in the audit log.`
            : ''
        }
        confirmLabel="Delete Review"
        onConfirm={confirmDeleteReview}
        onClose={() => setDeleteTarget(null)}
      />

      <ConfirmDialog
        open={revokeTarget !== null}
        title="Remove Review Invitation Link?"
        description={
          revokeTarget
            ? `Revoke the client review invitation for ${revokeTarget.client_name} (${revokeTarget.client_email})?`
            : ''
        }
        confirmLabel="Remove Invite"
        onConfirm={confirmRevokeInvite}
        onClose={() => setRevokeTarget(null)}
      />
    </div>
  );
}
