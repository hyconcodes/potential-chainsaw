<?php

use App\Enums\Gender;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\Profile;
use App\Models\School;
use App\Models\User;
use App\Services\DiscoveryService;
use App\Services\SettingsService;
use App\Services\WalletService;
use Livewire\Livewire;

function discoveryViewer(): User
{
    $viewer = User::factory()->onboarded()->create();

    $viewer->profile->update([
        'gender' => Gender::Male,
        'interested_in' => Gender::Female,
        'lat' => 6.5244,
        'lng' => 3.3792,
    ]);

    return $viewer->fresh(['profile']);
}

function discoveryWoman(array $profile = [], array $attributes = []): User
{
    $woman = User::factory()->onboarded()->create($attributes);

    $woman->profile->update(array_merge([
        'gender' => Gender::Female,
        'interested_in' => Gender::Male,
        'lat' => 6.5244,
        'lng' => 3.3792,
    ], $profile));

    return $woman->fresh(['profile']);
}

it('shows only onboarded members matching the viewer interest', function () {
    $viewer = discoveryViewer();

    $woman = discoveryWoman([], ['username' => 'amaka']);
    $man = discoveryWoman(['gender' => Gender::Male], ['username' => 'chidi']);

    $incomplete = User::factory()->create(['username' => 'incomplete']);
    Profile::factory()->for($incomplete)->incomplete()->create();

    $admin = User::factory()->admin()->onboarded()->create(['username' => 'staff']);

    $page = app(DiscoveryService::class)->page($viewer, [], 1, 18);

    expect($page['profiles']->pluck('username')->all())
        ->toContain('amaka')
        ->not->toContain('chidi')
        ->not->toContain('incomplete')
        ->not->toContain('staff')
        ->not->toContain($viewer->username);

    expect($woman->exists)->toBeTrue()
        ->and($man->exists)->toBeTrue()
        ->and($admin->exists)->toBeTrue();
});

it('orders members nearest first and breaks distance ties by last active', function () {
    $viewer = discoveryViewer();

    $near = discoveryWoman(['lat' => 6.5344], ['username' => 'near']);
    $near->forceFill(['last_active_at' => now()->subHours(5)])->save();

    $tieOld = discoveryWoman(['lat' => 6.5444], ['username' => 'tie-old']);
    $tieOld->forceFill(['last_active_at' => now()->subHours(2)])->save();

    $tieNew = discoveryWoman(['lat' => 6.5444], ['username' => 'tie-new']);
    $tieNew->forceFill(['last_active_at' => now()->subMinute()])->save();

    $far = discoveryWoman(['lat' => 6.6244], ['username' => 'far']);
    $far->forceFill(['last_active_at' => now()])->save();

    $page = app(DiscoveryService::class)->page($viewer, [], 1, 18);

    expect($page['profiles']->pluck('username')->all())
        ->toBe(['near', 'tie-new', 'tie-old', 'far']);
});

it('filters by school', function () {
    $viewer = discoveryViewer();

    $first = discoveryWoman(['school_id' => School::factory()->create()->id], ['username' => 'first-school']);
    $second = discoveryWoman(['school_id' => School::factory()->create()->id], ['username' => 'second-school']);

    $page = app(DiscoveryService::class)->page($viewer, ['school_id' => $first->profile->school_id], 1, 18);

    expect($page['profiles']->pluck('username')->all())
        ->toBe(['first-school'])
        ->not->toContain('second-school');
});

it('filters by age range', function () {
    $viewer = discoveryViewer();

    $younger = discoveryWoman(['date_of_birth' => now()->subYears(20)->toDateString()], ['username' => 'younger']);
    $older = discoveryWoman(['date_of_birth' => now()->subYears(30)->toDateString()], ['username' => 'older']);

    $page = app(DiscoveryService::class)->page($viewer, ['age_min' => 25], 1, 18);

    expect($page['profiles']->pluck('username')->all())
        ->toBe(['older'])
        ->not->toContain('younger');
});

it('filters by distance and labels the result', function () {
    $viewer = discoveryViewer();

    $close = discoveryWoman(['lat' => 6.5245], ['username' => 'close']);
    $far = discoveryWoman(['lat' => 6.6244], ['username' => 'far-away']);

    $page = app(DiscoveryService::class)->page($viewer, ['distance_km' => 10], 1, 18);

    expect($page['profiles']->pluck('username')->all())
        ->toBe(['close'])
        ->not->toContain('far-away');

    $row = $page['profiles']->first();

    expect($row->distance_label)->toBe('<1 km')
        ->and($close->exists)->toBeTrue()
        ->and($far->exists)->toBeTrue();
});

it('excludes members blocked in either direction', function () {
    $viewer = discoveryViewer();

    $blockedByViewer = discoveryWoman([], ['username' => 'blocked-by-viewer']);
    $blockedViewer = discoveryWoman([], ['username' => 'blocked-viewer']);
    $visible = discoveryWoman([], ['username' => 'visible']);

    Block::factory()->create([
        'blocker_id' => $viewer->id,
        'blocked_id' => $blockedByViewer->id,
    ]);

    Block::factory()->create([
        'blocker_id' => $blockedViewer->id,
        'blocked_id' => $viewer->id,
    ]);

    $page = app(DiscoveryService::class)->page($viewer, [], 1, 18);

    expect($page['profiles']->pluck('username')->all())
        ->toBe(['visible'])
        ->not->toContain('blocked-by-viewer')
        ->not->toContain('blocked-viewer');
});

it('loads the configured page size and reports more members', function () {
    app(SettingsService::class)->set('grid_page_size', 3);

    $viewer = discoveryViewer();

    foreach (range(1, 4) as $index) {
        discoveryWoman([], ['username' => 'member-'.$index]);
    }

    $first = app(DiscoveryService::class)->page($viewer, [], 1, 3);
    $second = app(DiscoveryService::class)->page($viewer, [], 2, 3);

    expect($first['profiles'])->toHaveCount(3)
        ->and($first['has_more'])->toBeTrue()
        ->and($second['profiles'])->toHaveCount(4)
        ->and($second['has_more'])->toBeFalse();
});

it('renders distance labels without sending coordinates to the browser', function () {
    $viewer = discoveryViewer();
    discoveryWoman(['lat' => 6.5245], ['username' => 'close-by']);

    $this->actingAs($viewer)
        ->get(route('home'))
        ->assertOk()
        ->assertSee('close-by')
        ->assertSee('<1 km')
        ->assertDontSee('6.5245')
        ->assertDontSee('3.3792');
});

it('says hi from a card through a free conversation', function () {
    $viewer = User::factory()->onboarded()->create();
    $viewer->profile->update([
        'interested_in' => Gender::Female,
        'lat' => 6.5244,
        'lng' => 3.3792,
    ]);

    $woman = discoveryWoman([], ['username' => 'amaka']);

    $this->actingAs($viewer);

    Livewire::test('pages::home')
        ->call('sayHi', $woman->id)
        ->assertRedirect(route('chats.show', Conversation::query()->firstOrFail()));

    $conversation = Conversation::query()->firstOrFail();

    expect($conversation->messages()->count())->toBe(1)
        ->and($conversation->messages()->first()->isHi())->toBeTrue()
        ->and(app(WalletService::class)->walletFor($viewer)->total())->toBe(0);
});

it('opens the unlock sheet when a private card says hi', function () {
    $viewer = User::factory()->onboarded()->create();
    $viewer->profile->update([
        'interested_in' => Gender::Female,
        'lat' => 6.5244,
        'lng' => 3.3792,
    ]);

    $private = User::factory()->privateProfile(Gender::Female)->create(['username' => 'private-amaka']);
    $private->profile->update([
        'interested_in' => Gender::Male,
        'lat' => 6.5244,
        'lng' => 3.3792,
    ]);

    $this->actingAs($viewer);

    Livewire::test('pages::home')
        ->call('sayHi', $private->id)
        ->assertSet('unlockUserId', $private->id)
        ->assertDispatched('open-sheet', name: 'unlock');

    expect(Conversation::query()->count())->toBe(0);
});

it('applies the school filter from the discovery sheet', function () {
    $viewer = discoveryViewer();

    $firstSchool = School::factory()->create();
    $secondSchool = School::factory()->create();

    discoveryWoman(['school_id' => $firstSchool->id], ['username' => 'first-school']);
    discoveryWoman(['school_id' => $secondSchool->id], ['username' => 'second-school']);

    $this->actingAs($viewer);

    Livewire::test('pages::home')
        ->set('schoolId', (string) $firstSchool->id)
        ->call('applyFilters')
        ->assertSee('first-school')
        ->assertDontSee('second-school');
});

it('loads another batch when the grid sentinel is intersected', function () {
    app(SettingsService::class)->set('grid_page_size', 3);

    $viewer = discoveryViewer();

    foreach (range(1, 4) as $index) {
        discoveryWoman(['lat' => 6.5244 + ($index * 0.01)], ['username' => 'member-'.$index]);
    }

    $this->actingAs($viewer);

    Livewire::test('pages::home')
        ->assertDontSee('member-4')
        ->call('loadMore')
        ->assertSee('member-4');
});
