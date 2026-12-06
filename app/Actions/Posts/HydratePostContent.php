<?php

namespace App\Actions\Posts;

use App\Support\MarkdownRenderer;
use Illuminate\Support\Str;

/**
 * Shared persistence logic for the derived post representations.
 *
 * Produces `body_html`, `body_text`, `word_count`, `reading_time`, and
 * `excerpt` from a single Markdown render pass using the configured reading
 * pace (`portfolio.blog.words_per_minute`).
 */
class HydratePostContent
{
    public function __construct(protected MarkdownRenderer $renderer) {}

    /**
     * Derive and assign every content-derived attribute on the post.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{
     *     body: string,
     *     body_html: string,
     *     body_text: string,
     *     word_count: int,
     *     reading_time: int,
     *     excerpt: string
     * }
     */
    public function handle(array $attributes): array
    {
        $body = (string) ($attributes['body'] ?? '');
        $bodyHtml = $this->renderer->render($body);
        $plainText = $this->htmlToPlainText($bodyHtml);
        $wordCount = $this->countWords($plainText);
        $wordsPerMinute = max(1, (int) config('portfolio.blog.words_per_minute', 200));

        $excerpt = isset($attributes['excerpt']) && is_string($attributes['excerpt']) && trim($attributes['excerpt']) !== ''
            ? trim($attributes['excerpt'])
            : Str::limit($plainText, 180);

        return [
            'body' => $body,
            'body_html' => $bodyHtml,
            'body_text' => $plainText,
            'word_count' => $wordCount,
            'reading_time' => max(1, (int) ceil($wordCount / $wordsPerMinute)),
            'excerpt' => $excerpt,
        ];
    }

    /**
     * Project already-rendered HTML into plain text without re-parsing Markdown.
     */
    protected function htmlToPlainText(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $text = preg_replace('/<\/(p|div|h[1-6]|li|blockquote|pre|tr|hr)>/i', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Count Unicode words in a plain-text projection, matching MarkdownRenderer.
     */
    protected function countWords(string $text): int
    {
        if ($text === '') {
            return 0;
        }

        return count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
