<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;
use RuntimeException;

class FakeGateway implements PaymentGateway
{
    /**
     * The result the next verification should report.
     */
    private ?PaymentResult $nextResult = null;

    /**
     * @var array<int, array{reference: string, amount_kobo: int}>
     */
    public array $checkouts = [];

    public function createCheckout(Payment $payment): CheckoutSession
    {
        $this->checkouts[] = [
            'reference' => $payment->reference,
            'amount_kobo' => $payment->amount_kobo,
        ];

        return new CheckoutSession(
            id: 'fake_'.$payment->reference,
            url: route('payments.fake.checkout', $payment),
            payload: ['fake' => true],
        );
    }

    public function verifyPayment(Payment $payment): PaymentResult
    {
        if ($this->nextResult !== null) {
            $result = $this->nextResult;
            $this->nextResult = null;

            return $result;
        }

        $status = data_get($payment->gateway_payload, 'fake_status');

        if ($status === 'succeeded') {
            return PaymentResult::succeeded(
                $payment->amount_kobo,
                'fake_'.$payment->reference,
                ['fake' => true],
            );
        }

        if ($status === 'failed') {
            return PaymentResult::failed('The test payment was declined.', 'fake_'.$payment->reference, ['fake' => true]);
        }

        return PaymentResult::pending('fake_'.$payment->reference, ['fake' => true]);
    }

    public function parseWebhook(Request $request): WebhookEvent
    {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload) || ! isset($payload['id'], $payload['type'])) {
            throw new RuntimeException('The fake webhook payload is not an event.');
        }

        return new WebhookEvent(
            id: (string) $payload['id'],
            type: (string) $payload['type'],
            data: is_array($payload['data'] ?? null) ? $payload['data'] : [],
            payload: $payload,
        );
    }

    /**
     * Make the next server-side verification report this result.
     */
    public function queueResult(PaymentResult $result): void
    {
        $this->nextResult = $result;
    }

    public function forgetQueuedResult(): void
    {
        $this->nextResult = null;
    }
}
