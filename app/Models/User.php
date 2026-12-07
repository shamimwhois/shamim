<?php

namespace App\Models;

use App\Actions\Posts\SyncTaxonomyCounts;
use App\Concerns\HasAccountRole;
use App\Enums\AccountRole;
use App\Support\ContentCache;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property AccountRole $role
 * @property CarbonImmutable|null $suspended_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Collection<int, Post> $posts
 * @property-read Collection<int, Comment> $comments
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasAccountRole, HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that should have default values.
     *
     * Declared here as well as on the migration column so the model is correct
     * before any insert round-trips to the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => AccountRole::User->value,
        'suspended_at' => null,
    ];

    /**
     * @var array<int, array{categories: list<int>, tags: list<int>}>
     */
    private static array $pendingTaxonomyReconciliations = [];

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            if ($user->email !== '') {
                $user->email = Str::lower(trim($user->email));
            }
        });

        static::deleting(function (self $user): void {
            $postIds = $user->posts()->withTrashed()->pluck('id');

            if ($postIds->isNotEmpty()) {
                /** @var list<int> $categoryIds */
                $categoryIds = $user->posts()
                    ->withTrashed()
                    ->whereNotNull('category_id')
                    ->distinct()
                    ->pluck('category_id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();

                /** @var list<int> $tagIds */
                $tagIds = DB::table('post_tag')
                    ->whereIn('post_id', $postIds)
                    ->distinct()
                    ->pluck('tag_id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->values()
                    ->all();

                self::$pendingTaxonomyReconciliations[$user->id] = [
                    'categories' => $categoryIds,
                    'tags' => $tagIds,
                ];
            }
        });

        static::deleted(function (self $user): void {
            $user->tokens()->delete();

            if (config('session.driver') === 'database' && Schema::hasTable((string) config('session.table', 'sessions'))) {
                DB::table((string) config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }

            $pending = self::$pendingTaxonomyReconciliations[$user->id] ?? null;
            unset(self::$pendingTaxonomyReconciliations[$user->id]);

            if ($pending !== null) {
                app(SyncTaxonomyCounts::class)->recountByIds($pending['categories'], $pending['tags']);
                ContentCache::flush();
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => AccountRole::class,
            'suspended_at' => 'immutable_datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function isSuspended(): bool
    {
        return array_key_exists('suspended_at', $this->attributes) && $this->attributes['suspended_at'] !== null;
    }

    /**
     * Get the posts authored by this user.
     *
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /**
     * Get the comments written by this user.
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Get the marketplace products authored by this seller.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'user_id');
    }

    /**
     * Get the orders placed by this buyer.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    /**
     * Get the active and revoked product entitlements belonging to this user.
     *
     * @return HasMany<Entitlement, $this>
     */
    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class, 'user_id');
    }

    /**
     * Get the persistent cart and saved-for-later items belonging to this user.
     *
     * @return HasMany<CartItem, $this>
     */
    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class, 'user_id');
    }

    /**
     * Determine whether this user holds an active entitlement for the product.
     */
    public function ownsProduct(Product $product): bool
    {
        return $this->entitlements()
            ->active()
            ->where('product_id', $product->id)
            ->exists();
    }

    /**
     * Get the user's initials.
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
