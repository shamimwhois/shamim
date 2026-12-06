<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Str;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Renders authored Markdown into sanitised HTML and a plain-text projection.
 *
 * Uses League CommonMark (GFM) for spec-compliant parsing (tables, fenced code
 * blocks with blank lines, CRLF normalization, snake_case preservation) and a
 * strict DOM-based allowlist sanitiser so no script or unsafe URL scheme can
 * ever reach `posts.body_html`, RSS feeds, or live previews.
 */
class MarkdownRenderer
{
    /**
     * Tags permitted in rendered output.
     *
     * @var list<string>
     */
    protected const array ALLOWED_TAGS = [
        'p', 'br', 'hr',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'em', 'del', 'code', 'pre', 'kbd', 'mark', 'sub', 'sup',
        'ul', 'ol', 'li',
        'blockquote',
        'a',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'img',
    ];

    /**
     * Dangerous container tags whose content must be removed entirely.
     *
     * @var list<string>
     */
    protected const array DROP_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math',
    ];

    private ?GithubFlavoredMarkdownConverter $converter = null;

    /**
     * Render Markdown to sanitised HTML with deduplicated heading anchors.
     */
    public function render(string $markdown): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($markdown));

        if ($normalized === '') {
            return '';
        }

        $rawHtml = (string) $this->converter()->convert($normalized);

        return $this->sanitize($rawHtml);
    }

    /**
     * Count the words in Markdown using the plain-text projection.
     */
    public function countWords(string $markdown): int
    {
        $plain = $this->toPlainText($markdown);

        if ($plain === '') {
            return 0;
        }

        return count(preg_split('/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * Estimate reading time in whole minutes, never less than one.
     */
    public function readingTime(string $markdown, ?int $wordsPerMinute = null): int
    {
        $rate = $wordsPerMinute ?? (int) config('portfolio.blog.words_per_minute', 200);

        return max(1, (int) ceil($this->countWords($markdown) / max(1, $rate)));
    }

    /**
     * Project Markdown into searchable, printable plain text.
     */
    public function toPlainText(string $markdown): string
    {
        $html = $this->render($markdown);

        if ($html === '') {
            return '';
        }

        $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? '';
        $text = preg_replace('/<\/(p|div|h[1-6]|li|blockquote|pre|tr|hr)>/i', ' ', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Extract the document outline (h2 and h3 headings) for a table of contents.
     *
     * Reads the deduplicated `id` attributes injected during rendering so TOC
     * anchor links always match the rendered DOM 1:1.
     *
     * @return array<int, array{level: int, id: string, text: string}>
     */
    public function outline(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = $this->loadHtmlFragment($html);
        $root = $dom->getElementById('__markdown_root__');

        if (! $root instanceof DOMElement) {
            return [];
        }

        $headings = [];
        $usedIds = [];

        foreach ($root->getElementsByTagName('*') as $node) {
            $tag = strtolower($node->tagName);

            if ($tag !== 'h2' && $tag !== 'h3') {
                continue;
            }

            $text = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');

            if ($text === '') {
                continue;
            }

            $id = trim($node->getAttribute('id'));

            if ($id === '') {
                $id = $this->uniqueHeadingId($text, $usedIds);
            } else {
                $usedIds[$id] = true;
            }

            $headings[] = [
                'level' => (int) substr($tag, 1),
                'id' => $id,
                'text' => $text,
            ];
        }

        return $headings;
    }

    /**
     * Lazily construct the configured CommonMark GFM converter.
     */
    protected function converter(): GithubFlavoredMarkdownConverter
    {
        return $this->converter ??= new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 25,
        ]);
    }

    /**
     * Sanitise HTML via DOMDocument allowlists and enrich headings/code/links.
     */
    protected function sanitize(string $html): string
    {
        $dom = $this->loadHtmlFragment($html);
        $root = $dom->getElementById('__markdown_root__');

        if (! $root instanceof DOMElement) {
            return '';
        }

        $usedIds = [];
        $this->sanitizeChildren($root, $usedIds);

        $output = '';

        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child) ?: '';
        }

        return trim($output);
    }

    /**
     * Recursively sanitise child nodes of a DOM element.
     *
     * @param  array<string, bool>  $usedIds
     */
    protected function sanitizeChildren(DOMNode $parent, array &$usedIds): void
    {
        $children = [];

        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($child);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
                $parent->removeChild($child);

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                $this->sanitizeChildren($child, $usedIds);
                $this->unwrapNode($child);

                continue;
            }

            $this->sanitizeElement($child, $tag, $usedIds);
            $this->sanitizeChildren($child, $usedIds);
        }
    }

    /**
     * Filter attributes and apply canonical metadata on an allowlisted element.
     *
     * @param  array<string, bool>  $usedIds
     */
    protected function sanitizeElement(DOMElement $element, string $tag, array &$usedIds): void
    {
        // Promote CommonMark's `<pre><code class="language-php">` onto `<pre data-language="php">`.
        if ($tag === 'pre') {
            $dataLanguage = trim($element->getAttribute('data-language'));

            if ($dataLanguage === '') {
                foreach ($element->childNodes as $child) {
                    if ($child instanceof DOMElement && strtolower($child->tagName) === 'code') {
                        if (preg_match('/\blanguage-([a-z0-9_+#.-]+)\b/i', $child->getAttribute('class'), $matches) === 1) {
                            $dataLanguage = strtolower($matches[1]);
                        }
                    }
                }
            }

            $this->removeAllAttributes($element);

            if ($dataLanguage !== '') {
                $element->setAttribute('data-language', $dataLanguage);
            }

            return;
        }

        if (in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], true)) {
            $text = trim(preg_replace('/\s+/u', ' ', $element->textContent) ?? '');
            $this->removeAllAttributes($element);

            if ($text !== '') {
                $element->setAttribute('id', $this->uniqueHeadingId($text, $usedIds));
            }

            return;
        }

        if ($tag === 'a') {
            $href = trim($element->getAttribute('href'));
            $title = trim($element->getAttribute('title'));

            $this->removeAllAttributes($element);

            if ($href !== '' && $this->isSafeHref($href)) {
                $element->setAttribute('href', $href);

                if (preg_match('#^https?://#i', $href) === 1) {
                    $element->setAttribute('target', '_blank');
                    $element->setAttribute('rel', 'noopener noreferrer');
                }
            }

            if ($title !== '') {
                $element->setAttribute('title', $title);
            }

            return;
        }

        if ($tag === 'img') {
            $src = trim($element->getAttribute('src'));
            $alt = $element->getAttribute('alt');
            $title = trim($element->getAttribute('title'));

            $this->removeAllAttributes($element);

            if ($src === '' || ! $this->isSafeImageSrc($src)) {
                $element->parentNode?->removeChild($element);

                return;
            }

            $element->setAttribute('src', $src);
            $element->setAttribute('alt', $alt);
            $element->setAttribute('loading', 'lazy');

            if ($title !== '') {
                $element->setAttribute('title', $title);
            }

            return;
        }

        $this->removeAllAttributes($element);
    }

    /**
     * Remove every attribute on an element before writing allowlisted ones.
     */
    protected function removeAllAttributes(DOMElement $element): void
    {
        $names = [];

        foreach ($element->attributes as $attribute) {
            $names[] = $attribute->name;
        }

        foreach ($names as $name) {
            $element->removeAttribute($name);
        }
    }

    /**
     * Replace a disallowed element with its sanitised child nodes.
     */
    protected function unwrapNode(DOMElement $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    /**
     * Load an HTML fragment into a UTF-8 DOMDocument inside a root sentinel.
     */
    protected function loadHtmlFragment(string $html): DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="__markdown_root__">'
            .$html
            .'</div></body></html>';

        $dom->loadHTML($wrapped, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $dom;
    }

    /**
     * Generate a deduplicated slug ID for a heading.
     *
     * @param  array<string, bool>  $usedIds
     */
    protected function uniqueHeadingId(string $text, array &$usedIds): string
    {
        $base = Str::slug($text);
        $base = $base !== '' ? $base : 'section';
        $candidate = $base;
        $counter = 2;

        while (isset($usedIds[$candidate])) {
            $candidate = "{$base}-{$counter}";
            $counter++;
        }

        $usedIds[$candidate] = true;

        return $candidate;
    }

    /**
     * Determine whether an anchor `href` uses an explicitly safe URL scheme or
     * relative target. Fails closed on control characters, protocol-relative
     * URLs, or malformed URLs that `parse_url()` cannot parse.
     */
    protected function isSafeHref(string $url): bool
    {
        return $this->isSafeUrl($url, ['http', 'https', 'mailto'], allowFragment: true);
    }

    /**
     * Determine whether an image `src` uses an explicitly safe HTTP(S) or
     * site-relative path (never `mailto:`, `data:`, `javascript:`, or `//`).
     */
    protected function isSafeImageSrc(string $url): bool
    {
        return $this->isSafeUrl($url, ['http', 'https'], allowFragment: false);
    }

    /**
     * Strict fail-closed URL validator.
     *
     * @param  list<string>  $allowedSchemes
     */
    protected function isSafeUrl(string $url, array $allowedSchemes, bool $allowFragment): bool
    {
        $trimmed = trim($url);

        if ($trimmed === '') {
            return false;
        }

        // Reject ASCII C0 control characters and DEL anywhere in the URL;
        // browsers strip them before scheme resolution (WHATWG URL §4.3).
        if (preg_match('/[\x00-\x1F\x7F]/', $trimmed) === 1) {
            return false;
        }

        // Reject protocol-relative URLs (//evil.com) and backslash tricks (\, /\evil.com, /%5Cevil.com).
        $normalizedPrefix = rawurldecode($trimmed);
        if (
            str_starts_with($trimmed, '//')
            || str_starts_with($trimmed, '\\')
            || str_starts_with($trimmed, '/\\')
            || str_starts_with($normalizedPrefix, '//')
            || str_starts_with($normalizedPrefix, '\\')
            || str_starts_with($normalizedPrefix, '/\\')
        ) {
            return false;
        }

        $decoded = html_entity_decode($trimmed, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('/[\x00-\x1F\x7F]/', $decoded) === 1) {
            return false;
        }

        $parts = parse_url($decoded);

        // Fail closed when PHP cannot parse the URL (e.g. `javascript://foo:bar`).
        if ($parts === false) {
            return false;
        }

        if (isset($parts['scheme'])) {
            return in_array(strtolower($parts['scheme']), $allowedSchemes, true);
        }

        // Reject any colon before the first `/`, `?`, or `#` (obfuscated scheme).
        $firstDelimiter = strcspn($decoded, '/?#');
        $prefix = substr($decoded, 0, $firstDelimiter);

        if (str_contains($prefix, ':')) {
            return false;
        }

        if (! $allowFragment && str_starts_with($decoded, '#')) {
            return false;
        }

        return true;
    }
}
