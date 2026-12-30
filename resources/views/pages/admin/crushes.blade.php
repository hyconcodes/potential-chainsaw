<?php

use App\Enums\CrushStatus;
use App\Livewire\AdminComponent;
use App\Models\Crush;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Crushes')] class extends AdminComponent
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Crush>
     */
    #[Computed]
    public function crushes(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return Crush::query()
            ->with(['sender', 'recipient'])
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->whereHas('sender', function ($query) use ($term): void {
                        $query->where('username', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    })->orWhereHas('recipient', function ($query) use ($term): void {
                        $query->where('username', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    })->orWhere('type_name', 'like', $term);
                });
            })
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->latest('id')
            ->paginate(25);
    }

    /**
     * @return array{count: int, pending: int, accepted: int, declined: int, charged: int, paid: int, platform: int}
     */
    #[Computed]
    public function summary(): array
    {
        return [
            'count' => Crush::query()->count(),
            'pending' => Crush::query()->where('status', CrushStatus::Pending)->count(),
            'accepted' => Crush::query()->where('status', CrushStatus::Accepted)->count(),
            'declined' => Crush::query()->where('status', CrushStatus::Declined)->count(),
            'charged' => (int) Crush::query()->sum('price_coins'),
            'paid' => (int) Crush::query()->where('status', CrushStatus::Accepted)->sum('recipient_coins'),
            'platform' => (int) Crush::query()->sum('price_coins')
                - (int) Crush::query()->where('status', CrushStatus::Accepted)->sum('recipient_coins'),
        ];
    }

    /**
     * @return array<int, CrushStatus>
     */
    public function statuses(): array
    {
        return CrushStatus::cases();
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Crushes</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                Every sent Crush, what the sender paid, what the recipient earned, and what the platform kept.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <span class="chip chip-info">{{ number_format($this->summary['count']) }} sent</span>
            <span class="chip">{{ number_format($this->summary['pending']) }} pending</span>
            <span class="chip">{{ number_format($this->summary['accepted']) }} accepted</span>
            <span class="chip">{{ number_format($this->summary['declined']) }} declined</span>
        </div>
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
        <div class="w-full sm:min-w-0 sm:flex-1">
            <label for="crush-search" class="sr-only">Search Crushes</label>

            <input
                id="crush-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                class="field"
                placeholder="Search sender, recipient or Crush type"
                autocomplete="off"
            >
        </div>

        <div>
            <label for="crush-status" class="sr-only">Status</label>

            <select id="crush-status" wire:model.live="status" class="field w-48">
                <option value="">All statuses</option>

                @foreach ($this->statuses() as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap gap-2 text-[13px]">
        <span class="chip">{{ number_format($this->summary['charged']) }} coins charged</span>
        <span class="chip bg-success/10 text-success">{{ number_format($this->summary['paid']) }} coins paid to recipients</span>
        <span class="chip">{{ number_format($this->summary['platform']) }} coins kept by platform</span>
    </div>

    <div class="mt-4">
        @php($crushes = $this->crushes)

        @if ($crushes->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 20s-7-4.4-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.6 12 20 12 20Z" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">
                    {{ trim($search) === '' && $status === '' ? 'No Crushes yet' : 'No matching Crushes' }}
                </h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    {{ trim($search) === '' && $status === '' ? 'Sent Crushes will appear here with the coins charged and paid.' : 'Try another name, email, type or status.' }}
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="admin-table min-w-[72rem]">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Sender</th>
                                <th>Recipient</th>
                                <th>Type</th>
                                <th class="text-right">Sender paid</th>
                                <th class="text-right">Recipient</th>
                                <th class="text-right">Platform</th>
                                <th>Status</th>
                                <th>Reason</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($crushes as $crush)
                                <tr class="align-top">
                                    <td class="whitespace-nowrap text-[13px] text-muted">
                                        {{ $crush->created_at?->format('M j, Y H:i') ?? '—' }}
                                    </td>
                                    <td>
                                        @if ($crush->sender !== null)
                                            <p class="font-semibold text-ink">&#64;{{ $crush->sender->username }}</p>
                                            <p class="text-[12px] text-muted">{{ $crush->sender->email }}</p>
                                        @else
                                            <span class="text-[13px] text-muted">Deleted member</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($crush->recipient !== null)
                                            <p class="font-semibold text-ink">&#64;{{ $crush->recipient->username }}</p>
                                            <p class="text-[12px] text-muted">{{ $crush->recipient->email }}</p>
                                        @else
                                            <span class="text-[13px] text-muted">Deleted member</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-[13px] text-ink">
                                        {{ $crush->type_emoji }} {{ $crush->type_name }}
                                    </td>
                                    <td class="whitespace-nowrap text-right text-[14px] font-semibold text-ink">
                                        {{ number_format($crush->price_coins) }}
                                    </td>
                                    <td class="whitespace-nowrap text-right text-[13px]">
                                        <span @class(['font-semibold text-success' => $crush->isAccepted(), 'text-muted' => ! $crush->isAccepted()])>
                                            {{ $crush->isAccepted() ? number_format($crush->recipient_coins) : '—' }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap text-right text-[13px] font-semibold text-ink">
                                        {{ number_format($crush->isAccepted() ? $crush->platformCoins() : $crush->price_coins) }}
                                    </td>
                                    <td class="whitespace-nowrap">
                                        <span @class([
                                            'chip',
                                            'chip-info' => $crush->isPending(),
                                            'bg-success/10 text-success' => $crush->isAccepted(),
                                            'bg-danger/10 text-danger' => $crush->isDeclined(),
                                        ])>{{ $crush->status->label() }}</span>
                                    </td>
                                    <td class="max-w-[18rem] text-[13px] text-muted">
                                        {{ $crush->decline_reason ?: '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                {{ $crushes->links() }}
            </div>
        @endif
    </div>
</div>
