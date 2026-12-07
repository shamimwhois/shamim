import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  Check,
  ExternalLink,
  Eye,
  Grid3X3,
  Image as ImageIcon,
  LayoutGrid,
  Palette,
  RotateCcw,
  Save,
  Sliders,
} from 'lucide-react';
import { api, ApiError } from '@/shared/api/client';
import { useApp } from '@/context/AppContext';
import { Badge, Button } from '@/design-system';
import type {
  LayoutPresetId,
  RadiusPresetId,
  SiteAppearanceConfig,
  SiteAppearanceSections,
  ThemePresetId,
} from '@/types/api';

interface LayoutPresetMeta {
  id: LayoutPresetId;
  name: string;
  badge: string;
  description: string;
}

const LAYOUT_PRESETS: LayoutPresetMeta[] = [
  {
    id: 'patch-bay-studio',
    name: 'Patch-Bay Studio',
    badge: 'Flagship',
    description: 'Compact portrait hero leading straight into the interactive SVG signal patch-bay mindmap & 2-part AI Brain.',
  },
  {
    id: 'visual-hero-showcase',
    name: 'Visual Portrait Hero',
    badge: 'Editorial',
    description: 'Restores the full framed polygonal portrait showcase side-by-side with executive bio, followed by AI Brain & Patch-Bay.',
  },
  {
    id: 'blueprint-architect',
    name: '3D Blueprint Architect',
    badge: 'Systems',
    description: 'Leads with the interactive 4-layer 3D isometric stack and CI standards pipeline before the patch-bay & AI Brain.',
  },
  {
    id: 'bento-command',
    name: 'Bento Command Matrix',
    badge: 'Dashboard',
    description: 'Asymmetric bento grid uniting portrait identity, live KPI tiles, 2-part AI launchers, and 3D stack in one matrix.',
  },
];

interface ThemePresetMeta {
  id: ThemePresetId;
  name: string;
  tagline: string;
  lightAccent: string;
  darkAccent: string;
  lightCanvas: string;
  darkCanvas: string;
}

const THEME_PRESETS: ThemePresetMeta[] = [
  {
    id: 'autonomous-emerald',
    name: 'Autonomous Emerald',
    tagline: 'Signature technical teal & emerald',
    lightAccent: '#0f766e',
    darkAccent: '#10b981',
    lightCanvas: '#f8f7f4',
    darkCanvas: '#0a0d11',
  },
  {
    id: 'whaleforge-ocean',
    name: 'Whaleforge Ocean',
    tagline: 'Enterprise cobalt & blueprint cyan',
    lightAccent: '#0369a1',
    darkAccent: '#38bdf8',
    lightCanvas: '#f8f7f4',
    darkCanvas: '#0a0d11',
  },
  {
    id: 'neural-violet',
    name: 'Neural Violet',
    tagline: 'AI systems studio indigo-violet',
    lightAccent: '#6d28d9',
    darkAccent: '#a78bfa',
    lightCanvas: '#f8f7f4',
    darkCanvas: '#0a0d11',
  },
  {
    id: 'command-amber',
    name: 'Command Amber',
    tagline: 'Industrial hardware amber & copper',
    lightAccent: '#b45309',
    darkAccent: '#f59e0b',
    lightCanvas: '#f8f7f4',
    darkCanvas: '#0a0d11',
  },
  {
    id: 'sentinel-crimson',
    name: 'Sentinel Crimson',
    tagline: 'Zero-trust security ruby & rose',
    lightAccent: '#be123c',
    darkAccent: '#fb7185',
    lightCanvas: '#f8f7f4',
    darkCanvas: '#0a0d11',
  },
  {
    id: 'monochrome-studio',
    name: 'Monochrome Studio',
    tagline: 'Swiss high-contrast editorial ink',
    lightAccent: '#18181b',
    darkAccent: '#f4f4f5',
    lightCanvas: '#f8f7f4',
    darkCanvas: '#0a0d11',
  },
];

const SECTION_META: Array<{ key: keyof SiteAppearanceSections; label: string; hint: string }> = [
  { key: 'show_patch_bay', label: 'Interactive Signal Patch-Bay', hint: 'Node-graph mindmap & live monitor' },
  { key: 'show_ai_brain_explainer', label: 'Two-Part AI Brain Visual', hint: '5-step Intake + 24/7 Support diagram' },
  { key: 'show_why_hire', label: 'Executive ROI Diagrams', hint: '4 metric & architecture SVG cards' },
  { key: 'show_impact_blueprint', label: '30 / 60 / 90 Workflow', hint: 'Connected milestone timeline' },
  { key: 'show_standards', label: 'CI Engineering Standards', hint: '4-gate verification stack' },
  { key: 'show_projects', label: 'Production Case Studies', hint: 'Verified GitHub repositories' },
  { key: 'show_ecosystem', label: 'GitHub Ecosystem', hint: 'Organizations & upstream work' },
  { key: 'show_capabilities', label: 'Core Capabilities', hint: 'Domain-filterable matrix' },
  { key: 'show_packages', label: 'Marketplace Packages', hint: 'Featured storefront kits' },
  { key: 'show_articles', label: 'Technical Writing', hint: 'Latest engineering articles' },
  { key: 'show_reviews', label: 'Client Reviews & CSAT', hint: 'Verified ratings & testimonials' },
  { key: 'show_faq', label: 'Hiring FAQ', hint: 'Expandable engagement Q&A' },
  { key: 'show_hire_form', label: 'Direct Inquiry Form', hint: 'Tracked hiring contact intake' },
];

function LayoutWireframeThumb({ id }: { id: LayoutPresetId }) {
  if (id === 'patch-bay-studio') {
    return (
      <svg viewBox="0 0 180 78" className="h-20 w-full rounded-md border border-[var(--border-hairline)] bg-[var(--bg-canvas)]" aria-hidden="true">
        {/* Top compact hero + portrait */}
        <rect x="8" y="6" width="96" height="16" rx="3" fill="var(--bg-subtle)" stroke="var(--border-hairline)" />
        <rect x="110" y="6" width="62" height="16" rx="3" fill="var(--accent-soft)" stroke="var(--accent)" strokeWidth="1" />
        {/* Interactive Patch-Bay 4-column node wiring */}
        <rect x="8" y="28" width="28" height="42" rx="3" fill="var(--bg-surface)" stroke="var(--border-strong)" />
        <rect x="46" y="28" width="24" height="12" rx="2" fill="var(--bg-surface)" stroke="#f59e0b" />
        <rect x="46" y="43" width="24" height="12" rx="2" fill="var(--bg-surface)" stroke="#10b981" />
        <rect x="46" y="58" width="24" height="12" rx="2" fill="var(--bg-surface)" stroke="#8b5cf6" />
        <rect x="82" y="32" width="30" height="14" rx="2" fill="var(--bg-surface)" stroke="var(--accent)" />
        <rect x="82" y="52" width="30" height="14" rx="2" fill="var(--bg-surface)" stroke="var(--border-strong)" />
        <rect x="122" y="28" width="50" height="42" rx="3" fill="var(--accent-soft)" stroke="var(--accent)" strokeWidth="1.2" />
        <path d="M36 38 C41 38, 41 34, 46 34 M36 49 L46 49 M36 58 C41 58, 41 64, 46 64" fill="none" stroke="var(--accent)" strokeWidth="1.2" />
        <path d="M70 34 C76 34, 76 39, 82 39 M70 49 C76 49, 76 59, 82 59 M112 39 C117 39, 117 44, 122 44" fill="none" stroke="var(--accent)" strokeWidth="1.2" />
      </svg>
    );
  }

  if (id === 'visual-hero-showcase') {
    return (
      <svg viewBox="0 0 180 78" className="h-20 w-full rounded-md border border-[var(--border-hairline)] bg-[var(--bg-canvas)]" aria-hidden="true">
        <rect x="8" y="8" width="88" height="10" rx="2" fill="var(--text-primary)" fillOpacity="0.18" />
        <rect x="8" y="22" width="70" height="6" rx="2" fill="var(--text-muted)" fillOpacity="0.25" />
        <rect x="8" y="34" width="34" height="10" rx="3" fill="var(--accent)" />
        <rect x="46" y="34" width="34" height="10" rx="3" fill="var(--bg-subtle)" stroke="var(--border-strong)" />
        {/* Prominent portrait showcase card */}
        <rect x="104" y="6" width="68" height="44" rx="4" fill="var(--accent-soft)" stroke="var(--accent)" strokeWidth="1.3" />
        <circle cx="138" cy="24" r="9" fill="var(--accent)" fillOpacity="0.45" />
        <path d="M124 44 C128 35, 148 35, 152 44" fill="var(--accent)" fillOpacity="0.35" />
        {/* 2-Part AI Brain Strip */}
        <rect x="8" y="56" width="79" height="16" rx="3" fill="var(--bg-surface)" stroke="var(--accent)" />
        <rect x="93" y="56" width="79" height="16" rx="3" fill="var(--bg-surface)" stroke="var(--border-strong)" />
      </svg>
    );
  }

  if (id === 'blueprint-architect') {
    return (
      <svg viewBox="0 0 180 78" className="h-20 w-full rounded-md border border-[var(--border-hairline)] bg-[var(--bg-canvas)]" aria-hidden="true">
        <rect x="8" y="10" width="84" height="10" rx="2" fill="var(--text-primary)" fillOpacity="0.18" />
        <rect x="8" y="24" width="68" height="6" rx="2" fill="var(--text-muted)" fillOpacity="0.25" />
        <rect x="8" y="36" width="36" height="9" rx="3" fill="var(--accent)" />
        {/* 3D Isometric stacked layers */}
        <g transform="skewY(-5)">
          <rect x="104" y="16" width="64" height="9" rx="2" fill="var(--accent-soft)" stroke="var(--accent)" />
          <rect x="104" y="28" width="64" height="9" rx="2" fill="var(--bg-surface)" stroke="var(--border-strong)" />
          <rect x="104" y="40" width="64" height="9" rx="2" fill="var(--bg-surface)" stroke="var(--border-strong)" />
          <rect x="104" y="52" width="64" height="9" rx="2" fill="var(--bg-subtle)" stroke="var(--border-hairline)" />
        </g>
        {/* CI Gate Row */}
        <rect x="8" y="58" width="38" height="12" rx="2" fill="var(--bg-surface)" stroke="var(--border-hairline)" />
        <rect x="50" y="58" width="38" height="12" rx="2" fill="var(--bg-surface)" stroke="var(--border-hairline)" />
      </svg>
    );
  }

  return (
    <svg viewBox="0 0 180 78" className="h-20 w-full rounded-md border border-[var(--border-hairline)] bg-[var(--bg-canvas)]" aria-hidden="true">
      {/* Asymmetric Bento Command Matrix */}
      <rect x="8" y="6" width="98" height="32" rx="4" fill="var(--bg-surface)" stroke="var(--border-strong)" />
      <rect x="112" y="6" width="60" height="32" rx="4" fill="var(--accent-soft)" stroke="var(--accent)" />
      <rect x="8" y="43" width="36" height="28" rx="4" fill="var(--bg-subtle)" stroke="var(--border-hairline)" />
      <rect x="48" y="43" width="36" height="28" rx="4" fill="var(--accent)" fillOpacity="0.2" stroke="var(--accent)" />
      <rect x="88" y="43" width="84" height="28" rx="4" fill="var(--bg-surface)" stroke="var(--border-strong)" />
    </svg>
  );
}

export function WebsiteBuilderPanel({
  initialAppearance,
  onSaved,
}: {
  initialAppearance: SiteAppearanceConfig;
  onSaved: (saved: SiteAppearanceConfig) => Promise<void> | void;
}) {
  const { setPreviewAppearance, isPreviewingAppearance, notify } = useApp();
  const [draft, setDraft] = useState<SiteAppearanceConfig>(initialAppearance);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setDraft(initialAppearance);
  }, [initialAppearance]);

  const updateDraft = (next: SiteAppearanceConfig) => {
    setDraft(next);
    setPreviewAppearance(next);
  };

  const toggleSection = (key: keyof SiteAppearanceSections) => {
    updateDraft({
      ...draft,
      sections: {
        ...draft.sections,
        [key]: !draft.sections[key],
      },
    });
  };

  const handleResetPreview = () => {
    setDraft(initialAppearance);
    setPreviewAppearance(null);
    notify('Reverted live preview to saved database preset.', 'info');
  };

  const handleSave = async () => {
    setSaving(true);
    try {
      const res = await api.put<{ message: string; appearance: SiteAppearanceConfig }>(
        '/admin/settings/appearance',
        draft,
      );
      setPreviewAppearance(null);
      notify(res.message, 'success');
      await onSaved(res.appearance);
    } catch (err) {
      notify(err instanceof ApiError ? err.firstError() : 'Could not save website builder preset.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const enabledSectionsCount = Object.values(draft.sections).filter(Boolean).length;

  return (
    <div className="space-y-6">
      {/* Live Preview Banner */}
      <div className="df-card flex flex-wrap items-center justify-between gap-3 border-[var(--accent-border)] bg-[var(--accent-soft)]/50 p-4">
        <div className="flex items-center gap-3">
          <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[var(--accent)] text-[var(--accent-fg)]">
            <Eye className="h-4 w-4" />
          </span>
          <div>
            <p className="text-sm font-bold text-[var(--text-primary)]">
              Live Website &amp; Theme Studio {isPreviewingAppearance ? '· Previewing Unsaved Changes' : '· Synced'}
            </p>
            <p className="text-xs text-[var(--text-secondary)]">
              Click any layout, color theme, corner radius, or grid setting below to preview immediately across the entire app before saving.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Link
            to="/"
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-[var(--border-strong)] bg-[var(--bg-surface)] px-3 py-1.5 text-xs font-medium text-[var(--text-primary)] transition-colors hover:bg-[var(--bg-subtle)]"
          >
            Preview Home <ExternalLink className="h-3.5 w-3.5 text-[var(--accent)]" />
          </Link>
          {isPreviewingAppearance && (
            <Button type="button" variant="secondary" size="sm" onClick={handleResetPreview}>
              <RotateCcw className="h-3.5 w-3.5" /> Revert Preview
            </Button>
          )}
          <Button type="button" variant="primary" size="sm" loading={saving} onClick={() => void handleSave()}>
            <Save className="h-3.5 w-3.5" /> Save Preset
          </Button>
        </div>
      </div>

      {/* 1. Landing Page Layout Presets (4 Visual Options) */}
      <div className="df-card space-y-4 p-6">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
              <LayoutGrid className="h-4 w-4 text-[var(--accent)]" /> Landing Page Builder Presets
            </h2>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">
              Choose how your public portfolio home page composes the Portrait Hero, Signal Patch-Bay Mindmap, 2-Part AI Brain, and 3D Blueprint.
            </p>
          </div>
          <Badge tone="emerald">{LAYOUT_PRESETS.find((l) => l.id === draft.layout_preset)?.name}</Badge>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          {LAYOUT_PRESETS.map((preset) => {
            const active = draft.layout_preset === preset.id;
            return (
              <button
                key={preset.id}
                type="button"
                aria-pressed={active}
                onClick={() => updateDraft({ ...draft, layout_preset: preset.id })}
                className={`flex cursor-pointer flex-col gap-3 rounded-[var(--radius-control)] border p-4 text-left transition-colors ${
                  active
                    ? 'border-[var(--accent)] bg-[var(--accent-soft)]/50 ring-1 ring-[var(--accent)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] hover:border-[var(--border-strong)]'
                }`}
              >
                <LayoutWireframeThumb id={preset.id} />
                <div className="flex items-center justify-between gap-2">
                  <span className="text-sm font-bold text-[var(--text-primary)]">{preset.name}</span>
                  <span className="inline-flex items-center gap-1 font-mono text-[10px] font-semibold uppercase text-[var(--accent)]">
                    {active && <Check className="h-3.5 w-3.5" />}
                    {preset.badge}
                  </span>
                </div>
                <p className="text-xs leading-relaxed text-[var(--text-secondary)]">{preset.description}</p>
              </button>
            );
          })}
        </div>
      </div>

      {/* 2. 6 Dual-Axis Semantic Color Theme Presets (.sf-theme-static literal swatches) */}
      <div className="df-card space-y-4 p-6">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
              <Palette className="h-4 w-4 text-[var(--accent)]" /> Dual-Axis Color Theme Presets
            </h2>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">
              Every preset pairs WCAG AA foreground contrast (`--accent-fg`) cleanly across both Light &amp; Dark modes with zero flash.
            </p>
          </div>
          <Badge tone="emerald">{THEME_PRESETS.find((t) => t.id === draft.theme_preset)?.name}</Badge>
        </div>

        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {THEME_PRESETS.map((preset) => {
            const active = draft.theme_preset === preset.id;
            return (
              <button
                key={preset.id}
                type="button"
                aria-pressed={active}
                onClick={() => updateDraft({ ...draft, theme_preset: preset.id })}
                className={`sf-theme-static flex cursor-pointer flex-col gap-3 rounded-[var(--radius-control)] border p-3.5 text-left transition-colors ${
                  active
                    ? 'border-[var(--accent)] bg-[var(--accent-soft)]/50 ring-1 ring-[var(--accent)]'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-surface)] hover:border-[var(--border-strong)]'
                }`}
              >
                {/* Static Dual-Mode Swatch Strip */}
                <div className="grid grid-cols-2 gap-1.5">
                  <div
                    className="flex items-center justify-between rounded-md border border-black/10 px-2 py-2"
                    style={{ backgroundColor: preset.lightCanvas }}
                  >
                    <span className="font-mono text-[9px] font-bold text-slate-700">LIGHT</span>
                    <span className="h-3.5 w-7 rounded-sm" style={{ backgroundColor: preset.lightAccent }} />
                  </div>
                  <div
                    className="flex items-center justify-between rounded-md border border-white/10 px-2 py-2"
                    style={{ backgroundColor: preset.darkCanvas }}
                  >
                    <span className="font-mono text-[9px] font-bold text-slate-300">DARK</span>
                    <span className="h-3.5 w-7 rounded-sm" style={{ backgroundColor: preset.darkAccent }} />
                  </div>
                </div>
                <div>
                  <div className="flex items-center justify-between gap-2">
                    <span className="text-xs font-bold text-[var(--text-primary)]">{preset.name}</span>
                    {active && <Check className="h-3.5 w-3.5 text-[var(--accent)]" />}
                  </div>
                  <p className="mt-0.5 text-[11px] text-[var(--text-secondary)]">{preset.tagline}</p>
                </div>
              </button>
            );
          })}
        </div>
      </div>

      {/* 3. Surface Geometry, Grid Backdrop & Hero Portrait Image */}
      <div className="df-card space-y-5 p-6">
        <h2 className="flex items-center gap-2 text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
          <Sliders className="h-4 w-4 text-[var(--accent)]" /> Surface Geometry &amp; Hero Visual Identity
        </h2>

        <div className="grid gap-5 md:grid-cols-2">
          <div>
            <label className="mb-2 block text-xs font-semibold text-[var(--text-secondary)]">Corner Radius Style</label>
            <div className="grid grid-cols-3 gap-2">
              {(['sharp', 'balanced', 'soft'] as RadiusPresetId[]).map((r) => (
                <button
                  key={r}
                  type="button"
                  aria-pressed={draft.radius === r}
                  onClick={() => updateDraft({ ...draft, radius: r })}
                  className={`min-h-10 cursor-pointer rounded-lg border px-3 py-2 font-mono text-xs capitalize transition-colors ${
                    draft.radius === r
                      ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                      : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  {r}
                </button>
              ))}
            </div>
          </div>

          <div>
            <label className="mb-2 block text-xs font-semibold text-[var(--text-secondary)]">
              <span className="inline-flex items-center gap-1.5">
                <Grid3X3 className="h-3.5 w-3.5 text-[var(--accent)]" /> Architectural Blueprint Grid
              </span>
            </label>
            <div className="grid grid-cols-2 gap-2">
              {(['on', 'off'] as const).map((state) => (
                <button
                  key={state}
                  type="button"
                  aria-pressed={draft.background_grid === state}
                  onClick={() => updateDraft({ ...draft, background_grid: state })}
                  className={`min-h-10 cursor-pointer rounded-lg border px-3 py-2 font-mono text-xs uppercase transition-colors ${
                    draft.background_grid === state
                      ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                      : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  Grid {state}
                </button>
              ))}
            </div>
          </div>
        </div>

        {/* Hero Portrait Asset Config with Live Thumbnail */}
        <div className="grid items-center gap-4 border-t border-[var(--border-hairline)] pt-5 sm:grid-cols-12">
          <div className="sm:col-span-9">
            <label className="mb-1.5 flex items-center gap-1.5 text-xs font-semibold text-[var(--text-secondary)]">
              <ImageIcon className="h-3.5 w-3.5 text-[var(--accent)]" /> Hero Portrait Showcase Image
            </label>
            <div className="flex flex-wrap gap-2">
              <input
                type="text"
                value={draft.hero_image_url}
                onChange={(e) => updateDraft({ ...draft, hero_image_url: e.target.value })}
                placeholder="/images/darkmode.webp"
                className="df-input flex-1 font-mono text-xs"
              />
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={() => updateDraft({ ...draft, hero_image_url: '/images/darkmode.webp' })}
              >
                Use Portrait Default
              </Button>
            </div>
            <p className="mt-1.5 text-[11px] text-[var(--text-muted)]">
              Accepts safe local public asset paths (e.g. <code>/images/darkmode.webp</code>) or verified HTTPS URLs.
            </p>
          </div>
          <div className="sm:col-span-3">
            <div className="overflow-hidden rounded-lg border border-[var(--border-hairline)] bg-[radial-gradient(ellipse_at_45%_45%,#ffffff_0%,#f1efe8_75%,#e8e5dc_100%)] p-1 dark:border-white/10 dark:bg-[radial-gradient(ellipse_at_45%_45%,#283244_0%,#161c27_60%,#0d1118_100%)]">
              <img
                src={draft.hero_image_url || '/images/darkmode.webp'}
                alt="Hero showcase preview"
                className="h-24 w-full rounded object-contain object-bottom"
              />
            </div>
          </div>
        </div>
      </div>

      {/* 4. Landing Section Visibility Matrix */}
      <div className="df-card space-y-4 p-6">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 className="text-sm font-bold tracking-wide uppercase text-[var(--text-primary)]">
              Landing Section Composer
            </h2>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">
              Toggle individual diagrams, workflows, and portfolio sections on or off without touching code.
            </p>
          </div>
          <Badge tone="emerald">{enabledSectionsCount} / {SECTION_META.length} Active</Badge>
        </div>

        <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">
          {SECTION_META.map((sec) => {
            const enabled = draft.sections[sec.key];
            return (
              <button
                key={sec.key}
                type="button"
                aria-pressed={enabled}
                onClick={() => toggleSection(sec.key)}
                className={`flex min-h-12 cursor-pointer items-center justify-between gap-3 rounded-lg border px-3.5 py-2.5 text-left transition-colors ${
                  enabled
                    ? 'border-[var(--accent-border)] bg-[var(--accent-soft)]/45'
                    : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)]/50 opacity-75'
                }`}
              >
                <div className="min-w-0">
                  <p className="truncate text-xs font-semibold text-[var(--text-primary)]">{sec.label}</p>
                  <p className="truncate text-[10.5px] text-[var(--text-muted)]">{sec.hint}</p>
                </div>
                <span
                  className={`inline-flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors ${
                    enabled ? 'bg-[var(--accent)] justify-end' : 'bg-[var(--border-strong)] justify-start'
                  }`}
                >
                  <span className="h-4 w-4 rounded-full bg-[var(--bg-surface)] shadow-sm" />
                </span>
              </button>
            );
          })}
        </div>

        <div className="flex justify-end border-t border-[var(--border-hairline)] pt-4">
          <Button type="button" variant="primary" loading={saving} onClick={() => void handleSave()}>
            <Save className="h-4 w-4" /> Save Website &amp; Theme Preset
          </Button>
        </div>
      </div>
    </div>
  );
}
