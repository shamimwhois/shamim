<?php

namespace App\Services;

use App\Models\PortfolioCapability;
use App\Models\PortfolioExperience;
use App\Models\PortfolioHighlight;
use App\Models\PortfolioProfile;
use App\Models\PortfolioProject;
use App\Models\SeoPage;
use App\Support\ContentCache;
use Database\Seeders\PortfolioSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * 100% database-driven portfolio & SEO content repository with versioned caching.
 *
 * Ensures zero static copy lives inside controllers. If a freshly migrated
 * test database has not seeded yet, bootstraps via PortfolioSeeder lazily once.
 */
class PortfolioContentService
{
    public function __construct(
        private readonly SiteSettings $settings,
    ) {}

    public function profile(): PortfolioProfile
    {
        $this->ensureSeeded();

        /** @var array<string, mixed> $attributes */
        $attributes = ContentCache::flexible('portfolio.profile', 300, 1800, static function (): array {
            return PortfolioProfile::query()->firstOrFail()->getAttributes();
        });

        return (new PortfolioProfile)->newFromBuilder($attributes);
    }

    /**
     * @return Collection<int, PortfolioHighlight>
     */
    public function highlights(string $kind): Collection
    {
        $this->ensureSeeded();

        /** @var list<array<string, mixed>> $rows */
        $rows = ContentCache::flexible("portfolio.highlights.{$kind}", 300, 1800, static function () use ($kind): array {
            return array_values(
                PortfolioHighlight::query()
                    ->ofKind($kind)
                    ->published()
                    ->ordered()
                    ->get()
                    ->map(static fn (PortfolioHighlight $model): array => $model->getAttributes())
                    ->all(),
            );
        });

        return collect($rows)->map(
            static fn (array $attributes): PortfolioHighlight => (new PortfolioHighlight)->newFromBuilder($attributes),
        );
    }

    /**
     * @return Collection<int, PortfolioExperience>
     */
    public function experiences(): Collection
    {
        $this->ensureSeeded();

        /** @var list<array<string, mixed>> $rows */
        $rows = ContentCache::flexible('portfolio.experiences', 300, 1800, static function (): array {
            return array_values(
                PortfolioExperience::query()
                    ->published()
                    ->ordered()
                    ->get()
                    ->map(static fn (PortfolioExperience $model): array => $model->getAttributes())
                    ->all(),
            );
        });

        return collect($rows)->map(
            static fn (array $attributes): PortfolioExperience => (new PortfolioExperience)->newFromBuilder($attributes),
        );
    }

    /**
     * @return Collection<int, PortfolioProject>
     */
    public function projects(): Collection
    {
        $this->ensureSeeded();

        /** @var list<array<string, mixed>> $rows */
        $rows = ContentCache::flexible('portfolio.projects', 300, 1800, static function (): array {
            return array_values(
                PortfolioProject::query()
                    ->published()
                    ->ordered()
                    ->get()
                    ->map(static fn (PortfolioProject $model): array => $model->getAttributes())
                    ->all(),
            );
        });

        return collect($rows)->map(
            static fn (array $attributes): PortfolioProject => (new PortfolioProject)->newFromBuilder($attributes),
        );
    }

    /**
     * @return Collection<int, PortfolioCapability>
     */
    public function capabilities(): Collection
    {
        $this->ensureSeeded();

        /** @var list<array<string, mixed>> $rows */
        $rows = ContentCache::flexible('portfolio.capabilities', 300, 1800, static function (): array {
            return array_values(
                PortfolioCapability::query()
                    ->published()
                    ->ordered()
                    ->get()
                    ->map(static fn (PortfolioCapability $model): array => $model->getAttributes())
                    ->all(),
            );
        });

        return collect($rows)->map(
            static fn (array $attributes): PortfolioCapability => (new PortfolioCapability)->newFromBuilder($attributes),
        );
    }

    public function seoPage(string $routeKey): ?SeoPage
    {
        $this->ensureSeeded();

        /** @var array<string, array<string, mixed>> $map */
        $map = ContentCache::flexible('portfolio.seo_pages', 300, 1800, static function (): array {
            /** @var array<string, array<string, mixed>> $indexed */
            $indexed = SeoPage::query()
                ->get()
                ->mapWithKeys(static fn (SeoPage $page): array => [$page->route_key => $page->getAttributes()])
                ->all();

            return $indexed;
        });

        return isset($map[$routeKey]) ? (new SeoPage)->newFromBuilder($map[$routeKey]) : null;
    }

    /**
     * Assemble the full public author payload for `/api/v1/portfolio` and `/api/v1/social`.
     *
     * @return array<string, mixed>
     */
    public function authorPayload(): array
    {
        $profile = $this->profile();
        $availabilityStatus = $this->settings->get('portfolio.availability_status') ?? $profile->availability_status;
        $availabilityText = $this->settings->get('portfolio.availability_text') ?? $profile->availability_text;

        return [
            'name' => $profile->name,
            'short_name' => $this->settings->get('brand.short_name') ?? $profile->short_name,
            'role' => $profile->role,
            'tagline' => $profile->tagline,
            'bio' => $profile->bio,
            'long_bio' => $profile->long_bio,
            'location' => $profile->location,
            'years_of_experience' => $profile->years_of_experience,
            'availability_status' => $availabilityStatus,
            'availability_text' => $availabilityText,
            'work_preference' => $this->settings->get('portfolio.work_preference') ?? $profile->work_preference,
            'timezone' => $this->settings->get('portfolio.timezone') ?? $profile->timezone,
            'response_sla' => $this->settings->get('portfolio.response_sla') ?? $profile->response_sla,
            'cv_action' => $this->settings->cvAction(),
            'links' => $profile->socialLinks(),
        ];
    }

    /**
     * Format dynamic experiences into the structured shape consumed by frontend & SEO.
     *
     * @return list<array<string, mixed>>
     */
    public function formattedExperiences(): array
    {
        return array_values($this->experiences()->map(static fn (PortfolioExperience $exp): array => [
            'id' => $exp->id,
            'company' => $exp->company,
            'role' => $exp->role,
            'location' => $exp->location,
            'period' => $exp->period,
            'summary' => $exp->summary,
            'is_current' => $exp->is_current,
            'stack' => array_values($exp->stack),
            'roles' => [
                [
                    'title' => $exp->role,
                    'period' => $exp->period,
                    'highlights' => array_values($exp->highlights),
                ],
            ],
        ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function formattedProjects(): array
    {
        return array_values($this->projects()->map(static fn (PortfolioProject $project): array => [
            'id' => $project->id,
            'name' => $project->name,
            'slug' => $project->slug,
            'role' => $project->role,
            'metric' => $project->metric,
            'scale' => $project->scale,
            'summary' => $project->summary,
            'outcome' => $project->outcome,
            'architecture_notes' => $project->architecture_notes,
            'stack' => array_values($project->stack),
            'url' => $project->live_url ?? $project->repo_url,
            'live_url' => $project->live_url,
            'repo_url' => $project->repo_url,
            'is_featured' => $project->is_featured,
        ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function formattedCapabilities(): array
    {
        return array_values($this->capabilities()->map(static fn (PortfolioCapability $cap): array => [
            'id' => $cap->id,
            'title' => $cap->title,
            'domain' => $cap->domain,
            'description' => $cap->description,
            'icon' => $cap->icon,
            'tags' => array_values($cap->tags),
        ])->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function formattedHighlights(string $kind): array
    {
        return array_values($this->highlights($kind)->map(static fn (PortfolioHighlight $item): array => [
            'id' => $item->id,
            'kind' => $item->kind,
            'badge' => $item->badge,
            'title' => $item->title,
            'label' => $item->title,
            'subtitle' => $item->subtitle,
            'value' => $item->metric ?? '',
            'metric' => $item->metric,
            'detail' => $item->summary ?? '',
            'summary' => $item->summary ?? '',
            'details' => $item->details,
        ])->all());
    }

    private function ensureSeeded(): void
    {
        if (! Schema::hasTable('portfolio_profiles')) {
            return;
        }

        if (! PortfolioProfile::query()->exists()) {
            app(PortfolioSeeder::class)->run();
            ContentCache::flush();
        }
    }
}
