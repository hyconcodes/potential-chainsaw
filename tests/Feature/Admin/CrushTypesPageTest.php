<?php

use App\Models\Crush;
use App\Models\CrushType;
use App\Models\User;
use Livewire\Livewire;

it('creates a Crush type with a recipient share and decline copy', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::admin.crush-types')
        ->call('startCreate')
        ->set('form.name', 'Spark')
        ->set('form.emoji', '✨')
        ->set('form.price_coins', '10')
        ->set('form.recipient_coins', '7')
        ->set('form.decline_placeholder', 'Not feeling it')
        ->set('form.decline_suggestions', "Not my type\nJust here for friends\nNot my type")
        ->set('form.is_active', true)
        ->set('form.sort_order', '1')
        ->call('save')
        ->assertHasNoErrors();

    $type = CrushType::query()->sole();

    expect($type->name)->toBe('Spark')
        ->and($type->price_coins)->toBe(10)
        ->and($type->recipient_coins)->toBe(7)
        ->and($type->platformCoins())->toBe(3)
        ->and($type->decline_suggestions)->toBe(['Not my type', 'Just here for friends'])
        ->and($type->is_active)->toBeTrue();

    $this->assertDatabaseHas('audit_logs', ['action' => 'crush_type.created']);
});

it('rejects a recipient share larger than the sender price', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.crush-types')
        ->call('startCreate')
        ->set('form.name', 'Too much')
        ->set('form.price_coins', '10')
        ->set('form.recipient_coins', '20')
        ->call('save')
        ->assertHasErrors(['form.recipient_coins']);

    expect(CrushType::query()->count())->toBe(0);
});

it('edits, deactivates and deletes unused Crush types', function () {
    $admin = User::factory()->admin()->create();
    $type = CrushType::factory()->create(['name' => 'Rose', 'price_coins' => 30, 'recipient_coins' => 24]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.crush-types')
        ->call('startEdit', $type->getKey())
        ->assertSet('form.name', 'Rose')
        ->set('form.name', 'Red Rose')
        ->set('form.price_coins', '40')
        ->set('form.recipient_coins', '32')
        ->call('save')
        ->assertHasNoErrors()
        ->call('toggleActive', $type->getKey());

    expect($type->fresh()->name)->toBe('Red Rose')
        ->and($type->fresh()->is_active)->toBeFalse();

    Livewire::test('pages::admin.crush-types')
        ->call('delete', $type->getKey());

    expect(CrushType::query()->count())->toBe(0);
});

it('refuses to delete a Crush type that has history', function () {
    $admin = User::factory()->admin()->create();
    $type = CrushType::factory()->create();

    Crush::factory()->create(['crush_type_id' => $type->getKey()]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.crush-types')
        ->call('delete', $type->getKey())
        ->assertDispatched('toast', message: 'This Crush type has history. Deactivate it instead.');

    expect(CrushType::query()->count())->toBe(1);
});

it('refuses Crush type management to non-admins', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->get('/admin/crush-types')
        ->assertForbidden();
});
