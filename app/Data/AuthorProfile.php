<?php

namespace App\Data;

use App\Services\SiteSettings;

/**
 * Static professional profile used by the landing, about, and resume surfaces.
 *
 * Kept as configuration with live Admin SiteSettings overrides so the site
 * owner can update role, availability, and CV delivery in seconds without a deploy.
 */
readonly class AuthorProfile
{
    /**
     * @param  array<int, array{title: string, description: string, icon: string, tags: array<int, string>, domain?: string}>  $expertise
     * @param  array<int, array{name: string, role: string, summary: string, outcome: string, stack: array<int, string>, url: string|null, metric?: string, scale?: string, architecture_notes?: string}>  $projects
     * @param  array<int, array{company: string, period: string, roles: array<int, array{title: string, period: string, highlights: array<int, array{text: string, stack: array<int, string>}>}>}>  $experience
     * @param  array<int, array{label: string, value: string}>  $stats
     * @param  array<string, array{label: string, url: string|null, handle: string|null}>  $links
     * @param  array<int, array{label: string, value: string, detail: string}>  $engineeringStandards
     */
    public function __construct(
        public string $name,
        public string $role,
        public string $tagline,
        public string $location,
        public string $availability,
        public string $bio,
        public string $longBio,
        public int $yearsOfExperience,
        public array $expertise,
        public array $projects,
        public array $experience,
        public array $stats,
        public array $links,
        public array $engineeringStandards = [],
    ) {}

    /**
     * Build the profile from configuration and live Admin settings.
     */
    public static function fromConfig(): self
    {
        /** @var array<string, mixed> $config */
        $config = (array) config('portfolio.author', []);

        /** @var array<int, array{title: string, description: string, icon: string, tags: array<int, string>, domain?: string}> $expertise */
        $expertise = is_array($config['expertise'] ?? null) ? $config['expertise'] : [];
        /** @var array<int, array{name: string, role: string, summary: string, outcome: string, stack: array<int, string>, url: string|null, metric?: string, scale?: string, architecture_notes?: string}> $projects */
        $projects = is_array($config['projects'] ?? null) ? $config['projects'] : [];
        /** @var array<int, array{company: string, period: string, roles: array<int, array{title: string, period: string, highlights: array<int, array{text: string, stack: array<int, string>}>}>}> $experience */
        $experience = is_array($config['experience'] ?? null) ? $config['experience'] : [];
        /** @var array<int, array{label: string, value: string}> $stats */
        $stats = is_array($config['stats'] ?? null) ? $config['stats'] : [];
        /** @var array<string, array{label: string, url: string|null, handle: string|null}> $links */
        $links = is_array($config['links'] ?? null) ? $config['links'] : [];
        /** @var array<int, array{label: string, value: string, detail: string}> $engineeringStandards */
        $engineeringStandards = is_array($config['engineering_standards'] ?? null) ? $config['engineering_standards'] : [];

        $settings = app(SiteSettings::class);

        return new self(
            name: (string) ($settings->get('portfolio.name') ?? $config['name'] ?? config('app.name', 'DevFolio')),
            role: (string) ($settings->get('portfolio.role') ?? $config['role'] ?? ''),
            tagline: (string) ($settings->get('portfolio.tagline') ?? $config['tagline'] ?? ''),
            location: (string) ($settings->get('portfolio.location') ?? $config['location'] ?? ''),
            availability: (string) ($settings->get('portfolio.availability_text') ?? $config['availability'] ?? $settings->availabilityStatus()->label()),
            bio: (string) ($settings->get('portfolio.bio') ?? $config['bio'] ?? ''),
            longBio: (string) ($config['long_bio'] ?? ''),
            yearsOfExperience: (int) ($settings->get('portfolio.years_of_experience') ?? $config['years_of_experience'] ?? 0),
            expertise: $expertise,
            projects: $projects,
            experience: $experience,
            stats: $stats,
            links: $links,
            engineeringStandards: $engineeringStandards,
        );
    }

    /**
     * Get a single link by key, or null when it is not published.
     *
     * @return array{label: string, url: string|null, handle: string|null}|null
     */
    public function link(string $key): ?array
    {
        $link = $this->links[$key] ?? null;

        return filled($link['url'] ?? null) ? $link : null;
    }
}
