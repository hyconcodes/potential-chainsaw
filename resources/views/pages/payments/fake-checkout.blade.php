<?php

use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Test checkout')] class extends Component
{
    public Payment $payment;

    public function mount(Payment $payment): void
    {
        abort_unless(app(PaymentGateway::class) instanceof FakeGateway, 404);
        Gate::authorize('view', $payment);

        $this->payment = $payment;
    }

    public function pay(): void
    {
        $this->completeWith('succeeded');
    }

    public function fail(): void
    {
        $this->completeWith('failed');
    }

    private function completeWith(string $status): void
    {
        abort_unless(app(PaymentGateway::class) instanceof FakeGateway, 404);
        Gate::authorize('view', $this->payment);

        $this->payment->forceFill([
            'gateway_payload' => array_merge($this->payment->gateway_payload ?? [], [
                'fake_status' => $status,
            ]),
        ])->save();

        app(PaymentService::class)->verify($this->payment->refresh());

        $this->redirect(route('payments.return', $this->payment));
    }
};
?>

<div>
    <header class="flex h-14 items-center gap-4 px-4 pt-safe">
        <a href="{{ route('plans') }}" class="icon-btn" aria-label="Cancel" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m7 7 10 10M17 7 7 17" />
            </svg>
        </a>

        <h1 class="text-[17px] font-bold tracking-tight text-ink">Test checkout</h1>
    </header>

    <main class="px-6 pt-6">
        <div class="card p-6">
            <span class="chip chip-info">Fake gateway</span>

            <h2 class="mt-4 text-[24px] font-bold leading-tight tracking-tight text-ink">
                {{ number_format($payment->coins) }} coins
            </h2>

            <p class="mt-1 text-[15px] text-muted">{{ $payment->plan?->name ?? 'Coin plan' }}</p>

            <div class="mt-5 flex items-baseline justify-between border-t border-line pt-5">
                <span class="text-[14px] text-muted">Total</span>
                <x-naira :kobo="$payment->amount_kobo" class="text-[22px] font-bold text-ink" />
            </div>

            <p class="mt-5 text-[13px] leading-relaxed text-muted">
                No real money moves here. This screen only appears while the fake gateway is enabled for tests and local development.
            </p>

            <div class="mt-6 space-y-3">
                <x-ui.button type="button" wire:click="pay" wire:loading.attr="disabled" wire:target="pay,fail">
                    <span wire:loading.remove wire:target="pay">Pay now</span>
                    <span wire:loading wire:target="pay">Paying&hellip;</span>
                </x-ui.button>

                <x-ui.button type="button" variant="secondary" wire:click="fail" wire:loading.attr="disabled" wire:target="pay,fail">
                    Simulate a declined payment
                </x-ui.button>
            </div>
        </div>
    </main>
</div>
