<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Notifications\NewCommentNotification;
use App\Notifications\PostLikedNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

class PostService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Create a post, quote-repost or media post. Anonymous posts always get a
     * new random name that has not been used before.
     *
     * @param  array<int, Media>  $media
     */
    public function create(
        User $author,
        string $body,
        bool $anonymous = false,
        ?Post $quoted = null,
        array $media = [],
    ): Post {
        Gate::authorize('create', Post::class);

        $body = trim($body);
        $this->assertBody($body, $quoted !== null);
        $this->assertQuoted($author, $quoted);
        $this->assertMedia($author, $media);

        return DB::transaction(function () use ($author, $body, $anonymous, $quoted, $media): Post {
            $post = Post::query()->create([
                'user_id' => $author->getKey(),
                'body' => $body !== '' ? $body : null,
                'quoted_post_id' => $quoted?->getKey(),
                'is_anonymous' => $anonymous,
                'anon_name' => $anonymous ? $this->freshAnonName() : null,
            ]);

            foreach (array_values($media) as $index => $item) {
                $post->media()->attach($item->getKey(), ['sort_order' => $index]);
            }

            return $post;
        });
    }

    public function delete(User $actor, Post $post): void
    {
        Gate::authorize('delete', $post);

        DB::transaction(function () use ($post): void {
            $post->comments()->delete();
            $post->delete();
        });
    }

    /**
     * @return bool The new liked state.
     */
    public function toggleLike(User $actor, Post|Comment $likeable): bool
    {
        Gate::authorize('like', $likeable);

        $existing = $likeable->likes()
            ->where('user_id', $actor->getKey())
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return false;
        }

        try {
            $likeable->likes()->create(['user_id' => $actor->getKey()]);
        } catch (UniqueConstraintViolationException) {
            // The member already liked it from another request.
        }

        $likeable->loadMissing('user');
        $owner = $likeable->user;

        if ($owner !== null && ! $owner->is($actor)) {
            $post = $likeable instanceof Post ? $likeable : $likeable->post;

            if ($post !== null) {
                $this->notifications->send(
                    $owner,
                    new PostLikedNotification($post, comment: $likeable instanceof Comment),
                );
            }
        }

        return true;
    }

    /**
     * Add a top-level comment, or a reply when a target comment is supplied.
     * A reply to a reply stays under the same top-level comment.
     */
    public function addComment(
        User $author,
        Post $post,
        string $body,
        bool $anonymous = false,
        ?Comment $target = null,
    ): Comment {
        Gate::authorize('comment', $post);

        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Write something first.');
        }

        if (mb_strlen($body) > $this->commentBodyMax()) {
            throw new InvalidArgumentException('That comment is too long.');
        }

        if ($target !== null) {
            Gate::authorize('reply', $target);

            if ((int) $target->post_id !== (int) $post->getKey() || $target->trashed()) {
                throw new LogicException('That comment is not part of this post.');
            }
        }

        $comment = Comment::query()->create([
            'post_id' => $post->getKey(),
            'user_id' => $author->getKey(),
            'parent_id' => $target !== null ? ($target->parent_id ?? $target->getKey()) : null,
            'reply_to_comment_id' => $target?->getKey(),
            'body' => $body,
            'is_anonymous' => $anonymous,
            'anon_name' => $anonymous ? $this->freshAnonName() : null,
        ]);

        $post->loadMissing('user');
        $recipient = $target?->user ?? $post->user;

        if ($recipient !== null && ! $recipient->is($author)) {
            $this->notifications->send($recipient, new NewCommentNotification($post, $target !== null));
        }

        return $comment;
    }

    public function deleteComment(User $actor, Comment $comment): void
    {
        Gate::authorize('delete', $comment);

        DB::transaction(function () use ($comment): void {
            if (! $comment->isReply()) {
                $comment->replies()->delete();
            }

            $comment->delete();
        });
    }

    public function bodyMax(): int
    {
        return max(1, (int) $this->settings->get('post_body_max'));
    }

    public function commentBodyMax(): int
    {
        return max(1, (int) $this->settings->get('comment_body_max'));
    }

    public function maxImages(): int
    {
        return max(0, (int) $this->settings->get('post_max_images'));
    }

    public function maxVideos(): int
    {
        return max(0, (int) $this->settings->get('post_max_videos'));
    }

    private function assertBody(string $body, bool $isQuote): void
    {
        if ($isQuote && $body === '') {
            throw new InvalidArgumentException('Add a comment to your repost.');
        }

        if (mb_strlen($body) > $this->bodyMax()) {
            throw new InvalidArgumentException('That post is too long.');
        }
    }

    private function assertQuoted(User $author, ?Post $quoted): void
    {
        if ($quoted === null) {
            return;
        }

        if ($quoted->trashed()) {
            throw new InvalidArgumentException('That post was deleted.');
        }

        $quoted->loadMissing('user');

        if ($quoted->user !== null && $author->isBlockedWith($quoted->user)) {
            throw new InvalidArgumentException('That post is not available.');
        }
    }

    /**
     * @param  array<int, Media>  $media
     */
    private function assertMedia(User $author, array $media): void
    {
        /** @var Collection<int, Media> $items */
        $items = collect($media);

        $images = $items->filter(fn (Media $item): bool => $item->isPhoto());
        $videos = $items->filter(fn (Media $item): bool => $item->isVideo());

        if ($images->isNotEmpty() && $videos->isNotEmpty()) {
            throw new InvalidArgumentException('Choose either images or one video, not both.');
        }

        if ($images->count() > $this->maxImages()) {
            throw new InvalidArgumentException('Too many images for one post.');
        }

        if ($videos->count() > $this->maxVideos()) {
            throw new InvalidArgumentException('Too many videos for one post.');
        }

        foreach ($items as $item) {
            if ((int) $item->user_id !== (int) $author->getKey()) {
                throw new InvalidArgumentException('That media does not belong to you.');
            }

            if (! $item->isApproved()) {
                throw new InvalidArgumentException('That media is not ready yet.');
            }

            if ($item->posts()->exists()) {
                throw new InvalidArgumentException('That media is already attached to a post.');
            }
        }
    }

    private function freshAnonName(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $name = 'User_'.strtolower(Str::random(6));

            $usedByPost = Post::withTrashed()->where('anon_name', $name)->exists();
            $usedByComment = Comment::withTrashed()->where('anon_name', $name)->exists();

            if (! $usedByPost && ! $usedByComment) {
                return $name;
            }
        }

        return 'User_'.strtolower(Str::random(10));
    }
}
