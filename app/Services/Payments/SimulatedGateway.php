<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * For development and demos only: sends the parent to a fake "FPX" page that
 * confirms payment instantly. Replace with a real gateway before going live.
 */
class SimulatedGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'simulated';
    }

    public function startPayment(Payment $payment, Plan $plan, User $user): string
    {
        return URL::temporarySignedRoute('payments.simulated', now()->addMinutes(30), ['payment' => $payment->id, 'plan' => $plan->id]);
    }
}
