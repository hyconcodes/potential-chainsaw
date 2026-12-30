<?php

use App\Models\Crush;
use App\Models\User;
use Livewire\Livewire;

it('lists Crushes with sender, recipient, type and coin split', function () {
    $admin = User::factory()->admin()->create();
    $sender = User::factory()->onboarded()->create(['username' => 'crush_sender', 'email' => 'sender@example.com']);
    $recipient = User::factory()->onboarded()->create(['username' => 'crush_recipient', 'email' => 'recipient@example.com']);

    Crush::factory()->forPair($sender, $recipient)->accepted()->create([
        'type_name' => 'Rose',
        'type_emoji' => '🌹',
        'price_coins' => 30,
        'recipient_coins' => 24,
        'decline_reason' => null,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.crushes')
        ->assertSee('crush_sender')
        ->assertSee('crush_recipient')
        ->assertSee('Rose')
        ->assertSee('Accepted')
        ->assertSee('30')
        ->assertSee('24')
        ->assertSee('1 sent')
        ->assertSee('1 accepted')
        ->assertSee('24 coins paid to recipients')
        ->assertSee('6 coins kept by platform');
});

it('filters Crushes by status and searches members', function () {
    $admin = User::factory()->admin()->create();
    $firstSender = User::factory()->onboarded()->create(['username' => 'first_sender']);
    $firstRecipient = User::factory()->onboarded()->create(['username' => 'first_recipient']);
    $secondSender = User::factory()->onboarded()->create(['username' => 'second_sender']);
    $secondRecipient = User::factory()->onboarded()->create(['username' => 'second_recipient']);

    Crush::factory()->forPair($firstSender, $firstRecipient)->declined('Not my type')->create();
    Crush::factory()->forPair($secondSender, $secondRecipient)->accepted()->create();

    $this->actingAs($admin);

    Livewire::test('pages::admin.crushes')
        ->set('status', 'declined')
        ->assertSee('first_sender')
        ->assertDontSee('second_sender')
        ->assertSee('Not my type')
        ->set('status', '')
        ->set('search', 'second_recipient')
        ->assertSee('second_sender')
        ->assertDontSee('first_sender');
});

it('shows an empty state when no Crush exists', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.crushes')
        ->assertSee('No Crushes yet');
});

it('refuses Crush history to non-admins', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->get('/admin/crushes')
        ->assertForbidden();
});
