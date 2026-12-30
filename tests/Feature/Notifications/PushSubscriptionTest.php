<?php

use App\Models\Crush;
use App\Models\User;
use App\Notifications\CrushReceivedNotification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

function pushSubscriptionMember(): User
{
    return User::factory()->onboarded()->create();
}

function validPushPayload(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123'): array
{
    return [
        'endpoint' => $endpoint,
        'keys' => [
            'p256dh' => 'BPublicKeyFromTheBrowser',
            'auth' => 'AuthTokenFromTheBrowser',
        ],
    ];
}

it('stores a browser push subscription for the signed-in member', function () {
    $user = pushSubscriptionMember();

    $this->actingAs($user)
        ->postJson(route('push.subscribe'), validPushPayload())
        ->assertOk()
        ->assertJson(['ok' => true]);

    $subscription = $user->pushSubscriptions()->sole();

    expect($subscription->endpoint)->toBe('https://fcm.googleapis.com/fcm/send/abc123')
        ->and($subscription->public_key)->toBe('BPublicKeyFromTheBrowser')
        ->and($subscription->auth_token)->toBe('AuthTokenFromTheBrowser');
});

it('updates the same endpoint instead of adding a duplicate', function () {
    $user = pushSubscriptionMember();

    $this->actingAs($user)->postJson(route('push.subscribe'), validPushPayload())->assertOk();
    $this->actingAs($user)->postJson(route('push.subscribe'), validPushPayload())->assertOk();

    expect($user->pushSubscriptions()->count())->toBe(1);
});

it('requires an https endpoint and browser keys', function () {
    $user = pushSubscriptionMember();

    $this->actingAs($user)
        ->postJson(route('push.subscribe'), [
            'endpoint' => 'http://example.com/push',
            'keys' => ['p256dh' => '', 'auth' => ''],
        ])
        ->assertJsonValidationErrors(['endpoint', 'keys.p256dh', 'keys.auth']);

    expect($user->pushSubscriptions()->count())->toBe(0);
});

it('removes a subscription when push is turned off', function () {
    $user = pushSubscriptionMember();

    $this->actingAs($user)->postJson(route('push.subscribe'), validPushPayload())->assertOk();

    $this->actingAs($user)
        ->deleteJson(route('push.unsubscribe'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123'])
        ->assertOk();

    expect($user->pushSubscriptions()->count())->toBe(0);
});

it('refuses push endpoints to guests', function () {
    $this->postJson(route('push.subscribe'), validPushPayload())->assertUnauthorized();
    $this->deleteJson(route('push.unsubscribe'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc123'])
        ->assertUnauthorized();
});

it('adds the web push channel only when vapid keys are configured', function () {
    $user = pushSubscriptionMember();
    $notification = new CrushReceivedNotification(Crush::factory()->for($user, 'recipient')->create());

    config(['webpush.vapid.public_key' => null]);

    expect($notification->via($user))->toBe(['database']);

    config(['webpush.vapid.public_key' => 'a-public-key']);

    expect($notification->via($user))->toBe(['database', WebPushChannel::class]);
});

it('builds discreet push and in-app payloads', function () {
    $user = pushSubscriptionMember();
    $crush = Crush::factory()->for($user, 'recipient')->create(['type_name' => 'Secret Rose']);
    $notification = new CrushReceivedNotification($crush);

    $payload = $notification->toArray($user);
    $message = $notification->toWebPush($user, $notification);

    expect($message)->toBeInstanceOf(WebPushMessage::class)
        ->and($payload)->toHaveKeys(['title', 'body', 'url', 'icon', 'tag'])
        ->and($payload['title'])->toBe('New Crush')
        ->and($payload['body'])->toBe('Someone sent you a Crush.')
        ->and(json_encode($payload))->not->toContain('Secret Rose');
});
