<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PurchaseFlow;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $order_number
 * @property string $invoice_number
 * @property int $user_id
 * @property OrderStatus $status
 * @property PurchaseFlow $purchase_flow
 * @property string $currency
 * @property int $subtotal_cents
 * @property int $tax_rate_bps
 * @property int $tax_cents
 * @property int $total_cents
 * @property int $platform_commission_cents
 * @property string|null $gateway_driver
 * @property string $billing_name
 * @property string $billing_email
 * @property string|null $billing_company
 * @property string|null $billing_address
 * @property array<string, mixed>|null $billing_snapshot
 * @property string|null $notes
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $refunded_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $buyer
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, Payment> $payments
 * @property-read Payment|null $latestPayment
 * @property-read Collection<int, Entitlement> $entitlements
 */
#[Fillable([
    'billing_name',
    'billing_email',
    'billing_company',
    'billing_address',
    'notes',
])]
class Order extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'purchase_flow' => PurchaseFlow::class,
            'subtotal_cents' => 'integer',
            'tax_rate_bps' => 'integer',
            'tax_cents' => 'integer',
            'total_cents' => 'integer',
            'platform_commission_cents' => 'integer',
            'billing_snapshot' => 'array',
            'paid_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }

    public function isPaid(): bool
    {
        return $this->status === OrderStatus::Paid;
    }

    public function isPayable(): bool
    {
        return $this->status->isPayable() && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function formattedSubtotal(): string
    {
        return Money::format($this->subtotal_cents, $this->currency);
    }

    public function formattedTax(): string
    {
        return Money::format($this->tax_cents, $this->currency);
    }

    public function formattedTotal(): string
    {
        return Money::format($this->total_cents, $this->currency);
    }

    public function taxRatePercent(): string
    {
        return number_format($this->tax_rate_bps / 100, 2).'%';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * @return HasMany<Entitlement, $this>
     */
    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }
}
