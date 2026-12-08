import { useEffect } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { LayoutGrid, Palette, RefreshCcw, RotateCcw } from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import type { LayoutPresetId, PortfolioPayload } from '@/types/api';
import { Alert, Button, CardGridSkeleton, Skeleton, StatGridSkeleton } from '@/design-system';
import {
  CapabilitiesSection,
  CaseStudiesSection,
  EcosystemSection,
  EngineeringStandardsSection,
  FeaturedPackagesStrip,
  HeroSection,
  HireMeFormSection,
  HiringFaqSection,
  ImpactBlueprintSection,
  LatestArticlesStrip,
  MobileAppPromoSection,
  WhyHireMeSection,
} from '@/components/portfolio/PortfolioSections';
import { ArchitecturePatchBay } from '@/components/visuals/ArchitecturePatchBay';
import { AiBrainArchitectureSection } from '@/components/visuals/AiBrainArchitectureSection';
import { BentoCommandHero, PortraitHeroSection } from '@/components/visuals/LandingHeroVariants';
import { ClientReviewsSection } from '@/components/reviews/ClientReviewsSection';

const LAYOUT_QUICK_SWITCH: Array<{ id: LayoutPresetId; label: string }> = [
  { id: 'patch-bay-studio', label: 'Patch-Bay Studio' },
  { id: 'visual-hero-showcase', label: 'Visual Portrait Hero' },
  { id: 'blueprint-architect', label: '3D Blueprint' },
  { id: 'bento-command', label: 'Bento Command' },
];

export function HomePage() {
  useDocumentTitle('Principal Laravel Architect & Systems Engineer');
  const { site, appearance, isPreviewingAppearance, setPreviewAppearance, hasPermission } = useApp();
  const location = useLocation();
  const { data, loading, error, reload } = useResource<PortfolioPayload>('/portfolio');

  // Honor /#hire-me anchor scroll after asynchronous portfolio hydration completes
  useEffect(() => {
    if (!loading && data && location.hash) {
      const targetId = location.hash.slice(1);
      const el = document.getElementById(targetId);
      if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }
  }, [loading, data, location.hash]);

  if (loading) {
    return (
      <div className="mx-auto max-w-6xl space-y-12 px-4 py-16 sm:px-6">
        <div className="grid gap-10 lg:grid-cols-12">
          <div className="space-y-4 lg:col-span-7">
            <Skeleton className="h-5 w-48" />
            <Skeleton className="h-14 w-3/4" />
            <Skeleton className="h-6 w-1/2" />
            <Skeleton className="h-20 w-full" />
          </div>
          <div className="lg:col-span-5">
            <Skeleton className="h-72 w-full" />
          </div>
        </div>
        <StatGridSkeleton count={4} />
        <CardGridSkeleton count={3} />
      </div>
    );
  }

  if (error || !data) {
    return (
      <div className="mx-auto max-w-3xl px-4 py-20 sm:px-6">
        <Alert tone="danger" title="Could not load portfolio">
          <p>{error ?? 'Unable to fetch portfolio telemetry.'}</p>
          <Button size="sm" variant="secondary" className="mt-3" onClick={reload}>
            <RefreshCcw className="h-3.5 w-3.5" /> Retry
          </Button>
        </Alert>
      </div>
    );
  }

  const phpVersion = site?.php_version ?? '8.5';
  const sections = appearance.sections;
  const isAdminBuilder = hasPermission('settings:manage');

  const patchBayBlock = sections.show_patch_bay ? (
    <ArchitecturePatchBay author={data.author} stats={data.stats} projects={data.projects ?? []} />
  ) : null;

  const aiBrainBlock = sections.show_ai_brain_explainer ? <AiBrainArchitectureSection /> : null;
  const whyHireBlock = sections.show_why_hire ? <WhyHireMeSection items={data.why_hire_me ?? []} /> : null;
  const impactBlock = sections.show_impact_blueprint ? (
    <ImpactBlueprintSection items={data.impact_blueprint ?? []} />
  ) : null;
  const standardsBlock = sections.show_standards ? (
    <EngineeringStandardsSection items={data.engineering_standards ?? []} />
  ) : null;
  const projectsBlock = sections.show_projects ? <CaseStudiesSection projects={data.projects ?? []} /> : null;
  const ecosystemBlock = sections.show_ecosystem ? <EcosystemSection items={data.ecosystem ?? []} /> : null;
  const capabilitiesBlock = sections.show_capabilities ? (
    <CapabilitiesSection expertise={data.expertise ?? []} />
  ) : null;
  const packagesBlock = sections.show_packages ? (
    <FeaturedPackagesStrip products={data.featured_products ?? []} />
  ) : null;
  const articlesBlock = sections.show_articles ? (
    <LatestArticlesStrip posts={data.featured_posts ?? []} />
  ) : null;
  const reviewsBlock = sections.show_reviews !== false ? (
    <ClientReviewsSection summary={data.reviews_summary} reviews={data.featured_reviews} />
  ) : null;
  const faqBlock = sections.show_faq ? (
    <HiringFaqSection faqs={data.hiring_faq ?? data.faqs ?? []} />
  ) : null;
  const mobileAppBlock = <MobileAppPromoSection />;
  const hireBlock = sections.show_hire_form ? (
    <HireMeFormSection
      author={data.author}
      hiringRoles={data.hiring_roles}
      engagementModels={data.engagement_models}
    />
  ) : null;

  return (
    <div className="mx-auto max-w-6xl px-4 sm:px-6">
      {/* Admin-Only Live Website Builder Switcher Strip (Invisible to Visitors) */}
      {(isAdminBuilder || isPreviewingAppearance) && (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-2 rounded-[var(--radius-control)] border border-[var(--border-hairline)] bg-[var(--bg-surface)]/85 px-3.5 py-2 font-mono text-[11px] backdrop-blur-sm">
          <div className="flex flex-wrap items-center gap-2">
            <span className="inline-flex items-center gap-1.5 font-semibold text-[var(--text-primary)]">
              <LayoutGrid className="h-3.5 w-3.5 text-[var(--accent)]" />
              {isPreviewingAppearance ? 'LIVE BUILDER PREVIEW' : 'ADMIN STUDIO'}
            </span>
            <div className="flex flex-wrap gap-1">
              {LAYOUT_QUICK_SWITCH.map((preset) => (
                <button
                  key={preset.id}
                  type="button"
                  onClick={() => setPreviewAppearance({ ...appearance, layout_preset: preset.id })}
                  className={`cursor-pointer rounded-md border px-2 py-0.5 text-[10.5px] transition-colors ${
                    appearance.layout_preset === preset.id
                      ? 'border-[var(--accent)] bg-[var(--accent)] font-semibold text-[var(--accent-fg)]'
                      : 'border-[var(--border-hairline)] bg-[var(--bg-subtle)] text-[var(--text-secondary)] hover:border-[var(--border-strong)] hover:text-[var(--text-primary)]'
                  }`}
                >
                  {preset.label}
                </button>
              ))}
            </div>
          </div>
          <div className="flex items-center gap-2">
            {isPreviewingAppearance && (
              <button
                type="button"
                onClick={() => setPreviewAppearance(null)}
                className="inline-flex cursor-pointer items-center gap-1 rounded-md border border-[var(--border-strong)] bg-[var(--bg-subtle)] px-2 py-0.5 text-[10.5px] text-[var(--text-primary)] hover:bg-[var(--bg-elevated)]"
              >
                <RotateCcw className="h-3 w-3" /> Reset
              </button>
            )}
            <Link
              to="/admin/settings"
              className="inline-flex items-center gap-1 font-medium text-[var(--text-secondary)] transition-colors hover:text-[var(--accent)]"
            >
              <Palette className="h-3 w-3 text-[var(--accent)]" /> Customize &amp; Save
            </Link>
          </div>
        </div>
      )}

      {/* Active Website Builder Layout Preset Composition */}
      {appearance.layout_preset === 'patch-bay-studio' && (
        <>
          <PortraitHeroSection
            author={data.author}
            stats={data.stats}
            phpVersion={phpVersion}
            heroImageUrl={appearance.hero_image_url}
            compact
          />
          {patchBayBlock}
          {aiBrainBlock}
          {whyHireBlock}
          {impactBlock}
          {standardsBlock}
          {projectsBlock}
          {ecosystemBlock}
          {capabilitiesBlock}
          {packagesBlock}
          {articlesBlock}
          {reviewsBlock}
          {faqBlock}
          {mobileAppBlock}
          {hireBlock}
        </>
      )}

      {appearance.layout_preset === 'visual-hero-showcase' && (
        <>
          <PortraitHeroSection
            author={data.author}
            stats={data.stats}
            phpVersion={phpVersion}
            heroImageUrl={appearance.hero_image_url}
          />
          {aiBrainBlock}
          {patchBayBlock}
          {impactBlock}
          {whyHireBlock}
          {projectsBlock}
          {standardsBlock}
          {ecosystemBlock}
          {capabilitiesBlock}
          {packagesBlock}
          {articlesBlock}
          {reviewsBlock}
          {faqBlock}
          {mobileAppBlock}
          {hireBlock}
        </>
      )}

      {appearance.layout_preset === 'blueprint-architect' && (
        <>
          <HeroSection author={data.author} stats={data.stats} phpVersion={phpVersion} />
          {standardsBlock}
          {patchBayBlock}
          {aiBrainBlock}
          {whyHireBlock}
          {impactBlock}
          {projectsBlock}
          {ecosystemBlock}
          {capabilitiesBlock}
          {packagesBlock}
          {articlesBlock}
          {reviewsBlock}
          {faqBlock}
          {mobileAppBlock}
          {hireBlock}
        </>
      )}

      {appearance.layout_preset === 'bento-command' && (
        <>
          <BentoCommandHero
            author={data.author}
            stats={data.stats}
            phpVersion={phpVersion}
            heroImageUrl={appearance.hero_image_url}
          />
          {patchBayBlock}
          {aiBrainBlock}
          {whyHireBlock}
          {impactBlock}
          {standardsBlock}
          {projectsBlock}
          {ecosystemBlock}
          {capabilitiesBlock}
          {packagesBlock}
          {articlesBlock}
          {reviewsBlock}
          {faqBlock}
          {mobileAppBlock}
          {hireBlock}
        </>
      )}
    </div>
  );
}
