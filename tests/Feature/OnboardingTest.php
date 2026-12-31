<?php

use App\Enums\Gender;
use App\Enums\MediaType;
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

it('asks for a profile photo first', function () {
    $user = User::factory()->create();
    incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->call('next')
        ->assertHasErrors(['photoUploads'])
        ->assertSet('step', 1);
});

it('requires a profile picture before continuing', function () {
    $user = User::factory()->create();
    incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->call('saveMediaStep')
        ->assertHasErrors(['photoUploads'])
        ->assertSet('step', 1);
});

it('shows a loading state for the selection and a different one for storage', function () {
    $user = User::factory()->create();
    incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->assertSee('Getting your files ready')
        ->assertSee('Saving to secure storage')
        ->assertSeeHtml('livewire-upload-progress')
        ->assertSeeHtml('wire:target="uploadMedia"')
        ->assertSeeHtml('bg-brand-soft')
        ->assertSeeHtml('bg-coin-soft');
});

it('stores uploads on the private disk and sets the first photo as the profile picture', function () {
    Queue::fake();
    Storage::fake('local');

    $user = User::factory()->create();
    incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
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
        ->set('photoUploads', [
            UploadedFile::fake()->image('one.jpg'),
            UploadedFile::fake()->image('two.jpg'),
        ])
        ->call('uploadMedia')
        ->assertHasErrors(['photoUploads']);

    expect(Media::query()->count())->toBe(0);
});

it('marks a profile onboarded after every step is complete', function () {
    Queue::fake();
    Storage::fake('local');

    $user = User::factory()->create();
    $profile = incompleteProfile($user, Gender::Female);

    $school = School::factory()->create();

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('photoUploads', [UploadedFile::fake()->image('me.jpg', 600, 800)])
        ->call('uploadMedia')
        ->call('next')
        ->assertSet('step', 2)
        ->set('bio', 'Law student who loves jollof.')
        ->set('schoolId', $school->id)
        ->set('department', 'Law')
        ->set('level', '300')
        ->call('next')
        ->assertSet('step', 3)
        ->set('relationshipGoal', 'Long-term')
        ->set('heightCm', 165)
        ->set('smoking', 'Never')
        ->set('drinking', 'Socially')
        ->set('interests', ['Music', 'Food'])
        ->set('languages', ['English', 'Pidgin'])
        ->call('next')
        ->assertSet('step', 4)
        ->set('interestedIn', 'male')
        ->call('next')
        ->assertSet('step', 5)
        ->set('city', 'Yaba')
        ->set('state', 'Lagos')
        ->call('finish')
        ->assertHasNoErrors()
        ->assertRedirect(route('home'));

    $profile->refresh();

    expect($profile->isOnboarded())->toBeTrue()
        ->and($profile->school_id)->toBe($school->id)
        ->and($profile->department)->toBe('Law')
        ->and($profile->level)->toBe('300')
        ->and($profile->interested_in)->toBe(Gender::Male)
        ->and($profile->city)->toBe('Yaba')
        ->and($profile->state)->toBe('Lagos')
        ->and($profile->details['relationship_goal'])->toBe('Long-term')
        ->and($profile->details['interests'])->toBe(['Music', 'Food']);
});

it('does not finish while earlier steps are missing', function () {
    $user = User::factory()->create();
    $profile = incompleteProfile($user);

    $this->actingAs($user);

    Livewire::test('pages::onboarding')
        ->set('step', 5)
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
