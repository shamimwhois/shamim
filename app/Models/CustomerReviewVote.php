<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Privacy-preserving idempotent "Helpful" upvote on a customer review.
 *
 * @property int $id
 * @property int $customer_review_id
 * @property string $voter_hash
 * @property CarbonInterface|null $created_at
 * @property-read CustomerReview $review
 */
class CustomerReviewVote extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'customer_review_id',
        'voter_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CustomerReview, $this> */
    public function review(): BelongsTo
    {
        return $this->belongsTo(CustomerReview::class, 'customer_review_id');
    }
}
