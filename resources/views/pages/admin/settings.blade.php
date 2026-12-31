<?php

use App\Livewire\AdminComponent;
use App\Models\CampusEmailDomain;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts::admin')] #[Title('Settings')] class extends AdminComponent
{
    /**
     * @var array<string, mixed>
     */
    public array $form = [];

    public function mount(SettingsService $settings): void
    {
        foreach ($settings->all() as $key => $value) {
            $this->form[$key] = $value ?? '';
        }
    }

    public function save(SettingsService $settings, AuditLogger $audit): void
    {
        $definitions = config('settings.definitions');

        $rules = [];
        $attributes = [];

        foreach ($definitions as $key => $definition) {
            $rules["form.{$key}"] = $definition['rules'];
            $attributes["form.{$key}"] = $definition['label'];
        }

        $this->validate($rules, [], $attributes);

        if ((bool) ($this->form['campus_verification_enabled'] ?? false) && ! CampusEmailDomain::query()->active()->exists()) {
            $this->addError('form.campus_verification_enabled', 'Add at least one active campus domain before turning campus verification on.');

            return;
        }

        $before = $settings->all();
        $values = [];

        foreach ($definitions as $key => $definition) {
            $value = $this->form[$key] ?? null;

            if (($definition['nullable'] ?? false) && $value === '') {
                $value = null;
            }

            $values[$key] = $value;
        }

        $settings->setMany($values);
        $after = $settings->all();

        $changed = collect($after)
            ->filter(fn (mixed $value, string $key): bool => ($before[$key] ?? null) !== $value)
            ->keys()
            ->all();

        if ($changed !== []) {
            $audit->record('settings.updated', meta: ['keys' => $changed]);
        }

        $this->dispatch('toast', message: 'Settings saved.');
    }
};
?>

@php
    $definitions = config('settings.definitions');
    $groups = config('settings.groups');
@endphp

<form wire:submit="save" class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Settings</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                Everything priced or limited lives here. Changes apply immediately and are written to the audit log.
            </p>
        </div>

        <x-ui.button type="submit" class="sm:w-auto sm:px-6" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Save changes</span>
            <span wire:loading wire:target="save">Saving&hellip;</span>
        </x-ui.button>
    </div>

    @foreach ($groups as $groupKey => $group)
        @php
            $groupDefinitions = array_filter($definitions, fn (array $definition): bool => $definition['group'] === $groupKey);
        @endphp

        @if ($groupDefinitions !== [])
            <section class="card p-5 sm:p-6">
                <h2 class="text-[18px] font-semibold text-ink">{{ $group['label'] }}</h2>
                <p class="mt-1 text-[13px] leading-relaxed text-muted">{{ $group['description'] }}</p>

                <div class="mt-4 divide-y divide-line border-t border-line">
                    @foreach ($groupDefinitions as $key => $definition)
                        <div class="grid gap-3 py-4 sm:grid-cols-[1fr_16rem] sm:items-center sm:gap-6">
                            <div class="min-w-0">
                                <label for="setting-{{ $key }}" class="flex flex-wrap items-center gap-2 text-[15px] font-semibold text-ink">
                                    {{ $definition['label'] }}

                                    @if ($definition['placeholder'] ?? false)
                                        <span class="inline-flex h-6 items-center rounded-pill bg-brand-soft px-2 text-[11px] font-semibold text-brand-soft-ink">Placeholder</span>
                                    @endif
                                </label>

                                <p class="mt-1 text-[13px] leading-relaxed text-muted">{{ $definition['help'] }}</p>
                            </div>

                            <div>
                                @if ($definition['type'] === 'bool')
                                    <x-ui.toggle id="setting-{{ $key }}" wire:model="form.{{ $key }}" />
                                @else
                                    <input
                                        id="setting-{{ $key }}"
                                        type="{{ $definition['type'] === 'string' ? 'text' : 'number' }}"
                                        @if ($definition['type'] !== 'string') step="{{ $definition['type'] === 'float' ? '0.01' : '1' }}" min="0" @endif
                                        @if ($definition['type'] === 'string') maxlength="30" @endif
                                        @if ($definition['nullable'] ?? false) placeholder="Not set" @endif
                                        wire:model="form.{{ $key }}"
                                        class="field @error('form.'.$key) border-danger @enderror"
                                    >
                                @endif

                                @error('form.'.$key)
                                    <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach

    <p class="text-[13px] text-muted">
        Placeholder values are not decisions yet. Confirm them with the founder before launch.
    </p>
</form>
