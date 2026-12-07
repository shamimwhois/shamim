<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registered native mobile device (Android / iOS) bound to an authenticated user
 * for push notification routing and device lifecycle management.
 *
 * @property int $id
 * @property int $user_id
 * @property string $platform
 * @property string $device_name
 * @property string $app_version
 * @property string|null $push_token
 * @property string|null $push_token_hash
 * @property CarbonInterface|null $last_seen_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read User $user
 */
class MobileDevice extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'platform',
        'device_name',
        'app_version',
        'push_token',
    ];

    /** @var list<string> */
    protected $hidden = [
        'push_token',
        'push_token_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'push_token' => 'encrypted',
            'last_seen_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
