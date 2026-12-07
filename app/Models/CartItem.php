<?php

namespace App\Models;

use App\Enums\LicenseType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $product_id
 * @property string $list_type
 * @property LicenseType $license_type
 * @property int $quantity
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read Product $product
 */
#[Fillable(['product_id', 'list_type', 'license_type', 'quantity'])]
class CartItem extends Model
{
    public const string LIST_CART = 'cart';

    public const string LIST_SAVED = 'saved';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'license_type' => LicenseType::class,
            'quantity' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * Count active cart items for published products, memoized per HTTP request.
     */
    public static function cartCountFor(int $userId): int
    {
        $request = request();
        $cacheKey = '_cart_count_'.$userId;

        if ($request->route() !== null && $request->attributes->has($cacheKey)) {
            return (int) $request->attributes->get($cacheKey);
        }

        $count = self::query()
            ->where('user_id', $userId)
            ->where('list_type', self::LIST_CART)
            ->whereHas('product', fn ($q) => $q->published())
            ->count();

        if ($request->route() !== null) {
            $request->attributes->set($cacheKey, $count);
        }

        return $count;
    }
}
