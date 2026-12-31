<?php

use App\Enums\CrushStatus;
use App\Enums\MessageType;
use App\Enums\WalletEntryType;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\Crush;
use App\Models\CrushType;
use App\Models\Message;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\ChatService;
use App\Services\CrushService;
use App\Services\WalletService;
use Livewire\Livewire;

function crushSubscriber(int $coins = 100): User
{
    $member = User::factory()->subscribed()->onboarded()->create();

    Wallet::factory()->for($member)->withBalances($coins)->create();

    return $member->fresh(['profile']);
}

function crushRecipient(): User
{
    return User::factory()->onboarded()->create();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function activeCrushType(int $price = 30, int $recipient = 24, array $attributes = []): CrushType
{
    return CrushType::factory()->create([
        'price_coins' => $price,
        'recipient_coins' => $recipient,
        ...$attributes,
    ]);
}

it('charges the sender and credits the platform when a Crush is sent', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    $type = activeCrushType();

    $crush = app(CrushService::class)->send($sender, $recipient, $type);

    expect($crush->status)->toBe(CrushStatus::Pending)
        ->and($crush->pending_key)->not->toBeNull()
        ->and($crush->type_name)->toBe($type->name)
        ->and(app(WalletService::class)->walletFor($sender)->total())->toBe(70)
        ->and(app(WalletService::class)->walletFor($recipient)->total())->toBe(0)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(30)
        ->and(Conversation::query()->count())->toBe(1);

    $entries = WalletEntry::query()
        ->where('reference_type', $crush->getMorphClass())
        ->where('reference_id', $crush->getKey())
        ->get();

    expect($entries->firstWhere('type', WalletEntryType::CrushCharge)->amount)->toBe(-30)
        ->and($entries->firstWhere('type', WalletEntryType::CrushFee)->amount)->toBe(30);

    expect($recipient->notifications()->count())->toBe(1)
        ->and($recipient->notifications()->first()->data['title'])->toBe('New Crush');
});

it('pays the recipient their share when the Crush is accepted', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    $crush = app(CrushService::class)->send($sender, $recipient, activeCrushType());

    $conversation = app(CrushService::class)->accept($recipient, $crush);

    $crush->refresh();

    expect($crush->status)->toBe(CrushStatus::Accepted)
        ->and($crush->pending_key)->toBeNull()
        ->and(app(WalletService::class)->walletFor($recipient)->earned_balance)->toBe(24)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(6)
        ->and($conversation->messages()->count())->toBe(1)
        ->and($conversation->messages()->first()->type)->toBe(MessageType::Crush)
        ->and($conversation->messages()->first()->body)->toContain($crush->type_name);

    expect($sender->notifications()->first()->data['title'])->toBe('Crush accepted');

    $entries = WalletEntry::query()
        ->where('reference_type', $crush->getMorphClass())
        ->where('reference_id', $crush->getKey())
        ->get();

    expect($entries->firstWhere('type', WalletEntryType::CrushPayout)->amount)->toBe(-24)
        ->and($entries->firstWhere('type', WalletEntryType::CrushEarning)->amount)->toBe(24);
});

it('keeps the chat closed until a pending Crush is accepted', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    $crush = app(CrushService::class)->send($sender, $recipient, activeCrushType());

    $conversation = Conversation::query()->sole();

    expect(app(ChatService::class)->conversationsFor($sender))->toBeEmpty();

    expect(fn () => app(ChatService::class)->sendText($sender, $conversation, 'Hello'))
        ->toThrow(InvalidArgumentException::class, 'Your Crush is still pending.');

    app(CrushService::class)->accept($recipient, $crush);

    $message = app(ChatService::class)->sendText($sender, $conversation->fresh(), 'Hello');

    expect($message->body)->toBe('Hello')
        ->and(app(ChatService::class)->conversationsFor($sender))->toHaveCount(1);
});

it('shows a pending banner instead of the chat composer', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    app(CrushService::class)->send($sender, $recipient, activeCrushType());

    $conversation = Conversation::query()->sole();

    $this->actingAs($sender);

    Livewire::test('pages::chats.show', ['conversation' => $conversation])
        ->assertSee('is pending')
        ->assertSee('You can chat once they do')
        ->assertSee('View Crushes')
        ->assertDontSeeHtml('wire:model.live.debounce.300ms="body"');
});

it('is idempotent when the recipient accepts twice', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    $crush = app(CrushService::class)->send($sender, $recipient, activeCrushType());

    $first = app(CrushService::class)->accept($recipient, $crush);
    $second = app(CrushService::class)->accept($recipient, $crush);

    expect($second->is($first))->toBeTrue()
        ->and(Conversation::query()->count())->toBe(1)
        ->and(Message::query()->where('type', MessageType::Crush)->count())->toBe(1)
        ->and(app(WalletService::class)->walletFor($recipient)->earned_balance)->toBe(24)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(6)
        ->and($sender->notifications()->count())->toBe(1);
});

it('keeps the full amount on the platform when a Crush is declined', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    $crush = app(CrushService::class)->send($sender, $recipient, activeCrushType());

    $declined = app(CrushService::class)->decline($recipient, $crush, 'Not looking right now');

    expect($declined->status)->toBe(CrushStatus::Declined)
        ->and($declined->decline_reason)->toBe('Not looking right now')
        ->and($declined->pending_key)->toBeNull()
        ->and(app(WalletService::class)->walletFor($sender)->total())->toBe(70)
        ->and(app(WalletService::class)->walletFor($recipient)->total())->toBe(0)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(30)
        ->and(Conversation::query()->count())->toBe(0);

    expect($sender->notifications()->first()->data['title'])->toBe('Crush declined');
});

it('allows a decline without a reason and does not notify twice', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    $crush = app(CrushService::class)->send($sender, $recipient, activeCrushType());

    app(CrushService::class)->decline($recipient, $crush);
    app(CrushService::class)->decline($recipient, $crush);

    expect($crush->fresh()->decline_reason)->toBeNull()
        ->and($sender->notifications()->count())->toBe(1)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(30);
});

it('refuses a Crush to yourself', function () {
    $sender = crushSubscriber();
    $type = activeCrushType();

    expect(fn () => app(CrushService::class)->send($sender, $sender, $type))
        ->toThrow(InvalidArgumentException::class);

    expect(Crush::query()->count())->toBe(0);
});

it('requires a coin plan before sending a Crush', function () {
    $sender = User::factory()->onboarded()->create();
    Wallet::factory()->for($sender)->withBalances(100)->create();
    $recipient = crushRecipient();

    expect(fn () => app(CrushService::class)->send($sender, $recipient, activeCrushType()))
        ->toThrow(SubscriptionRequiredException::class);

    expect(Crush::query()->count())->toBe(0)
        ->and(app(WalletService::class)->walletFor($sender)->total())->toBe(100);
});

it('rolls back the Crush when the sender cannot afford it', function () {
    $sender = crushSubscriber(10);
    $recipient = crushRecipient();

    expect(fn () => app(CrushService::class)->send($sender, $recipient, activeCrushType(30, 24)))
        ->toThrow(InsufficientCoinsException::class);

    expect(Crush::query()->count())->toBe(0)
        ->and(WalletEntry::query()->count())->toBe(0)
        ->and(app(WalletService::class)->walletFor($sender)->total())->toBe(10)
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(0);
});

it('allows only one pending Crush per pair', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    $type = activeCrushType();

    app(CrushService::class)->send($sender, $recipient, $type);

    expect(fn () => app(CrushService::class)->send($sender, $recipient, $type))
        ->toThrow(InvalidArgumentException::class, 'A Crush is already pending to this person.');

    expect(Crush::query()->count())->toBe(1)
        ->and(app(WalletService::class)->walletFor($sender)->total())->toBe(70);
});

it('enforces the decline cooldown before another Crush to the same person', function () {
    $sender = crushSubscriber(100);
    $recipient = crushRecipient();
    $type = activeCrushType();

    $crush = app(CrushService::class)->send($sender, $recipient, $type);
    app(CrushService::class)->decline($recipient, $crush);

    expect(fn () => app(CrushService::class)->send($sender, $recipient, $type))
        ->toThrow(InvalidArgumentException::class);

    $this->travel(31)->days();

    $second = app(CrushService::class)->send($sender, $recipient, $type);

    expect($second->status)->toBe(CrushStatus::Pending)
        ->and(app(WalletService::class)->walletFor($sender)->total())->toBe(40);
});

it('refuses inactive Crush types', function () {
    $sender = crushSubscriber();
    $recipient = crushRecipient();
    $type = activeCrushType(attributes: ['is_active' => false]);

    expect(fn () => app(CrushService::class)->send($sender, $recipient, $type))
        ->toThrow(InvalidArgumentException::class);

    expect(Crush::query()->count())->toBe(0);
});

it('refuses a Crush when either member blocked the other', function () {
    $sender = crushSubscriber();
    $recipient = crushRecipient();

    Block::factory()->create([
        'blocker_id' => $recipient->id,
        'blocked_id' => $sender->id,
    ]);

    expect(fn () => app(CrushService::class)->send($sender, $recipient, activeCrushType()))
        ->toThrow(MessagingBlockedException::class);
});

it('only lets the recipient accept or decline a Crush', function () {
    $sender = crushSubscriber();
    $recipient = crushRecipient();
    $other = crushRecipient();
    $crush = app(CrushService::class)->send($sender, $recipient, activeCrushType());

    expect(fn () => app(CrushService::class)->accept($other, $crush))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => app(CrushService::class)->decline($other, $crush))
        ->toThrow(InvalidArgumentException::class);
});

it('closes pending Crushes when either member blocks', function () {
    $sender = crushSubscriber();
    $recipient = crushRecipient();
    $crush = app(CrushService::class)->send($sender, $recipient, activeCrushType());

    app(CrushService::class)->closePendingBetween($recipient, $sender);

    expect($crush->fresh()->status)->toBe(CrushStatus::Declined)
        ->and($crush->fresh()->decline_reason)->toBe('Member blocked')
        ->and(app(WalletService::class)->platformWallet()->earned_balance)->toBe(30);
});
