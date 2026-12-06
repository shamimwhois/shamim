<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $driver
 * @property string $display_name
 * @property string|null $description
 * @property bool $is_enabled
 * @property string $mode
 * @property array<int, string> $supported_currencies
 * @property array<string, mixed>|null $public_config
 * @property array<string, mixed>|null $secret_config
 * @property int $sort_order
 * @property CarbonImmutable|null $last_verified_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'display_name',
    'description',
    'is_enabled',
    'mode',
    'supported_currencies',
    'public_config',
    'sort_order',
])]
class PaymentGateway extends Model
{
    /**
     * Never serialize raw secrets in array or JSON responses.
     *
     * @var list<string>
     */
    protected $hidden = [
        'secret_config',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'supported_currencies' => 'array',
            'public_config' => 'array',
            'secret_config' => 'encrypted:array',
            'sort_order' => 'integer',
            'last_verified_at' => 'immutable_datetime',
        ];
    }

    public function supportsCurrency(string $currency): bool
    {
        $upper = strtoupper($currency);
        $currencies = array_map('strtoupper', $this->supported_currencies);

        return in_array($upper, $currencies, true);
    }

    public function hasSecret(string $key): bool
    {
        $secrets = $this->secret_config ?? [];

        return isset($secrets[$key]) && is_string($secrets[$key]) && trim($secrets[$key]) !== '';
    }

    public function secret(string $key, ?string $default = null): ?string
    {
        $secrets = $this->secret_config ?? [];
        $value = $secrets[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }

    public function publicValue(string $key, ?string $default = null): ?string
    {
        $public = $this->public_config ?? [];
        $value = $public[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }

    public function isLiveMode(): bool
    {
        return $this->mode === 'live';
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeEnabled(Builder $query): void
    {
        $query->where('is_enabled', true)->orderBy('sort_order')->orderBy('display_name');
    }
}
