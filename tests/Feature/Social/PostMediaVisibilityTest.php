<?php

use App\Models\Media;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Services\PostService;
use App\Support\MediaVisibility;
use Livewire\Livewire;

function socialMediaMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('keeps attached post media out of the profile photo grid', function () {
    $owner = socialMediaMember();
    $photo = Media::factory()->for($owner)->create();

    $this->actingAs($owner);

    app(PostService::class)->create($owner, 'With a photo', media: [$photo]);

    expect(app(MediaVisibility::class)->approvedMedia($owner)->pluck('id')->all())->toBe([]);
});

it('shows post media to a viewer who can see the author', function () {
    $viewer = socialMediaMember();
    $owner = socialMediaMember();

    $photo = Media::factory()->for($owner)->create();

    $this->actingAs($owner);

    app(PostService::class)->create($owner, 'Public photo post', media: [$photo]);

    $this->actingAs($viewer);

    Livewire::test('pages::feed')
        ->assertSee(route('media.show', $photo))
        ->assertDontSee('Unlock this profile to see their media.');
});

it('hides the media of a locked private author', function () {
    $viewer = socialMediaMember();
    $owner = User::factory()->privateProfile()->create();

    $photo = Media::factory()->for($owner)->create();

    $this->actingAs($owner);

    app(PostService::class)->create($owner, 'Private photo post', media: [$photo]);

    $this->actingAs($viewer);

    Livewire::test('pages::feed')
        ->assertSee('Unlock this profile to see their media.')
        ->assertDontSee(route('media.show', $photo));
});

it('shows the media of a private author after unlocking', function () {
    $viewer = socialMediaMember();
    $owner = User::factory()->privateProfile()->create();

    $photo = Media::factory()->for($owner)->create();

    $this->actingAs($owner);

    app(PostService::class)->create($owner, 'Private photo post', media: [$photo]);

    ProfileUnlock::factory()->create([
        'viewer_id' => $viewer->getKey(),
        'owner_id' => $owner->getKey(),
    ]);

    $this->actingAs($viewer);

    Livewire::test('pages::feed')
        ->assertSee(route('media.show', $photo))
        ->assertDontSee('Unlock this profile to see their media.');
});
