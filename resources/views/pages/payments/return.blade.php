<?php

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Payment')] class extends Component
{
    public Payment $payment;

    public string $state = 'pending';

    public ?string $reason = null;

    public function mount(Payment $payment): void
    {
        Gate::authorize('view', $payment);

        $this->payment = $payment;
        $this->check();
    }

    public function check(): void
    {
        try {
            $this->payment = app(PaymentService::class)->verify($this->payment);
        } catch (\Throwable $exception) {
            report($exception);

            $this->state = 'unknown';

            return;
        }

        $this->state = $this->payment->status->value;
        $this->reason = data_get($this->payment->gateway_payload, 'failure_reason');

        if ($this->state === 'succeeded') {
            $this->dispatch('toast', message: 'Coins added to your wallet.');
        }
    }
};
?>

<div>
    <header class="flex h-14 items-center px-4 pt-safe">
        <a href="{{ route('plans') }}" class="icon-btn" aria-label="Back to plans" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M15 6 9 12l6 6" />
            </svg>
        </a>

        <h1 class="text-[17px] font-bold tracking-tight text-ink">Payment</h1>
    </header>

    <main class="px-6 pt-6">
        @if ($state === 'succeeded')
            <div class="card flex flex-col items-center px-6 py-12 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-success/10 text-success" aria-hidden="true">
                    <svg class="size-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m5 13 4 4L19 7" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[24px] font-bold tracking-tight text-ink">Coins added</h2>
                <p class="mt-2 max-w-sm text-[15px] leading-relaxed text-muted">
                    {{ number_format($payment->coins) }} coins are now in your wallet. They're ready for Crushes and messages.
                </p>

                <div class="mt-6 w-full space-y-3">
                    <a href="{{ route('plans') }}" class="btn" wire:navigate>Get more coins</a>
                    <a href="{{ route('home') }}" class="btn btn-secondary" wire:navigate>Back to home</a>
                </div>
            </div>
        @elseif ($state === 'pending')
            <div class="card flex flex-col items-center px-6 py-12 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-coin-soft text-coin-ink" aria-hidden="true">
                    <svg class="size-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="8.5" />
                        <path d="M12 7.5V12l3 2" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[24px] font-bold tracking-tight text-ink">Confirming payment</h2>
                <p class="mt-2 max-w-sm text-[15px] leading-relaxed text-muted">
                    This can take a few seconds. Your coins appear as soon as the payment is confirmed.
                </p>

                <div class="mt-6 w-full space-y-3">
                    <x-ui.button type="button" wire:click="check" wire:loading.attr="disabled" wire:target="check">
                        <span wire:loading.remove wire:target="check">Check again</span>
                        <span wire:loading wire:target="check">Checking&hellip;</span>
                    </x-ui.button>

                    <a href="{{ route('plans') }}" class="btn btn-secondary" wire:navigate>Back to plans</a>
                </div>
            </div>
        @elseif ($state === 'unknown')
            <div class="card flex flex-col items-center px-6 py-12 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-chip text-muted" aria-hidden="true">
                    <svg class="size-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 8v5" />
                        <circle cx="12" cy="16.5" r=".6" fill="currentColor" />
                        <circle cx="12" cy="12" r="8.5" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[24px] font-bold tracking-tight text-ink">Couldn't confirm yet</h2>
                <p class="mt-2 max-w-sm text-[15px] leading-relaxed text-muted">
                    We couldn't reach the payment provider. Your payment may still go through, so check again in a moment.
                </p>

                <div class="mt-6 w-full space-y-3">
                    <x-ui.button type="button" wire:click="check" wire:loading.attr="disabled" wire:target="check">
                        <span wire:loading.remove wire:target="check">Try again</span>
                        <span wire:loading wire:target="check">Checking&hellip;</span>
                    </x-ui.button>

                    <a href="{{ route('plans') }}" class="btn btn-secondary" wire:navigate>Back to plans</a>
                </div>
            </div>
        @else
            <div class="card flex flex-col items-center px-6 py-12 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-danger/10 text-danger" aria-hidden="true">
                    <svg class="size-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m7 7 10 10M17 7 7 17" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[24px] font-bold tracking-tight text-ink">
                    {{ $state === 'expired' ? 'Checkout expired' : "Payment didn't go through" }}
                </h2>
                <p class="mt-2 max-w-sm text-[15px] leading-relaxed text-muted">
                    {{ $reason ?? 'No coins were added. You can try again whenever you are ready.' }}
                </p>

                <div class="mt-6 w-full space-y-3">
                    <a href="{{ route('plans') }}" class="btn" wire:navigate>Try again</a>
                    <a href="{{ route('home') }}" class="btn btn-secondary" wire:navigate>Back to home</a>
                </div>
            </div>
        @endif
    </main>
</div>
