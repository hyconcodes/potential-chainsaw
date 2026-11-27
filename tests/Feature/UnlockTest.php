<?php

use App\Enums\Gender;
use App\Enums\WalletEntryType;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\Block;
use App\Models\Media;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\UnlockService;
use App\Services\WalletService;
use Livewire\Livewire;

function unlockViewer(int $coins = 100): User
{
    $viewer = User::factory()->subscribed()->onboarded()->create();

    Wallet::factory()->for($viewer)->withBalances($coins)->create();

    return $viewer->fresh(['profile']);
}

it('charges the viewer and splits the unlock fee', function () {
    $viewer = unlockViewer();
    $owner = User::factory()->privateProfile(Gender::Female)->create();

    $unlock = app(UnlockService::class)->unlock($viewer, $owner);

    expect($unlock->viewer_id)->toBe($viewer->id)
        ->and($unlock->owner_id)->toBe($owner->id)
        ->and($unlock->price)->toBe(50)
        ->and($unlock->admin_fee)->toBe(10)
        ->and($unlock->owner_share)->toBe(40);

    expect($viewer->wallet()->first()->purchased_balance)->toBe(50)
        ->and($viewer->wallet()->first()->earned_balance)->toBe(0);

    expect(app(WalletService::class)->walletFor($owner)->earned_balance)->toBe(40)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(10);

    $entries = WalletEntry::query()
        ->where('reference_type', ProfileUnlock::class)
        ->where('reference_id', $unlock->id)
        ->get();

    expect($entries)->toHaveCount(3)
        ->and($entries->firstWhere('type', WalletEntryType::UnlockCharge)->amount)->toBe(-50)
        ->and($entries->firstWhere('type', WalletEntryType::UnlockEarning)->amount)->toBe(40)
        ->and($entries->firstWhere('type', WalletEntryType::PlatformFee)->amount)->toBe(10);
});

it('does not charge twice for an existing unlock', function () {
    $viewer = unlockViewer();
    $owner = User::factory()->privateProfile(Gender::Female)->create();

    $first = app(UnlockService::class)->unlock($viewer, $owner);
    $second = app(UnlockService::class)->unlock($viewer, $owner);

    expect($second->is($first))->toBeTrue()
        ->and(ProfileUnlock::query()->count())->toBe(1)
        ->and($viewer->wallet()->first()->purchased_balance)->toBe(50)
        ->and(WalletEntry::query()->count())->toBe(3);
});

it('requires a coin plan before unlocking', function () {
    $viewer = User::factory()->onboarded()->create();
    Wallet::factory()->for($viewer)->withBalances(100)->create();

    $owner = User::factory()->privateProfile(Gender::Female)->create();

    expect(fn () => app(UnlockService::class)->unlock($viewer, $owner))
        ->toThrow(SubscriptionRequiredException::class);

    expect(ProfileUnlock::query()->count())->toBe(0)
        ->and($viewer->wallet()->first()->purchased_balance)->toBe(100)
        ->and(WalletEntry::query()->count())->toBe(0);
});

it('rolls back the unlock when the viewer cannot afford it', function () {
    $viewer = unlockViewer(10);
    $owner = User::factory()->privateProfile(Gender::Female)->create();

    expect(fn () => app(UnlockService::class)->unlock($viewer, $owner))
        ->toThrow(InsufficientCoinsException::class);

    expect(ProfileUnlock::query()->count())->toBe(0)
        ->and($viewer->wallet()->first()->purchased_balance)->toBe(10)
        ->and(WalletEntry::query()->count())->toBe(0);
});

it('does not unlock a public profile', function () {
    $viewer = unlockViewer();
    $owner = User::factory()->onboarded()->create();

    expect(fn () => app(UnlockService::class)->unlock($viewer, $owner))
        ->toThrow(InvalidArgumentException::class);

    expect(ProfileUnlock::query()->count())->toBe(0);
});

it('does not unlock after either member blocks the other', function () {
    $viewer = unlockViewer();
    $owner = User::factory()->privateProfile(Gender::Female)->create();

    Block::factory()->create([
        'blocker_id' => $owner->id,
        'blocked_id' => $viewer->id,
    ]);

    expect(fn () => app(UnlockService::class)->unlock($viewer, $owner))
        ->toThrow(MessagingBlockedException::class);

    expect(ProfileUnlock::query()->count())->toBe(0);
});

it('reveals the private profile after unlocking from the profile page', function () {
    $viewer = unlockViewer();
    $owner = User::factory()->privateProfile(Gender::Female)->create(['username' => 'amaka']);
    $photo = Media::factory()->for($owner)->create();

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->assertSee('Unlock this profile')
        ->call('requestUnlock')
        ->assertDontSee('Unlock this profile')
        ->call('showTab', 'photos')
        ->assertSee($photo->url());

    expect(ProfileUnlock::query()->count())->toBe(1)
        ->and($viewer->wallet()->first()->purchased_balance)->toBe(50);
});
