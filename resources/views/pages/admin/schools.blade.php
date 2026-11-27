<?php

use App\Livewire\AdminComponent;
use App\Models\School;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Illuminate\Support\Str;

new #[Layout('layouts::admin')] #[Title('Schools')] class extends AdminComponent
{
    public string $name = '';

    public string $state = '';

    public bool $active = true;

    public int $sortOrder = 0;

    public function create(AuditLogger $audit): void
    {
        $this->name = Str::squish($this->name);
        $this->state = Str::squish($this->state);

        $this->validate([
            'name' => ['required', 'string', 'max:255', 'unique:schools,name'],
            'state' => ['nullable', 'string', 'max:60'],
            'active' => ['boolean'],
            'sortOrder' => ['integer', 'min:0', 'max:9999'],
        ]);

        $school = School::create([
            'name' => $this->name,
            'state' => $this->state !== '' ? $this->state : null,
            'is_active' => $this->active,
            'sort_order' => $this->sortOrder,
        ]);

        $audit->record('school.created', $school, ['name' => $school->name]);

        $this->reset('name', 'state', 'active', 'sortOrder');

        $this->dispatch('toast', message: 'School added.');
    }

    public function toggle(int $schoolId, AuditLogger $audit): void
    {
        $school = School::query()->findOrFail($schoolId);

        $school->update(['is_active' => ! $school->is_active]);

        $audit->record('school.updated', $school, ['is_active' => $school->is_active]);
    }

    public function delete(int $schoolId, AuditLogger $audit): void
    {
        $school = School::query()->findOrFail($schoolId);

        $audit->record('school.deleted', $school, ['name' => $school->name]);

        $school->delete();

        $this->dispatch('toast', message: 'School removed.');
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Schools</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                Members pick a school during onboarding. Hide a school to remove it from the picker without losing existing profiles.
            </p>
        </div>

        <span class="chip chip-info">{{ \App\Models\School::query()->count() }} schools</span>
    </div>

    <form wire:submit="create" class="card mt-6 p-5 sm:p-6">
        <div class="grid gap-4 lg:grid-cols-[1fr_14rem_8rem_auto] lg:items-end">
            <x-ui.field name="name" label="School name" wire:model="name" placeholder="e.g. University of Lagos" required />

            <div>
                <label for="school-state" class="mb-1.5 block text-[13px] font-semibold text-ink">State</label>
                <select id="school-state" wire:model="state" class="field">
                    <option value="">Not set</option>
                    @foreach (config('profile.states') as $option)
                        <option value="{{ $option }}">{{ $option }}</option>
                    @endforeach
                </select>
                @error('state') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            </div>

            <x-ui.field name="sortOrder" label="Sort order" type="number" wire:model="sortOrder" min="0" max="9999" />

            <div class="flex items-center gap-4">
                <x-ui.toggle id="school-active" wire:model="active" label="Active" />

                <x-ui.button type="submit" class="sm:w-auto sm:px-6" wire:loading.attr="disabled" wire:target="create">
                    <span wire:loading.remove wire:target="create">Add school</span>
                    <span wire:loading wire:target="create">Saving&hellip;</span>
                </x-ui.button>
            </div>
        </div>
    </form>

    <div class="mt-6">
        @php($schools = \App\Models\School::query()->withCount('profiles')->orderBy('sort_order')->orderBy('name')->get())

        @if ($schools->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m12 3.5 9 4.5-9 4.5-9-4.5 9-4.5Z" />
                        <path d="M7 10.5V16c0 1.4 2.2 2.5 5 2.5s5-1.1 5-2.5v-5.5" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">No schools yet</h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    Add the universities members can choose from during onboarding.
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[14px]">
                        <thead class="bg-surface text-[12px] font-semibold uppercase tracking-widest text-muted">
                            <tr>
                                <th scope="col" class="px-5 py-3">School</th>
                                <th scope="col" class="px-5 py-3">State</th>
                                <th scope="col" class="px-5 py-3">Members</th>
                                <th scope="col" class="px-5 py-3">Status</th>
                                <th scope="col" class="px-5 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($schools as $school)
                                <tr>
                                    <td class="px-5 py-4">
                                        <p class="font-semibold text-ink">{{ $school->name }}</p>
                                        <p class="text-[12px] text-muted">Sort {{ $school->sort_order }}</p>
                                    </td>
                                    <td class="px-5 py-4 text-muted">{{ $school->state ?: '—' }}</td>
                                    <td class="px-5 py-4 text-muted">{{ $school->profiles_count }}</td>
                                    <td class="px-5 py-4">
                                        <span class="inline-flex items-center gap-1.5 text-[13px] font-medium {{ $school->is_active ? 'text-success' : 'text-muted' }}">
                                            <span class="size-2 rounded-pill {{ $school->is_active ? 'bg-success' : 'bg-muted' }}" aria-hidden="true"></span>
                                            {{ $school->is_active ? 'Active' : 'Hidden' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4">
                                        <div class="flex items-center justify-end gap-4">
                                            <button type="button" class="text-[13px] font-semibold text-brand-soft-ink" wire:click="toggle({{ $school->id }})">
                                                {{ $school->is_active ? 'Hide' : 'Show' }}
                                            </button>

                                            <button
                                                type="button"
                                                class="text-[13px] font-semibold text-danger"
                                                wire:click="delete({{ $school->id }})"
                                                wire:confirm="Remove {{ $school->name }}? Existing profiles will keep their details but lose the school."
                                            >
                                                Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
