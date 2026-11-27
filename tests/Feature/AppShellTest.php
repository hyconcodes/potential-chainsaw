<?php

use App\Models\User;

it('renders the authenticated shell with the dock', function () {
    $user = User::factory()->create(['name' => 'Amaka Obi']);

    $this->actingAs($user)
        ->get('/home')
        ->assertOk()
        ->assertSee('Hey, Amaka')
        ->assertSee('aria-label="Main"', false)
        ->assertSee(route('feed.index'), false)
        ->assertSee(route('chats.index'), false);
});

it('renders the feed and chats placeholders', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/feed')->assertOk()->assertSee('Posts, replies and anonymous voices');
    $this->actingAs($user)->get('/chats')->assertOk()->assertSee('Your conversations will live here');
});

it('shows the signed-in member on the me screen', function () {
    $user = User::factory()->create(['name' => 'Chidi Nwosu']);

    $this->actingAs($user)
        ->get('/me')
        ->assertOk()
        ->assertSee('Chidi Nwosu')
        ->assertSee($user->email)
        ->assertSee('Member');
});

it('only reveals admin navigation to administrators', function () {
    $this->actingAs(User::factory()->create())
        ->get('/home')
        ->assertDontSee('/admin', false);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertOk();
});
