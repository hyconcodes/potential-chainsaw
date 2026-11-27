<?php

namespace App\Services\Payments;

use App\Exceptions\InvalidWebhookSignatureException;
use App\Models\BankAccount;
use App\Models\Payment;
use App\Models\Withdrawal;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /**
     * Create a hosted checkout for a pending payment.
     */
    public function createCheckout(Payment $payment): CheckoutSession;

    /**
     * Ask the gateway whether a payment completed, server-side.
     */
    public function verifyPayment(Payment $payment): PaymentResult;

    /**
     * Verify the delivery signature and return the parsed event.
     *
     * @throws InvalidWebhookSignatureException
     */
    public function parseWebhook(Request $request): WebhookEvent;

    /**
     * The banks a Nigerian payout destination can use.
     *
     * @return array<int, array{name: string, code: string}>
     */
    public function banks(string $country = 'NG'): array;

    /**
     * Resolve an account number to the holder's name before saving it.
     */
    public function resolveBankAccount(string $bankCode, string $accountNumber, string $country = 'NG'): BankAccountResolution;

    /**
     * Register a saved bank account as a payout destination.
     */
    public function createPayoutDestination(BankAccount $account): PayoutDestination;

    /**
     * Send a withdrawal to the saved destination.
     */
    public function createPayout(Withdrawal $withdrawal): PayoutResult;

    /**
     * Read the latest state of a payout from the gateway.
     */
    public function verifyPayout(Withdrawal $withdrawal): PayoutResult;
}
