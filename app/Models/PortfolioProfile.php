<?php

namespace App\Models;

use App\Support\ContentCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $short_name
 * @property string $role
 * @property string $tagline
 * @property string $location
 * @property int $years_of_experience
 * @property string $bio
 * @property string $long_bio
 * @property string $work_preference
 * @property string $timezone
 * @property string $response_sla
 * @property string $availability_status
 * @property string $availability_text
 * @property string|null $email
 * @property string|null $github_url
 * @property string|null $github_handle
 * @property string|null $linkedin_url
 * @property string|null $x_url
 * @property string|null $x_handle
 * @property string|null $default_seo_title
 * @property string|null $default_seo_description
 * @property string|null $default_seo_keywords
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'name',
    'short_name',
    'role',
    'tagline',
    'location',
    'years_of_experience',
    'bio',
    'long_bio',
    'work_preference',
    'timezone',
    'response_sla',
    'availability_status',
    'availability_text',
    'email',
    'github_url',
    'github_handle',
    'linkedin_url',
    'x_url',
    'x_handle',
    'default_seo_title',
    'default_seo_description',
    'default_seo_keywords',
])]
class PortfolioProfile extends Model
{
    protected static function booted(): void
    {
        static::saved(fn () => ContentCache::flush());
        static::deleted(fn () => ContentCache::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'years_of_experience' => 'integer',
        ];
    }

    /**
     * Structured social & contact links derived directly from the database record.
     *
     * @return array<string, array{label: string, url: string, handle: string|null}>
     */
    public function socialLinks(): array
    {
        $links = [];

        if (filled($this->email)) {
            $email = trim((string) $this->email);
            $links['email'] = [
                'label' => 'Email',
                'url' => str_starts_with($email, 'mailto:') ? $email : 'mailto:'.$email,
                'handle' => str_replace('mailto:', '', $email),
            ];
        }

        if (filled($this->github_url)) {
            $links['github'] = [
                'label' => 'GitHub',
                'url' => (string) $this->github_url,
                'handle' => $this->github_handle,
            ];
        }

        if (filled($this->linkedin_url)) {
            $links['linkedin'] = [
                'label' => 'LinkedIn',
                'url' => (string) $this->linkedin_url,
                'handle' => null,
            ];
        }

        if (filled($this->x_url)) {
            $links['x'] = [
                'label' => 'X',
                'url' => (string) $this->x_url,
                'handle' => $this->x_handle,
            ];
        }

        $links['rss'] = [
            'label' => 'RSS',
            'url' => '/feed.xml',
            'handle' => null,
        ];

        return $links;
    }
}
