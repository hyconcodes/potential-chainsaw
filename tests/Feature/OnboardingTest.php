<?php

use App\Enums\Gender;
use App\Enums\MediaType;
use App\Enums\ProfileVisibility;
use App\Models\Avatar;
use App\Models\Media;
use App\Models\Profile;
use App\Models\School;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function incompleteProfile(User $user, Gender $gender = Gender::Female): Profile
{
    return Profile::factory()->for($user)->incomplete()->forGender($gender)->create();
}

it('asks for a visibility choice first', function () {
    $user = User::factory()->create();
    incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->call('next')
        ->assertHasErrors(['visibility'])
        ->assertSet('step', 1);

    expect($user->profile->fresh()->visibility)->toBeNull();
});

it('skips the avatar step for a public profile', function () {
    $user = User::factory()->create();
    $profile = incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('visibility', 'public')
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 3);

    expect($profile->fresh()->visibility)->toBe(ProfileVisibility::Public);
});

it('requires an avatar of the member gender for a private profile', function () {
    $user = User::factory()->create();
    $profile = incompleteProfile($user, Gender::Female);

    $femaleAvatar = Avatar::factory()->forGender(Gender::Female)->create();
    Avatar::factory()->forGender(Gender::Male)->create();

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('visibility', 'private')
        ->call('next')
        ->assertSet('step', 2)
        ->call('next')
        ->assertHasErrors(['avatarId'])
        ->set('avatarId', $femaleAvatar->id)
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 3);

    expect($profile->fresh()->avatar_id)->toBe($femaleAvatar->id);
});

it('rejects an avatar meant for another gender', function () {
    $user = User::factory()->create();
    $profile = incompleteProfile($user, Gender::Female);

    $maleAvatar = Avatar::factory()->forGender(Gender::Male)->create();

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('visibility', 'private')
        ->call('saveVisibility')
        ->set('avatarId', $maleAvatar->id)
        ->call('saveAvatar')
        ->assertHasErrors(['avatarId']);

    expect($profile->fresh()->avatar_id)->toBeNull();
});

it('marks a private profile onboarded after every step is complete', function () {
    $user = User::factory()->create();
    $profile = incompleteProfile($user, Gender::Female);

    $school = School::factory()->create();
    $avatar = Avatar::factory()->forGender(Gender::Female)->create();

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('visibility', 'private')
        ->call('saveVisibility')
        ->set('avatarId', $avatar->id)
        ->call('saveAvatar')
        ->set('bio', 'Law student who loves jollof.')
        ->set('schoolId', $school->id)
        ->set('department', 'Law')
        ->set('level', '300')
        ->call('saveAbout')
        ->set('relationshipGoal', 'Long-term')
        ->set('heightCm', 165)
        ->set('smoking', 'Never')
        ->set('drinking', 'Socially')
        ->set('interests', ['Music', 'Food'])
        ->set('languages', ['English', 'Pidgin'])
        ->call('saveDetails')
        ->set('interestedIn', 'male')
        ->call('savePreference')
        ->set('city', 'Yaba')
        ->set('state', 'Lagos')
        ->call('finish')
        ->assertHasNoErrors()
        ->assertRedirect(route('home'));

    $profile->refresh();

    expect($profile->isOnboarded())->toBeTrue()
        ->and($profile->visibility)->toBe(ProfileVisibility::Private)
        ->and($profile->school_id)->toBe($school->id)
        ->and($profile->department)->toBe('Law')
        ->and($profile->level)->toBe('300')
        ->and($profile->interested_in)->toBe(Gender::Male)
        ->and($profile->city)->toBe('Yaba')
        ->and($profile->state)->toBe('Lagos')
        ->and($profile->details['relationship_goal'])->toBe('Long-term')
        ->and($profile->details['interests'])->toBe(['Music', 'Food']);
});

it('requires a profile picture before a public profile can continue', function () {
    $user = User::factory()->create();
    incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('visibility', 'public')
        ->call('saveVisibility')
        ->call('saveMediaStep')
        ->assertHasErrors(['photoUploads'])
        ->assertSet('step', 3);
});

it('stores uploads on the private disk and sets the first photo as the profile picture', function () {
    Queue::fake();
    Storage::fake('local');

    $user = User::factory()->create();
    incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('visibility', 'public')
        ->call('saveVisibility')
        ->set('photoUploads', [UploadedFile::fake()->image('me.jpg', 600, 800)])
        ->call('uploadMedia')
        ->assertHasNoErrors();

    $media = Media::query()->firstOrFail();

    expect($media->user_id)->toBe($user->id)
        ->and($media->type)->toBe(MediaType::Photo)
        ->and($media->disk)->toBe('local')
        ->and($media->is_profile_picture)->toBeTrue();

    Storage::disk('local')->assertExists($media->path);
});

it('refuses more photos than the settings allow', function () {
    Queue::fake();
    Storage::fake('local');

    app(SettingsService::class)->set('max_photos', 1);

    $user = User::factory()->create();
    incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('visibility', 'public')
        ->call('saveVisibility')
        ->set('photoUploads', [
            UploadedFile::fake()->image('one.jpg'),
            UploadedFile::fake()->image('two.jpg'),
        ])
        ->call('uploadMedia')
        ->assertHasErrors(['photoUploads']);

    expect(Media::query()->count())->toBe(0);
});

it('does not finish while earlier steps are missing', function () {
    $user = User::factory()->create();
    $profile = incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('step', 7)
        ->set('city', 'Yaba')
        ->set('state', 'Lagos')
        ->call('finish')
        ->assertHasErrors(['finish']);

    expect($profile->fresh()->isOnboarded())->toBeFalse();
});

it('redirects an onboarded member away from onboarding', function () {
    $user = User::factory()->onboarded()->create();

    $this->actingAs($user)
        ->get('/onboarding')
        ->assertRedirect(route('home'));
});
