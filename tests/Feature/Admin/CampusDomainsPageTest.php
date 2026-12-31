<?php

use App\Models\CampusEmailDomain;
use App\Models\User;
use Livewire\Livewire;

it('adds a campus domain with its institution', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.campus-domains')
        ->call('startCreate')
        ->set('form.domain', 'BOUESTI.edu.ng')
        ->set('form.institution_name', 'Bamidele Olumilua University')
        ->set('form.is_active', true)
        ->call('save')
        ->assertHasNoErrors();

    $domain = CampusEmailDomain::query()->sole();

    expect($domain->domain)->toBe('bouesti.edu.ng')
        ->and($domain->institution_name)->toBe('Bamidele Olumilua University')
        ->and($domain->is_active)->toBeTrue();

    $this->assertDatabaseHas('audit_logs', ['action' => 'campus_domain.created']);
});

it('rejects domains outside .edu.ng and duplicates', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.campus-domains')
        ->call('startCreate')
        ->set('form.domain', 'bouesti.com')
        ->set('form.institution_name', 'Bamidele Olumilua University')
        ->call('save')
        ->assertHasErrors(['form.domain']);

    CampusEmailDomain::factory()->create(['domain' => 'bouesti.edu.ng']);

    Livewire::test('pages::admin.campus-domains')
        ->call('startCreate')
        ->set('form.domain', 'bouesti.edu.ng')
        ->set('form.institution_name', 'Another University')
        ->call('save')
        ->assertHasErrors(['form.domain']);
});

it('edits and deactivates a campus domain', function () {
    $this->actingAs(User::factory()->admin()->create());

    $domain = CampusEmailDomain::factory()->create(['domain' => 'bouesti.edu.ng']);

    Livewire::test('pages::admin.campus-domains')
        ->call('startEdit', $domain->getKey())
        ->set('form.institution_name', 'Bamidele Olumilua University')
        ->call('save')
        ->assertHasNoErrors()
        ->call('toggleActive', $domain->getKey());

    expect($domain->fresh()->institution_name)->toBe('Bamidele Olumilua University')
        ->and($domain->fresh()->is_active)->toBeFalse();
});

it('refuses to delete a domain with verified members', function () {
    $this->actingAs(User::factory()->admin()->create());

    $domain = CampusEmailDomain::factory()->create(['domain' => 'bouesti.edu.ng']);
    User::factory()->schoolVerified('ada@bouesti.edu.ng')->create();

    Livewire::test('pages::admin.campus-domains')
        ->call('delete', $domain->getKey())
        ->assertDispatched('toast', message: 'This domain has verified members. Deactivate it instead.');

    expect(CampusEmailDomain::query()->count())->toBe(1);
});

it('refuses campus domain management to non-admins', function () {
    $this->actingAs(User::factory()->onboarded()->create())
        ->get('/admin/campus-domains')
        ->assertForbidden();
});
