<?php

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletEntry;
use Livewire\Livewire;

it('lists ledger entries with member, type, bucket and running balances', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->onboarded()->create([
        'username' => 'ledger_member',
        'email' => 'ledger.member@example.com',
    ]);

    $wallet = Wallet::factory()->for($member)->create();

    WalletEntry::factory()->for($wallet)->create([
        'bucket' => WalletBucket::Purchased,
        'amount' => -5,
        'type' => WalletEntryType::MessageCharge,
        'idempotency_key' => 'message:91',
        'balances_after' => ['purchased' => 25, 'earned' => 0],
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.ledger')
        ->assertOk()
        ->assertSee('ledger_member')
        ->assertSee('ledger.member@example.com')
        ->assertSee('Message Charge')
        ->assertSee('Purchased')
        ->assertSee('message:91')
        ->assertSee('-5');
});

it('labels the platform wallet in the ledger', function () {
    $admin = User::factory()->admin()->create();
    $platform = Wallet::factory()->platform()->create();

    WalletEntry::factory()->for($platform)->create([
        'bucket' => WalletBucket::Earned,
        'amount' => 10,
        'type' => WalletEntryType::PlatformFee,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.ledger')
        ->assertSee('Platform')
        ->assertSee('System wallet')
        ->assertSee('Platform Fee');
});

it('filters the ledger by type and member search', function () {
    $admin = User::factory()->admin()->create();

    $first = User::factory()->onboarded()->create(['username' => 'first_member']);
    $second = User::factory()->onboarded()->create(['username' => 'second_member']);

    $firstWallet = Wallet::factory()->for($first)->create();
    $secondWallet = Wallet::factory()->for($second)->create();

    WalletEntry::factory()->for($firstWallet)->create([
        'type' => WalletEntryType::MessageCharge,
        'idempotency_key' => 'first-key',
    ]);

    WalletEntry::factory()->for($secondWallet)->create([
        'type' => WalletEntryType::Purchase,
        'idempotency_key' => 'second-key',
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.ledger')
        ->set('search', 'first_member')
        ->assertSee('first-key')
        ->assertDontSee('second-key')
        ->set('search', '')
        ->set('type', WalletEntryType::Purchase->value)
        ->assertSee('second-key')
        ->assertDontSee('first-key');
});

it('shows an empty state when the ledger has no entries', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.ledger')
        ->assertSee('No ledger entries yet');
});

it('refuses the ledger to non-admins', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->get('/admin/ledger')
        ->assertForbidden();
});
