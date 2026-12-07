import React, { useCallback, useEffect, useState } from 'react';
import {
  BrainCircuit,
  CheckCircle2,
  Edit3,
  FileText,
  History,
  Plus,
  RefreshCcw,
  ShieldAlert,
  ShieldCheck,
  Sparkles,
  ThumbsDown,
  ThumbsUp,
  Trash2,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import {
  Alert,
  Badge,
  Button,
  ConfirmDialog,
  EmptyState,
  Modal,
  PageLoader,
  StatCard,
  formatDate,
} from '@/design-system';
import type {
  AiBrainOverviewPayload,
  AiKnowledgeEntryItem,
  AiLearningRunItem,
} from '@/types/api';

const CATEGORY_LABELS: Record<AiKnowledgeEntryItem['category'], string> = {
  faq: 'Client FAQ',
  pricing_rule: 'Pricing Rule',
  architecture_pattern: 'Architecture Pattern',
  objection_handling: 'Objection Handling',
  client_case: 'Client Case Study',
  custom_instruction: 'Custom Instruction',
};

const SOURCE_LABELS: Record<AiKnowledgeEntryItem['source_type'], string> = {
  manual: 'Manual Tuning',
  self_learned_admin: 'Admin Reply Auto-Learn',
  self_learned_conversation: 'Self-Trained (LLM)',
  self_learned_document: 'Document Insight',
};

type StatusFilter = '' | 'approved' | 'pending_review' | 'quarantined';

function entryStatusTone(status: AiKnowledgeEntryItem['status']): 'emerald' | 'amber' | 'danger' {
  if (status === 'approved') return 'emerald';
  if (status === 'quarantined') return 'danger';
  return 'amber';
}

export function BrainLearningStudioTab({
  notify,
}: {
  notify: (message: string, tone?: 'success' | 'error' | 'info') => void;
}) {
  const [overview, setOverview] = useState<AiBrainOverviewPayload | null>(null);
  const [statusFilter, setStatusFilter] = useState<StatusFilter>('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [training, setTraining] = useState(false);
  const [busyEntryId, setBusyEntryId] = useState<number | null>(null);

  // Create / Edit Modal state
  const [modalOpen, setModalOpen] = useState(false);
  const [editingEntry, setEditingEntry] = useState<AiKnowledgeEntryItem | null>(null);
  const [formCategory, setFormCategory] = useState<AiKnowledgeEntryItem['category']>('faq');
  const [formTitle, setFormTitle] = useState('');
  const [formKeywords, setFormKeywords] = useState('');
  const [formContent, setFormContent] = useState('');
  const [formConfidence, setFormConfidence] = useState(92);
  const [formStatus, setFormStatus] = useState<AiKnowledgeEntryItem['status']>('approved');
  const [savingEntry, setSavingEntry] = useState(false);

  // Delete Confirmation Dialog
  const [deleteTarget, setDeleteTarget] = useState<AiKnowledgeEntryItem | null>(null);
  const [deleting, setDeleting] = useState(false);

  const loadOverview = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const qs = statusFilter ? `?status=${encodeURIComponent(statusFilter)}` : '';
      const res = await api.get<AiBrainOverviewPayload>(`/admin/automation/brain${qs}`);
      setOverview(res);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load AI Brain learning studio.');
    } finally {
      setLoading(false);
    }
  }, [statusFilter]);

  useEffect(() => {
    void loadOverview();
  }, [loadOverview]);

  const openCreateModal = () => {
    setEditingEntry(null);
    setFormCategory('faq');
    setFormTitle('');
    setFormKeywords('');
    setFormContent('');
    setFormConfidence(95);
    setFormStatus('approved');
    setModalOpen(true);
  };

  const openEditModal = (entry: AiKnowledgeEntryItem) => {
    setEditingEntry(entry);
    setFormCategory(entry.category);
    setFormTitle(entry.title);
    setFormKeywords(entry.trigger_keywords.join(', '));
    setFormContent(entry.content);
    setFormConfidence(entry.confidence_score);
    setFormStatus(entry.status);
    setModalOpen(true);
  };

  const handleSaveEntry = async (e: React.FormEvent) => {
    e.preventDefault();
    setSavingEntry(true);
    const keywords = formKeywords
      .split(',')
      .map((k) => k.trim())
      .filter((k) => k.length > 0);

    const payload = {
      category: formCategory,
      title: formTitle.trim(),
      trigger_keywords: keywords,
      content: formContent.trim(),
      confidence_score: formConfidence,
      status: formStatus,
    };

    try {
      if (editingEntry) {
        const res = await api.put<{ message: string; entry: AiKnowledgeEntryItem }>(
          `/admin/automation/brain/entries/${editingEntry.id}`,
          payload,
        );
        notify(res.message, 'success');
      } else {
        const res = await api.post<{ message: string; entry: AiKnowledgeEntryItem }>(
          '/admin/automation/brain/entries',
          payload,
        );
        notify(res.message, 'success');
      }
      setModalOpen(false);
      await loadOverview();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not save training entry.', 'error');
    } finally {
      setSavingEntry(false);
    }
  };

  const handleQuickStatus = async (entry: AiKnowledgeEntryItem, nextStatus: AiKnowledgeEntryItem['status']) => {
    setBusyEntryId(entry.id);
    try {
      const res = await api.put<{ message: string }>(`/admin/automation/brain/entries/${entry.id}`, {
        status: nextStatus,
      });
      notify(res.message, 'success');
      await loadOverview();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Status update failed.', 'error');
    } finally {
      setBusyEntryId(null);
    }
  };

  const handleConfirmDelete = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      const res = await api.delete<{ message: string }>(`/admin/automation/brain/entries/${deleteTarget.id}`);
      notify(res.message, 'success');
      setDeleteTarget(null);
      await loadOverview();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not delete knowledge entry.', 'error');
    } finally {
      setDeleting(false);
    }
  };

  const handleTrainNow = async () => {
    setTraining(true);
    try {
      const res = await api.post<{ message: string; run: AiLearningRunItem }>('/admin/automation/brain/train');
      notify(res.message, 'success');
      await loadOverview();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Self-training cycle failed.', 'error');
    } finally {
      setTraining(false);
    }
  };

  if (loading && !overview) return <PageLoader label="Loading Self-Learning AI Brain Studio..." />;
  if (error || !overview) {
    return (
      <Alert tone="danger" title="Self-Learning Studio unavailable">
        {error ?? 'Could not retrieve AI Brain metrics.'}
      </Alert>
    );
  }

  const { stats, entries, runs } = overview;

  return (
    <div className="space-y-6">
      {/* Telemetry KPI Row */}
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <StatCard
          label="Approved Memories"
          value={String(stats.approved_entries)}
          hint="Live in AI system prompt"
          tone="emerald"
        />
        <StatCard
          label="Pending Review"
          value={String(stats.pending_review)}
          hint="Self-learned awaiting approval"
        />
        <StatCard
          label="Quarantined"
          value={String(stats.quarantined_entries)}
          hint="Blocked prompt/price poisoning"
        />
        <StatCard
          label="Visitor Feedback"
          value={`${stats.helpful_votes} / ${stats.unhelpful_votes}`}
          hint="Helpful vs. needs tuning"
        />
        <StatCard
          label="Client Docs Stored"
          value={String(stats.documents_stored)}
          hint="Private scanned bot storage"
        />
      </div>

      {/* Action & Anti-Poisoning Command Bar */}
      <div className="df-card flex flex-wrap items-center justify-between gap-4 p-5">
        <div className="min-w-0 flex-1 space-y-1">
          <div className="flex flex-wrap items-center gap-2">
            <BrainCircuit className="h-5 w-5 text-[var(--accent)]" />
            <h2 className="text-base font-bold text-[var(--text-primary)]">
              Self-Learning &amp; Data-Tuning Memory Vault
            </h2>
            <Badge tone="emerald">
              <ShieldCheck className="h-3 w-3" /> OWASP ASI06 Guarded
            </Badge>
          </div>
          <p className="text-xs leading-relaxed text-[var(--text-secondary)]">
            Only <strong>Approved</strong> entries shape live AI Brain replies and pricing rules. Unverified visitor
            conversations are PII-scrubbed, risk-scored, and staged as <strong>Pending Review</strong> (or{' '}
            <strong>Quarantined</strong>) to stop memory poisoning. Admin replies auto-learn immediately.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button type="button" size="sm" variant="secondary" onClick={openCreateModal}>
            <Plus className="h-3.5 w-3.5" /> Add Tuning Entry
          </Button>
          <Button type="button" size="sm" variant="primary" loading={training} onClick={() => void handleTrainNow()}>
            <Sparkles className="h-3.5 w-3.5" /> Train AI Brain Now
          </Button>
        </div>
      </div>

      {/* Status Filter Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap gap-1.5" role="group" aria-label="Filter knowledge entries by status">
          {(
            [
              { value: '', label: 'All Memories' },
              { value: 'approved', label: `Approved (${stats.approved_entries})` },
              { value: 'pending_review', label: `Pending Review (${stats.pending_review})` },
              { value: 'quarantined', label: `Quarantined (${stats.quarantined_entries})` },
            ] as Array<{ value: StatusFilter; label: string }>
          ).map((pill) => (
            <button
              key={pill.value || 'all'}
              type="button"
              onClick={() => setStatusFilter(pill.value)}
              aria-pressed={statusFilter === pill.value}
              className={`min-h-9 cursor-pointer rounded-lg border px-3 py-1.5 font-mono text-xs transition-colors ${
                statusFilter === pill.value
                  ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                  : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
              }`}
            >
              {pill.label}
            </button>
          ))}
        </div>

        <Button type="button" size="sm" variant="secondary" onClick={() => void loadOverview()}>
          <RefreshCcw className="h-3.5 w-3.5" /> Refresh
        </Button>
      </div>

      {/* Knowledge Memory Cards */}
      {entries.length === 0 ? (
        <EmptyState
          title="No AI Brain memories in this filter"
          description="Click 'Add Tuning Entry' to teach custom FAQs, pricing calibration rules, or architecture patterns, or click 'Train AI Brain Now' to distill insights from real client conversations."
        />
      ) : (
        <div className="space-y-3">
          {entries.map((entry) => (
            <div key={entry.id} className="df-card space-y-3 p-5">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1 space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-sm font-bold text-[var(--text-primary)]">{entry.title}</span>
                    <Badge tone={entryStatusTone(entry.status)}>{entry.status.replace(/_/g, ' ')}</Badge>
                    <Badge tone="neutral">{CATEGORY_LABELS[entry.category] ?? entry.category}</Badge>
                    <Badge tone="neutral">{SOURCE_LABELS[entry.source_type] ?? entry.source_type}</Badge>
                    {entry.risk_score > 0 && (
                      <Badge tone={entry.risk_score >= 45 ? 'danger' : 'amber'}>
                        <ShieldAlert className="h-3 w-3" /> Risk {entry.risk_score}/100
                      </Badge>
                    )}
                  </div>
                  <p className="text-xs leading-relaxed text-[var(--text-secondary)] whitespace-pre-line">
                    {entry.content}
                  </p>
                </div>

                <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                  {entry.status !== 'approved' && (
                    <Button
                      type="button"
                      size="sm"
                      variant="primary"
                      loading={busyEntryId === entry.id}
                      onClick={() => void handleQuickStatus(entry, 'approved')}
                    >
                      <CheckCircle2 className="h-3.5 w-3.5" /> Approve
                    </Button>
                  )}
                  {entry.status !== 'quarantined' && (
                    <Button
                      type="button"
                      size="sm"
                      variant="secondary"
                      loading={busyEntryId === entry.id}
                      onClick={() => void handleQuickStatus(entry, 'quarantined')}
                    >
                      <ShieldAlert className="h-3.5 w-3.5" /> Quarantine
                    </Button>
                  )}
                  <Button type="button" size="sm" variant="secondary" onClick={() => openEditModal(entry)}>
                    <Edit3 className="h-3.5 w-3.5" /> Edit
                  </Button>
                  <Button
                    type="button"
                    size="sm"
                    variant="secondary"
                    aria-label={`Delete ${entry.title}`}
                    onClick={() => setDeleteTarget(entry)}
                  >
                    <Trash2 className="h-3.5 w-3.5 text-[var(--danger-ink)]" />
                  </Button>
                </div>
              </div>

              <div className="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border-hairline)] pt-2.5 text-[11px] text-[var(--text-muted)]">
                <div className="flex flex-wrap items-center gap-1.5">
                  {entry.trigger_keywords.length > 0 ? (
                    entry.trigger_keywords.map((kw) => (
                      <span
                        key={kw}
                        className="rounded border border-[var(--border-hairline)] bg-[var(--bg-subtle)] px-1.5 py-0.5 font-mono text-[10px] text-[var(--text-secondary)]"
                      >
                        #{kw}
                      </span>
                    ))
                  ) : (
                    <span className="font-mono text-[10px]">Global rule</span>
                  )}
                </div>

                <div className="flex flex-wrap items-center gap-3 font-mono text-[10.5px] tabular-nums">
                  <span>Confidence {entry.confidence_score}%</span>
                  <span>Used {entry.usage_count}×</span>
                  <span className="inline-flex items-center gap-1 text-[var(--accent)]">
                    <ThumbsUp className="h-3 w-3" /> {entry.helpful_votes}
                  </span>
                  <span className="inline-flex items-center gap-1">
                    <ThumbsDown className="h-3 w-3" /> {entry.unhelpful_votes}
                  </span>
                  <span>Updated {formatDate(entry.updated_at)}</span>
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Self-Training Run Audit History */}
      <div className="df-card overflow-hidden">
        <div className="flex items-center justify-between border-b border-[var(--border-hairline)] px-5 py-4">
          <div className="flex items-center gap-2">
            <History className="h-4 w-4 text-[var(--accent)]" />
            <h3 className="text-sm font-bold text-[var(--text-primary)]">Autonomous Self-Training Run History</h3>
          </div>
          <span className="font-mono text-[11px] text-[var(--text-muted)]">
            Scheduled daily at 04:15 + manual triggers
          </span>
        </div>

        {runs.length === 0 ? (
          <div className="p-5 text-xs text-[var(--text-muted)]">
            No self-training runs recorded yet. Click <strong>Train AI Brain Now</strong> above to run your first
            distillation pass.
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="border-b border-[var(--border-hairline)] bg-[var(--bg-subtle)] font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">
                <tr>
                  <th className="px-4 py-2.5">Trigger</th>
                  <th className="px-4 py-2.5">Engine / Model</th>
                  <th className="px-4 py-2.5 text-right">Scanned</th>
                  <th className="px-4 py-2.5 text-right">Created</th>
                  <th className="px-4 py-2.5 text-right">Quarantined</th>
                  <th className="px-4 py-2.5 text-right">Duration</th>
                  <th className="px-4 py-2.5">Summary</th>
                  <th className="px-4 py-2.5 text-right">Timestamp</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--border-hairline)]">
                {runs.map((run) => (
                  <tr key={run.id} className="hover:bg-[var(--bg-subtle)]/40">
                    <td className="px-4 py-3 font-mono">
                      <Badge tone={run.trigger_type === 'manual' ? 'emerald' : 'neutral'}>{run.trigger_type}</Badge>
                    </td>
                    <td className="px-4 py-3 font-mono text-[11px] text-[var(--text-secondary)]">
                      {run.provider_name ?? 'Deterministic'}{' '}
                      {run.model_name ? <span className="text-[var(--text-muted)]">({run.model_name})</span> : null}
                    </td>
                    <td className="px-4 py-3 text-right font-mono tabular-nums">{run.conversations_scanned}</td>
                    <td className="px-4 py-3 text-right font-mono font-semibold tabular-nums text-[var(--accent)]">
                      +{run.entries_created}
                    </td>
                    <td className="px-4 py-3 text-right font-mono tabular-nums">
                      {run.quarantined_count > 0 ? (
                        <span className="font-semibold text-[var(--danger-ink)]">{run.quarantined_count}</span>
                      ) : (
                        '0'
                      )}
                    </td>
                    <td className="px-4 py-3 text-right font-mono tabular-nums text-[var(--text-muted)]">
                      {run.duration_ms}ms
                    </td>
                    <td className="max-w-xs truncate px-4 py-3 text-[var(--text-secondary)]" title={run.summary ?? ''}>
                      {run.summary ?? '—'}
                    </td>
                    <td className="px-4 py-3 text-right font-mono text-[11px] text-[var(--text-muted)]">
                      {formatDate(run.created_at)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Add / Edit Data-Tuning Entry Modal */}
      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editingEntry ? 'Edit AI Brain Tuning Entry' : 'Add AI Brain Tuning Entry'}
        maxWidth="lg"
      >
        <form onSubmit={(e) => void handleSaveEntry(e)} className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Memory Category *</label>
              <select
                value={formCategory}
                onChange={(e) => setFormCategory(e.target.value as AiKnowledgeEntryItem['category'])}
                className="df-input text-xs"
              >
                {Object.entries(CATEGORY_LABELS).map(([val, label]) => (
                  <option key={val} value={val}>
                    {label}
                  </option>
                ))}
              </select>
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Approval Status *</label>
              <select
                value={formStatus}
                onChange={(e) => setFormStatus(e.target.value as AiKnowledgeEntryItem['status'])}
                className="df-input text-xs"
              >
                <option value="approved">Approved (Active in AI Brain)</option>
                <option value="pending_review">Pending Review (Staged)</option>
                <option value="quarantined">Quarantined (Blocked)</option>
              </select>
            </div>
          </div>

          <div>
            <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Entry Title *</label>
            <input
              required
              minLength={3}
              maxLength={180}
              value={formTitle}
              onChange={(e) => setFormTitle(e.target.value)}
              placeholder="e.g. Multi-Vendor Marketplace Delivery & Milestone Policy"
              className="df-input text-xs"
            />
          </div>

          <div className="grid gap-4 sm:grid-cols-3">
            <div className="sm:col-span-2">
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                Trigger Keywords (comma-separated)
              </label>
              <input
                value={formKeywords}
                onChange={(e) => setFormKeywords(e.target.value)}
                placeholder="ecommerce, bkash, marketplace, pricing, timeline"
                className="df-input font-mono text-xs"
              />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">
                Confidence ({formConfidence}%)
              </label>
              <input
                type="range"
                min={10}
                max={100}
                value={formConfidence}
                onChange={(e) => setFormConfidence(Number(e.target.value))}
                className="mt-2 w-full accent-[var(--accent)]"
              />
            </div>
          </div>

          <div>
            <label className="mb-1 flex items-center justify-between text-xs font-medium text-[var(--text-secondary)]">
              <span>Tuned Knowledge / Pricing Guidance *</span>
              <span className="font-mono text-[10px] text-[var(--text-muted)]">
                For Pricing Rules, include e.g. "+10%" to calibrate estimates (bounded 0.85x–1.35x)
              </span>
            </label>
            <textarea
              required
              minLength={10}
              maxLength={2500}
              rows={5}
              value={formContent}
              onChange={(e) => setFormContent(e.target.value)}
              placeholder="Write clear, human-grade guidance the AI Brain should apply when advising clients..."
              className="df-input text-xs leading-relaxed"
            />
          </div>

          <div className="flex justify-end gap-2 border-t border-[var(--border-hairline)] pt-3">
            <Button type="button" size="sm" variant="secondary" onClick={() => setModalOpen(false)}>
              Cancel
            </Button>
            <Button type="submit" size="sm" variant="primary" loading={savingEntry}>
              <FileText className="h-3.5 w-3.5" /> {editingEntry ? 'Save Changes' : 'Save to AI Brain'}
            </Button>
          </div>
        </form>
      </Modal>

      {/* Semantic Delete Confirmation */}
      <ConfirmDialog
        open={Boolean(deleteTarget)}
        onClose={() => setDeleteTarget(null)}
        onConfirm={() => void handleConfirmDelete()}
        loading={deleting}
        tone="danger"
        title="Delete AI Brain memory entry?"
        description={`"${deleteTarget?.title ?? ''}" will be permanently removed from the AI Brain memory vault.`}
        confirmLabel="Delete Memory"
      />
    </div>
  );
}
