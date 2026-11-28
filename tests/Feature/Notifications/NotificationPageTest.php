<?php

use App\Models\User;
use App\Notifications\ProfileUnlockedNotification;
use App\Notifications\TransferReceivedNotification;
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
    $user->notify(new ProfileUnlockedNotification);
    $user->notify(new TransferReceivedNotification);

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->assertSee('Profile unlocked')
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
    $user->notify(new ProfileUnlockedNotification);

    $notification = $user->notifications()->sole();

    $this->actingAs($user);

    Livewire::test('pages::notifications')
        ->call('open', $notification->id)
        ->assertRedirect(route('wallet'));

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('marks every notification read at once', function () {
    $user = notificationPageMember();
    $user->notify(new ProfileUnlockedNotification);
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
    $owner->notify(new ProfileUnlockedNotification);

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
