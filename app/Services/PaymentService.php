<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Exceptions\PlanNotPurchasableException;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use App\Services\Payments\Money;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly WalletService $wallets,
    ) {}

    /**
     * Create a pending payment and open a hosted checkout for a plan.
     */
    public function startPlanPurchase(Plan $plan, User $user): Payment
    {
        if (! $plan->is_active) {
            throw new PlanNotPurchasableException('This plan is no longer available.');
        }

        if ($plan->one_time_only && $this->hasPurchased($user, $plan->getKey())) {
            throw new PlanNotPurchasableException('You have already bought this plan.');
        }

        $payment = Payment::query()->create([
            'user_id' => $user->getKey(),
            'plan_id' => $plan->getKey(),
            'reference' => $this->reference(),
            'gateway' => 'bachs',
            'amount_kobo' => $plan->price_kobo,
            'coins' => $plan->coins,
            'status' => PaymentStatus::Pending,
        ]);

        try {
            $checkout = $this->gateway->createCheckout($payment);
        } catch (Throwable $exception) {
            $payment->forceFill([
                'status' => PaymentStatus::Failed,
                'gateway_payload' => ['error' => $exception->getMessage()],
            ])->save();

            throw $exception;
        }

        $payment->forceFill([
            'gateway_reference' => $checkout->id,
            'gateway_payload' => [
                'checkout' => $checkout->payload,
                'checkout_url' => $checkout->url,
            ],
        ])->save();

        return $payment;
    }

    /**
     * Ask the gateway, server-side, whether a pending payment completed.
     */
    public function verify(Payment $payment): Payment
    {
        $payment->refresh();

        if (! $payment->isPending()) {
            return $payment;
        }

        $result = $this->gateway->verifyPayment($payment);

        if ($result->pending) {
            return $payment;
        }

        return $this->apply($payment, $result);
    }

    /**
     * Handle a signed Bachs event. Both checkout.completed and
     * collection.succeeded can fulfil the same payment; the first wins.
     */
    public function handleWebhook(WebhookEvent $event): void
    {
        $fulfilling = ['checkout.completed', 'collection.succeeded'];

        if (in_array($event->type, $fulfilling, true)) {
            if ($event->type === 'checkout.completed'
                && ! in_array($event->data['payment_status'] ?? null, ['paid', 'succeeded'], true)) {
                return;
            }

            $payment = $this->resolvePayment($event);

            if ($payment === null) {
                return;
            }

            $amountKobo = Money::toKobo($event->data['amount'] ?? null);

            if ($amountKobo === null) {
                $this->markFailed($payment, 'The gateway did not report the amount paid.');

                return;
            }

            $this->fulfil($payment, PaymentResult::succeeded(
                amountKobo: $amountKobo,
                gatewayId: $this->gatewayIdFromEvent($event),
                payload: $event->payload,
            ));

            return;
        }

        if (in_array($event->type, ['collection.failed', 'collection.underpaid'], true)) {
            $payment = $this->resolvePayment($event);

            if ($payment !== null) {
                $this->markFailed($payment, $event->type === 'collection.underpaid'
                    ? 'The payment was underpaid.'
                    : 'The payment failed.');
            }

            return;
        }

        if ($event->type === 'checkout.expired') {
            $payment = $this->resolvePayment($event);

            if ($payment !== null) {
                $this->markExpired($payment);
            }
        }
    }

    /**
     * Credit purchased coins for a verified payment, once.
     */
    public function fulfil(Payment $payment, PaymentResult $result): Payment
    {
        DB::transaction(function () use ($payment, $result): void {
            $locked = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === PaymentStatus::Succeeded) {
                return;
            }

            if ($result->amountKobo === null || $result->amountKobo !== $locked->amount_kobo) {
                $locked->forceFill([
                    'status' => PaymentStatus::Failed,
                    'gateway_payload' => $this->withPayload($locked, [
                        'failure_reason' => 'The amount paid does not match the plan price.',
                        'reported_amount_kobo' => $result->amountKobo,
                    ]),
                ])->save();

                return;
            }

            $user = User::query()
                ->whereKey($locked->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->plan_id !== null
                && $locked->plan?->one_time_only
                && $this->hasPurchased($user, $locked->plan_id, except: $locked->getKey())) {
                $locked->forceFill([
                    'status' => PaymentStatus::Failed,
                    'gateway_payload' => $this->withPayload($locked, [
                        'failure_reason' => 'This one-time plan was already purchased.',
                    ]),
                ])->save();

                return;
            }

            $wallet = $this->wallets->walletFor($user);

            $this->wallets->credit(
                $wallet,
                WalletBucket::Purchased,
                $locked->coins,
                WalletEntryType::Purchase,
                'payment:'.$locked->reference,
                reference: $locked,
                meta: [
                    'plan_id' => $locked->plan_id,
                    'gateway' => $locked->gateway,
                    'amount_kobo' => $locked->amount_kobo,
                ],
            );

            if ($user->has_subscribed_at === null) {
                $user->forceFill(['has_subscribed_at' => now()])->save();
            }

            $locked->forceFill([
                'status' => PaymentStatus::Succeeded,
                'paid_at' => now(),
                'gateway_reference' => $result->gatewayId ?? $locked->gateway_reference,
                'gateway_payload' => $this->withPayload($locked, [
                    'confirmation' => $result->payload,
                    'failure_reason' => null,
                ]),
            ])->save();
        });

        $payment->refresh();

        return $payment;
    }

    private function resolvePayment(WebhookEvent $event): ?Payment
    {
        $reference = $event->data['reference'] ?? null;

        if (is_string($reference) && $reference !== '') {
            $payment = Payment::query()->where('reference', $reference)->first();

            if ($payment !== null) {
                return $payment;
            }
        }

        $checkoutId = $event->data['checkout_id'] ?? null;

        if (is_string($checkoutId) && $checkoutId !== '') {
            return Payment::query()->where('gateway_reference', $checkoutId)->first();
        }

        return null;
    }

    private function apply(Payment $payment, PaymentResult $result): Payment
    {
        if (! $result->succeeded) {
            return $result->expired
                ? $this->markExpired($payment)
                : $this->markFailed($payment, $result->failureReason ?? 'The payment failed.');
        }

        return $this->fulfil($payment, $result);
    }

    private function markFailed(Payment $payment, string $reason): Payment
    {
        return $this->markUnsuccessful($payment, PaymentStatus::Failed, $reason);
    }

    private function markExpired(Payment $payment): Payment
    {
        return $this->markUnsuccessful($payment, PaymentStatus::Expired, 'The checkout expired before payment.');
    }

    private function markUnsuccessful(Payment $payment, PaymentStatus $status, string $reason): Payment
    {
        DB::transaction(function () use ($payment, $status, $reason): void {
            $locked = Payment::query()
                ->whereKey($payment->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || ! $locked->isPending()) {
                return;
            }

            $locked->forceFill([
                'status' => $status,
                'gateway_payload' => $this->withPayload($locked, [
                    'failure_reason' => $reason,
                ]),
            ])->save();
        });

        $payment->refresh();

        return $payment;
    }

    private function hasPurchased(User $user, int $planId, ?int $except = null): bool
    {
        return Payment::query()
            ->where('user_id', $user->getKey())
            ->where('plan_id', $planId)
            ->where('status', PaymentStatus::Succeeded)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->exists();
    }

    private function gatewayIdFromEvent(WebhookEvent $event): ?string
    {
        $id = $event->data['charge_id']
            ?? $event->data['payment_id']
            ?? data_get($event->data, 'charge.id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function withPayload(Payment $payment, array $extra): array
    {
        return array_merge($payment->gateway_payload ?? [], $extra);
    }

    private function reference(): string
    {
        return 'barnee_'.Str::uuid()->toString();
    }
}
