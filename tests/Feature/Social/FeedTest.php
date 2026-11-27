<?php

use App\Models\Block;
use App\Models\Post;
use App\Models\User;
use App\Services\FeedService;
use App\Services\FollowService;
use Livewire\Livewire;

function feedMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('shows every member post in the for you feed', function () {
    $viewer = feedMember();
    $author = feedMember();

    $post = Post::factory()->by($author)->create(['body' => 'Campus gist today']);

    $feed = app(FeedService::class)->forYou($viewer, 1);

    expect($feed['posts']->pluck('id')->all())->toBe([$post->getKey()]);
});

it('limits the following feed to members you follow', function () {
    $viewer = feedMember();
    $followed = feedMember();
    $stranger = feedMember();

    app(FollowService::class)->toggle($viewer, $followed);

    $followedPost = Post::factory()->by($followed)->create();
    Post::factory()->by($stranger)->create();

    $feed = app(FeedService::class)->following($viewer, 1);

    expect($feed['posts']->pluck('id')->all())->toBe([$followedPost->getKey()]);
});

it('leaves anonymous posts out of the following feed', function () {
    $viewer = feedMember();
    $followed = feedMember();

    app(FollowService::class)->toggle($viewer, $followed);

    $named = Post::factory()->by($followed)->create();
    Post::factory()->by($followed)->anonymous()->create();

    $feed = app(FeedService::class)->following($viewer, 1);

    expect($feed['posts']->pluck('id')->all())->toBe([$named->getKey()]);
});

it('hides blocked members from both feed tabs in both directions', function () {
    $viewer = feedMember();
    $visibleAuthor = feedMember();
    $blockedByViewer = feedMember();
    $blockedViewer = feedMember();

    app(FollowService::class)->toggle($viewer, $visibleAuthor);
    app(FollowService::class)->toggle($viewer, $blockedByViewer);
    app(FollowService::class)->toggle($viewer, $blockedViewer);

    Block::query()->create(['blocker_id' => $viewer->getKey(), 'blocked_id' => $blockedByViewer->getKey()]);
    Block::query()->create(['blocker_id' => $blockedViewer->getKey(), 'blocked_id' => $viewer->getKey()]);

    $visible = Post::factory()->by($visibleAuthor)->create();
    Post::factory()->by($blockedByViewer)->create();
    Post::factory()->by($blockedViewer)->create();

    $forYou = app(FeedService::class)->forYou($viewer, 1);
    $following = app(FeedService::class)->following($viewer, 1);

    expect($forYou['posts']->pluck('id')->all())->toBe([$visible->getKey()])
        ->and($following['posts']->pluck('id')->all())->toBe([$visible->getKey()]);
});

it('appends the next feed batch instead of replacing the first page', function () {
    $viewer = feedMember();
    $author = feedMember();

    foreach (range(1, 12) as $index) {
        Post::factory()->by($author)->create(['body' => 'Batch post '.$index]);
    }

    $first = app(FeedService::class)->forYou($viewer, 1);
    $second = app(FeedService::class)->forYou($viewer, 2);

    expect($first['posts'])->toHaveCount(10)
        ->and($first['has_more'])->toBeTrue()
        ->and($second['posts'])->toHaveCount(12)
        ->and($second['has_more'])->toBeFalse()
        ->and($second['posts']->pluck('id')->all())->toBe(
            Post::query()->latest('id')->pluck('id')->all(),
        );
});

it('renders the feed page without leaking an anonymous author username', function () {
    $viewer = feedMember(['username' => 'viewer_one']);
    $author = feedMember(['username' => 'secret_author']);

    Post::factory()->by($author)->anonymous('User_abc123')->create(['body' => 'Anonymous confession']);

    $this->actingAs($viewer);

    Livewire::test('pages::feed')
        ->assertSee('Anonymous confession')
        ->assertSee('User_abc123')
        ->assertDontSee('secret_author');
});
