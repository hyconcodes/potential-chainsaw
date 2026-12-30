<?php

use App\Models\Crush;
use App\Models\CrushType;
use App\Models\User;
use App\Models\Wallet;
use App\Services\ChatService;
use App\Services\CrushService;
use App\Services\SettingsService;

function rateLimitMember(): User
{
    return User::factory()->onboarded()->create();
}

function rateLimitSubscriber(int $coins = 100): User
{
    $member = User::factory()->subscribed()->onboarded()->create();

    Wallet::factory()->for($member)->withBalances($coins)->create();

    return $member->fresh();
}

it('limits Crushes using the admin setting', function () {
    app(SettingsService::class)->set('crush_per_hour', 2);

    $sender = rateLimitSubscriber(100);
    $type = CrushType::factory()->create(['price_coins' => 10, 'recipient_coins' => 8]);
    $service = app(CrushService::class);

    $service->send($sender, rateLimitMember(), $type);
    $service->send($sender, rateLimitMember(), $type);

    expect(fn () => $service->send($sender, rateLimitMember(), $type))
        ->toThrow(InvalidArgumentException::class, 'You are sending Crushes too often.');

    expect(Crush::query()->count())->toBe(2);
});

it('limits paid messages using the admin setting', function () {
    app(SettingsService::class)->set('messages_per_minute', 2);

    $sender = rateLimitSubscriber();
    $recipient = rateLimitMember();
    $service = app(ChatService::class);
    $conversation = $service->open($sender, $recipient);

    $service->sendText($sender, $conversation, 'First message');
    $service->sendText($sender, $conversation, 'Second message');

    expect(fn () => $service->sendText($sender, $conversation, 'Third message'))
        ->toThrow(InvalidArgumentException::class, 'You are sending messages too quickly.');

    expect($conversation->messages()->count())->toBe(2)
        ->and($recipient->notifications()->count())->toBe(2);
});

it('applies the configured limit rather than a fixed number', function () {
    app(SettingsService::class)->set('messages_per_minute', 4);

    $sender = rateLimitSubscriber();
    $recipient = rateLimitMember();
    $service = app(ChatService::class);
    $conversation = $service->open($sender, $recipient);

    foreach (range(1, 4) as $index) {
        $service->sendText($sender, $conversation, 'Message '.$index);
    }

    expect($conversation->messages()->count())->toBe(4);

    expect(fn () => $service->sendText($sender, $conversation, 'Over the limit'))
        ->toThrow(InvalidArgumentException::class);
});
