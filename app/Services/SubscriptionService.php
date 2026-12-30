<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Child;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Per-child plans (URS FR-005, FR-008). A parent can pay for one or several
 * children in one payment; each child gets their own subscription.
 */
class SubscriptionService
{
    public function __construct(private PaymentGateway $gateway) {}

    /**
     * @param  array<int, int>  $selection  child id => plan id
     * @return string where to send the parent next (the gateway page, or back to billing)
     */
    public function checkout(User $user, array $selection): string
    {
        $children = $user->children()->with('subscription')->whereIn('id', array_keys($selection))->get()->keyBy('id');
        $plans = Plan::where('is_active', true)->whereIn('id', array_values($selection))->get()->keyBy('id');
        if ($children->count() !== count($selection)) {
            throw ValidationException::withMessages(['children' => 'Choose your own children only.']);
        }
        foreach ($selection as $childId => $planId) {
            if (! $plans->has($planId)) {
                throw ValidationException::withMessages(['children' => 'That plan is not available any more. Please choose again.']);
            }
        }

        $paid = collect();
        foreach ($selection as $childId => $planId) {
            $plan = $plans[$planId];
            $child = $children[$childId];
            if ($plan->price_cents === 0) {
                $this->startTrial($child, $plan);
            } else {
                $paid->push([$child, $plan]);
            }
        }
        if ($paid->isEmpty()) {
            return route('parent.billing');
        }

        $payment = $this->createPayment($user, $paid, false);

        return $this->gateway->startPayment($payment, $user);
    }

    /** @param  Collection<int, array{0: Child, 1: Plan}>  $lines */
    public function createPayment(User $user, Collection $lines, bool $renewal, ?string $method = null): Payment
    {
        return DB::transaction(function () use ($user, $lines, $renewal, $method) {
            $names = $lines->map(fn ($l) => $l[0]->name)->implode(', ');
            $planNames = $lines->map(fn ($l) => $l[1]->name)->unique()->implode(' / ');
            $payment = Payment::create([
                'user_id' => $user->id,
                'plan_id' => $lines->first()[1]->id,
                'description' => ($renewal ? 'Renewal: ' : '')."{$planNames} plan for {$names}",
                'amount_cents' => $lines->sum(fn ($l) => $l[1]->price_cents),
                'gateway' => $this->gateway->name(),
                'method' => $method,
                'is_renewal' => $renewal,
                'status' => 'pending',
            ]);
            foreach ($lines as [$child, $plan]) {
                $payment->items()->create(['child_id' => $child->id, 'plan_id' => $plan->id, 'centre_id' => $child->centre_id, 'amount_cents' => $plan->price_cents]);
            }

            return $payment;
        });
    }

    /** A free plan (price RM0) gives each child one trial, once. */
    public function startTrial(Child $child, Plan $plan): Subscription
    {
        if ($child->subscription()->exists()) {
            throw ValidationException::withMessages(['children' => "{$child->name} has already used the free trial. Please pick a paid plan."]);
        }

        return $child->subscription()->create([
            'user_id' => $child->parent_id, 'plan_id' => $plan->id, 'status' => 'trialing',
            'current_period_start' => now(), 'trial_ends_at' => now()->addDays(max(1, $plan->trial_days)),
        ]);
    }

    /**
     * Called once the gateway confirms the money (through PaymentService, which locks the
     * payment and ignores repeats). A paid period follows on from the current one if the
     * child still has time left (or is in the grace period); otherwise it starts today.
     */
    public function markPaid(Payment $payment, ?PaymentMethod $card = null): void
    {
        $payment->loadMissing('items.plan', 'items.child');
        if ($payment->items->isEmpty()) {
            $this->markFamilyPlanPaid($payment);

            return;
        }
        foreach ($payment->items as $item) {
            if (! $item->child) {
                continue;     // the child profile was deleted after checkout
            }
            $sub = Subscription::firstOrNew(['child_id' => $item->child_id]);
            $status = $sub->exists ? $sub->effectiveStatus() : 'expired';
            $start = in_array($status, ['active', 'cancelled', 'grace']) && $sub->current_period_end ? $sub->current_period_end->copy() : now();
            $end = $item->plan->interval === 'year' ? $start->copy()->addYear() : $start->copy()->addMonth();

            $sub->fill([
                'user_id' => $payment->user_id, 'plan_id' => $item->plan_id, 'status' => 'active',
                'current_period_start' => $start, 'current_period_end' => $end, 'trial_ends_at' => null, 'cancelled_at' => null,
                'renewal_attempts' => 0, 'last_renewal_attempt_at' => null, 'reminded_at' => null,
            ]);
            if ($card) {
                $sub->fill(['payment_method_id' => $card->id, 'auto_renew' => true]);
            }
            $sub->save();
            $item->update(['subscription_id' => $sub->id, 'period_start' => $start, 'period_end' => $end, 'centre_id' => $item->centre_id ?? $item->child->centre_id]);
        }
        $payment->update(['subscription_id' => $payment->items->first()->subscription_id]);
    }

    /** Payments made before plans were per child (no items): extend the family plan as before. */
    private function markFamilyPlanPaid(Payment $payment): void
    {
        $plan = Plan::findOrFail($payment->plan_id);
        $user = User::findOrFail($payment->user_id);
        $current = $user->activeSubscription();
        $start = $current && $current->status === 'active' && $current->plan_id === $plan->id ? $current->current_period_end : now();
        $end = $plan->interval === 'year' ? $start->copy()->addYear() : $start->copy()->addMonth();
        $user->subscriptions()->whereNull('child_id')->whereIn('status', ['trialing', 'active'])->update(['status' => 'cancelled', 'cancelled_at' => now(), 'current_period_end' => now()]);
        $sub = $user->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'current_period_start' => $start, 'current_period_end' => $end]);
        $payment->update(['subscription_id' => $sub->id]);
    }

    /** Stop renewing. Paid time is kept; a trial ends now. */
    public function cancel(Subscription $sub): void
    {
        if ($sub->effectiveStatus() === 'trialing') {
            $sub->update(['status' => 'expired', 'cancelled_at' => now(), 'trial_ends_at' => now()]);
        } else {
            $sub->update(['status' => 'cancelled', 'cancelled_at' => now(), 'auto_renew' => false]);
        }
        AuditLog::record('subscription.cancelled', $sub, ['child_id' => $sub->child_id]);
    }

    /** Turn renewal back on (needs a saved card for automatic charging). */
    public function resume(Subscription $sub, ?PaymentMethod $card): void
    {
        $sub->update([
            'status' => $sub->status === 'cancelled' ? 'active' : $sub->status, 'cancelled_at' => null,
            'auto_renew' => (bool) ($card ?? $sub->paymentMethod), 'payment_method_id' => $card?->id ?? $sub->payment_method_id,
            'renewal_attempts' => 0,
        ]);
        AuditLog::record('subscription.resumed', $sub, ['child_id' => $sub->child_id]);
    }
}
