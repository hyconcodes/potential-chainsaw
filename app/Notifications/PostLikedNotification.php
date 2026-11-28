<?php

namespace App\Notifications;

use App\Models\Post;

class PostLikedNotification extends BarneeNotification
{
    public function __construct(
        public readonly Post $post,
        public readonly bool $comment = false,
    ) {}

    protected function title(): string
    {
        return 'New like';
    }

    protected function body(): string
    {
        return $this->comment
            ? 'Someone liked your comment.'
            : 'Someone liked your post.';
    }

    protected function url(): string
    {
        return route('posts.show', $this->post);
    }

    protected function icon(): string
    {
        return 'like';
    }

    protected function tag(): string
    {
        return 'post-'.$this->post->getKey().'-likes';
    }
}
