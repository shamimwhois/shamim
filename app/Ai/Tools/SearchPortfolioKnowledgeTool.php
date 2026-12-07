<?php

namespace App\Ai\Tools;

use App\Models\PortfolioHighlight;
use App\Services\PortfolioContentService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchPortfolioKnowledgeTool implements Tool
{
    public function __construct(
        private readonly PortfolioContentService $portfolio,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retrieve verified database-backed information about the engineer profile, 15+ years experience, case studies, technical capabilities, Why Hire Me ROI pillars, 30/60/90-day impact blueprint, availability, and hiring FAQs.';
    }

    public function handle(Request $request): Stringable|string
    {
        $section = strtolower(trim((string) ($request['section'] ?? 'all')));
        $profile = $this->portfolio->profile();

        $payload = [
            'profile' => [
                'name' => $profile->name,
                'role' => $profile->role,
                'years_of_experience' => $profile->years_of_experience,
                'location' => $profile->location,
                'timezone' => $profile->timezone,
                'work_preference' => $profile->work_preference,
                'response_sla' => $profile->response_sla,
                'availability' => $profile->availability_text,
                'bio' => $profile->bio,
                'cv_url' => route('cv.download'),
            ],
        ];

        if ($section === 'all' || $section === 'why_hire') {
            $payload['why_hire_me'] = $this->portfolio->formattedHighlights(PortfolioHighlight::KIND_WHY_HIRE);
            $payload['impact_blueprint'] = $this->portfolio->formattedHighlights(PortfolioHighlight::KIND_IMPACT_STEP);
        }

        if ($section === 'all' || $section === 'projects') {
            $payload['projects'] = $this->portfolio->formattedProjects();
        }

        if ($section === 'all' || $section === 'experience') {
            $payload['experiences'] = $this->portfolio->formattedExperiences();
        }

        if ($section === 'all' || $section === 'capabilities') {
            $payload['capabilities'] = $this->portfolio->formattedCapabilities();
        }

        if ($section === 'all' || $section === 'faq') {
            $payload['faqs'] = $this->portfolio->formattedHighlights(PortfolioHighlight::KIND_FAQ);
        }

        if ($section === 'all' || $section === 'ecosystem') {
            $payload['ecosystem'] = $this->portfolio->formattedHighlights(PortfolioHighlight::KIND_ECOSYSTEM);
        }

        return (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'section' => $schema->string()
                ->enum(['all', 'why_hire', 'projects', 'experience', 'capabilities', 'faq', 'ecosystem'])
                ->description('Portfolio knowledge slice to retrieve.'),
        ];
    }
}
