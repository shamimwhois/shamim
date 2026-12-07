<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PortfolioCapability;
use App\Models\PortfolioExperience;
use App\Models\PortfolioHighlight;
use App\Models\PortfolioProject;
use App\Models\SeoPage;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PortfolioContentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Full database-backed Admin CMS controller for 100% dynamic portfolio management
 * (profile, Why Hire Me ROI, 30/60/90 blueprint, experiences, projects, capabilities, FAQs, route SEO).
 */
class PortfolioCmsController extends Controller
{
    public function index(PortfolioContentService $portfolio): JsonResponse
    {
        return response()->json([
            'profile' => $portfolio->profile(),
            'experiences' => PortfolioExperience::query()->ordered()->get(),
            'projects' => PortfolioProject::query()->ordered()->get(),
            'capabilities' => PortfolioCapability::query()->ordered()->get(),
            'highlights' => PortfolioHighlight::query()->ordered()->get(),
            'seo_pages' => SeoPage::query()->orderBy('route_key')->get(),
            'highlight_kinds' => PortfolioHighlight::KINDS,
        ]);
    }

    public function updateProfile(
        Request $request,
        PortfolioContentService $portfolio,
        AuditLogger $audit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $profile = $portfolio->profile();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'short_name' => ['required', 'string', 'max:40'],
            'role' => ['required', 'string', 'max:160'],
            'tagline' => ['required', 'string', 'max:500'],
            'location' => ['required', 'string', 'max:120'],
            'years_of_experience' => ['required', 'integer', 'min:1', 'max:60'],
            'bio' => ['required', 'string', 'max:2000'],
            'long_bio' => ['required', 'string', 'max:10000'],
            'work_preference' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'string', 'max:80'],
            'response_sla' => ['required', 'string', 'max:120'],
            'availability_status' => ['required', 'string', Rule::in(['open', 'consulting', 'unavailable'])],
            'availability_text' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'github_url' => ['nullable', 'url:https', 'max:255'],
            'github_handle' => ['nullable', 'string', 'max:80'],
            'linkedin_url' => ['nullable', 'url:https', 'max:255'],
            'x_url' => ['nullable', 'url:https', 'max:255'],
            'x_handle' => ['nullable', 'string', 'max:80'],
            'default_seo_title' => ['nullable', 'string', 'max:180'],
            'default_seo_description' => ['nullable', 'string', 'max:340'],
            'default_seo_keywords' => ['nullable', 'string', 'max:400'],
        ]);

        $profile->fill($validated)->save();
        $audit->record($actor, 'portfolio.profile_updated', 'PortfolioProfile', $profile->id, null, ['name' => $profile->name, 'years' => $profile->years_of_experience], $request);

        return response()->json([
            'message' => 'Portfolio profile updated.',
            'profile' => $profile->fresh(),
        ]);
    }

    public function storeHighlight(Request $request, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'kind' => ['required', 'string', Rule::in(PortfolioHighlight::KINDS)],
            'badge' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:220'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'details' => ['nullable', 'string', 'max:2000'],
            'metric' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $highlight = PortfolioHighlight::query()->create(array_merge(
            ['sort_order' => 10, 'is_published' => true],
            $validated,
        ));

        $audit->record($actor, 'portfolio.highlight_created', 'PortfolioHighlight', $highlight->id, null, ['kind' => $highlight->kind, 'title' => $highlight->title], $request);

        return response()->json(['message' => 'Highlight saved.', 'highlight' => $highlight], 201);
    }

    public function updateHighlight(Request $request, PortfolioHighlight $highlight, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'kind' => ['sometimes', 'string', Rule::in(PortfolioHighlight::KINDS)],
            'badge' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:180'],
            'subtitle' => ['nullable', 'string', 'max:220'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'details' => ['nullable', 'string', 'max:2000'],
            'metric' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $highlight->fill($validated)->save();
        $audit->record($actor, 'portfolio.highlight_updated', 'PortfolioHighlight', $highlight->id, null, ['title' => $highlight->title], $request);

        return response()->json(['message' => 'Highlight updated.', 'highlight' => $highlight->fresh()]);
    }

    public function destroyHighlight(Request $request, PortfolioHighlight $highlight, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $id = $highlight->id;
        $highlight->delete();
        $audit->record($actor, 'portfolio.highlight_deleted', 'PortfolioHighlight', $id, null, null, $request);

        return response()->json(['message' => 'Highlight deleted.']);
    }

    public function storeProject(Request $request, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateProject($request);

        $slug = PortfolioProject::generateUniqueSlug($validated['slug'] ?? $validated['name']);
        $project = PortfolioProject::query()->create(array_merge($validated, ['slug' => $slug]));
        $audit->record($actor, 'portfolio.project_created', 'PortfolioProject', $project->id, null, ['name' => $project->name], $request);

        return response()->json(['message' => 'Case study created.', 'project' => $project], 201);
    }

    public function updateProject(Request $request, PortfolioProject $project, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateProject($request, $project->id);

        if (isset($validated['slug']) && $validated['slug'] !== $project->slug) {
            $validated['slug'] = PortfolioProject::generateUniqueSlug($validated['slug'], $project->id);
        }

        $project->fill($validated)->save();
        $audit->record($actor, 'portfolio.project_updated', 'PortfolioProject', $project->id, null, ['name' => $project->name], $request);

        return response()->json(['message' => 'Case study updated.', 'project' => $project->fresh()]);
    }

    public function destroyProject(Request $request, PortfolioProject $project, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $id = $project->id;
        $project->delete();
        $audit->record($actor, 'portfolio.project_deleted', 'PortfolioProject', $id, null, null, $request);

        return response()->json(['message' => 'Case study deleted.']);
    }

    public function storeExperience(Request $request, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateExperience($request);

        $experience = PortfolioExperience::query()->create($validated);
        $audit->record($actor, 'portfolio.experience_created', 'PortfolioExperience', $experience->id, null, ['company' => $experience->company], $request);

        return response()->json(['message' => 'Experience entry saved.', 'experience' => $experience], 201);
    }

    public function updateExperience(Request $request, PortfolioExperience $experience, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateExperience($request);

        $experience->fill($validated)->save();
        $audit->record($actor, 'portfolio.experience_updated', 'PortfolioExperience', $experience->id, null, ['company' => $experience->company], $request);

        return response()->json(['message' => 'Experience entry updated.', 'experience' => $experience->fresh()]);
    }

    public function destroyExperience(Request $request, PortfolioExperience $experience, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $id = $experience->id;
        $experience->delete();
        $audit->record($actor, 'portfolio.experience_deleted', 'PortfolioExperience', $id, null, null, $request);

        return response()->json(['message' => 'Experience entry deleted.']);
    }

    public function storeCapability(Request $request, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateCapability($request);

        $capability = PortfolioCapability::query()->create($validated);
        $audit->record($actor, 'portfolio.capability_created', 'PortfolioCapability', $capability->id, null, ['title' => $capability->title], $request);

        return response()->json(['message' => 'Capability added.', 'capability' => $capability], 201);
    }

    public function updateCapability(Request $request, PortfolioCapability $capability, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $this->validateCapability($request);

        $capability->fill($validated)->save();
        $audit->record($actor, 'portfolio.capability_updated', 'PortfolioCapability', $capability->id, null, ['title' => $capability->title], $request);

        return response()->json(['message' => 'Capability updated.', 'capability' => $capability->fresh()]);
    }

    public function destroyCapability(Request $request, PortfolioCapability $capability, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $id = $capability->id;
        $capability->delete();
        $audit->record($actor, 'portfolio.capability_deleted', 'PortfolioCapability', $id, null, null, $request);

        return response()->json(['message' => 'Capability deleted.']);
    }

    public function updateSeoPage(Request $request, string $routeKey, AuditLogger $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:340'],
            'keywords' => ['nullable', 'string', 'max:400'],
            'og_type' => ['required', 'string', Rule::in(['website', 'profile', 'article'])],
        ]);

        $page = SeoPage::query()->updateOrCreate(
            ['route_key' => $routeKey],
            $validated,
        );

        $audit->record($actor, 'seo.page_updated', 'SeoPage', $routeKey, null, ['title' => $page->title], $request);

        return response()->json(['message' => "SEO metadata updated for {$routeKey}.", 'seo_page' => $page]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProject(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'slug' => ['nullable', 'string', 'max:160', Rule::unique('portfolio_projects', 'slug')->ignore($ignoreId)],
            'role' => ['required', 'string', 'max:120'],
            'metric' => ['required', 'string', 'max:100'],
            'scale' => ['required', 'string', 'max:140'],
            'summary' => ['required', 'string', 'max:1500'],
            'outcome' => ['required', 'string', 'max:2000'],
            'architecture_notes' => ['nullable', 'string', 'max:3000'],
            'stack' => ['required', 'array', 'min:1'],
            'stack.*' => ['string', 'max:60'],
            'live_url' => ['nullable', 'url:https', 'max:500'],
            'repo_url' => ['nullable', 'url:https', 'max:500'],
            'is_featured' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateExperience(Request $request): array
    {
        return $request->validate([
            'company' => ['required', 'string', 'max:140'],
            'role' => ['required', 'string', 'max:140'],
            'location' => ['nullable', 'string', 'max:120'],
            'period' => ['required', 'string', 'max:80'],
            'summary' => ['nullable', 'string', 'max:1500'],
            'highlights' => ['required', 'array', 'min:1'],
            'highlights.*.text' => ['required', 'string', 'max:1000'],
            'highlights.*.stack' => ['sometimes', 'array'],
            'highlights.*.stack.*' => ['string', 'max:60'],
            'stack' => ['required', 'array'],
            'stack.*' => ['string', 'max:60'],
            'is_current' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCapability(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'domain' => ['required', 'string', 'max:40'],
            'description' => ['required', 'string', 'max:1500'],
            'icon' => ['nullable', 'string', 'max:60'],
            'tags' => ['required', 'array', 'min:1'],
            'tags.*' => ['string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
    }
}
