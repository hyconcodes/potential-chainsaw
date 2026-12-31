<?php

use App\Enums\WalletEntryType;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\ChatService;
use App\Services\WalletService;
use Livewire\Livewire;

function chatTransferSender(int $coins = 100): User
{
    $sender = User::factory()->onboarded()->withPin()->create();

    Wallet::factory()->for($sender)->withBalances(purchased: $coins)->create();

    return $sender->fresh(['profile', 'wallet']);
}

it('sends coins from the chat with only a PIN', function () {
    $sender = chatTransferSender();
    $recipient = User::factory()->onboarded()->create(['username' => 'amaka']);
    $conversation = app(ChatService::class)->open($sender, $recipient);

    $this->actingAs($sender);

    Livewire::test('pages::chats.show', ['conversation' => $conversation])
        ->call('openSendCoins')
        ->assertDispatched('open-sheet', name: 'send-coins')
        ->set('transferAmount', '40')
        ->set('transferPin', '1234')
        ->call('sendCoins')
        ->assertHasNoErrors()
        ->assertDispatched('close-sheet')
        ->assertDispatched('toast', message: 'Sent 40 coins to @amaka.');

    expect(app(WalletService::class)->walletFor($recipient)->purchased_balance)->toBe(40)
        ->and(WalletEntry::query()->where('type', WalletEntryType::TransferOut)->count())->toBe(1);
});

it('shows the chat transfer error for a wrong PIN', function () {
    $sender = chatTransferSender();
    $recipient = User::factory()->onboarded()->create(['username' => 'amaka']);
    $conversation = app(ChatService::class)->open($sender, $recipient);

    $this->actingAs($sender);

    Livewire::test('pages::chats.show', ['conversation' => $conversation])
        ->call('openSendCoins')
        ->set('transferAmount', '40')
        ->set('transferPin', '0000')
        ->call('sendCoins')
        ->assertSee('That PIN is not correct.');

    expect(WalletEntry::query()->count())->toBe(0);
});

it('asks for a PIN before sending coins from chat', function () {
    $sender = User::factory()->onboarded()->create();
    $recipient = User::factory()->onboarded()->create(['username' => 'amaka']);
    $conversation = app(ChatService::class)->open($sender, $recipient);

    $this->actingAs($sender);

    Livewire::test('pages::chats.show', ['conversation' => $conversation])
        ->call('openSendCoins')
        ->assertSee('Create a 4-digit PIN to send coins.');
});
