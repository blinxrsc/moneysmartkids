<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\LicenceFee;
use App\Models\Payment;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;

/**
 * Completes a payment once the gateway confirms it. Safe to call twice for the
 * same payment (FR-006: duplicate callbacks are ignored).
 */
class PaymentService
{
    public function __construct(private SubscriptionService $subscriptions, private LicenceFeeService $licenceFees) {}

    /** @return bool true if this call completed the payment, false if it was already done. */
    public function complete(Payment $payment, string $gatewayReference): bool
    {
        return DB::transaction(function () use ($payment, $gatewayReference) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === 'paid') {
                return false;
            }
            if ($payment->payable_type === (new LicenceFee)->getMorphClass()) {
                $this->licenceFees->markPaid(LicenceFee::findOrFail($payment->payable_id), 'gateway', $gatewayReference);
                $payment->update(['status' => 'paid', 'paid_at' => now(), 'gateway_reference' => $gatewayReference]);
            } else {
                $this->subscriptions->markPaid($payment, Plan::findOrFail($payment->plan_id), $gatewayReference);
            }
            AuditLog::record('payment.completed', $payment, ['amount' => $payment->amount_cents / 100, 'reference' => $gatewayReference]);

            return true;
        });
    }
}
