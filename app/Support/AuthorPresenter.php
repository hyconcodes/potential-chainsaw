<?php

namespace App\Support;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Support\Social\AuthorView;

/**
 * The only place that decides how a post or comment author is rendered.
 * Anonymous items never expose their member id, username or real avatar.
 */
class AuthorPresenter
{
    public function for(Post|Comment $item, ?User $viewer): AuthorView
    {
        if ($item->is_anonymous) {
            $isAuthor = $viewer !== null && (int) $viewer->getKey() === (int) $item->user_id;

            return new AuthorView(
                anonymous: true,
                locked: false,
                isSelf: $isAuthor,
                showAnonymousChip: $isAuthor,
                userId: null,
                username: null,
                name: $item->anon_name ?: 'Anonymous',
                avatarUrl: null,
                initial: 'U',
                gradientClass: '',
            );
        }

        $author = $item->user;

        if ($author === null) {
            return new AuthorView(
                anonymous: false,
                locked: true,
                isSelf: false,
                showAnonymousChip: false,
                userId: null,
                username: null,
                name: 'Unavailable',
                avatarUrl: null,
                initial: '?',
                gradientClass: 'ph-0',
            );
        }

        $avatar = app(MediaVisibility::class)->avatarFor($viewer, $author);

        return new AuthorView(
            anonymous: false,
            locked: $avatar->locked,
            isSelf: $viewer !== null && $viewer->is($author),
            showAnonymousChip: false,
            userId: $author->getKey(),
            username: $author->username,
            name: $author->username ?: $author->name,
            avatarUrl: $avatar->url,
            initial: $avatar->initial,
            gradientClass: $avatar->gradientClass,
        );
    }
}
