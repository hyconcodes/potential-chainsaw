<?php

use App\Enums\MessageType;
use App\Enums\WalletEntryType;
use App\Events\MessageSent;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\ProfileLockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\ChatService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

function chatMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

function chatSubscriber(int $coins = 30): User
{
    $member = User::factory()->subscribed()->onboarded()->create();

    Wallet::factory()->for($member)->withBalances($coins)->create();

    return $member->fresh(['profile']);
}

it('says hi for free without touching the wallet', function () {
    Event::fake([MessageSent::class]);

    $sender = chatMember();
    $recipient = chatMember();
    $wallet = Wallet::factory()->for($sender)->withBalances(10)->create();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    expect($conversation->involves($sender))->toBeTrue()
        ->and($conversation->involves($recipient))->toBeTrue()
        ->and($conversation->messages()->count())->toBe(1)
        ->and($conversation->messages()->first()->type)->toBe(MessageType::Hi)
        ->and($conversation->last_message_at)->not->toBeNull();

    expect($wallet->fresh()->total())->toBe(10)
        ->and(WalletEntry::query()->count())->toBe(0);

    Event::assertDispatched(MessageSent::class);
});

it('uses the same conversation when hi is sent again', function () {
    Event::fake([MessageSent::class]);

    $sender = chatMember();
    $recipient = chatMember();

    $first = app(ChatService::class)->sayHi($sender, $recipient);
    $second = app(ChatService::class)->sayHi($recipient, $sender);

    expect($second->is($first))->toBeTrue()
        ->and(Conversation::query()->count())->toBe(1)
        ->and(Message::query()->count())->toBe(1);

    Event::assertDispatchedTimes(MessageSent::class, 1);
});

it('refuses a hi to a locked private profile', function () {
    $sender = chatMember();
    $recipient = User::factory()->privateProfile()->create();

    expect(fn () => app(ChatService::class)->sayHi($sender, $recipient))
        ->toThrow(ProfileLockedException::class);

    expect(Conversation::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0);
});

it('allows a free hi to a private profile that was unlocked', function () {
    Event::fake([MessageSent::class]);

    $sender = chatMember();
    $recipient = User::factory()->privateProfile()->create();

    ProfileUnlock::factory()->create([
        'viewer_id' => $sender->id,
        'owner_id' => $recipient->id,
    ]);

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    expect($conversation->messages()->count())->toBe(1)
        ->and($conversation->messages()->first()->type)->toBe(MessageType::Hi);

    Event::assertDispatched(MessageSent::class);
});

it('charges the sender for a text message and pays the receiver nothing', function () {
    Event::fake([MessageSent::class]);

    $sender = chatSubscriber(10);
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    $message = app(ChatService::class)->sendText($sender, $conversation, '  How are you?  ');

    expect($message->type)->toBe(MessageType::Text)
        ->and($message->body)->toBe('How are you?')
        ->and($sender->wallet()->first()->fresh()->purchased_balance)->toBe(7)
        ->and($sender->wallet()->first()->fresh()->earned_balance)->toBe(0)
        ->and(app(WalletService::class)->walletFor($recipient)->total())->toBe(0)
        ->and($conversation->fresh()->last_message_at)->not->toBeNull();

    $charge = WalletEntry::query()
        ->where('type', WalletEntryType::MessageCharge)
        ->sole();

    expect($charge->amount)->toBe(-3)
        ->and($charge->reference_type)->toBe($message->getMorphClass())
        ->and($charge->reference_id)->toBe($message->getKey());

    Event::assertDispatched(MessageSent::class);
});

it('rolls back the message when the sender cannot afford it', function () {
    $sender = chatSubscriber(2);
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    expect(fn () => app(ChatService::class)->sendText($sender, $conversation, 'Too expensive'))
        ->toThrow(InsufficientCoinsException::class);

    expect(Message::query()->where('type', MessageType::Text)->count())->toBe(0)
        ->and($sender->wallet()->first()->fresh()->total())->toBe(2)
        ->and(WalletEntry::query()->count())->toBe(0);
});

it('requires a coin plan before sending text', function () {
    $sender = chatMember();
    $recipient = chatMember();

    Wallet::factory()->for($sender)->withBalances(100)->create();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    expect(fn () => app(ChatService::class)->sendText($sender, $conversation, 'Hello'))
        ->toThrow(SubscriptionRequiredException::class);

    expect(Message::query()->where('type', MessageType::Text)->count())->toBe(0)
        ->and($sender->wallet()->first()->fresh()->total())->toBe(100);
});

it('blocks messaging after either member blocks the other', function () {
    $sender = chatSubscriber();
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    Block::factory()->create([
        'blocker_id' => $recipient->id,
        'blocked_id' => $sender->id,
    ]);

    expect(fn () => app(ChatService::class)->sendText($sender, $conversation, 'Hello'))
        ->toThrow(MessagingBlockedException::class);

    expect(fn () => app(ChatService::class)->sayHi($sender, $recipient))
        ->toThrow(MessagingBlockedException::class);
});

it('hides a blocked conversation from the chats list and the unread badge', function () {
    $sender = chatMember();
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    expect(app(ChatService::class)->unreadCount($recipient))->toBe(1);

    Block::factory()->create([
        'blocker_id' => $recipient->id,
        'blocked_id' => $sender->id,
    ]);

    expect(app(ChatService::class)->unreadCount($recipient))->toBe(0)
        ->and(app(ChatService::class)->conversationsFor($recipient))->toBeEmpty();

    $this->actingAs($recipient)
        ->get(route('chats.index'))
        ->assertOk()
        ->assertDontSee('&#64;'.$sender->username, false);

    $this->actingAs($recipient)
        ->get(route('chats.show', $conversation))
        ->assertNotFound();
});

it('counts unread messages and clears them when the thread is read', function () {
    $sender = chatMember();
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    expect(app(ChatService::class)->unreadCount($recipient))->toBe(1)
        ->and(app(ChatService::class)->unreadCount($sender))->toBe(0)
        ->and($conversation->unreadCountFor($recipient))->toBe(1);

    app(ChatService::class)->markRead($conversation, $recipient);

    expect(app(ChatService::class)->unreadCount($recipient))->toBe(0)
        ->and($conversation->unreadCountFor($recipient))->toBe(0);
});

it('refuses a thread to a member who is not part of it', function () {
    $first = chatMember();
    $second = chatMember();
    $outsider = chatMember();

    $conversation = app(ChatService::class)->sayHi($first, $second);

    $this->actingAs($outsider)
        ->get(route('chats.show', $conversation))
        ->assertNotFound();

    $this->actingAs($first)
        ->get(route('chats.show', $conversation))
        ->assertOk()
        ->assertSee('&#64;'.$second->username, false);
});

it('sends a charged message from the thread screen', function () {
    Event::fake([MessageSent::class]);

    $sender = chatSubscriber(10);
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    $this->actingAs($sender);

    Livewire::test('pages::chats.show', ['conversation' => $conversation])
        ->assertSeeHtml('wire:model.live.debounce.300ms="body"')
        ->set('body', 'See you at the library')
        ->call('send')
        ->assertSet('body', '')
        ->assertDispatched('message-sent')
        ->assertHasNoErrors();

    expect(Message::query()->where('type', MessageType::Text)->sole()->body)
        ->toBe('See you at the library')
        ->and($sender->wallet()->first()->fresh()->purchased_balance)->toBe(7);
});

it('opens the subscribe sheet when an unsubscribed member sends text', function () {
    $sender = chatMember();
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    $this->actingAs($sender);

    Livewire::test('pages::chats.show', ['conversation' => $conversation])
        ->set('body', 'Hello there')
        ->call('send')
        ->assertDispatched('open-sheet', name: 'subscribe')
        ->assertSet('body', 'Hello there');

    expect(Message::query()->where('type', MessageType::Text)->count())->toBe(0);
});

it('keeps the typed text and offers a top up when coins run out', function () {
    $sender = chatSubscriber(2);
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    $this->actingAs($sender);

    Livewire::test('pages::chats.show', ['conversation' => $conversation])
        ->set('body', 'One more message')
        ->call('send')
        ->assertDispatched(
            'toast',
            message: 'Not enough coins. You need 3.',
            actionLabel: 'Top up',
            actionUrl: route('plans'),
        )
        ->assertSet('body', 'One more message');

    expect(Message::query()->where('type', MessageType::Text)->count())->toBe(0);
});

it('marks incoming messages as read when the thread opens', function () {
    $sender = chatMember();
    $recipient = chatMember();

    $conversation = app(ChatService::class)->sayHi($sender, $recipient);

    expect(app(ChatService::class)->unreadCount($recipient))->toBe(1);

    $this->actingAs($recipient);

    Livewire::test('pages::chats.show', ['conversation' => $conversation]);

    expect(app(ChatService::class)->unreadCount($recipient))->toBe(0);
});

it('starts a free conversation from the profile page', function () {
    Event::fake([MessageSent::class]);

    $viewer = chatMember();
    $owner = chatMember(['username' => 'amaka']);

    $this->actingAs($viewer);

    Livewire::test('pages::profiles.show', ['username' => 'amaka'])
        ->call('sayHi')
        ->assertRedirect(route('chats.show', Conversation::query()->firstOrFail()));

    expect(Conversation::query()->count())->toBe(1)
        ->and(Message::query()->where('type', MessageType::Hi)->count())->toBe(1);

    Event::assertDispatched(MessageSent::class);
});
