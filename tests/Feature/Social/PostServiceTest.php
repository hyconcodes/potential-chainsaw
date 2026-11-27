<?php

use App\Models\Block;
use App\Models\Comment;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Services\PostService;

function socialPostMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('creates a trimmed text post', function () {
    $author = socialPostMember();
    $this->actingAs($author);

    $post = app(PostService::class)->create($author, '  Hello campus  ');

    expect($post->body)->toBe('Hello campus')
        ->and($post->is_anonymous)->toBeFalse()
        ->and($post->anon_name)->toBeNull()
        ->and($post->user->is($author))->toBeTrue();
});

it('requires text when quoting a post', function () {
    $author = socialPostMember();
    $original = Post::factory()->by(socialPostMember())->create();

    $this->actingAs($author);

    expect(fn () => app(PostService::class)->create($author, '   ', quoted: $original))
        ->toThrow(InvalidArgumentException::class, 'Add a comment to your repost.');
});

it('rejects mixing images and videos in one post', function () {
    $author = socialPostMember();
    $this->actingAs($author);

    $image = Media::factory()->for($author)->create();
    $video = Media::factory()->for($author)->video()->create();

    expect(fn () => app(PostService::class)->create($author, 'Both', media: [$image, $video]))
        ->toThrow(InvalidArgumentException::class, 'Choose either images or one video, not both.');
});

it('rejects quoting a deleted post', function () {
    $author = socialPostMember();
    $original = Post::factory()->by(socialPostMember())->create();
    $original->delete();

    $this->actingAs($author);

    expect(fn () => app(PostService::class)->create($author, 'Too late', quoted: $original))
        ->toThrow(InvalidArgumentException::class, 'That post was deleted.');
});

it('rejects quoting a post from a blocked member', function () {
    $author = socialPostMember();
    $other = socialPostMember();

    Block::query()->create(['blocker_id' => $author->getKey(), 'blocked_id' => $other->getKey()]);

    $original = Post::factory()->by($other)->create();

    $this->actingAs($author);

    expect(fn () => app(PostService::class)->create($author, 'Not available', quoted: $original))
        ->toThrow(InvalidArgumentException::class, 'That post is not available.');
});

it('toggles a like on and off', function () {
    $viewer = socialPostMember();
    $post = Post::factory()->by(socialPostMember())->create();

    $this->actingAs($viewer);

    $service = app(PostService::class);

    expect($service->toggleLike($viewer, $post))->toBeTrue()
        ->and($post->likes()->count())->toBe(1);

    expect($service->toggleLike($viewer, $post))->toBeFalse()
        ->and($post->likes()->count())->toBe(0);
});

it('soft deletes a post and every comment under it', function () {
    $author = socialPostMember();
    $post = Post::factory()->by($author)->create();

    $this->actingAs($author);

    $comment = Comment::factory()->for($post)->create();
    Comment::factory()->for($post)->replyTo($comment)->create();

    app(PostService::class)->delete($author, $post);

    expect(Post::withTrashed()->find($post->getKey())->trashed())->toBeTrue()
        ->and(Comment::withTrashed()->where('post_id', $post->getKey())->whereNotNull('deleted_at')->count())->toBe(2);
});

it('gives every anonymous post a fresh unused name', function () {
    $author = socialPostMember();
    $service = app(PostService::class);

    $this->actingAs($author);

    $first = $service->create($author, 'One', anonymous: true);
    $second = $service->create($author, 'Two', anonymous: true);

    expect($first->anon_name)->toMatch('/^User_[a-z0-9]{6}$/')
        ->and($second->anon_name)->toMatch('/^User_[a-z0-9]{6}$/')
        ->and($first->anon_name)->not->toBe($second->anon_name);
});
