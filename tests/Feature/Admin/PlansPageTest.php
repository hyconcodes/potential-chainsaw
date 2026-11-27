<?php

use App\Models\Plan;
use App\Models\User;
use Livewire\Livewire;

it('creates a plan from a naira price', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.plans')
        ->call('startCreate')
        ->set('form.name', 'Campus')
        ->set('form.coins', '450')
        ->set('form.price', '600.50')
        ->set('form.one_time_only', true)
        ->set('form.is_active', true)
        ->set('form.sort_order', '7')
        ->call('save')
        ->assertHasNoErrors();

    $plan = Plan::query()->where('name', 'Campus')->firstOrFail();

    expect($plan->coins)->toBe(450)
        ->and($plan->price_kobo)->toBe(60050)
        ->and($plan->one_time_only)->toBeTrue()
        ->and($plan->sort_order)->toBe(7);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'plan.created',
        'subject_type' => $plan->getMorphClass(),
        'subject_id' => $plan->id,
    ]);
});

it('updates an existing plan and records the change', function () {
    $this->actingAs(User::factory()->admin()->create());

    $plan = Plan::factory()->create([
        'name' => 'Old name',
        'coins' => 300,
        'price_kobo' => 25000,
    ]);

    Livewire::test('pages::admin.plans')
        ->call('startEdit', $plan->id)
        ->assertSet('form.name', 'Old name')
        ->set('form.name', 'New name')
        ->set('form.coins', '350')
        ->call('save')
        ->assertHasNoErrors();

    expect($plan->fresh()->name)->toBe('New name')
        ->and($plan->fresh()->coins)->toBe(350);

    $this->assertDatabaseHas('audit_logs', ['action' => 'plan.updated', 'subject_id' => $plan->id]);
});

it('validates plan input', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.plans')
        ->call('startCreate')
        ->set('form.name', '')
        ->set('form.coins', '0')
        ->call('save')
        ->assertHasErrors(['form.name', 'form.coins']);
});

it('toggles and deletes a plan', function () {
    $this->actingAs(User::factory()->admin()->create());

    $plan = Plan::factory()->create();

    Livewire::test('pages::admin.plans')
        ->call('toggleActive', $plan->id);

    expect($plan->fresh()->is_active)->toBeFalse();

    Livewire::test('pages::admin.plans')
        ->call('delete', $plan->id);

    $this->assertModelMissing($plan);
    $this->assertDatabaseHas('audit_logs', ['action' => 'plan.deleted']);
});
