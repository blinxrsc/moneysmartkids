<?php

namespace App\Services;

use App\Mail\NoticeMail;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Subscription;
use App\Services\Payments\ChargesSavedCards;
use App\Services\Payments\PaymentGateway;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Runs daily (msk:renew-subscriptions). URS FR-006 / FR-008:
 * - charges saved cards for plans ending within a day, retrying a declined card
 *   once a day up to Subscription::MAX_RENEWAL_ATTEMPTS times;
 * - while unpaid, the child keeps access for the grace period, then it stops;
 * - reminds parents who pay by hand (FPX) that a plan is about to end.
 */
class RenewalService
{
    public function __construct(private PaymentGateway $gateway, private SubscriptionService $subscriptions, private PaymentService $payments) {}

    /** @return array{renewed: int, failed: int, reminded: int} */
    public function run(): array
    {
        $out = ['renewed' => 0, 'failed' => 0, 'reminded' => 0];

        $due = Subscription::with(['child', 'user', 'plan', 'paymentMethod'])
            ->whereNotNull('child_id')->where('auto_renew', true)->whereNotNull('payment_method_id')
            ->whereIn('status', ['active', 'past_due'])
            ->where('current_period_end', '<=', now()->addDay())
            ->where('renewal_attempts', '<', Subscription::MAX_RENEWAL_ATTEMPTS)
            ->where(fn ($q) => $q->whereNull('last_renewal_attempt_at')->orWhere('last_renewal_attempt_at', '<=', now()->subHours(20)))
            ->get();
        foreach ($due as $sub) {
            if ($sub->effectiveStatus() === 'expired' || ! $sub->child) {
                continue;
            }
            $this->renew($sub) ? $out['renewed']++ : $out['failed']++;
        }

        $days = Setting::get('renewal_reminder_days');
        $ending = Subscription::with(['child', 'user', 'plan'])
            ->whereNotNull('child_id')->whereIn('status', ['active', 'cancelled'])
            ->whereBetween('current_period_end', [now(), now()->addDays($days)])
            ->where(fn ($q) => $q->where('auto_renew', false)->orWhereNull('payment_method_id'))
            ->where(fn ($q) => $q->whereNull('reminded_at')->orWhereColumn('reminded_at', '<', 'current_period_start'))
            ->get();
        foreach ($ending as $sub) {
            $this->notify($sub, 'Plan ending soon', [
                "{$sub->child->name}'s {$sub->plan->name} plan ends on {$sub->current_period_end->timezone('Asia/Kuala_Lumpur')->format('j M Y')}.",
                'Renew before then so learning carries on without a break.',
            ], 'Renew now');
            $sub->update(['reminded_at' => now()]);
            $out['reminded']++;
        }

        return $out;
    }

    /** Charge the saved card once. Returns true if paid. */
    public function renew(Subscription $sub): bool
    {
        if (! $this->gateway instanceof ChargesSavedCards || $sub->paymentMethod->gateway !== $this->gateway->name()) {
            return false;
        }
        $payment = $this->subscriptions->createPayment($sub->user, collect([[$sub->child, $sub->plan]]), true, 'card');
        $sub->update(['last_renewal_attempt_at' => now()]);

        try {
            $result = $sub->paymentMethod->isExpired()
                ? \App\Services\Payments\ChargeResult::failed('The saved card has expired.')
                : $this->gateway->chargeSavedCard($payment, $sub->paymentMethod);
        } catch (Throwable $e) {
            Log::error('Renewal charge error', ['subscription' => $sub->id, 'error' => $e->getMessage()]);
            $result = \App\Services\Payments\ChargeResult::failed('The payment gateway could not be reached.');
        }

        if ($result->success) {
            $this->payments->complete($payment, $result->reference, 'card');
            $sub->refresh();
            $this->notify($sub, 'Plan renewed', [
                "We charged {$sub->paymentMethod->label()} RM".number_format($payment->amount_cents / 100, 2)." for {$sub->child->name}'s {$sub->plan->name} plan.",
                "Reference {$payment->reference}. The plan now runs until {$sub->current_period_end->timezone('Asia/Kuala_Lumpur')->format('j M Y')}.",
            ], 'View billing');

            return true;
        }

        $this->payments->fail($payment, $result->error ?? 'Declined');
        $sub->update(['status' => 'past_due', 'renewal_attempts' => $sub->renewal_attempts + 1]);
        AuditLog::record('subscription.renewal_failed', $sub, ['attempt' => $sub->renewal_attempts, 'reason' => $result->error]);
        $left = Subscription::MAX_RENEWAL_ATTEMPTS - $sub->renewal_attempts;
        $this->notify($sub, 'Payment did not go through', [
            "We couldn't renew {$sub->child->name}'s {$sub->plan->name} plan with {$sub->paymentMethod->label()}: {$result->error}",
            $left > 0 ? "We'll try again tomorrow ({$left} more ".($left === 1 ? 'try' : 'tries').'). You can also pay now from your billing page.'
                : 'We will not try this card again. Please pay from your billing page.',
            "{$sub->child->name} can keep learning until ".$sub->graceEndsAt()->timezone('Asia/Kuala_Lumpur')->format('j M Y').'.',
        ], 'Pay now');

        return false;
    }

    private function notify(Subscription $sub, string $title, array $lines, string $action): void
    {
        try {
            Mail::to($sub->user->email)->send(new NoticeMail($title, $sub->user->name, $lines, $action, route('parent.billing')));
        } catch (Throwable $e) {
            Log::warning('Billing email failed', ['subscription' => $sub->id, 'error' => $e->getMessage()]);
        }
    }
}
