import React, { useCallback, useEffect, useState } from 'react';
import { Edit3, Globe, Plus, Save, Trash2 } from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { CAPABILITY_ICON_OPTIONS, CapabilityIcon } from '@/components/icon/Icons';
import { useDocumentTitle } from '@/shared/hooks/useAsync';
import {
  Alert,
  Badge,
  Button,
  ConfirmDialog,
  Modal,
  PageLoader,
  SectionHeader,
  Tabs,
} from '@/design-system';
import type {
  PortfolioCapabilityRecord,
  PortfolioCmsPayload,
  PortfolioExperienceRecord,
  PortfolioHighlightItem,
  PortfolioProfileRecord,
  PortfolioProjectRecord,
  SeoPageRecord,
} from '@/types/api';

type CmsTab = 'profile' | 'highlights' | 'projects' | 'experiences' | 'capabilities' | 'seo';

export function AdminPortfolioPage() {
  useDocumentTitle('Portfolio & SEO CMS');
  const { notify, refreshBootstrap } = useApp();
  const [tab, setTab] = useState<CmsTab>('profile');
  const [data, setData] = useState<PortfolioCmsPayload | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  // Profile form state
  const [profileForm, setProfileForm] = useState<PortfolioProfileRecord | null>(null);

  // Highlight state
  const [highlightKindFilter, setHighlightKindFilter] = useState<string>('all');
  const [editingHighlight, setEditingHighlight] = useState<Partial<PortfolioHighlightItem> | null>(null);

  // Project state
  const [editingProject, setEditingProject] = useState<{
    id?: number;
    name: string;
    slug: string;
    role: string;
    metric: string;
    scale: string;
    summary: string;
    outcome: string;
    architecture_notes: string;
    stackText: string;
    live_url: string;
    repo_url: string;
    is_featured: boolean;
    sort_order: number;
  } | null>(null);

  // Experience state
  const [editingExperience, setEditingExperience] = useState<{
    id?: number;
    company: string;
    role: string;
    location: string;
    period: string;
    summary: string;
    highlightsText: string;
    stackText: string;
    is_current: boolean;
    sort_order: number;
  } | null>(null);

  // Capability state
  const [editingCapability, setEditingCapability] = useState<{
    id?: number;
    title: string;
    domain: string;
    icon: string;
    description: string;
    tagsText: string;
    sort_order: number;
  } | null>(null);

  // Route SEO state
  const [seoDrafts, setSeoDrafts] = useState<Record<string, SeoPageRecord>>({});

  // Delete dialog state
  const [deleteTarget, setDeleteTarget] = useState<{
    endpoint: string;
    label: string;
  } | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const res = await api.get<PortfolioCmsPayload>('/admin/portfolio');
      setData(res);
      setProfileForm(res.profile);
      const seoMap: Record<string, SeoPageRecord> = {};
      res.seo_pages.forEach((p) => {
        seoMap[p.route_key] = { ...p };
      });
      setSeoDrafts(seoMap);
    } catch (err) {
      setError(err instanceof ApiError ? err.firstError() : 'Could not load Portfolio CMS.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const saveProfile = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!profileForm) return;
    setSaving(true);
    try {
      const res = await api.put<{ message: string }>('/admin/portfolio/profile', {
        ...profileForm,
        years_of_experience: Number(profileForm.years_of_experience),
      });
      notify(res.message);
      await Promise.all([load(), refreshBootstrap()]);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Failed to update profile.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const saveHighlight = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingHighlight) return;
    setSaving(true);
    try {
      const payload = {
        kind: editingHighlight.kind ?? 'why_hire_me',
        badge: editingHighlight.badge || null,
        title: editingHighlight.title ?? '',
        subtitle: editingHighlight.subtitle || null,
        summary: editingHighlight.summary || null,
        details: editingHighlight.details || null,
        metric: editingHighlight.metric || null,
        sort_order: Number(editingHighlight.sort_order ?? 10),
        is_published: editingHighlight.is_published ?? true,
      };
      if (editingHighlight.id) {
        const res = await api.put<{ message: string }>(`/admin/portfolio/highlights/${editingHighlight.id}`, payload);
        notify(res.message);
      } else {
        const res = await api.post<{ message: string }>('/admin/portfolio/highlights', payload);
        notify(res.message);
      }
      setEditingHighlight(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Failed to save highlight.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const saveProject = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingProject) return;
    setSaving(true);
    try {
      const stack = editingProject.stackText
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean);
      const payload = {
        name: editingProject.name,
        slug: editingProject.slug || null,
        role: editingProject.role,
        metric: editingProject.metric,
        scale: editingProject.scale,
        summary: editingProject.summary,
        outcome: editingProject.outcome,
        architecture_notes: editingProject.architecture_notes || null,
        stack: stack.length > 0 ? stack : ['Laravel'],
        live_url: editingProject.live_url || null,
        repo_url: editingProject.repo_url || null,
        is_featured: editingProject.is_featured,
        sort_order: Number(editingProject.sort_order),
        is_published: true,
      };
      if (editingProject.id) {
        const res = await api.put<{ message: string }>(`/admin/portfolio/projects/${editingProject.id}`, payload);
        notify(res.message);
      } else {
        const res = await api.post<{ message: string }>('/admin/portfolio/projects', payload);
        notify(res.message);
      }
      setEditingProject(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Failed to save case study.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const saveExperience = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingExperience) return;
    setSaving(true);
    try {
      const stack = editingExperience.stackText
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean);
      const highlights = editingExperience.highlightsText
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
        .map((text) => ({ text, stack: stack.slice(0, 4) }));
      const payload = {
        company: editingExperience.company,
        role: editingExperience.role,
        location: editingExperience.location || null,
        period: editingExperience.period,
        summary: editingExperience.summary || null,
        highlights: highlights.length > 0 ? highlights : [{ text: editingExperience.summary || 'Key systems architecture delivery.', stack }],
        stack,
        is_current: editingExperience.is_current,
        sort_order: Number(editingExperience.sort_order),
        is_published: true,
      };
      if (editingExperience.id) {
        const res = await api.put<{ message: string }>(`/admin/portfolio/experiences/${editingExperience.id}`, payload);
        notify(res.message);
      } else {
        const res = await api.post<{ message: string }>('/admin/portfolio/experiences', payload);
        notify(res.message);
      }
      setEditingExperience(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Failed to save experience.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const saveCapability = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editingCapability) return;
    setSaving(true);
    try {
      const tags = editingCapability.tagsText
        .split(',')
        .map((t) => t.trim())
        .filter(Boolean);
      const payload = {
        title: editingCapability.title,
        domain: editingCapability.domain,
        icon: editingCapability.icon || 'cube-transparent',
        description: editingCapability.description,
        tags: tags.length > 0 ? tags : ['PHP 8.5'],
        sort_order: Number(editingCapability.sort_order),
        is_published: true,
      };
      if (editingCapability.id) {
        const res = await api.put<{ message: string }>(`/admin/portfolio/capabilities/${editingCapability.id}`, payload);
        notify(res.message);
      } else {
        const res = await api.post<{ message: string }>('/admin/portfolio/capabilities', payload);
        notify(res.message);
      }
      setEditingCapability(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Failed to save capability.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const saveSeoPage = async (routeKey: string) => {
    const draft = seoDrafts[routeKey];
    if (!draft) return;
    setSaving(true);
    try {
      const res = await api.put<{ message: string }>(`/admin/portfolio/seo/${routeKey}`, {
        title: draft.title,
        description: draft.description,
        keywords: draft.keywords || null,
        og_type: draft.og_type,
      });
      notify(res.message);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Failed to update SEO page.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const confirmDelete = async () => {
    if (!deleteTarget) return;
    setSaving(true);
    try {
      const res = await api.delete<{ message: string }>(deleteTarget.endpoint);
      notify(res.message, 'info');
      setDeleteTarget(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Delete failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  if (loading) return <PageLoader label="Loading dynamic portfolio CMS..." />;
  if (error || !data || !profileForm) return <Alert tone="danger" title="Portfolio CMS unavailable">{error ?? 'Unable to load CMS data.'}</Alert>;

  const filteredHighlights =
    highlightKindFilter === 'all'
      ? data.highlights
      : data.highlights.filter((h) => h.kind === highlightKindFilter);

  return (
    <div className="space-y-6">
      <SectionHeader
        as="h1"
        eyebrow="100% Database-Driven Content"
        title="Portfolio & Route SEO CMS"
        description="Edit your 15+ year Principal Architect narrative, Why Hire Me ROI, 30/60/90 Blueprint, case studies, career history, capabilities, FAQs, and route SEO live — zero controller prose."
      />

      <Tabs<CmsTab>
        value={tab}
        onChange={setTab}
        items={[
          { value: 'profile', label: 'Profile & Bio' },
          { value: 'highlights', label: 'ROI / Blueprint / FAQs', count: data.highlights.length },
          { value: 'projects', label: 'Case Studies', count: data.projects.length },
          { value: 'experiences', label: 'Experience', count: data.experiences.length },
          { value: 'capabilities', label: 'Capabilities', count: data.capabilities.length },
          { value: 'seo', label: 'Route SEO', count: data.seo_pages.length },
        ]}
      />

      {tab === 'profile' && (
        <form onSubmit={(e) => void saveProfile(e)} className="df-card space-y-5 p-6">
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Full Name *</label>
              <input required value={profileForm.name} onChange={(e) => setProfileForm({ ...profileForm, name: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Short Mark *</label>
              <input required value={profileForm.short_name} onChange={(e) => setProfileForm({ ...profileForm, short_name: e.target.value })} className="df-input font-mono" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Executive Role Title *</label>
              <input required value={profileForm.role} onChange={(e) => setProfileForm({ ...profileForm, role: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Years of Experience *</label>
              <input
                required
                type="number"
                min={1}
                max={60}
                value={profileForm.years_of_experience}
                onChange={(e) => setProfileForm({ ...profileForm, years_of_experience: Number(e.target.value) })}
                className="df-input font-mono"
              />
            </div>
            <div className="sm:col-span-2">
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Hero Tagline *</label>
              <textarea required rows={2} value={profileForm.tagline} onChange={(e) => setProfileForm({ ...profileForm, tagline: e.target.value })} className="df-input" />
            </div>
            <div className="sm:col-span-2">
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Concise Bio (Resume &amp; Social) *</label>
              <textarea required rows={3} value={profileForm.bio} onChange={(e) => setProfileForm({ ...profileForm, bio: e.target.value })} className="df-input" />
            </div>
            <div className="sm:col-span-2">
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Long Bio (About Page — separate paragraphs with blank line) *</label>
              <textarea required rows={6} value={profileForm.long_bio} onChange={(e) => setProfileForm({ ...profileForm, long_bio: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Location *</label>
              <input required value={profileForm.location} onChange={(e) => setProfileForm({ ...profileForm, location: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Work Preference *</label>
              <input required value={profileForm.work_preference} onChange={(e) => setProfileForm({ ...profileForm, work_preference: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Availability Headline *</label>
              <input required value={profileForm.availability_text} onChange={(e) => setProfileForm({ ...profileForm, availability_text: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Public Email</label>
              <input type="email" value={profileForm.email ?? ''} onChange={(e) => setProfileForm({ ...profileForm, email: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">GitHub URL</label>
              <input type="url" value={profileForm.github_url ?? ''} onChange={(e) => setProfileForm({ ...profileForm, github_url: e.target.value })} className="df-input font-mono text-xs" />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">LinkedIn URL</label>
              <input type="url" value={profileForm.linkedin_url ?? ''} onChange={(e) => setProfileForm({ ...profileForm, linkedin_url: e.target.value })} className="df-input font-mono text-xs" />
            </div>
          </div>

          <div className="flex justify-end border-t border-[var(--border-hairline)] pt-4">
            <Button type="submit" variant="primary" loading={saving}>
              <Save className="h-4 w-4" /> Save Portfolio Profile
            </Button>
          </div>
        </form>
      )}

      {tab === 'highlights' && (
        <div className="space-y-4">
          <div className="df-card flex flex-wrap items-center justify-between gap-3 p-4">
            <div className="flex flex-wrap gap-1.5">
              {['all', ...data.highlight_kinds].map((k) => (
                <button
                  key={k}
                  type="button"
                  onClick={() => setHighlightKindFilter(k)}
                  className={`cursor-pointer rounded-md border px-2.5 py-1 font-mono text-xs ${
                    highlightKindFilter === k
                      ? 'border-[var(--accent)] bg-[var(--accent-soft)] text-[var(--accent-ink)]'
                      : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] text-[var(--text-secondary)]'
                  }`}
                >
                  {k.replace(/_/g, ' ')}
                </button>
              ))}
            </div>
            <Button
              size="sm"
              variant="primary"
              onClick={() =>
                setEditingHighlight({
                  kind: (highlightKindFilter === 'all' ? 'why_hire' : highlightKindFilter) as PortfolioHighlightItem['kind'],
                  title: '',
                  summary: '',
                  badge: '',
                  metric: '',
                  sort_order: 10,
                  is_published: true,
                })
              }
            >
              <Plus className="h-3.5 w-3.5" /> Add Highlight
            </Button>
          </div>

          <div className="space-y-3">
            {filteredHighlights.map((item) => (
              <div key={item.id} className="df-card flex flex-wrap items-start justify-between gap-3 p-5">
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <Badge tone="emerald">{item.kind.replace(/_/g, ' ')}</Badge>
                    {item.badge && <Badge>{item.badge}</Badge>}
                    {item.metric && <Badge tone="amber">{item.metric}</Badge>}
                  </div>
                  <p className="mt-2 text-sm font-bold text-[var(--text-primary)]">{item.title}</p>
                  <p className="mt-1 text-xs leading-relaxed text-[var(--text-secondary)]">{item.summary}</p>
                </div>
                <div className="flex items-center gap-2">
                  <Button size="sm" variant="secondary" onClick={() => setEditingHighlight({ ...item })}>
                    <Edit3 className="h-3.5 w-3.5" /> Edit
                  </Button>
                  <Button
                    size="sm"
                    variant="danger"
                    aria-label={`Delete ${item.title}`}
                    onClick={() => setDeleteTarget({ endpoint: `/admin/portfolio/highlights/${item.id}`, label: item.title })}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'projects' && (
        <div className="space-y-4">
          <div className="flex justify-end">
            <Button
              size="sm"
              variant="primary"
              onClick={() =>
                setEditingProject({
                  name: '',
                  slug: '',
                  role: 'Principal Systems Architect',
                  metric: '',
                  scale: '',
                  summary: '',
                  outcome: '',
                  architecture_notes: '',
                  stackText: 'PHP 8.5, Laravel 13, MySQL 8, Redis, React 19',
                  live_url: '',
                  repo_url: '',
                  is_featured: true,
                  sort_order: 10,
                })
              }
            >
              <Plus className="h-3.5 w-3.5" /> Add Case Study
            </Button>
          </div>
          <div className="grid gap-4 md:grid-cols-2">
            {data.projects.map((p: PortfolioProjectRecord) => (
              <div key={p.id} className="df-card flex flex-col justify-between p-5">
                <div>
                  <div className="flex items-center justify-between gap-2">
                    <h3 className="text-base font-bold text-[var(--text-primary)]">{p.name}</h3>
                    <Badge tone="emerald">{p.metric}</Badge>
                  </div>
                  <p className="mt-1 font-mono text-xs text-[var(--accent)]">{p.role} · {p.scale}</p>
                  <p className="mt-2 text-xs leading-relaxed text-[var(--text-secondary)]">{p.outcome}</p>
                </div>
                <div className="mt-4 flex items-center justify-between border-t border-[var(--border-hairline)] pt-3">
                  <span className="font-mono text-[11px] text-[var(--text-muted)]">{p.stack.slice(0, 3).join(', ')}</span>
                  <div className="flex gap-2">
                    <Button
                      size="sm"
                      variant="secondary"
                      onClick={() =>
                        setEditingProject({
                          id: p.id,
                          name: p.name,
                          slug: p.slug,
                          role: p.role,
                          metric: p.metric,
                          scale: p.scale,
                          summary: p.summary,
                          outcome: p.outcome,
                          architecture_notes: p.architecture_notes ?? '',
                          stackText: p.stack.join(', '),
                          live_url: p.live_url ?? '',
                          repo_url: p.repo_url ?? '',
                          is_featured: p.is_featured,
                          sort_order: p.sort_order,
                        })
                      }
                    >
                      <Edit3 className="h-3.5 w-3.5" /> Edit
                    </Button>
                    <Button
                      size="sm"
                      variant="danger"
                      aria-label={`Delete ${p.name}`}
                      onClick={() => setDeleteTarget({ endpoint: `/admin/portfolio/projects/${p.id}`, label: p.name })}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'experiences' && (
        <div className="space-y-4">
          <div className="flex justify-end">
            <Button
              size="sm"
              variant="primary"
              onClick={() =>
                setEditingExperience({
                  company: '',
                  role: '',
                  location: 'Remote',
                  period: '',
                  summary: '',
                  highlightsText: '',
                  stackText: 'Laravel, PHP, MySQL, Redis',
                  is_current: false,
                  sort_order: 10,
                })
              }
            >
              <Plus className="h-3.5 w-3.5" /> Add Experience
            </Button>
          </div>
          <div className="space-y-3">
            {data.experiences.map((exp: PortfolioExperienceRecord) => (
              <div key={exp.id} className="df-card flex flex-wrap items-start justify-between gap-3 p-5">
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <h3 className="text-base font-bold text-[var(--text-primary)]">{exp.company}</h3>
                    <Badge>{exp.period}</Badge>
                    {exp.is_current && <Badge tone="emerald">Current</Badge>}
                  </div>
                  <p className="mt-1 font-mono text-xs text-[var(--accent)]">{exp.role}</p>
                  <p className="mt-1.5 text-xs text-[var(--text-secondary)]">{exp.highlights.length} highlight bullet(s)</p>
                </div>
                <div className="flex gap-2">
                  <Button
                    size="sm"
                    variant="secondary"
                    onClick={() =>
                      setEditingExperience({
                        id: exp.id,
                        company: exp.company,
                        role: exp.role,
                        location: exp.location ?? '',
                        period: exp.period,
                        summary: exp.summary ?? '',
                        highlightsText: exp.highlights.map((h) => h.text).join('\n'),
                        stackText: exp.stack.join(', '),
                        is_current: exp.is_current,
                        sort_order: exp.sort_order,
                      })
                    }
                  >
                    <Edit3 className="h-3.5 w-3.5" /> Edit
                  </Button>
                  <Button
                    size="sm"
                    variant="danger"
                    aria-label={`Delete ${exp.company}`}
                    onClick={() => setDeleteTarget({ endpoint: `/admin/portfolio/experiences/${exp.id}`, label: exp.company })}
                  >
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'capabilities' && (
        <div className="space-y-4">
          <div className="flex justify-end">
            <Button
              size="sm"
              variant="primary"
              onClick={() =>
                setEditingCapability({
                  title: '',
                  domain: 'backend',
                  icon: 'cube-transparent',
                  description: '',
                  tagsText: 'PHP 8.5, Laravel 13, Sanctum',
                  sort_order: 10,
                })
              }
            >
              <Plus className="h-3.5 w-3.5" /> Add Capability
            </Button>
          </div>
          <div className="grid gap-4 md:grid-cols-2">
            {data.capabilities.map((cap: PortfolioCapabilityRecord) => (
              <div key={cap.id} className="df-card flex min-w-0 flex-col justify-between p-5">
                <div className="min-w-0">
                  <div className="flex items-center justify-between gap-2">
                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[var(--border-hairline)] bg-[var(--accent-soft)] text-[var(--accent)]">
                      <CapabilityIcon name={cap.icon} className="h-4 w-4" />
                    </span>
                    <Badge>{cap.domain}</Badge>
                  </div>
                  <h3 className="mt-2.5 break-words text-sm font-bold text-[var(--text-primary)]">{cap.title}</h3>
                  <p className="mt-1 break-words text-xs leading-relaxed text-[var(--text-secondary)]">{cap.description}</p>
                </div>
                <div className="mt-4 flex min-w-0 items-center justify-between gap-3 border-t border-[var(--border-hairline)] pt-3">
                  <span className="min-w-0 flex-1 truncate font-mono text-[11px] text-[var(--text-muted)]">{cap.tags.join(', ')}</span>
                  <div className="flex shrink-0 gap-2">
                    <Button
                      size="sm"
                      variant="secondary"
                      onClick={() =>
                        setEditingCapability({
                          id: cap.id,
                          title: cap.title,
                          domain: cap.domain,
                          icon: cap.icon || 'cube-transparent',
                          description: cap.description,
                          tagsText: cap.tags.join(', '),
                          sort_order: cap.sort_order,
                        })
                      }
                    >
                      <Edit3 className="h-3.5 w-3.5" />
                    </Button>
                    <Button
                      size="sm"
                      variant="danger"
                      aria-label={`Delete ${cap.title}`}
                      onClick={() => setDeleteTarget({ endpoint: `/admin/portfolio/capabilities/${cap.id}`, label: cap.title })}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'seo' && (
        <div className="space-y-4">
          {Object.values(seoDrafts).map((page) => (
            <div key={page.route_key} className="df-card space-y-3 p-5">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="flex items-center gap-2 font-mono text-xs font-bold uppercase text-[var(--accent)]">
                  <Globe className="h-4 w-4" /> Route: {page.route_key}
                </span>
                <Button size="sm" variant="primary" loading={saving} onClick={() => void saveSeoPage(page.route_key)}>
                  <Save className="h-3.5 w-3.5" /> Save Meta
                </Button>
              </div>
              <div className="grid gap-3 sm:grid-cols-3">
                <div className="sm:col-span-2">
                  <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Title Tag</label>
                  <input
                    value={page.title}
                    onChange={(e) => setSeoDrafts({ ...seoDrafts, [page.route_key]: { ...page, title: e.target.value } })}
                    className="df-input text-xs"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">OpenGraph Type</label>
                  <select
                    value={page.og_type}
                    onChange={(e) =>
                      setSeoDrafts({
                        ...seoDrafts,
                        [page.route_key]: { ...page, og_type: e.target.value as SeoPageRecord['og_type'] },
                      })
                    }
                    className="df-input text-xs"
                  >
                    <option value="website">website</option>
                    <option value="profile">profile</option>
                    <option value="article">article</option>
                  </select>
                </div>
                <div className="sm:col-span-3">
                  <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Meta Description</label>
                  <textarea
                    rows={2}
                    value={page.description}
                    onChange={(e) => setSeoDrafts({ ...seoDrafts, [page.route_key]: { ...page, description: e.target.value } })}
                    className="df-input text-xs"
                  />
                </div>
                <div className="sm:col-span-3">
                  <label className="mb-1 block text-xs font-medium text-[var(--text-secondary)]">Keywords (comma-separated)</label>
                  <input
                    value={page.keywords ?? ''}
                    onChange={(e) => setSeoDrafts({ ...seoDrafts, [page.route_key]: { ...page, keywords: e.target.value } })}
                    className="df-input font-mono text-xs"
                  />
                </div>
              </div>
            </div>
          ))}
        </div>
      )}

      {/* Highlight Editor Modal */}
      <Modal
        open={editingHighlight !== null}
        onClose={() => setEditingHighlight(null)}
        title={editingHighlight?.id ? 'Edit Portfolio Highlight' : 'Add Portfolio Highlight'}
        maxWidth="lg"
      >
        {editingHighlight && (
          <form onSubmit={(e) => void saveHighlight(e)} className="space-y-3 text-xs">
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Section Kind</label>
                <select
                  value={editingHighlight.kind ?? 'why_hire_me'}
                  onChange={(e) =>
                    setEditingHighlight({ ...editingHighlight, kind: e.target.value as PortfolioHighlightItem['kind'] })
                  }
                  className="df-input"
                >
                  {data.highlight_kinds.map((k) => (
                    <option key={k} value={k}>{k.replace(/_/g, ' ')}</option>
                  ))}
                </select>
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Badge / Phase Label</label>
                <input
                  value={editingHighlight.badge ?? ''}
                  onChange={(e) => setEditingHighlight({ ...editingHighlight, badge: e.target.value })}
                  placeholder="e.g. Days 1-30 or Pillar 01"
                  className="df-input"
                />
              </div>
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Title / Question *</label>
              <input
                required
                value={editingHighlight.title ?? ''}
                onChange={(e) => setEditingHighlight({ ...editingHighlight, title: e.target.value })}
                className="df-input"
              />
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Metric / Value</label>
                <input
                  value={editingHighlight.metric ?? ''}
                  onChange={(e) => setEditingHighlight({ ...editingHighlight, metric: e.target.value })}
                  placeholder="e.g. 99.98% SLA"
                  className="df-input font-mono"
                />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Sort Order</label>
                <input
                  type="number"
                  value={editingHighlight.sort_order ?? 10}
                  onChange={(e) => setEditingHighlight({ ...editingHighlight, sort_order: Number(e.target.value) })}
                  className="df-input font-mono"
                />
              </div>
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Summary / Answer</label>
              <textarea
                rows={3}
                value={editingHighlight.summary ?? ''}
                onChange={(e) => setEditingHighlight({ ...editingHighlight, summary: e.target.value })}
                className="df-input"
              />
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Supporting Details (optional)</label>
              <textarea
                rows={2}
                value={editingHighlight.details ?? ''}
                onChange={(e) => setEditingHighlight({ ...editingHighlight, details: e.target.value })}
                className="df-input"
              />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" size="sm" variant="secondary" onClick={() => setEditingHighlight(null)}>Cancel</Button>
              <Button type="submit" size="sm" variant="primary" loading={saving}>Save</Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Case Study Modal */}
      <Modal
        open={editingProject !== null}
        onClose={() => setEditingProject(null)}
        title={editingProject?.id ? 'Edit Case Study' : 'Add Case Study'}
        maxWidth="lg"
      >
        {editingProject && (
          <form onSubmit={(e) => void saveProject(e)} className="space-y-3 text-xs">
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Project Name *</label>
                <input required value={editingProject.name} onChange={(e) => setEditingProject({ ...editingProject, name: e.target.value })} className="df-input" />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Role *</label>
                <input required value={editingProject.role} onChange={(e) => setEditingProject({ ...editingProject, role: e.target.value })} className="df-input" />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Headline Metric *</label>
                <input required value={editingProject.metric} onChange={(e) => setEditingProject({ ...editingProject, metric: e.target.value })} className="df-input font-mono" />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Scale *</label>
                <input required value={editingProject.scale} onChange={(e) => setEditingProject({ ...editingProject, scale: e.target.value })} className="df-input" />
              </div>
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Summary *</label>
              <textarea required rows={2} value={editingProject.summary} onChange={(e) => setEditingProject({ ...editingProject, summary: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Outcome *</label>
              <textarea required rows={2} value={editingProject.outcome} onChange={(e) => setEditingProject({ ...editingProject, outcome: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Architecture Notes</label>
              <textarea rows={2} value={editingProject.architecture_notes} onChange={(e) => setEditingProject({ ...editingProject, architecture_notes: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Stack (comma-separated) *</label>
              <input required value={editingProject.stackText} onChange={(e) => setEditingProject({ ...editingProject, stackText: e.target.value })} className="df-input font-mono" />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" size="sm" variant="secondary" onClick={() => setEditingProject(null)}>Cancel</Button>
              <Button type="submit" size="sm" variant="primary" loading={saving}>Save Case Study</Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Experience Modal */}
      <Modal
        open={editingExperience !== null}
        onClose={() => setEditingExperience(null)}
        title={editingExperience?.id ? 'Edit Experience Entry' : 'Add Experience Entry'}
        maxWidth="lg"
      >
        {editingExperience && (
          <form onSubmit={(e) => void saveExperience(e)} className="space-y-3 text-xs">
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Company / Practice *</label>
                <input required value={editingExperience.company} onChange={(e) => setEditingExperience({ ...editingExperience, company: e.target.value })} className="df-input" />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Role Title *</label>
                <input required value={editingExperience.role} onChange={(e) => setEditingExperience({ ...editingExperience, role: e.target.value })} className="df-input" />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Period *</label>
                <input required value={editingExperience.period} onChange={(e) => setEditingExperience({ ...editingExperience, period: e.target.value })} placeholder="2021 — Present" className="df-input font-mono" />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Location</label>
                <input value={editingExperience.location} onChange={(e) => setEditingExperience({ ...editingExperience, location: e.target.value })} className="df-input" />
              </div>
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Highlights (one achievement per line) *</label>
              <textarea required rows={4} value={editingExperience.highlightsText} onChange={(e) => setEditingExperience({ ...editingExperience, highlightsText: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Stack (comma-separated)</label>
              <input value={editingExperience.stackText} onChange={(e) => setEditingExperience({ ...editingExperience, stackText: e.target.value })} className="df-input font-mono" />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" size="sm" variant="secondary" onClick={() => setEditingExperience(null)}>Cancel</Button>
              <Button type="submit" size="sm" variant="primary" loading={saving}>Save Experience</Button>
            </div>
          </form>
        )}
      </Modal>

      {/* Capability Modal */}
      <Modal
        open={editingCapability !== null}
        onClose={() => setEditingCapability(null)}
        title={editingCapability?.id ? 'Edit Capability' : 'Add Capability'}
        maxWidth="lg"
      >
        {editingCapability && (
          <form onSubmit={(e) => void saveCapability(e)} className="space-y-3 text-xs">
            <div className="grid gap-3 sm:grid-cols-3">
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Title *</label>
                <input required value={editingCapability.title} onChange={(e) => setEditingCapability({ ...editingCapability, title: e.target.value })} className="df-input" />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Domain *</label>
                <input required value={editingCapability.domain} onChange={(e) => setEditingCapability({ ...editingCapability, domain: e.target.value })} placeholder="backend, data, security, ai" className="df-input font-mono" />
              </div>
              <div>
                <label className="mb-1 block font-medium text-[var(--text-secondary)]">Icon</label>
                <select
                  value={editingCapability.icon}
                  onChange={(e) => setEditingCapability({ ...editingCapability, icon: e.target.value })}
                  className="df-input"
                >
                  {CAPABILITY_ICON_OPTIONS.map((opt) => (
                    <option key={opt.value} value={opt.value}>
                      {opt.label}
                    </option>
                  ))}
                </select>
              </div>
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Description *</label>
              <textarea required rows={3} value={editingCapability.description} onChange={(e) => setEditingCapability({ ...editingCapability, description: e.target.value })} className="df-input" />
            </div>
            <div>
              <label className="mb-1 block font-medium text-[var(--text-secondary)]">Tags (comma-separated) *</label>
              <input required value={editingCapability.tagsText} onChange={(e) => setEditingCapability({ ...editingCapability, tagsText: e.target.value })} className="df-input font-mono" />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button type="button" size="sm" variant="secondary" onClick={() => setEditingCapability(null)}>Cancel</Button>
              <Button type="submit" size="sm" variant="primary" loading={saving}>Save Capability</Button>
            </div>
          </form>
        )}
      </Modal>

      <ConfirmDialog
        open={deleteTarget !== null}
        title="Delete portfolio item?"
        description={deleteTarget ? `Remove "${deleteTarget.label}" from the live portfolio database?` : ''}
        confirmLabel="Delete"
        loading={saving}
        onConfirm={confirmDelete}
        onClose={() => !saving && setDeleteTarget(null)}
      />
    </div>
  );
}
