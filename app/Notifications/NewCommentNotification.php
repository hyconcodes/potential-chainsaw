<?php

namespace App\Notifications;

use App\Models\Post;

class NewCommentNotification extends BarneeNotification
{
    public function __construct(
        public readonly Post $post,
        public readonly bool $reply = false,
    ) {}

    protected function title(): string
    {
        return $this->reply ? 'New reply' : 'New comment';
    }

    protected function body(): string
    {
        return $this->reply
            ? 'Someone replied to your comment.'
            : 'Someone commented on your post.';
    }

    protected function url(): string
    {
        return route('posts.show', $this->post);
    }

    protected function icon(): string
    {
        return 'comment';
    }

    protected function tag(): string
    {
        return 'post-'.$this->post->getKey().'-comments';
    }
}
