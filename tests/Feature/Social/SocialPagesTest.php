<?php

use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;

function socialPageMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('creates a post from the compose page and opens it', function () {
    $author = socialPageMember();

    $this->actingAs($author);

    Livewire::test('pages::posts.compose')
        ->set('body', '  My first post  ')
        ->call('post')
        ->assertHasNoErrors()
        ->assertRedirect(route('posts.show', Post::query()->sole()));

    $post = Post::query()->sole();

    expect($post->body)->toBe('My first post')
        ->and($post->is_anonymous)->toBeFalse()
        ->and($post->user_id)->toBe($author->getKey());
});

it('creates an anonymous post from the compose page', function () {
    $author = socialPageMember();

    $this->actingAs($author);

    Livewire::test('pages::posts.compose')
        ->set('body', 'Nobody knows')
        ->set('anonymous', true)
        ->call('post')
        ->assertHasNoErrors();

    $post = Post::query()->sole();

    expect($post->is_anonymous)->toBeTrue()
        ->and($post->anon_name)->toMatch('/^User_[a-z0-9]{6}$/');
});

it('rejects an empty compose form', function () {
    $author = socialPageMember();

    $this->actingAs($author);

    Livewire::test('pages::posts.compose')
        ->call('post')
        ->assertHasErrors(['body']);

    expect(Post::query()->count())->toBe(0);
});

it('requires text when composing a quote repost', function () {
    $author = socialPageMember();
    $original = Post::factory()->by(socialPageMember())->create();

    $this->actingAs($author);

    Livewire::test('pages::posts.compose', ['quote' => $original->getKey()])
        ->call('post')
        ->assertHasErrors(['body']);

    expect(Post::query()->whereNotNull('quoted_post_id')->count())->toBe(0);
});

it('loads the quoted post from the compose query string', function () {
    $author = socialPageMember();
    $original = Post::factory()->by(socialPageMember())->create(['body' => 'Quoted original body']);

    $this->actingAs($author)
        ->get(route('posts.compose', ['quote' => $original->getKey()]))
        ->assertOk()
        ->assertSee('Quoted original body');
});

it('shows the deleted placeholder for a quote repost whose original is gone', function () {
    $viewer = socialPageMember();
    $original = Post::factory()->by(socialPageMember())->create(['body' => 'Original body']);
    $quote = Post::factory()->by($viewer)->quote($original)->create(['body' => 'My repost']);

    $original->delete();

    $this->actingAs($viewer);

    Livewire::test('pages::posts.show', ['post' => $quote])
        ->assertSee('My repost')
        ->assertSee('This post was deleted')
        ->assertDontSee('Original body');
});

it('adds a comment and a reply from the post page', function () {
    $viewer = socialPageMember();
    $post = Post::factory()->by(socialPageMember())->create();

    $this->actingAs($viewer);

    Livewire::test('pages::posts.show', ['post' => $post])
        ->set('commentBody', 'Nice post')
        ->call('addComment')
        ->assertHasNoErrors();

    $comment = $post->comments()->sole();

    expect($comment->body)->toBe('Nice post')
        ->and($comment->parent_id)->toBeNull();

    Livewire::test('pages::posts.show', ['post' => $post])
        ->call('startReply', $comment->getKey())
        ->set('replyBody', 'Replying now')
        ->call('addReply')
        ->assertHasNoErrors();

    $reply = $comment->replies()->sole();

    expect($reply->body)->toBe('Replying now')
        ->and($reply->parent_id)->toBe($comment->getKey())
        ->and($reply->reply_to_comment_id)->toBe($comment->getKey());
});

it('deletes an owned post and returns to the feed', function () {
    $author = socialPageMember();
    $post = Post::factory()->by($author)->create();

    $this->actingAs($author);

    Livewire::test('pages::posts.show', ['post' => $post])
        ->call('deletePost', $post->getKey())
        ->assertRedirect(route('feed.index'));

    expect(Post::withTrashed()->find($post->getKey())->trashed())->toBeTrue();
});

it('refuses to show a post from a blocked member', function () {
    $viewer = socialPageMember();
    $author = socialPageMember();

    $viewer->blocksMade()->create(['blocked_id' => $author->getKey()]);

    $post = Post::factory()->by($author)->create();

    $this->actingAs($viewer)
        ->get(route('posts.show', $post))
        ->assertNotFound();
});
