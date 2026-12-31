<?php

use App\Models\User;
use Livewire\Livewire;

it('lists verified campus institutions and domains to admins', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->schoolVerified('ada@bouesti.edu.ng')->create();

    $member->forceFill([
        'campus_institution' => 'Bamidele Olumilua University',
        'campus_email_domain' => 'bouesti.edu.ng',
    ])->save();

    $this->actingAs($admin);

    Livewire::test('pages::admin.school-verifications')
        ->assertSee('Campus verifications')
        ->assertSee($member->username)
        ->assertSee('Bamidele Olumilua University')
        ->assertSee('bouesti.edu.ng')
        ->assertDontSee('ada@bouesti.edu.ng');
});

it('searches verifications by member, institution or domain', function () {
    $admin = User::factory()->admin()->create();

    $first = User::factory()->schoolVerified('ada@bouesti.edu.ng')->create(['username' => 'ada']);
    $first->forceFill([
        'campus_institution' => 'Bamidele Olumilua University',
        'campus_email_domain' => 'bouesti.edu.ng',
    ])->save();

    $second = User::factory()->schoolVerified('bola@oauife.edu.ng')->create(['username' => 'bola']);
    $second->forceFill([
        'campus_institution' => 'Obafemi Awolowo University',
        'campus_email_domain' => 'oauife.edu.ng',
    ])->save();

    $this->actingAs($admin);

    Livewire::test('pages::admin.school-verifications')
        ->set('search', 'bouesti')
        ->assertSee('ada')
        ->assertDontSee('bola')
        ->set('search', 'Obafemi')
        ->assertSee('bola')
        ->assertDontSee('ada');
});

it('revokes a campus verification and records the audit entry', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->schoolVerified('ada@bouesti.edu.ng')->create();

    $this->actingAs($admin);

    Livewire::test('pages::admin.school-verifications')
        ->call('revoke', $member->id)
        ->assertHasNoErrors();

    $member->refresh();

    expect($member->campus_verified_at)->toBeNull()
        ->and($member->campus_email_domain)->toBeNull()
        ->and($member->campus_institution)->toBeNull();

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'campus.verification_revoked',
        'subject_id' => $member->id,
    ]);
});

it('hides the page from non-admins', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::admin.school-verifications')->assertStatus(403);
});
