<?php

use App\Enums\WithdrawalStatus;
use App\Models\Crush;
use App\Models\User;
use App\Notifications\CrushReceivedNotification;
use App\Notifications\SchoolVerificationNotification;
use App\Notifications\TransferReceivedNotification;
use App\Notifications\WithdrawalStatusNotification;
use App\Services\SettingsService;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    config(['webpush.vapid.public_key' => null]);
});

function notificationPageMember(): User
{
    return User::factory()->onboarded()->create();
}

it('lists notifications with an unread count', function () {
    $user = notificationPageMember();
    $crush = Crush::factory()->for($user, 'recipient')->create();

    $user->notify(new CrushReceivedNotification($crush));
    $user->notify(new TransferReceivedNotification);

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->assertSee('New Crush')
        ->assertSee('Coins received')
        ->assertSee('2 unread')
        ->assertSee('Mark all read');
});

it('shows an empty state when there is nothing to read', function () {
    $user = notificationPageMember();

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->assertSee('Nothing yet')
        ->assertDontSee('Mark all read');
});

it('marks a notification read and opens its in-app link', function () {
    $user = notificationPageMember();
    $user->notify(new TransferReceivedNotification);

    $notification = $user->notifications()->sole();

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->call('open', $notification->id)
        ->assertRedirect(route('wallet'));

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('marks every notification read at once', function () {
    $user = notificationPageMember();
    $crush = Crush::factory()->for($user, 'recipient')->create();

    $user->notify(new CrushReceivedNotification($crush));
    $user->notify(new TransferReceivedNotification);

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->assertSee('2 unread')
        ->call('markAllRead')
        ->assertDontSee('2 unread')
        ->assertDontSee('Mark all read');

    expect($user->unreadNotifications()->count())->toBe(0);
});

it('refuses to open a notification that belongs to another member', function () {
    $owner = notificationPageMember();
    $owner->notify(new TransferReceivedNotification);

    $notification = $owner->notifications()->sole();

    $this->actingAs(notificationPageMember());

    Livewire::test('pages::notifications')
        ->call('open', $notification->id)
        ->assertNoRedirect();

    expect($notification->fresh()->read_at)->toBeNull();
});

it('ignores a notification link that points off the app', function () {
    $user = notificationPageMember();

    $notification = $user->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => TransferReceivedNotification::class,
        'data' => [
            'title' => 'Coins received',
            'body' => 'You received coins in your wallet.',
            'url' => 'https://example.com/phish',
            'icon' => 'coin',
            'tag' => 'transfer-received',
        ],
        'read_at' => null,
    ]);

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->call('open', $notification->id)
        ->assertRedirect(route('notifications.index'));

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('hides withdrawal notifications while withdrawals are off', function () {
    $user = notificationPageMember();
    $user->notify(new WithdrawalStatusNotification(WithdrawalStatus::Paid));

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->assertDontSee('Withdrawal update')
        ->assertSee('Nothing yet');

    app(SettingsService::class)->set('withdraw_enabled', true);

    Livewire::test('pages::notifications')
        ->assertSee('Withdrawal update');
});

it('hides campus verification notifications while the feature is off', function () {
    $user = notificationPageMember();
    $user->notify(new SchoolVerificationNotification(verified: true));

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->assertDontSee('Campus verification')
        ->assertSee('Nothing yet');

    app(SettingsService::class)->set('campus_verification_enabled', true);

    Livewire::test('pages::notifications')
        ->assertSee('Campus verification');
});
