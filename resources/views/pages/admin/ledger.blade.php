<?php

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Livewire\AdminComponent;
use App\Models\WalletEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Ledger')] class extends AdminComponent
{
    use WithPagination;

    public string $search = '';

    public string $type = '';

    public string $bucket = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedBucket(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, WalletEntry>
     */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return WalletEntry::query()
            ->with(['wallet.user', 'counterpartyWallet.user'])
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('idempotency_key', 'like', $term)
                        ->orWhereHas('wallet.user', function ($query) use ($term): void {
                            $query->where('username', 'like', $term)
                                ->orWhere('email', 'like', $term);
                        });
                });
            })
            ->when($this->type !== '', fn ($query) => $query->where('type', $this->type))
            ->when($this->bucket !== '', fn ($query) => $query->where('bucket', $this->bucket))
            ->latest('id')
            ->paginate(25);
    }

    #[Computed]
    public function entryCount(): int
    {
        return WalletEntry::query()->count();
    }

    /**
     * @return array<int, WalletEntryType>
     */
    public function types(): array
    {
        return WalletEntryType::cases();
    }

    /**
     * @return array<int, WalletBucket>
     */
    public function buckets(): array
    {
        return WalletBucket::cases();
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Ledger</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                Every coin movement, newest first. Entries are append-only and are never edited or deleted.
            </p>
        </div>

        <span class="chip chip-info">{{ number_format($this->entryCount) }} entries</span>
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
        <div class="w-full sm:min-w-0 sm:flex-1">
            <label for="ledger-search" class="sr-only">Search the ledger</label>

            <input
                id="ledger-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                class="field"
                placeholder="Search username, email or idempotency key"
                autocomplete="off"
            >
        </div>

        <div>
            <label for="ledger-type" class="sr-only">Type</label>

            <select id="ledger-type" wire:model.live="type" class="field w-52">
                <option value="">All types</option>

                @foreach ($this->types() as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="ledger-bucket" class="sr-only">Bucket</label>

            <select id="ledger-bucket" wire:model.live="bucket" class="field w-40">
                <option value="">All buckets</option>

                @foreach ($this->buckets() as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="mt-4">
        @php($entries = $this->entries)

        @if ($entries->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-coin-soft text-coin-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="8.5" />
                        <path d="M14.5 9.2a3 3 0 0 0-5 1.3c0 3 5 1.5 5 4.3a3 3 0 0 1-5 1.3M12 7.5v9" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">
                    {{ trim($search) === '' && $type === '' && $bucket === '' ? 'No ledger entries yet' : 'No matching entries' }}
                </h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    {{ trim($search) === '' && $type === '' && $bucket === '' ? 'Purchases, Crushes, messages and payouts will appear here as coins move.' : 'Try another search, type or bucket.' }}
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="admin-table min-w-[64rem]">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Member</th>
                                <th>Type</th>
                                <th>Bucket</th>
                                <th class="text-right">Amount</th>
                                <th>After (P / E)</th>
                                <th>Entry key</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($entries as $entry)
                                @php($member = $entry->wallet?->user)
                                @php($after = $entry->balances_after ?? [])

                                <tr class="align-top">
                                    <td class="whitespace-nowrap text-[13px] text-muted">
                                        {{ $entry->created_at?->format('M j, Y H:i') ?? '—' }}
                                    </td>
                                    <td>
                                        @if ($member !== null)
                                            <p class="font-semibold text-ink">&#64;{{ $member->username }}</p>
                                            <p class="text-[12px] text-muted">{{ $member->email }}</p>
                                        @elseif ($entry->wallet?->isPlatform())
                                            <p class="font-semibold text-ink">Platform</p>
                                            <p class="text-[12px] text-muted">System wallet</p>
                                        @else
                                            <span class="text-[13px] text-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="inline-flex h-7 items-center rounded-pill bg-brand-soft px-2.5 text-[11px] font-semibold text-brand-soft-ink">
                                            {{ $entry->type->label() }}
                                        </span>
                                    </td>
                                    <td class="text-[13px] text-muted">{{ $entry->bucket->label() }}</td>
                                    <td class="whitespace-nowrap text-right">
                                        <span @class([
                                            'text-[14px] font-semibold',
                                            'text-success' => $entry->amount > 0,
                                            'text-danger' => $entry->amount < 0,
                                            'text-muted' => $entry->amount === 0,
                                        ])>
                                            {{ $entry->amount > 0 ? '+' : '' }}{{ number_format($entry->amount) }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap text-[13px] text-muted">
                                        {{ number_format($after['purchased'] ?? 0) }} / {{ number_format($after['earned'] ?? 0) }}
                                    </td>
                                    <td>
                                        <span class="block max-w-[24ch] truncate text-[12px] text-muted" title="{{ $entry->idempotency_key }}">
                                            {{ $entry->idempotency_key }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                {{ $entries->links() }}
            </div>
        @endif
    </div>
</div>
