<?php

use App\Models\Post;
use App\Models\User;
use App\Services\FeedService;
use App\Services\FollowService;
use Livewire\Livewire;

function socialProfileMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('follows and unfollows instantly with counts', function () {
    $viewer = socialProfileMember();
    $owner = socialProfileMember();

    $service = app(FollowService::class);

    expect($service->toggle($viewer, $owner))->toBeTrue()
        ->and($viewer->isFollowing($owner))->toBeTrue()
        ->and($service->counts($owner->fresh()))->toMatchArray(['followers' => 1, 'following' => 0])
        ->and($service->counts($viewer->fresh()))->toMatchArray(['followers' => 0, 'following' => 1]);

    expect($service->toggle($viewer, $owner))->toBeFalse()
        ->and($viewer->fresh()->isFollowing($owner))->toBeFalse()
        ->and($service->counts($owner->fresh()))->toMatchArray(['followers' => 0, 'following' => 0]);
});

it('toggles follow from another member profile page', function () {
    $viewer = socialProfileMember();
    $owner = socialProfileMember(['username' => 'follow_target']);

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'follow_target'])
        ->assertSee('Follow')
        ->call('toggleFollow')
        ->assertHasNoErrors()
        ->assertSee('Following');

    expect($owner->followers()->count())->toBe(1);

    Livewire::test('pages::profiles.show', ['username' => 'follow_target'])
        ->call('toggleFollow')
        ->assertSee('Follow');

    expect($owner->followers()->count())->toBe(0);
});

it('shows posts counts and the posts tab on a profile', function () {
    $viewer = socialProfileMember();
    $owner = socialProfileMember(['username' => 'posting_owner']);

    Post::factory()->by($owner)->create(['body' => 'A public post']);

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'posting_owner'])
        ->assertSee('Posts')
        ->assertSee('Followers')
        ->assertSee('Following')
        ->call('showTab', 'posts')
        ->assertSee('A public post');
});

it('shows the owners posts, comments and replies sub tabs only on their own profile', function () {
    $owner = socialProfileMember(['username' => 'self_owner']);

    $this->actingAs($owner);

    Livewire::test('pages::profiles.show', ['username' => 'self_owner'])
        ->call('showTab', 'posts')
        ->assertSee('Comments')
        ->assertSee('Replies')
        ->call('showPostSubTab', 'comments')
        ->assertSee('No comments yet')
        ->call('showPostSubTab', 'replies')
        ->assertSee('No replies yet');
});

it('appends the next profile posts batch instead of replacing earlier posts', function () {
    $viewer = socialProfileMember();
    $owner = socialProfileMember();

    foreach (range(1, 12) as $index) {
        Post::factory()->by($owner)->create(['body' => 'Profile post '.$index]);
    }

    $first = app(FeedService::class)->profilePosts($owner, $viewer, 1);
    $second = app(FeedService::class)->profilePosts($owner, $viewer, 2);

    expect($first['posts'])->toHaveCount(10)
        ->and($first['has_more'])->toBeTrue()
        ->and($second['posts'])->toHaveCount(12)
        ->and($second['has_more'])->toBeFalse();
});

it('does not show the social sub tabs on another members profile', function () {
    $viewer = socialProfileMember();
    $owner = socialProfileMember(['username' => 'other_owner']);

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'other_owner'])
        ->call('showTab', 'posts')
        ->assertDontSee('No comments yet')
        ->assertDontSee('No replies yet');
});
