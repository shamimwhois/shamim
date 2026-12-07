import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';
import { RefreshCcw } from 'lucide-react';
import { useApp } from '@/context/AppContext';
import { useDocumentTitle, useResource } from '@/shared/hooks/useAsync';
import type { PortfolioPayload } from '@/types/api';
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
  WhyHireMeSection,
} from '@/components/portfolio/PortfolioSections';

export function HomePage() {
  useDocumentTitle('Principal Laravel Architect & Systems Engineer');
  const { site } = useApp();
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

  return (
    <div className="mx-auto max-w-6xl px-4 sm:px-6">
      <HeroSection author={data.author} stats={data.stats} phpVersion={site?.php_version ?? '8.5'} />
      <WhyHireMeSection items={data.why_hire_me ?? []} />
      <ImpactBlueprintSection items={data.impact_blueprint ?? []} />
      <EngineeringStandardsSection items={data.engineering_standards ?? []} />
      <CaseStudiesSection projects={data.projects ?? []} />
      <EcosystemSection items={data.ecosystem ?? []} />
      <CapabilitiesSection expertise={data.expertise ?? []} />
      <FeaturedPackagesStrip products={data.featured_products ?? []} />
      <LatestArticlesStrip posts={data.featured_posts ?? []} />
      <HiringFaqSection faqs={data.hiring_faq ?? data.faqs ?? []} />
      <HireMeFormSection author={data.author} />
    </div>
  );
}
