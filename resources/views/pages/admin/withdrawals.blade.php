<?php

use App\Enums\WithdrawalStatus;
use App\Livewire\AdminComponent;
use App\Models\Withdrawal;
use App\Services\AuditLogger;
use App\Services\SettingsService;
use App\Services\WithdrawalService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts::admin')] #[Title('Withdrawals')] class extends AdminComponent
{
    public bool $withdrawEnabled = false;

    public string $status = '';

    public string $search = '';

    public function mount(SettingsService $settings): void
    {
        $this->withdrawEnabled = (bool) $settings->get('withdraw_enabled');
    }

    /**
     * @return LengthAwarePaginator<int, Withdrawal>
     */
    #[Computed]
    public function withdrawals(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return Withdrawal::query()
            ->with(['user', 'bankAccount'])
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('reference', 'like', $term)
                        ->orWhereHas('user', function ($query) use ($term): void {
                            $query->where('username', 'like', $term)
                                ->orWhere('email', 'like', $term);
                        });
                });
            })
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->latest('id')
            ->paginate(20);
    }

    #[Computed]
    public function pendingCount(): int
    {
        return Withdrawal::query()->where('status', WithdrawalStatus::Pending)->count();
    }

    #[Computed]
    public function rate(): ?float
    {
        return app(WithdrawalService::class)->rate();
    }

    #[Computed]
    public function minimumCoins(): int
    {
        return app(WithdrawalService::class)->minimumCoins();
    }

    public function updatedWithdrawEnabled(): void
    {
        $settings = app(SettingsService::class);

        $settings->set('withdraw_enabled', $this->withdrawEnabled);

        app(AuditLogger::class)->record('settings.withdrawals_toggled', null, [
            'enabled' => $this->withdrawEnabled,
        ]);

        $this->dispatch(
            'toast',
            message: $this->withdrawEnabled ? 'Withdrawals are open.' : 'Withdrawals are now closed.',
        );
    }

    public function retry(int $withdrawalId, WithdrawalService $withdrawals): void
    {
        $withdrawal = Withdrawal::query()->findOrFail($withdrawalId);

        try {
            $withdrawal = $withdrawals->retry($withdrawal);
        } catch (\Throwable $exception) {
            report($exception);

            $this->dispatch('toast', message: 'The payout could not be retried. Please try again.');

            return;
        }

        unset($this->withdrawals, $this->pendingCount);

        $this->dispatch(
            'toast',
            message: 'Payout '.$withdrawal->status->label().($withdrawal->failure_reason ? ': '.$withdrawal->failure_reason : '.'),
        );
    }

    /**
     * @return array<int, WithdrawalStatus>
     */
    public function statuses(): array
    {
        return WithdrawalStatus::cases();
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Withdrawals</h1>
            <p class="mt-1 max-w-2xl text-[15px] leading-relaxed text-muted">
                Payouts are held from earned coins first. A failed payout reverses the hold automatically; retrying takes the hold again and sends a fresh attempt to Bachs.
            </p>
        </div>

        <span class="chip chip-info">{{ number_format($this->pendingCount) }} pending</span>
    </div>

    <section class="card mt-6 p-5 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <x-ui.toggle wire:model.live="withdrawEnabled" label="Allow withdrawals" />

            <div class="flex flex-wrap items-center gap-2 text-[13px]">
                <span class="chip">{{ number_format($this->minimumCoins) }} coin minimum</span>

                @if ($this->rate !== null)
                    <span class="chip">₦{{ number_format($this->rate, 2) }} per coin</span>
                @else
                    <span class="chip bg-danger/10 text-danger">No coin-to-naira rate</span>
                @endif
            </div>
        </div>

        <p class="mt-3 text-[13px] leading-relaxed text-muted">
            @if (! $withdrawEnabled)
                Every withdrawal entry point and related copy is hidden from members. Nothing is paid out.
            @elseif ($this->rate === null)
                Withdrawals are switched on but unusable until a coin-to-naira rate is set in Settings.
            @else
                Withdrawals are live. Members need a PIN and a resolved bank account; campus email verification is also required while that setting is on.
            @endif
        </p>

        @if ($this->rate === null)
            <a href="{{ route('admin.settings') }}" class="btn btn-secondary mt-3 h-10 w-auto px-4 text-[14px]" wire:navigate>Set the rate in Settings</a>
        @endif
    </section>

    <div class="mt-6 flex flex-wrap gap-3">
        <div class="min-w-0 flex-1">
            <label for="withdrawal-search" class="sr-only">Search withdrawals</label>

            <input
                id="withdrawal-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                class="field"
                placeholder="Search reference, username or email"
                autocomplete="off"
            >
        </div>

        <div>
            <label for="withdrawal-status" class="sr-only">Status</label>

            <select id="withdrawal-status" wire:model.live="status" class="field w-48">
                <option value="">All statuses</option>

                @foreach ($this->statuses() as $option)
                    <option value="{{ $option->value }}">{{ $option->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="mt-4">
        @php($withdrawals = $this->withdrawals)

        @if ($withdrawals->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-coin-soft text-coin-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 19V5M6 11l6-6 6 6" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">
                    {{ trim($search) === '' && $status === '' ? 'No withdrawals yet' : 'No matching withdrawals' }}
                </h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    {{ trim($search) === '' && $status === '' ? 'Payout requests will appear here once members withdraw earned coins.' : 'Try another search or status filter.' }}
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[14px]">
                        <thead class="bg-surface text-[12px] font-semibold uppercase tracking-widest text-muted">
                            <tr>
                                <th scope="col" class="px-5 py-3">Member</th>
                                <th scope="col" class="px-5 py-3">Amount</th>
                                <th scope="col" class="px-5 py-3">Bank</th>
                                <th scope="col" class="px-5 py-3">Status</th>
                                <th scope="col" class="px-5 py-3">Requested</th>
                                <th scope="col" class="px-5 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($withdrawals as $withdrawal)
                                <tr>
                                    <td class="px-5 py-4">
                                        <p class="font-semibold text-ink">&#64;{{ $withdrawal->user?->username ?? 'Deleted member' }}</p>
                                        <p class="truncate text-[12px] text-muted">{{ $withdrawal->reference }}</p>
                                    </td>
                                    <td class="px-5 py-4">
                                        <p class="font-semibold text-ink">{{ number_format($withdrawal->coins) }} coins</p>
                                        <p class="text-[12px] text-muted">
                                            Net {{ number_format($withdrawal->net_coins) }} &middot;
                                            <x-naira :kobo="$withdrawal->amount_kobo" />
                                        </p>

                                        @if ($withdrawal->fee_coins > 0)
                                            <p class="text-[12px] text-muted">Fee {{ number_format($withdrawal->fee_coins) }} coins</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 text-muted">
                                        @if ($withdrawal->bankAccount !== null)
                                            <p class="font-medium text-ink">{{ $withdrawal->bankAccount->bank_name }}</p>
                                            <p class="text-[12px]">{{ $withdrawal->bankAccount->maskedAccountNumber() }}</p>
                                            <p class="text-[12px]">{{ $withdrawal->bankAccount->account_name }}</p>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="px-5 py-4">
                                        <span @class([
                                            'inline-flex items-center gap-1.5 text-[13px] font-medium',
                                            'text-success' => $withdrawal->isPaid(),
                                            'text-danger' => $withdrawal->isFailed(),
                                            'text-muted' => $withdrawal->isPending(),
                                        ])>
                                            <span @class([
                                                'size-2 rounded-pill',
                                                'bg-success' => $withdrawal->isPaid(),
                                                'bg-danger' => $withdrawal->isFailed(),
                                                'bg-muted' => $withdrawal->isPending(),
                                            ]) aria-hidden="true"></span>
                                            {{ $withdrawal->status->label() }}
                                        </span>

                                        @if ($withdrawal->failure_reason)
                                            <p class="mt-1 max-w-[22ch] text-[12px] leading-snug text-danger">{{ $withdrawal->failure_reason }}</p>
                                        @endif

                                        @if ($withdrawal->attempts > 1)
                                            <p class="mt-1 text-[12px] text-muted">{{ $withdrawal->attempts }} attempts</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-4 text-muted">
                                        <p>{{ $withdrawal->created_at->format('j M Y') }}</p>
                                        <p class="text-[12px]">{{ $withdrawal->created_at->format('g:ia') }}</p>
                                    </td>
                                    <td class="px-5 py-4 text-right">
                                        @if ($withdrawal->isPending())
                                            <button
                                                type="button"
                                                class="text-[13px] font-semibold text-brand-soft-ink"
                                                wire:click="retry({{ $withdrawal->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="retry"
                                            >
                                                Check now
                                            </button>
                                        @elseif ($withdrawal->isFailed())
                                            <button
                                                type="button"
                                                class="text-[13px] font-semibold text-brand-soft-ink"
                                                wire:click="retry({{ $withdrawal->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="retry"
                                                wire:confirm="Retry this payout? The earned coins will be held again and a new payout attempt is sent."
                                            >
                                                Retry
                                            </button>
                                        @else
                                            <span class="text-[13px] text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                {{ $withdrawals->links() }}
            </div>
        @endif
    </div>
</div>
