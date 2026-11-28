<?php

namespace App\Services;

use App\Models\Block;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FeedService
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    public function pageSize(): int
    {
        return max(3, min(50, (int) $this->settings->get('feed_page_size')));
    }

    /**
     * @return array{posts: Collection<int, Post>, has_more: bool}
     */
    public function forYou(User $viewer, int $batch): array
    {
        return $this->postPage(
            $this->postQuery($viewer)->whereNotIn('user_id', $this->blockedIds($viewer)),
            $batch,
        );
    }

    /**
     * Following is identity-based, so anonymous posts are left out of this tab.
     *
     * @return array{posts: Collection<int, Post>, has_more: bool}
     */
    public function following(User $viewer, int $batch): array
    {
        $ids = $viewer->following()->pluck('users.id')->all();
        $ids = array_values(array_diff($ids, $this->blockedIds($viewer)));

        if ($ids === []) {
            return ['posts' => collect(), 'has_more' => false];
        }

        return $this->postPage(
            $this->postQuery($viewer)
                ->whereIn('user_id', $ids)
                ->where('is_anonymous', false),
            $batch,
        );
    }

    /**
     * Posts on a profile. Other viewers never see the owner's anonymous items.
     *
     * @return array{posts: Collection<int, Post>, has_more: bool}
     */
    public function profilePosts(User $owner, User $viewer, int $batch): array
    {
        $query = $this->postQuery($viewer)->where('user_id', $owner->getKey());

        if (! $viewer->is($owner)) {
            $query->where('is_anonymous', false);
        }

        return $this->postPage($query, $batch);
    }

    /**
     * The owner's own comments or replies for Profile > Posts.
     *
     * @return array{items: Collection<int, Comment>, has_more: bool}
     */
    public function authoredComments(User $owner, string $kind, int $batch): array
    {
        $query = Comment::query()
            ->where('user_id', $owner->getKey())
            ->whereHas('post')
            ->with([
                'post.user.profile.avatar',
                'post.user.profile.profilePicture',
                'post.media',
                'replyTo.user',
            ])
            ->latest('id');

        $kind === 'replies'
            ? $query->whereNotNull('parent_id')
            : $query->whereNull('parent_id');

        $page = $this->page($query, $batch, $this->pageSize());

        return [
            'items' => $page['items'],
            'has_more' => $page['has_more'],
        ];
    }

    /**
     * @return array{posts: int, followers: int, following: int}
     */
    public function profileStats(User $owner, User $viewer): array
    {
        $posts = $owner->posts()->when(
            ! $viewer->is($owner),
            fn (Builder $query) => $query->where('is_anonymous', false),
        )->count();

        return [
            'posts' => $posts,
            'followers' => $owner->followers()->count(),
            'following' => $owner->following()->count(),
        ];
    }

    /**
     * @return list<int>
     */
    public function blockedIds(User $viewer): array
    {
        return Block::query()
            ->where('blocker_id', $viewer->getKey())
            ->orWhere('blocked_id', $viewer->getKey())
            ->get(['blocker_id', 'blocked_id'])
            ->map(fn (Block $block): int => (int) $block->blocker_id === (int) $viewer->getKey()
                ? (int) $block->blocked_id
                : (int) $block->blocker_id)
            ->unique()
            ->values()
            ->all();
    }

    private function postQuery(?User $viewer): Builder
    {
        return Post::query()
            ->with([
                'user.profile.avatar',
                'user.profile.profilePicture',
                'media',
                'quotedPost' => fn ($query) => $query->withTrashed()->with([
                    'user.profile.avatar',
                    'user.profile.profilePicture',
                    'media',
                ]),
            ])
            ->whereHas('user', fn (Builder $query) => $query
                ->whereNull('suspended_at')
                ->whereNull('banned_at'))
            ->withCount(['likes', 'comments', 'reposts'])
            ->when($viewer !== null, fn (Builder $query) => $query->withExists([
                'likes as liked_by_viewer' => fn ($likes) => $likes->where('user_id', $viewer->getKey()),
            ]))
            ->latest('id');
    }

    /**
     * @return array{posts: Collection<int, Post>, has_more: bool}
     */
    private function postPage(Builder $query, int $batch): array
    {
        $page = $this->page($query, $batch, $this->pageSize());

        return [
            'posts' => $page['items'],
            'has_more' => $page['has_more'],
        ];
    }

    /**
     * Fetch every page up to the requested batch so infinite scroll appends
     * instead of replacing what the viewer already sees.
     *
     * @return array{items: Collection<int, mixed>, has_more: bool}
     */
    private function page(Builder $query, int $batch, int $size): array
    {
        $limit = $size * max(1, $batch);

        $rows = $query->take($limit + 1)->get();

        return [
            'items' => $rows->take($limit)->values(),
            'has_more' => $rows->count() > $limit,
        ];
    }
}
