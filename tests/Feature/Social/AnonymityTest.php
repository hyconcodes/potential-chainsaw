<?php

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\FeedService;
use App\Support\AuthorPresenter;
use Livewire\Livewire;

function socialAnonMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('presents an anonymous post without exposing its author', function () {
    $viewer = socialAnonMember();
    $author = socialAnonMember(['username' => 'secret_author']);

    $post = Post::factory()->by($author)->anonymous('User_abc123')->create();

    $view = app(AuthorPresenter::class)->for($post, $viewer);

    expect($view->anonymous)->toBeTrue()
        ->and($view->userId)->toBeNull()
        ->and($view->username)->toBeNull()
        ->and($view->name)->toBe('User_abc123')
        ->and($view->avatarUrl)->toBeNull()
        ->and($view->initial)->toBe('U')
        ->and($view->showAnonymousChip)->toBeFalse();
});

it('shows the anonymous chip to the author on their own item', function () {
    $author = socialAnonMember();
    $post = Post::factory()->by($author)->anonymous('User_abc123')->create();

    $view = app(AuthorPresenter::class)->for($post, $author);

    expect($view->anonymous)->toBeTrue()
        ->and($view->isSelf)->toBeTrue()
        ->and($view->showAnonymousChip)->toBeTrue();
});

it('excludes anonymous posts from another viewers profile post count', function () {
    $owner = socialAnonMember();
    $viewer = socialAnonMember();

    Post::factory()->by($owner)->create();
    Post::factory()->by($owner)->anonymous('User_anon1')->create();

    $service = app(FeedService::class);

    expect($service->profileStats($owner, $viewer)['posts'])->toBe(1)
        ->and($service->profileStats($owner, $owner)['posts'])->toBe(2);
});

it('hides anonymous posts from another viewer on the profile posts tab', function () {
    $owner = socialAnonMember(['username' => 'anon_owner']);
    $viewer = socialAnonMember();

    Post::factory()->by($owner)->anonymous('User_anon1')->create(['body' => 'Anonymous confession']);

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'anon_owner'])
        ->call('showTab', 'posts')
        ->assertDontSee('Anonymous confession')
        ->assertDontSee('User_anon1');
});

it('shows the owner their own anonymous posts with a chip', function () {
    $owner = socialAnonMember(['username' => 'anon_owner']);

    Post::factory()->by($owner)->anonymous('User_anon1')->create(['body' => 'Anonymous confession']);

    $this->actingAs($owner);

    Livewire::test('pages::profiles.show', ['username' => 'anon_owner'])
        ->call('showTab', 'posts')
        ->assertSee('Anonymous confession')
        ->assertSee('User_anon1')
        ->assertSee('Anonymous');
});

it('shows the owner their own anonymous comments and replies under the comments tabs', function () {
    $owner = socialAnonMember(['username' => 'anon_owner']);
    $post = Post::factory()->by(socialAnonMember())->create();

    Comment::factory()->for($post)->create([
        'user_id' => $owner->getKey(),
        'is_anonymous' => true,
        'anon_name' => 'User_comment',
        'body' => 'My anonymous comment',
    ]);

    $reply = Comment::factory()->for($post)->create([
        'user_id' => $owner->getKey(),
        'parent_id' => null,
        'body' => 'Parent comment',
    ]);

    Comment::factory()->for($post)->create([
        'user_id' => $owner->getKey(),
        'parent_id' => $reply->getKey(),
        'reply_to_comment_id' => $reply->getKey(),
        'is_anonymous' => true,
        'anon_name' => 'User_reply',
        'body' => 'My anonymous reply',
    ]);

    $this->actingAs($owner);

    Livewire::test('pages::profiles.show', ['username' => 'anon_owner'])
        ->call('showTab', 'posts')
        ->call('showPostSubTab', 'comments')
        ->assertSee('My anonymous comment')
        ->assertSee('User_comment')
        ->assertDontSee('My anonymous reply')
        ->call('showPostSubTab', 'replies')
        ->assertSee('My anonymous reply')
        ->assertSee('User_reply')
        ->assertDontSee('My anonymous comment');
});

it('never renders a real username in an anonymous feed card', function () {
    $viewer = socialAnonMember(['username' => 'viewer_one']);
    $author = socialAnonMember(['username' => 'hidden_author']);

    Post::factory()->by($author)->anonymous('User_feed01')->create(['body' => 'Feed secret']);

    $this->actingAs($viewer);

    Livewire::test('pages::feed')
        ->assertSee('Feed secret')
        ->assertSee('User_feed01')
        ->assertDontSee('hidden_author');
});
