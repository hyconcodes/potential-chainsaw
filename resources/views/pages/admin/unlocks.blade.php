<?php

use App\Livewire\AdminComponent;
use App\Models\ProfileUnlock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Unlocks')] class extends AdminComponent
{
    use WithPagination;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, ProfileUnlock>
     */
    #[Computed]
    public function unlocks(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return ProfileUnlock::query()
            ->with(['viewer', 'owner'])
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->whereHas('viewer', function ($query) use ($term): void {
                        $query->where('username', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    })->orWhereHas('owner', function ($query) use ($term): void {
                        $query->where('username', 'like', $term)
                            ->orWhere('email', 'like', $term);
                    });
                });
            })
            ->latest('id')
            ->paginate(25);
    }

    /**
     * @return array{count: int, coins: int, fees: int, shares: int}
     */
    #[Computed]
    public function summary(): array
    {
        return [
            'count' => ProfileUnlock::query()->count(),
            'coins' => (int) ProfileUnlock::query()->sum('price'),
            'fees' => (int) ProfileUnlock::query()->sum('admin_fee'),
            'shares' => (int) ProfileUnlock::query()->sum('owner_share'),
        ];
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Unlocks</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                Every private profile a member has paid to reveal, with the platform fee and the owner's share.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <span class="chip chip-info">{{ number_format($this->summary['count']) }} unlocks</span>
            <span class="chip">{{ number_format($this->summary['coins']) }} coins moved</span>
        </div>
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
        <div class="w-full sm:min-w-0 sm:flex-1">
            <label for="unlock-search" class="sr-only">Search unlocks</label>

            <input
                id="unlock-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                class="field"
                placeholder="Search viewer or owner username or email"
                autocomplete="off"
            >
        </div>

        <div class="flex flex-wrap items-center gap-2 text-[13px]">
            <span class="chip">{{ number_format($this->summary['fees']) }} coins to the platform</span>
            <span class="chip">{{ number_format($this->summary['shares']) }} coins to owners</span>
        </div>
    </div>

    <div class="mt-4">
        @php($unlocks = $this->unlocks)

        @if ($unlocks->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="5" y="10" width="14" height="10" rx="2" />
                        <path d="M8 10V7a4 4 0 0 1 7.5-2" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">
                    {{ trim($search) === '' ? 'No unlocks yet' : 'No matching unlocks' }}
                </h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    {{ trim($search) === '' ? 'Paid profile unlocks will appear here with how the coins were split.' : 'Try another viewer or owner username.' }}
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="admin-table min-w-[48rem]">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Viewer</th>
                                <th>Owner</th>
                                <th class="text-right">Price</th>
                                <th class="text-right">Platform fee</th>
                                <th class="text-right">Owner share</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($unlocks as $unlock)
                                <tr class="align-top">
                                    <td class="whitespace-nowrap text-[13px] text-muted">
                                        {{ $unlock->created_at?->format('M j, Y H:i') ?? '—' }}
                                    </td>
                                    <td>
                                        @if ($unlock->viewer !== null)
                                            <p class="font-semibold text-ink">&#64;{{ $unlock->viewer->username }}</p>
                                            <p class="text-[12px] text-muted">{{ $unlock->viewer->email }}</p>
                                        @else
                                            <span class="text-[13px] text-muted">Deleted member</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($unlock->owner !== null)
                                            <p class="font-semibold text-ink">&#64;{{ $unlock->owner->username }}</p>
                                            <p class="text-[12px] text-muted">{{ $unlock->owner->email }}</p>
                                        @else
                                            <span class="text-[13px] text-muted">Deleted member</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-right text-[14px] font-semibold text-ink">
                                        {{ number_format($unlock->price) }}
                                    </td>
                                    <td class="whitespace-nowrap text-right text-[13px] text-brand-soft-ink">
                                        {{ number_format($unlock->admin_fee) }}
                                    </td>
                                    <td class="whitespace-nowrap text-right text-[13px] text-success">
                                        {{ number_format($unlock->owner_share) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                {{ $unlocks->links() }}
            </div>
        @endif
    </div>
</div>
