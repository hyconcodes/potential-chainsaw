<?php

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\Block;
use App\Models\Media;
use App\Models\Report;
use App\Models\User;
use Livewire\Livewire;

it('shows the About tab and bio on a profile', function () {
    $owner = User::factory()->onboarded()->create([
        'username' => 'amaka',
    ]);

    $owner->profile->update([
        'bio' => 'Law student who loves jollof.',
        'department' => 'Law',
        'level' => '300',
    ]);

    $viewer = User::factory()->onboarded()->create();

    $this->actingAs($viewer)
        ->get(route('profiles.show', 'amaka'))
        ->assertOk()
        ->assertSee('Law student who loves jollof.')
        ->assertSee('Law')
        ->assertSee('300 level')
        ->assertSee('Photos');
});

it('shows photos on the Photos tab', function () {
    $owner = User::factory()->onboarded()->create(['username' => 'amaka']);
    $photo = Media::factory()->for($owner)->create();

    $viewer = User::factory()->onboarded()->create();

    $this->actingAs($viewer)
        ->get(route('profiles.show', 'amaka'))
        ->assertOk();

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('showTab', 'photos')
        ->assertSet('tab', 'photos')
        ->assertSee($photo->url());
});

it('shows an incognito profile to a signed-in viewer', function () {
    $owner = User::factory()->incognitoProfile()->create(['username' => 'amaka']);
    $photo = Media::factory()->for($owner)->create();

    $viewer = User::factory()->onboarded()->create();

    $this->actingAs($viewer)
        ->get(route('profiles.show', 'amaka'))
        ->assertOk()
        ->assertDontSee('Unlock this profile');

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('showTab', 'photos')
        ->assertSee($photo->url());
});

it('lets a member view their own incognito profile', function () {
    $user = User::factory()->incognitoProfile()->create(['username' => 'amaka']);

    $this->actingAs($user)
        ->get(route('profiles.show', 'amaka'))
        ->assertOk()
        ->assertSee('Incognito')
        ->assertSee('Account settings');
});

it('sends a member without a finished profile to onboarding', function () {
    $user = User::factory()->create(['username' => 'amaka']);

    $this->actingAs($user)
        ->get(route('profiles.show', 'amaka'))
        ->assertRedirect(route('onboarding'));
});

it('sends an administrator without a member profile to the admin area', function () {
    $admin = User::factory()->admin()->create(['username' => 'admin']);

    $this->actingAs($admin)
        ->get(route('profiles.show', 'admin'))
        ->assertRedirect(route('admin.dashboard'));
});

it('hides profiles that have not finished onboarding', function () {
    $owner = User::factory()->create(['username' => 'amaka']);
    $viewer = User::factory()->onboarded()->create();

    $this->actingAs($viewer)
        ->get(route('profiles.show', 'amaka'))
        ->assertNotFound();
});

it('stores a report with the chosen reason', function () {
    $owner = User::factory()->onboarded()->create(['username' => 'amaka']);
    $viewer = User::factory()->onboarded()->create();

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('openReport', 'user', $owner->getKey())
        ->set('reportReason', ReportReason::Harassment->value)
        ->set('reportDetails', 'They kept sending rude messages.')
        ->call('submitReport')
        ->assertHasNoErrors();

    $report = Report::query()->firstOrFail();

    expect($report->reporter_id)->toBe($viewer->id)
        ->and($report->reportable_id)->toBe($owner->id)
        ->and($report->reportable_type)->toBe(User::class)
        ->and($report->reason)->toBe(ReportReason::Harassment)
        ->and($report->status)->toBe(ReportStatus::Open)
        ->and($report->details)->toBe('They kept sending rude messages.');
});

it('requires a reason for a report', function () {
    $owner = User::factory()->onboarded()->create(['username' => 'amaka']);
    $viewer = User::factory()->onboarded()->create();

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('openReport', 'user', $owner->getKey())
        ->call('submitReport')
        ->assertHasErrors(['reportReason']);

    expect(Report::query()->count())->toBe(0);
});

it('does not let a member report themselves', function () {
    $user = User::factory()->onboarded()->create(['username' => 'amaka']);

    $this->actingAs($user);

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('openReport', 'user', $user->getKey())
        ->set('reportReason', ReportReason::Spam->value)
        ->call('submitReport')
        ->assertHasErrors(['reportReason']);

    expect(Report::query()->count())->toBe(0);
});

it('blocks a member and removes both profiles from view', function () {
    $owner = User::factory()->onboarded()->create(['username' => 'amaka']);
    $viewer = User::factory()->onboarded()->create();

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('block')
        ->assertRedirect(route('home'));

    expect(Block::query()->where('blocker_id', $viewer->id)->where('blocked_id', $owner->id)->exists())->toBeTrue();

    $this->actingAs($viewer)
        ->get(route('profiles.show', 'amaka'))
        ->assertNotFound();

    $this->actingAs($owner)
        ->get(route('profiles.show', $viewer->username))
        ->assertNotFound();
});
