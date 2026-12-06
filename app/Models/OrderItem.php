<?php

namespace App\Models;

use App\Enums\LicenseType;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property int $seller_id
 * @property string $product_name
 * @property string $product_version
 * @property LicenseType $license_type
 * @property int $unit_price_cents
 * @property int $quantity
 * @property int $line_total_cents
 * @property int $commission_rate_bps
 * @property int $commission_cents
 * @property int $seller_net_cents
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Order $order
 * @property-read Product $product
 * @property-read User $seller
 */
class OrderItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'license_type' => LicenseType::class,
            'unit_price_cents' => 'integer',
            'quantity' => 'integer',
            'line_total_cents' => 'integer',
            'commission_rate_bps' => 'integer',
            'commission_cents' => 'integer',
            'seller_net_cents' => 'integer',
        ];
    }

    public function formattedLineTotal(string $currency = 'USD'): string
    {
        return Money::format($this->line_total_cents, $currency);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
