<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;

interface PaymentGateway
{
    public function name(): string;

    /** Returns the URL to send the parent to (the gateway's payment page). */
    public function startPayment(Payment $payment, Plan $plan, User $user): string;
}
