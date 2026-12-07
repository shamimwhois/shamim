<?php

namespace App\Support;

/**
 * Per-request SEO metadata for the document head.
 *
 * Why a mutable singleton rather than layout params:
 *
 * Livewire page components resolve their layout from a class-level `#[Layout]`
 * attribute, whose `params` are evaluated before `mount()` runs. Every value
 * this app needs to emit — the post title, its excerpt, its tags — depends on
 * the bound model, so it cannot be known at attribute-evaluation time.
 *
 * Rather than fight that, a page component writes its metadata here during
 * mount and the head partial reads it at render time. The container is rebound
 * per request, and the instance is reset between Livewire requests, so there is
 * no bleed between pages.
 *
 * Everything has a sensible fallback, so a page that never touches this still
 * emits a valid, complete set of head tags.
 */
class Seo
{
    public ?string $title = null;

    public ?string $description = null;

    public ?string $canonical = null;

    public string $type = 'website';

    public ?string $image = null;

    public ?string $publishedAt = null;

    public ?string $modifiedAt = null;

    public ?string $authorName = null;

    public ?string $keywords = null;

    /** @var array<int, string> */
    public array $tags = [];

    public bool $noindex = false;

    public bool $nofollow = false;

    public ?string $noscriptHeading = null;

    public ?string $noscriptBody = null;

    /** @var array<int, array<string, mixed>> */
    public array $jsonLd = [];

    public function robotsDirective(): string
    {
        if ($this->noindex) {
            return $this->nofollow ? 'noindex, nofollow' : 'noindex, follow';
        }

        return 'index, follow, max-image-preview:large, max-snippet:-1';
    }

    /**
     * Populate from an array, ignoring unknown keys.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function set(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            if (property_exists($this, $key)) {
                $this->{$key} = $value;
            }
        }

        return $this;
    }

    /**
     * Append a Schema.org structured data node (Person, WebSite, BlogPosting, Product).
     *
     * @param  array<string, mixed>  $schema
     */
    public function addSchema(array $schema): static
    {
        $this->jsonLd[] = $schema;

        return $this;
    }

    /**
     * Serialize structured data safely for inline `<script type="application/ld+json">`.
     */
    public function jsonLdPayload(): ?string
    {
        if ($this->jsonLd === []) {
            return null;
        }

        $payload = count($this->jsonLd) === 1
            ? array_merge(['@context' => 'https://schema.org'], $this->jsonLd[0])
            : [
                '@context' => 'https://schema.org',
                '@graph' => $this->jsonLd,
            ];

        $encoded = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );

        return is_string($encoded) ? $encoded : null;
    }

    /**
     * The meta description, falling back to the author tagline.
     */
    public function resolvedDescription(): string
    {
        return $this->description ?? (string) config('portfolio.author.tagline');
    }

    /**
     * The canonical URL, falling back to the current request URL.
     */
    public function resolvedCanonical(): string
    {
        return $this->canonical ?? url()->current();
    }

    /**
     * The share card image, falling back to the site default.
     */
    public function resolvedImage(): string
    {
        return $this->image ?? url('/og-image.png');
    }

    /**
     * The X/Twitter handle of the author, if published.
     */
    public function handle(): ?string
    {
        return config('portfolio.author.links.x.handle');
    }
}
