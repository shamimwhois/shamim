import { useCallback, useEffect, useState } from 'react';
import {
  Activity,
  CheckCircle2,
  Clock,
  Megaphone,
  RefreshCcw,
  Save,
  Server,
  ShieldCheck,
  Terminal,
  Trash2,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Alert, Badge, Button, CopyButton, PageLoader } from '@/design-system';
import type { SiteAnnouncementConfig, SystemDiagnosticsPayload } from '@/types/api';

export function AnnouncementBannerPanel({
  initial,
  onSaved,
}: {
  initial: SiteAnnouncementConfig;
  onSaved: (next: SiteAnnouncementConfig) => Promise<void> | void;
}) {
  const { notify } = useApp();
  const [form, setForm] = useState<SiteAnnouncementConfig>(initial);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setForm(initial);
  }, [initial]);

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const res = await api.put<{ message: string; announcement: SiteAnnouncementConfig }>(
        '/admin/settings/announcement',
        form,
      );
      notify(res.message, 'success');
      await onSaved(res.announcement);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not update announcement banner.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const previewStyles = {
    accent: 'border-[var(--accent-border)] bg-[var(--accent-soft)] text-[var(--accent-ink)]',
    amber: 'border-amber-500/30 bg-[var(--amber-soft)] text-[var(--amber-ink)]',
    neutral: 'border-[var(--border-strong)] bg-[var(--bg-subtle)] text-[var(--text-primary)]',
  }[form.tone];

  return (
    <form onSubmit={(e) => void handleSave(e)} className="df-card space-y-5 p-6">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-hairline)] pb-4">
        <div>
          <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
            <Megaphone className="h-4 w-4 text-[var(--accent)]" /> Global Public Announcement Bar
          </h2>
          <p className="mt-1 text-xs text-[var(--text-secondary)]">
            Display a slim, dismissible status banner across all public portfolio pages for hiring availability, launches, or consulting openings.
          </p>
        </div>
        <button
          type="button"
          role="switch"
          aria-checked={form.enabled}
          onClick={() => setForm((prev) => ({ ...prev, enabled: !prev.enabled }))}
          className={`inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-lg border px-3 py-1.5 font-mono text-xs font-semibold transition-colors ${
            form.enabled
              ? 'border-[var(--accent)] bg-[var(--accent)] text-[var(--accent-fg)]'
              : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]'
          }`}
        >
          <span>{form.enabled ? 'Banner Active' : 'Banner Off'}</span>
        </button>
      </div>

      {/* Live Preview Strip */}
      <div className="space-y-1.5">
        <p className="font-mono text-[10px] uppercase tracking-wider text-[var(--text-muted)]">Live Top-Bar Preview</p>
        <div className={`flex flex-wrap items-center justify-center gap-2 rounded-lg border px-4 py-2.5 text-xs font-medium ${previewStyles}`}>
          <Megaphone className="h-3.5 w-3.5 shrink-0" />
          <span>{form.text.trim() || 'Q4 Principal Laravel Consulting & Architecture Audit Slots Now Open.'}</span>
          {form.cta_label.trim() && (
            <span className="underline underline-offset-2 font-semibold">{form.cta_label} →</span>
          )}
        </div>
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Announcement Message</label>
          <input
            type="text"
            maxLength={220}
            value={form.text}
            onChange={(e) => setForm({ ...form, text: e.target.value })}
            placeholder="e.g. Accepting 1 Principal Architecture Audit or Laravel 13 build slot this month."
            className="df-input"
          />
        </div>
        <div>
          <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Optional CTA Button Label</label>
          <input
            type="text"
            maxLength={60}
            value={form.cta_label}
            onChange={(e) => setForm({ ...form, cta_label: e.target.value })}
            placeholder="e.g. Explore Packages"
            className="df-input"
          />
        </div>
        <div>
          <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Optional CTA Path or HTTPS URL</label>
          <input
            type="text"
            maxLength={300}
            value={form.cta_url}
            onChange={(e) => setForm({ ...form, cta_url: e.target.value })}
            placeholder="/marketplace or https://..."
            className="df-input font-mono text-xs"
          />
        </div>
        <div className="sm:col-span-2">
          <label className="mb-1.5 block text-xs font-medium text-[var(--text-secondary)]">Banner Tone</label>
          <div className="grid grid-cols-3 gap-2">
            {(['accent', 'amber', 'neutral'] as const).map((tone) => (
              <button
                key={tone}
                type="button"
                aria-pressed={form.tone === tone}
                onClick={() => setForm({ ...form, tone })}
                className={`min-h-10 cursor-pointer rounded-lg border px-3 py-1.5 font-mono text-xs capitalize transition-colors ${
                  form.tone === tone
                    ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)]'
                }`}
              >
                {tone}
              </button>
            ))}
          </div>
        </div>
      </div>

      <div className="flex justify-end border-t border-[var(--border-hairline)] pt-4">
        <Button type="submit" variant="primary" loading={saving}>
          <Save className="h-4 w-4" /> Save Announcement Banner
        </Button>
      </div>
    </form>
  );
}

export function SystemDiagnosticsPanel() {
  const { notify } = useApp();
  const [data, setData] = useState<SystemDiagnosticsPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [cronTab, setCronTab] = useState<'hosting' | 'webhooks'>('hosting');
  const [targets, setTargets] = useState({
    content_cache: true,
    og_cache: true,
    compiled_views: false,
  });
  const [flushing, setFlushing] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<SystemDiagnosticsPayload>('/admin/system/diagnostics');
      setData(res);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load system diagnostics.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const handleGranularFlush = async () => {
    setFlushing(true);
    try {
      const res = await api.post<{ message: string; cache_version: number }>('/admin/cache/flush', targets);
      notify(res.message, 'success');
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Cache flush failed.', 'error');
    } finally {
      setFlushing(false);
    }
  };

  if (loading && !data) return <PageLoader label="Reading runtime diagnostics..." />;
  if (error || !data) {
    return (
      <Alert tone="danger" title="Could not load system diagnostics">
        <p>{error ?? 'Unavailable.'}</p>
        <Button size="sm" variant="secondary" className="mt-3" onClick={() => void load()}>
          <RefreshCcw className="h-3.5 w-3.5" /> Retry
        </Button>
      </Alert>
    );
  }

  return (
    <div className="space-y-6">
      {/* 1. Cron & Scheduler Copy Reference */}
      <div className="df-card space-y-4 p-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
              <Clock className="h-4 w-4 text-[var(--accent)]" /> Production Cron &amp; Webhook Endpoints
            </h2>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">
              Copy verified server commands and live webhook endpoints for Hostinger, VPS, or external uptime monitors.
            </p>
          </div>
          <div className="inline-flex rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-subtle)] p-0.5">
            <button
              type="button"
              onClick={() => setCronTab('hosting')}
              className={`cursor-pointer rounded-md px-2.5 py-1 font-mono text-xs transition-colors ${
                cronTab === 'hosting'
                  ? 'bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                  : 'text-[var(--text-secondary)]'
              }`}
            >
              Hosting Cron
            </button>
            <button
              type="button"
              onClick={() => setCronTab('webhooks')}
              className={`cursor-pointer rounded-md px-2.5 py-1 font-mono text-xs transition-colors ${
                cronTab === 'webhooks'
                  ? 'bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                  : 'text-[var(--text-secondary)]'
              }`}
            >
              Webhooks &amp; Health
            </button>
          </div>
        </div>

        {cronTab === 'hosting' ? (
          <div className="space-y-3">
            {data.cron_jobs.hosting.map((job) => (
              <div
                key={job.label}
                className="flex flex-col gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-3.5 sm:flex-row sm:items-center sm:justify-between"
              >
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="text-xs font-semibold text-[var(--text-primary)]">{job.label}</span>
                    <Badge>{job.schedule}</Badge>
                  </div>
                  <code className="mt-1.5 block truncate font-mono text-[11px] text-[var(--accent)]">
                    {job.command}
                  </code>
                </div>
                <CopyButton text={job.command} label="Copy Command" />
              </div>
            ))}
          </div>
        ) : (
          <div className="space-y-3">
            {data.cron_jobs.webhooks.map((hook) => (
              <div
                key={hook.label}
                className="flex flex-col gap-2 rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] p-3.5 sm:flex-row sm:items-center sm:justify-between"
              >
                <div className="min-w-0 flex-1">
                  <p className="text-xs font-semibold text-[var(--text-primary)]">{hook.label}</p>
                  <code className="mt-1 block truncate font-mono text-[11px] text-[var(--accent)]">{hook.url}</code>
                </div>
                <CopyButton text={hook.url} label="Copy URL" />
              </div>
            ))}
          </div>
        )}
      </div>

      {/* 2. Granular Cache Cleaner */}
      <div className="df-card space-y-4 p-6">
        <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
          <Trash2 className="h-4 w-4 text-[var(--accent)]" /> Granular Cache Management
        </h2>
        <div className="grid gap-3 sm:grid-cols-3">
          {(
            [
              { key: 'content_cache', label: 'Content, SEO & Sitemap Cache', desc: `Version v${data.runtime.cache_version}` },
              { key: 'og_cache', label: 'Generated OG Image Cache', desc: 'Clears local PNG cache' },
              { key: 'compiled_views', label: 'Compiled Blade Views', desc: 'Runs artisan view:clear' },
            ] as const
          ).map((item) => {
            const checked = targets[item.key];
            return (
              <label
                key={item.key}
                className={`flex cursor-pointer items-start gap-2.5 rounded-lg border p-3.5 text-xs transition-colors ${
                  checked
                    ? 'border-[var(--accent-border)] bg-[var(--accent-soft)]/45'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50'
                }`}
              >
                <input
                  type="checkbox"
                  checked={checked}
                  onChange={() => setTargets((prev) => ({ ...prev, [item.key]: !prev[item.key] }))}
                  className="mt-0.5 accent-[var(--accent)]"
                />
                <span>
                  <span className="block font-semibold text-[var(--text-primary)]">{item.label}</span>
                  <span className="mt-0.5 block text-[11px] text-[var(--text-muted)]">{item.desc}</span>
                </span>
              </label>
            );
          })}
        </div>
        <div className="flex justify-end">
          <Button
            type="button"
            variant="secondary"
            size="sm"
            loading={flushing}
            disabled={!targets.content_cache && !targets.og_cache && !targets.compiled_views}
            onClick={() => void handleGranularFlush()}
          >
            <RefreshCcw className="h-3.5 w-3.5" /> Flush Selected Targets
          </Button>
        </div>
      </div>

      {/* 3. Safe Read-Only Runtime Diagnostics */}
      <div className="df-card space-y-4 p-6">
        <div className="flex items-center justify-between gap-2">
          <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
            <Server className="h-4 w-4 text-[var(--accent)]" /> Server &amp; Security Diagnostics
          </h2>
          <Badge tone={data.runtime.storage_writable ? 'emerald' : 'danger'}>
            <Activity className="h-3 w-3" /> {data.runtime.storage_writable ? 'Healthy' : 'Storage Locked'}
          </Badge>
        </div>

        <dl className="grid gap-3 text-xs sm:grid-cols-2 lg:grid-cols-3">
          {[
            { label: 'PHP Runtime', value: data.runtime.php_version, icon: Terminal },
            { label: 'Laravel Framework', value: `v${data.runtime.laravel_version}`, icon: Server },
            { label: 'Environment', value: data.runtime.environment, icon: ShieldCheck },
            { label: 'APP_DEBUG Mode', value: data.runtime.app_debug ? 'Enabled (Dev)' : 'Disabled (Hardened)', icon: ShieldCheck },
            { label: 'Database Driver', value: data.runtime.database_driver, icon: Server },
            { label: 'Cache / Queue', value: `${data.runtime.cache_store} / ${data.runtime.queue_connection}`, icon: Activity },
            { label: 'Session Driver', value: data.runtime.session_driver, icon: CheckCircle2 },
            { label: 'App Timezone', value: data.runtime.timezone, icon: Clock },
            { label: 'Private Storage', value: data.runtime.storage_writable ? 'Writable' : 'Read-Only', icon: CheckCircle2 },
          ].map((row) => {
            const Icon = row.icon;
            return (
              <div
                key={row.label}
                className="rounded-lg border border-[var(--border-hairline)] bg-[var(--bg-canvas)] px-3.5 py-2.5"
              >
                <dt className="flex items-center gap-1.5 font-mono text-[10px] uppercase text-[var(--text-muted)]">
                  <Icon className="h-3 w-3 text-[var(--accent)]" /> {row.label}
                </dt>
                <dd className="mt-1 font-mono text-xs font-semibold text-[var(--text-primary)]">{row.value}</dd>
              </div>
            );
          })}
        </dl>
      </div>
    </div>
  );
}
