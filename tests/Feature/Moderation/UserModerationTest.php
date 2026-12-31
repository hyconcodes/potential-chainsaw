<?php

use App\Enums\Gender;
use App\Models\AuditLog;
use App\Models\Media;
use App\Models\Post;
use App\Models\User;
use App\Services\DiscoveryService;
use App\Services\FeedService;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function moderationUserMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('searches users and changes a username with an audit trail', function () {
    $admin = User::factory()->admin()->create();
    $target = moderationUserMember(['username' => 'old_handle']);

    $this->actingAs($admin);

    Livewire::test('pages::admin.users')
        ->set('search', 'old_handle')
        ->assertSee('old_handle')
        ->call('startEditing', $target->getKey())
        ->set('newUsername', 'New_Handle')
        ->call('saveUsername')
        ->assertHasNoErrors();

    expect($target->fresh()->username)->toBe('new_handle');

    $audit = AuditLog::query()->where('action', 'moderation.username_changed')->firstOrFail();

    expect($audit->meta['old'])->toBe('old_handle')
        ->and($audit->meta['new'])->toBe('new_handle');
});

it('warns, suspends and reinstates an account from the users page', function () {
    $admin = User::factory()->admin()->create();
    $target = moderationUserMember();

    $this->actingAs($admin);

    Livewire::test('pages::admin.users')->call('warn', $target->getKey());

    expect($target->fresh()->warned_at)->not->toBeNull();

    Livewire::test('pages::admin.users')->call('suspend', $target->getKey());

    expect($target->fresh()->isSuspended())->toBeTrue();

    Livewire::test('pages::admin.users')->call('reinstate', $target->getKey());

    expect($target->fresh()->isActive())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'moderation.reinstated')->exists())->toBeTrue();
});

it('logs out a suspended account on the next request', function () {
    $suspended = User::factory()->suspended()->onboarded()->create();

    $this->actingAs($suspended)
        ->get(route('home'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

it('refuses login for a banned account', function () {
    $banned = User::factory()->banned()->create([
        'username' => 'banned',
        'email' => 'banned@example.com',
        'password' => 'password',
    ]);

    Livewire::test('pages::login')
        ->set('username', 'banned')
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors('username');

    $this->assertGuest();
});

it('keeps suspended and banned members out of discovery', function () {
    $viewer = moderationUserMember();
    $viewer->profile->update(['interested_in' => Gender::Female]);

    $active = moderationUserMember();
    $active->profile->update(['gender' => Gender::Female]);

    $suspended = User::factory()->suspended()->onboarded()->create();
    $suspended->profile->update(['gender' => Gender::Female]);

    $banned = User::factory()->banned()->onboarded()->create();
    $banned->profile->update(['gender' => Gender::Female]);

    $ids = app(DiscoveryService::class)->page($viewer, [], 1, 20)['profiles']->pluck('id')->all();

    expect($ids)->toContain($active->getKey())
        ->and($ids)->not->toContain($suspended->getKey())
        ->and($ids)->not->toContain($banned->getKey());
});

it('keeps posts from inactive authors out of the feed', function () {
    $viewer = moderationUserMember();
    $active = moderationUserMember();
    $suspended = User::factory()->suspended()->onboarded()->create();

    $activePost = Post::factory()->by($active)->create();
    $suspendedPost = Post::factory()->by($suspended)->create();

    $ids = app(FeedService::class)->forYou($viewer, 1)['posts']->pluck('id')->all();

    expect($ids)->toContain($activePost->getKey())
        ->and($ids)->not->toContain($suspendedPost->getKey());
});

it('hides a suspended members profile from other members', function () {
    $viewer = moderationUserMember();
    $suspended = User::factory()->suspended()->onboarded()->create(['username' => 'gone_member']);

    $this->actingAs($viewer)
        ->get(route('profiles.show', 'gone_member'))
        ->assertNotFound();
});

it('lets admins fetch media that still needs review', function () {
    Storage::fake('local');

    $admin = User::factory()->admin()->create();
    $viewer = moderationUserMember();
    $owner = moderationUserMember();

    $media = Media::factory()->pending()->create([
        'user_id' => $owner->getKey(),
        'disk' => 'local',
        'path' => 'media/review.jpg',
    ]);

    Storage::disk('local')->put('media/review.jpg', 'image-bytes');

    $this->actingAs($viewer)
        ->get(route('media.show', $media))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('media.show', $media))
        ->assertOk();
});
