<?php

use App\Models\User;
use Livewire\Livewire;

it('lists verified school emails to admins', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->schoolVerified('ada@unilag.edu.ng')->create();

    $this->actingAs($admin);

    Livewire::test('pages::admin.school-verifications')
        ->assertSee('School verifications')
        ->assertSee($member->username)
        ->assertSee('ada@unilag.edu.ng');
});

it('searches verifications by member or school email', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->schoolVerified('ada@unilag.edu.ng')->create(['username' => 'ada']);
    User::factory()->schoolVerified('bola@oau.edu.ng')->create(['username' => 'bola']);

    $this->actingAs($admin);

    Livewire::test('pages::admin.school-verifications')
        ->set('search', 'ada@')
        ->assertSee('ada@unilag.edu.ng')
        ->assertDontSee('bola@oau.edu.ng');
});

it('revokes a school verification and records the audit entry', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->schoolVerified('ada@unilag.edu.ng')->create();

    $this->actingAs($admin);

    Livewire::test('pages::admin.school-verifications')
        ->call('revoke', $member->id)
        ->assertHasNoErrors();

    $member->refresh();

    expect($member->school_verified_at)->toBeNull()
        ->and($member->school_email)->toBeNull();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'school.verification_revoked',
        'subject_id' => $member->id,
    ]);
});

it('hides the page from non-admins', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::admin.school-verifications')->assertStatus(403);
});
