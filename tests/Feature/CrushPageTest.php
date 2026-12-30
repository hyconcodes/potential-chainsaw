<?php

use App\Enums\CrushStatus;
use App\Models\Conversation;
use App\Models\Crush;
use App\Models\CrushType;
use App\Models\User;
use App\Models\Wallet;
use App\Services\CrushService;
use App\Services\WalletService;
use Livewire\Livewire;

function crushPageSender(int $coins = 100): User
{
    $member = User::factory()->subscribed()->onboarded()->create();

    Wallet::factory()->for($member)->withBalances($coins)->create();

    return $member->fresh(['profile']);
}

function crushPageType(): CrushType
{
    return CrushType::factory()->create([
        'name' => 'Rose',
        'emoji' => '🌹',
        'price_coins' => 30,
        'recipient_coins' => 24,
        'decline_placeholder' => 'You are not my type',
        'decline_suggestions' => ['Not my type', 'Seeing someone'],
    ]);
}

it('shows a pending Crush in the received tab', function () {
    $sender = User::factory()->onboarded()->create(['username' => 'chidi']);
    $recipient = User::factory()->onboarded()->create();

    Crush::factory()->forPair($sender, $recipient)->create([
        'type_name' => 'Rose',
        'type_emoji' => '🌹',
        'price_coins' => 30,
        'recipient_coins' => 24,
    ]);

    $this->actingAs($recipient);

    Livewire::test('pages::crushes')
        ->assertSee('chidi')
        ->assertSee('Rose')
        ->assertSee('Pending')
        ->assertSee('24 coins if you accept')
        ->assertSee('Accept')
        ->assertSee('Decline');
});

it('accepts a Crush and opens the chat', function () {
    $sender = crushPageSender();
    $recipient = User::factory()->onboarded()->create();
    $crush = app(CrushService::class)->send($sender, $recipient, crushPageType());

    $this->actingAs($recipient);

    Livewire::test('pages::crushes')
        ->call('accept', $crush->getKey())
        ->assertRedirect(route('chats.show', Conversation::query()->sole()));

    expect($crush->fresh()->status)->toBe(CrushStatus::Accepted)
        ->and(app(WalletService::class)->walletFor($recipient)->earned_balance)->toBe(24)
        ->and(Conversation::query()->sole()->messages()->sole()->body)->toContain('Rose');
});

it('declines with a dynamic suggestion and shows the reason to the sender', function () {
    $sender = crushPageSender();
    $recipient = User::factory()->onboarded()->create();
    $crush = app(CrushService::class)->send($sender, $recipient, crushPageType());

    $this->actingAs($recipient);

    Livewire::test('pages::crushes')
        ->call('openDecline', $crush->getKey())
        ->assertDispatched('open-sheet', name: 'decline-crush')
        ->assertSee('Seeing someone')
        ->call('setDeclineReason', 'Seeing someone')
        ->call('decline')
        ->assertHasNoErrors();

    expect($crush->fresh()->status)->toBe(CrushStatus::Declined)
        ->and($crush->fresh()->decline_reason)->toBe('Seeing someone')
        ->and(Conversation::query()->count())->toBe(0);

    Livewire::test('pages::crushes')
        ->assertSee('Declined')
        ->assertSee('No coins received');

    $this->actingAs($sender);

    Livewire::test('pages::crushes')
        ->call('showTab', 'sent')
        ->assertSee('Declined')
        ->assertSee('Seeing someone');
});

it('opens the Crush sheet from a profile and sends one', function () {
    $sender = crushPageSender();
    $recipient = User::factory()->onboarded()->create(['username' => 'amaka']);
    $type = crushPageType();

    $this->actingAs($sender);

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('openCrush', $recipient->getKey())
        ->assertSet('crushRecipientId', $recipient->getKey())
        ->assertDispatched('open-sheet', name: 'crush')
        ->assertSee('not refunded')
        ->set('crushTypeId', $type->getKey())
        ->call('sendCrush')
        ->assertDispatched('close-sheet')
        ->assertDispatched('toast', message: 'Crush sent.');

    expect(Crush::query()->count())->toBe(1)
        ->and(app(WalletService::class)->walletFor($sender)->total())->toBe(70)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(30);
});

it('refuses a Crush to yourself from the profile actions', function () {
    $member = User::factory()->onboarded()->create(['username' => 'amaka']);

    $this->actingAs($member);

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('openCrush', $member->getKey())
        ->assertSet('crushRecipientId', null)
        ->assertNotDispatched('open-sheet');
});
