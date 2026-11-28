<?php

use App\Models\ProfileUnlock;
use App\Models\User;
use Livewire\Livewire;

it('lists unlocks with the price, platform fee and owner share', function () {
    $admin = User::factory()->admin()->create();
    $viewer = User::factory()->onboarded()->create([
        'username' => 'unlock_viewer',
        'email' => 'viewer@example.com',
    ]);
    $owner = User::factory()->onboarded()->create([
        'username' => 'unlock_owner',
        'email' => 'owner@example.com',
    ]);

    ProfileUnlock::factory()->create([
        'viewer_id' => $viewer->id,
        'owner_id' => $owner->id,
        'price' => 50,
        'admin_fee' => 10,
        'owner_share' => 40,
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.unlocks')
        ->assertOk()
        ->assertSee('unlock_viewer')
        ->assertSee('viewer@example.com')
        ->assertSee('unlock_owner')
        ->assertSee('owner@example.com')
        ->assertSee('1 unlocks')
        ->assertSee('50 coins moved')
        ->assertSee('10 coins to the platform')
        ->assertSee('40 coins to owners');
});

it('searches unlocks by viewer or owner username', function () {
    $admin = User::factory()->admin()->create();

    $firstViewer = User::factory()->onboarded()->create(['username' => 'viewer_one']);
    $firstOwner = User::factory()->onboarded()->create(['username' => 'owner_one']);
    $secondViewer = User::factory()->onboarded()->create(['username' => 'viewer_two']);
    $secondOwner = User::factory()->onboarded()->create(['username' => 'owner_two']);

    ProfileUnlock::factory()->create(['viewer_id' => $firstViewer->id, 'owner_id' => $firstOwner->id]);
    ProfileUnlock::factory()->create(['viewer_id' => $secondViewer->id, 'owner_id' => $secondOwner->id]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.unlocks')
        ->set('search', 'owner_two')
        ->assertSee('viewer_two')
        ->assertDontSee('viewer_one')
        ->set('search', 'viewer_one')
        ->assertSee('owner_one')
        ->assertDontSee('viewer_two');
});

it('shows an empty state when nothing has been unlocked', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.unlocks')
        ->assertSee('No unlocks yet');
});

it('refuses unlocks to non-admins', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->get('/admin/unlocks')
        ->assertForbidden();
});
