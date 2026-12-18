<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function __construct(private PaymentGateway $gateway) {}

    /** Free trial: one per parent account. */
    public function startTrial(User $user, Plan $plan): Subscription
    {
        if ($user->subscriptions()->exists()) {
            throw ValidationException::withMessages(['plan' => 'Your free trial has already been used. Please pick a paid plan.']);
        }

        return $user->subscriptions()->create([
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'trial_ends_at' => now()->addDays(max(1, $plan->trial_days)),
        ]);
    }

    /** Creates a payment and returns where to send the parent (gateway page or straight back). */
    public function checkout(User $user, Plan $plan): string
    {
        if ($plan->price_cents === 0) {
            $this->startTrial($user, $plan);

            return route('parent.dashboard');
        }
        $payment = Payment::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'description' => "{$plan->name} plan",
            'amount_cents' => $plan->price_cents,
            'gateway' => $this->gateway->name(),
            'status' => 'pending',
        ]);

        return $this->gateway->startPayment($payment, $user);
    }

    /** Called by the gateway callback once the money has arrived. */
    public function markPaid(Payment $payment, Plan $plan, string $reference): Subscription
    {
        if ($payment->status === 'paid') {
            return Subscription::findOrFail($payment->subscription_id);
        }
        $user = User::findOrFail($payment->user_id);
        $current = $user->activeSubscription();
        // Renewing the same plan extends from the current end date; otherwise start now.
        $start = $current && $current->status === 'active' && $current->plan_id === $plan->id ? $current->current_period_end : now();
        $end = $plan->interval === 'year' ? $start->copy()->addYear() : $start->copy()->addMonth();

        $user->subscriptions()->whereIn('status', ['trialing', 'active'])->update(['status' => 'cancelled', 'cancelled_at' => now(), 'current_period_end' => now()]);
        $sub = $user->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'current_period_end' => $end]);
        $payment->update(['status' => 'paid', 'paid_at' => now(), 'gateway_reference' => $reference, 'subscription_id' => $sub->id]);

        return $sub;
    }

    public function cancel(User $user): void
    {
        $sub = $user->activeSubscription();
        if ($sub && $sub->status === 'active') {
            // Access continues until the end of the paid period.
            $sub->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        } elseif ($sub) {
            $sub->update(['status' => 'expired', 'cancelled_at' => now(), 'trial_ends_at' => now()]);
        }
    }
}
