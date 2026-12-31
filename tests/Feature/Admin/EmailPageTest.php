<?php

use App\Mail\AdminBroadcastMail;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

it('queues a composed email to selected members', function () {
    Mail::fake();

    $admin = User::factory()->admin()->create();
    $first = User::factory()->onboarded()->create(['email' => 'first@example.com']);
    $second = User::factory()->onboarded()->create(['email' => 'second@example.com']);

    $this->actingAs($admin);

    Livewire::test('pages::admin.email')
        ->set('selected', [$first->id, $second->id])
        ->set('subject', 'Campus update')
        ->set('body', 'Hello from Barnee.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertDispatched('toast', message: 'Email queued for 2 recipients.');

    Mail::assertQueued(AdminBroadcastMail::class, 2);
    Mail::assertQueued(AdminBroadcastMail::class, fn (AdminBroadcastMail $mail): bool => $mail->hasTo('first@example.com')
        && $mail->subjectLine === 'Campus update'
        && $mail->bodyText === 'Hello from Barnee.');
    Mail::assertQueued(AdminBroadcastMail::class, fn (AdminBroadcastMail $mail): bool => $mail->hasTo('second@example.com'));

    $this->assertDatabaseHas('audit_logs', ['action' => 'admin.email.queued']);
});

it('selects all matching recipients for a school', function () {
    $admin = User::factory()->admin()->create();
    $school = School::factory()->create();
    $otherSchool = School::factory()->create();

    $first = User::factory()->onboarded()->create();
    $first->profile->update(['school_id' => $school->id]);

    $second = User::factory()->onboarded()->create();
    $second->profile->update(['school_id' => $school->id]);

    $outsider = User::factory()->onboarded()->create();
    $outsider->profile->update(['school_id' => $otherSchool->id]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.email')
        ->set('schoolId', (string) $school->id)
        ->call('selectAllMatching')
        ->assertSet('selected', [$first->id, $second->id])
        ->call('deselectAll')
        ->assertSet('selected', []);
});

it('validates the subject, body and recipients', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.email')
        ->call('send')
        ->assertHasErrors(['subject', 'body', 'selected']);
});

it('refuses the compose page to non-admins', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->get('/admin/email')
        ->assertForbidden();
});
