<?php

use App\Models\Media;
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
        ->assertDontSee('Media unavailable');
});

it('shows the media of an incognito author to a signed-in viewer', function () {
    $viewer = socialMediaMember();
    $owner = User::factory()->incognitoProfile()->create();

    $photo = Media::factory()->for($owner)->create();

    $this->actingAs($owner);

    app(PostService::class)->create($owner, 'Incognito photo post', media: [$photo]);

    $this->actingAs($viewer);

    Livewire::test('pages::feed')
        ->assertSee(route('media.show', $photo))
        ->assertDontSee('Media unavailable');
});
