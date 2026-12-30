<?php

use App\Enums\PaymentStatus;
use App\Exceptions\PlanNotPurchasableException;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Wallet;
use App\Services\PaymentService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Get coins')] class extends Component
{
    public ?int $selectedPlanId = null;

    public string $errorMessage = '';

    public function mount(): void
    {
        $this->selectedPlanId = $this->plans->first()?->getKey();
    }

    /**
     * Active plans, hiding a one-time plan the member already bought.
     *
     * @return Collection<int, Plan>
     */
    #[Computed]
    public function plans(): Collection
    {
        $purchased = Payment::query()
            ->where('user_id', auth()->id())
            ->where('status', PaymentStatus::Succeeded)
            ->whereNotNull('plan_id')
            ->pluck('plan_id')
            ->all();

        return Plan::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->reject(fn (Plan $plan): bool => $plan->one_time_only && in_array($plan->getKey(), $purchased, true))
            ->values();
    }

    #[Computed]
    public function wallet(): ?Wallet
    {
        return auth()->user()->wallet;
    }

    public function select(int $planId): void
    {
        $this->selectedPlanId = $planId;
        $this->errorMessage = '';
    }

    public function buy(PaymentService $payments): void
    {
        $plan = $this->plans->firstWhere('id', $this->selectedPlanId);

        if ($plan === null) {
            $this->errorMessage = 'Choose a plan first.';

            return;
        }

        try {
            $payment = $payments->startPlanPurchase($plan, auth()->user());
        } catch (PlanNotPurchasableException $exception) {
            $this->errorMessage = $exception->getMessage();
            unset($this->plans);

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->errorMessage = 'We could not start checkout. Please try again.';

            return;
        }

        $url = data_get($payment->gateway_payload, 'checkout_url');

        if (! is_string($url) || $url === '') {
            $this->errorMessage = 'The checkout link is missing. Please try again.';

            return;
        }

        $this->redirect($url, navigate: false);
    }
};
?>

@php($plans = $this->plans)
@php($wallet = $this->wallet)
@php($selectedPlan = $plans->firstWhere('id', $selectedPlanId))

<div>
    <header class="flex h-14 items-center gap-2 px-4 pt-safe">
        <a href="{{ route('me') }}" class="icon-btn" aria-label="Back" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M15 6 9 12l6 6" />
            </svg>
        </a>

        <h1 class="text-[17px] font-bold tracking-tight text-ink">Get coins</h1>

        <x-coin-pill :amount="$wallet?->total() ?? 0" class="ml-auto" />
    </header>

    <section class="wash px-6 pb-8 pt-2">
        <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Your balance</p>

        <div class="mt-2 flex items-baseline gap-2">
            <span class="text-[40px] font-bold leading-none tracking-tight text-ink">{{ number_format($wallet?->total() ?? 0) }}</span>
            <span class="text-[15px] font-medium text-muted">coins</span>
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
            <span class="coin-pill">Purchased {{ number_format($wallet?->purchased_balance ?? 0) }}</span>
            <span class="chip">Earned {{ number_format($wallet?->earned_balance ?? 0) }}</span>
        </div>
    </section>

    <main class="space-y-5 px-4 pt-4">
        <div>
            <h2 class="text-[20px] font-bold tracking-tight text-ink">Coin plans</h2>
            <p class="mt-1 text-[14px] leading-relaxed text-muted">Buy once, then spend coins on Crushes and messages.</p>
        </div>

        @if ($plans->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-coin-soft text-coin-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="8.5" />
                        <path d="M12 7.5v9M9.5 9.8h5M9.5 14.2h5" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">No plans available</h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">Coin plans are being updated. Please check back shortly.</p>

                <a href="{{ route('home') }}" class="btn btn-secondary mt-6" wire:navigate>Back to home</a>
            </div>
        @else
            <div class="space-y-3" role="radiogroup" aria-label="Coin plans">
                @foreach ($plans as $plan)
                    @php($selected = $selectedPlanId === $plan->getKey())

                    <button
                        type="button"
                        role="radio"
                        aria-checked="{{ $selected ? 'true' : 'false' }}"
                        wire:click="select({{ $plan->getKey() }})"
                        @class([
                            'card w-full p-4 text-left transition active:scale-[.99]',
                            'ring-2 ring-accent' => $selected,
                        ])
                    >
                        <div class="flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[24px] font-bold leading-none tracking-tight text-ink">{{ number_format($plan->coins) }}</span>
                                    <span class="text-[14px] font-medium text-muted">coins</span>

                                    @if ($plan->one_time_only)
                                        <span class="inline-flex h-6 items-center rounded-pill bg-brand-soft px-2 text-[11px] font-semibold text-brand-soft-ink">One-time</span>
                                    @endif
                                </div>

                                <p class="mt-2 text-[14px] font-medium text-ink">{{ $plan->name }}</p>
                            </div>

                            <div class="shrink-0 text-right">
                                <x-naira :kobo="$plan->price_kobo" class="text-[18px] font-bold text-ink" />
                                <p class="mt-1 text-[12px] text-muted">one-off</p>
                            </div>
                        </div>

                        <div class="mt-3 flex items-center gap-2 text-[12px] font-semibold {{ $selected ? 'text-ink' : 'text-muted' }}">
                            <span @class([
                                'grid size-5 place-items-center rounded-pill',
                                'bg-accent text-accent-ink' => $selected,
                                'border border-line text-transparent' => ! $selected,
                            ]) aria-hidden="true">
                                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="m5 13 4 4L19 7" />
                                </svg>
                            </span>

                            {{ $selected ? 'Selected' : 'Tap to select' }}
                        </div>
                    </button>
                @endforeach
            </div>

            @if ($errorMessage !== '')
                <div class="rounded-card bg-danger/5 p-4 text-[14px] font-medium leading-relaxed text-danger" role="alert">
                    {{ $errorMessage }}
                </div>
            @endif

            <div class="pt-1">
                <x-ui.button type="button" wire:click="buy" wire:loading.attr="disabled" wire:target="buy">
                    <span wire:loading.remove wire:target="buy">
                        @if ($selectedPlan !== null)
                            Buy {{ number_format($selectedPlan->coins) }} coins &middot; <x-naira :kobo="$selectedPlan->price_kobo" />
                        @else
                            Choose a plan
                        @endif
                    </span>
                    <span wire:loading wire:target="buy" class="inline-flex items-center gap-2">
                        <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M12 3a9 9 0 1 0 9 9" stroke-linecap="round" />
                        </svg>
                        Opening checkout&hellip;
                    </span>
                </x-ui.button>

                <p class="mt-3 text-center text-[12px] leading-relaxed text-muted">
                    Secure checkout with Bachs. Coins are added only after the payment is confirmed.
                </p>
            </div>
        @endif
    </main>
</div>
