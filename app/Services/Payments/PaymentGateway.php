<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;

interface PaymentGateway
{
    public function name(): string;

    /** Returns the URL to send the payer to (the gateway's payment page). Uses $payment->description. */
    public function startPayment(Payment $payment, User $user): string;
}
