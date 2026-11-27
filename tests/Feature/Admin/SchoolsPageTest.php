<?php

use App\Models\School;
use App\Models\User;
use Livewire\Livewire;

it('creates a school and records an audit entry', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.schools')
        ->set('name', '  University of Lagos  ')
        ->set('state', 'Lagos')
        ->set('active', true)
        ->set('sortOrder', 3)
        ->call('create')
        ->assertHasNoErrors();

    $school = School::query()->firstOrFail();

    expect($school->name)->toBe('University of Lagos')
        ->and($school->state)->toBe('Lagos')
        ->and($school->is_active)->toBeTrue()
        ->and($school->sort_order)->toBe(3);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'school.created',
        'subject_type' => School::class,
        'subject_id' => $school->id,
    ]);
});

it('rejects a duplicate school name', function () {
    School::factory()->create(['name' => 'University of Lagos']);

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.schools')
        ->set('name', 'University of Lagos')
        ->call('create')
        ->assertHasErrors(['name']);

    expect(School::query()->count())->toBe(1);
});

it('hides and shows a school', function () {
    $school = School::factory()->create(['is_active' => true]);

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.schools')
        ->call('toggle', $school->id);

    expect($school->fresh()->is_active)->toBeFalse();

    Livewire::test('pages::admin.schools')
        ->call('toggle', $school->id);

    expect($school->fresh()->is_active)->toBeTrue();
});

it('deletes a school and leaves existing profiles in place', function () {
    $school = School::factory()->create();
    $owner = User::factory()->onboarded()->create();

    $owner->profile->update(['school_id' => $school->id]);

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.schools')
        ->call('delete', $school->id);

    $this->assertModelMissing($school);
    $this->assertDatabaseHas('profiles', [
        'user_id' => $owner->id,
        'school_id' => null,
    ]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'school.deleted']);
});
