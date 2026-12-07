<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Signed, one-time client review invitation issued by Admin after project or order delivery.
 *
 * @property int $id
 * @property string $token
 * @property string $client_name
 * @property string $client_email
 * @property string|null $client_company
 * @property string|null $client_role
 * @property string $service_category
 * @property string|null $project_title
 * @property int|null $product_id
 * @property int|null $order_id
 * @property bool $auto_approve
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $used_at
 * @property int|null $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Product|null $product
 * @property-read Order|null $order
 * @property-read User|null $creator
 */
class ReviewInvite extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'client_name',
        'client_email',
        'client_company',
        'client_role',
        'service_category',
        'project_title',
        'product_id',
        'order_id',
        'auto_approve',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auto_approve' => 'boolean',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isUsable(): bool
    {
        if ($this->used_at !== null) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public function statusLabel(): string
    {
        if ($this->used_at !== null) {
            return 'completed';
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return 'expired';
        }

        return 'active';
    }
}
