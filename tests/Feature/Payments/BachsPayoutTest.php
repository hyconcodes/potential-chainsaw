<?php

use App\Models\BankAccount;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\Payments\BachsGateway;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

function bachsPayoutGateway(): BachsGateway
{
    return new BachsGateway(
        baseUrl: 'https://sandbox-api.bachs.io',
        apiKey: 'sk_sandbox_test',
        webhookSecret: 'whsec_test',
        currency: 'NGN',
        webhookTolerance: 300,
        timeout: 15,
    );
}

it('lists payout banks for a country', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/reference/banks*' => Http::response([
            'banks' => [
                ['name' => 'Access Bank', 'code' => '044'],
                ['name' => 'Guaranty Trust Bank', 'code' => '058'],
                ['name' => 'Broken Row'],
            ],
        ]),
    ]);

    $banks = bachsPayoutGateway()->banks('NG');

    expect($banks)->toBe([
        ['name' => 'Access Bank', 'code' => '044'],
        ['name' => 'Guaranty Trust Bank', 'code' => '058'],
    ]);

    Http::assertSent(function (ClientRequest $request): bool {
        return $request->method() === 'GET'
            && str_contains($request->url(), '/v1/reference/banks?country=NG')
            && $request->hasHeader('Authorization', 'Bearer sk_sandbox_test');
    });
});

it('resolves a bank account to the holder name', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/misc/bank-accounts/resolve' => Http::response([
            'resolved' => true,
            'account_name' => 'ADA OKAFOR',
            'account_number' => '0123456789',
            'message' => null,
        ]),
    ]);

    $result = bachsPayoutGateway()->resolveBankAccount('058', '0123456789', 'NG');

    expect($result->resolved)->toBeTrue()
        ->and($result->accountName)->toBe('ADA OKAFOR');

    Http::assertSent(function (ClientRequest $request): bool {
        return $request->method() === 'POST'
            && str_ends_with($request->url(), '/v1/misc/bank-accounts/resolve')
            && $request['account_number'] === '0123456789'
            && $request['bank_code'] === '058'
            && $request['country'] === 'NG';
    });
});

it('returns an unresolved account with the gateway message', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/misc/bank-accounts/resolve' => Http::response([
            'resolved' => false,
            'account_name' => null,
            'account_number' => '0000000000',
            'message' => 'Account not found.',
        ]),
    ]);

    $result = bachsPayoutGateway()->resolveBankAccount('058', '0000000000', 'NG');

    expect($result->resolved)->toBeFalse()
        ->and($result->accountName)->toBeNull()
        ->and($result->message)->toBe('Account not found.');
});

it('registers a saved bank account as a payout destination', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/payouts/destinations' => Http::response([
            'id' => 'pd_7Kq2mNv4XbR9dLc0',
            'name' => 'ADA OKAFOR',
            'type' => 'bank_account',
            'currency' => 'NGN',
            'status' => 'pending_review',
            'is_usable' => false,
            'account_number' => '0123456789',
            'account_name' => 'ADA OKAFOR',
            'bank_code' => '058',
        ], 201),
    ]);

    $user = User::factory()->create();
    $account = BankAccount::factory()->for($user)->create([
        'bank_code' => '058',
        'account_number' => '0123456789',
        'account_name' => 'ADA OKAFOR',
        'currency' => 'NGN',
        'destination_id' => null,
    ]);

    $destination = bachsPayoutGateway()->createPayoutDestination($account);

    expect($destination->id)->toBe('pd_7Kq2mNv4XbR9dLc0')
        ->and($destination->status)->toBe('pending_review')
        ->and($destination->isUsable)->toBeFalse();

    Http::assertSent(function (ClientRequest $request): bool {
        return $request->method() === 'POST'
            && str_ends_with($request->url(), '/v1/payouts/destinations')
            && $request['account_number'] === '0123456789'
            && $request['bank_code'] === '058'
            && $request['currency'] === 'NGN';
    });
});

it('creates a payout with an idempotency key and decimal amount', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/payouts' => Http::response([
            'id' => 'pay_4Xr9dLc0mNv7Kq2B',
            'status' => 'pending',
            'amount' => '200.00',
            'currency' => 'NGN',
            'reference' => 'wd_test-r1',
            'failure_reason' => null,
        ]),
    ]);

    $withdrawal = withdrawalForPayout();

    $result = bachsPayoutGateway()->createPayout($withdrawal);

    expect($result->isPending())->toBeTrue()
        ->and($result->gatewayId)->toBe('pay_4Xr9dLc0mNv7Kq2B');

    Http::assertSent(function (ClientRequest $request): bool {
        return $request->method() === 'POST'
            && str_ends_with($request->url(), '/v1/payouts')
            && $request->hasHeader('Idempotency-Key', 'payout-wd_test-r1')
            && $request['destination'] === 'pd_test_destination'
            && $request['amount'] === '200.00'
            && $request['reference'] === 'wd_test-r1';
    });
});

it('uses a new payout reference for each retry attempt', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/payouts' => Http::response([
            'id' => 'pay_second',
            'status' => 'paid',
            'amount' => '200.00',
            'reference' => 'wd_test-r2',
        ]),
    ]);

    $withdrawal = withdrawalForPayout(attempts: 2);

    $result = bachsPayoutGateway()->createPayout($withdrawal);

    expect($result->isPaid())->toBeTrue();

    Http::assertSent(fn (ClientRequest $request): bool => $request['reference'] === 'wd_test-r2'
        && $request->hasHeader('Idempotency-Key', 'payout-wd_test-r2'));
});

it('reads a payout status and reports a failure reason', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/payouts/pay_failed_1' => Http::response([
            'id' => 'pay_failed_1',
            'status' => 'failed',
            'failure_reason' => 'Account name mismatch.',
        ]),
    ]);

    $withdrawal = withdrawalForPayout();
    $withdrawal->forceFill(['gateway_reference' => 'pay_failed_1'])->save();

    $result = bachsPayoutGateway()->verifyPayout($withdrawal->fresh());

    expect($result->isFailed())->toBeTrue()
        ->and($result->failureReason)->toBe('Account name mismatch.')
        ->and($result->gatewayId)->toBe('pay_failed_1');
});

it('treats a reversed payout as failed', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/payouts/pay_reversed_1' => Http::response([
            'id' => 'pay_reversed_1',
            'status' => 'reversed',
            'failure_reason' => 'The receiving bank reversed the payment.',
        ]),
    ]);

    $withdrawal = withdrawalForPayout();
    $withdrawal->forceFill(['gateway_reference' => 'pay_reversed_1'])->save();

    $result = bachsPayoutGateway()->verifyPayout($withdrawal->fresh());

    expect($result->isFailed())->toBeTrue()
        ->and($result->failureReason)->toBe('The receiving bank reversed the payment.');
});

it('throws when a payout request fails', function () {
    Http::fake([
        'sandbox-api.bachs.io/v1/payouts' => Http::response(['detail' => 'Insufficient balance'], 422),
    ]);

    expect(fn () => bachsPayoutGateway()->createPayout(withdrawalForPayout()))
        ->toThrow(RuntimeException::class);
});

function withdrawalForPayout(int $attempts = 1): Withdrawal
{
    $user = User::factory()->create();

    $account = BankAccount::factory()->for($user)->create([
        'destination_id' => 'pd_test_destination',
        'is_usable' => true,
    ]);

    return Withdrawal::factory()->for($user)->create([
        'bank_account_id' => $account->getKey(),
        'reference' => 'wd_test',
        'coins' => 200,
        'net_coins' => 200,
        'amount_kobo' => 20000,
        'attempts' => $attempts,
    ]);
}
