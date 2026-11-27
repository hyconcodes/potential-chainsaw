<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    /**
     * Determine whether the member owns the payment.
     */
    public function view(User $user, Payment $payment): bool
    {
        return $payment->user_id === $user->getKey();
    }
}
