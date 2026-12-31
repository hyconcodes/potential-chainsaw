<?php

use App\Models\User;
use Livewire\Livewire;

it('sends guests to the login screen', function (string $path) {
    $this->get($path)->assertRedirect(route('login'));
})->with([
    '/admin',
    '/admin/plans',
    '/admin/settings',
    '/admin/avatars',
    '/admin/schools',
    '/admin/campus-domains',
    '/admin/school-verifications',
    '/admin/email',
    '/admin/withdrawals',
    '/admin/ledger',
    '/admin/crushes',
    '/admin/crush-types',
    '/admin/audit-log',
]);

it('forbids members from the admin area', function (string $path) {
    $this->actingAs(User::factory()->create())
        ->get($path)
        ->assertForbidden();
})->with([
    '/admin',
    '/admin/plans',
    '/admin/settings',
    '/admin/avatars',
    '/admin/schools',
    '/admin/campus-domains',
    '/admin/school-verifications',
    '/admin/email',
    '/admin/withdrawals',
    '/admin/ledger',
    '/admin/crushes',
    '/admin/crush-types',
    '/admin/audit-log',
]);

it('allows administrators into the admin area', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertOk()
        ->assertSee('Dashboard');
});

it('re-authorises admin components on later livewire requests', function () {
    $this->actingAs(User::factory()->admin()->create());

    $component = Livewire::test('pages::admin.plans');

    $this->actingAs(User::factory()->create());

    $component->call('startCreate')->assertStatus(403);
});

it('refuses to render an admin component for a member', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::admin.plans')->assertStatus(403);
});
