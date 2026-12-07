<?php

namespace App\Ai\Tools;

use App\Models\Post;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchEngineeringArticlesTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Search published technical blog articles on Laravel, PHP 8.5, MySQL/PostgreSQL performance, queues, security, and TypeScript to cite exact reading links.';
    }

    public function handle(Request $request): Stringable|string
    {
        $query = trim((string) ($request['query'] ?? ''));
        $limit = max(1, min(10, (int) ($request['limit'] ?? 5)));

        $posts = Post::query()
            ->published()
            ->cardColumns()
            ->with('category:id,name,slug')
            ->when($query !== '', fn ($q) => $q->search($query))
            ->recent()
            ->limit($limit)
            ->get();

        $results = $posts->map(static fn (Post $post): array => [
            'title' => $post->title,
            'slug' => $post->slug,
            'category' => $post->category?->name,
            'excerpt' => $post->excerpt,
            'reading_time' => $post->reading_time,
            'published_at' => $post->published_at?->toDateString(),
            'url' => route('blog.show', $post),
        ])->values()->all();

        return (string) json_encode(['articles' => $results, 'count' => count($results)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Search term matching article titles, excerpts, or plain-text content.'),
            'limit' => $schema->integer()->min(1)->max(10)->description('Maximum number of articles to return (default 5).'),
        ];
    }
}
