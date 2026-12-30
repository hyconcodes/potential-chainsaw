<?php

use App\Livewire\AdminComponent;
use App\Models\Avatar;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithFileUploads;

new #[Layout('layouts::admin')] #[Title('Avatars')] class extends AdminComponent
{
    use WithFileUploads;

    public $photo;

    public string $gender = 'female';

    public bool $active = true;

    public function storeAvatar(SettingsService $settings, AuditLogger $audit): void
    {
        $maxKilobytes = max(1, (int) $settings->get('max_photo_mb')) * 1024;

        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKilobytes],
            'gender' => ['required', 'in:male,female'],
            'active' => ['boolean'],
        ]);

        $disk = config('filesystems.avatar_disk', 'public');
        $path = $this->photo->store('avatars', $disk);

        $avatar = Avatar::create([
            'disk' => $disk,
            'path' => $path,
            'gender' => $this->gender,
            'is_active' => $this->active,
        ]);

        $audit->record('avatar.uploaded', $avatar, ['gender' => $avatar->gender->value]);

        $this->reset('photo');

        $this->dispatch('toast', message: 'Avatar added.');
    }

    public function toggle(int $avatarId, AuditLogger $audit): void
    {
        $avatar = Avatar::query()->findOrFail($avatarId);

        $avatar->update(['is_active' => ! $avatar->is_active]);

        $audit->record('avatar.updated', $avatar, ['is_active' => $avatar->is_active]);
    }

    public function delete(int $avatarId, AuditLogger $audit): void
    {
        $avatar = Avatar::query()->findOrFail($avatarId);

        Storage::disk($avatar->disk)->delete($avatar->path);

        $audit->record('avatar.deleted', $avatar, [
            'gender' => $avatar->gender->value,
            'path' => $avatar->path,
        ]);

        $avatar->delete();

        $this->dispatch('toast', message: 'Avatar removed.');
    }
};
?>

@php($avatars = \App\Models\Avatar::query()->orderBy('gender')->latest('id')->get())

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Avatars</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                Private members pick one of these during onboarding. Upload a set for each gender.
            </p>
        </div>

        <span class="chip chip-info">Public assets</span>
    </div>

    <form wire:submit="storeAvatar" class="card mt-6 p-5 sm:p-6">
        <div class="grid gap-4 lg:grid-cols-[1fr_14rem_auto] lg:items-end">
            <div>
                <label for="avatar-photo" class="mb-1.5 block text-[13px] font-semibold text-ink">Image</label>

                <label
                    for="avatar-photo"
                    class="flex h-[52px] cursor-pointer items-center justify-between gap-3 rounded-pill border border-line bg-surface px-5 text-[15px] text-muted transition hover:border-accent"
                >
                    <span class="truncate">{{ $photo ? $photo->getClientOriginalName() : 'Choose a JPG, PNG or WebP' }}</span>
                    <span class="chip shrink-0">Browse</span>
                </label>

                <input id="avatar-photo" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp" class="sr-only">

                @error('photo')
                    <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p>
                @enderror

                <p class="mt-1.5 text-[12px] text-muted" wire:loading wire:target="photo">Uploading&hellip;</p>
            </div>

            <div>
                <label for="avatar-gender" class="mb-1.5 block text-[13px] font-semibold text-ink">Gender</label>
                <select id="avatar-gender" wire:model="gender" class="field">
                    @foreach (\App\Enums\Gender::cases() as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </select>
                @error('gender') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            </div>

            <div class="flex items-center gap-4">
                <x-ui.toggle id="avatar-active" wire:model="active" label="Active" />

                <x-ui.button type="submit" class="sm:w-auto sm:px-6" wire:loading.attr="disabled" wire:target="storeAvatar,photo">
                    <span wire:loading.remove wire:target="storeAvatar">Add avatar</span>
                    <span wire:loading wire:target="storeAvatar">Saving&hellip;</span>
                </x-ui.button>
            </div>
        </div>
    </form>

    <div class="mt-6">
        @if ($avatars->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3.5" y="4.5" width="17" height="15" rx="3" />
                        <circle cx="9" cy="10" r="1.75" />
                        <path d="m5 17 4.5-4.5 3.5 3.5 2.5-2.5L20 17" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">No avatars yet</h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    Upload a few per gender as fallback avatars when a member has no profile photo.
                </p>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($avatars as $avatar)
                    <article class="card overflow-hidden">
                        <div class="aspect-square bg-chip">
                            <img src="{{ $avatar->url() }}" alt="" class="size-full object-cover" loading="lazy">
                        </div>

                        <div class="space-y-3 p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="chip">{{ $avatar->gender->label() }}</span>

                                <span class="inline-flex items-center gap-1.5 text-[13px] font-medium {{ $avatar->is_active ? 'text-success' : 'text-muted' }}">
                                    <span class="size-2 rounded-pill {{ $avatar->is_active ? 'bg-success' : 'bg-muted' }}" aria-hidden="true"></span>
                                    {{ $avatar->is_active ? 'Active' : 'Hidden' }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between gap-2">
                                <button type="button" class="text-[13px] font-semibold text-brand-soft-ink" wire:click="toggle({{ $avatar->id }})">
                                    {{ $avatar->is_active ? 'Deactivate' : 'Activate' }}
                                </button>

                                <button
                                    type="button"
                                    class="text-[13px] font-semibold text-danger"
                                    wire:click="delete({{ $avatar->id }})"
                                    wire:confirm="Remove this avatar? It will disappear from profiles that use it as a fallback."
                                >
                                    Delete
                                </button>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</div>
