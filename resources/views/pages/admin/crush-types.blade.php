<?php

use App\Livewire\AdminComponent;
use App\Models\CrushType;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts::admin')] #[Title('Crush types')] class extends AdminComponent
{
    /**
     * @var array<string, mixed>
     */
    public array $form = [
        'name' => '',
        'emoji' => '',
        'price_coins' => '',
        'recipient_coins' => '',
        'decline_placeholder' => '',
        'decline_suggestions' => '',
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
            'emoji' => '',
            'price_coins' => '',
            'recipient_coins' => '',
            'decline_placeholder' => "You're not my type",
            'decline_suggestions' => "Not my type\nWe're not a match\nNot looking right now",
            'is_active' => true,
            'sort_order' => (int) (CrushType::query()->max('sort_order') ?? 0) + 1,
        ];
        $this->showForm = true;
    }

    public function startEdit(int $typeId): void
    {
        $type = CrushType::query()->findOrFail($typeId);

        $this->resetValidation();

        $this->editingId = $type->id;
        $this->form = [
            'name' => $type->name,
            'emoji' => $type->emoji ?? '',
            'price_coins' => (string) $type->price_coins,
            'recipient_coins' => (string) $type->recipient_coins,
            'decline_placeholder' => $type->decline_placeholder ?? '',
            'decline_suggestions' => implode("\n", $type->decline_suggestions ?? []),
            'is_active' => $type->is_active,
            'sort_order' => $type->sort_order,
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
            'form.emoji' => ['nullable', 'string', 'max:16'],
            'form.price_coins' => ['required', 'integer', 'min:0', 'max:100000'],
            'form.recipient_coins' => ['required', 'integer', 'min:0', 'max:100000', 'lte:form.price_coins'],
            'form.decline_placeholder' => ['nullable', 'string', 'max:120'],
            'form.decline_suggestions' => ['nullable', 'string', 'max:1000'],
            'form.is_active' => ['boolean'],
            'form.sort_order' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [
            'form.recipient_coins.lte' => 'The recipient share cannot be more than the sender pays.',
        ]);

        $suggestions = collect(explode("\n", (string) ($validated['form']['decline_suggestions'] ?? '')))
            ->map(fn (string $suggestion): string => trim($suggestion))
            ->filter()
            ->unique()
            ->take(6)
            ->values()
            ->all();

        $attributes = [
            'name' => $validated['form']['name'],
            'emoji' => $validated['form']['emoji'] !== '' ? $validated['form']['emoji'] : null,
            'price_coins' => (int) $validated['form']['price_coins'],
            'recipient_coins' => (int) $validated['form']['recipient_coins'],
            'decline_placeholder' => $validated['form']['decline_placeholder'] !== '' ? $validated['form']['decline_placeholder'] : null,
            'decline_suggestions' => $suggestions,
            'is_active' => (bool) $validated['form']['is_active'],
            'sort_order' => (int) $validated['form']['sort_order'],
        ];

        if ($this->editingId !== null) {
            $type = CrushType::query()->findOrFail($this->editingId);
            $before = $type->only(array_keys($attributes));

            $type->update($attributes);

            $audit->record('crush_type.updated', $type, [
                'before' => $before,
                'after' => $attributes,
            ]);
        } else {
            $type = CrushType::create($attributes);

            $audit->record('crush_type.created', $type, ['after' => $attributes]);
        }

        $created = $type->wasRecentlyCreated;

        $this->showForm = false;
        $this->editingId = null;

        $this->dispatch('toast', message: $created ? 'Crush type created.' : 'Crush type saved.');
    }

    public function toggleActive(int $typeId, AuditLogger $audit): void
    {
        $type = CrushType::query()->findOrFail($typeId);

        $type->update(['is_active' => ! $type->is_active]);

        $audit->record('crush_type.updated', $type, ['is_active' => $type->is_active]);
    }

    public function delete(int $typeId, AuditLogger $audit): void
    {
        $type = CrushType::query()->findOrFail($typeId);

        if ($type->crushes()->exists()) {
            $this->dispatch('toast', message: 'This Crush type has history. Deactivate it instead.');

            return;
        }

        if ($this->editingId === $type->id) {
            $this->cancel();
        }

        $audit->record('crush_type.deleted', $type, [
            'name' => $type->name,
            'price_coins' => $type->price_coins,
            'recipient_coins' => $type->recipient_coins,
        ]);

        $type->delete();

        $this->dispatch('toast', message: 'Crush type deleted.');
    }
};
?>

@php($types = \App\Models\CrushType::query()->orderBy('sort_order')->orderBy('id')->get())

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Crush types</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                The affections members can send. Set what the sender pays, what the recipient earns, and the decline copy.
            </p>
        </div>

        @unless ($showForm)
            <x-ui.button type="button" class="sm:w-auto sm:px-6" wire:click="startCreate">
                New Crush type
            </x-ui.button>
        @endunless
    </div>

    @if ($showForm)
        <form wire:submit="save" class="card mt-6 p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-[18px] font-semibold text-ink">{{ $editingId === null ? 'New Crush type' : 'Edit Crush type' }}</h2>
                    <p class="mt-1 text-[13px] text-muted">Coins are integers. The platform keeps the difference between the two amounts.</p>
                </div>

                <button type="button" class="chip" wire:click="cancel">Cancel</button>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="crush-name" class="mb-1.5 block text-[13px] font-semibold text-ink">Name</label>
                    <input id="crush-name" type="text" wire:model="form.name" maxlength="60" class="field @error('form.name') border-danger @enderror">
                    @error('form.name') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="crush-emoji" class="mb-1.5 block text-[13px] font-semibold text-ink">Emoji</label>
                    <input id="crush-emoji" type="text" wire:model="form.emoji" maxlength="16" class="field @error('form.emoji') border-danger @enderror" placeholder="🌹">
                    @error('form.emoji') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="crush-price" class="mb-1.5 block text-[13px] font-semibold text-ink">Sender pays</label>
                    <input id="crush-price" type="number" min="0" step="1" wire:model="form.price_coins" class="field @error('form.price_coins') border-danger @enderror">
                    @error('form.price_coins') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="crush-recipient" class="mb-1.5 block text-[13px] font-semibold text-ink">Recipient earns</label>
                    <input id="crush-recipient" type="number" min="0" step="1" wire:model="form.recipient_coins" class="field @error('form.recipient_coins') border-danger @enderror">
                    @error('form.recipient_coins') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="crush-placeholder" class="mb-1.5 block text-[13px] font-semibold text-ink">Decline placeholder</label>
                    <input id="crush-placeholder" type="text" wire:model="form.decline_placeholder" maxlength="120" class="field @error('form.decline_placeholder') border-danger @enderror" placeholder="You're not my type">
                    @error('form.decline_placeholder') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="crush-suggestions" class="mb-1.5 block text-[13px] font-semibold text-ink">Decline suggestions</label>
                    <textarea id="crush-suggestions" wire:model="form.decline_suggestions" rows="4" class="field field-area @error('form.decline_suggestions') border-danger @enderror" placeholder="One suggestion per line"></textarea>
                    <p class="mt-1 text-[12px] text-muted">One per line, up to six. These become tappable chips on the decline sheet.</p>
                    @error('form.decline_suggestions') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="crush-sort" class="mb-1.5 block text-[13px] font-semibold text-ink">Sort order</label>
                    <input id="crush-sort" type="number" min="0" step="1" wire:model="form.sort_order" class="field @error('form.sort_order') border-danger @enderror">
                    @error('form.sort_order') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="flex items-center justify-between rounded-tile bg-surface px-4 py-3">
                    <div>
                        <p class="text-[14px] font-semibold text-ink">Active</p>
                        <p class="text-[12px] text-muted">Only active types can be sent.</p>
                    </div>

                    <x-ui.toggle wire:model="form.is_active" aria-label="Active" />
                </div>
            </div>

            <div class="mt-5 flex justify-end">
                <x-ui.button type="submit" class="sm:w-auto sm:px-6" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ $editingId === null ? 'Create type' : 'Save type' }}</span>
                    <span wire:loading wire:target="save">Saving&hellip;</span>
                </x-ui.button>
            </div>
        </form>
    @endif

    @if ($types->isEmpty())
        <div class="card mt-6 px-6 py-14 text-center">
            <h2 class="text-[18px] font-semibold text-ink">No Crush types yet</h2>
            <p class="mt-2 text-[14px] text-muted">Members cannot send Crushes until at least one type is active.</p>
        </div>
    @else
        <div class="mt-6 space-y-3">
            @foreach ($types as $type)
                <div class="card p-5" wire:key="crush-type-{{ $type->getKey() }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-[24px]" aria-hidden="true">
                                {{ $type->emoji ?: '💗' }}
                            </span>

                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-[17px] font-semibold text-ink">{{ $type->name }}</h2>
                                    <span @class(['chip', 'chip-on' => $type->is_active])>{{ $type->is_active ? 'Active' : 'Inactive' }}</span>
                                </div>

                                <p class="mt-1 text-[13px] text-muted">
                                    Sender pays <span class="font-semibold text-ink">{{ number_format($type->price_coins) }}</span> coins &middot;
                                    recipient earns <span class="font-semibold text-success">{{ number_format($type->recipient_coins) }}</span> &middot;
                                    platform keeps <span class="font-semibold text-ink">{{ number_format($type->platformCoins()) }}</span>
                                </p>

                                <p class="mt-1 text-[12px] text-muted">Decline placeholder: “{{ $type->decline_placeholder ?: '—' }}”</p>

                                @if (count($type->decline_suggestions ?? []) > 0)
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach ($type->decline_suggestions as $suggestion)
                                            <span class="chip text-[11px]">{{ $suggestion }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="button" class="chip" wire:click="toggleActive({{ $type->getKey() }})">
                                {{ $type->is_active ? 'Deactivate' : 'Activate' }}
                            </button>

                            <button type="button" class="chip" wire:click="startEdit({{ $type->getKey() }})">Edit</button>

                            <button
                                type="button"
                                class="chip text-danger"
                                wire:click="delete({{ $type->getKey() }})"
                                wire:confirm="Delete {{ $type->name }}? Types with history can only be deactivated."
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
