<?php

use App\Livewire\AdminComponent;
use App\Models\CampusEmailDomain;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts::admin')] #[Title('Campus domains')] class extends AdminComponent
{
    /**
     * @var array<string, mixed>
     */
    public array $form = [
        'domain' => '',
        'institution_name' => '',
        'is_active' => true,
    ];

    public ?int $editingId = null;

    public bool $showForm = false;

    public function startCreate(): void
    {
        $this->resetValidation();

        $this->editingId = null;
        $this->form = [
            'domain' => '',
            'institution_name' => '',
            'is_active' => true,
        ];
        $this->showForm = true;
    }

    public function startEdit(int $domainId): void
    {
        $domain = CampusEmailDomain::query()->findOrFail($domainId);

        $this->resetValidation();

        $this->editingId = $domain->id;
        $this->form = [
            'domain' => $domain->domain,
            'institution_name' => $domain->institution_name,
            'is_active' => $domain->is_active,
        ];
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetValidation();
    }

    public function save(AuditLogger $audit): void
    {
        $this->form['domain'] = $this->normalizeDomain((string) $this->form['domain']);

        $validated = $this->validate([
            'form.domain' => [
                'required',
                'string',
                'max:120',
                'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/',
                'ends_with:.edu.ng',
                Rule::unique('campus_email_domains', 'domain')->ignore($this->editingId),
            ],
            'form.institution_name' => ['required', 'string', 'max:160'],
            'form.is_active' => ['boolean'],
        ], [
            'form.domain.ends_with' => 'Campus domains must end in .edu.ng.',
            'form.domain.regex' => 'Enter a domain such as bouesti.edu.ng.',
            'form.domain.unique' => 'That domain is already on the list.',
        ]);

        $attributes = [
            'domain' => $validated['form']['domain'],
            'institution_name' => $validated['form']['institution_name'],
            'is_active' => (bool) $validated['form']['is_active'],
        ];

        if ($this->editingId !== null) {
            $domain = CampusEmailDomain::query()->findOrFail($this->editingId);
            $before = $domain->only(array_keys($attributes));

            $domain->update($attributes);

            $audit->record('campus_domain.updated', $domain, [
                'before' => $before,
                'after' => $attributes,
            ]);
        } else {
            $domain = CampusEmailDomain::create($attributes);

            $audit->record('campus_domain.created', $domain, ['after' => $attributes]);
        }

        $created = $domain->wasRecentlyCreated;

        $this->showForm = false;
        $this->editingId = null;
        $this->resetValidation();

        $this->dispatch('toast', message: $created ? 'Campus domain added.' : 'Campus domain saved.');
    }

    public function toggleActive(int $domainId, AuditLogger $audit): void
    {
        $domain = CampusEmailDomain::query()->findOrFail($domainId);

        $domain->update(['is_active' => ! $domain->is_active]);

        $audit->record('campus_domain.updated', $domain, ['is_active' => $domain->is_active]);
    }

    public function delete(int $domainId, AuditLogger $audit): void
    {
        $domain = CampusEmailDomain::query()->findOrFail($domainId);

        if (User::query()->where('campus_email_domain', $domain->domain)->exists()) {
            $this->dispatch('toast', message: 'This domain has verified members. Deactivate it instead.');

            return;
        }

        if ($this->editingId === $domain->id) {
            $this->cancel();
        }

        $audit->record('campus_domain.deleted', $domain, [
            'domain' => $domain->domain,
            'institution_name' => $domain->institution_name,
        ]);

        $domain->delete();

        $this->dispatch('toast', message: 'Campus domain deleted.');
    }

    private function normalizeDomain(string $domain): string
    {
        $domain = mb_strtolower(trim($domain));

        return str($domain)->contains('@')
            ? str($domain)->after('@')->value()
            : $domain;
    }
};
?>

@php
    $domains = \App\Models\CampusEmailDomain::query()->orderBy('institution_name')->orderBy('domain')->get();
    $counts = \App\Models\User::query()
        ->whereNotNull('campus_email_domain')
        ->selectRaw('campus_email_domain, count(*) as total')
        ->groupBy('campus_email_domain')
        ->pluck('total', 'campus_email_domain');
    $verificationEnabled = (bool) app(\App\Services\SettingsService::class)->get('campus_verification_enabled');
@endphp

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Campus domains</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                Institutional domains accepted by the campus email sheet. All domains must end in <span class="font-semibold text-ink">.edu.ng</span>.
            </p>
        </div>

        @unless ($showForm)
            <x-ui.button type="button" class="sm:w-auto sm:px-6" wire:click="startCreate">
                New domain
            </x-ui.button>
        @endunless
    </div>

    @unless ($verificationEnabled)
        <div class="mt-4 rounded-tile bg-brand-soft/60 p-4 text-[14px] leading-relaxed text-brand-soft-ink">
            Campus verification is currently <span class="font-semibold">off</span>. Members will not see the sheet or any verification UI until it is enabled in Settings.
        </div>
    @endunless

    @if ($showForm)
        <form wire:submit="save" class="card mt-6 p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-[18px] font-semibold text-ink">{{ $editingId === null ? 'New campus domain' : 'Edit campus domain' }}</h2>
                    <p class="mt-1 text-[13px] text-muted">Use the institution’s student email domain, for example <span class="font-medium text-ink">bouesti.edu.ng</span>.</p>
                </div>

                <button type="button" class="chip" wire:click="cancel">Cancel</button>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="campus-domain" class="mb-1.5 block text-[13px] font-semibold text-ink">Domain</label>
                    <input id="campus-domain" type="text" wire:model="form.domain" maxlength="120" class="field @error('form.domain') border-danger @enderror" placeholder="bouesti.edu.ng" autocapitalize="none" spellcheck="false">
                    @error('form.domain') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="campus-institution" class="mb-1.5 block text-[13px] font-semibold text-ink">Institution</label>
                    <input id="campus-institution" type="text" wire:model="form.institution_name" maxlength="160" class="field @error('form.institution_name') border-danger @enderror" placeholder="Bamidele Olumilua University of Education, Science and Technology">
                    @error('form.institution_name') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="flex items-center justify-between rounded-tile bg-surface px-4 py-3 sm:col-span-2">
                    <div>
                        <p class="text-[14px] font-semibold text-ink">Active</p>
                        <p class="text-[12px] text-muted">Only active domains can receive a campus code.</p>
                    </div>

                    <x-ui.toggle wire:model="form.is_active" aria-label="Active" />
                </div>
            </div>

            <div class="mt-5 flex justify-end">
                <x-ui.button type="submit" class="sm:w-auto sm:px-6" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ $editingId === null ? 'Add domain' : 'Save domain' }}</span>
                    <span wire:loading wire:target="save">Saving&hellip;</span>
                </x-ui.button>
            </div>
        </form>
    @endif

    @if ($domains->isEmpty())
        <div class="card mt-6 px-6 py-14 text-center">
            <div class="mx-auto grid size-16 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 9h18M5 9v9a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9M8 9V6a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v3" />
                </svg>
            </div>

            <h2 class="mt-4 text-[18px] font-semibold text-ink">No campus domains yet</h2>
            <p class="mt-2 text-[14px] leading-relaxed text-muted">Add at least one .edu.ng domain before enabling campus verification.</p>
        </div>
    @else
        <div class="card mt-6 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="admin-table min-w-[48rem]">
                    <thead>
                        <tr>
                            <th>Domain</th>
                            <th>Institution</th>
                            <th>Verified members</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($domains as $domain)
                            <tr>
                                <td class="whitespace-nowrap font-semibold text-ink">{{ $domain->domain }}</td>
                                <td class="text-[14px] text-ink">{{ $domain->institution_name }}</td>
                                <td class="text-[14px] text-muted">{{ number_format((int) ($counts[$domain->domain] ?? 0)) }}</td>
                                <td>
                                    <span @class(['chip', 'chip-on' => $domain->is_active])>{{ $domain->is_active ? 'Active' : 'Inactive' }}</span>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" class="chip" wire:click="toggleActive({{ $domain->getKey() }})">{{ $domain->is_active ? 'Deactivate' : 'Activate' }}</button>
                                        <button type="button" class="chip" wire:click="startEdit({{ $domain->getKey() }})">Edit</button>
                                        <button type="button" class="chip text-danger" wire:click="delete({{ $domain->getKey() }})" wire:confirm="Delete {{ $domain->domain }}? Domains with verified members can only be deactivated.">Delete</button>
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
