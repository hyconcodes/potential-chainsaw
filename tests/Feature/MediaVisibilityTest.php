<?php

use App\Models\Block;
use App\Models\Media;
use App\Models\Profile;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Support\MediaVisibility;
use Illuminate\Support\Facades\Storage;

it('lets anyone see a public onboarded profile', function () {
    $owner = User::factory()->onboarded()->create();
    $photo = Media::factory()->for($owner)->profilePicture()->create();

    $view = app(MediaVisibility::class)->forViewer(null, $owner->fresh());

    expect($view->canView)->toBeTrue()
        ->and($view->locked)->toBeFalse()
        ->and($view->avatar->url)->toBe($photo->url())
        ->and($view->media->pluck('id')->all())->toBe([$photo->id]);
});

it('shows only the avatar to a locked viewer of a private profile', function () {
    $owner = User::factory()->privateProfile()->create();
    $viewer = User::factory()->onboarded()->create();

    $photo = Media::factory()->for($owner)->profilePicture()->create();

    $view = app(MediaVisibility::class)->forViewer($viewer, $owner->fresh());

    expect($view->canView)->toBeFalse()
        ->and($view->locked)->toBeTrue()
        ->and($view->media)->toBeEmpty()
        ->and($view->avatar->locked)->toBeTrue()
        ->and($view->avatar->url)->toBe($owner->fresh()->profile->avatar->url())
        ->and($view->avatar->url)->not->toBe($photo->url());
});

it('opens a private profile for a viewer who unlocked it', function () {
    $owner = User::factory()->privateProfile()->create();
    $viewer = User::factory()->onboarded()->create();

    $photo = Media::factory()->for($owner)->profilePicture()->create();

    ProfileUnlock::factory()->create([
        'viewer_id' => $viewer->id,
        'owner_id' => $owner->id,
    ]);

    $view = app(MediaVisibility::class)->forViewer($viewer, $owner->fresh());

    expect($view->canView)->toBeTrue()
        ->and($view->locked)->toBeFalse()
        ->and($view->media->pluck('id')->all())->toBe([$photo->id]);
});

it('always lets a member see their own private profile', function () {
    $owner = User::factory()->privateProfile()->create();
    $photo = Media::factory()->for($owner)->profilePicture()->create();

    $view = app(MediaVisibility::class)->forViewer($owner->fresh(), $owner->fresh());

    expect($view->canView)->toBeTrue()
        ->and($view->media->pluck('id')->all())->toBe([$photo->id]);
});

it('hides an onboarded public profile once either side blocks', function () {
    $viewer = User::factory()->onboarded()->create();
    $owner = User::factory()->onboarded()->create();

    Block::factory()->create([
        'blocker_id' => $owner->id,
        'blocked_id' => $viewer->id,
    ]);

    expect(app(MediaVisibility::class)->canView($viewer, $owner->fresh()))->toBeFalse()
        ->and(app(MediaVisibility::class)->canView($owner->fresh(), $viewer->fresh()))->toBeFalse();
});

it('does not show media that is still awaiting review', function () {
    $owner = User::factory()->onboarded()->create();
    $approved = Media::factory()->for($owner)->create();
    $pending = Media::factory()->for($owner)->pending()->create();

    $view = app(MediaVisibility::class)->forViewer(null, $owner->fresh());

    expect($view->media->pluck('id')->all())->toBe([$approved->id])
        ->and($view->media->pluck('id')->all())->not->toContain($pending->id);
});

it('hides a profile that has not finished onboarding', function () {
    $owner = User::factory()->create();
    Profile::factory()->for($owner)->incomplete()->create();

    expect(app(MediaVisibility::class)->canView(null, $owner->fresh()))->toBeFalse();
});

it('serves an approved photo to a public profile viewer', function () {
    Storage::fake('local');

    $owner = User::factory()->onboarded()->create();
    $viewer = User::factory()->onboarded()->create();
    $media = Media::factory()->for($owner)->create();

    Storage::disk('local')->put($media->path, 'image-bytes');

    $this->actingAs($viewer)
        ->get(route('media.show', $media))
        ->assertOk();
});

it('refuses a locked viewer the private original', function () {
    Storage::fake('local');

    $owner = User::factory()->privateProfile()->create();
    $viewer = User::factory()->onboarded()->create();
    $media = Media::factory()->for($owner)->create();

    Storage::disk('local')->put($media->path, 'image-bytes');

    $this->actingAs($viewer)
        ->get(route('media.show', $media))
        ->assertForbidden();
});

it('serves the original to a viewer who unlocked the profile', function () {
    Storage::fake('local');

    $owner = User::factory()->privateProfile()->create();
    $viewer = User::factory()->onboarded()->create();
    $media = Media::factory()->for($owner)->create();

    Storage::disk('local')->put($media->path, 'image-bytes');

    ProfileUnlock::factory()->create([
        'viewer_id' => $viewer->id,
        'owner_id' => $owner->id,
    ]);

    $this->actingAs($viewer)
        ->get(route('media.show', $media))
        ->assertOk();
});

it('lets the owner fetch their own pending media', function () {
    Storage::fake('local');

    $owner = User::factory()->onboarded()->create();
    $media = Media::factory()->for($owner)->pending()->create();

    Storage::disk('local')->put($media->path, 'image-bytes');

    $this->actingAs($owner)
        ->get(route('media.show', $media))
        ->assertOk();
});

it('refuses media to a blocked viewer', function () {
    Storage::fake('local');

    $owner = User::factory()->onboarded()->create();
    $viewer = User::factory()->onboarded()->create();
    $media = Media::factory()->for($owner)->create();

    Storage::disk('local')->put($media->path, 'image-bytes');

    Block::factory()->create([
        'blocker_id' => $viewer->id,
        'blocked_id' => $owner->id,
    ]);

    $this->actingAs($viewer)
        ->get(route('media.show', $media))
        ->assertForbidden();
});

it('requires authentication to fetch member media', function () {
    Storage::fake('local');

    $owner = User::factory()->onboarded()->create();
    $media = Media::factory()->for($owner)->create();

    $this->get(route('media.show', $media))
        ->assertRedirect(route('login'));
});

it('does not render private original URLs on a locked profile page', function () {
    $owner = User::factory()->privateProfile()->create();
    $viewer = User::factory()->onboarded()->create();
    $photo = Media::factory()->for($owner)->create();

    $this->actingAs($viewer)
        ->get(route('profiles.show', $owner->username))
        ->assertOk()
        ->assertSee('Unlock this profile')
        ->assertDontSee($photo->url())
        ->assertDontSee($owner->fresh()->profile->bio);
});

it('keeps pending media off the profile page even for the owner', function () {
    $owner = User::factory()->onboarded()->create();
    $pending = Media::factory()->for($owner)->pending()->create();

    $this->actingAs($owner)
        ->get(route('profiles.show', $owner->username))
        ->assertOk()
        ->assertDontSee($pending->url());
});
