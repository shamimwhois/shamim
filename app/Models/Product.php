<?php

namespace App\Models;

use App\Concerns\HasSlug;
use App\Enums\LicenseType;
use App\Enums\PricingModel;
use App\Enums\ProductStatus;
use App\Support\ContentCache;
use App\Support\Money;
use App\Support\SqlLike;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $product_category_id
 * @property string $name
 * @property string $slug
 * @property string $tagline
 * @property string $description
 * @property string $description_html
 * @property PricingModel $pricing_model
 * @property int $price_cents
 * @property string $currency
 * @property LicenseType $license_type
 * @property string $version
 * @property string|null $changelog
 * @property string|null $demo_url
 * @property string|null $docs_url
 * @property string|null $repo_url
 * @property string|null $composer_package
 * @property array<int, string>|null $requirements_json
 * @property array<int, string>|null $features_json
 * @property string $artifact_disk
 * @property string|null $artifact_path
 * @property string|null $artifact_name
 * @property int|null $artifact_size
 * @property ProductStatus $status
 * @property bool $is_featured
 * @property int $downloads_count
 * @property int $sales_count
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $seller
 * @property-read ProductCategory|null $category
 * @property-read Collection<int, Entitlement> $entitlements
 * @property-read Collection<int, OrderItem> $orderItems
 */
#[Fillable([
    'product_category_id',
    'name',
    'slug',
    'tagline',
    'description',
    'pricing_model',
    'price_cents',
    'currency',
    'license_type',
    'version',
    'changelog',
    'demo_url',
    'docs_url',
    'repo_url',
    'composer_package',
    'requirements_json',
    'features_json',
])]
class Product extends Model
{
    use HasSlug, SoftDeletes;

    protected static function booted(): void
    {
        static::saved(function (self $product): void {
            self::recountCategories(array_filter([
                $product->product_category_id,
                $product->getOriginal('product_category_id'),
            ]));
            ContentCache::flush();
        });

        static::deleted(function (self $product): void {
            self::recountCategories(array_filter([$product->product_category_id]));
            ContentCache::flush();
        });

        static::restored(function (self $product): void {
            self::recountCategories(array_filter([$product->product_category_id]));
            ContentCache::flush();
        });
    }

    /**
     * @param  array<int, mixed>  $categoryIds
     */
    public static function recountCategories(array $categoryIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $categoryIds)));

        foreach ($ids as $id) {
            if ($id <= 0) {
                continue;
            }

            $count = self::query()
                ->where('product_category_id', $id)
                ->where('status', ProductStatus::Published->value)
                ->whereNotNull('published_at')
                ->count();

            ProductCategory::query()
                ->whereKey($id)
                ->update(['products_count' => $count]);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pricing_model' => PricingModel::class,
            'price_cents' => 'integer',
            'license_type' => LicenseType::class,
            'status' => ProductStatus::class,
            'is_featured' => 'boolean',
            'downloads_count' => 'integer',
            'sales_count' => 'integer',
            'artifact_size' => 'integer',
            'requirements_json' => 'array',
            'features_json' => 'array',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isFree(): bool
    {
        return $this->pricing_model === PricingModel::Free || $this->price_cents === 0;
    }

    public function isPublished(): bool
    {
        return $this->status === ProductStatus::Published && $this->published_at !== null;
    }

    public function formattedPrice(): string
    {
        if ($this->isFree()) {
            return 'Free';
        }

        return Money::format($this->price_cents, $this->currency);
    }

    public function hasArtifact(): bool
    {
        return filled($this->artifact_path);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /**
     * @return HasMany<Entitlement, $this>
     */
    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', ProductStatus::Published->value)
            ->whereNotNull('published_at');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $trimmed = trim($term);

        if ($trimmed === '') {
            return;
        }

        SqlLike::whereContains($query, ['name', 'tagline', 'description', 'composer_package'], $trimmed);
    }
}
