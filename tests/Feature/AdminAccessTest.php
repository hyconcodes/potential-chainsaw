<?php

use App\Models\User;

it('sends guests to the login screen', function () {
    $this->get('/admin')->assertRedirect(route('login'));
});

it('forbids members from the admin area', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin')
        ->assertForbidden();
});

it('allows administrators into the admin area', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin')
        ->assertOk()
        ->assertSee('Dashboard');
});
