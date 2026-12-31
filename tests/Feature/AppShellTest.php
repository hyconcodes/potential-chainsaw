<?php

use App\Models\User;

it('renders the authenticated shell with the dock', function () {
    $user = User::factory()->onboarded()->create([
        'name' => 'Amaka Obi',
        'username' => 'amaka',
    ]);

    $this->actingAs($user)
        ->get('/home')
        ->assertOk()
        ->assertSee('Hey &#64;amaka', false)
        ->assertSee('aria-label="Main"', false)
        ->assertSee(route('feed.index'), false)
        ->assertSee(route('crushes.index'), false)
        ->assertSee(route('chats.index'), false);
});

it('renders the feed placeholder and the empty chats screen', function () {
    $user = User::factory()->onboarded()->create();

    $this->actingAs($user)->get('/feed')->assertOk()->assertSee('Be the first to share something with your campus.');
    $this->actingAs($user)->get('/chats')->assertOk()->assertSee('No chats yet');
});

it('shows the signed-in member on the me screen', function () {
    $user = User::factory()->onboarded()->create([
        'name' => 'Chidi Nwosu',
        'username' => 'chidi',
    ]);

    $this->actingAs($user)
        ->get('/me')
        ->assertOk()
        ->assertSee('chidi')
        ->assertSee($user->email)
        ->assertSee('Member');
});

it('points an administrator without a member profile at the admin area', function () {
    $admin = User::factory()->admin()->create(['username' => 'admin']);

    $this->actingAs($admin)
        ->get('/home')
        ->assertOk()
        ->assertSee('Admin dashboard')
        ->assertSee(route('admin.dashboard'), false)
        ->assertDontSee(route('profiles.show', 'admin'), false);

    $this->actingAs($admin)
        ->get('/me')
        ->assertOk()
        ->assertSee('aria-label="Admin dashboard"', false)
        ->assertSee(route('admin.dashboard'), false);
});

it('only reveals admin navigation to administrators', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->get('/home')
        ->assertDontSee('/admin', false);

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertOk();
});
