<?php

use App\Livewire\AdminComponent;
use App\Models\Plan;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts::admin')] #[Title('Plans')] class extends AdminComponent
{
    /**
     * @var array<string, mixed>
     */
    public array $form = [
        'name' => '',
        'coins' => '',
        'price' => '',
        'one_time_only' => false,
        'is_active' => true,
        'sort_order' => 0,
    ];

    public ?int $editingId = null;

    public bool $showForm = false;

    public function startCreate(): void
    {
        $this->resetValidation();

        $this->editingId = null;
        $this->form = [
            'name' => '',
            'coins' => '',
            'price' => '',
            'one_time_only' => false,
            'is_active' => true,
            'sort_order' => (int) (Plan::query()->max('sort_order') ?? 0) + 1,
        ];
        $this->showForm = true;
    }

    public function startEdit(int $planId): void
    {
        $plan = Plan::query()->findOrFail($planId);

        $this->resetValidation();

        $this->editingId = $plan->id;
        $this->form = [
            'name' => $plan->name,
            'coins' => (string) $plan->coins,
            'price' => number_format($plan->price_kobo / 100, 2, '.', ''),
            'one_time_only' => $plan->one_time_only,
            'is_active' => $plan->is_active,
            'sort_order' => $plan->sort_order,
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
        $validated = $this->validate([
            'form.name' => ['required', 'string', 'max:60'],
            'form.coins' => ['required', 'integer', 'min:1', 'max:1000000'],
            'form.price' => ['required', 'numeric', 'min:0'],
            'form.one_time_only' => ['boolean'],
            'form.is_active' => ['boolean'],
            'form.sort_order' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        $attributes = [
            'name' => $validated['form']['name'],
            'coins' => (int) $validated['form']['coins'],
            'price_kobo' => (int) round(((float) $validated['form']['price']) * 100),
            'one_time_only' => (bool) $validated['form']['one_time_only'],
            'is_active' => (bool) $validated['form']['is_active'],
            'sort_order' => (int) $validated['form']['sort_order'],
        ];

        if ($this->editingId !== null) {
            $plan = Plan::query()->findOrFail($this->editingId);
            $before = $plan->only(array_keys($attributes));

            $plan->update($attributes);

            $audit->record('plan.updated', $plan, [
                'before' => $before,
                'after' => $attributes,
            ]);
        } else {
            $plan = Plan::create($attributes);

            $audit->record('plan.created', $plan, ['after' => $attributes]);
        }

        $created = $plan->wasRecentlyCreated;

        $this->showForm = false;
        $this->editingId = null;

        $this->dispatch('toast', message: $created ? 'Plan created.' : 'Plan saved.');
    }

    public function toggleActive(int $planId, AuditLogger $audit): void
    {
        $plan = Plan::query()->findOrFail($planId);

        $plan->update(['is_active' => ! $plan->is_active]);

        $audit->record('plan.updated', $plan, ['is_active' => $plan->is_active]);
    }

    public function delete(int $planId, AuditLogger $audit): void
    {
        $plan = Plan::query()->findOrFail($planId);

        if ($this->editingId === $plan->id) {
            $this->cancel();
        }

        $audit->record('plan.deleted', $plan, [
            'name' => $plan->name,
            'coins' => $plan->coins,
        ]);

        $plan->delete();

        $this->dispatch('toast', message: 'Plan deleted.');
    }
};
?>

@php($plans = \App\Models\Plan::query()->orderBy('sort_order')->orderBy('id')->get())

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Plans</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                Coin bundles members can buy. The Starter plan can only be bought once per member.
            </p>
        </div>

        @unless ($showForm)
            <x-ui.button type="button" class="sm:w-auto sm:px-6" wire:click="startCreate">
                New plan
            </x-ui.button>
        @endunless
    </div>

    @if ($showForm)
        <form wire:submit="save" class="card mt-6 p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-[18px] font-semibold text-ink">{{ $editingId === null ? 'New plan' : 'Edit plan' }}</h2>
                    <p class="mt-1 text-[13px] text-muted">Prices are entered in naira and stored as kobo.</p>
                </div>

                <button type="button" class="chip" wire:click="cancel">Cancel</button>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="plan-name" class="mb-1.5 block text-[13px] font-semibold text-ink">Name</label>
                    <input id="plan-name" type="text" wire:model="form.name" maxlength="60" class="field @error('form.name') border-danger @enderror">
                    @error('form.name') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="plan-coins" class="mb-1.5 block text-[13px] font-semibold text-ink">Coins</label>
                    <input id="plan-coins" type="number" min="1" step="1" wire:model="form.coins" class="field @error('form.coins') border-danger @enderror">
                    @error('form.coins') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="plan-price" class="mb-1.5 block text-[13px] font-semibold text-ink">Price</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-[15px] text-muted">₦</span>
                        <input id="plan-price" type="number" min="0" step="0.01" wire:model="form.price" class="field pl-8 @error('form.price') border-danger @enderror">
                    </div>
                    @error('form.price') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="plan-sort" class="mb-1.5 block text-[13px] font-semibold text-ink">Sort order</label>
                    <input id="plan-sort" type="number" min="0" step="1" wire:model="form.sort_order" class="field @error('form.sort_order') border-danger @enderror">
                    @error('form.sort_order') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap items-center gap-6 sm:pt-6">
                    <x-ui.toggle id="plan-one-time" wire:model="form.one_time_only" label="One-time only" />
                    <x-ui.toggle id="plan-active" wire:model="form.is_active" label="Visible to members" />
                </div>
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3 border-t border-line pt-5">
                <x-ui.button type="submit" class="sm:w-auto sm:px-6" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ $editingId === null ? 'Create plan' : 'Save plan' }}</span>
                    <span wire:loading wire:target="save">Saving&hellip;</span>
                </x-ui.button>

                <button type="button" class="chip" wire:click="cancel">Discard</button>
            </div>
        </form>
    @endif

    <div class="mt-6">
        @if ($plans->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="8.5" />
                        <path d="M14.5 9.2a3 3 0 0 0-5 1.3c0 3 5 1.5 5 4.3a3 3 0 0 1-5 1.3M12 7.5v9" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">No plans yet</h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">Add the first coin bundle members can buy.</p>

                <x-ui.button type="button" class="mt-6 sm:w-auto sm:px-6" wire:click="startCreate">New plan</x-ui.button>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="admin-table min-w-[46rem]">
                        <thead>
                            <tr>
                                <th>Plan</th>
                                <th>Coins</th>
                                <th>Price</th>
                                <th>Rules</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($plans as $plan)
                                <tr>
                                    <td>
                                        <p class="font-semibold text-ink">{{ $plan->name }}</p>
                                        <p class="text-[12px] text-muted">Order {{ $plan->sort_order }}</p>
                                    </td>
                                    <td>{{ number_format($plan->coins) }}</td>
                                    <td><x-naira :kobo="$plan->price_kobo" /></td>
                                    <td>
                                        @if ($plan->one_time_only)
                                            <span class="inline-flex h-7 items-center rounded-pill bg-brand-soft px-2.5 text-[11px] font-semibold text-brand-soft-ink">One-time</span>
                                        @else
                                            <span class="text-[13px] text-muted">Repeatable</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="inline-flex items-center gap-1.5 text-[13px] font-medium {{ $plan->is_active ? 'text-success' : 'text-muted' }}">
                                            <span class="size-2 rounded-pill {{ $plan->is_active ? 'bg-success' : 'bg-muted' }}" aria-hidden="true"></span>
                                            {{ $plan->is_active ? 'Active' : 'Hidden' }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="flex items-center justify-end gap-3">
                                            <button type="button" class="text-[13px] font-semibold text-brand-soft-ink" wire:click="startEdit({{ $plan->id }})">
                                                Edit
                                            </button>

                                            <button type="button" class="text-[13px] font-semibold text-muted hover:text-ink" wire:click="toggleActive({{ $plan->id }})">
                                                {{ $plan->is_active ? 'Hide' : 'Show' }}
                                            </button>

                                            <button
                                                type="button"
                                                class="text-[13px] font-semibold text-danger"
                                                wire:click="delete({{ $plan->id }})"
                                                wire:confirm="Delete this plan? This cannot be undone."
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
