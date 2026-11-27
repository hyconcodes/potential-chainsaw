<?php

use App\Enums\Gender;
use App\Models\Avatar;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('uploads an avatar to the public disk', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.avatars')
        ->set('photo', UploadedFile::fake()->image('avatar.png', 600, 800))
        ->set('gender', 'male')
        ->set('active', true)
        ->call('storeAvatar')
        ->assertHasNoErrors();

    $avatar = Avatar::query()->firstOrFail();

    expect($avatar->gender)->toBe(Gender::Male)
        ->and($avatar->is_active)->toBeTrue()
        ->and($avatar->disk)->toBe('public');

    Storage::disk('public')->assertExists($avatar->path);
    $this->assertDatabaseHas('audit_logs', ['action' => 'avatar.uploaded']);
});

it('rejects a non-image upload', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::admin.avatars')
        ->set('photo', UploadedFile::fake()->create('avatar.pdf', 100, 'application/pdf'))
        ->call('storeAvatar')
        ->assertHasErrors(['photo']);

    expect(Avatar::query()->count())->toBe(0);
});

it('toggles an avatar and deletes its file', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->admin()->create());

    $avatar = Avatar::factory()->create([
        'disk' => 'public',
        'path' => 'avatars/test.png',
    ]);

    Storage::disk('public')->put($avatar->path, 'image-bytes');

    Livewire::test('pages::admin.avatars')
        ->call('toggle', $avatar->id);

    expect($avatar->fresh()->is_active)->toBeFalse();

    Livewire::test('pages::admin.avatars')
        ->call('delete', $avatar->id);

    $this->assertModelMissing($avatar);
    Storage::disk('public')->assertMissing('avatars/test.png');
    $this->assertDatabaseHas('audit_logs', ['action' => 'avatar.deleted']);
});
