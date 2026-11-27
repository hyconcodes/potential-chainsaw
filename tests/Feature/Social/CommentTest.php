<?php

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\PostService;

function socialCommentMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('adds a top level comment to a post', function () {
    $author = socialCommentMember();
    $post = Post::factory()->by(socialCommentMember())->create();

    $this->actingAs($author);

    $comment = app(PostService::class)->addComment($author, $post, '  First!  ');

    expect($comment->body)->toBe('First!')
        ->and($comment->parent_id)->toBeNull()
        ->and($comment->reply_to_comment_id)->toBeNull()
        ->and($comment->is_anonymous)->toBeFalse();
});

it('stores a reply under the top level comment', function () {
    $commenter = socialCommentMember();
    $post = Post::factory()->by(socialCommentMember())->create();

    $this->actingAs($commenter);

    $service = app(PostService::class);
    $comment = $service->addComment($commenter, $post, 'Top level');
    $reply = $service->addComment($commenter, $post, 'A reply', target: $comment);

    expect($reply->parent_id)->toBe($comment->getKey())
        ->and($reply->reply_to_comment_id)->toBe($comment->getKey())
        ->and($reply->isReply())->toBeTrue();
});

it('keeps a reply to a reply under the same top level comment', function () {
    $commenter = socialCommentMember();
    $post = Post::factory()->by(socialCommentMember())->create();

    $this->actingAs($commenter);

    $service = app(PostService::class);
    $comment = $service->addComment($commenter, $post, 'Top level');
    $reply = $service->addComment($commenter, $post, 'A reply', target: $comment);
    $subReply = $service->addComment($commenter, $post, 'A sub reply', target: $reply);

    expect($subReply->parent_id)->toBe($comment->getKey())
        ->and($subReply->reply_to_comment_id)->toBe($reply->getKey())
        ->and($subReply->replyTo->is($reply))->toBeTrue();
});

it('refuses a reply that belongs to another post', function () {
    $commenter = socialCommentMember();
    $post = Post::factory()->by(socialCommentMember())->create();
    $otherPost = Post::factory()->by(socialCommentMember())->create();

    $comment = Comment::factory()->for($post)->create();

    $this->actingAs($commenter);

    expect(fn () => app(PostService::class)->addComment($commenter, $otherPost, 'Wrong post', target: $comment))
        ->toThrow(LogicException::class, 'That comment is not part of this post.');
});

it('soft deletes a top level comment and its replies', function () {
    $author = socialCommentMember();
    $post = Post::factory()->by(socialCommentMember())->create();

    $comment = Comment::factory()->for($post)->create(['user_id' => $author->getKey()]);
    $reply = Comment::factory()->for($post)->replyTo($comment)->create();

    $this->actingAs($author);

    app(PostService::class)->deleteComment($author, $comment);

    expect($comment->trashed())->toBeTrue()
        ->and($reply->fresh()->trashed())->toBeTrue()
        ->and(Comment::withTrashed()->find($reply->getKey())->trashed())->toBeTrue();
});

it('gives every anonymous comment a fresh unused name', function () {
    $commenter = socialCommentMember();
    $post = Post::factory()->by(socialCommentMember())->create();

    $this->actingAs($commenter);

    $service = app(PostService::class);

    $first = $service->addComment($commenter, $post, 'One', anonymous: true);
    $second = $service->addComment($commenter, $post, 'Two', anonymous: true);

    expect($first->anon_name)->toMatch('/^User_[a-z0-9]{6}$/')
        ->and($first->anon_name)->not->toBe($second->anon_name);
});
