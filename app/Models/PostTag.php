<?php

namespace App\Models;

use App\Actions\Posts\SyncTaxonomyCounts;
use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot model for the post_tag table.
 *
 * @property int $post_id
 * @property int $tag_id
 */
class PostTag extends Pivot
{
    /**
     * The table associated with the pivot.
     *
     * @var string
     */
    protected $table = 'post_tag';

    /**
     * Indicates the pivot has no single incrementing key.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * The pivot table has no timestamp columns.
     *
     * @var bool
     */
    public $timestamps = false;

    /**
     * Atomically reconcile the parent tag's published-post counter after a pivot write.
     */
    protected static function booted(): void
    {
        $sync = function (self $pivot): void {
            app(SyncTaxonomyCounts::class)->recountByIds([], [(int) $pivot->tag_id]);
            ContentCache::flush();
        };

        static::saved($sync);
        static::deleted($sync);
    }
}
