<?php

use App\Enums\WalletEntryType;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\InvalidPinException;
use App\Exceptions\PinLockedException;
use App\Exceptions\TransferException;
use App\Exceptions\WithdrawalException;
use App\Models\BankAccount;
use App\Models\Wallet;
use App\Models\WalletEntry;
use App\Services\SettingsService;
use App\Services\TransferService;
use App\Services\WalletService;
use App\Services\WithdrawalService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Wallet')] class extends Component
{
    public string $transferStep = 'form';

    public string $username = '';

    public string $amount = '';

    public string $pin = '';

    public string $transferError = '';

    public string $sentTo = '';

    public int $sentAmount = 0;

    public int $sentFee = 0;

    public string $withdrawStep = 'form';

    public string $withdrawAmount = '';

    public string $withdrawPin = '';

    public string $withdrawError = '';

    public string $withdrawMessage = '';

    /**
     * The member's wallet, created on first visit.
     */
    #[Computed]
    public function wallet(): Wallet
    {
        return app(WalletService::class)->walletFor(auth()->user());
    }

    /**
     * The most recent ledger movements, newest first.
     *
     * @return Collection<int, WalletEntry>
     */
    #[Computed]
    public function history(): Collection
    {
        return WalletEntry::query()
            ->where('wallet_id', $this->wallet->getKey())
            ->when(! $this->withdrawEnabled, fn ($query) => $query->whereNotIn('type', [
                WalletEntryType::WithdrawalHold,
                WalletEntryType::WithdrawalReverse,
                WalletEntryType::WithdrawalFee,
            ]))
            ->latest('id')
            ->limit(40)
            ->get();
    }

    #[Computed]
    public function withdrawEnabled(): bool
    {
        return (bool) app(SettingsService::class)->get('withdraw_enabled');
    }

    #[Computed]
    public function campusRequiredForWithdrawal(): bool
    {
        return (bool) app(SettingsService::class)->get('campus_verification_enabled')
            && ! auth()->user()->isCampusVerified();
    }

    #[Computed]
    public function withdrawReason(): ?string
    {
        return app(WithdrawalService::class)->unavailableReason();
    }

    #[Computed]
    public function minimumWithdrawal(): int
    {
        return app(WithdrawalService::class)->minimumCoins();
    }

    #[Computed]
    public function bankAccount(): ?BankAccount
    {
        return auth()->user()->bankAccount()->first();
    }

    #[Computed]
    public function canTransfer(): bool
    {
        return auth()->user()->hasPin();
    }

    public function openTransfer(): void
    {
        $this->resetTransfer();
        $this->dispatch('open-sheet', name: 'transfer');
    }

    /**
     * Resolve the recipient and price the transfer before the PIN step.
     */
    public function reviewTransfer(TransferService $transfers): void
    {
        $this->transferError = '';
        unset($this->wallet);

        $this->validate([
            'username' => ['required', 'string', 'max:30'],
            'amount' => ['required', 'integer', 'min:1'],
        ], [
            'amount.integer' => 'Enter a whole number of coins.',
        ]);

        try {
            $recipient = $transfers->recipient(auth()->user(), $this->username);
            $quote = $transfers->quote(auth()->user(), $recipient, (int) $this->amount);
        } catch (TransferException|InsufficientCoinsException|\InvalidArgumentException $exception) {
            $this->transferError = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->transferError = 'We could not start this transfer. Please try again.';

            return;
        }

        $this->username = $recipient->username;
        $this->sentFee = $quote['fee'];
        $this->transferStep = 'confirm';
    }

    public function transfer(TransferService $transfers): void
    {
        $this->transferError = '';

        $this->validate([
            'pin' => ['required', 'digits:4'],
        ], [
            'pin.digits' => 'Your PIN is four digits.',
        ]);

        try {
            $result = $transfers->transfer(
                auth()->user(),
                $this->username,
                (int) $this->amount,
                $this->pin,
            );
        } catch (InvalidPinException|PinLockedException|TransferException|InsufficientCoinsException|\InvalidArgumentException $exception) {
            $this->transferError = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->transferError = 'The transfer did not go through. Please try again.';

            return;
        }

        $this->sentTo = $result['recipient']->username;
        $this->sentAmount = $result['amount'];
        $this->sentFee = $result['fee'];
        $this->transferStep = 'done';
        $this->pin = '';

        unset($this->wallet, $this->history);

        $this->dispatch('toast', message: 'Sent '.number_format($this->sentAmount).' coins to @'.$this->sentTo.'.');
    }

    public function openWithdraw(): void
    {
        if (! $this->withdrawEnabled) {
            return;
        }

        $this->resetWithdraw();
        $this->dispatch('open-sheet', name: 'withdraw');
    }

    public function withdraw(WithdrawalService $withdrawals): void
    {
        if (! $this->withdrawEnabled) {
            return;
        }

        $this->withdrawError = '';

        $this->validate([
            'withdrawAmount' => ['required', 'integer', 'min:1'],
            'withdrawPin' => ['required', 'digits:4'],
        ], [
            'withdrawAmount.integer' => 'Enter a whole number of coins.',
            'withdrawPin.digits' => 'Your PIN is four digits.',
        ]);

        try {
            $withdrawal = $withdrawals->request(auth()->user(), (int) $this->withdrawAmount, $this->withdrawPin);
        } catch (InvalidPinException|PinLockedException|WithdrawalException|InsufficientCoinsException|\InvalidArgumentException $exception) {
            $this->withdrawError = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->withdrawError = 'The withdrawal did not go through. Please try again later.';

            return;
        }

        $this->withdrawPin = '';
        $this->withdrawStep = 'done';
        $this->withdrawMessage = $withdrawal->isPaid()
            ? 'Your payout is on its way to your bank.'
            : 'Your payout is processing. We will update it when the bank responds.';

        unset($this->wallet, $this->history);
    }

    public function resetTransfer(): void
    {
        $this->reset('transferStep', 'username', 'amount', 'pin', 'transferError', 'sentTo', 'sentAmount', 'sentFee');
        $this->resetValidation();
    }

    public function resetWithdraw(): void
    {
        $this->reset('withdrawStep', 'withdrawAmount', 'withdrawPin', 'withdrawError', 'withdrawMessage');
        $this->resetValidation();
    }

    public function estimatePayout(): ?int
    {
        $amount = (int) $this->withdrawAmount;

        return $amount > 0 ? app(WithdrawalService::class)->estimateKobo($amount) : null;
    }

    public function entryLabel(WalletEntry $entry): string
    {
        return match ($entry->type) {
            WalletEntryType::Purchase => 'Top up',
            WalletEntryType::UnlockCharge => 'Profile unlock',
            WalletEntryType::UnlockEarning => 'Profile unlocked',
            WalletEntryType::MessageCharge => 'Message',
            WalletEntryType::CrushCharge => 'Crush sent',
            WalletEntryType::CrushFee => 'Crush platform fee',
            WalletEntryType::CrushPayout => 'Crush payout',
            WalletEntryType::CrushEarning => 'Crush received',
            WalletEntryType::PlatformFee => 'Platform fee',
            WalletEntryType::TransferOut => 'Transfer out',
            WalletEntryType::TransferIn => 'Transfer in',
            WalletEntryType::TransferFee => 'Transfer fee',
            WalletEntryType::WithdrawalHold => 'Withdrawal',
            WalletEntryType::WithdrawalReverse => 'Withdrawal reversed',
            WalletEntryType::WithdrawalFee => 'Withdrawal fee',
            WalletEntryType::Adjustment => 'Adjustment',
        };
    }

    /**
     * @return Collection<string, Collection<int, WalletEntry>>
     */
    public function groupedHistory(): Collection
    {
        return $this->history->groupBy(fn (WalletEntry $entry): string => $entry->created_at->toDateString());
    }
};
?>

@php($wallet = $this->wallet)

<div>
    <header class="flex h-14 items-center gap-2 px-4 pt-safe">
        <a href="{{ route('me') }}" class="icon-btn" aria-label="Back" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M15 6 9 12l6 6" />
            </svg>
        </a>

        <h1 class="text-[17px] font-bold tracking-tight text-ink">Wallet</h1>

        <x-coin-pill :amount="$wallet->total()" class="ml-auto" />
    </header>

    <section class="wash px-6 pb-8 pt-2">
        <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Your balance</p>

        <div class="mt-2 flex items-baseline gap-2">
            <span class="text-[40px] font-bold leading-none tracking-tight text-ink">{{ number_format($wallet->total()) }}</span>
            <span class="text-[15px] font-medium text-muted">coins</span>
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
            <span class="coin-pill">Purchased {{ number_format($wallet->purchased_balance) }}</span>
            <span class="chip">
                Earned {{ number_format($wallet->earned_balance) }}@if ($this->withdrawEnabled) &middot; withdrawable @endif
            </span>
        </div>
    </section>

    <main class="space-y-4 px-4 pt-4">
        <div @class(['grid gap-2', 'grid-cols-3' => $this->withdrawEnabled, 'grid-cols-2' => ! $this->withdrawEnabled])>
            <a href="{{ route('plans') }}" class="btn btn-secondary h-12 px-2" wire:navigate>Top up</a>

            <button type="button" class="btn btn-secondary h-12 px-2" wire:click="openTransfer">Transfer</button>

            @if ($this->withdrawEnabled)
                <button type="button" class="btn btn-secondary relative h-12 px-2" wire:click="openWithdraw">
                    Withdraw

                    @if ($this->withdrawReason !== null)
                        <span class="absolute -top-2 right-1 rounded-pill bg-brand-soft px-2 py-0.5 text-[10px] font-bold text-brand-soft-ink">Soon</span>
                    @elseif ($this->campusRequiredForWithdrawal)
                        <span class="absolute -top-2 right-1 rounded-pill bg-brand-soft px-2 py-0.5 text-[10px] font-bold text-brand-soft-ink">Verify</span>
                    @endif
                </button>
            @endif
        </div>

        <section aria-labelledby="history-heading">
            <h2 id="history-heading" class="px-1 text-[20px] font-bold tracking-tight text-ink">History</h2>

            @if ($this->history->isEmpty())
                <div class="card mt-3 flex flex-col items-center px-6 py-12 text-center">
                    <div class="grid size-16 place-items-center rounded-pill bg-coin-soft text-coin-ink" aria-hidden="true">
                        <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="8.5" />
                            <path d="M12 7.5v9M9.5 9.8h5M9.5 14.2h5" />
                        </svg>
                    </div>

                    <h3 class="mt-4 text-[18px] font-bold tracking-tight text-ink">No coin movements yet</h3>
                    <p class="mt-2 max-w-[30ch] text-[14px] leading-relaxed text-muted">Top up, send a Crush or message someone and it will show up here.</p>

                    <a href="{{ route('plans') }}" class="btn mt-5" wire:navigate>Get coins</a>
                </div>
            @else
                <div class="mt-3 space-y-5">
                    @foreach ($this->groupedHistory() as $day => $entries)
                        @php($date = $entries->first()->created_at)

                        <div>
                            <h3 class="px-1 text-[12px] font-semibold uppercase tracking-widest text-muted">
                                {{ $date->isToday() ? 'Today' : ($date->isYesterday() ? 'Yesterday' : $date->format('j M Y')) }}
                            </h3>

                            <div class="card mt-2 divide-y divide-line">
                                @foreach ($entries as $entry)
                                    @php($credit = $entry->amount > 0)

                                    <div class="flex items-center gap-3 px-4 py-3">
                                        <span @class([
                                            'grid size-10 shrink-0 place-items-center rounded-pill',
                                            'bg-success/10 text-success' => $credit,
                                            'bg-chip text-muted' => ! $credit,
                                        ]) aria-hidden="true">
                                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                @if ($credit)
                                                    <path d="M12 19V5M6 11l6-6 6 6" />
                                                @else
                                                    <path d="M12 5v14M6 13l6 6 6-6" />
                                                @endif
                                            </svg>
                                        </span>

                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-[15px] font-semibold text-ink">{{ $this->entryLabel($entry) }}</p>
                                            <p class="mt-0.5 text-[12px] text-muted">
                                                {{ $entry->created_at->format('g:ia') }} &middot; {{ $entry->bucket->label() }}
                                            </p>
                                        </div>

                                        <span @class([
                                            'shrink-0 text-[15px] font-bold',
                                            'text-success' => $credit,
                                            'text-ink' => ! $credit,
                                        ])>
                                            {{ $credit ? '+' : '−' }}{{ number_format(abs($entry->amount)) }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </main>

    <x-sheet name="transfer" title="Send coins">
        @if ($transferStep === 'form')
            <p class="mt-2 text-[14px] leading-relaxed text-muted">Send coins to another member. The fee is added on top of the amount.</p>

            @unless ($this->canTransfer)
                <div class="mt-4 rounded-tile bg-brand-soft/60 p-4">
                    <p class="text-[14px] font-semibold text-brand-soft-ink">Create a 4-digit PIN to transfer.</p>

                    <a href="{{ route('settings') }}" class="btn btn-secondary mt-3 h-10 w-full" wire:navigate x-on:click="$dispatch('close-sheet')">Open settings</a>
                </div>
            @endunless

            <form wire:submit="reviewTransfer" class="mt-4 space-y-4">
                <x-ui.field
                    name="username"
                    label="Recipient username"
                    wire:model="username"
                    placeholder="e.g. amaka"
                    autocomplete="off"
                    autocapitalize="none"
                    required
                />

                <x-ui.field
                    name="amount"
                    label="Amount (coins)"
                    type="number"
                    inputmode="numeric"
                    min="1"
                    wire:model="amount"
                    placeholder="e.g. 50"
                    required
                />

                @if ($transferError !== '')
                    <p class="rounded-tile bg-danger/5 p-3 text-[13px] font-medium leading-relaxed text-danger" role="alert">{{ $transferError }}</p>
                @endif

                <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="reviewTransfer">
                    <span wire:loading.remove wire:target="reviewTransfer">Continue</span>
                    <span wire:loading wire:target="reviewTransfer">Checking&hellip;</span>
                </x-ui.button>
            </form>
        @elseif ($transferStep === 'confirm')
            <div class="mt-3 rounded-tile bg-surface p-4">
                <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">You are sending</p>
                <p class="mt-1 text-[24px] font-bold tracking-tight text-ink">{{ number_format((int) $amount) }} coins</p>
                <p class="mt-1 text-[14px] text-muted">to &#64;{{ $username }} &middot; fee {{ number_format($sentFee) }} coins</p>
                <p class="mt-2 text-[13px] font-medium text-ink">Total {{ number_format((int) $amount + $sentFee) }} coins</p>
            </div>

            <p class="mt-4 text-[14px] leading-relaxed text-muted">Enter your 4-digit PIN to confirm.</p>

            <form wire:submit="transfer" class="mt-4 space-y-4">
                <x-ui.field
                    name="pin"
                    label="4-digit PIN"
                    type="password"
                    inputmode="numeric"
                    maxlength="4"
                    wire:model="pin"
                    autocomplete="off"
                    required
                />

                @if ($transferError !== '')
                    <p class="rounded-tile bg-danger/5 p-3 text-[13px] font-medium leading-relaxed text-danger" role="alert">{{ $transferError }}</p>
                @endif

                <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="transfer">
                    <span wire:loading.remove wire:target="transfer">Send {{ number_format((int) $amount) }} coins</span>
                    <span wire:loading wire:target="transfer">Sending&hellip;</span>
                </x-ui.button>

                <button type="button" class="btn btn-secondary h-10 w-auto px-4 text-[14px]" wire:click="resetTransfer">Back</button>
            </form>
        @else
            <div class="mt-6 flex flex-col items-center text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-success/10 text-success" aria-hidden="true">
                    <svg class="size-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m5 13 4 4L19 7" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[22px] font-bold tracking-tight text-ink">Coins sent</h2>
                <p class="mt-2 max-w-[32ch] text-[15px] leading-relaxed text-muted">
                    {{ number_format($sentAmount) }} coins are now in &#64;{{ $sentTo }}&rsquo;s wallet.
                    @if ($sentFee > 0)
                        A fee of {{ number_format($sentFee) }} coins was added.
                    @endif
                </p>

                <button type="button" class="btn mt-6 w-full" x-on:click="$dispatch('close-sheet')" wire:click="resetTransfer">Done</button>
            </div>
        @endif
    </x-sheet>

    @if ($this->withdrawEnabled)
    <x-sheet name="withdraw" title="Withdraw coins">
        @if ($this->withdrawReason !== null)
            <div class="mt-4 rounded-card bg-brand-soft/60 p-5">
                <p class="text-[15px] font-semibold text-brand-soft-ink">{{ $this->withdrawReason }}</p>
                <p class="mt-2 text-[14px] leading-relaxed text-brand-soft-ink/80">
                    You earn coins when someone sends you a Crush and you accept it. When withdrawals open, you will be able to send your earned coins to your bank.
                </p>
            </div>

            <div class="mt-4 space-y-2">
                @if ($this->bankAccount !== null)
                    <div class="card p-4">
                        <p class="text-[14px] font-semibold text-ink">Bank account saved</p>
                        <p class="mt-1 text-[13px] text-muted">{{ $this->bankAccount->bank_name }} &middot; {{ $this->bankAccount->maskedAccountNumber() }}</p>
                    </div>
                @else
                    <a href="{{ route('settings') }}" class="card flex items-center gap-3 p-4" wire:navigate x-on:click="$dispatch('close-sheet')">
                        <div class="grid size-10 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3.5 9.5h17M5 9.5V18a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9.5M8 9.5V6a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v3.5" />
                            </svg>
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="text-[15px] font-semibold text-ink">Add a bank account</p>
                            <p class="mt-0.5 text-[13px] text-muted">Needed before you can withdraw</p>
                        </div>

                        <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m9 6 6 6-6 6" />
                        </svg>
                    </a>
                @endif
            </div>

            <button type="button" class="btn btn-secondary mt-4 w-full" x-on:click="$dispatch('close-sheet')">Close</button>
        @elseif ($this->campusRequiredForWithdrawal)
            <div class="mt-4 rounded-card bg-brand-soft/60 p-5">
                <p class="text-[15px] font-semibold text-brand-soft-ink">Verify your campus email to withdraw</p>
                <p class="mt-2 text-[14px] leading-relaxed text-brand-soft-ink/80">
                    Withdrawals need a campus email verified against an approved institution domain.
                </p>
            </div>

            <div class="mt-4 space-y-2">
                <a href="{{ route('settings') }}" class="btn" wire:navigate x-on:click="$dispatch('close-sheet')">Open settings</a>
                <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-sheet')">Not now</button>
            </div>
        @elseif ($withdrawStep === 'form')
            <p class="mt-2 text-[14px] leading-relaxed text-muted">
                Withdraw from your earned balance. The smallest withdrawal is {{ number_format($this->minimumWithdrawal) }} coins.
            </p>

            <div class="mt-3 rounded-tile bg-surface p-4">
                <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Earned balance</p>
                <p class="mt-1 text-[22px] font-bold tracking-tight text-ink">{{ number_format($wallet->earned_balance) }} coins</p>
            </div>

            @if ($this->bankAccount === null)
                <a href="{{ route('settings') }}" class="mt-4 flex items-center gap-3 rounded-tile bg-brand-soft/60 p-4" wire:navigate x-on:click="$dispatch('close-sheet')">
                    <div class="min-w-0 flex-1">
                        <p class="text-[14px] font-semibold text-brand-soft-ink">Add a bank account first</p>
                        <p class="mt-1 text-[13px] text-brand-soft-ink/80">We need somewhere to send your payout.</p>
                    </div>

                    <svg class="size-5 shrink-0 text-brand-soft-ink" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m9 6 6 6-6 6" />
                    </svg>
                </a>
            @else
                <p class="mt-4 text-[13px] text-muted">
                    To {{ $this->bankAccount->bank_name }} &middot; {{ $this->bankAccount->maskedAccountNumber() }} ({{ $this->bankAccount->account_name }})
                </p>
            @endif

            <form wire:submit="withdraw" class="mt-4 space-y-4">
                <x-ui.field
                    name="withdrawAmount"
                    label="Amount (coins)"
                    type="number"
                    inputmode="numeric"
                    min="{{ $this->minimumWithdrawal }}"
                    wire:model.live.debounce.400ms="withdrawAmount"
                    placeholder="{{ $this->minimumWithdrawal }}"
                    required
                />

                @php($payout = $this->estimatePayout())

                @if ($payout !== null)
                    <div class="flex items-center justify-between rounded-tile bg-surface px-4 py-3">
                        <span class="text-[13px] font-medium text-muted">You receive</span>
                        <x-naira :kobo="$payout" class="text-[17px] font-bold text-ink" />
                    </div>
                @endif

                <x-ui.field
                    name="withdrawPin"
                    label="4-digit PIN"
                    type="password"
                    inputmode="numeric"
                    maxlength="4"
                    wire:model="withdrawPin"
                    autocomplete="off"
                    required
                />

                @if ($withdrawError !== '')
                    <p class="rounded-tile bg-danger/5 p-3 text-[13px] font-medium leading-relaxed text-danger" role="alert">{{ $withdrawError }}</p>
                @endif

                <x-ui.button
                    type="submit"
                    class="w-full"
                    wire:loading.attr="disabled"
                    wire:target="withdraw"
                    :disabled="$this->bankAccount === null"
                >
                    <span wire:loading.remove wire:target="withdraw">Withdraw</span>
                    <span wire:loading wire:target="withdraw">Starting payout&hellip;</span>
                </x-ui.button>
            </form>
        @else
            <div class="mt-6 flex flex-col items-center text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-success/10 text-success" aria-hidden="true">
                    <svg class="size-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m5 13 4 4L19 7" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[22px] font-bold tracking-tight text-ink">Withdrawal started</h2>
                <p class="mt-2 max-w-[32ch] text-[15px] leading-relaxed text-muted">{{ $withdrawMessage }}</p>

                <button type="button" class="btn mt-6 w-full" x-on:click="$dispatch('close-sheet')" wire:click="resetWithdraw">Done</button>
            </div>
        @endif
    </x-sheet>
    @endif
</div>
