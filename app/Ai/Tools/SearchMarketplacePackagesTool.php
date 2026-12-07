<?php

namespace App\Ai\Tools;

use App\Models\Product;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchMarketplacePackagesTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Search published Laravel packages, architecture kits, and digital products in the marketplace catalog with pricing, license type, version, and live URLs.';
    }

    public function handle(Request $request): Stringable|string
    {
        $query = trim((string) ($request['query'] ?? ''));
        $limit = max(1, min(10, (int) ($request['limit'] ?? 5)));

        $products = Product::query()
            ->published()
            ->cardColumns()
            ->when($query !== '', fn ($q) => $q->search($query))
            ->orderByDesc('is_featured')
            ->orderByDesc('sales_count')
            ->limit($limit)
            ->get();

        $results = $products->map(static fn (Product $p): array => [
            'name' => $p->name,
            'slug' => $p->slug,
            'tagline' => $p->tagline,
            'price' => $p->formattedPrice(),
            'pricing_model' => $p->pricing_model->value,
            'license' => $p->license_type->label(),
            'version' => $p->version,
            'composer_package' => $p->composer_package,
            'features' => array_slice($p->features_json ?? [], 0, 5),
            'url' => route('marketplace.show', $p),
        ])->values()->all();

        return (string) json_encode(['packages' => $results, 'count' => count($results)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Optional keyword to filter marketplace packages by name, tagline, or Composer package.'),
            'limit' => $schema->integer()->min(1)->max(10)->description('Maximum number of packages to return (default 5).'),
        ];
    }
}
