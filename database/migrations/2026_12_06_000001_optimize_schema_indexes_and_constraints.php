<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add missing foreign-key and composite covering indexes, normalize user
     * emails to lowercase, and widen `passkeys.credential_id` to conform to
     * WebAuthn Level 2/3 credential ID length limits.
     */
    public function up(): void
    {
        // Normalize any existing mixed-case email addresses safely.
        DB::table('users')
            ->select(['id', 'email'])
            ->orderBy('id')
            ->chunkById(500, function ($users): void {
                foreach ($users as $user) {
                    $normalized = strtolower(trim((string) $user->email));

                    if ($normalized !== $user->email) {
                        DB::table('users')
                            ->where('id', $user->id)
                            ->update(['email' => $normalized]);
                    }
                }
            });

        Schema::table('posts', function (Blueprint $table): void {
            $table->index('category_id', 'posts_category_id_index');
            $table->index(['status', 'deleted_at', 'published_at', 'id'], 'posts_public_listing_index');
            $table->index(['user_id', 'deleted_at', 'updated_at'], 'posts_author_dashboard_index');
            $table->index(['user_id', 'status', 'deleted_at', 'view_count'], 'posts_author_top_index');
            $table->index(['category_id', 'status', 'deleted_at', 'published_at'], 'posts_category_public_index');
            $table->index(['status', 'is_featured', 'deleted_at', 'published_at'], 'posts_featured_public_index');
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->index('user_id', 'comments_user_id_index');
            $table->index(['post_id', 'status', 'parent_id', 'created_at'], 'comments_thread_index');
            $table->index(['parent_id', 'status', 'created_at'], 'comments_replies_index');
        });

        Schema::table('tags', function (Blueprint $table): void {
            $table->index(['posts_count', 'name'], 'tags_popular_index');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->index('created_at', 'users_created_at_index');
            $table->index(['role', 'created_at'], 'users_role_created_at_index');
        });

        Schema::table('jobs', function (Blueprint $table): void {
            $table->index(['queue', 'reserved_at', 'available_at'], 'jobs_worker_poll_index');
        });

        $driver = Schema::getConnection()->getDriverName();
        $credentialIdLength = in_array($driver, ['mysql', 'mariadb'], true) ? 512 : 1500;

        Schema::table('passkeys', function (Blueprint $table) use ($credentialIdLength): void {
            $table->string('credential_id', $credentialIdLength)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropIndex('posts_category_id_index');
            $table->dropIndex('posts_public_listing_index');
            $table->dropIndex('posts_author_dashboard_index');
            $table->dropIndex('posts_author_top_index');
            $table->dropIndex('posts_category_public_index');
            $table->dropIndex('posts_featured_public_index');
        });

        Schema::table('comments', function (Blueprint $table): void {
            $table->dropIndex('comments_user_id_index');
            $table->dropIndex('comments_thread_index');
            $table->dropIndex('comments_replies_index');
        });

        Schema::table('tags', function (Blueprint $table): void {
            $table->dropIndex('tags_popular_index');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_created_at_index');
            $table->dropIndex('users_role_created_at_index');
        });

        Schema::table('jobs', function (Blueprint $table): void {
            $table->dropIndex('jobs_worker_poll_index');
        });

        Schema::table('passkeys', function (Blueprint $table): void {
            $table->string('credential_id', 255)->change();
        });
    }
};
