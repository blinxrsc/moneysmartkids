<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\LicenceFee;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Completes a payment once the gateway confirms it. Safe to call twice for the
 * same payment (FR-006: duplicate callbacks are ignored).
 */
class PaymentService
{
    public function __construct(private SubscriptionService $subscriptions, private LicenceFeeService $licenceFees) {}

    /**
     * @param  array{token: string, brand?: string, last4?: string, exp_month?: int, exp_year?: int}|null  $saveCard
     *                                                                                                             card the gateway tokenised during this payment, to keep for auto-renewal
     * @return bool true if this call completed the payment, false if it was already done
     */
    public function complete(Payment $payment, string $gatewayReference, ?string $method = null, ?array $saveCard = null, ?User $recordedBy = null, ?string $note = null): bool
    {
        return DB::transaction(function () use ($payment, $gatewayReference, $method, $saveCard, $recordedBy, $note) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === 'paid') {
                return false;
            }
            $payment->update([
                'status' => 'paid', 'paid_at' => now(), 'gateway_reference' => $gatewayReference, 'failure_reason' => null,
                'method' => $method ?? $payment->method, 'recorded_by' => $recordedBy?->id, 'note' => $note,
            ]);
            if ($payment->isLicenceFee()) {
                $this->licenceFees->markPaid(LicenceFee::findOrFail($payment->payable_id), $recordedBy ? 'manual' : 'gateway', $gatewayReference);
            } else {
                $card = $saveCard ? PaymentMethod::create([
                    'user_id' => $payment->user_id, 'gateway' => $payment->gateway, 'token' => $saveCard['token'],
                    'brand' => $saveCard['brand'] ?? null, 'last4' => $saveCard['last4'] ?? null,
                    'exp_month' => $saveCard['exp_month'] ?? null, 'exp_year' => $saveCard['exp_year'] ?? null,
                ]) : null;
                $this->subscriptions->markPaid($payment, $card);
            }
            AuditLog::record($recordedBy ? 'payment.recorded_manually' : 'payment.completed', $payment, ['amount' => $payment->amount_cents / 100, 'reference' => $gatewayReference, 'note' => $note]);

            return true;
        });
    }

    public function fail(Payment $payment, string $reason): void
    {
        if ($payment->status === 'pending') {
            $payment->update(['status' => 'failed', 'failure_reason' => mb_substr($reason, 0, 250)]);
        }
    }
}
