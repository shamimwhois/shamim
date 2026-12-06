<?php

namespace App\Policies;

use App\Enums\AccountPermission;
use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    /**
     * Determine whether the user can view the post list in the dashboard.
     */
    public function viewAny(?User $user): bool
    {
        return $user !== null && $user->hasAnyPermission(
            AccountPermission::CreatePost,
            AccountPermission::UpdateOwnPost,
            AccountPermission::UpdateAnyPost,
        );
    }

    /**
     * Determine whether the reader can see the post on the public site.
     *
     * A published post is readable by anyone including guests, while a draft
     * or archived post is readable by its author or an admin who can manage
     * any post.
     */
    public function viewPublic(?User $user, Post $post): bool
    {
        return $post->isVisibleTo($user);
    }

    /**
     * Determine whether the user can open the post in the dashboard editor.
     */
    public function view(User $user, Post $post): bool
    {
        return $this->update($user, $post);
    }

    /**
     * Determine whether the user can create posts.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(AccountPermission::CreatePost);
    }

    /**
     * Determine whether the user can update the post.
     */
    public function update(User $user, Post $post): bool
    {
        if ($user->hasPermission(AccountPermission::UpdateAnyPost)) {
            return true;
        }

        return $user->id === $post->user_id
            && $user->hasPermission(AccountPermission::UpdateOwnPost);
    }

    /**
     * Determine whether the user can delete the post.
     */
    public function delete(User $user, Post $post): bool
    {
        if ($user->hasPermission(AccountPermission::DeleteAnyPost)) {
            return true;
        }

        return $user->id === $post->user_id
            && $user->hasPermission(AccountPermission::DeleteOwnPost);
    }

    /**
     * Determine whether the user can restore the post.
     */
    public function restore(User $user, Post $post): bool
    {
        return $this->delete($user, $post);
    }

    /**
     * Determine whether the user can permanently delete the post.
     */
    public function forceDelete(User $user, Post $post): bool
    {
        return $this->delete($user, $post);
    }

    /**
     * Determine whether the user can publish or unpublish the post.
     *
     * Requires the explicit `post:publish` permission in addition to edit
     * authority, keeping plain `User` accounts draft-only.
     */
    public function publish(User $user, Post $post): bool
    {
        return $user->hasPermission(AccountPermission::PublishPost)
            && $this->update($user, $post);
    }

    /**
     * Determine whether the user can feature a post on the public landing page.
     */
    public function feature(User $user): bool
    {
        return $user->hasPermission(AccountPermission::AccessAdminPanel);
    }
}
