<?php

namespace App\Services\Payments;

use App\Models\BankAccount;
use App\Models\Payment;
use App\Models\Withdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class FakeGateway implements PaymentGateway
{
    /**
     * The result the next verification should report.
     */
    private ?PaymentResult $nextResult = null;

    /**
     * The result the next payout should report.
     */
    private ?PayoutResult $nextPayoutResult = null;

    /** @var array<int, array{reference: string, amount_kobo: int}> */
    public array $checkouts = [];

    /** @var array<int, array{account_number: string, bank_code: string}> */
    public array $resolvedAccounts = [];

    /** @var array<int, array{account_number: string, bank_code: string, id: string}> */
    public array $destinations = [];

    /** @var array<int, array{reference: string, amount_kobo: int}> */
    public array $payouts = [];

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
     * @return array<int, array{name: string, code: string}>
     */
    public function banks(string $country = 'NG'): array
    {
        return [
            ['name' => 'Access Bank', 'code' => '044'],
            ['name' => 'Guaranty Trust Bank', 'code' => '058'],
            ['name' => 'Zenith Bank', 'code' => '057'],
        ];
    }

    public function resolveBankAccount(string $bankCode, string $accountNumber, string $country = 'NG'): BankAccountResolution
    {
        $this->resolvedAccounts[] = [
            'account_number' => $accountNumber,
            'bank_code' => $bankCode,
        ];

        $digits = preg_replace('/\D/', '', $accountNumber) ?? '';

        if (strlen($digits) < 6 || trim($digits, '0') === '') {
            return BankAccountResolution::failed('That account number does not look right.', ['fake' => true]);
        }

        return BankAccountResolution::resolved('TEST ACCOUNT', ['fake' => true]);
    }

    public function createPayoutDestination(BankAccount $account): PayoutDestination
    {
        $id = 'pd_fake_'.Str::lower(Str::random(12));

        $this->destinations[] = [
            'account_number' => $account->account_number,
            'bank_code' => $account->bank_code,
            'id' => $id,
        ];

        return new PayoutDestination($id, 'approved', true, ['fake' => true]);
    }

    public function createPayout(Withdrawal $withdrawal): PayoutResult
    {
        $this->payouts[] = [
            'reference' => $withdrawal->payoutReference(),
            'amount_kobo' => $withdrawal->amount_kobo,
        ];

        if ($this->nextPayoutResult !== null) {
            $result = $this->nextPayoutResult;
            $this->nextPayoutResult = null;

            return $result;
        }

        return PayoutResult::paid('pay_fake_'.Str::lower(Str::random(12)), ['fake' => true]);
    }

    public function verifyPayout(Withdrawal $withdrawal): PayoutResult
    {
        if ($this->nextPayoutResult !== null) {
            $result = $this->nextPayoutResult;
            $this->nextPayoutResult = null;

            return $result;
        }

        return PayoutResult::paid($withdrawal->gateway_reference, ['fake' => true]);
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

    public function queuePayoutResult(PayoutResult $result): void
    {
        $this->nextPayoutResult = $result;
    }

    public function forgetQueuedPayoutResult(): void
    {
        $this->nextPayoutResult = null;
    }
}
